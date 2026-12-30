<?php

namespace App\Http\Middleware;

use App\Models\ChildProfile;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/** App tokens belong either to a parent (User) or to a child (ChildProfile). */
class EnsureAppRole
{
    public function handle(Request $request, Closure $next, string $role)
    {
        $owner = $request->user();
        abort_unless($role === 'parent' ? $owner instanceof User : $owner instanceof ChildProfile, 403);

        $parent = $owner instanceof ChildProfile ? $owner->parent : $owner;
        abort_if(! $parent || $parent->isSuspended(), 403, 'This account is suspended. Contact Teehive support.');

        return $next($request);
    }
}
