@extends('layouts.teacher')
@section('title', 'Daily Updates')

@section('content')
<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="font-display text-2xl font-bold">Daily Updates</h1>
        <p class="text-cream/50 text-sm mt-1">Everything here goes straight to parents in the Teehive app.</p>
    </div>
</div>

@if($errors->any())
    <div class="flash-error">{{ $errors->first() }}</div>
@endif

@if(! $course)
    <div class="card p-12 text-center text-cream/40">You have no courses with children yet.</div>
@else
    <form method="GET" action="{{ route('teacher.daily') }}" class="card p-6 mb-6">
        <label class="label" for="course">Course</label>
        <select id="course" name="course" class="input" onchange="this.form.submit()">
            @foreach($courses as $c)
                <option value="{{ $c->id }}" @selected($c->id === $course->id)>{{ $c->title }}</option>
            @endforeach
        </select>
    </form>

    @if($children->isEmpty())
        <div class="card p-12 text-center text-cream/40">No children are enrolled in this course yet.</div>
    @else
        <div class="card p-6 mb-6">
            <h2 class="font-display font-bold text-lg mb-4">Check-in and check-out today</h2>
            <div class="divide-y divide-white/5">
                @foreach($children as $child)
                    @php($last = $checkIns->get($child->id)?->last())
                    @php($inside = $last?->type === 'in')
                    <form method="POST" action="{{ route('teacher.daily.check-in', $course) }}" class="py-4 grid grid-cols-1 sm:grid-cols-3 gap-4 items-center">
                        @csrf
                        <input type="hidden" name="child_id" value="{{ $child->id }}">
                        <input type="hidden" name="type" value="{{ $inside ? 'out' : 'in' }}">
                        <div>
                            <div class="font-bold text-sm">{{ $child->name }}</div>
                            <div class="text-xs text-cream/40">
                                {{ $last ? 'Checked '.$last->type.' at '.$last->happened_at->copy()->setTimezone(\App\Services\ChildReport::TIMEZONE)->format('g:i a') : 'Not here yet' }}
                            </div>
                        </div>
                        <input type="text" name="person" class="input" maxlength="100" aria-label="Name of the adult with {{ $child->name }}"
                               placeholder="{{ $inside ? 'Collected by' : 'Brought by' }} (optional)">
                        <div class="flex justify-end">
                            <button class="{{ $inside ? 'btn-secondary' : 'btn-primary' }}">{{ $inside ? 'Check out' : 'Check in' }}</button>
                        </div>
                    </form>
                @endforeach
            </div>
        </div>

        <div class="card p-6 mb-6">
            <h2 class="font-display font-bold text-lg mb-4">Write a report</h2>
            <form method="POST" action="{{ route('teacher.daily.report', $course) }}" class="grid grid-cols-1 gap-4">
                @csrf
                <div>
                    <label class="label" for="report-child">Child</label>
                    <select id="report-child" name="child_id" class="input" required>
                        <option value="">Select child...</option>
                        @foreach($children as $child)
                            <option value="{{ $child->id }}">{{ $child->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="report-body">How did it go today?</label>
                    <textarea id="report-body" name="body" rows="3" maxlength="3000" class="input" required>{{ old('body') }}</textarea>
                </div>
                <div class="flex justify-end"><button class="btn-primary">Send report</button></div>
            </form>
            @if($reports->isNotEmpty())
                <div class="divide-y divide-white/5 mt-4">
                    @foreach($reports as $report)
                        <div class="py-4 flex items-start justify-between gap-4">
                            <div class="flex-1 min-w-0">
                                <div class="font-bold text-sm">{{ $report->child?->name }}</div>
                                <p class="text-sm text-cream/50">{{ $report->body }}</p>
                                <div class="text-xs text-cream/40">{{ $report->created_at->diffForHumans() }}</div>
                            </div>
                            <form method="POST" action="{{ route('teacher.daily.report.destroy', $report) }}" onsubmit="return confirm('Remove this report?')">
                                @csrf @method('DELETE')
                                <button class="btn-secondary btn-sm">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="card p-6 mb-6">
            <h2 class="font-display font-bold text-lg mb-4">Share a class photo</h2>
            <form method="POST" action="{{ route('teacher.daily.photo', $course) }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-4">
                @csrf
                <div>
                    <label class="label" for="photo">Photo</label>
                    <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="input" required>
                </div>
                <div>
                    <label class="label" for="caption">Caption (optional)</label>
                    <input id="caption" type="text" name="caption" maxlength="200" class="input" value="{{ old('caption') }}">
                </div>
                <fieldset>
                    <legend class="label">Who is in the photo?</legend>
                    <p class="text-xs text-cream/40 mb-2">Tag every child in it. Only their parents can see it. Do not share a photo if a parent has not agreed to it.</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        @foreach($children as $child)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="children[]" value="{{ $child->id }}" @checked(in_array($child->id, old('children', [])))>
                                {{ $child->name }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex justify-end"><button class="btn-primary">Share photo</button></div>
            </form>
            @if($photos->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-4">
                    @foreach($photos as $photo)
                        <div>
                            <img src="{{ route('teacher.daily.photo.show', $photo) }}" alt="{{ $photo->caption ?? 'Class photo' }}" class="w-full rounded-2xl" loading="lazy">
                            <div class="text-sm mt-2">{{ $photo->caption }}</div>
                            <div class="text-xs text-cream/40 mb-2">{{ $photo->children->pluck('name')->join(', ') }}</div>
                            <form method="POST" action="{{ route('teacher.daily.photo.destroy', $photo) }}" onsubmit="return confirm('Remove this photo for everyone?')">
                                @csrf @method('DELETE')
                                <button class="btn-secondary btn-sm">Remove</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
@endif
@endsection
