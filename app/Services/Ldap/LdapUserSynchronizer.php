<?php

namespace App\Services\Ldap;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LdapUserSynchronizer
{
    public function __construct(
        private readonly LdapRoleMapper $roleMapper,
    ) {
        //
    }

    public function sync(LdapUserData $ldapUser): User
    {
        $externalId = $this->normalizeExternalId($ldapUser->externalId);
        if ($externalId === null || trim($externalId) === '' || strlen($externalId) > 255) {
            throw LdapAuthenticationException::notAuthorized();
        }

        $roleSlugs = $this->roleMapper->roleSlugsForGroups($ldapUser->groups);

        try {
            $user = DB::transaction(function () use ($ldapUser, $externalId, $roleSlugs): ?User {
                $user = User::query()->where('external_id', $externalId)->lockForUpdate()->first();
                if ($user !== null && ($user->auth_source !== 'ldap'
                    || $user->is_active !== true
                    || ! hash_equals($user->external_id, $externalId))) {
                    throw LdapAuthenticationException::notAuthorized();
                }

                $roleIds = Role::query()->whereIn('slug', $roleSlugs)->pluck('id')->all();
                if (count($roleIds) !== count($roleSlugs)) {
                    throw LdapAuthenticationException::unavailable();
                }

                if ($roleIds === []) {
                    if ($user !== null) {
                        $this->invalidateSessions($user);
                        $user->roles()->detach();
                        $user->save();
                    }

                    return null;
                }

                $email = $ldapUser->email ?: $this->fallbackEmail($ldapUser->username);
                $collision = User::query()
                    ->when($user !== null, fn ($query) => $query->whereKeyNot($user->getKey()))
                    ->where(fn ($query) => $query->where('username', $ldapUser->username)->orWhere('email', $email))
                    ->exists();
                if ($collision) {
                    throw LdapAuthenticationException::notAuthorized();
                }

                $user ??= new User;
                $displayName = $ldapUser->displayName ?: $ldapUser->username;
                $user->forceFill([
                    'username' => $ldapUser->username,
                    'name' => $displayName,
                    'display_name' => $displayName,
                    'email' => $email,
                    'ldap_dn' => $ldapUser->dn,
                    'external_id' => $externalId,
                    'department' => $ldapUser->department,
                    'auth_source' => 'ldap',
                    'is_active' => true,
                    'last_login_at' => now(),
                ]);

                if (! $user->exists || empty($user->password)
                    || $user->roles()->pluck('roles.id')->all() !== $roleIds) {
                    $this->invalidateSessions($user);
                }

                $user->save();
                $user->roles()->sync($roleIds);

                return $user->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // A concurrent identity write must not link the login to another row.
            throw LdapAuthenticationException::notAuthorized();
        }

        return $user ?? throw LdapAuthenticationException::notAuthorized();
    }

    private function invalidateSessions(User $user): void
    {
        $user->password = Str::random(64);
        $user->setRememberToken(null);
    }

    private function normalizeExternalId(?string $externalId): ?string
    {
        if ($externalId === null || $externalId === '') {
            return $externalId;
        }

        // LDAP unique identifiers can be binary attributes, such as directory GUIDs.
        // Normalize them before storing in a text column to avoid invalid UTF-8 writes.
        if (! mb_check_encoding($externalId, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $externalId)) {
            return 'base64:'.base64_encode($externalId);
        }

        // A text identifier cannot occupy the namespace of encoded binary IDs.
        return str_starts_with(strtolower($externalId), 'base64:') ? null : $externalId;
    }

    private function fallbackEmail(string $username): string
    {
        $safeUsername = Str::of($username)
            ->lower()
            ->replaceMatches('/[^a-z0-9._-]+/', '.')
            ->trim('.')
            ->value();

        return ($safeUsername !== '' ? $safeUsername : 'ldap-user').'.ldap.local';
    }
}
