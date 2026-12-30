<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\ChildProfile;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\ModeratedUpload;
use App\Models\Notification;
use App\Models\SubmissionFile;
use App\Rules\AllowlistedUrl;
use App\Services\ChildReport;
use App\Services\LessonProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StudentController extends Controller
{
    public function home(Request $request, ChildReport $report)
    {
        return ['child' => $report->build($request->user(), false)];
    }

    public function completeLesson(Request $request, Lesson $lesson, LessonProgress $progress)
    {
        $data = $request->validate(['answers' => 'array']);
        $child = $request->user();
        abort_unless($lesson->is_published, 404);
        $this->ensureEnrolled($child, $lesson->module->course);

        // Lessons open one after the other, as they do on screen.
        $order = Lesson::query()->select('lessons.id')->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->where('modules.course_id', $lesson->module->course_id)->where('lessons.is_published', true)
            ->orderBy('modules.sort_order')->orderBy('modules.id')->orderBy('lessons.sort_order')->orderBy('lessons.id')
            ->pluck('id')->all();
        $before = array_slice($order, 0, (int) array_search($lesson->id, $order));
        abort_if(array_diff($before, $child->completedLessonIds()), 422, 'Finish the earlier lessons first.');

        $rank = $child->rank;

        return DB::transaction(function () use ($child, $lesson, $progress, $data, $rank) {
            ChildProfile::whereKey($child->id)->lockForUpdate()->first(); // two taps must not earn XP twice
            $quiz = $lesson->assessment;
            $hasQuiz = $quiz && $quiz->questions->isNotEmpty();
            $result = $hasQuiz
                ? $progress->submitQuiz($child, $quiz, $data['answers'] ?? [])
                : ['correct' => 0, 'passed' => true, 'xp' => 0, 'results' => []];

            if ($result['passed']) {
                $result['xp'] += $progress->complete($child, $lesson, ! $hasQuiz);
            }
            $child->refresh();

            return [
                'passed' => $result['passed'],
                'correct' => $result['correct'],
                'questions' => count($result['results']),
                'xp' => $result['xp'],
                'new_rank' => $child->rank === $rank ? null : $child->rank,
                // Answers are only shown once the child has passed.
                'review' => $result['passed'] ? collect($result['results'])->map(fn ($r) => $r['correct_answer'])->all() : (object) [],
            ];
        });
    }

    public function submitProject(Request $request, Assignment $assignment)
    {
        $child = $request->user();
        abort_unless($assignment->is_published && $assignment->lesson?->is_published, 404);
        $this->ensureEnrolled($child, $assignment->lesson->module->course);

        $data = $request->validate([
            'text' => 'nullable|string|max:50000|required_without_all:link,file',
            'link' => ['nullable', 'url', 'max:500', new AllowlistedUrl],
            'file' => 'nullable|file|mimes:pdf,docx,pptx,xlsx,jpg,jpeg,png,zip|max:25600',
        ], ['text.required_without_all' => 'Add a photo, file, link or note first.']);

        $existing = AssignmentSubmission::where('assignment_id', $assignment->id)->where('child_profile_id', $child->id)->first();
        abort_if($existing && ! in_array($existing->status, ['sent_back', 'returned_for_revision', 'rejected', 'awaiting_parent']),
            422, 'This project is already with your teacher.');

        $files = [];
        if ($file = $request->file('file')) {
            $path = $file->store('submissions/'.$child->id, 'public');
            $files[] = ['path' => $path, 'name' => $file->getClientOriginalName(), 'size' => $file->getSize(), 'mime' => $file->getMimeType()];
        }

        $submission = AssignmentSubmission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'child_profile_id' => $child->id],
            [
                'version' => ($existing->version ?? 0) + 1,
                'submission_text' => $data['text'] ?? null,
                'link_url' => $data['link'] ?? null,
                'files_json' => $files ?: null,
                'file_url' => $files ? Storage::url($files[0]['path']) : null,
                'status' => 'awaiting_parent',
                'submitted_at' => now(),
                'submitted_late' => $assignment->due_date && now()->gt($assignment->due_date->copy()->endOfDay()),
            ]
        );

        foreach ($files as $f) {
            SubmissionFile::create(['submission_id' => $submission->id, 'file_path' => $f['path'],
                'file_name' => $f['name'], 'file_size' => $f['size'], 'file_mime' => $f['mime']]);
            ModeratedUpload::create(['child_profile_id' => $child->id, 'file_url' => Storage::url($f['path']),
                'file_name' => $f['name'], 'file_type' => $f['mime'], 'file_size' => $f['size'], 'status' => 'pending']);
        }

        if (! $existing) {
            $child->awardXp(15, "Submitted project: {$assignment->title}");
        }
        Notification::create([
            'user_id' => $child->user_id, 'type' => 'approval', 'title' => 'Your approval is needed',
            'body' => "{$child->name} wants to submit \"{$assignment->title}\".",
            'link' => route('parent.children.show', $child),
        ]);

        return response()->json(['status' => 'waiting_parent'], 201);
    }

    private function ensureEnrolled(ChildProfile $child, Course $course): void
    {
        abort_unless($child->enrollments()->where('course_id', $course->id)->whereIn('status', ['active', 'completed'])->exists(), 404);
    }
}
