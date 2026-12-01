<?php

namespace App\Http\Controllers;

use App\Http\Requests\Contact\CreateContactSubmissionRequest;
use App\Mail\ContactMessage;
use App\Models\ContactSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class ContactController extends Controller
{
    public function store(CreateContactSubmissionRequest $request): JsonResponse
    {
        try {
            $submission = ContactSubmission::create($request->safe()->only(['name', 'email', 'message']));
        } catch (\Throwable $e) {
            // Query exception messages embed their bindings, so keep the sender's details out of the log.
            Log::error('Contact form submission could not be saved', [
                'exception' => get_class($e),
                'code' => $e->getCode(),
            ]);

            return $this->failureResponse();
        }

        try {
            $recipient = config('mail.contact_to');

            if (blank($recipient)) {
                throw new RuntimeException('CONTACT_TO_ADDRESS is not configured.');
            }

            Mail::to($recipient)->send(new ContactMessage(
                $submission->name,
                $submission->email,
                $submission->message,
                $submission->createdAt,
            ));
        } catch (\Throwable $e) {
            Log::error('Contact form mail failed', [
                'submissionId' => $submission->id,
                'error' => $e->getMessage(),
            ]);

            return $this->failureResponse();
        }

        return response()->json([
            'success' => true,
            'statusCode' => 201,
            'message' => 'Message sent.',
            'timestamp' => now()->toIso8601String(),
        ], 201);
    }

    public function index(): JsonResponse
    {
        ContactSubmission::ensureSchema();

        $messages = ContactSubmission::query()
            ->orderByDesc('createdAt')
            ->limit(100)
            ->get()
            ->map(fn (ContactSubmission $submission) => $this->payload($submission))
            ->values();

        return response()->json([
            'data' => $messages,
            'unread' => ContactSubmission::whereNull('readAt')->count(),
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        ContactSubmission::ensureSchema();

        if (!ctype_digit($id)) {
            return $this->missingMessage();
        }

        $submission = ContactSubmission::find($id);
        if (!$submission) {
            return $this->missingMessage();
        }

        if ($submission->readAt === null) {
            $submission->readAt = now();
            $submission->save();
        }

        return $this->unreadResponse($this->payload($submission));
    }

    public function markReadMany(Request $request): JsonResponse
    {
        ContactSubmission::ensureSchema();
        $ids = $this->messageIds($request);

        ContactSubmission::query()
            ->whereIn('id', $ids)
            ->whereNull('readAt')
            ->update(['readAt' => now()]);

        return $this->unreadResponse();
    }

    public function destroyMany(Request $request): JsonResponse
    {
        ContactSubmission::ensureSchema();
        $ids = $this->messageIds($request);

        ContactSubmission::query()->whereIn('id', $ids)->delete();

        return $this->unreadResponse();
    }

    private function payload(ContactSubmission $submission): array
    {
        return [
            'id' => $submission->id,
            'name' => $submission->name,
            'email' => $submission->email,
            'message' => $submission->message,
            'createdAt' => $submission->createdAt?->toIso8601String(),
            'read' => $submission->readAt !== null,
        ];
    }

    private function messageIds(Request $request): array
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        return array_values(array_unique(array_map('intval', $validated['ids'])));
    }

    private function unreadResponse(?array $data = null): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'unread' => ContactSubmission::whereNull('readAt')->count(),
            'success' => true,
            'statusCode' => 200,
            'timestamp' => now()->toIso8601String(),
        ]);
    }

    private function missingMessage(): JsonResponse
    {
        return response()->json([
            'statusCode' => 404,
            'message' => 'Message not found.',
            'timestamp' => now()->toIso8601String(),
        ], 404);
    }

    private function failureResponse(): JsonResponse
    {
        return response()->json([
            'statusCode' => 500,
            'message' => 'Sorry, your message could not be sent. Please try again.',
            'timestamp' => now()->toIso8601String(),
        ], 500);
    }
}
