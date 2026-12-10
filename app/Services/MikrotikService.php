<?php

namespace App\Services;

use App\Models\Mikrotik;
use App\Models\MikrotikPppoeUser;
use App\Models\Pelanggan;
use Exception;
use Illuminate\Support\Facades\Log;

class MikrotikService
{
    protected $router;
    protected $socket;
    protected $connected = false;
    protected $debug = false;
    protected $error_no;
    protected $error_str;
    protected bool $lastReadReceivedDone = false;

    /**
     * Connect to MikroTik Router
     */
    public function connect(Mikrotik $router)
    {
        if ($this->connected) {
            $this->disconnect();
        }

        $this->router = $router;
        $this->socket = $this->openSocket($router, 5);

        if (!$this->socket) {
            throw new Exception("Connection failed: {$this->error_str} ({$this->error_no})");
        }

        @stream_set_timeout($this->socket, 10);

        // Login process
        if (!$this->login($router->username, $router->decrypted_password)) {
            fclose($this->socket);
            $this->socket = null;
            throw new Exception("Authentication failed for user: {$router->username}");
        }

        $this->connected = true;

        // Update status
        if ($router->exists) {
            $router->update([
                'connection_status' => 'online',
                'last_connected_at' => now(),
                'last_error' => null,
            ]);
        }

        return $this;
    }

    /**
     * Open raw socket to MikroTik RouterOS API (supports plaintext TCP 8728 and TLS 8729).
     *
     * @return resource|false
     */
    protected function openSocket(Mikrotik $router, int $timeout = 5)
    {
        $useSsl = $router->shouldUseSsl();
        $defaultPort = $useSsl ? 8729 : 8728;
        $port = $router->port ?? $defaultPort;
        $scheme = $useSsl ? 'ssl' : 'tcp';
        $target = "{$scheme}://{$router->ip_address}:{$port}";

        if ($useSsl) {
            $verify = $router->ssl_verify ?? true;
            $context = stream_context_create([
                'ssl' => [
                    'verify_peer' => (bool) $verify,
                    'verify_peer_name' => (bool) $verify,
                    'allow_self_signed' => !(bool) $verify,
                ],
            ]);

            return @stream_socket_client(
                $target,
                $this->error_no,
                $this->error_str,
                $timeout,
                STREAM_CLIENT_CONNECT,
                $context
            );
        }

        return @stream_socket_client(
            $target,
            $this->error_no,
            $this->error_str,
            $timeout
        );
    }

    /**
     * Test Connection wrapper
     */
    public function testConnection(Mikrotik $router): array
    {
        try {
            $this->connect($router);
            $this->disconnect();
            
            return [
                'success' => true,
                'message' => 'Connection successful!'
            ];
        } catch (Exception $e) {
            $router->update([
                'connection_status' => 'error',
                'last_error' => $e->getMessage()
            ]);
            
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Sync PPPoE Users and Active Sessions
     */
    public function syncPppoeUsers(Mikrotik $router): array
    {
        try {
            if ($this->connected && $this->router && $this->router->id !== $router->id) {
                $this->disconnect();
            }

            if (!$this->connected) {
                $this->connect($router);
            }

            // Get Secrets (Users)
            $secrets = $this->comm('/ppp/secret/print');
            $this->assertNoTrap($secrets, 'Gagal membaca /ppp/secret');

            // Get Active Connections
            $activeConnections = $this->comm('/ppp/active/print');
            $this->assertNoTrap($activeConnections, 'Gagal membaca /ppp/active');
            $activeMap = [];
            foreach ($activeConnections as $active) {
                if (isset($active['name'])) {
                    $activeMap[$active['name']] = $active;
                }
            }

            // Get PPP Profiles (for users that inherit remote-address from profile)
            $profiles = $this->comm('/ppp/profile/print');
            $this->assertNoTrap($profiles, 'Gagal membaca /ppp/profile');
            $profileMap = [];
            foreach ($profiles as $profile) {
                if (!empty($profile['name'])) {
                    $profileMap[$profile['name']] = $profile;
                }
            }

            $syncedCount = 0;
            $newCount = 0;
            $updatedCount = 0;
            $syncedUsernames = [];

            foreach ($secrets as $secret) {
                // Skip if name is empty
                if (empty($secret['name'])) {
                    continue;
                }

                $username = $secret['name'];
                $syncedUsernames[] = $username;
                $existingPppoeUser = MikrotikPppoeUser::where('mikrotik_id', $router->id)
                    ->where('username', $username)
                    ->first();
                $isActive = isset($activeMap[$username]);
                $lastSeen = $isActive ? now() : $existingPppoeUser?->last_seen;
                $macAddress = $activeMap[$username]['caller-id'] ?? null;
                $profileName = $secret['profile'] ?? 'default';
                $profileRemoteAddress = $profileMap[$profileName]['remote-address'] ?? null;

                // Priority:
                // 1) Active session IP (actual current assigned IP)
                // 2) Secret remote-address (user static)
                // 3) Profile remote-address (can be static IP or pool name)
                $remoteAddress = $activeMap[$username]['address']
                    ?? ($secret['remote-address'] ?? $profileRemoteAddress);
                $status = ($secret['disabled'] ?? 'false') === 'true' ? 'disabled' : 'enabled';

                // Find or Create PPPoE User Record
                $pppoeUser = MikrotikPppoeUser::updateOrCreate(
                    [
                        'mikrotik_id' => $router->id,
                        'username' => $username,
                    ],
                    [
                        'password' => $secret['password'] ?? null,
                        'service' => $secret['service'] ?? 'pppoe',
                        'profile' => $profileName,
                        'local_address' => $secret['local-address'] ?? null,
                        'remote_address' => $remoteAddress,
                        'mac_address' => $macAddress,
                        'status' => $status,
                        'is_active' => $isActive,
                        'last_seen' => $lastSeen,
                    ]
                );

                // Auto-Match with Pelanggan
                if (!$pppoeUser->pelanggan_id) {
                    $pelanggan = Pelanggan::where('pppoe', $username)->first();
                    if ($pelanggan) {
                        $pppoeUser->update(['pelanggan_id' => $pelanggan->id]);
                        $pelanggan->update([
                            'mikrotik_id' => $router->id,
                            'exists_in_mikrotik' => true,
                            'mikrotik_last_checked' => now(),
                            'mikrotik_router_name' => $router->nama,
                            'mikrotik_status' => $status,
                            'mikrotik_ip' => $remoteAddress,
                            'mikrotik_profile' => $profileName,
                        ]);
                    }
                } else {
                    $pppoeUser->pelanggan?->update([
                        'mikrotik_id' => $router->id,
                        'exists_in_mikrotik' => true,
                        'mikrotik_last_checked' => now(),
                        'mikrotik_router_name' => $router->nama,
                        'mikrotik_status' => $status,
                        'mikrotik_ip' => $remoteAddress,
                        'mikrotik_profile' => $profileName,
                    ]);
                }

                if ($pppoeUser->wasRecentlyCreated) {
                    $newCount++;
                } else {
                    $updatedCount++;
                }
                $syncedCount++;
            }

            // Remove stale PPPoE users that no longer exist on this router
            $staleQuery = MikrotikPppoeUser::where('mikrotik_id', $router->id);
            if (!empty($syncedUsernames)) {
                $staleQuery->whereNotIn('username', $syncedUsernames);
            }
            $deletedCount = $staleQuery->delete();

            // Mark unlinked customers on this router whose PPPoE no longer exists
            $stalePelangganQuery = Pelanggan::where('mikrotik_id', $router->id);
            if (!empty($syncedUsernames)) {
                $stalePelangganQuery->whereNotIn('pppoe', $syncedUsernames);
            }
            $stalePelangganQuery->update([
                'exists_in_mikrotik' => false,
                'mikrotik_last_checked' => now(),
            ]);

            return [
                'success' => true,
                'total' => $syncedCount,
                'new' => $newCount,
                'updated' => $updatedCount,
                'deleted' => $deletedCount,
            ];
        } catch (Exception $e) {
            if ($router->exists) {
                $router->update([
                    'connection_status' => 'error',
                    'last_error' => $e->getMessage(),
                ]);
            }

            return [
                'success' => false,
                'total' => 0,
                'new' => 0,
                'updated' => 0,
                'deleted' => 0,
                'message' => $e->getMessage(),
            ];
        } finally {
            $this->disconnect();
        }
    }

    /**
     * Fetch a single PPPoE secret by exact username (returns null if not found; throws on duplicate or missing .id).
     *
     * @throws Exception
     */
    public function getPppoeSecret(Mikrotik $router, string $username): ?array
    {
        if (!$this->connected) {
            $this->connect($router);
        }

        return $this->findSingleRecordByUsername('/ppp/secret/print', $username, 'Secret', allowEmpty: true);
    }

    /**
     * Isolate / Disable PPPoE User on MikroTik
     *
     * @throws Exception
     */
    public function isolateUser(Mikrotik $router, string $username, ?string $isolateProfile = null): array
    {
        if (!$this->connected) {
            $this->connect($router);
        }

        $secret = $this->findSingleRecordByUsername('/ppp/secret/print', $username, 'Secret');
        $secretId = $secret['.id'];

        if ($isolateProfile) {
            $setResponse = $this->comm('/ppp/secret/set', [
                '.id' => $secretId,
                'profile' => $isolateProfile,
                'disabled' => 'no',
            ]);
        } else {
            $setResponse = $this->comm('/ppp/secret/set', [
                '.id' => $secretId,
                'disabled' => 'yes',
            ]);
        }

        $this->assertNoTrap($setResponse, "Gagal mengubah secret PPPoE '{$username}'");

        // Kick active session if online so new policy applies immediately
        $this->kickActiveSessionIfPresent($router, $username);

        if ($router->exists && \Illuminate\Support\Facades\Schema::hasTable('mikrotik_pppoe_users')) {
            MikrotikPppoeUser::where('mikrotik_id', $router->id)
                ->where('username', $username)
                ->update([
                    'status' => $isolateProfile ? 'isolated' : 'disabled',
                    'is_active' => false,
                ]);
        }

        return ['success' => true, 'message' => "Pelanggan '{$username}' berhasil diisolir pada MikroTik."];
    }

    /**
     * Unisolate / Enable PPPoE User on MikroTik
     *
     * @throws Exception
     */
    public function unisolateUser(Mikrotik $router, string $username, ?string $normalProfile = null, bool $disabled = false): array
    {
        if (!$this->connected) {
            $this->connect($router);
        }

        $secret = $this->findSingleRecordByUsername('/ppp/secret/print', $username, 'Secret');
        $secretId = $secret['.id'];

        $params = [
            '.id' => $secretId,
            'disabled' => $disabled ? 'yes' : 'no',
        ];

        if ($normalProfile) {
            $params['profile'] = $normalProfile;
        }

        $setResponse = $this->comm('/ppp/secret/set', $params);
        $this->assertNoTrap($setResponse, "Gagal mengaktifkan kembali secret PPPoE '{$username}'");

        if ($router->exists && \Illuminate\Support\Facades\Schema::hasTable('mikrotik_pppoe_users')) {
            MikrotikPppoeUser::where('mikrotik_id', $router->id)
                ->where('username', $username)
                ->update(['status' => $disabled ? 'disabled' : 'enabled']);
        }

        return ['success' => true, 'message' => "Pelanggan '{$username}' berhasil diaktifkan kembali pada MikroTik."];
    }

    /**
     * Kick active PPPoE session (strict: requires exactly 1 matching active session)
     *
     * @throws Exception
     */
    public function kickActiveSession(Mikrotik $router, string $username): bool
    {
        if (!$this->connected) {
            $this->connect($router);
        }

        $active = $this->findSingleRecordByUsername('/ppp/active/print', $username, 'Sesi aktif');
        $removeResponse = $this->comm('/ppp/active/remove', ['.id' => $active['.id']]);
        $this->assertNoTrap($removeResponse, "Gagal memutus sesi aktif PPPoE '{$username}'");

        return true;
    }

    /**
     * Kick active PPPoE session when user is currently online; still validates exact uniqueness if present.
     *
     * @throws Exception
     */
    public function kickActiveSessionIfPresent(Mikrotik $router, string $username): bool
    {
        if (!$this->connected) {
            $this->connect($router);
        }

        $active = $this->findSingleRecordByUsername('/ppp/active/print', $username, 'Sesi aktif', allowEmpty: true);
        if ($active === null) {
            return false;
        }

        $removeResponse = $this->comm('/ppp/active/remove', ['.id' => $active['.id']]);
        $this->assertNoTrap($removeResponse, "Gagal memutus sesi aktif PPPoE '{$username}'");

        return true;
    }

    /**
     * Find single PPPoE record by exact username and verify `.id` presence.
     *
     * @throws Exception
     */
    protected function findSingleRecordByUsername(string $command, string $username, string $entityLabel, bool $allowEmpty = false): ?array
    {
        $rows = $this->comm($command, ['?name' => $username]);
        $this->assertNoTrap($rows, "Gagal mencari {$entityLabel} PPPoE '{$username}'");

        $matches = array_values(array_filter(
            $rows,
            fn ($row) => is_array($row) && array_key_exists('name', $row) && $row['name'] === $username
        ));

        if (count($matches) === 0) {
            if ($allowEmpty) {
                return null;
            }
            throw new Exception("{$entityLabel} PPPoE '{$username}' tidak ditemukan di MikroTik.");
        }

        if (count($matches) > 1) {
            throw new Exception("Ditemukan " . count($matches) . " {$entityLabel} PPPoE dengan username '{$username}'; operasi dibatalkan.");
        }

        $record = $matches[0];
        if (empty($record['.id'])) {
            throw new Exception("{$entityLabel} PPPoE '{$username}' tidak memiliki '.id' yang valid; operasi dibatalkan.");
        }

        return $record;
    }

    /**
     * Abort if RouterOS API returned any !trap sentence.
     *
     * @throws Exception
     */
    protected function assertNoTrap(array $response, string $contextMessage): void
    {
        foreach ($response as $row) {
            if (is_array($row) && !empty($row['!trap'])) {
                $detail = $row['message'] ?? 'Unknown RouterOS trap';
                throw new Exception("{$contextMessage}: {$detail}");
            }
        }
    }

    public function disconnect()
    {
        if ($this->socket) {
            fclose($this->socket);
            $this->socket = null;
        }
        $this->connected = false;
    }

    // --- Core RouterOS API Logic (Native PHP) ---

    protected function login($username, $password)
    {
        // RouterOS 6.43+ / v7: plain login
        $this->write('/login', [
            'name' => $username,
            'password' => $password,
        ]);
        $response = $this->read();

        if (!$this->lastReadReceivedDone) {
            return false;
        }

        $hasTrap = false;
        foreach ($response as $row) {
            if (isset($row['!trap'])) {
                $hasTrap = true;
                break;
            }
        }

        if (!$hasTrap) {
            return true;
        }

        // Fallback for old RouterOS challenge flow
        $this->write('/login');
        $challenge = $this->read();
        if (!$this->lastReadReceivedDone) {
            return false;
        }
        $token = null;

        foreach ($challenge as $row) {
            if (isset($row['ret'])) {
                $token = $row['ret'];
                break;
            }
        }

        if (!$token) {
            return false;
        }

        $passwordHash = md5(chr(0) . $password . pack('H*', $token));
        $this->write('/login', [
            'name' => $username,
            'response' => '00' . $passwordHash,
        ]);

        $response = $this->read();
        if (!$this->lastReadReceivedDone) {
            return false;
        }
        foreach ($response as $row) {
            if (isset($row['!trap'])) {
                return false;
            }
        }

        return true;
    }
    
    // Simplistic write
    protected function write($command, $param2 = true)
    {
        if ($command) {
            $this->sendWord($command);
        }
        if (is_array($param2)) {
            foreach ($param2 as $k => $v) {
                $key = (string) $k;
                if (is_int($k) && str_starts_with((string) $v, '?')) {
                    $this->sendWord((string) $v);
                } elseif (str_starts_with($key, '?')) {
                    $this->sendWord($key . '=' . $v);
                } else {
                    $this->sendWord('=' . $key . '=' . $v);
                }
            }
            $this->sendWord('');
        } elseif ($param2 === true) {
            $this->sendWord('');
        }
    }

    protected function sendWord($word)
    {
        $len = strlen($word);

        if ($len < 0x80) {
            $prefix = chr($len);
        } elseif ($len < 0x4000) {
            $prefix = chr(($len >> 8) | 0x80) . chr($len & 0xFF);
        } elseif ($len < 0x200000) {
            $prefix = chr(($len >> 16) | 0xC0) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        } elseif ($len < 0x10000000) {
            $prefix = chr(($len >> 24) | 0xE0) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        } else {
            $prefix = chr(0xF0) . chr(($len >> 24) & 0xFF) . chr(($len >> 16) & 0xFF) . chr(($len >> 8) & 0xFF) . chr($len & 0xFF);
        }

        fwrite($this->socket, $prefix);
        fwrite($this->socket, $word);
    }

    protected function read()
    {
        $response = [];
        $current = null;
        $this->lastReadReceivedDone = false;

        while (true) {
            $line = $this->readWord();
            if ($line === null) {
                break;
            }

            if ($line === '!re') {
                if (is_array($current) && !empty($current)) {
                    $response[] = $current;
                }
                $current = [];
                continue;
            }

            if ($line === '!done') {
                $this->lastReadReceivedDone = true;
                if (is_array($current) && !empty($current)) {
                    $response[] = $current;
                }
                break;
            }

            if ($line === '!trap') {
                $current = $current ?? [];
                $current['!trap'] = true;
                continue;
            }

            if (preg_match('/^=([^=]+)=(.*)$/', $line, $matches)) {
                $current = $current ?? [];
                $current[$matches[1]] = $matches[2];
            }
        }

        return $response;
    }

    protected function readWord()
    {
        if (feof($this->socket)) {
            return null;
        }

        $first = fread($this->socket, 1);
        if ($first === '' || $first === false) {
            return null;
        }

        $byte = ord($first);
        $length = 0;

        $readBytes = function ($num) {
            $data = '';
            while (strlen($data) < $num) {
                if (feof($this->socket)) {
                    break;
                }
                $chunk = fread($this->socket, $num - strlen($data));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $data .= $chunk;
            }
            return $data;
        };

        if (($byte & 0x80) === 0x00) {
            $length = $byte;
        } elseif (($byte & 0xC0) === 0x80) {
            $next = $readBytes(1);
            if (strlen($next) < 1) return null;
            $length = (($byte & 0x3F) << 8) + ord($next[0]);
        } elseif (($byte & 0xE0) === 0xC0) {
            $next = $readBytes(2);
            if (strlen($next) < 2) return null;
            $length = (($byte & 0x1F) << 16) + (ord($next[0]) << 8) + ord($next[1]);
        } elseif (($byte & 0xF0) === 0xE0) {
            $next = $readBytes(3);
            if (strlen($next) < 3) return null;
            $length = (($byte & 0x0F) << 24) + (ord($next[0]) << 16) + (ord($next[1]) << 8) + ord($next[2]);
        } elseif (($byte & 0xF8) === 0xF0) {
            $next = $readBytes(4);
            if (strlen($next) < 4) return null;
            $length = (ord($next[0]) << 24) + (ord($next[1]) << 16) + (ord($next[2]) << 8) + ord($next[3]);
        }

        if ($length === 0) {
            return '';
        }

        return $readBytes($length);
    }
    
    public function comm($comm, $arr = [])
    {
        $this->write($comm, $arr);
        $read = $this->read();
        return $read;
    }
}
