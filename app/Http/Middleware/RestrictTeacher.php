<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A teacher account (role Enseignant) only reaches its sessions, their attendance and the reminders:
 * no students' files, no payments, no settings. The home page sends it to its sessions.
 */
class RestrictTeacher
{
    /** Route names a teacher may open. */
    public const ALLOWED = [
        'sessions.*', 'reminders.index', 'push.*', 'logout', 'locale.switch', 'login',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->isTeacher()) return $next($request);

        if ($request->routeIs('dashboard')) return redirect()->route('sessions.index');
        abort_unless($request->routeIs(...self::ALLOWED), 403, 'هاد الصفحة ماشي ديال الأستاذ.');

        return $next($request);
    }
}
