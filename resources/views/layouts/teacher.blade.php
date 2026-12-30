<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.analytics')
    <title>@yield('title', 'Dashboard') — Teacher Portal</title>

    <link rel="stylesheet" href="/css/manrope.css">

    <link rel="preload" href="/css/tlab.css" as="style" onload="this.onload=null;this.rel='stylesheet'">
    <noscript><link rel="stylesheet" href="/css/tlab.css"></noscript>
    <style>
        html {
            --c-ink: 22 18 75;
            --c-cream: 22 18 75;
            --c-mint: 0 114 109;
            --c-primary: 0 114 109;
            --c-gold: 217 119 6;
            --c-amber: 217 119 6;
            --c-coral: 220 38 38;
            --c-terra: 220 38 38;
            --c-violet: 124 58 237;
            --c-accent: 22 18 75;
            --c-sky: 2 132 199;
            --c-panel: 246 247 249;
            --c-surface: 255 255 255;
            --font-sans: 'Manrope', sans-serif;
            --font-display: 'Manrope', sans-serif;
        }
    </style>

    <style>
        body { background:#F6F7F9; color:#17181C; font-family:'Manrope',sans-serif; }
        .sidebar { width:256px; min-height:100vh; background:#FFFFFF; border-right:1px solid #EAECF1; flex-shrink:0; }
        .sidebar-link { display:flex; align-items:center; gap:12px; padding:10px 14px; border-radius:10px; font-weight:600; font-size:0.875rem; color:#5B6472; transition:all 0.15s; }
        .sidebar-link:hover { color:#17181C; background:#F4F5F8; }
        .sidebar-link.active { color:#00726D; background:#E0F4F2; border-left:3px solid #00726D; }
        .sidebar-section { font-size:0.65rem; font-weight:700; text-transform:uppercase; letter-spacing:0.1em; color:#A0A8B3; padding:16px 14px 6px; }
        .glass { background:rgba(255,255,255,0.7); border:1px solid #EAECF1; }
        .card { background:#FFFFFF; border:1px solid #E4E7EC; border-radius:16px; box-shadow:0 1px 2px rgba(16,24,40,0.04),0 1px 3px rgba(16,24,40,0.05); }
        .btn-primary { display:inline-flex; align-items:center; gap:8px; padding:10px 20px; border-radius:10px; font-weight:700; font-size:0.875rem; color:#fff; background:#00726D; box-shadow:0 1px 2px rgba(79,70,229,0.25); transition:all 0.15s; }
        .btn-primary:hover { background:#005B57; }
        .btn-secondary { display:inline-flex; align-items:center; gap:8px; padding:10px 20px; border-radius:10px; font-weight:700; font-size:0.875rem; color:#3F4650; background:#FFFFFF; border:1px solid #D9DDE7; transition:all 0.15s; }
        .btn-secondary:hover { color:#17181C; background:#F4F5F8; }
        .btn-danger { display:inline-flex; align-items:center; gap:8px; padding:8px 16px; border-radius:8px; font-weight:600; font-size:0.8rem; color:#DC2626; background:rgba(220,38,38,0.08); border:1px solid rgba(220,38,38,0.2); transition:all 0.15s; }
        .btn-danger:hover { background:rgba(220,38,38,0.14); }
        .btn-sm { padding:6px 14px; font-size:0.8rem; }
        .input { width:100%; padding:12px 16px; border-radius:10px; background:#FFFFFF; border:1px solid #D9DDE7; color:#17181C; font-size:0.875rem; transition:all 0.15s; outline:none; }
        .input:focus { border-color:#00726D; box-shadow:0 0 0 3px rgba(79,70,229,0.12); }
        .input::placeholder { color:#A0A8B3; }
        .label { display:block; font-size:0.8rem; font-weight:700; color:#5B6472; margin-bottom:6px; }
        .badge { display:inline-flex; padding:3px 10px; border-radius:999px; font-size:0.7rem; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; }
        .badge-green  { background:#ECFDF5; color:#059669; border:1px solid #A7F3D0; }
        .badge-gold   { background:#FFFBEB; color:#B45309; border:1px solid #FDE68A; }
        .badge-red    { background:#FEF2F2; color:#DC2626; border:1px solid #FECACA; }
        .badge-gray   { background:#F3F4F6; color:#6B7280; border:1px solid #E5E7EB; }
        .badge-sky    { background:#F0F9FF; color:#0284C7; border:1px solid #BAE6FD; }
        .flash-success { padding:12px 18px; border-radius:10px; background:#ECFDF5; border:1px solid #A7F3D0; color:#047857; font-weight:600; margin-bottom:20px; }
        .flash-error   { padding:12px 18px; border-radius:10px; background:#FEF2F2; border:1px solid #FECACA; color:#B91C1C; font-weight:600; margin-bottom:20px; }
        .table-row { border-bottom:1px solid #EEF0F4; transition:background 0.12s; }
        .table-row:hover { background:#F8FAFC; }
        .stat-card { padding:20px; border-radius:16px; background:#FFFFFF; border:1px solid #E4E7EC; box-shadow:0 1px 2px rgba(16,24,40,0.04),0 1px 3px rgba(16,24,40,0.05); }
        .stat-value { font-size:1.75rem; font-weight:800; line-height:1; color:#17181C; }
        .stat-label { font-size:0.8rem; font-weight:600; color:#8A93A2; margin-top:4px; }
        select.input { appearance:none; background-image:url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%235b6472' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e"); background-position:right 12px center; background-repeat:no-repeat; background-size:20px; padding-right:40px; }
        .border-white\/5 { border-color:#EAECF1; }
        .border-white\/10 { border-color:#E4E7EC; }
        .bg-white\/5 { background-color:#F6F7F9; }
        .text-red-400 { color:#DC2626; }
        .bg-red-500\/10 { background-color:rgba(220,38,38,0.08); }
        .text-amber-400 { color:#D97706; }
        .text-amber-400\/80 { color:rgba(217,119,6,0.8); }
        .bg-amber-500\/10 { background-color:rgba(217,119,6,0.08); }
        #sidebar { transform:translateX(-100%); transition:transform 0.25s ease; }
        #sidebar.open { transform:translateX(0); }
        @media(min-width:1024px) { #sidebar { transform:none !important; position:relative; } }
    </style>

    @stack('styles')
</head>
<body class="antialiased">
    @include('partials.analytics-noscript')

<div class="flex min-h-screen relative">

    <div id="sidebar-overlay" class="fixed inset-0 bg-black/60 z-30 hidden lg:hidden" onclick="closeSidebar()"></div>

    <aside id="sidebar" class="fixed lg:relative z-40 sidebar flex flex-col">
        <div class="px-5 py-6 border-b border-cream/10">
            <div class="flex items-center gap-3">
                <img src="/images/teehive-logo-navy.png" alt="Teehive" class="h-6 w-auto">
            </div>
        </div>

        <nav class="flex-1 px-3 py-4 space-y-0.5 overflow-y-auto">
            <div class="sidebar-section">Main</div>
            <a href="{{ route('teacher.dashboard') }}"
               class="sidebar-link {{ request()->routeIs('teacher.dashboard') ? 'active' : '' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                Dashboard
            </a>

            <a href="{{ route('teacher.courses.index') }}"
               class="sidebar-link {{ request()->routeIs('teacher.course*') ? 'active' : '' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                My Courses
            </a>

            <a href="{{ route('teacher.daily') }}"
               class="sidebar-link {{ request()->routeIs('teacher.daily*') ? 'active' : '' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Daily Updates
            </a>
            <a href="{{ route('teacher.communications') }}"
               class="sidebar-link {{ request()->routeIs('teacher.communications*') ? 'active' : '' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M21 12a8 8 0 01-8 8H4l2-3a8 8 0 1115-5z"/></svg>
                Messages
            </a>

            <div class="sidebar-section">Schedule</div>
            <a href="{{ route('teacher.dashboard') }}#sessions"
               class="sidebar-link">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                Schedule
            </a>

            <div class="sidebar-section">Assessments</div>
            <a href="{{ route('teacher.dashboard') }}"
               class="sidebar-link {{ request()->routeIs('teacher.assignments*', 'teacher.grade*', 'teacher.courses.create') ? 'active' : '' }}">
                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                Assignments
            </a>

            <div class="pt-4 mt-4 border-t border-cream/10">
                <a href="{{ route('settings.profile') }}"
                   class="sidebar-link {{ request()->routeIs('settings.profile') ? 'active' : '' }}">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Profile
                </a>
                <a href="{{ route('settings.security') }}"
                   class="sidebar-link {{ request()->routeIs('settings.security') ? 'active' : '' }}">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    Security Settings
                </a>
                <a href="{{ url('/') }}"
                   class="sidebar-link">
                    <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    View Site
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="sidebar-link w-full text-left">
                        <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        Logout
                    </button>
                </form>
            </div>
        </nav>

        <div class="px-4 py-4 border-t border-cream/10">
            <div class="flex items-center gap-3">
                @if(auth()->user()->avatar)
                    <img src="{{ str_starts_with(auth()->user()->avatar, 'http') ? auth()->user()->avatar : \Illuminate\Support\Facades\Storage::url(auth()->user()->avatar) }}"
                         alt="{{ auth()->user()->name }}" class="w-8 h-8 rounded-lg object-cover" style="border:1px solid rgba(79,70,229,0.25)">
                @else
                    <div class="w-8 h-8 rounded-lg bg-mint/10 border border-mint/20 flex items-center justify-center text-xs font-bold text-mint">
                        {{ strtoupper(substr(auth()->user()->name ?? 'T', 0, 1)) }}
                    </div>
                @endif
                <div class="min-w-0">
                    <div class="text-xs font-bold truncate">{{ auth()->user()->name ?? 'Teacher' }}</div>
                    <div class="text-xs text-cream/40">Teacher</div>
                </div>
            </div>
        </div>
    </aside>

    <div class="flex-1 flex flex-col min-w-0">
        <div class="lg:hidden flex items-center justify-between px-4 py-4 border-b border-cream/10 bg-panel">
            <button onclick="openSidebar()" class="p-2 rounded-lg glass">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
            <div class="font-display font-bold text-sm">Teacher Portal</div>
            <div class="w-9"></div>
        </div>

        <main class="flex-1 p-4 sm:p-6 lg:p-8 overflow-auto">
            @if(session('success'))
                <div class="flash-success">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="flash-error">{{ session('error') }}</div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<script>
    function openSidebar() {
        document.getElementById('sidebar').classList.add('open');
        document.getElementById('sidebar-overlay').classList.remove('hidden');
    }
    function closeSidebar() {
        document.getElementById('sidebar').classList.remove('open');
        document.getElementById('sidebar-overlay').classList.add('hidden');
    }
</script>

@stack('scripts')
</body>
</html>
