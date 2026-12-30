<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Mail\TeacherFeedback;
use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ChildProfile;
use App\Models\ClassSession;
use App\Models\Cohort;
use App\Models\CommunicationLog;
use App\Models\Course;
use App\Models\LiveSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $courses = $user->taughtCourses()->withCount(['cohorts', 'enrollments'])->get();
        $courseIds = $courses->pluck('id');

        $upcomingSessions = ClassSession::whereIn('course_id', $courseIds)
            ->whereDate('date', '>=', now())
            ->with(['course', 'cohort'])
            ->orderBy('date')
            ->orderBy('start_time')
            ->take(10)
            ->get();

        $totalStudents = 0;
        $activeCohorts = 0;
        foreach ($courses as $course) {
            $totalStudents += $course->enrollments_count;
            $activeCohorts += $course->cohorts_count;
        }

        $todaySessions = ClassSession::whereIn('course_id', $courseIds)
            ->whereDate('date', now())
            ->with(['course', 'cohort'])
            ->orderBy('start_time')
            ->get();

        return view('teacher.dashboard', compact(
            'courses', 'upcomingSessions', 'totalStudents', 'activeCohorts', 'todaySessions'
        ));
    }

    public function courses()
    {
        $courses = auth()->user()->taughtCourses()->withCount(['cohorts', 'enrollments'])->get();

        return view('teacher.courses', compact('courses'));
    }

    public function course(Course $course)
    {
        $this->authorizeTeach($course);

        $course->loadCount(['cohorts', 'enrollments']);
        $cohorts = $course->cohorts()->withCount(['children', 'sessions'])->get();

        $assignments = Assignment::whereHas('lesson.module', function ($q) use ($course) {
            $q->where('course_id', $course->id);
        })->withCount('submissions')->get();

        $liveSessions = LiveSession::where(function ($q) use ($course) {
            $q->where('course_id', $course->id)
                ->orWhereHas('classSession', fn ($q) => $q->where('course_id', $course->id));
        })->orderByDesc('scheduled_at')->get();

        return view('teacher.course', compact('course', 'cohorts', 'assignments', 'liveSessions'));
    }

    public function cohort(Cohort $cohort)
    {
        $this->authorizeTeach($cohort->course);

        $cohort->load(['course', 'children' => function ($q) {
            $q->with(['enrollments' => function ($q) use ($cohort) {
                $q->where('cohort_id', $cohort->id);
            }]);
        }]);

        $sessions = $cohort->sessions()->orderBy('date')->get();

        $attendanceSummary = [];
        foreach ($cohort->children as $child) {
            $present = $child->attendance()->whereIn('session_id', $sessions->pluck('id'))->where('status', 'present')->count();
            $total = $sessions->count();
            $attendanceSummary[$child->id] = $total > 0 ? round(($present / $total) * 100) : 0;
        }

        return view('teacher.cohort', compact('cohort', 'sessions', 'attendanceSummary'));
    }

    public function session(ClassSession $session)
    {
        $this->authorizeTeach($session->course);

        $session->load(['course', 'cohort', 'attendance.child']);

        $students = $session->cohort->children()->orderBy('name')->get();

        $attendanceMap = $session->attendance->keyBy('child_profile_id');

        return view('teacher.session', compact('session', 'students', 'attendanceMap'));
    }

    public function markAttendance(Request $request, ClassSession $session)
    {
        $this->authorizeTeach($session->course);

        $validated = $request->validate([
            'attendance' => 'required|array',
            'attendance.*.status' => 'required|in:present,absent,late,excused',
            'attendance.*.notes' => 'nullable|string|max:255',
            'attendance.*.edit_reason' => 'nullable|string|max:500',
            'bulk_present' => 'nullable|boolean',
        ]);

        $bulkPresent = (bool) ($validated['bulk_present'] ?? false);

        foreach ($validated['attendance'] as $childId => $data) {
            $existing = Attendance::where('session_id', $session->id)
                ->where('child_profile_id', $childId)
                ->first();

            $isEdit = $existing && $existing->marked_at;
            $needsReason = $isEdit && $existing->isOlderThanHours(24);
            $oldStatus = $existing?->status;
            $newStatus = $data['status'];

            if ($needsReason && empty($data['edit_reason'])) {
                return back()->withErrors([
                    "attendance.{$childId}.edit_reason" => 'A reason is required to edit attendance after 24 hours.',
                ])->withInput();
            }

            $attrs = [
                'status' => $newStatus,
                'notes' => $data['notes'] ?? null,
                'marked_by' => auth()->id(),
            ];

            if ($isEdit) {
                $attrs['edited_at'] = now();
            }
            if ($needsReason) {
                $attrs['edit_reason'] = $data['edit_reason'];
            }

            $attendance = Attendance::updateOrCreate(
                [
                    'session_id' => $session->id,
                    'child_profile_id' => $childId,
                ],
                $attrs
            );

            if ($isEdit && $oldStatus !== $newStatus) {
                AuditLog::log(
                    Attendance::class,
                    $attendance->id,
                    'updated',
                    ['status' => $oldStatus, 'notes' => $existing->notes],
                    ['status' => $newStatus, 'notes' => $data['notes'] ?? null],
                    $data['edit_reason'] ?? null,
                );
            } elseif (! $isEdit) {
                AuditLog::log(
                    Attendance::class,
                    $attendance->id,
                    'created',
                    null,
                    ['status' => $newStatus, 'notes' => $data['notes'] ?? null],
                );
            }

            if (in_array($newStatus, ['present', 'late']) && ! $isEdit) {
                $child = ChildProfile::find($childId);
                if ($child) {
                    $child->awardXp(10, "Attended session: {$session->title}");
                }
            }
        }

        return redirect()->route('teacher.session', $session)
            ->with('success', 'Attendance saved.');
    }

    public function assignments(Course $course)
    {
        $this->authorizeTeach($course);

        $course->load(['modules.lessons.assignments' => function ($q) {
            $q->withCount('submissions');
        }]);

        $assignments = collect();
        foreach ($course->modules as $module) {
            foreach ($module->lessons as $lesson) {
                foreach ($lesson->assignments as $a) {
                    $assignments->push($a);
                }
            }
        }

        return view('teacher.assignments', compact('course', 'assignments'));
    }

    public function createAssignment(Course $course)
    {
        $this->authorizeTeach($course);
        $course->load('modules.lessons');

        return view('teacher.assignments-create', compact('course'));
    }

    public function storeAssignment(Request $request, Course $course)
    {
        $this->authorizeTeach($course);

        $data = $request->validate([
            'lesson_id' => 'required|exists:lessons,id',
            'title' => 'required|string|max:255',
            'instructions' => 'nullable|string',
            'type' => 'required|in:file,link,both,canvas',
            'max_score' => 'required|integer|min:1|max:9999',
            'due_date' => 'nullable|date',
            'is_published' => 'nullable|boolean',
        ]);

        $lesson = \App\Models\Lesson::findOrFail($data['lesson_id']);
        if ($lesson->module->course_id !== $course->id) {
            return back()->withErrors(['lesson_id' => 'Lesson does not belong to this course.']);
        }

        $published = ($data['is_published'] ?? false);

        Assignment::create([
            'lesson_id' => $data['lesson_id'],
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'type' => $data['type'],
            'max_score' => $data['max_score'],
            'due_date' => $data['due_date'] ?? null,
            'is_published' => $published,
            'published_at' => $published ? now() : null,
        ]);

        return redirect()->route('teacher.assignments', $course)
            ->with('success', 'Assignment created successfully.');
    }

    public function updateAssignment(Request $request, Assignment $assignment)
    {
        $course = $assignment->lesson->module->course;
        $this->authorizeTeach($course);

        $data = $request->validate([
            'lesson_id' => 'required|exists:lessons,id',
            'title' => 'required|string|max:255',
            'instructions' => 'nullable|string',
            'type' => 'required|in:file,link,both,canvas',
            'max_score' => 'required|integer|min:1|max:9999',
            'due_date' => 'nullable|date',
            'is_published' => 'nullable|boolean',
        ]);

        $lesson = \App\Models\Lesson::findOrFail($data['lesson_id']);
        if ($lesson->module->course_id !== $course->id) {
            return back()->withErrors(['lesson_id' => 'Lesson does not belong to this course.']);
        }

        $published = (bool) ($data['is_published'] ?? false);

        $assignment->update([
            'lesson_id' => $data['lesson_id'],
            'title' => $data['title'],
            'instructions' => $data['instructions'] ?? null,
            'type' => $data['type'],
            'max_score' => $data['max_score'],
            'due_date' => $data['due_date'] ?? null,
            'is_published' => $published,
            'published_at' => $published && ! $assignment->is_published ? now() : $assignment->published_at,
        ]);

        return redirect()->route('teacher.assignments', $course)
            ->with('success', 'Assignment updated successfully.');
    }

    public function destroyAssignment(Assignment $assignment)
    {
        $course = $assignment->lesson->module->course;
        $this->authorizeTeach($course);

        $assignment->delete();

        return redirect()->route('teacher.assignments', $course)
            ->with('success', 'Assignment deleted.');
    }

    public function grade(Assignment $assignment)
    {
        $course = $assignment->lesson->module->course;
        $this->authorizeTeach($course);

        $submissions = $assignment->submissions()->with(['child', 'files'])
            ->whereNotIn('status', ['awaiting_parent', 'sent_back'])->get();

        $allVersions = [];
        foreach ($submissions as $sub) {
            $versions = AssignmentSubmission::where('assignment_id', $assignment->id)
                ->where('child_profile_id', $sub->child_profile_id)
                ->orderByDesc('version')
                ->with('files')
                ->get();
            $allVersions[$sub->child_profile_id] = $versions;
        }

        return view('teacher.grade', compact('assignment', 'submissions', 'allVersions'));
    }

    public function submitGrade(Request $request, AssignmentSubmission $submission)
    {
        $course = $submission->assignment->lesson->module->course;
        $this->authorizeTeach($course);

        abort_if(in_array($submission->status, ['awaiting_parent', 'sent_back']), 403, 'The parent has not approved this project yet.');

        $validated = $request->validate([
            'score' => 'required|numeric|min:0|max:'.$submission->assignment->max_score,
            'feedback' => 'nullable|string|max:2000',
            'status' => 'required|in:graded,approved,rejected,returned_for_revision',
            'new_deadline' => 'nullable|date|after:now',
        ]);

        $wasScoredBefore = $submission->getOriginal('score') !== null;
        $wasPreviouslyGraded = in_array($submission->getOriginal('status'), ['graded', 'approved']);
        $status = $validated['status'];

        $submission->update([
            'score' => $validated['score'],
            'feedback' => $validated['feedback'] ?? null,
            'status' => $status,
        ]);

        $isGrade = in_array($status, ['graded', 'approved']);
        $shouldNotify = ! ($wasPreviouslyGraded && $isGrade);

        if ($isGrade && ! $wasScoredBefore && $submission->assignment->max_score > 0) {
            $pct = $validated['score'] / $submission->assignment->max_score;
            $gradeXp = $pct >= 0.8 ? 30 : ($pct >= 0.5 ? 15 : 5);
            $submission->child->awardXp($gradeXp, "Graded project: {$submission->assignment->title} ({$validated['score']}/{$submission->assignment->max_score})");
        }

        if ($shouldNotify) {
            $child = $submission->child;
            $maxScore = $submission->assignment->max_score;
            $feedback = $submission->feedback;
            $assignmentTitle = $submission->assignment->title;

            \App\Models\CommunicationLog::create([
                'teacher_id' => auth()->id(),
                'parent_id' => $child->user_id,
                'child_profile_id' => $child->id,
                'subject' => "Grade: {$assignmentTitle}",
                'message' => "Scored {$validated['score']}/{$maxScore} ({$status}). ".($feedback ? "Feedback: {$feedback}" : ''),
                'type' => 'grade',
            ]);

            \App\Models\Notification::create([
                'user_id' => $child->user_id,
                'type' => 'grade',
                'title' => "New grade: {$assignmentTitle}",
                'body' => Str::limit("Scored {$validated['score']}/{$maxScore}".($feedback ? " - {$feedback}" : ''), 100),
                'icon' => null,
                'link' => route('communications.index'),
            ]);

            try {
                if ($child->parent && $child->parent->email) {
                    Mail::to($child->parent->email)->send(new \App\Mail\SubmissionGraded($submission));
                }
            } catch (\Exception $e) {
            }
        }

        $label = $status === 'returned_for_revision' ? 'returned for revision' : $status;

        return redirect()->route('teacher.grade', $submission->assignment)
            ->with('success', "Submission {$label}.");
    }

    public function awardXp(Request $request, ChildProfile $child)
    {
        // Verify the child is enrolled in at least one course taught by this teacher
        $taughtCourseIds = auth()->user()->taughtCourses()->pluck('id');
        $enrolled = $child->enrollments()->whereIn('course_id', $taughtCourseIds)->exists();

        if (! $enrolled) {
            return redirect()->back()->with('error', 'You can only award XP to students in your courses.');
        }

        $validated = $request->validate([
            'amount' => 'required|integer|min:1|max:1000',
            'activity' => 'required|string|max:255',
        ]);

        $child->awardXp($validated['amount'], $validated['activity']);

        return redirect()->back()->with('success', "Awarded {$validated['amount']} XP to {$child->name} for \"{$validated['activity']}\".");
    }

    public function communications()
    {
        $logs = CommunicationLog::where('teacher_id', auth()->id())
            ->with(['child', 'parent'])
            ->latest()
            ->paginate(20);
        CommunicationLog::whereIn('id', $logs->pluck('id'))->where('from_parent', true)->update(['is_read' => true]);

        return view('teacher.communications', compact('logs'));
    }

    public function sendCommunication(Request $request)
    {
        $validated = $request->validate([
            'child_profile_id' => 'required|exists:child_profiles,id',
            'subject' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'required|in:general,feedback,concern',
        ]);

        $child = ChildProfile::findOrFail($validated['child_profile_id']);

        $log = CommunicationLog::create([
            'teacher_id' => auth()->id(),
            'parent_id' => $child->user_id,
            'child_profile_id' => $child->id,
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'type' => $validated['type'],
        ]);

        \App\Models\Notification::create([
            'user_id' => $child->user_id,
            'type' => 'teacher_communication',
            'title' => "Message from Teacher: {$validated['subject']}",
            'body' => Str::limit($validated['message'], 100),
            'icon' => null,
            'link' => route('communications.index'),
        ]);

        try {
            if ($child->parent && $child->parent->email) {
                Mail::to($child->parent->email)->send(new TeacherFeedback($log));
            }
        } catch (\Exception $e) {
        }

        return redirect()->back()->with('success', 'Message sent to parent.');
    }

    public function createSession(Request $request, Cohort $cohort)
    {
        $this->authorizeTeach($cohort->course);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'date' => 'required|date',
            'start_time' => 'required',
            'end_time' => 'required',
            'meeting_url' => 'nullable|url|max:500',
            'notes' => 'nullable|string|max:2000',
        ]);

        ClassSession::create([
            'cohort_id' => $cohort->id,
            'course_id' => $cohort->course_id,
            'title' => $validated['title'],
            'date' => $validated['date'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'meeting_url' => $validated['meeting_url'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'status' => 'scheduled',
        ]);

        return redirect()->route('teacher.cohort', $cohort)
            ->with('success', 'Session created successfully.');
    }

    private function authorizeTeach(Course $course)
    {
        abort_unless($course->canBeManagedBy(auth()->user()), 403, 'You do not have permission to access this course.');
    }
}
