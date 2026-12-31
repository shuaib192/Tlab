<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EdfricaAuthService;
use App\Services\SmsSender;
use App\Services\VerificationCodes;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class RegisterController extends Controller
{
    public function __construct(
        protected EdfricaAuthService $authService,
        protected VerificationCodes $codes,
        protected SmsSender $sms,
    ) {}

    public function showRegisterForm()
    {
        return view('auth.register', ['smsEnabled' => $this->sms->enabled()]);
    }

    /** Checks the form and sends a code. The account is only created once the code is entered. */
    public function register(Request $request)
    {
        // Honeypot: hidden field bots auto-fill, humans cannot see it. Silently dismiss.
        if ($request->filled('website')) {
            return redirect()->route('home');
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:30',
            'send_by' => 'nullable|in:email,sms',
            'password' => 'required|string|min:8|confirmed',
            'terms' => 'accepted',
        ]);

        $bySms = $this->sms->enabled() && ($data['send_by'] ?? 'email') === 'sms';
        $phone = SmsSender::normalise($data['phone'] ?? null);

        if (! $phone && ($bySms || filled($data['phone'] ?? null))) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid Nigerian phone number, like 0803 123 4567.']);
        }

        $signup = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $phone,
            'by_sms' => $bySms,
            'password' => Crypt::encryptString($data['password']),
        ];
        $this->ensureNotTaken($signup);
        $this->codes->send('signup', $bySms ? $phone : $data['email']);
        session(['signup' => $signup]);

        return redirect()->route('register.verify');
    }

    public function showVerifyForm()
    {
        $signup = session('signup');

        return $signup
            ? view('auth.verify-signup', ['contact' => $this->contact($signup)])
            : redirect()->route('register');
    }

    public function resend()
    {
        if (! $signup = session('signup')) {
            return redirect()->route('register');
        }

        $this->codes->send('signup', $this->contact($signup));

        return back()->with('status', 'We sent you a new code.');
    }

    public function verify(Request $request)
    {
        if (! $signup = session('signup')) {
            return redirect()->route('register');
        }

        $request->validate(['code' => 'required|digits:6']);

        if (! $this->codes->check('signup', $this->contact($signup), $request->code)) {
            return back()->withErrors(['code' => 'That code is wrong or has expired. Try again or ask for a new one.']);
        }

        session()->forget('signup');

        return $this->createAccount($signup);
    }

    private function contact(array $signup): string
    {
        return $signup['by_sms'] ? $signup['phone'] : $signup['email'];
    }

    private function ensureNotTaken(array $signup): void
    {
        if (User::where('email', $signup['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'This email is already registered. Please sign in instead.']);
        }

        if ($signup['by_sms'] && User::where('verified_phone', $signup['phone'])->exists()) {
            throw ValidationException::withMessages(['phone' => 'This phone number is already registered. Please sign in instead.']);
        }
    }

    private function saveUser(array $signup, string $password, array $account = []): User
    {
        $user = new User;
        $user->forceFill([
            'name' => $signup['name'],
            'email' => $signup['email'],
            'password' => Hash::make($password),
            'role' => 'parent',
            'phone' => $signup['phone'],
            'verified_phone' => $signup['by_sms'] ? $signup['phone'] : null,
            'email_verified_at' => $signup['by_sms'] ? null : now(),
            ...$account,
        ])->save();

        return $user;
    }

    private function createAccount(array $signup)
    {
        $form = redirect()->route('register')->withInput(['name' => $signup['name'], 'email' => $signup['email'], 'phone' => $signup['phone']]);
        $password = Crypt::decryptString($signup['password']);

        try {
            // Someone else may have used the same details while the code was on its way.
            $this->ensureNotTaken($signup);

            $result = $this->authService->register([
                'name' => $signup['name'],
                'email' => $signup['email'],
                'password' => $password,
                'password_confirmation' => $password,
                'role' => 'parent',
            ]);

            // Auth server created the user — create local record with edfrica_id
            if (isset($result['user'])) {
                $user = $this->saveUser($signup, $password, [
                    'edfrica_id' => $result['user']['id'],
                    'name' => $result['user']['name'],
                    'email' => $result['user']['email'],
                    'role' => $result['user']['role'] ?? 'parent',
                ]);

                Auth::login($user);

                return redirect()->route('parent.dashboard')->with('success', 'Welcome to Teehive!');
            }

            // Auth server rejected the registration — show their error
            $message = 'Registration failed. Please try again.';
            if (isset($result['errors']) && is_array($result['errors'])) {
                $message = collect($result['errors'])->flatten()->first() ?? $message;
            } elseif (isset($result['message'])) {
                $message = $result['message'];
            }

            if (str_contains($message, 'already been taken')) {
                $message = 'This email is already registered. Please sign in instead.';
            }

            return $form->withErrors(['email' => $message]);
        } catch (ValidationException $e) {
            return $form->withErrors($e->errors());
        } catch (ConnectionException $e) {
            // Auth server unreachable — create locally as fallback
            \Illuminate\Support\Facades\Log::warning('Auth server unreachable during registration, falling back to local', [
                'email' => $signup['email'],
                'error' => $e->getMessage(),
            ]);

            $user = $this->saveUser($signup, $password);

            Auth::login($user);

            return redirect()->route('parent.dashboard')->with('success', 'Welcome to Teehive!');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Registration error', [
                'email' => $signup['email'],
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $form->withErrors(['email' => 'Registration failed. Please try again.']);
        }
    }
}
