<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\HomeFeature;
use App\Support\HomeFeatureSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * BlogService
 * 
 * Business logic layer for blog post management with Redis caching.
 * Implements CRUD operations with appropriate cache invalidation.
 * 
 * Cache Keys:
 * - blog:list:page:{page}:limit:{limit} (TTL: 300s)
 * - blog:item:{id} (TTL: 600s)
 * - blog:recent:limit:{limit} (TTL: 180s)
 * - blog:stats (TTL: 300s)
 * 
 * Requirements: 7.2, 7.3, 7.4, 7.5, 7.6, 7.7, 4.2, 4.3, 4.4, 4.5, 4.7
 */
class BlogService
{
    /**
     * Get paginated list of blog posts with caching.
     * 
     * @param int $page Current page number (default: 1)
     * @param int $limit Items per page (default: 10)
     * @return array Paginated blog posts with metadata
     */
    public function findAll(int $page = 1, int $limit = 10, string $audience = 'public', bool $manage = false, bool $volumesFirst = false, ?string $view = null): array
    {
        BlogPost::ensureVisibilityColumn();
        $includeDrafts = $manage && $audience === 'admin';
        $view = in_array($view, ['volumes', 'posts'], true) ? $view : null;
        $cacheKey = "blog:list:page:{$page}:limit:{$limit}:audience:{$audience}:manage:" . ($includeDrafts ? '1' : '0') . ':volumes:' . ($volumesFirst ? '1' : '0') . ':view:' . ($view ?? 'mixed');
        
        return Cache::remember($cacheKey, 300, function () use ($page, $limit, $audience, $includeDrafts, $volumesFirst, $view) {
            if ($includeDrafts) {
                $query = BlogPost::query()->orderBy('createdAt', 'desc');
                $this->applyAudience($query, $audience, true);
                $total = $query->count();

                return [
                    'data' => $query->skip(($page - 1) * $limit)->take($limit)->get(),
                    'grouped' => false,
                    'pagination' => $this->pagination($total, $page, $limit),
                ];
            }

            $query = BlogPost::query();
            $this->applyAudience($query, $audience, false);
            $posts = $query->get();
            if ($view === 'posts') {
                $entries = $posts
                    ->sort(function (BlogPost $left, BlogPost $right) {
                        return $this->compareCatalogOrder(
                            (int) ($left->wordsOrder ?? 0),
                            (int) ($right->wordsOrder ?? 0),
                            $this->sortStamp($right) <=> $this->sortStamp($left)
                        );
                    })
                    ->map(fn (BlogPost $post) => $this->summarizePost($post, $audience === 'admin'))
                    ->values()
                    ->all();
            } else {
                $entries = $this->groupForReaders($posts, $audience === 'admin', $volumesFirst);
                if ($view === 'volumes') {
                    $entries = array_values(array_filter(
                        $entries,
                        fn (array $entry) => ($entry['type'] ?? '') === 'volume'
                    ));
                }
            }
            $total = count($entries);

            return [
                'data' => array_slice($entries, ($page - 1) * $limit, $limit),
                'grouped' => true,
                'pagination' => $this->pagination($total, $page, $limit),
            ];
        });
    }

    /**
     * Get a single blog post by ID with caching.
     * 
     * @param int $id Blog post ID
     * @return BlogPost
     * @throws ModelNotFoundException
     */
    public function findOne(int $id): BlogPost
    {
        BlogPost::ensureVisibilityColumn();
        $cacheKey = "blog:item:{$id}";
        
        return Cache::remember($cacheKey, 600, function () use ($id) {
            $post = BlogPost::find($id);
            
            if (!$post) {
                throw new ModelNotFoundException("Blog post with ID {$id} not found");
            }
            
            return $post;
        });
    }

    /**
     * Get recent published blog posts with caching.
     * 
     * @param int $limit Number of posts to retrieve (default: 5)
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getRecentPosts(int $limit = 5, string $audience = 'public')
    {
        BlogPost::ensureVisibilityColumn();
        $cacheKey = "blog:recent:limit:{$limit}:audience:{$audience}";
        
        return Cache::remember($cacheKey, 180, function () use ($limit, $audience) {
            $query = BlogPost::where('status', 'published')
                ->whereNotNull('publishedAt')
                ->orderBy('publishedAt', 'desc');

            if ($audience !== 'admin' && $audience !== 'member') {
                $query->where(function ($builder) {
                    $builder->where('visibility', 'public')->orWhereNull('visibility');
                });
            }

            return $query->take($limit)->get();
        });
    }

    /**
     * Get blog statistics with caching.
     * 
     * @return array Statistics including total, published, and draft counts
     */
    public function getStats(): array
    {
        $cacheKey = "blog:stats";
        
        return Cache::remember($cacheKey, 300, function () {
            $total = BlogPost::count();
            $published = BlogPost::where('status', 'published')->count();
            $draft = BlogPost::where('status', 'draft')->count();
            
            return [
                'total' => $total,
                'published' => $published,
                'draft' => $draft,
            ];
        });
    }

    /**
     * Create a new blog post and invalidate relevant caches.
     * 
     * @param array $data Blog post data
     * @return BlogPost
     */
    public function create(array $data): BlogPost
    {
        try {
            BlogPost::ensureVisibilityColumn();
            $data['visibility'] = ($data['visibility'] ?? 'public') === 'private' ? 'private' : 'public';
            if (array_key_exists('tags', $data)) {
                $data['tags'] = BlogPost::parseTags($data['tags']);
            }
            $data = $this->normalizeVolume($data, null);
            $post = BlogPost::create($data);
            
            // Invalidate relevant caches
            $this->invalidateListCaches();
            $this->invalidateStatsCaches();
            
            if ($post->status === 'published') {
                $this->invalidateRecentCaches();
            }
            
            Log::info('Blog post created', [
                'id' => $post->id,
                'title' => $post->title,
                'status' => $post->status,
            ]);
            
            return $post;
        } catch (\Exception $e) {
            Log::error('Failed to create blog post', [
                'error' => $e->getMessage(),
                'data' => $data,
            ]);
            throw $e;
        }
    }

    /**
     * Update an existing blog post and invalidate relevant caches.
     * 
     * @param int $id Blog post ID
     * @param array $data Updated blog post data
     * @return BlogPost
     * @throws ModelNotFoundException
     */
    public function update(int $id, array $data): BlogPost
    {
        try {
            BlogPost::ensureVisibilityColumn();
            $post = BlogPost::findOrFail($id);
            $oldStatus = $post->status;
            if (array_key_exists('visibility', $data)) {
                $data['visibility'] = $data['visibility'] === 'private' ? 'private' : 'public';
            }
            if (array_key_exists('tags', $data)) {
                $data['tags'] = BlogPost::parseTags($data['tags']);
            }
            if (array_key_exists('volume', $data)) {
                $data = $this->normalizeVolume($data, $post->volume);
            }
            
            $post->update($data);
            
            // Invalidate specific item cache
            Cache::forget("blog:item:{$id}");
            
            // Invalidate list and stats caches
            $this->invalidateListCaches();
            $this->invalidateStatsCaches();
            
            // Invalidate recent caches if status changed or post is published
            if ($oldStatus !== $post->status || $post->status === 'published') {
                $this->invalidateRecentCaches();
            }
            
            Log::info('Blog post updated', [
                'id' => $post->id,
                'title' => $post->title,
                'status' => $post->status,
            ]);
            
            return $post;
        } catch (ModelNotFoundException $e) {
            Log::warning('Blog post not found for update', ['id' => $id]);
            throw $e;
        } catch (\Exception $e) {
            Log::error('Failed to update blog post', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Delete a blog post and invalidate relevant caches.
     * 
     * @param int $id Blog post ID
     * @return bool
     * @throws ModelNotFoundException
     */
    public function delete(int $id): bool
    {
        try {
            $post = BlogPost::findOrFail($id);
            $wasPublished = $post->status === 'published';
            
            $post->delete();
            HomeFeatureSchema::ensure();
            HomeFeature::query()->where('kind', 'post')->where('subject', (string) $id)->delete();
            
            // Invalidate specific item cache
            Cache::forget("blog:item:{$id}");
            
            // Invalidate list and stats caches
            $this->invalidateListCaches();
            $this->invalidateStatsCaches();
            
            // Invalidate recent caches if post was published
            if ($wasPublished) {
                $this->invalidateRecentCaches();
            }
            
            Log::info('Blog post deleted', [
                'id' => $id,
                'title' => $post->title,
            ]);
            
            return true;
        } catch (ModelNotFoundException $e) {
            Log::warning('Blog post not found for deletion', ['id' => $id]);
            throw $e;
        } catch (\Exception $e) {
            Log::error('Failed to delete blog post', [
                'id' => $id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Invalidate all list caches (pattern-based).
     * Clears cache keys matching blog:list:*
     */
    private function invalidateListCaches(): void
    {
        // Laravel doesn't support pattern-based cache invalidation natively
        // We'll use a simple approach: clear known common pagination patterns
        for ($page = 1; $page <= 10; $page++) {
            foreach ([10, 20, 50] as $limit) {
                Cache::forget("blog:list:page:{$page}:limit:{$limit}");
                foreach (['public', 'member', 'admin'] as $audience) {
                    Cache::forget("blog:list:page:{$page}:limit:{$limit}:audience:{$audience}:manage:0");
                    Cache::forget("blog:list:page:{$page}:limit:{$limit}:audience:{$audience}:manage:1");
                    foreach (['0', '1'] as $manage) {
                        foreach (['0', '1'] as $volumes) {
                            foreach (['mixed', 'volumes', 'posts'] as $view) {
                                Cache::forget("blog:list:page:{$page}:limit:{$limit}:audience:{$audience}:manage:{$manage}:volumes:{$volumes}:view:{$view}");
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Invalidate all recent post caches.
     * Clears cache keys matching blog:recent:*
     */
    private function invalidateRecentCaches(): void
    {
        foreach ([5, 10, 20] as $limit) {
            Cache::forget("blog:recent:limit:{$limit}");
            foreach (['public', 'member', 'admin'] as $audience) {
                Cache::forget("blog:recent:limit:{$limit}:audience:{$audience}");
            }
        }
    }

    /**
     * Invalidate stats cache.
     */
    private function invalidateStatsCaches(): void
    {
        Cache::forget('blog:stats');
    }

    /**
     * Chapters that share a volume become one list entry. Standalone posts stay as they are.
     *
     * @param \Illuminate\Support\Collection<int, BlogPost> $posts
     * @return array<int, array<string, mixed>>
     */
    private function groupForReaders($posts, bool $withCounts = false, bool $volumesFirst = false): array
    {
        $entries = [];
        $volumes = [];

        foreach ($posts as $post) {
            $volume = trim((string) ($post->volume ?? ''));
            if ($volume === '') {
                $entries[] = [
                    'sort' => $this->sortStamp($post),
                    'item' => $this->summarizePost($post, $withCounts),
                ];
                continue;
            }

            $key = mb_strtolower($volume);
            if (!isset($volumes[$key])) {
                $volumes[$key] = [
                    'title' => $volume,
                    'chapters' => [],
                    'sort' => 0,
                ];
            }
            $volumes[$key]['chapters'][] = $post;
            $stamp = $this->sortStamp($post);
            if ($stamp >= $volumes[$key]['sort']) {
                $volumes[$key]['sort'] = $stamp;
            }
        }

        foreach ($volumes as $volume) {
            usort($volume['chapters'], function ($left, $right) {
                $order = ((int) $left->chapterOrder) <=> ((int) $right->chapterOrder);
                return $order !== 0 ? $order : ((int) $left->id) <=> ((int) $right->id);
            });
            $entries[] = [
                'sort' => $volume['sort'],
                'item' => $this->summarizeVolume($volume['title'], $volume['chapters'], $withCounts),
            ];
        }

        usort($entries, function ($left, $right) use ($volumesFirst) {
            if ($volumesFirst) {
                $leftVolume = ($left['item']['type'] ?? '') === 'volume';
                $rightVolume = ($right['item']['type'] ?? '') === 'volume';
                if ($leftVolume !== $rightVolume) {
                    return $leftVolume ? -1 : 1;
                }
            }

            $leftType = $left['item']['type'] ?? '';
            $rightType = $right['item']['type'] ?? '';
            if ($leftType !== '' && $leftType === $rightType) {
                $leftOrder = $leftType === 'volume'
                    ? (int) ($left['item']['volumeOrder'] ?? 0)
                    : (int) ($left['item']['wordsOrder'] ?? 0);
                $rightOrder = $rightType === 'volume'
                    ? (int) ($right['item']['volumeOrder'] ?? 0)
                    : (int) ($right['item']['wordsOrder'] ?? 0);

                return $this->compareCatalogOrder($leftOrder, $rightOrder, $right['sort'] <=> $left['sort']);
            }

            return $right['sort'] <=> $left['sort'];
        });

        return array_map(fn ($entry) => $entry['item'], $entries);
    }

    /**
     * @param array<int, BlogPost> $chapters
     * @return array<string, mixed>
     */
    private function summarizeVolume(string $title, array $chapters, bool $withCounts = false): array
    {
        $first = $chapters[0];
        $latest = $chapters[0];
        $private = false;
        foreach ($chapters as $chapter) {
            if ($this->sortStamp($chapter) >= $this->sortStamp($latest)) {
                $latest = $chapter;
            }
            if (($chapter->visibility ?? 'public') === 'private') {
                $private = true;
            }
        }

        $description = null;
        $volumeOrder = 0;
        foreach ($chapters as $chapter) {
            $text = trim((string) ($chapter->volumeDescription ?? ''));
            if ($description === null && $text !== '') {
                $description = $text;
            }
            $value = (int) ($chapter->volumeOrder ?? 0);
            if ($value > 0 && ($volumeOrder === 0 || $value < $volumeOrder)) {
                $volumeOrder = $value;
            }
        }

        $summary = [
            'type' => 'volume',
            'volumeOrder' => $volumeOrder,
            'id' => $first->id,
            'title' => $title,
            'slug' => Str::slug($title),
            'volumeSlug' => Str::slug($title),
            'description' => $description,
            'chapterCount' => count($chapters),
            'excerpt' => $description ?? $first->excerpt,
            'featuredImage' => $first->featuredImage,
            'tags' => [],
            'status' => 'published',
            'visibility' => $private ? 'private' : 'public',
            'publishedAt' => $latest->publishedAt?->toIso8601String(),
            'createdAt' => $latest->createdAt?->toIso8601String(),
            'updatedAt' => $latest->updatedAt?->toIso8601String(),
        ];

        if ($withCounts) {
            $summary['wordCount'] = array_reduce(
                $chapters,
                fn (int $total, BlogPost $chapter) => $total + BlogPost::plainWordCount($chapter->content),
                0
            );
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizePost(BlogPost $post, bool $withCounts = false): array
    {
        $tags = BlogPost::parseTags($post->tags);

        $summary = [
            'type' => 'post',
            'id' => $post->id,
            'title' => $post->title,
            'excerpt' => $post->excerpt,
            'featuredImage' => $post->featuredImage,
            'tags' => $tags,
            'status' => $post->status,
            'visibility' => $post->visibility ?? 'public',
            'volume' => $post->volume,
            'volumeSlug' => $post->volume ? Str::slug($post->volume) : null,
            'chapterOrder' => (int) ($post->chapterOrder ?? 0),
            'wordsOrder' => (int) ($post->wordsOrder ?? 0),
            'slug' => $post->slug,
            'publishedAt' => $post->publishedAt?->toIso8601String(),
            'createdAt' => $post->createdAt?->toIso8601String(),
            'updatedAt' => $post->updatedAt?->toIso8601String(),
            'readingTimeMinutes' => $post->readingTimeMinutes,
            'isPublished' => $post->isPublished,
        ];

        if ($withCounts) {
            $summary['wordCount'] = BlogPost::plainWordCount($post->content);
        }

        return $summary;
    }

    private function sortStamp(BlogPost $post): int
    {
        $date = $post->publishedAt ?? $post->createdAt;

        return $date ? $date->getTimestamp() : 0;
    }

    /**
     * @return array{total: int, page: int, limit: int, totalPages: int}
     */
    private function pagination(int $total, int $page, int $limit): array
    {
        return [
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'totalPages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function normalizeVolume(array $data, ?string $currentVolume): array
    {
        $volume = trim((string) ($data['volume'] ?? ''));
        $data['volume'] = $volume === '' ? null : mb_substr($volume, 0, 160);

        $sameVolume = $data['volume']
            && $currentVolume
            && mb_strtolower($data['volume']) === mb_strtolower($currentVolume);

        if (!$data['volume']) {
            $data['chapterOrder'] = 0;
            $data['volumeDescription'] = null;
            $data['volumeOrder'] = 0;
        } elseif (!$sameVolume) {
            $max = BlogPost::query()
                ->whereRaw('LOWER(volume) = ?', [mb_strtolower($data['volume'])])
                ->max('chapterOrder');
            $data['chapterOrder'] = ((int) $max) + 1;
            $order = BlogPost::query()
                ->whereRaw('LOWER(volume) = ?', [mb_strtolower($data['volume'])])
                ->where('volumeOrder', '>', 0)
                ->min('volumeOrder');
            $data['volumeOrder'] = $order ? (int) $order : 0;
            $description = BlogPost::query()
                ->whereRaw('LOWER(volume) = ?', [mb_strtolower($data['volume'])])
                ->whereNotNull('volumeDescription')
                ->where('volumeDescription', '!=', '')
                ->value('volumeDescription');
            if ($description) {
                $data['volumeDescription'] = $description;
            }
        }

        return $data;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listVolumes(?string $only = null): array
    {
        BlogPost::ensureVisibilityColumn();
        $posts = BlogPost::query()
            ->whereNotNull('volume')
            ->where('volume', '!=', '')
            ->when($only !== null, function ($query) use ($only) {
                $query->whereRaw('LOWER(volume) = ?', [mb_strtolower(trim($only))]);
            })
            ->orderBy('chapterOrder')
            ->orderBy('id')
            ->get();

        $volumes = [];
        foreach ($posts as $post) {
            $key = mb_strtolower(trim((string) $post->volume));
            if (!isset($volumes[$key])) {
                $volumes[$key] = [
                    'title' => $post->volume,
                    'slug' => Str::slug((string) $post->volume),
                    'description' => '',
                    'order' => 0,
                    'wordCount' => 0,
                    'chapters' => [],
                ];
            }
            $value = (int) ($post->volumeOrder ?? 0);
            if ($value > 0 && ($volumes[$key]['order'] === 0 || $value < $volumes[$key]['order'])) {
                $volumes[$key]['order'] = $value;
            }
            $description = trim((string) ($post->volumeDescription ?? ''));
            if ($volumes[$key]['description'] === '' && $description !== '') {
                $volumes[$key]['description'] = $description;
            }
            $wordCount = BlogPost::plainWordCount($post->content);
            $volumes[$key]['wordCount'] += $wordCount;
            $volumes[$key]['chapters'][] = [
                'id' => $post->id,
                'title' => $post->title,
                'chapterOrder' => (int) ($post->chapterOrder ?? 0),
                'status' => $post->status,
                'visibility' => $post->visibility ?? 'public',
                'wordCount' => $wordCount,
            ];
        }

        $volumes = array_values($volumes);
        usort($volumes, function (array $left, array $right) {
            $leftOrder = (int) ($left['order'] ?? 0);
            $rightOrder = (int) ($right['order'] ?? 0);
            if ($leftOrder !== $rightOrder) {
                if ($leftOrder === 0) {
                    return 1;
                }
                if ($rightOrder === 0) {
                    return -1;
                }

                return $leftOrder <=> $rightOrder;
            }

            return strcasecmp((string) $left['title'], (string) $right['title']);
        });

        return $volumes;
    }

    public function setWordsOrder(string $kind, string $subject, int $sortOrder): void
    {
        BlogPost::ensureVisibilityColumn();
        $subject = trim($subject);
        $sortOrder = max(0, min(999, $sortOrder));
        if (!in_array($kind, ['post', 'volume'], true) || $subject === '') {
            throw new \InvalidArgumentException('Choose a blog post or a volume.');
        }

        if ($kind === 'post') {
            $updated = BlogPost::query()->where('id', $subject)->update(['wordsOrder' => $sortOrder]);
            if ($updated === 0) {
                throw new ModelNotFoundException('Blog post not found');
            }
        } else {
            $match = collect($this->listVolumes())->first(fn (array $volume) => $volume['slug'] === $subject);
            if (!$match) {
                throw new ModelNotFoundException('Volume not found');
            }
            BlogPost::query()
                ->whereRaw('LOWER(volume) = ?', [mb_strtolower((string) $match['title'])])
                ->update(['volumeOrder' => $sortOrder]);
        }

        $this->invalidateListCaches();
        $this->invalidateRecentCaches();
    }

    private function compareCatalogOrder(int $leftOrder, int $rightOrder, int $fallback): int
    {
        if ($leftOrder === $rightOrder) {
            return $fallback;
        }
        if ($leftOrder === 0) {
            return 1;
        }
        if ($rightOrder === 0) {
            return -1;
        }

        return $leftOrder <=> $rightOrder;
    }

    /**
     * @return array<string, mixed>
     */
    public function findVolume(string $slug, string $audience): array
    {
        BlogPost::ensureVisibilityColumn();
        $query = BlogPost::query()->whereNotNull('volume')->where('volume', '!=', '');
        $this->applyAudience($query, $audience, false);

        $matches = $query->get()->filter(function (BlogPost $post) use ($slug) {
            return Str::slug((string) $post->volume) === $slug;
        })->sort(function (BlogPost $left, BlogPost $right) {
            $order = ((int) $left->chapterOrder) <=> ((int) $right->chapterOrder);
            return $order !== 0 ? $order : ((int) $left->id) <=> ((int) $right->id);
        })->values();

        if ($matches->isEmpty()) {
            throw new ModelNotFoundException("Volume {$slug} not found");
        }

        $withCounts = $audience === 'admin';

        return $this->summarizeVolume((string) $matches->first()->volume, $matches->all(), $withCounts) + [
            'chapters' => $matches->map(fn (BlogPost $post) => $this->summarizePost($post, $withCounts))->values()->all(),
        ];
    }

    /**
     * @param array<int, int|string> $ids
     */
    public function reorderVolume(string $volume, array $ids): void
    {
        BlogPost::ensureVisibilityColumn();
        $name = trim($volume);
        if ($name === '') {
            return;
        }

        $key = mb_strtolower($name);
        foreach (array_values($ids) as $index => $id) {
            BlogPost::query()
                ->where('id', $id)
                ->whereRaw('LOWER(volume) = ?', [$key])
                ->update(['chapterOrder' => $index + 1]);
        }

        $this->invalidateListCaches();
        $this->invalidateRecentCaches();
    }

    /**
     * Rename a volume and replace the description shared by its chapters.
     *
     * @return array<string, mixed>
     */
    public function updateVolume(string $current, string $title, ?string $description): array
    {
        BlogPost::ensureVisibilityColumn();
        $current = trim($current);
        $title = trim($title);
        if ($current === '' || $title === '') {
            throw new \InvalidArgumentException('A volume needs a title.');
        }

        $title = mb_substr($title, 0, 160);
        $description = trim((string) $description);
        $description = $description === '' ? null : mb_substr($description, 0, 5000);
        $key = mb_strtolower($current);

        $exists = BlogPost::query()->whereRaw('LOWER(volume) = ?', [$key])->exists();
        if (!$exists) {
            throw new ModelNotFoundException("Volume {$current} not found");
        }

        $newKey = mb_strtolower($title);
        if ($newKey !== $key) {
            $conflict = BlogPost::query()->whereRaw('LOWER(volume) = ?', [$newKey])->exists();
            if ($conflict) {
                throw new \InvalidArgumentException('A volume with that title already exists.');
            }
        }

        BlogPost::query()->whereRaw('LOWER(volume) = ?', [$key])->update([
            'volume' => $title,
            'volumeDescription' => $description,
        ]);

        $oldSlug = Str::slug($current);
        $newSlug = Str::slug($title);
        if ($oldSlug !== $newSlug) {
            HomeFeatureSchema::ensure();
            HomeFeature::query()->where('kind', 'volume')->where('subject', $oldSlug)->update([
                'subject' => $newSlug,
            ]);
        }

        $this->invalidateListCaches();
        $this->invalidateRecentCaches();

        $match = $this->listVolumes($title)[0] ?? null;
        if (!$match) {
            throw new ModelNotFoundException("Volume {$title} not found");
        }

        return $match;
    }

    /**
     * The previous and next readable posts, in Words order.
     * Chapters stay in their volume order.
     *
     * @return array{previous: ?array{title: string, href: string}, next: ?array{title: string, href: string}}
     */
    public function readingNeighbors(BlogPost $post, string $audience): array
    {
        BlogPost::ensureVisibilityColumn();
        $query = BlogPost::query();
        $this->applyAudience($query, $audience, false);
        $sequence = $this->flatReadingOrder($query->get());

        $index = null;
        foreach ($sequence as $position => $item) {
            if ((int) $item->id === (int) $post->id) {
                $index = $position;
                break;
            }
        }

        $link = function (?BlogPost $item): ?array {
            if (!$item) {
                return null;
            }

            return [
                'title' => $item->title,
                'href' => '/blog/' . $item->id,
            ];
        };

        return [
            'previous' => $index !== null && $index > 0 ? $link($sequence[$index - 1]) : null,
            'next' => $index !== null && $index < count($sequence) - 1 ? $link($sequence[$index + 1]) : null,
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, BlogPost> $posts
     * @return array<int, BlogPost>
     */
    private function flatReadingOrder($posts): array
    {
        $blocks = [];
        $volumes = [];

        foreach ($posts as $post) {
            $volume = trim((string) ($post->volume ?? ''));
            $stamp = $this->sortStamp($post);
            if ($volume === '') {
                $blocks[] = ['sort' => $stamp, 'posts' => [$post]];
                continue;
            }

            $key = mb_strtolower($volume);
            if (!isset($volumes[$key])) {
                $volumes[$key] = ['sort' => 0, 'posts' => []];
            }
            $volumes[$key]['posts'][] = $post;
            if ($stamp >= $volumes[$key]['sort']) {
                $volumes[$key]['sort'] = $stamp;
            }
        }

        foreach ($volumes as $volume) {
            usort($volume['posts'], function (BlogPost $left, BlogPost $right) {
                $order = ((int) $left->chapterOrder) <=> ((int) $right->chapterOrder);
                return $order !== 0 ? $order : ((int) $left->id) <=> ((int) $right->id);
            });
            $blocks[] = $volume;
        }

        usort($blocks, fn ($left, $right) => $right['sort'] <=> $left['sort']);

        $sequence = [];
        foreach ($blocks as $block) {
            foreach ($block['posts'] as $item) {
                $sequence[] = $item;
            }
        }

        return $sequence;
    }

    /**
     * Stories chosen for the home page. An empty selection falls back to the latest three.
     *
     * @return array{data: array<int, mixed>, selection: array<int, array{kind: string, subject: string, sortOrder: int}>}
     */
    public function homePayload(string $audience): array
    {
        HomeFeatureSchema::ensure();
        $selection = HomeFeature::query()->orderBy('sortOrder')->get()->map(fn (HomeFeature $row) => [
            'kind' => $row->kind,
            'subject' => $row->subject,
            'sortOrder' => (int) $row->sortOrder,
        ])->all();

        if ($selection === []) {
            $fallback = $this->findAll(1, 3, $audience, false);

            return [
                'data' => $fallback['data'],
                'selection' => [],
            ];
        }

        $data = [];
        foreach ($selection as $row) {
            $card = $this->homeCard($row['kind'], $row['subject'], $audience);
            if ($card) {
                $data[] = $card;
            }
        }

        $ordered = array_filter($data, fn (array $card) => $this->catalogOrder($card) > 0);
        if ($ordered !== []) {
            usort($data, function (array $left, array $right) {
                return $this->compareCatalogOrder(
                    $this->catalogOrder($left),
                    $this->catalogOrder($right),
                    0
                );
            });
        }

        return [
            'data' => $data,
            'selection' => $selection,
        ];
    }

    public function placeOnHome(string $kind, string $subject, ?int $sortOrder): array
    {
        HomeFeatureSchema::ensure();
        $subject = trim($subject);
        if (!in_array($kind, ['post', 'volume'], true) || $subject === '') {
            throw new \InvalidArgumentException('Choose a blog post or a volume.');
        }
        $this->assertHomeSubject($kind, $subject);

        $existing = HomeFeature::query()->where('kind', $kind)->where('subject', $subject)->first();
        if ($sortOrder === null) {
            $existing?->delete();
            $this->compactHomeOrder();

            return $this->homePayload('admin');
        }

        $sortOrder = max(1, min(3, $sortOrder));
        if (!$existing && HomeFeature::query()->count() >= 3) {
            throw new \InvalidArgumentException('The home page shows at most 3 stories.');
        }

        $conflict = HomeFeature::query()
            ->where('sortOrder', $sortOrder)
            ->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))
            ->first();

        if ($existing) {
            if ($conflict) {
                $conflict->sortOrder = $existing->sortOrder;
                $conflict->save();
            }
            $existing->sortOrder = $sortOrder;
            $existing->save();
        } else {
            if ($conflict) {
                $used = HomeFeature::query()->pluck('sortOrder')->all();
                $free = collect([1, 2, 3])->first(fn ($order) => !in_array($order, $used, true));
                if ($free) {
                    $conflict->sortOrder = $free;
                    $conflict->save();
                }
            }
            HomeFeature::create([
                'kind' => $kind,
                'subject' => $subject,
                'sortOrder' => $sortOrder,
            ]);
        }

        return $this->homePayload('admin');
    }

    private function catalogOrder(array $card): int
    {
        if (($card['type'] ?? '') === 'volume') {
            return (int) ($card['volumeOrder'] ?? 0);
        }

        return (int) ($card['wordsOrder'] ?? 0);
    }

    private function assertHomeSubject(string $kind, string $subject): void
    {
        if ($kind === 'post') {
            if (!BlogPost::query()->where('id', $subject)->exists()) {
                throw new ModelNotFoundException('Blog post not found');
            }

            return;
        }

        $match = collect($this->listVolumes())->first(fn (array $volume) => $volume['slug'] === $subject);
        if (!$match) {
            throw new ModelNotFoundException('Volume not found');
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function homeCard(string $kind, string $subject, string $audience): ?array
    {
        if ($kind === 'post') {
            $query = BlogPost::query()->where('id', $subject);
            $this->applyAudience($query, $audience, false);
            $post = $query->first();

            return $post ? $this->summarizePost($post, false) : null;
        }

        try {
            $volume = $this->findVolume($subject, $audience);
        } catch (ModelNotFoundException) {
            return null;
        }

        unset($volume['chapters']);

        return $volume;
    }

    private function compactHomeOrder(): void
    {
        $rows = HomeFeature::query()->orderBy('sortOrder')->get();
        foreach ($rows as $index => $row) {
            $order = $index + 1;
            if ((int) $row->sortOrder !== $order) {
                $row->sortOrder = $order;
                $row->save();
            }
        }
    }

    /**
     * Public readers get published public posts.
     * Logged-in guests also get published private posts.
     * The admin manager gets drafts and archived posts too.
     */
    private function applyAudience($query, string $audience, bool $includeDrafts): void
    {
        if ($includeDrafts) {
            return;
        }

        $query->where('status', 'published');

        if ($audience === 'admin' || $audience === 'member') {
            return;
        }

        $query->where(function ($builder) {
            $builder->where('visibility', 'public')->orWhereNull('visibility');
        });
    }
}
