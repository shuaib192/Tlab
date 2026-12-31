@extends('layouts.app')
@section('title', 'Reset Password')

@section('content')
<div class="min-h-screen flex items-center justify-center px-4" style="background:linear-gradient(135deg,#F0FBFA 0%,#EFF6FF 50%,#F5F3FF 100%)">

    {{-- Back link --}}
    <a href="{{ route('login') }}" class="fixed top-6 left-6 flex items-center gap-2 text-sm font-bold text-muted hover:text-ink transition-colors">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
        Back to Login
    </a>

    <div class="w-full max-w-md">

        {{-- Card --}}
        <div class="bg-white rounded-3xl shadow-xl border border-gray-100 p-10 sm:p-12">

            {{-- Logo --}}
            <div class="flex justify-center mb-8">
                <img src="/images/teehive-logo-navy.png" alt="Teehive" class="h-7 w-auto">
            </div>

            {{-- Icon --}}
            <div class="w-16 h-16 bg-primary/10 rounded-2xl flex items-center justify-center mx-auto mb-6">
                <svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                </svg>
            </div>

            <h1 class="font-black text-2xl sm:text-3xl text-ink text-center mb-2">Reset your password</h1>
            <p class="text-muted font-semibold text-sm text-center mb-8 leading-relaxed">
                Enter the 6-digit code we sent you and choose a new password.
            </p>

            @if(session('success'))
                <div class="flash flash-success mb-6">{{ session('success') }}</div>
            @endif
            @if($errors->any())
                <div class="flash flash-error mb-6">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
            @endif

            <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="contact" class="form-label">Email Address{{ $smsEnabled ? ' or Phone Number' : '' }}</label>
                    <input id="contact" type="{{ $smsEnabled ? 'text' : 'email' }}" name="contact" value="{{ session('reset_contact', old('contact')) }}" required
                           class="form-input" placeholder="parent@email.com{{ $smsEnabled ? ' or 0803 123 4567' : '' }}">
                </div>

                <div>
                    <label for="code" class="form-label">6-Digit Code</label>
                    <input id="code" type="text" name="code" inputmode="numeric" maxlength="6" required
                           autocomplete="one-time-code" class="form-input text-center text-2xl font-black" style="letter-spacing:0.5em">
                </div>
                <div>
                    <label for="password" class="form-label">New Password</label>
                    <input id="password" type="password" name="password" required autocomplete="new-password"
                           class="form-input" placeholder="At least 8 characters">
                </div>
                <div>
                    <label for="password_confirmation" class="form-label">Confirm New Password</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password"
                           class="form-input" placeholder="Repeat your password">
                </div>

                <button type="submit" class="btn-submit">Set New Password</button>
            </form>

            <p class="text-center text-muted font-semibold text-sm mt-6">
                No code?
                <a href="{{ route('password.request') }}" class="text-primary font-black hover:underline">Ask for a new one</a>
            </p>
        </div>
    </div>
</div>
@endsection
