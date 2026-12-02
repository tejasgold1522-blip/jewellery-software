<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Locks the non-GST panel after a period of inactivity (NONGST_IDLE_MINUTES, default 15). */
class NonGstSessionTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        $idleSeconds = (int) (env('NONGST_IDLE_MINUTES') ?: 15) * 60;
        $lastSeen = (int) $request->session()->get('nongst_last_seen', 0);

        if (Auth::guard('nongst')->check() && $lastSeen && now()->timestamp - $lastSeen > $idleSeconds) {
            Auth::guard('nongst')->logout();
            $request->session()->forget('nongst_last_seen');
            return redirect()->route('nongst.login')->withErrors(['username' => 'Panel locked after inactivity. Sign in again.']);
        }

        $request->session()->put('nongst_last_seen', now()->timestamp);
        return $next($request);
    }
}
