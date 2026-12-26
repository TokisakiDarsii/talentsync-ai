<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Applications\StoreNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Application;
use App\Models\RecruiterNote;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

// Notes are private to recruiters. Applicants never receive them.
class ApplicationNoteController extends Controller
{
    public function index(Request $request, int $id): JsonResponse
    {
        $application = $this->find($request, $id);
        Gate::authorize('viewNotes', $application);

        return response()->json([
            'data' => NoteResource::collection($application->notes()->with('author')->get())->resolve($request),
        ]);
    }

    public function store(StoreNoteRequest $request, AuditLogger $audit, int $id): JsonResponse
    {
        $user = $request->user();
        $application = $this->find($request, $id);
        Gate::authorize('addNote', $application);

        $note = new RecruiterNote(['body' => $request->validated('body')]);
        $note->forceFill(['application_id' => $application->id, 'author_id' => $user->id])->save();
        $note->load('author');

        // The text of a private note is not copied into the audit log.
        $audit->record('application.note_added', $user, $application, [], ['note_id' => $note->id]);

        return response()->json(['data' => NoteResource::make($note)->resolve($request)], 201);
    }

    private function find(Request $request, int $id): Application
    {
        return Application::query()->with('jobPosting')->visibleTo($request->user())->findOrFail($id);
    }
}