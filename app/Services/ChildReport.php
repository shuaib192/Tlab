<?php

namespace App\Services;

use App\Models\Achievement;
use App\Models\ChildProfile;
use App\Models\ClassSession;
use App\Models\Streak;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Builds everything the app shows about one child. */
class ChildReport
{
    public const TIMEZONE = 'Africa/Lagos';

    public function build(ChildProfile $child, bool $forParent): array
    {
        $child->load([
            'enrollments' => fn ($q) => $q->whereIn('status', ['active', 'completed']),
            'enrollments.course.club',
            'enrollments.course.teacher',
            'enrollments.course.modules.lessons' => fn ($q) => $q->where('is_published', true)->orderBy('sort_order')->orderBy('id'),
            'enrollments.course.modules.lessons.assessment.questions',
            'enrollments.course.modules.lessons.assignments' => fn ($q) => $q->where('is_published', true),
            'assessmentAttempts.assessment',
            'assignmentSubmissions.assignment',
            'achievements',
            'certificates',
        ]);

        $done = $child->completedLessonIds();
        $courses = $child->enrollments->pluck('course')->filter()->unique('id')->values();

        $data = [
            'id' => $child->id,
            'name' => $child->name,
            'username' => $child->username,
            'age' => $child->age,
            'xp' => (int) $child->xp,
            'streak' => $this->streak($child),
            'minutes' => $this->minutesThisWeek($child),
            'courses' => $courses->map(fn ($course) => $this->course($course, $child, $done))->all(),
            'projects' => $courses->flatMap(fn ($course) => $this->projects($course, $child))->values()->all(),
            'classes' => $this->classes($child),
            'awards' => $this->awards($child),
            'certificates' => $child->certificates->map(fn ($c) => [
                'title' => $c->title,
                'date' => optional($c->issued_at)->format('Y-m-d') ?? $c->created_at?->format('Y-m-d'),
                'url' => route('certificate.verify', $c->certificate_id),
            ])->all(),
        ];

        return $forParent ? $data + [
            'attendance' => $this->attendance($child),
            'feed' => $this->feed($child),
        ] : $data;
    }

    /** A streak only counts while the last activity was today or yesterday. */
    private function streak(ChildProfile $child): int
    {
        $streak = Streak::where('child_profile_id', $child->id)->first();
        $alive = $streak?->last_activity_date?->gte(now()->subDay()->startOfDay());

        return $alive ? (int) $streak->current_streak : 0;
    }

    /** Length of the lessons finished on each day of this week, Monday first. */
    private function minutesThisWeek(ChildProfile $child): array
    {
        $monday = now(self::TIMEZONE)->startOfWeek();
        $week = array_fill(0, 7, 0);
        $child->lessonCompletions()->where('created_at', '>=', $monday->copy()->utc())->get()
            ->each(function ($c) use (&$week) {
                $week[$c->created_at->copy()->setTimezone(self::TIMEZONE)->dayOfWeekIso - 1] += $c->minutes;
            });

        return $week;
    }

    private function course($course, ChildProfile $child, array $done): array
    {
        $lessons = $course->modules->flatMap->lessons;
        $quizIds = $lessons->pluck('assessment.id')->filter();
        $best = $child->assessmentAttempts->whereIn('assessment_id', $quizIds)->where('total', '>', 0)
            ->groupBy('assessment_id')->map(fn ($tries) => $tries->max(fn ($a) => $a->score / $a->total * 100));

        return [
            'id' => $course->id,
            'title' => $course->title,
            'club' => $course->club?->name ?? 'Teehive',
            'teacher' => $course->teacher?->name,
            'quiz_average' => $best->isEmpty() ? null : (int) round($best->avg()),
            'lessons' => $lessons->map(fn ($lesson) => [
                'id' => $lesson->id,
                'title' => $lesson->title,
                'minutes' => LessonProgress::minutes($lesson),
                'body' => (string) $lesson->content,
                'video_url' => Str::startsWith((string) $lesson->video_url, 'https://') ? $lesson->video_url : null,
                'done' => in_array($lesson->id, $done),
                // Correct answers stay on the server until the quiz is handed in.
                'quiz' => $lesson->assessment ? $lesson->assessment->questions->map(fn ($q) => [
                    'id' => $q->id,
                    'text' => $q->question,
                    'options' => $q->type === 'multiple_choice' ? array_values((array) $q->options) : [],
                ])->all() : [],
            ])->values()->all(),
        ];
    }

    private function projects($course, ChildProfile $child): Collection
    {
        return $course->modules->flatMap->lessons->flatMap->assignments->map(function ($assignment) use ($course, $child) {
            $sent = $child->assignmentSubmissions->firstWhere('assignment_id', $assignment->id);

            return [
                'id' => $assignment->id,
                'title' => $assignment->title,
                'instructions' => $assignment->instructions,
                'course' => $course->title,
                'due' => $assignment->due_date?->format('Y-m-d'),
                'status' => match ($sent?->status) {
                    null, 'sent_back', 'returned_for_revision', 'rejected' => 'todo',
                    'awaiting_parent' => 'waiting_parent',
                    'graded', 'approved' => 'graded',
                    default => 'submitted',
                },
                'submission_id' => $sent?->id,
                'score' => $sent?->score !== null && $assignment->max_score > 0
                    ? (int) round($sent->score / $assignment->max_score * 100) : null,
                'feedback' => $sent?->feedback,
                'text' => $sent?->submission_text,
                'link' => $sent?->link_url,
                'files' => collect($sent?->files_json ?? [])->map(fn ($f) => [
                    'name' => $f['name'],
                    'url' => url('/storage/'.$f['path']),
                ])->all(),
            ];
        });
    }

    private function classes(ChildProfile $child): array
    {
        return ClassSession::with('course.club')
            ->whereIn('cohort_id', $child->enrollments->where('status', 'active')->pluck('cohort_id')->filter())
            ->whereDate('date', '>=', now(self::TIMEZONE)->toDateString())
            ->where('status', 'scheduled')
            ->orderBy('date')->orderBy('start_time')->take(10)->get()
            ->map(fn ($s) => [
                'title' => $s->title ?: $s->course?->title,
                'club' => $s->course?->club?->name ?? 'Teehive',
                'date' => $s->date->format('Y-m-d'),
                'start' => substr((string) $s->start_time, 0, 5),
                'end' => $s->end_time ? substr((string) $s->end_time, 0, 5) : null,
                'url' => Str::startsWith((string) $s->meeting_url, 'https://') ? $s->meeting_url : null,
            ])->all();
    }

    private function awards(ChildProfile $child): array
    {
        $earned = $child->achievements->pluck('id');

        return Achievement::orderBy('id')->get()->map(fn ($a) => [
            'slug' => $a->slug,
            'title' => $a->name,
            'how' => $a->description,
            'earned' => $earned->contains($a->id),
        ])->sortByDesc('earned')->values()->all();
    }

    private function attendance(ChildProfile $child): array
    {
        return $child->attendance()->with('session')->get()
            ->filter(fn ($a) => $a->session && $a->session->date->gte(now()->subYear()))
            ->map(fn ($a) => ['date' => $a->session->date->format('Y-m-d'), 'status' => $a->status])
            ->sortBy('date')->values()->all();
    }

    private function feed(ChildProfile $child): array
    {
        $since = now()->subDays(60);
        $item = fn ($kind, $title, $body, $at, $extra = []) => [
            'kind' => $kind, 'title' => $title, 'body' => (string) $body, 'at' => $at->toIso8601String(),
        ] + $extra;

        $items = collect();
        foreach ($child->checkIns()->with('recorder')->where('happened_at', '>=', $since)->get() as $c) {
            $in = $c->type === 'in';
            $body = $in ? "{$child->name} arrived." : "{$child->name} left.";
            $body .= $c->person ? ($in ? " Brought by {$c->person}." : " Collected by {$c->person}.") : '';
            $body .= $c->recorder ? " Recorded by {$c->recorder->name}." : '';
            $items->push($item($in ? 'check_in' : 'check_out', $in ? 'Checked in' : 'Checked out', $body, $c->happened_at));
        }
        foreach ($child->dailyReports()->with('teacher')->where('created_at', '>=', $since)->get() as $r) {
            $items->push($item('report', $r->teacher ? "Report from {$r->teacher->name}" : 'Class report', $r->body, $r->created_at));
        }
        foreach ($child->galleryPhotos()->with('course')->where('gallery_photos.created_at', '>=', $since)->get() as $p) {
            $items->push($item('photo', 'New class photo', $p->caption ?: $p->course?->title, $p->created_at, ['photo_id' => $p->id]));
        }
        foreach ($child->assessmentAttempts->where('status', 'passed')->where('created_at', '>=', $since) as $a) {
            $percent = $a->total > 0 ? round($a->score / $a->total * 100) : 0;
            $items->push($item('grade', "Quiz result: {$percent}%", $a->assessment?->title, $a->created_at));
        }
        foreach ($child->assignmentSubmissions->whereIn('status', ['graded', 'approved'])->where('updated_at', '>=', $since) as $s) {
            $items->push($item('grade', "Project marked: {$s->score}/{$s->assignment?->max_score}", $s->assignment?->title, $s->updated_at));
        }
        foreach ($child->achievements as $a) {
            $at = \Illuminate\Support\Carbon::parse($a->pivot->earned_at);
            if ($at->gte($since)) {
                $items->push($item('badge', "Badge earned: {$a->name}", $a->description, $at));
            }
        }

        return $items->sortByDesc('at')->take(60)->values()->all();
    }
}
