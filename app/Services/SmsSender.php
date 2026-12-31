<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmsSender
{
    public function enabled(): bool
    {
        $sms = config('services.sms');

        return match ($sms['driver']) {
            'termii' => filled($sms['termii']['url']) && filled($sms['termii']['key']) && filled($sms['termii']['sender']),
            'twilio' => filled($sms['twilio']['sid']) && filled($sms['twilio']['token']) && filled($sms['twilio']['from']),
            'log' => ! app()->isProduction(),
            default => false,
        };
    }

    /** Turns 0803..., 234803... or +234 803... into +234803..., or null if it is not a Nigerian mobile number. */
    public static function normalise(?string $phone): ?string
    {
        $digits = preg_replace('/[\s().-]+/', '', (string) $phone);

        return preg_match('/^(?:\+?234|0)0?([789][01]\d{8})$/', $digits, $match) ? '+234'.$match[1] : null;
    }

    public function send(string $phone, string $message): void
    {
        $sms = config('services.sms');

        if (! $this->enabled()) {
            throw new RuntimeException('SMS is not set up.');
        }

        if ($sms['driver'] === 'log') {
            Log::info("SMS to {$phone}: {$message}");

            return;
        }

        if ($sms['driver'] === 'termii') {
            // The "dnd" route is the one Termii requires for codes. It must be switched on for the account.
            $response = Http::timeout(15)->acceptJson()->post(rtrim($sms['termii']['url'], '/').'/api/sms/send', [
                'api_key' => $sms['termii']['key'],
                'to' => ltrim($phone, '+'),
                'from' => $sms['termii']['sender'],
                'sms' => $message,
                'type' => 'plain',
                'channel' => 'dnd',
            ]);
            $sent = $response->successful() && $response->json('code') === 'ok';
        } else {
            $response = Http::timeout(15)->asForm()
                ->withBasicAuth($sms['twilio']['sid'], $sms['twilio']['token'])
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sms['twilio']['sid']}/Messages.json", [
                    'To' => $phone,
                    'From' => $sms['twilio']['from'],
                    'Body' => $message,
                ]);
            $sent = $response->successful();
        }

        if (! $sent) {
            throw new RuntimeException("SMS provider answered {$response->status()}: ".$response->json('message'));
        }
    }
}
