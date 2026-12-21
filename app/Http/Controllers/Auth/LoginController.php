<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\DemoAuthenticator;
use App\Services\Ldap\LdapAuthenticationException;
use App\Services\Ldap\LdapAuthenticator;
use App\Services\Ldap\LdapSession;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create(DemoAuthenticator $demoAuthenticator): View
    {
        return view('auth.login', [
            'demoLoginEnabled' => $demoAuthenticator->enabled(),
            'rememberLoginEnabled' => (bool) config('helpdesk.auth.remember_login_enabled', true),
            'rememberLoginDefault' => (bool) config('helpdesk.auth.remember_login_default', false),
        ]);
    }

    public function store(
        Request $request,
        LdapAuthenticator $ldapAuthenticator,
        DemoAuthenticator $demoAuthenticator,
    ): RedirectResponse {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'regex:/^[^\x00\(\)\*\\\\]+$/u'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        if (config('helpdesk.ldap.enabled', false)) {
            try {
                $user = $ldapAuthenticator->authenticate($validated['username'], $validated['password']);
            } catch (LdapAuthenticationException $exception) {
                throw ValidationException::withMessages([
                    'username' => $exception->getMessage(),
                ]);
            }
        } else {
            $user = $demoAuthenticator->authenticate($validated['username'], $validated['password']);

            if ($user === null) {
                throw ValidationException::withMessages([
                    'username' => __('auth.failed'),
                ]);
            }
        }

        $remember = (bool) config('helpdesk.auth.remember_login_enabled', true)
            && $request->boolean('remember');

        if ($user->auth_source === 'ldap' && $remember) {
            if (! app(LdapSession::class)->prepareRememberToken($user)) {
                throw ValidationException::withMessages(['username' => __('auth.failed')]);
            }
            Auth::guard()->setRememberDuration(LdapSession::MAX_MINUTES);
        }

        Auth::login($user, $remember);
        $request->session()->regenerate(true);

        if ($user->auth_source === 'ldap') {
            app(LdapSession::class)->start($request, $user);
        }

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
