<?php

namespace Tests\Feature;

use App\Models\Gig;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GigTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);
    }

    public function test_a_flyer_belongs_to_one_gig_and_past_dates_leave_the_main_list(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00:00', 'America/Denver'));
        $headers = ['Authorization' => 'Bearer '.auth('api')->login($this->admin)];

        $created = $this->withHeaders($headers)->post('/api/gigs', [
            'date' => '2026-12-20',
            'startsAt' => '19:00',
            'endsAt' => '22:30',
            'venue' => 'The Pearl',
            'location' => 'Denver, CO',
            'description' => 'Late set',
            'flyer' => UploadedFile::fake()->image('show.jpg'),
        ]);

        $created->assertOk()
            ->assertJsonPath('data.venue', 'The Pearl')
            ->assertJsonPath('data.location', 'Denver, CO')
            ->assertJsonPath('data.date', '2026-12-20')
            ->assertJsonPath('data.description', 'Late set');
        $flyer = $created->json('data.flyer');
        $this->assertIsString($flyer);
        $this->assertFileExists($this->flyerPath($flyer));

        $this->withHeaders($headers)->post('/api/gigs', [
            'date' => '2026-11-01',
            'startsAt' => '20:00',
            'endsAt' => '23:00',
            'venue' => 'Old Room',
        ])->assertOk();

        $list = $this->getJson('/api/gigs')->assertOk();
        $this->assertSame(['The Pearl'], collect($list->json('upcoming'))->pluck('venue')->all());
        $this->assertSame(['Old Room'], collect($list->json('archive'))->pluck('venue')->all());
        $this->assertNull($list->json('archive.0.flyer'));
        $this->assertNull($list->json('archive.0.description'));

        $replaced = $this->withHeaders($headers)->post('/api/gigs/'.$created->json('data.id'), [
            'date' => '2026-12-20',
            'startsAt' => '19:00',
            'endsAt' => '22:30',
            'venue' => 'The Pearl',
            'location' => 'Denver, CO',
            'flyer' => UploadedFile::fake()->image('next.png'),
        ])->assertOk();

        $this->assertNotSame($flyer, $replaced->json('data.flyer'));
        $this->assertFileDoesNotExist($this->flyerPath($flyer));
        $this->assertFileExists($this->flyerPath($replaced->json('data.flyer')));
        $this->assertSame(1, Gig::query()->where('venue', 'The Pearl')->count());

        $this->withHeaders($headers)->deleteJson('/api/gigs/'.$created->json('data.id'))->assertOk();
        $this->assertFileDoesNotExist($this->flyerPath($replaced->json('data.flyer')));
        $this->assertDatabaseMissing('gigs', ['venue' => 'The Pearl']);

        Carbon::setTestNow();
    }

    public function test_creating_a_gig_publishes_its_flyer_to_instagram(): void
    {
        config([
            'services.instagram.token' => 'test-token',
            'services.instagram.graph_version' => 'v27.0',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(['data' => [['id' => '1789', 'username' => 'coreshot_music']]])
                ->push(['data' => [[
                    'id' => 'place-9',
                    'name' => 'The Pearl',
                    'location' => ['city' => 'Denver', 'state' => 'CO'],
                ]]])
                ->push(['id' => 'container-1'])
                ->push(['status_code' => 'FINISHED'])
                ->push(['id' => 'media-1'])
                ->push(['data' => [[
                    'id' => 'page-1',
                    'name' => 'Corey Smaller',
                    'access_token' => 'page-token',
                    'instagram_business_account' => ['id' => '1789'],
                ]]])
                ->push(['id' => 'photo-1', 'post_id' => 'page-1_1']),
        ]);
        $headers = ['Authorization' => 'Bearer '.auth('api')->login($this->admin)];

        $created = $this->withHeaders($headers)->post('/api/gigs', [
            'date' => '2026-12-20',
            'startsAt' => '19:00',
            'endsAt' => '22:30',
            'venue' => 'The Pearl',
            'location' => 'The Pearl, Denver, CO',
            'description' => 'Late set',
            'flyer' => UploadedFile::fake()->image('show.jpg'),
        ]);

        $created->assertOk()
            ->assertJsonPath('data.location', 'The Pearl, Denver, CO')
            ->assertJsonPath('instagram.posted', true)
            ->assertJsonPath('instagram.facebookPosted', true)
            ->assertJsonPath('instagram.message', 'Posted to Instagram and Facebook.')
            ->assertJsonPath('data.venue', 'The Pearl')
            ->assertJsonPath('data.instagramError', null)
            ->assertJsonPath('data.facebookError', null);
        $this->assertNotNull($created->json('data.instagramPostedAt'));
        $this->assertNotNull($created->json('data.facebookPostedAt'));
        Http::assertSent(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (!is_string($path) || !str_ends_with($path, '/1789/media')) {
                return false;
            }
            $body = json_decode($request->body(), true);
            if (!is_array($body)) {
                parse_str($request->body(), $body);
            }

            return str_starts_with((string) ($body['image_url'] ?? ''), 'https://coreysmaller.com/uploads/gigs/')
                && ($body['location_id'] ?? null) === 'place-9'
                && str_contains((string) ($body['caption'] ?? ''), 'The Pearl')
                && str_contains((string) ($body['caption'] ?? ''), 'The Pearl, Denver, CO')
                && str_contains((string) ($body['caption'] ?? ''), 'Late set');
        });
        Http::assertSent(function ($request) {
            if (!str_contains($request->url(), '/media_publish')) {
                return false;
            }
            $body = json_decode($request->body(), true);
            if (!is_array($body)) {
                parse_str($request->body(), $body);
            }

            return ($body['creation_id'] ?? null) === 'container-1';
        });
        Http::assertSent(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (!is_string($path) || !str_ends_with($path, '/page-1/photos')) {
                return false;
            }
            $body = json_decode($request->body(), true);
            if (!is_array($body)) {
                parse_str($request->body(), $body);
            }

            return str_starts_with((string) ($body['url'] ?? ''), 'https://coreysmaller.com/uploads/gigs/')
                && str_contains((string) ($body['caption'] ?? ''), 'The Pearl, Denver, CO')
                && ($body['place'] ?? null) === 'place-9'
                && ($body['published'] ?? null) === true;
        });
    }

    public function test_a_location_stays_in_the_caption_when_it_cannot_be_tagged(): void
    {
        config([
            'services.instagram.token' => 'test-token',
            'services.instagram.graph_version' => 'v27.0',
        ]);
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(['data' => [['id' => '1789', 'username' => 'coreshot_music']]])
                ->push(['error' => ['message' => 'Authorization Error']], 400)
                ->push(['id' => 'container-1'])
                ->push(['status_code' => 'FINISHED'])
                ->push(['id' => 'media-1'])
                ->push(['data' => [[
                    'id' => 'page-1',
                    'name' => 'Corey Smaller',
                    'access_token' => 'page-token',
                    'instagram_business_account' => ['id' => '1789'],
                ]]])
                ->push(['id' => 'photo-1', 'post_id' => 'page-1_1']),
        ]);
        $headers = ['Authorization' => 'Bearer '.auth('api')->login($this->admin)];

        $created = $this->withHeaders($headers)->post('/api/gigs', [
            'date' => '2026-12-20',
            'startsAt' => '19:00',
            'endsAt' => '22:30',
            'venue' => 'The Pearl',
            'location' => 'Eagle, CO',
            'description' => 'Late set',
            'flyer' => UploadedFile::fake()->image('show.jpg'),
        ]);

        $created->assertOk()
            ->assertJsonPath('instagram.posted', true)
            ->assertJsonPath('data.location', 'Eagle, CO');
        $this->assertStringContainsString('The location is in the caption.', (string) $created->json('instagram.message'));
        Http::assertSent(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (!is_string($path) || !str_ends_with($path, '/1789/media')) {
                return false;
            }
            $body = json_decode($request->body(), true);
            if (!is_array($body)) {
                parse_str($request->body(), $body);
            }

            return !array_key_exists('location_id', $body)
                && str_contains((string) ($body['caption'] ?? ''), 'Eagle, CO');
        });
    }

    public function test_guests_cannot_save_a_gig(): void
    {
        $this->postJson('/api/gigs', [
            'date' => '2026-12-20',
            'startsAt' => '19:00',
            'endsAt' => '22:00',
            'venue' => 'The Pearl',
        ])->assertUnauthorized();
    }

    private function flyerPath(string $url): string
    {
        return storage_path('framework/testing/gigs/'.basename((string) parse_url($url, PHP_URL_PATH)));
    }
}
