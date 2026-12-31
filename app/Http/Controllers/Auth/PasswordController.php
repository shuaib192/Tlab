<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EdfricaAuthService;
use App\Services\SmsSender;
use App\Services\VerificationCodes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public function __construct(
        protected EdfricaAuthService $authService,
        protected VerificationCodes $codes,
        protected SmsSender $sms,
    ) {}

    public function showForgotForm()
    {
        return view('auth.forgot-password', ['smsEnabled' => $this->sms->enabled()]);
    }

    public function sendResetCode(Request $request)
    {
        $contact = $this->contact($request);

        if (str_contains($contact, '@')) {
            try {
                $this->authService->forgotPassword($contact);
            } catch (ConnectionException) {
                throw ValidationException::withMessages(['contact' => 'We could not send your code. Please try again in a few minutes.']);
            }
        } elseif ($this->phoneOwner($contact)) {
            // Sent after the page has loaded, so the wait does not show whether a number has an account.
            app()->terminating(fn () => rescue(fn () => $this->codes->send('reset', $contact)));
        }

        return redirect()->route('password.reset')
            ->with('success', 'If an account exists, a 6-digit reset code has been sent to you.')
            ->with('reset_contact', $contact);
    }

    public function showResetForm()
    {
        return view('auth.reset-password', ['smsEnabled' => $this->sms->enabled()]);
    }

    public function reset(Request $request)
    {
        $contact = $this->contact($request);
        $request->validate([
            'code' => 'required|digits:6',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $error = str_contains($contact, '@')
            ? $this->resetByEmail($contact, $request)
            : $this->resetByPhone($contact, $request);

        if ($error) {
            return back()->withErrors(['code' => $error])->withInput($request->only('contact'));
        }

        return redirect()->route('login')->with('success', 'Password reset successful! Please log in with your new password.');
    }

    private function resetByEmail(string $email, Request $request): ?string
    {
        try {
            $result = $this->authService->resetPassword([
                'email' => $email,
                ...$request->only('code', 'password', 'password_confirmation'),
            ]);
        } catch (ConnectionException) {
            return 'We could not reach the account server. Please try again in a few minutes.';
        }

        if (! str_contains(strtolower($result['message'] ?? ''), 'success')) {
            return $result['message'] ?? 'Invalid or expired reset code.';
        }

        // The copy kept here must change too, or the old password would still work on Teehive.
        if ($user = User::where('email', $email)->first()) {
            $this->changePassword($user, $request->password, false);
        }

        return null;
    }

    private function resetByPhone(string $phone, Request $request): ?string
    {
        $user = $this->phoneOwner($phone);

        if (! $user || ! $this->codes->check('reset', $phone, $request->code)) {
            return 'Invalid or expired reset code.';
        }

        $this->changePassword($user, $request->password, true);

        return null;
    }

    private function changePassword(User $user, string $password, bool $local): void
    {
        $user->forceFill(['password' => Hash::make($password), 'password_is_local' => $local, 'remember_token' => null])->save();
        $user->revokeAllSessions();
    }

    /** Staff accounts can only be reset by email. */
    private function phoneOwner(string $phone): ?User
    {
        $user = User::where('verified_phone', $phone)->first();

        return $user && ! $user->isStaff() ? $user : null;
    }

    private function contact(Request $request): string
    {
        $contact = trim((string) $request->validate(['contact' => 'required|string|max:255'])['contact']);

        if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
            return $contact;
        }

        if ($this->sms->enabled() && $phone = SmsSender::normalise($contact)) {
            return $phone;
        }

        throw ValidationException::withMessages(['contact' => $this->sms->enabled()
            ? 'Enter a valid email address or Nigerian phone number.'
            : 'Enter a valid email address.']);
    }
}
