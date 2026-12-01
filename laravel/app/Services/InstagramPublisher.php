<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class InstagramPublisher
{
    private ?string $resolvedAccountId = null;

    private bool $locationLookupDone = false;

    private ?string $resolvedLocationId = null;
    /**
     * @param array{date: string, startsAt: string, endsAt: string, venue: string, description: ?string} $gig
     * @return array{posted: bool, facebookPosted: bool, message: string, instagramMessage: string, facebookMessage: string}|null
     */
    public function publish(array $gig, ?string $imageUrl): ?array
    {
        $token = (string) config('services.instagram.token');
        if ($token === '') {
            return null;
        }
        if (!$imageUrl) {
            return $this->result(
                ['posted' => false, 'message' => 'This flyer could not be converted to a JPEG for Instagram.'],
                ['posted' => false, 'message' => 'This flyer could not be converted to a JPEG for Facebook.'],
            );
        }

        return $this->result(
            $this->postInstagram($token, $gig, $imageUrl),
            $this->postFacebook($token, $gig, $imageUrl),
        );
    }

    /**
     * @param array{date: string, startsAt: string, endsAt: string, venue: string, description: ?string} $gig
     * @return array{posted: bool, message: string}
     */
    public function publishFacebook(array $gig, ?string $imageUrl): array
    {
        $token = (string) config('services.instagram.token');
        if ($token === '') {
            return ['posted' => false, 'message' => 'Facebook is not connected.'];
        }
        if (!$imageUrl) {
            return ['posted' => false, 'message' => 'This flyer could not be converted to a JPEG for Facebook.'];
        }

        return $this->postFacebook($token, $gig, $imageUrl);
    }

    private function accountId(string $token): string
    {
        if ($this->resolvedAccountId) {
            return $this->resolvedAccountId;
        }

        $configured = (string) config('services.instagram.account_id');
        if ($configured !== '') {
            return $this->resolvedAccountId = $configured;
        }

        $version = (string) config('services.instagram.graph_version');
        $accounts = Http::withToken($token)
            ->acceptJson()
            ->get("https://graph.facebook.com/{$version}/me/assigned_instagram_accounts", [
                'fields' => 'id,username',
            ])
            ->throw()
            ->json();
        $id = $accounts['data'][0]['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new RuntimeException('No Instagram account is assigned to this connection.');
        }

        return $this->resolvedAccountId = $id;
    }

    private function locationId(string $token, string $query): ?string
    {
        if ($this->locationLookupDone) {
            return $this->resolvedLocationId;
        }
        $this->locationLookupDone = true;

        try {
            $version = (string) config('services.instagram.graph_version');
            $pages = Http::withToken($token)
                ->acceptJson()
                ->get("https://graph.facebook.com/{$version}/pages/search", [
                    'q' => $query,
                    'fields' => 'id,name,location',
                ])
                ->throw()
                ->json();
        } catch (\Throwable) {
            return $this->resolvedLocationId = null;
        }

        $list = is_array($pages['data'] ?? null) ? $pages['data'] : [];
        $needle = mb_strtolower($query);
        $fallback = null;
        foreach ($list as $page) {
            $pageId = is_array($page) ? ($page['id'] ?? null) : null;
            if (!is_array($page) || empty($page['location']) || !is_string($pageId) || $pageId === '') {
                continue;
            }
            $name = mb_strtolower((string) ($page['name'] ?? ''));
            $city = mb_strtolower((string) ($page['location']['city'] ?? ''));
            if (($name !== '' && str_contains($needle, $name)) || ($city !== '' && str_contains($needle, $city))) {
                return $this->resolvedLocationId = $pageId;
            }
            $fallback ??= $pageId;
        }

        return $this->resolvedLocationId = $fallback;
    }

    /**
     * @param array{date: string, startsAt: string, endsAt: string, venue: string, description: ?string} $gig
     * @return array{posted: bool, message: string}
     */
    private function postInstagram(string $token, array $gig, string $imageUrl): array
    {
        try {
            $accountId = $this->accountId($token);
            $version = (string) config('services.instagram.graph_version');
            $location = trim((string) ($gig['location'] ?? ''));
            $locationId = $location !== '' ? $this->locationId($token, $location) : null;
            $container = Http::withToken($token)
                ->acceptJson()
                ->post("https://graph.facebook.com/{$version}/{$accountId}/media", array_filter([
                    'image_url' => $imageUrl,
                    'caption' => $this->caption($gig),
                    'location_id' => $locationId,
                ]))
                ->throw()
                ->json();
            $creationId = $container['id'] ?? null;
            if (!is_string($creationId) || $creationId === '') {
                return ['posted' => false, 'message' => 'Instagram did not accept the flyer.'];
            }
            $this->waitUntilReady($token, $version, $creationId);
            $this->publishContainer($token, $version, $accountId, $creationId);
        } catch (\Throwable $error) {
            return ['posted' => false, 'message' => $this->failure($error)];
        }

        $location = trim((string) ($gig['location'] ?? ''));
        $note = $location !== '' && $this->resolvedLocationId === null
            ? 'The location is in the caption.'
            : null;

        return ['posted' => true, 'message' => 'Posted to Instagram.', 'locationNote' => $note];
    }

    /**
     * @param array{date: string, startsAt: string, endsAt: string, venue: string, description: ?string} $gig
     * @return array{posted: bool, message: string}
     */
    private function postFacebook(string $token, array $gig, string $imageUrl): array
    {
        try {
            $page = $this->facebookPage($token);
            $version = (string) config('services.instagram.graph_version');
            $location = trim((string) ($gig['location'] ?? ''));
            $locationId = $location !== '' ? $this->locationId($token, $location) : null;
            Http::withToken($page['token'])
                ->acceptJson()
                ->post("https://graph.facebook.com/{$version}/{$page['id']}/photos", array_filter([
                    'url' => $imageUrl,
                    'caption' => $this->caption($gig),
                    'published' => true,
                    'place' => $locationId,
                ], fn ($value) => $value !== null && $value !== ''))
                ->throw();
        } catch (\Throwable $error) {
            return ['posted' => false, 'message' => $this->failure($error, 'Facebook')];
        }

        return ['posted' => true, 'message' => 'Posted to Facebook.'];
    }

    /**
     * @return array{id: string, token: string}
     */
    private function facebookPage(string $token): array
    {
        $version = (string) config('services.instagram.graph_version');
        $pages = Http::withToken($token)
            ->acceptJson()
            ->get("https://graph.facebook.com/{$version}/me/accounts", [
                'fields' => 'id,name,access_token,instagram_business_account{id}',
            ])
            ->throw()
            ->json();
        $list = is_array($pages['data'] ?? null) ? $pages['data'] : [];
        $instagramId = $this->accountId($token);
        $configured = (string) config('services.instagram.page_id');
        $match = null;
        foreach ($list as $page) {
            if (!is_array($page)) {
                continue;
            }
            $linked = $page['instagram_business_account']['id'] ?? null;
            if ($linked === $instagramId || ($configured !== '' && ($page['id'] ?? null) === $configured)) {
                $match = $page;
                break;
            }
        }
        if (!$match && count($list) === 1 && is_array($list[0])) {
            $match = $list[0];
        }
        $pageId = is_array($match) ? ($match['id'] ?? null) : null;
        if (!is_string($pageId) || $pageId === '') {
            throw new RuntimeException('Facebook: No Page is assigned to this connection.');
        }
        $pageToken = is_string($match['access_token'] ?? null) && $match['access_token'] !== ''
            ? $match['access_token']
            : $token;

        return ['id' => $pageId, 'token' => $pageToken];
    }

    /**
     * @param array{posted: bool, message: string} $instagram
     * @param array{posted: bool, message: string} $facebook
     * @return array{posted: bool, facebookPosted: bool, message: string, instagramMessage: string, facebookMessage: string}
     */
    private function result(array $instagram, array $facebook): array
    {
        if ($instagram['posted'] && $facebook['posted']) {
            $message = 'Posted to Instagram and Facebook.';
        } elseif ($instagram['posted']) {
            $message = 'Posted to Instagram. '.$facebook['message'];
        } elseif ($facebook['posted']) {
            $message = 'Posted to Facebook. '.$instagram['message'];
        } else {
            $message = $instagram['message'].' '.$facebook['message'];
        }
        if ($instagram['posted'] && !empty($instagram['locationNote'])) {
            $message .= ' '.$instagram['locationNote'];
        }

        return [
            'posted' => $instagram['posted'],
            'facebookPosted' => $facebook['posted'],
            'message' => $message,
            'instagramMessage' => $instagram['message'],
            'facebookMessage' => $facebook['message'],
        ];
    }

    private function waitUntilReady(string $token, string $version, string $creationId): void
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $status = Http::withToken($token)
                ->acceptJson()
                ->get("https://graph.facebook.com/{$version}/{$creationId}", [
                    'fields' => 'status_code',
                ])
                ->throw()
                ->json();
            $code = $status['status_code'] ?? '';
            if ($code === 'FINISHED') {
                return;
            }
            if ($code === 'ERROR' || $code === 'EXPIRED') {
                $detail = is_string($status['status'] ?? null) ? $status['status'] : 'the flyer could not be processed.';
                throw new RuntimeException('Instagram: '.$detail);
            }
            sleep(3);
        }

        throw new RuntimeException('Instagram: the flyer is still processing. Try again in a minute.');
    }

    private function publishContainer(string $token, string $version, string $accountId, string $creationId): void
    {
        $last = null;
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                Http::withToken($token)
                    ->acceptJson()
                    ->post("https://graph.facebook.com/{$version}/{$accountId}/media_publish", [
                        'creation_id' => $creationId,
                    ])
                    ->throw();

                return;
            } catch (RequestException $error) {
                $message = $error->response->json('error.message');
                if (!is_string($message) || !str_contains($message, 'Media ID is not available')) {
                    throw $error;
                }
                $last = $error;
                sleep(3);
            }
        }

        throw $last ?? new RuntimeException('Instagram could not publish this gig.');
    }

    /**
     * @param array{date: string, startsAt: string, endsAt: string, venue: string, description: ?string} $gig
     */
    private function caption(array $gig): string
    {
        $date = \DateTime::createFromFormat('Y-m-d', $gig['date']);
        $when = $date instanceof \DateTimeInterface ? $date->format('D, M j, Y') : $gig['date'];
        $lines = [
            $gig['venue'],
            $when,
            $this->clock($gig['startsAt']).' – '.$this->clock($gig['endsAt']),
        ];
        $location = trim((string) ($gig['location'] ?? ''));
        if ($location !== '') {
            $lines[] = $location;
        }
        if (!empty($gig['description'])) {
            $lines[] = '';
            $lines[] = $gig['description'];
        }

        return mb_substr(implode("\n", $lines), 0, 2200);
    }

    private function clock(string $value): string
    {
        $time = \DateTime::createFromFormat('H:i', substr($value, 0, 5));

        return $time instanceof \DateTimeInterface ? $time->format('g:i A') : $value;
    }

    private function failure(\Throwable $error, string $label = 'Instagram'): string
    {
        if ($error instanceof RequestException) {
            $message = $error->response->json('error.message');
            if (is_string($message) && $message !== '') {
                return $label.': '.$message;
            }
        }
        if ($error instanceof RuntimeException) {
            return $error->getMessage();
        }

        return $label.' could not publish this gig.';
    }
}
