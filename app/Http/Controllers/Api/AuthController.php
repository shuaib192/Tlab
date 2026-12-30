<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChildProfile;
use App\Models\User;
use App\Services\EdfricaAuthService;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    private const DAYS = 90;

    public function parent(Request $request, EdfricaAuthService $auth)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = $auth->resolveUser($data['email'], $data['password']);

        abort_unless($user, 422, 'That email or password is not correct.');
        abort_if($user->isSuspended(), 403, 'This account is suspended. Contact Teehive support.');
        // Staff accounts can have a second login step, which only the website has.
        abort_if($user->isStaff(), 403, 'Staff accounts sign in at teehive.org.');

        return $this->token($user, 'parent');
    }

    public function student(Request $request)
    {
        $data = $request->validate(['username' => 'required|string|max:255', 'pin' => 'required|digits:4']);
        $child = ChildProfile::where('username', $data['username'])->first();

        abort_unless($child && $child->verifyPin($data['pin']), 422, 'That username or PIN is not correct.');
        abort_if(! $child->parent || $child->parent->isSuspended(), 403, 'This account is suspended. Contact Teehive support.');

        return $this->token($child, 'student');
    }

    /** Hands the phone to a child: the parent is signed out so the child cannot go back. */
    public function switchToChild(Request $request, ChildProfile $child)
    {
        abort_unless($child->user_id === $request->user()->id, 404);
        $response = $this->token($child, 'student');
        $request->user()->currentAccessToken()->delete();

        return $response;
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    private function token(User|ChildProfile $owner, string $role)
    {
        return ['role' => $role, 'token' => $owner->createToken("app-{$role}", [$role], now()->addDays(self::DAYS))->plainTextToken];
    }
}
