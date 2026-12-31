<?php

namespace App\Services;

use App\Mail\SignupCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Six-digit codes sent by email or SMS. Every SMS costs money, so sending is limited. */
class VerificationCodes
{
    private const MINUTES = 10;

    private const TRIES = 5;

    public function __construct(private SmsSender $sms) {}

    public function send(string $purpose, string $contact): void
    {
        $bySms = ! str_contains($contact, '@');
        $limits = [
            ['codes-short:'.sha1($contact), 3, 15 * 60],
            ['codes-day:'.sha1($contact), 10, 24 * 3600],
        ];
        if ($bySms) {
            $limits[] = ['codes-all-sms', (int) config('services.sms.daily_limit'), 24 * 3600];
        }

        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                if ($key === 'codes-all-sms') {
                    Log::warning('The daily SMS limit has been reached.');
                }
                $this->fail($key === 'codes-all-sms'
                    ? 'SMS is not available right now. Please use email instead.'
                    : 'Too many codes sent. Please wait a while and try again.');
            }
        }
        foreach ($limits as [$key, , $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        $code = (string) random_int(100000, 999999);

        try {
            $bySms
                ? $this->sms->send($contact, "Your Teehive code is {$code}. It expires in ".self::MINUTES.' minutes. Do not share it with anyone.')
                : Mail::to($contact)->send(new SignupCode($code));
        } catch (Throwable $e) {
            Log::error('A verification code could not be sent', ['by' => $bySms ? 'sms' : 'email', 'error' => $e->getMessage()]);
            $this->fail('We could not send your code. Please try again'.($bySms ? ' or use email instead.' : ' in a few minutes.'));
        }

        Cache::put($this->key($purpose, $contact), Hash::make($code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear($this->key($purpose, $contact).':tries');
    }

    /** A code works once, and stops working after five wrong tries. */
    public function check(string $purpose, string $contact, string $code): bool
    {
        $key = $this->key($purpose, $contact);
        $hash = Cache::get($key);

        if (! $hash || RateLimiter::hit($key.':tries', self::MINUTES * 60) > self::TRIES || ! Hash::check($code, $hash)) {
            return false;
        }

        Cache::forget($key);

        return true;
    }

    private function key(string $purpose, string $contact): string
    {
        return "code:{$purpose}:".sha1($contact);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['code' => $message]);
    }
}
