<?php

namespace App\Http\Controllers\Api;

use App\Enums\ParseStatus;
use App\Enums\SkillSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Resumes\SaveExtractionRequest;
use App\Http\Requests\Resumes\UploadResumeRequest;
use App\Http\Resources\ResumeResource;
use App\Jobs\ParseResumeJob;
use App\Models\ApplicantProfile;
use App\Models\Resume;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ResumeController extends Controller
{
    private const MAX_RESUMES = 10;

    // An extraction that has been waiting longer than this is considered stuck and may be started again.
    private const STALE_MINUTES = 15;

    public function index(Request $request): AnonymousResourceCollection
    {
        $resumes = Resume::query()->with('extraction')->visibleTo($request->user())->orderByDesc('id')->get();

        return ResumeResource::collection($resumes);
    }

    public function upload(UploadResumeRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('create', Resume::class);

        $profile = $user->applicantProfile()->firstOrCreate([]);

        if ($profile->resumes()->count() >= self::MAX_RESUMES) {
            throw ValidationException::withMessages(['file' => ['You can keep up to '.self::MAX_RESUMES.' resumes. Delete one to upload another.']]);
        }

        $file = $request->file('file');
        $kind = $request->inspected();
        $hash = hash_file('sha256', (string) $file->getRealPath());

        if ($profile->resumes()->where('sha256', $hash)->exists()) {
            throw ValidationException::withMessages(['file' => ['You already uploaded this file.']]);
        }

        // The stored name is random and never contains the original name.
        $name = Str::uuid()->toString().'.'.$kind['extension'];
        $directory = 'resumes/'.$user->id;
        $stored = Storage::disk('local')->putFileAs($directory, $file, $name);
        abort_if($stored === false, 500, 'The file could not be saved.');

        try {
            $resume = DB::transaction(function () use ($profile, $file, $kind, $hash, $stored) {
                $resume = new Resume([
                    'original_name' => $this->displayName($file->getClientOriginalName(), $kind['extension']),
                    'stored_path' => $stored,
                    'mime' => $kind['type'],
                    'size' => $file->getSize(),
                    'sha256' => $hash,
                ]);
                $resume->forceFill(['applicant_profile_id' => $profile->id])->save();
                $resume->extraction()->create(['status' => ParseStatus::Pending]);

                return $resume;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }

        $this->queueParsing($resume);
        $audit->record('resume.uploaded', $user, $resume, [], ['size' => $resume->size]);

        return (new ResumeResource($resume->load('extraction')))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $id): ResumeResource
    {
        $user = $request->user();
        $resume = Resume::query()->with('extraction')->visibleTo($user)->findOrFail($id);
        Gate::authorize('view', $resume);

        $resource = new ResumeResource($resume);

        return $user->isApplicant() ? $resource : $resource->withoutExtraction();
    }

    public function parse(Request $request, int $id): JsonResponse
    {
        $resume = $this->ownResume($request->user(), $id);
        $extraction = $resume->extraction
            ?? $resume->extraction()->create(['status' => ParseStatus::Failed, 'error' => 'Not processed yet.']);

        abort_if($extraction->verified_at !== null, 409, 'This resume was already confirmed. Upload a new file to start again.');

        $inFlight = in_array($extraction->status, [ParseStatus::Pending, ParseStatus::Processing], true)
            && $extraction->updated_at->gt(now()->subMinutes(self::STALE_MINUTES));
        abort_if($inFlight, 409, 'This resume is already being processed.');

        $extraction->forceFill(['status' => ParseStatus::Pending, 'error' => null])->save();
        $this->queueParsing($resume);

        return (new ResumeResource($resume->load('extraction')))->response()->setStatusCode(202);
    }

    public function saveExtraction(SaveExtractionRequest $request, AuditLogger $audit, int $id): ResumeResource|JsonResponse
    {
        $user = $request->user();
        $resume = $this->ownResume($user, $id);
        $extraction = $resume->extraction;

        if ($extraction === null || $extraction->status !== ParseStatus::Parsed) {
            return response()->json(['message' => 'This resume has not finished processing.'], 409);
        }

        $data = $request->extraction();

        DB::transaction(function () use ($extraction, $resume, $data) {
            $extraction->forceFill(['structured' => $data, 'verified_at' => now()])->save();
            $this->rememberSkills($resume->applicantProfile, $data['skills']);
        });

        // The details themselves are personal data and are not copied into the audit log.
        $audit->record('resume.extraction_confirmed', $user, $resume, [], ['skills' => count($data['skills'])]);

        return new ResumeResource($resume->load('extraction'));
    }

    public function destroy(Request $request, AuditLogger $audit, int $id): Response
    {
        $user = $request->user();
        $resume = $this->ownResume($user, $id);

        abort_if($resume->isAttachedToApplication(), 409, 'This resume is attached to an application and cannot be deleted.');

        $path = $resume->stored_path;
        DB::transaction(fn () => $resume->forceDelete());
        Storage::disk('local')->delete($path);

        $audit->record('resume.deleted', $user, null, ['resume_id' => $id]);

        return response()->noContent();
    }

    public function download(Request $request, AuditLogger $audit, int $id): StreamedResponse|JsonResponse
    {
        $user = $request->user();
        $resume = Resume::query()->visibleTo($user)->findOrFail($id);
        Gate::authorize('view', $resume);

        $disk = Storage::disk('local');
        if (! $disk->exists($resume->stored_path)) {
            return response()->json(['message' => 'The file is no longer available.'], 404);
        }

        // Opening somebody else's resume is recorded. Opening your own is not.
        if (! $resume->isOwnedBy($user)) {
            $audit->record('resume.downloaded', $user, $resume);
        }

        return $disk->download($resume->stored_path, $resume->original_name, [
            'Content-Type' => $resume->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function ownResume(User $user, int $id): Resume
    {
        $resume = Resume::query()->with(['extraction', 'applicantProfile'])->visibleTo($user)->findOrFail($id);
        Gate::authorize('manage', $resume);

        return $resume;
    }

    // If the queue itself is down, say so on the resume instead of leaving it "queued" forever.
    private function queueParsing(Resume $resume): void
    {
        try {
            ParseResumeJob::dispatch($resume->id);
        } catch (Throwable $e) {
            report($e);
            $resume->extraction()->update(['status' => ParseStatus::Failed->value, 'error' => 'Processing could not be started. Try again in a moment.']);
        }
    }

    /** @param  list<string>  $skills */
    private function rememberSkills(ApplicantProfile $profile, array $skills): void
    {
        foreach ($skills as $name) {
            $profile->skills()->firstOrCreate(['name' => $name], ['source' => SkillSource::Confirmed->value]);
        }
    }

    // What the person sees in their list: no folders, no odd characters, and an extension that matches the real type.
    private function displayName(string $original, string $extension): string
    {
        $base = (string) preg_replace('/[^\p{L}\p{N} ._()\-]+/u', '_', pathinfo($original, PATHINFO_FILENAME));
        $base = trim(mb_substr($base, 0, 120), " .");

        return ($base !== '' ? $base : 'resume').'.'.$extension;
    }
}