<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AssignmentSubmission;
use App\Models\ChildProfile;
use App\Models\CommunicationLog;
use App\Models\Enrollment;
use App\Models\GalleryPhoto;
use App\Models\ModeratedUpload;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\ChildReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Unicodeveloper\Paystack\Facades\Paystack;

class ParentController extends Controller
{
    public function home(Request $request, ChildReport $report)
    {
        $user = $request->user();
        $children = $user->children()->orderBy('id')->get();

        return [
            'name' => $user->name,
            'children' => $children->map(fn ($c) => $report->build($c, true))->all(),
            'threads' => $this->threads($user, $children),
            'gallery' => $this->gallery($children),
            'payments' => $this->payments($user),
        ];
    }

    public function review(Request $request, AssignmentSubmission $submission)
    {
        $data = $request->validate(['approve' => 'required|boolean']);
        abort_unless($submission->child?->user_id === $request->user()->id, 404);
        abort_unless($submission->status === 'awaiting_parent', 422, 'This project has already been reviewed.');

        $submission->update(['status' => $data['approve'] ? 'submitted' : 'sent_back']);
        ModeratedUpload::where('child_profile_id', $submission->child_profile_id)
            ->whereIn('file_url', collect($submission->files_json ?? [])->map(fn ($f) => Storage::url($f['path'])))
            ->update(['status' => $data['approve'] ? 'approved' : 'rejected', 'moderated_by' => $request->user()->id, 'moderated_at' => now()]);

        $teacherId = $submission->assignment->lesson?->module?->course?->teacher_id;
        if ($data['approve'] && $teacherId) {
            Notification::create([
                'user_id' => $teacherId, 'type' => 'submission', 'title' => 'New project to mark',
                'body' => "{$submission->child->name} submitted \"{$submission->assignment->title}\".",
                'link' => route('teacher.grade', $submission->assignment_id),
            ]);
        }

        return response()->noContent();
    }

    public function sendMessage(Request $request)
    {
        $data = $request->validate([
            'child_id' => 'required|integer', 'teacher_id' => 'required|integer', 'text' => 'required|string|max:5000',
        ]);
        $child = $request->user()->children()->findOrFail($data['child_id']);
        abort_unless($this->teacherIds($child)->contains($data['teacher_id']), 404);

        $log = CommunicationLog::create([
            'teacher_id' => $data['teacher_id'], 'parent_id' => $request->user()->id, 'child_profile_id' => $child->id,
            'subject' => "Message about {$child->name}", 'message' => $data['text'], 'type' => 'general', 'from_parent' => true,
        ]);
        Notification::create([
            'user_id' => $data['teacher_id'], 'type' => 'parent_message', 'title' => "Message from {$request->user()->name}",
            'body' => Str::limit($data['text'], 100), 'link' => route('teacher.communications'),
        ]);

        return response()->json($this->message($log), 201);
    }

    public function readMessages(Request $request)
    {
        $data = $request->validate(['child_id' => 'required|integer', 'teacher_id' => 'required|integer']);
        $child = $request->user()->children()->findOrFail($data['child_id']);
        CommunicationLog::where('child_profile_id', $child->id)->where('teacher_id', $data['teacher_id'])
            ->where('from_parent', false)->update(['is_read' => true]);

        return response()->noContent();
    }

    public function checkout(Request $request)
    {
        $data = $request->validate([
            'plan_id' => 'required_without:enrollment_id|integer', 'enrollment_id' => 'required_without:plan_id|integer',
            'web' => 'boolean',
        ]);
        $user = $request->user();

        if (isset($data['enrollment_id'])) {
            $enrollment = Enrollment::with(['course', 'child'])->findOrFail($data['enrollment_id']);
            abort_unless($enrollment->child?->user_id === $user->id, 404);
            abort_unless($enrollment->payment_status === 'pending' && $enrollment->course->fee > 0, 422, 'Nothing is due for this course.');
            $amount = (int) $enrollment->course->fee;
            $title = "Enrolment fee for {$enrollment->course->title}";
            $metadata = ['enrollment_id' => $enrollment->id, 'course_id' => $enrollment->course_id, 'course_title' => $enrollment->course->title,
                'child_profile_id' => $enrollment->child_profile_id, 'child_name' => $enrollment->child->name];
        } else {
            $plan = SubscriptionPlan::where('is_active', true)->findOrFail($data['plan_id']);
            $amount = (int) $plan->price;
            $title = "{$plan->name} Plan Subscription";
            $metadata = ['plan_id' => $plan->id, 'plan_name' => $plan->name];
        }
        $metadata['source'] = 'app';
        $metadata['web'] = $request->boolean('web'); // the iPhone version, which pays in the same tab
        $reference = 'TEEHIVE-APP-'.strtoupper(Str::random(12));

        try {
            $url = Paystack::getAuthorizationUrl([
                'amount' => $amount * 100, 'email' => $user->email, 'reference' => $reference, 'currency' => 'NGN',
                'metadata' => json_encode($metadata), 'callback_url' => route('payment.callback'),
            ])->url;
        } catch (\Exception $e) {
            report($e);
            abort(502, 'We could not start the payment. Please try again.');
        }

        Payment::create(['user_id' => $user->id, 'reference' => $reference, 'amount' => $amount, 'currency' => 'NGN',
            'status' => 'pending', 'description' => $title, 'metadata' => $metadata]);

        return ['url' => $url];
    }

    public function photo(Request $request, GalleryPhoto $photo)
    {
        abort_unless($photo->children()->where('user_id', $request->user()->id)->exists(), 404);

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Teachers of the child's courses, and anyone who already wrote to the parent. */
    private function teacherIds(ChildProfile $child)
    {
        return $child->enrollments()->with('course')->get()->pluck('course.teacher_id')
            ->merge(CommunicationLog::where('child_profile_id', $child->id)->where('from_parent', false)->pluck('teacher_id'))
            ->filter()->unique()->values();
    }

    private function threads(User $user, $children): array
    {
        $threads = [];
        foreach ($children as $child) {
            $logs = CommunicationLog::where('child_profile_id', $child->id)->orderBy('id')->get()->groupBy('teacher_id');
            foreach (User::whereIn('id', $this->teacherIds($child))->get() as $teacher) {
                $messages = $logs->get($teacher->id, collect());
                $course = $child->enrollments->pluck('course')->filter()->firstWhere('teacher_id', $teacher->id);
                $threads[] = [
                    'child_id' => $child->id,
                    'teacher_id' => $teacher->id,
                    'name' => $teacher->name,
                    'about' => $child->name.($course ? ", {$course->title}" : ''),
                    'unread' => $messages->where('from_parent', false)->where('is_read', false)->count(),
                    'messages' => $messages->take(-100)->map(fn ($m) => $this->message($m))->values()->all(),
                ];
            }
        }

        return $threads;
    }

    private function message(CommunicationLog $log): array
    {
        $text = in_array($log->subject, ['', null], true) || $log->from_parent ? $log->message : "{$log->subject}\n{$log->message}";

        return ['text' => $text, 'mine' => (bool) $log->from_parent, 'at' => $log->created_at->toIso8601String()];
    }

    private function gallery($children): array
    {
        return GalleryPhoto::with('course.club')->whereHas('children', fn ($q) => $q->whereIn('child_profiles.id', $children->pluck('id')))
            ->latest()->take(100)->get()
            ->map(fn ($p) => ['id' => $p->id, 'caption' => $p->caption ?: ($p->course?->title ?? 'Class photo'), 'at' => $p->created_at->toIso8601String()])
            ->all();
    }

    private function payments(User $user): array
    {
        $subscription = $user->activeSubscription()->with('plan')->first();

        return [
            'due' => Enrollment::with(['course', 'child'])->whereIn('child_profile_id', $user->children()->select('id'))
                ->where('payment_status', 'pending')->where('status', '!=', 'dropped')->get()
                ->filter(fn ($e) => $e->course && $e->course->fee > 0)
                ->map(fn ($e) => ['enrollment_id' => $e->id, 'title' => "{$e->course->title}, {$e->child->name}", 'amount' => (int) $e->course->fee])
                ->values()->all(),
            'plan' => $subscription ? ['title' => $subscription->plan?->name, 'ends_at' => optional($subscription->ends_at)->format('Y-m-d'),
                'renew_plan_id' => $subscription->canRenew() ? $subscription->subscription_plan_id : null] : null,
            'plans' => SubscriptionPlan::where('is_active', true)->orderBy('sort_order')->get()
                ->map(fn ($p) => ['id' => $p->id, 'title' => $p->name, 'about' => $p->description, 'amount' => (int) $p->price, 'interval' => $p->interval])->all(),
            'history' => $user->payments()->where('status', 'paid')->latest('paid_at')->take(30)->get()
                ->map(fn ($p) => ['title' => $p->description ?? 'Payment', 'amount' => (int) $p->amount, 'date' => optional($p->paid_at)->format('Y-m-d')])->all(),
        ];
    }
}
