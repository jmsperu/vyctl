<?php

namespace App\Services;

use App\Models\DirectoryGroup;
use App\Models\DirectoryServer;
use Illuminate\Support\Facades\Log;

class LdapService
{
    private $connection = null;
    private DirectoryServer $server;

    public function __construct(DirectoryServer $server)
    {
        $this->server = $server;
    }

    /**
     * Connect and bind to the LDAP/AD server.
     */
    public function connect(): bool
    {
        try {
            $uri = $this->server->getLdapUri();
            $this->connection = ldap_connect($uri);

            if (!$this->connection) {
                $this->updateStatus('error', 'Failed to create LDAP connection');
                return false;
            }

            ldap_set_option($this->connection, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($this->connection, LDAP_OPT_REFERRALS, 0);
            ldap_set_option($this->connection, LDAP_OPT_NETWORK_TIMEOUT, 10);

            if ($this->server->use_tls && !$this->server->use_ssl) {
                if (!@ldap_start_tls($this->connection)) {
                    $this->updateStatus('error', 'STARTTLS failed: ' . ldap_error($this->connection));
                    return false;
                }
            }

            if ($this->server->bind_dn && $this->server->bind_password) {
                $bound = @ldap_bind(
                    $this->connection,
                    $this->server->bind_dn,
                    $this->server->bind_password
                );
            } else {
                $bound = @ldap_bind($this->connection);
            }

            if (!$bound) {
                $this->updateStatus('error', 'Bind failed: ' . ldap_error($this->connection));
                return false;
            }

            $this->updateStatus('connected', null);
            return true;
        } catch (\Exception $e) {
            $this->updateStatus('error', $e->getMessage());
            return false;
        }
    }

    /**
     * Test the connection without persisting state.
     */
    public function testConnection(): array
    {
        $connected = $this->connect();

        if ($connected) {
            $this->disconnect();
            return ['success' => true, 'message' => 'Connection successful'];
        }

        return [
            'success' => false,
            'message' => $this->server->status_message ?? 'Connection failed',
        ];
    }

    /**
     * Fetch users from the directory.
     */
    public function fetchUsers(int $limit = 500): array
    {
        if (!$this->ensureConnected()) {
            return [];
        }

        $searchBase = $this->server->user_search_base ?: $this->server->base_dn;
        $filter = $this->server->user_filter ?: '(objectClass=user)';

        $attributes = [
            'cn', 'sAMAccountName', 'userPrincipalName', 'displayName',
            'mail', 'memberOf', 'whenCreated', 'lastLogon',
            'userAccountControl', 'distinguishedName', 'description',
        ];

        $result = @ldap_search(
            $this->connection,
            $searchBase,
            $filter,
            $attributes,
            0,
            $limit
        );

        if (!$result) {
            Log::warning('LDAP user search failed', [
                'server' => $this->server->name,
                'error' => ldap_error($this->connection),
            ]);
            return [];
        }

        $entries = ldap_get_entries($this->connection, $result);
        $users = [];

        for ($i = 0; $i < ($entries['count'] ?? 0); $i++) {
            $entry = $entries[$i];
            $users[] = $this->mapUserEntry($entry);
        }

        return $users;
    }

    /**
     * Fetch groups from the directory and sync to database.
     */
    public function syncGroups(): int
    {
        if (!$this->ensureConnected()) {
            return 0;
        }

        $searchBase = $this->server->group_search_base ?: $this->server->base_dn;
        $filter = $this->server->group_filter ?: '(objectClass=group)';

        $attributes = ['cn', 'distinguishedName', 'description', 'member', 'displayName'];

        $result = @ldap_search(
            $this->connection,
            $searchBase,
            $filter,
            $attributes,
            0,
            1000
        );

        if (!$result) {
            Log::warning('LDAP group search failed', [
                'server' => $this->server->name,
                'error' => ldap_error($this->connection),
            ]);
            return 0;
        }

        $entries = ldap_get_entries($this->connection, $result);
        $synced = 0;

        for ($i = 0; $i < ($entries['count'] ?? 0); $i++) {
            $entry = $entries[$i];
            $dn = $entry['distinguishedname'][0] ?? $entry['dn'] ?? '';
            $cn = $entry['cn'][0] ?? '';

            if (!$dn || !$cn) {
                continue;
            }

            $members = [];
            if (isset($entry['member'])) {
                for ($j = 0; $j < ($entry['member']['count'] ?? 0); $j++) {
                    $members[] = $entry['member'][$j];
                }
            }

            DirectoryGroup::updateOrCreate(
                [
                    'directory_server_id' => $this->server->id,
                    'dn' => $dn,
                ],
                [
                    'cn' => $cn,
                    'display_name' => $entry['displayname'][0] ?? null,
                    'description' => $entry['description'][0] ?? null,
                    'member_count' => count($members),
                    'members' => $members,
                    'last_synced_at' => now(),
                ]
            );

            $synced++;
        }

        // Remove groups that no longer exist in the directory
        $this->server->groups()
            ->where('last_synced_at', '<', now()->subMinutes(5))
            ->delete();

        $this->server->update(['last_sync_at' => now()]);

        return $synced;
    }

    /**
     * Search for a specific user by sAMAccountName or UPN.
     */
    public function findUser(string $username): ?array
    {
        if (!$this->ensureConnected()) {
            return null;
        }

        $searchBase = $this->server->user_search_base ?: $this->server->base_dn;
        $filter = "(&{$this->server->user_filter}(|(sAMAccountName={$username})(userPrincipalName={$username})))";

        $result = @ldap_search(
            $this->connection,
            $searchBase,
            $filter,
            ['*'],
            0,
            1
        );

        if (!$result) {
            return null;
        }

        $entries = ldap_get_entries($this->connection, $result);

        if (($entries['count'] ?? 0) === 0) {
            return null;
        }

        return $this->mapUserEntry($entries[0]);
    }

    /**
     * Map an LDAP entry to a clean user array.
     */
    private function mapUserEntry(array $entry): array
    {
        $groups = [];
        if (isset($entry['memberof'])) {
            for ($j = 0; $j < ($entry['memberof']['count'] ?? 0); $j++) {
                // Extract CN from DN
                if (preg_match('/^CN=([^,]+)/i', $entry['memberof'][$j], $m)) {
                    $groups[] = $m[1];
                }
            }
        }

        $uac = (int) ($entry['useraccountcontrol'][0] ?? 0);
        $disabled = ($uac & 2) !== 0;

        return [
            'dn' => $entry['distinguishedname'][0] ?? $entry['dn'] ?? '',
            'username' => $entry['samaccountname'][0] ?? '',
            'upn' => $entry['userprincipalname'][0] ?? '',
            'display_name' => $entry['displayname'][0] ?? $entry['cn'][0] ?? '',
            'email' => $entry['mail'][0] ?? '',
            'description' => $entry['description'][0] ?? '',
            'groups' => $groups,
            'disabled' => $disabled,
            'last_logon' => isset($entry['lastlogon'][0]) ? $this->convertWindowsTimestamp($entry['lastlogon'][0]) : null,
            'created' => $entry['whencreated'][0] ?? null,
        ];
    }

    /**
     * Convert Windows FILETIME to ISO 8601.
     */
    private function convertWindowsTimestamp(string $timestamp): ?string
    {
        if ($timestamp === '0' || $timestamp === '9223372036854775807') {
            return null;
        }

        $unixTimestamp = ($timestamp / 10000000) - 11644473600;

        if ($unixTimestamp < 0) {
            return null;
        }

        return date('Y-m-d\TH:i:s\Z', (int) $unixTimestamp);
    }

    private function ensureConnected(): bool
    {
        if ($this->connection) {
            return true;
        }
        return $this->connect();
    }

    private function updateStatus(string $status, ?string $message): void
    {
        $this->server->update([
            'status' => $status,
            'status_message' => $message,
        ]);
    }

    public function disconnect(): void
    {
        if ($this->connection) {
            @ldap_unbind($this->connection);
            $this->connection = null;
        }
    }

    public function __destruct()
    {
        $this->disconnect();
    }
}
