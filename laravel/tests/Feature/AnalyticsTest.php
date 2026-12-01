<?php

namespace Tests\Feature;

use App\Models\AnalyticsEvent;
use App\Models\Audio;
use App\Models\BlogPost;
use App\Models\Music;
use App\Models\PageView;
use App\Models\User;
use App\Models\Video;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $admin = User::create([
            'email' => 'admin@example.com',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        return auth('api')->login($admin);
    }

    public function test_store_records_a_public_path(): void
    {
        $response = $this->postJson('/api/analytics/views', ['path' => '/blog']);

        $response->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('page_views', ['path' => '/blog']);
    }

    public function test_store_skips_admin_and_login_paths(): void
    {
        $this->postJson('/api/analytics/views', ['path' => '/admin/blog'])->assertCreated();
        $this->postJson('/api/analytics/views', ['path' => '/login'])->assertCreated();

        $this->assertSame(0, PageView::count());
    }

    public function test_store_rejects_paths_that_are_not_site_paths(): void
    {
        $this->postJson('/api/analytics/views', ['path' => 'blog'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'A site path is required.');

        $this->postJson('/api/analytics/views', ['path' => '/blog?ref=1'])
            ->assertStatus(400);

        $this->postJson('/api/analytics/views', [])
            ->assertStatus(400);

        $this->assertSame(0, PageView::count());
    }

    public function test_store_event_counts_epk_visits_and_song_list_downloads(): void
    {
        $this->postJson('/api/analytics/events', ['name' => 'epk'])->assertCreated();
        $this->postJson('/api/analytics/events', ['name' => 'song-list'])->assertCreated();
        $this->postJson('/api/analytics/events', ['name' => 'song-list'])->assertCreated();

        $this->postJson('/api/analytics/events', ['name' => 'other'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'An event name is required.');

        $this->postJson('/api/analytics/events', [])
            ->assertStatus(400);

        $this->assertSame(1, AnalyticsEvent::where('name', 'epk')->count());
        $this->assertSame(2, AnalyticsEvent::where('name', 'song-list')->count());
        $this->assertSame(0, PageView::count());

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken(),
        ])->getJson('/api/analytics')
            ->assertOk()
            ->assertJsonPath('data.totalViews', 0)
            ->assertJsonPath('data.events.epk', 1)
            ->assertJsonPath('data.events.songList', 2)
            ->assertJsonPath('data.events.epkLastSevenDays', 1)
            ->assertJsonPath('data.events.songListLastSevenDays', 2);
    }

    public function test_store_names_the_site_that_sent_the_visitor(): void
    {
        $this->postJson('/api/analytics/views', [
            'path' => '/',
            'referrer' => 'https://www.google.com/search?q=corey+smaller',
        ])->assertCreated();

        $this->postJson('/api/analytics/views', [
            'path' => '/blog',
            'referrer' => 'https://l.instagram.com/',
        ])->assertCreated();

        $this->postJson('/api/analytics/views', [
            'path' => '/video',
            'utmSource' => 'instagram',
        ])->assertCreated();

        $this->postJson('/api/analytics/views', [
            'path' => '/audio',
            'referrer' => '',
            'utmSource' => '',
        ])->assertCreated();

        $this->postJson('/api/analytics/views', [
            'path' => '/music',
        ])->assertCreated();

        $this->postJson('/api/analytics/views', [
            'path' => '/contact',
            'referrer' => 'https://'.$this->app['request']->getHost().'/blog',
        ])->assertCreated();

        $this->assertDatabaseHas('page_views', ['path' => '/', 'source' => 'Google']);
        $this->assertDatabaseHas('page_views', ['path' => '/blog', 'source' => 'Instagram']);
        $this->assertDatabaseHas('page_views', ['path' => '/video', 'source' => 'Instagram']);
        $this->assertDatabaseHas('page_views', ['path' => '/audio', 'source' => 'Direct']);
        $this->assertDatabaseHas('page_views', ['path' => '/music', 'source' => null]);
        $this->assertDatabaseHas('page_views', ['path' => '/contact', 'source' => 'Direct']);
        $this->assertDatabaseMissing('page_views', ['source' => 'https://www.google.com/search?q=corey+smaller']);

        $sources = collect($this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken(),
        ])->getJson('/api/analytics')->assertOk()->json('data.sources'));

        $this->assertSame(2, $sources->firstWhere('source', 'Instagram')['visits']);
        $this->assertSame(2, $sources->firstWhere('source', 'Instagram')['lastSevenDays']);
        $this->assertSame(1, $sources->firstWhere('source', 'Google')['visits']);
        $this->assertSame(2, $sources->firstWhere('source', 'Direct')['visits']);
    }

    public function test_summary_requires_an_admin(): void
    {
        $this->getJson('/api/analytics')->assertUnauthorized();

        $guest = User::create([
            'email' => 'guest@example.com',
            'password' => Hash::make('password123'),
            'role' => 'guest',
        ]);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . auth('api')->login($guest),
        ])->getJson('/api/analytics')
            ->assertForbidden()
            ->assertJsonPath('message', 'Only an admin can do that.');
    }

    public function test_summary_counts_views_and_content(): void
    {
        PageView::create(['path' => '/blog', 'createdAt' => now()]);
        PageView::create(['path' => '/blog', 'createdAt' => now()]);
        PageView::create(['path' => '/music', 'createdAt' => now()->subDays(1)]);

        BlogPost::factory()->published()->create(['visibility' => 'public']);
        BlogPost::factory()->draft()->create(['visibility' => 'public']);

        Video::create([
            'title' => 'A video',
            'youtubeUrl' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'youtubeId' => 'dQw4w9WgXcQ',
            'viewCount' => 8,
        ]);
        Audio::create([
            'title' => 'A clip',
            'soundcloudUrl' => 'https://soundcloud.com/artist/track',
            'soundcloudId' => 'artist/track',
            'playCount' => 3,
        ]);
        Music::create([
            'title' => 'A song',
            'audioUrl' => 'https://example.com/song.mp3',
            'playCount' => 5,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->adminToken(),
        ])->getJson('/api/analytics');

        $response->assertOk()
            ->assertJsonPath('data.totalViews', 3)
            ->assertJsonPath('data.content.blogPosts', 2)
            ->assertJsonPath('data.content.publishedPosts', 1)
            ->assertJsonPath('data.content.draftPosts', 1)
            ->assertJsonPath('data.content.videoViews', 8)
            ->assertJsonPath('data.content.audioPlays', 3)
            ->assertJsonPath('data.content.musicPlays', 5);

        $topPages = $response->json('data.topPages');
        $this->assertSame('/blog', $topPages[0]['path']);
        $this->assertSame(2, $topPages[0]['views']);
        $this->assertCount(7, $response->json('data.lastSevenDays'));
        $this->assertSame(7, $response->json('data.days'));
        $this->assertNotNull($response->json('data.recordedSince'));
    }

    public function test_summary_can_be_limited_to_one_seven_or_thirty_days(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');
        PageView::create(['path' => '/today', 'source' => 'Google', 'createdAt' => now()]);
        PageView::create(['path' => '/today', 'createdAt' => now()]);
        PageView::create(['path' => '/recent', 'source' => 'Instagram', 'createdAt' => now()->subDays(2)]);
        PageView::create(['path' => '/older', 'source' => 'Direct', 'createdAt' => now()->subDays(20)]);
        AnalyticsEvent::create(['name' => 'epk', 'createdAt' => now()]);
        AnalyticsEvent::create(['name' => 'epk', 'createdAt' => now()->subDays(10)]);

        $headers = ['Authorization' => 'Bearer ' . $this->adminToken()];

        $day = $this->withHeaders($headers)->getJson('/api/analytics?days=1')->assertOk();
        $this->assertSame(1, $day->json('data.days'));
        $this->assertSame(2, $day->json('data.totalViews'));
        $this->assertSame(1, $day->json('data.totalVisitors'));
        $this->assertSame(2, $day->json('data.lastSevenDays.0.views'));
        $this->assertSame(1, $day->json('data.lastSevenDays.0.visitors'));
        $this->assertCount(1, $day->json('data.lastSevenDays'));
        $this->assertSame(1, $day->json('data.events.epk'));
        $this->assertSame('Google', $day->json('data.sources.0.source'));

        $week = $this->withHeaders($headers)->getJson('/api/analytics?days=7')->assertOk();
        $this->assertSame(3, $week->json('data.totalViews'));
        $this->assertSame(2, $week->json('data.totalVisitors'));
        $this->assertCount(7, $week->json('data.lastSevenDays'));
        $this->assertSame(1, $week->json('data.events.epk'));

        $month = $this->withHeaders($headers)->getJson('/api/analytics?days=30')->assertOk();
        $this->assertSame(4, $month->json('data.totalViews'));
        $this->assertSame(3, $month->json('data.totalVisitors'));
        $this->assertCount(30, $month->json('data.lastSevenDays'));
        $this->assertSame(2, $month->json('data.events.epk'));

        $this->withHeaders($headers)->getJson('/api/analytics?days=14')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Choose 1, 7, or 30 days.');

        Carbon::setTestNow();
    }
}
