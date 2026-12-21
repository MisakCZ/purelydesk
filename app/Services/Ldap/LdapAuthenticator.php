<?php

namespace App\Services\Ldap;

use App\Models\User;

class LdapAuthenticator
{
    public function __construct(
        private readonly LdapUserSynchronizer $synchronizer,
    ) {
        //
    }

    public function authenticate(string $username, string $password): User
    {
        $username = trim($username);

        if (! config('helpdesk.ldap.enabled', false) || $username === '' || $password === '') {
            throw LdapAuthenticationException::invalidCredentials();
        }

        if (! extension_loaded('ldap')) {
            report(new \RuntimeException('LDAP extension is not loaded.'));

            throw LdapAuthenticationException::unavailable();
        }

        $serviceConnection = $this->connect();
        $this->bindServiceAccount($serviceConnection);

        $entry = $this->findUserEntry($serviceConnection, $username);
        $userDn = (string) ($entry['dn'] ?? '');

        if ($userDn === '') {
            throw LdapAuthenticationException::invalidCredentials();
        }

        $userConnection = $this->connect();

        if (! @ldap_bind($userConnection, $userDn, $password)) {
            throw LdapAuthenticationException::invalidCredentials();
        }

        $externalIds = $this->entryValues($entry, (string) config('helpdesk.ldap.unique_id_attribute', 'guid'));
        if (count($externalIds) !== 1) {
            throw LdapAuthenticationException::notAuthorized();
        }

        $ldapUsername = $this->entryValue($entry, config('helpdesk.ldap.username_attribute', 'uid')) ?? $username;

        return $this->synchronizer->sync(new LdapUserData(
            username: $ldapUsername,
            dn: $userDn,
            email: $this->entryValue($entry, config('helpdesk.ldap.email_attribute', 'mail')),
            displayName: $this->entryDisplayName($entry, $ldapUsername),
            externalId: $externalIds[0],
            department: $this->entryValue($entry, config('helpdesk.ldap.department_attribute', 'department')),
            groups: $this->resolveGroups($serviceConnection, $entry),
        ));
    }

    /**
     * @return \LDAP\Connection
     */
    private function connect(): mixed
    {
        $uri = $this->secureUri();
        $encryption = strtolower((string) config('helpdesk.ldap.encryption', 'starttls'));

        // OpenLDAP reads the process default when it creates a TLS context.
        if (! defined('LDAP_OPT_X_TLS_REQUIRE_CERT') || ! defined('LDAP_OPT_X_TLS_DEMAND')
            || ! @ldap_set_option(null, LDAP_OPT_X_TLS_REQUIRE_CERT, LDAP_OPT_X_TLS_DEMAND)) {
            throw LdapAuthenticationException::unavailable();
        }

        $connection = @ldap_connect($uri);

        if ($connection === false
            || ! ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3)
            || ! ldap_set_option($connection, LDAP_OPT_REFERRALS, 0)) {
            throw LdapAuthenticationException::unavailable();
        }

        $timeout = max(1, min(30, (int) config('helpdesk.ldap.network_timeout', 5)));
        if (! ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, $timeout)
            || ($encryption === 'starttls' && ! @ldap_start_tls($connection))) {
            throw LdapAuthenticationException::unavailable();
        }

        return $connection;
    }

    private function secureUri(): string
    {
        $host = trim((string) config('helpdesk.ldap.host', ''));
        $encryption = strtolower((string) config('helpdesk.ldap.encryption', 'starttls'));
        $scheme = match ($encryption) {
            'ldaps' => 'ldaps',
            'starttls' => 'ldap',
            default => throw LdapAuthenticationException::unavailable(),
        };
        $endpoint = parse_url(str_contains($host, '://') ? $host : $scheme.'://'.$host);
        $hostname = $endpoint['host'] ?? '';
        $port = $endpoint['port'] ?? (int) config('helpdesk.ldap.port', $scheme === 'ldaps' ? 636 : 389);

        if (($endpoint['scheme'] ?? null) !== $scheme
            || array_diff(array_keys($endpoint ?: []), ['scheme', 'host', 'port'])
            || (! preg_match('/^[a-z0-9._-]+$/iD', $hostname)
                && ! filter_var(trim($hostname, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6))
            || $port < 1 || $port > 65535) {
            throw LdapAuthenticationException::unavailable();
        }

        return $scheme.'://'.$hostname.':'.$port;
    }

    /**
     * @param  \LDAP\Connection  $connection
     */
    private function bindServiceAccount(mixed $connection): void
    {
        $bindDn = (string) config('helpdesk.ldap.bind_dn', '');
        $bindPassword = (string) config('helpdesk.ldap.bind_password', '');
        if (($bindDn === '') !== ($bindPassword === '')) {
            throw LdapAuthenticationException::unavailable();
        }

        $bound = $bindDn !== ''
            ? @ldap_bind($connection, $bindDn, $bindPassword)
            : @ldap_bind($connection);

        if (! $bound) {
            throw LdapAuthenticationException::unavailable();
        }
    }

    /**
     * @param  \LDAP\Connection  $connection
     * @return array<string, mixed>
     */
    private function findUserEntry(mixed $connection, string $username): array
    {
        $baseDn = (string) config('helpdesk.ldap.base_dn', '');
        $filterTemplate = (string) config('helpdesk.ldap.user_filter', '(&(objectClass=person)(uid={username}))');

        if ($baseDn === '' || ! str_contains($filterTemplate, '{username}')) {
            throw LdapAuthenticationException::unavailable();
        }

        $filter = str_replace('{username}', $this->escapeFilterValue($username), $filterTemplate);
        $attributes = array_values(array_unique(array_filter([
            config('helpdesk.ldap.username_attribute', 'uid'),
            config('helpdesk.ldap.email_attribute', 'mail'),
            ...$this->displayNameAttributes(),
            config('helpdesk.ldap.unique_id_attribute', 'guid'),
            config('helpdesk.ldap.department_attribute', 'department'),
            ...$this->configuredList('user_group_attributes'),
        ])));

        $search = @ldap_search($connection, $baseDn, $filter, $attributes);

        if ($search === false) {
            throw LdapAuthenticationException::unavailable();
        }

        $entries = ldap_get_entries($connection, $search);

        if ($entries === false) {
            throw LdapAuthenticationException::unavailable();
        }

        if (($entries['count'] ?? 0) !== 1) {
            throw LdapAuthenticationException::invalidCredentials();
        }

        return $entries[0];
    }

    /**
     * @param  \LDAP\Connection  $connection
     * @param  array<string, mixed>  $entry
     * @return array<int, string>
     */
    private function resolveGroups(mixed $connection, array $entry): array
    {
        if (! config('helpdesk.ldap.groups_enabled', false)) {
            return [];
        }

        $groups = $this->groupsFromUserAttributes($entry);

        return array_values(array_unique([
            ...$groups,
            ...$this->groupsFromSearch($connection, $entry),
        ]));
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<int, string>
     */
    private function groupsFromUserAttributes(array $entry): array
    {
        $groups = [];

        foreach ($this->configuredList('user_group_attributes') as $attribute) {
            $values = $this->entryValues($entry, $attribute);

            foreach ($values as $value) {
                $groups[] = $value;
            }
        }

        return $groups;
    }

    /**
     * @param  \LDAP\Connection  $connection
     * @param  array<string, mixed>  $entry
     * @return array<int, string>
     */
    private function groupsFromSearch(mixed $connection, array $entry): array
    {
        $baseDn = (string) config('helpdesk.ldap.group_base_dn', '');

        if ($baseDn === '') {
            return [];
        }

        $userDn = (string) ($entry['dn'] ?? '');
        $memberAttribute = (string) config('helpdesk.ldap.group_member_attribute', 'member');
        $filterTemplate = (string) config('helpdesk.ldap.group_filter', '(objectClass=groupOfNames)');

        $filter = str_contains($filterTemplate, '{dn}')
            || str_contains($filterTemplate, '{username}')
            || str_contains($filterTemplate, '{external_id}')
            ? str_replace(
                ['{dn}', '{username}', '{external_id}'],
                [
                    $this->escapeFilterValue($userDn),
                    $this->escapeFilterValue($this->entryValue($entry, config('helpdesk.ldap.username_attribute', 'uid')) ?? ''),
                    $this->escapeFilterValue($this->entryValue($entry, config('helpdesk.ldap.unique_id_attribute', 'guid')) ?? ''),
                ],
                $filterTemplate,
            )
            : sprintf('(&%s(%s=%s))', $filterTemplate, $memberAttribute, $this->escapeFilterValue($userDn));

        $search = @ldap_search($connection, $baseDn, $filter, ['1.1']);

        if ($search === false) {
            throw LdapAuthenticationException::unavailable();
        }

        $entries = ldap_get_entries($connection, $search);
        if ($entries === false) {
            throw LdapAuthenticationException::unavailable();
        }
        $groups = [];

        for ($index = 0; $index < (int) ($entries['count'] ?? 0); $index++) {
            if (isset($entries[$index]['dn'])) {
                $groups[] = (string) $entries[$index]['dn'];
            }

        }

        return $groups;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function entryValue(array $entry, mixed $attribute): ?string
    {
        return $this->entryValues($entry, (string) $attribute)[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function entryDisplayName(array $entry, string $username): ?string
    {
        $firstValue = null;

        foreach ($this->displayNameAttributes() as $attribute) {
            $value = $this->entryValue($entry, $attribute);

            if ($value === null || trim($value) === '') {
                continue;
            }

            $firstValue ??= $value;

            if (strcasecmp(trim($value), trim($username)) !== 0) {
                return $value;
            }
        }

        return $firstValue;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return array<int, string>
     */
    private function entryValues(array $entry, string $attribute): array
    {
        $attribute = strtolower($attribute);

        if ($attribute === '' || ! isset($entry[$attribute])) {
            return [];
        }

        $values = [];
        $count = (int) ($entry[$attribute]['count'] ?? 0);

        for ($index = 0; $index < $count; $index++) {
            if (isset($entry[$attribute][$index]) && $entry[$attribute][$index] !== '') {
                $values[] = (string) $entry[$attribute][$index];
            }
        }

        return $values;
    }

    /**
     * @return array<int, string>
     */
    private function configuredList(string $key): array
    {
        return array_values(array_filter(array_map(
            'trim',
            preg_split('/[,;]/', (string) config('helpdesk.ldap.'.$key, '')) ?: [],
        )));
    }

    /**
     * @return array<int, string>
     */
    private function displayNameAttributes(): array
    {
        return array_values(array_unique(array_filter([
            (string) config('helpdesk.ldap.display_name_attribute', 'cn'),
            ...$this->configuredList('display_name_attributes'),
            'displayName',
            'fullName',
            'cn',
        ])));
    }

    private function escapeFilterValue(string $value): string
    {
        if (function_exists('ldap_escape')) {
            return ldap_escape($value, '', LDAP_ESCAPE_FILTER);
        }

        return str_replace(
            ['\\', '*', '(', ')', "\x00"],
            ['\\5c', '\\2a', '\\28', '\\29', '\\00'],
            $value,
        );
    }
}
