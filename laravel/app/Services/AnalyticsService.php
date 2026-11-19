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
    public function record(string $path): void
    {
        $this->ensureTable();

        PageView::create([
            'path' => $path,
            'createdAt' => now(),
        ]);
    }

    public function recordEvent(string $name): void
    {
        $this->ensureEventsTable();

        AnalyticsEvent::create([
            'name' => $name,
            'createdAt' => now(),
        ]);
    }

    public function summary(): array
    {
        $this->ensureTable();

        $days = collect(range(6, 0))->map(function (int $daysAgo) {
            $day = now()->subDays($daysAgo)->startOfDay();

            return [
                'date' => $day->toDateString(),
                'views' => PageView::whereDate('createdAt', $day->toDateString())->count(),
            ];
        })->values();

        $topPages = PageView::query()
            ->selectRaw('path, COUNT(*) as views')
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'path' => $row->path,
                'views' => (int) $row->views,
            ])
            ->values();

        $this->ensureEventsTable();
        $weekStart = now()->subDays(6)->startOfDay();

        return [
            'totalViews' => PageView::count(),
            'lastSevenDays' => $days,
            'topPages' => $topPages,
            'events' => [
                'epk' => $this->eventCount('epk'),
                'songList' => $this->eventCount('song-list'),
                'epkLastSevenDays' => $this->eventCount('epk', $weekStart),
                'songListLastSevenDays' => $this->eventCount('song-list', $weekStart),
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

    private function ensureTable(): void
    {
        if (Schema::hasTable('page_views')) {
            return;
        }

        Schema::create('page_views', function ($table) {
            $table->id();
            $table->string('path', 255);
            $table->timestamp('createdAt', 6)->useCurrent();
            $table->index('createdAt');
            $table->index('path');
        });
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
