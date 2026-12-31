<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

class EdfricaAuthService
{
    protected $baseUrl;

    public function __construct()
    {
        $this->baseUrl = config('services.edfrica.url', 'https://auth.edfrica.org');
    }

    public function login($email, $password)
    {
        $response = Http::acceptJson()->post("{$this->baseUrl}/api/login", [
            'email' => $email,
            'password' => $password,
        ]);

        return $response->json();
    }

    public function register($data)
    {
        $response = Http::acceptJson()->post("{$this->baseUrl}/api/register", $data);

        return $response->json();
    }

    public function forgotPassword($email)
    {
        $response = Http::acceptJson()->post("{$this->baseUrl}/api/forgot-password", [
            'email' => $email,
        ]);

        return $response->json();
    }

    public function resetPassword($data)
    {
        $response = Http::acceptJson()->post("{$this->baseUrl}/api/reset-password", $data);

        return $response->json();
    }

    public function getUser($token)
    {
        $response = Http::withToken($token)->acceptJson()->get("{$this->baseUrl}/api/user");

        return $response->json();
    }

    /** Check the central account server first, then the local account. */
    public function resolveUser(string $email, string $password): ?User
    {
        // After a reset by SMS only the new password counts, not the one the central server still has.
        $local = User::where('email', $email)->where('password_is_local', true)->first();
        if ($local) {
            return Hash::check($password, $local->password) ? $local : null;
        }

        try {
            $result = $this->login($email, $password);

            if (isset($result['user'])) {
                return User::updateOrCreate(
                    ['edfrica_id' => $result['user']['id']],
                    [
                        'name' => $result['user']['name'],
                        'email' => $result['user']['email'],
                        'password' => Hash::make($password),
                        'role' => $result['user']['role'] ?? 'parent',
                    ]
                );
            }
        } catch (\Exception $e) {
            // Auth server unreachable — fall through to local check
        }

        if (Auth::validate(['email' => $email, 'password' => $password])) {
            return Auth::getProvider()->retrieveByCredentials(['email' => $email]);
        }

        return null;
    }
}
