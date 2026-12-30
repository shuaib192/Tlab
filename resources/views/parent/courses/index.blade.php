@extends('layouts.parent')
@section('title', 'Course Catalog')

@section('parent-content')
@include('parent.partials.flow-nav', ['label' => 'Find Course'])

<main class="flow-body min-h-screen px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
    <div class="max-w-6xl mx-auto">

        @if(session('success'))
            <div class="flex items-center gap-3 px-5 py-4 rounded-xl border border-gray-200 bg-teal-50 font-bold text-sm mb-8" style="box-shadow:0 1px 2px rgba(11,31,28,0.05)">
                <svg class="w-5 h-5 text-[#00726D] flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                {{ session('success') }}
            </div>
        @endif

        <div class="mb-12 text-center">
            <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full border border-gray-200 bg-white mb-5" style="box-shadow:0 1px 2px rgba(11,31,28,0.05)">
                <span class="w-2 h-2 rounded-full bg-[#019F98]"></span>
                <span class="text-xs font-black uppercase tracking-widest">Teehive Club Catalogue</span>
            </div>
            <h1 class="font-black text-3xl sm:text-5xl tracking-tight" style="color:#16124B">Pick a Club,</h1>
            <h1 class="font-black text-3xl sm:text-5xl tracking-tight text-[#019F98]">Start an Adventure.</h1>
            <p class="mt-3 font-semibold text-sm sm:text-base max-w-xl mx-auto" style="color:#0F201E80">
                Browse the clubs below, then choose a course and enrol your child in seconds.
            </p>
        </div>


        @if($clubs->isEmpty())
            <div class="paper-card p-12 sm:p-20 text-center">
                <div class="w-20 h-20 mx-auto mb-6 border border-gray-200 rounded-2xl grid place-items-center bg-white" style="box-shadow:0 1px 2px rgba(11,31,28,0.05)">
                    <svg class="w-9 h-9 text-[#16124B]/40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                </div>
                <h2 class="font-black text-2xl mb-3" style="color:#16124B">No Clubs Just Yet</h2>
                <p class="font-semibold text-sm max-w-md mx-auto" style="color:#0F201E80">Clubs are being added. Check back soon to explore.</p>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-7">
                @foreach($clubs as $club)
                    @php
                        $accent = $club->accentColor();
                        $courseCount = $club->courses->count();
                    @endphp
                    <div class="paper-card group transition-transform hover:-translate-y-1 p-6 sm:p-8" style="border-top:8px solid {{ $accent }}">
                        <div class="flex items-start gap-5 mb-6">
                            <div class="w-16 h-16 rounded-xl border border-gray-200 grid place-items-center flex-shrink-0 bg-white" style="box-shadow:0 4px 14px -8px {{ $accent }}">
                                <span class="font-black text-2xl" style="color:{{ $accent }}">{{ strtoupper(substr($club->name, 0, 1)) }}</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <h2 class="font-black text-2xl" style="color:#16124B">{{ $club->name }}</h2>
                                <p class="text-sm font-semibold mt-1 line-clamp-2" style="color:#0F201E80">{{ $club->description }}</p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 mb-6">
                            <span class="paper-chip text-white" style="background:{{ $accent }}">{{ $courseCount }} {{ Str::plural('Course', $courseCount) }}</span>
                            @if($club->icon && !preg_match('/[\x{1F300}-\x{1FAFF}]/u', $club->icon))
                                <span class="paper-chip bg-gray-100 text-ink">{{ $club->icon }}</span>
                            @endif
                        </div>

                        @if($courseCount > 0)
                            <div class="space-y-2.5 mb-7">
                                @foreach($club->courses->take(3) as $course)
                                    <div class="flex items-center gap-3 px-4 py-3 rounded-xl border border-gray-100 bg-gray-50">
                                        <div class="w-7 h-7 rounded-md grid place-items-center flex-shrink-0" style="background:{{ $accent }}">
                                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4"/></svg>
                                        </div>
                                        <span class="font-bold text-sm flex-1 truncate" style="color:#16124B">{{ $course->title }}</span>
                                        <span class="text-xs font-bold uppercase tracking-wide" style="color:#0F201E99">{{ $course->level ?? 'All levels' }}</span>
                                    </div>
                                @endforeach
                                @if($courseCount > 3)
                                    <p class="text-center pt-1 text-xs font-bold" style="color:#0F201E99">+{{ $courseCount - 3 }} more courses in this club</p>
                                @endif
                            </div>
                        @else
                            <div class="text-center py-6 mb-7 border border-dashed border-gray-300 rounded-xl">
                                <p class="text-sm font-bold" style="color:#0F201E80">No courses yet</p>
                            </div>
                        @endif

                        <a href="{{ route('parent.courses.show', $club) }}"
                           class="btn-flat w-full" style="background:{{ $accent }};border-color:{{ $accent }}">
                            Browse Courses
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
                        </a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</main>

@include('parent.partials.flow-styles')
<style>
    .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
</style>

<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
@endsection