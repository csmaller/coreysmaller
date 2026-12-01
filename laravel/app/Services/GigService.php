<?php

namespace App\Services;

use App\Models\Gig;
use App\Support\GigSchema;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class GigService
{
    public function __construct(private InstagramPublisher $instagram)
    {
    }

    /**
     * @return array{upcoming: array<int, array<string, mixed>>, archive: array<int, array<string, mixed>>}
     */
    public function list(): array
    {
        GigSchema::ensure();
        $today = Carbon::now('America/Denver')->toDateString();
        $upcoming = [];
        $archive = [];

        $gigs = Gig::query()->orderBy('gigDate')->orderBy('startsAt')->orderBy('id')->get();
        foreach ($gigs as $gig) {
            $payload = $this->payload($gig);
            if ($payload['date'] >= $today) {
                $upcoming[] = $payload;
                continue;
            }
            $archive[] = $payload;
        }

        return [
            'upcoming' => $upcoming,
            'archive' => array_reverse($archive),
        ];
    }

    /**
     * @return array{gig: array<string, mixed>, instagram: array{posted: bool, message: string}|null}
     */
    public function create(array $fields, ?UploadedFile $flyer): array
    {
        GigSchema::ensure();
        $filename = $flyer ? $this->storeFlyer($flyer) : null;
        $gig = Gig::query()->create([
            ...$this->attributes($fields),
            'flyer' => $filename,
        ]);

        return $this->recordInstagram($gig, $filename);
    }

    /**
     * @return array{gig: array<string, mixed>, instagram: array{posted: bool, message: string}}
     */
    public function publishExisting(Gig $gig): array
    {
        GigSchema::ensure();
        if ($gig->instagramPostedAt !== null && $gig->facebookPostedAt === null) {
            return $this->recordFacebook($gig, $gig->flyer);
        }

        return $this->recordInstagram($gig, $gig->flyer);
    }

    public function update(Gig $gig, array $fields, ?UploadedFile $flyer): array
    {
        GigSchema::ensure();
        $gig->fill($this->attributes($fields));
        if ($flyer) {
            $this->deleteFlyer($gig->flyer);
            $gig->flyer = $this->storeFlyer($flyer);
        }
        $gig->save();

        return $this->payload($gig->fresh());
    }

    public function delete(Gig $gig): void
    {
        GigSchema::ensure();
        $this->deleteFlyer($gig->flyer);
        $gig->delete();
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function attributes(array $fields): array
    {
        $description = trim((string) ($fields['description'] ?? ''));
        $location = trim((string) ($fields['location'] ?? ''));

        return [
            'gigDate' => $fields['date'],
            'startsAt' => $fields['startsAt'],
            'endsAt' => $fields['endsAt'],
            'venue' => trim((string) $fields['venue']),
            'location' => $location === '' ? null : $location,
            'description' => $description === '' ? null : $description,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Gig $gig): array
    {
        $date = $gig->gigDate instanceof \DateTimeInterface
            ? $gig->gigDate->format('Y-m-d')
            : substr((string) $gig->gigDate, 0, 10);

        return [
            'id' => $gig->id,
            'date' => $date,
            'startsAt' => $gig->startsAt,
            'endsAt' => $gig->endsAt,
            'venue' => $gig->venue,
            'location' => $gig->location,
            'description' => $gig->description,
            'flyer' => $gig->flyer ? $this->publicUrl($gig->flyer) : null,
            'instagramPostedAt' => $gig->instagramPostedAt,
            'instagramError' => $gig->instagramError,
            'facebookPostedAt' => $gig->facebookPostedAt,
            'facebookError' => $gig->facebookError,
        ];
    }

    /**
     * @return array{gig: array<string, mixed>, instagram: array{posted: bool, message: string}}
     */
    private function recordInstagram(Gig $gig, ?string $filename): array
    {
        $payload = $this->payload($gig);
        if ((string) config('services.instagram.token') === '') {
            $result = ['posted' => false, 'message' => 'Instagram is not connected.'];
        } elseif (!$filename) {
            $result = ['posted' => false, 'message' => 'Add a flyer to post this gig on Instagram.'];
        } else {
            $imageUrl = $this->instagramImageUrl($filename);
            $result = $imageUrl
                ? ($this->instagram->publish($payload, $imageUrl) ?? $this->unpublished())
                : $this->unpublished();
        }

        $gig->instagramPostedAt = $result['posted'] ? now() : null;
        $gig->instagramError = $result['posted'] ? null : ($result['instagramMessage'] ?? $result['message']);
        $gig->facebookPostedAt = !empty($result['facebookPosted']) ? now() : null;
        $gig->facebookError = !empty($result['facebookPosted']) ? null : ($result['facebookMessage'] ?? null);
        $gig->save();

        return [
            'gig' => $this->payload($gig->fresh()),
            'instagram' => $result,
        ];
    }

    /**
     * @return array{gig: array<string, mixed>, instagram: array{posted: bool, facebookPosted: bool, message: string}}
     */
    private function recordFacebook(Gig $gig, ?string $filename): array
    {
        $payload = $this->payload($gig);
        $imageUrl = $filename ? $this->instagramImageUrl($filename) : null;
        $facebook = $this->instagram->publishFacebook($payload, $imageUrl);
        $gig->facebookPostedAt = $facebook['posted'] ? now() : null;
        $gig->facebookError = $facebook['posted'] ? null : $facebook['message'];
        $gig->save();
        $posted = $gig->instagramPostedAt !== null;

        return [
            'gig' => $this->payload($gig->fresh()),
            'instagram' => [
                'posted' => $posted,
                'facebookPosted' => $facebook['posted'],
                'message' => $facebook['posted']
                    ? 'Posted to Instagram and Facebook.'
                    : 'Posted to Instagram. '.$facebook['message'],
            ],
        ];
    }

    /**
     * @return array{posted: bool, facebookPosted: bool, message: string, instagramMessage: string, facebookMessage: string}
     */
    private function unpublished(): array
    {
        return [
            'posted' => false,
            'facebookPosted' => false,
            'message' => 'This flyer could not be converted to a JPEG for Instagram.',
            'instagramMessage' => 'This flyer could not be converted to a JPEG for Instagram.',
            'facebookMessage' => 'This flyer could not be converted to a JPEG for Facebook.',
        ];
    }

    private function storeFlyer(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
        $filename = (string) Str::uuid().'.'.$extension;
        $file->move($this->directory(), $filename);

        return $filename;
    }

    private function deleteFlyer(?string $filename): void
    {
        if (!$filename) {
            return;
        }
        $dir = $this->directory();
        $path = $dir.DIRECTORY_SEPARATOR.$filename;
        if (is_file($path)) {
            unlink($path);
        }
        $jpeg = pathinfo($filename, PATHINFO_FILENAME).'.jpg';
        if ($jpeg !== $filename) {
            $extra = $dir.DIRECTORY_SEPARATOR.$jpeg;
            if (is_file($extra)) {
                unlink($extra);
            }
        }
    }

    private function instagramImageUrl(?string $filename): ?string
    {
        $jpeg = $filename ? $this->jpegForInstagram($filename) : null;
        if (!$jpeg) {
            return null;
        }

        return 'https://coreysmaller.com/uploads/gigs/'.rawurlencode($jpeg);
    }

    private function jpegForInstagram(string $filename): ?string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg'], true)) {
            return $filename;
        }
        if (!in_array($extension, ['png', 'webp', 'gif'], true) || !function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = $this->directory().DIRECTORY_SEPARATOR.$filename;
        ini_set('memory_limit', '256M');
        $image = $this->openImage($source, $extension);
        if (!$image) {
            return null;
        }
        $image = $this->fitForInstagram($image);
        $jpeg = pathinfo($filename, PATHINFO_FILENAME).'.jpg';
        $wrote = imagejpeg($image, $this->directory().DIRECTORY_SEPARATOR.$jpeg, 85);
        imagedestroy($image);

        return $wrote ? $jpeg : null;
    }

    private function openImage(string $path, string $extension): ?\GdImage
    {
        $image = match ($extension) {
            'png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($path) : false,
            default => @imagecreatefromstring((string) file_get_contents($path)),
        };
        if (!$image) {
            $image = @imagecreatefromstring((string) file_get_contents($path));
        }

        return $image instanceof \GdImage ? $image : null;
    }

    private function fitForInstagram(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);
        if ($longest > 1080) {
            $scale = 1080 / $longest;
            $width = max(1, (int) round($width * $scale));
            $height = max(1, (int) round($height * $scale));
            $scaled = imagecreatetruecolor($width, $height);
            imagecopyresampled($scaled, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
            imagedestroy($image);
            $image = $scaled;
        }

        $ratio = $width / $height;
        $canvasWidth = $width;
        $canvasHeight = $height;
        if ($ratio < 0.8) {
            $canvasWidth = (int) ceil($height * 0.8);
        } elseif ($ratio > 1.91) {
            $canvasHeight = (int) ceil($width / 1.91);
        }
        if ($canvasWidth === $width && $canvasHeight === $height) {
            return $image;
        }

        $canvas = imagecreatetruecolor($canvasWidth, $canvasHeight);
        $black = imagecolorallocate($canvas, 10, 10, 11);
        imagefill($canvas, 0, 0, $black);
        imagecopy($canvas, $image, (int) (($canvasWidth - $width) / 2), (int) (($canvasHeight - $height) / 2), 0, 0, $width, $height);
        imagedestroy($image);

        return $canvas;
    }

    public function publicUrl(string $filename): string
    {
        $file = rawurlencode($filename);
        $path = '/uploads/gigs/'.$file;
        if (app()->environment('testing')) {
            return rtrim((string) config('app.url'), '/').$path;
        }

        $parent = dirname(base_path());
        if (is_dir($parent.'/api') && basename(base_path()) === 'laravel') {
            return $path;
        }

        return rtrim((string) config('app.url'), '/').$path;
    }

    private function directory(): string
    {
        $dir = app()->environment('testing')
            ? storage_path('framework/testing/gigs')
            : ((is_dir(dirname(base_path()).'/api') && basename(base_path()) === 'laravel')
                ? dirname(base_path()).'/uploads/gigs'
                : public_path('uploads/gigs'));

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $guard = $dir.DIRECTORY_SEPARATOR.'.htaccess';
        if (!app()->environment('testing') && !is_file($guard)) {
            file_put_contents($guard, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar)$\">\nRequire all denied\n</FilesMatch>\n");
        }

        return $dir;
    }
}
