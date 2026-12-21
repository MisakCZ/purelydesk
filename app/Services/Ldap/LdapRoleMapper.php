<?php

namespace App\Services\Ldap;

use App\Models\Role;

class LdapRoleMapper
{
    /**
     * @param  array<int, string>  $groups
     * @return array<int, string>
     */
    public function roleSlugsForGroups(array $groups): array
    {
        $normalizedGroups = array_map($this->normalize(...), $groups);

        if ($this->matchesAnyConfiguredGroup($normalizedGroups, 'role_admin_groups')) {
            return [Role::SLUG_ADMIN];
        }

        if ($this->matchesAnyConfiguredGroup($normalizedGroups, 'role_solver_groups')) {
            return [Role::SLUG_SOLVER];
        }

        if ($this->matchesAnyConfiguredGroup($normalizedGroups, 'role_user_groups')) {
            return [Role::SLUG_USER];
        }

        if (config('helpdesk.ldap.allow_default_user_role', true)) {
            return [Role::SLUG_USER];
        }

        return [];
    }

    /**
     * @param  array<int, string>  $normalizedGroups
     */
    private function matchesAnyConfiguredGroup(array $normalizedGroups, string $configKey): bool
    {
        foreach ($this->configuredGroups($configKey) as $configuredGroup) {
            if (in_array($configuredGroup, $normalizedGroups, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function configuredGroups(string $configKey): array
    {
        $value = (string) config('helpdesk.ldap.'.$configKey, '');

        // Commas belong to DNs; use semicolons to separate configured DNs.
        $groups = array_map($this->normalize(...), explode(';', $value));

        return array_values(array_unique(array_filter($groups,
            static fn (string $group): bool => preg_match('/^[a-z][a-z0-9-]*=.+,[a-z][a-z0-9-]*=.+$/iD', $group) === 1,
        )));
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
