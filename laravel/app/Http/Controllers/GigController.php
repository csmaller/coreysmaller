<?php

namespace App\Http\Controllers;

use App\Models\Gig;
use App\Services\GigService;
use App\Support\GigSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GigController extends Controller
{
    public function __construct(private GigService $gigs)
    {
    }

    public function index(): JsonResponse
    {
        $list = $this->gigs->list();

        return response()->json([
            'upcoming' => $list['upcoming'],
            'archive' => $list['archive'],
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);

        $created = $this->gigs->create($data, $request->file('flyer'));
        $body = [
            'data' => $created['gig'],
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ];
        if ($created['instagram']) {
            $body['instagram'] = $created['instagram'];
        }

        return response()->json($body);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $gig = $this->find($id);
        if (!$gig) {
            return $this->missing();
        }

        return response()->json([
            'data' => $this->gigs->update($gig, $this->validated($request), $request->file('flyer')),
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $gig = $this->find($id);
        if (!$gig) {
            return $this->missing();
        }

        $this->gigs->delete($gig);

        return response()->json([
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'startsAt' => ['required', 'date_format:H:i'],
            'endsAt' => ['required', 'date_format:H:i'],
            'venue' => ['required', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'flyer' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,gif,pdf', 'max:8192'],
        ]);
    }

    private function find(int $id): ?Gig
    {
        GigSchema::ensure();

        return Gig::query()->find($id);
    }

    private function missing(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Gig not found.',
            'statusCode' => 404,
            'timestamp' => now()->toIso8601String(),
        ], 404);
    }
}
