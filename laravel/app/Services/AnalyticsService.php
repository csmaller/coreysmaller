<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use App\Models\Audio;
use App\Models\BlogPost;
use App\Models\Music;
use App\Models\PageView;
use App\Models\Video;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class AnalyticsService
{
    public function record(string $path, ?string $source = null): void
    {
        $this->ensureTable();

        PageView::create([
            'path' => $path,
            'source' => $source,
            'createdAt' => now(),
        ]);
    }

    public function classifySource(mixed $referrer, mixed $utmSource, ?string $ownHost = null): string
    {
        $fromTag = $this->labelFromTag($utmSource);
        if ($fromTag !== null) {
            return $fromTag;
        }

        $host = $this->hostFromReferrer($referrer);
        if ($host === null) {
            return 'Direct';
        }

        $own = strtolower(preg_replace('/^www\./', '', (string) $ownHost) ?? '');
        $bare = preg_replace('/^www\./', '', $host) ?? $host;
        if ($own !== '' && $bare === $own) {
            return 'Direct';
        }

        return $this->labelFromHost($bare);
    }

    public function recordEvent(string $name): void
    {
        $this->ensureEventsTable();

        AnalyticsEvent::create([
            'name' => $name,
            'createdAt' => now(),
        ]);
    }

    public function summary(int $days = 7): array
    {
        $this->ensureTable();
        if (!in_array($days, [1, 7, 30], true)) {
            $days = 7;
        }

        $start = now()->subDays($days - 1)->startOfDay();
        $series = collect(range($days - 1, 0))->map(function (int $daysAgo) {
            $day = now()->subDays($daysAgo)->startOfDay();
            $onDay = PageView::whereDate('createdAt', $day->toDateString());

            return [
                'date' => $day->toDateString(),
                'views' => (clone $onDay)->count(),
                'visitors' => (clone $onDay)->whereNotNull('source')->where('source', '!=', '')->count(),
            ];
        })->values();

        $topPages = $this->topPages($start, false);
        $landingPages = $this->topPages($start, true);

        $this->ensureEventsTable();

        return [
            'days' => $days,
            'totalViews' => PageView::where('createdAt', '>=', $start)->count(),
            'totalVisitors' => PageView::where('createdAt', '>=', $start)->whereNotNull('source')->where('source', '!=', '')->count(),
            'lastSevenDays' => $series,
            'topPages' => $topPages,
            'landingPages' => $landingPages,
            'sources' => $this->sources($start),
            'events' => [
                'epk' => $this->eventCount('epk', $start),
                'songList' => $this->eventCount('song-list', $start),
                'epkLastSevenDays' => $this->eventCount('epk', $start),
                'songListLastSevenDays' => $this->eventCount('song-list', $start),
            ],
            'content' => [
                'blogPosts' => BlogPost::count(),
                'publishedPosts' => BlogPost::where('status', 'published')->count(),
                'draftPosts' => BlogPost::where('status', 'draft')->count(),
                'videoViews' => (int) Video::sum('viewCount'),
                'audioPlays' => (int) Audio::sum('playCount'),
                'musicPlays' => (int) Music::sum('playCount'),
            ],
            'recordedSince' => PageView::min('createdAt')
                ? Carbon::parse(PageView::min('createdAt'))->toIso8601String()
                : null,
        ];
    }

    private function eventCount(string $name, ?Carbon $since = null): int
    {
        $query = AnalyticsEvent::query()->where('name', $name);
        if ($since) {
            $query->where('createdAt', '>=', $since);
        }

        return $query->count();
    }

    private function topPages(Carbon $start, bool $visitorsOnly): array
    {
        $query = PageView::query()->where('createdAt', '>=', $start);
        if ($visitorsOnly) {
            $query->whereNotNull('source')->where('source', '!=', '');
        }

        return $query
            ->selectRaw('path, COUNT(*) as views')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'path' => $row->path,
                'views' => (int) $row->views,
            ])
            ->values()
            ->all();
    }

    private function sources(Carbon $start): array
    {
        if (!Schema::hasColumn('page_views', 'source')) {
            return [];
        }

        return PageView::query()
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->where('createdAt', '>=', $start)
            ->selectRaw('source, COUNT(*) as visits')
            ->groupBy('source')
            ->orderByDesc('visits')
            ->limit(12)
            ->get()
            ->map(fn ($row) => [
                'source' => $row->source,
                'visits' => (int) $row->visits,
                'lastSevenDays' => (int) $row->visits,
            ])
            ->values()
            ->all();
    }

    private function labelFromTag(mixed $utmSource): ?string
    {
        if (!is_string($utmSource)) {
            return null;
        }

        $clean = trim(preg_replace('/[^A-Za-z0-9 ._-]+/', '', $utmSource) ?? '');
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        if ($clean === '') {
            return null;
        }

        $clean = substr($clean, 0, 64);
        $known = [
            'google' => 'Google',
            'ig' => 'Instagram',
            'instagram' => 'Instagram',
            'insta' => 'Instagram',
            'fb' => 'Facebook',
            'facebook' => 'Facebook',
            'youtube' => 'YouTube',
            'yt' => 'YouTube',
            'tiktok' => 'TikTok',
            'twitter' => 'X',
            'x' => 'X',
            'linkedin' => 'LinkedIn',
            'bing' => 'Bing',
            'duckduckgo' => 'DuckDuckGo',
            'yahoo' => 'Yahoo',
            'pinterest' => 'Pinterest',
            'reddit' => 'Reddit',
            'threads' => 'Threads',
            'snapchat' => 'Snapchat',
            'soundcloud' => 'SoundCloud',
            'direct' => 'Direct',
        ];

        return $known[strtolower($clean)] ?? $clean;
    }

    private function hostFromReferrer(mixed $referrer): ?string
    {
        if (!is_string($referrer)) {
            return null;
        }

        $referrer = trim($referrer);
        if ($referrer === '' || strlen($referrer) > 2048) {
            return null;
        }

        if (str_starts_with($referrer, 'android-app://')) {
            $package = strtok(substr($referrer, strlen('android-app://')), '/');

            return is_string($package) && $package !== '' ? strtolower($package) : null;
        }

        $parts = parse_url($referrer);
        if (!is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return $host !== '' ? $host : null;
    }

    private function labelFromHost(string $host): string
    {
        $host = strtolower(preg_replace('/^www\./', '', $host) ?? $host);

        if (
            preg_match('/(^|\.)youtube(\.|$)/', $host)
            || $host === 'youtu.be'
            || str_contains($host, 'com.google.android.youtube')
        ) {
            return 'YouTube';
        }
        if (preg_match('/(^|\.)google(\.|$)/', $host) || str_contains($host, 'com.google')) {
            return 'Google';
        }
        if (preg_match('/(^|\.)instagram(\.|$)/', $host) || str_contains($host, 'com.instagram')) {
            return 'Instagram';
        }
        if (
            preg_match('/(^|\.)facebook(\.|$)/', $host)
            || $host === 'fb.com'
            || str_ends_with($host, '.fb.com')
            || str_contains($host, 'com.facebook')
        ) {
            return 'Facebook';
        }
        if (preg_match('/(^|\.)tiktok(\.|$)/', $host)) {
            return 'TikTok';
        }
        if ($host === 't.co' || $host === 'x.com' || str_ends_with($host, '.x.com') || preg_match('/(^|\.)twitter(\.|$)/', $host)) {
            return 'X';
        }
        if (preg_match('/(^|\.)linkedin(\.|$)/', $host) || $host === 'lnkd.in') {
            return 'LinkedIn';
        }
        if (preg_match('/(^|\.)bing(\.|$)/', $host)) {
            return 'Bing';
        }
        if (preg_match('/(^|\.)duckduckgo(\.|$)/', $host)) {
            return 'DuckDuckGo';
        }
        if (preg_match('/(^|\.)yahoo(\.|$)/', $host)) {
            return 'Yahoo';
        }
        if (preg_match('/(^|\.)pinterest(\.|$)/', $host)) {
            return 'Pinterest';
        }
        if (preg_match('/(^|\.)reddit(\.|$)/', $host)) {
            return 'Reddit';
        }
        if (preg_match('/(^|\.)threads(\.|$)/', $host)) {
            return 'Threads';
        }
        if (preg_match('/(^|\.)snapchat(\.|$)/', $host)) {
            return 'Snapchat';
        }
        if (preg_match('/(^|\.)soundcloud(\.|$)/', $host)) {
            return 'SoundCloud';
        }

        return substr($host, 0, 64);
    }

    private function ensureTable(): void
    {
        if (!Schema::hasTable('page_views')) {
            Schema::create('page_views', function ($table) {
                $table->id();
                $table->string('path', 255);
                $table->string('source', 64)->nullable();
                $table->timestamp('createdAt', 6)->useCurrent();
                $table->index('createdAt');
                $table->index('path');
                $table->index('source');
            });

            return;
        }

        if (!Schema::hasColumn('page_views', 'source')) {
            Schema::table('page_views', function ($table) {
                $table->string('source', 64)->nullable();
                $table->index('source');
            });
        }
    }

    private function ensureEventsTable(): void
    {
        if (Schema::hasTable('analytics_events')) {
            return;
        }

        Schema::create('analytics_events', function ($table) {
            $table->id();
            $table->string('name', 64);
            $table->timestamp('createdAt', 6)->useCurrent();
            $table->index('createdAt');
            $table->index('name');
        });
    }
}
