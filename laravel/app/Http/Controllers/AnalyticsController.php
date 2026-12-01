<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function __construct(private AnalyticsService $analytics)
    {
    }

    public function store(Request $request): JsonResponse
    {
        $path = $request->input('path');

        if (!is_string($path) || !preg_match('#^/[A-Za-z0-9/_-]{0,200}$#', $path)) {
            return response()->json([
                'statusCode' => 400,
                'message' => 'A site path is required.',
                'timestamp' => now()->toIso8601String(),
            ], 400);
        }

        if (!str_starts_with($path, '/admin') && $path !== '/login') {
            $source = null;
            if ($request->exists('referrer') || $request->exists('utmSource')) {
                $source = $this->analytics->classifySource(
                    $request->input('referrer'),
                    $request->input('utmSource'),
                    $request->getHost(),
                );
            }
            $this->analytics->record($path, $source);
        }

        return response()->json([
            'success' => true,
            'statusCode' => 201,
            'timestamp' => now()->toIso8601String(),
        ], 201);
    }

    public function storeEvent(Request $request): JsonResponse
    {
        $name = $request->input('name');
        $allowed = ['epk', 'song-list'];

        if (!is_string($name) || !in_array($name, $allowed, true)) {
            return response()->json([
                'statusCode' => 400,
                'message' => 'An event name is required.',
                'timestamp' => now()->toIso8601String(),
            ], 400);
        }

        $this->analytics->recordEvent($name);

        return response()->json([
            'success' => true,
            'statusCode' => 201,
            'timestamp' => now()->toIso8601String(),
        ], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $raw = $request->query('days', '7');
        if (!is_scalar($raw) || !in_array((string) $raw, ['1', '7', '30'], true)) {
            return response()->json([
                'statusCode' => 400,
                'message' => 'Choose 1, 7, or 30 days.',
                'timestamp' => now()->toIso8601String(),
            ], 400);
        }

        return response()->json([
            'data' => $this->analytics->summary((int) $raw),
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
