<?php

namespace App\Http\Middleware;

use App\Services\Auth\DemoAuthenticator;
use App\Services\Ldap\LdapSession;
use App\Support\HelpdeskAuth;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureHelpdeskAuthenticated
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (($user = $request->user()) !== null) {
            if ($user->is_active === false
                || ($user->auth_source === 'ldap' && ! app(LdapSession::class)->valid($request, $user))
                || ($user->auth_source === 'local-demo' && ! app(DemoAuthenticator::class)->enabled())) {
                Auth::logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->guest(route('login'));
            }

            return $next($request);
        }

        if (
            config('helpdesk.auth.allow_temporary_user_fallback', false)
            && app(HelpdeskAuth::class)->user() !== null
        ) {
            return $next($request);
        }

        return redirect()->guest(route('login'));
    }
}
