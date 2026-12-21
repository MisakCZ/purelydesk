<?php

namespace App\Services\Ldap;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class LdapSession
{
    private const KEY = 'helpdesk.ldap_session';

    public const MAX_MINUTES = 480;

    public function prepareRememberToken(User $user): bool
    {
        $token = 'ldap1:'.now()->addMinutes(self::MAX_MINUTES)->timestamp.':'.Str::random(60);
        $updated = User::query()->whereKey($user->getKey())
            ->where('is_active', true)
            ->where('password', $user->getAuthPassword())
            ->update([$user->getRememberTokenName() => $token]);

        if ($updated !== 1) {
            return false;
        }

        $user->setRememberToken($token);

        return true;
    }

    public function start(Request $request, User $user): void
    {
        $request->session()->put(self::KEY, [
            'user' => $user->getAuthIdentifier(),
            'stamp' => $this->stamp($user),
            'until' => now()->addMinutes(self::MAX_MINUTES)->timestamp,
        ]);
    }

    public function valid(Request $request, User $user): bool
    {
        if (! config('helpdesk.ldap.enabled', false)) {
            return false;
        }

        $state = $request->session()->get(self::KEY);
        if ($state === null && Auth::viaRemember() && config('helpdesk.auth.remember_login_enabled', true)) {
            // Validate the issuance deadline stored with this specific token.
            // Legacy cookies and tokens rotated by the framework cannot renew it.
            $token = (string) $user->getRememberToken();
            if (! preg_match('/^ldap1:([0-9]{1,12}):[a-zA-Z0-9]{60}$/D', $token, $parts)) {
                return false;
            }

            $state = [
                'user' => $user->getAuthIdentifier(),
                'stamp' => $this->stamp($user),
                'until' => (int) $parts[1],
            ];
            $request->session()->put(self::KEY, $state);
        }

        return is_array($state)
            && ($state['user'] ?? null) === $user->getAuthIdentifier()
            && is_string($state['stamp'] ?? null)
            && hash_equals($state['stamp'], $this->stamp($user))
            && is_int($state['until'] ?? null)
            && $state['until'] > now()->timestamp;
    }

    private function stamp(User $user): string
    {
        return hash('sha256', $user->getAuthPassword());
    }
}
