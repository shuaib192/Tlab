<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\ChildCheckIn;
use App\Models\ChildProfile;
use App\Models\Course;
use App\Models\DailyReport;
use App\Models\GalleryPhoto;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Check-in and check-out, daily reports and class photos, shown to parents in the app. */
class DailyController extends Controller
{
    public function index(Request $request)
    {
        $courses = Course::where('teacher_id', auth()->id())
            ->orWhere(fn ($q) => $q->whereNull('teacher_id')->whereHas('enrollments'))
            ->orderBy('title')->get();
        $course = $request->filled('course') ? Course::findOrFail($request->integer('course')) : $courses->first();
        if (! $course) {
            return view('teacher.daily', ['courses' => $courses, 'course' => null]);
        }
        $this->authorizeCourse($course);

        $children = $this->children($course);
        $today = now(\App\Services\ChildReport::TIMEZONE)->startOfDay()->utc();
        $checkIns = ChildCheckIn::whereIn('child_profile_id', $children->pluck('id'))->where('happened_at', '>=', $today)
            ->orderBy('id')->get()->groupBy('child_profile_id');
        $reports = DailyReport::with('child')->where('course_id', $course->id)->where('teacher_id', auth()->id())->latest()->take(10)->get();
        $photos = GalleryPhoto::with('children')->where('course_id', $course->id)->latest()->take(12)->get();

        return view('teacher.daily', compact('courses', 'course', 'children', 'checkIns', 'reports', 'photos'));
    }

    public function checkIn(Request $request, Course $course)
    {
        $this->authorizeCourse($course);
        $data = $request->validate([
            'child_id' => ['required', Rule::in($this->children($course)->pluck('id'))],
            'type' => 'required|in:in,out',
            'person' => 'nullable|string|max:100',
        ]);
        $child = ChildProfile::findOrFail($data['child_id']);
        $last = $child->checkIns()->where('happened_at', '>=', now(\App\Services\ChildReport::TIMEZONE)->startOfDay()->utc())->latest('id')->first();
        if (($last?->type ?? 'out') === $data['type']) {
            return $this->back($course, "{$child->name} is already checked {$data['type']}.");
        }

        $child->checkIns()->create([
            'type' => $data['type'], 'person' => $data['person'] ?? null, 'recorded_by' => auth()->id(), 'happened_at' => now(),
        ]);
        $this->notify($child, 'check_in', "{$child->name} checked {$data['type']}", 'Open the app to see the details.');

        return $this->back($course, "{$child->name} checked {$data['type']}.");
    }

    public function report(Request $request, Course $course)
    {
        $this->authorizeCourse($course);
        $data = $request->validate([
            'child_id' => ['required', Rule::in($this->children($course)->pluck('id'))],
            'body' => 'required|string|max:3000',
        ]);
        $child = ChildProfile::findOrFail($data['child_id']);
        $child->dailyReports()->create(['course_id' => $course->id, 'teacher_id' => auth()->id(), 'body' => $data['body']]);
        $this->notify($child, 'report', "New report for {$child->name}", Str::limit($data['body'], 100));

        return $this->back($course, 'Report sent.');
    }

    public function photo(Request $request, Course $course)
    {
        $this->authorizeCourse($course);
        $data = $request->validate([
            'photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:15360|dimensions:max_width=8000,max_height=8000',
            'caption' => 'nullable|string|max:200',
            'children' => 'required|array|min:1',
            'children.*' => [Rule::in($this->children($course)->pluck('id'))],
        ], ['children.required' => 'Choose every child who is in the photo.']);

        $path = GalleryPhoto::storeImage($request->file('photo'));
        if (! $path) {
            return back()->withErrors(['photo' => 'This picture could not be read. Please try another one.'])->withInput();
        }
        $photo = GalleryPhoto::create(['course_id' => $course->id, 'uploaded_by' => auth()->id(), 'path' => $path, 'caption' => $data['caption'] ?? null]);
        $photo->children()->sync($data['children']);
        $photo->children->each(fn ($child) => $this->notify($child, 'photo', "New photo of {$child->name}", $photo->caption ?? $course->title));

        return $this->back($course, 'Photo shared with the parents.');
    }

    public function showPhoto(GalleryPhoto $photo)
    {
        abort_unless($photo->course, 404);
        $this->authorizeCourse($photo->course);

        return Storage::disk('local')->response($photo->path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroyPhoto(GalleryPhoto $photo)
    {
        abort_unless($photo->course, 404);
        $this->authorizeCourse($photo->course);
        $photo->delete();

        return $this->back($photo->course, 'Photo removed.');
    }

    public function destroyReport(DailyReport $report)
    {
        abort_unless($report->teacher_id === auth()->id(), 403);
        $report->delete();

        return redirect()->route('teacher.daily', ['course' => $report->course_id])->with('success', 'Report removed.');
    }

    private function authorizeCourse(Course $course): void
    {
        abort_unless($course->canBeManagedBy(auth()->user()), 403);
    }

    private function children(Course $course)
    {
        return ChildProfile::whereHas('enrollments', fn ($q) => $q->where('course_id', $course->id)->where('status', 'active'))
            ->orderBy('name')->get();
    }

    private function notify(ChildProfile $child, string $type, string $title, string $body): void
    {
        Notification::create(['user_id' => $child->user_id, 'type' => $type, 'title' => $title, 'body' => $body,
            'link' => route('parent.children.show', $child)]);
    }

    private function back(Course $course, string $message)
    {
        return redirect()->route('teacher.daily', ['course' => $course->id])->with('success', $message);
    }
}
