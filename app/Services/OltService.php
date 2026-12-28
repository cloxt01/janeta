<?php

namespace App\Services;

use phpseclib3\Net\SSH2;
use phpseclib3\Crypt\PublicKeyLoader;
use App\Models\Olt;
use App\Models\OltRemotePackage;
use App\Models\OltSnmpSnapshot;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class OltService
{
    private const PROMPT_REGEX = '/(?:\{[^{}]*<cr>[^{}]*\}\s*:|-{2,}\s*More\b[^\r\n]*?-{2,}|[\w.\-]+(?:\([\w.\-\/]+\))*#)\s*$/';
    private const SYSTEM_DESCRIPTION_OID = '1.3.6.1.2.1.1.1.0';
    private const INTERFACE_DESCRIPTION_OID = '1.3.6.1.2.1.2.2.1.2';
    private const INTERFACE_STATUS_OID = '1.3.6.1.2.1.2.2.1.8';
    private const HUAWEI_GPON_PORT_STATUS_OID = '1.3.6.1.4.1.2011.6.128.1.1.2.21.1.10';
    private const SNMP_OIDS = [
        // 'ont_description' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.9',
        'ont_serial' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.3',
//        'line_profile' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.7',
//        'service_profile' => '1.3.6.1.4.1.2011.6.128.1.1.2.43.1.8',
        'ont_rx_power' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.4',
        'ont_status' => '1.3.6.1.4.1.2011.6.128.1.1.2.62.1.22',
        'ont_temperature' => '1.3.6.1.4.1.2011.6.128.1.1.2.51.1.1',
        // 'ont_mac_count' => '1.3.6.1.4.1.2011.6.128.1.1.2.46.1.21',
        // 'ont_distance' => '1.3.6.1.4.1.2011.6.128.1.1.2.46.1.20',
        // 'ont_disconnect_reason' => '1.3.6.1.4.1.2011.6.128.1.1.2.46.1.24',
        'gpon_status' => self::HUAWEI_GPON_PORT_STATUS_OID,
        'olt_uptime' => '1.3.6.1.2.1.1.3',
        // 'interface_description' => self::INTERFACE_DESCRIPTION_OID,
        'interface_status' => self::INTERFACE_STATUS_OID,
        'ont_inbound_bytes' => '1.3.6.1.4.1.2011.6.128.1.1.4.23.1.4',
        'ont_outbound_bytes' => '1.3.6.1.4.1.2011.6.128.1.1.4.23.1.3',
        'unconfigured_ont' => '1.3.6.1.4.1.2011.6.128.1.1.2.52.1.2',
    ];

    private array $sessions = [];

    private array $slotLocks = [];

    private string $traceId;

    public function __construct()
    {
        $this->traceId = (string) Str::uuid();
    }

    public function __destruct()
    {
        // Pengaman: lepas semua slot kalau object dibuang sebelum close() dipanggil.
        foreach (array_keys($this->slotLocks) as $oltName) {
            $this->releaseSlot($oltName);
        }
    }


    public function names(): array
    {
        return Olt::where('is_active', true)->pluck('name')->sortBy(function ($name) {
            return match (strtoupper($name)) {
                'DUTA' => 0,
                'BATAVIA' => 1,
                default => 2,
            };
        })->values()->all();
    }

    private function readUntilPrompt(SSH2 $ssh, string $oltName): string
    {
        $output = '';
        $guard = 0;

        while (true) {
            if (++$guard > 300) {
                throw new \RuntimeException(
                    "Batas pembacaan output SSH terlampaui pada OLT {$oltName}."
                );
            }

            $chunk = $ssh->read(self::PROMPT_REGEX, SSH2::READ_REGEX);

            if ($chunk === false || $ssh->isTimeout()) {
                throw new \RuntimeException(
                    "Timeout menunggu respons/prompt OLT {$oltName}."
                );
            }

            $output .= $chunk;

            if (preg_match('/\{[^{}]*<cr>[^{}]*\}\s*:\s*$/', $chunk)) {
                $ssh->write("\n");
                continue;
            }

            if (preg_match('/-{2,}\s*More\b[^\r\n]*?-{2,}\s*$/', $chunk)) {
                $ssh->write(' ');
                continue;
            }

            break;
        }

        // Bersihkan sisa kontrol pagination dan escape sequence.
        $clean = preg_replace('/\x1b\[[0-9;]*[A-Za-z]/', '', $output) ?? $output;
        $clean = preg_replace('/-{2,}\s*More\b[^\r\n]*?-{2,}/', '', $clean) ?? $clean;

        return str_replace("\x08", '', $clean);
    }

    private function descriptionMatches(string $description, string $id): bool
    {
        return str_starts_with(strtolower(trim($description)), strtolower(trim($id)));
    }

    private function translateOltFailure(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message));

        $translations = [
            '/The ONT can not support|The ONT cannot support/i'
                => 'ONT tidak mendukung fitur atau perintah ini.',

            '/The ONT is not online|ONT is not online/i'
                => 'ONT sedang offline. Perintah tidak dapat dijalankan.',

            '/The ONT does not exist|ONT does not exist/i'
                => 'ONT tidak ditemukan pada port tersebut.',

            '/The ONT is not exist/i'
                => 'ONT tidak ditemukan pada port tersebut.',

            '/The port does not exist|The port is not exist/i'
                => 'Port GPON tidak ditemukan.',

            '/Parameter error/i'
                => 'Parameter perintah tidak valid.',

            '/The parameter is error/i'
                => 'Parameter perintah tidak valid.',

            '/The command is not supported|Unsupported command/i'
                => 'Perintah tidak didukung oleh OLT.',

            '/Unknown command/i'
                => 'Perintah tidak dikenal oleh OLT.',

            '/Failure.*busy|Resource is busy/i'
                => 'OLT atau ONT sedang sibuk. Silakan coba beberapa saat lagi.',

            '/The operation is not allowed/i'
                => 'OLT tidak mengizinkan operasi ini.',

            '/The ONT has not been authorized|ONT is not authorized/i'
                => 'ONT belum diotorisasi atau belum terdaftar di OLT.',

            '/The ONT has already been authorized/i'
                => 'ONT sudah terdaftar atau terotorisasi di OLT.',
        ];

        foreach ($translations as $pattern => $translation) {
            if (preg_match($pattern, $message)) {
                return $translation;
            }
        }

        return "OLT mengembalikan pesan: {$message}";
    }

    /**
     * Ambil detail pesan Failure dari respons CLI Huawei.
     */
    private function extractOltFailure(string $raw): ?array
    {
        if (!preg_match(
            '/^\s*Failure\s*:\s*([^\r\n]+)/mi',
            $raw,
            $matches
        )) {
            return null;
        }

        $originalMessage = trim($matches[1]);

        return [
            'code' => 'OLT_FAILURE',
            'original' => $originalMessage,
            'message' => $this->translateOltFailure($originalMessage),
        ];
    }


    public function collectSnmpSnapshot(Olt $olt, string $frame = '0'): OltSnmpSnapshot
    {
        $this->debug('snmp.snapshot.started', [
            'olt' => $olt->name,
            'frame' => $frame,
        ]);
        if (! $olt->snmp_enabled && $olt->connection_type !== 'snmp') {
            throw new \RuntimeException("OLT {$olt->name} bukan koneksi SNMP.");
        }

        $data = [
            'monitor' => $this->scanAllSnmpPorts($olt, $frame, 12, 16),
            'oids' => [],
        ];
        $errors = [];
        $peer = $this->snmpPeer($olt);
        $timeout = (int) config('janeta.snmp_timeout');
        $retries = (int) config('janeta.snmp_retries');

        foreach (self::SNMP_OIDS as $name => $oid) {
            $error = null;
            $value = $this->snmpWalk($peer, $olt->snmp_community ?: $olt->username, $oid, $timeout, $retries, $error);
            if ($value === false) {
                $errors[$name] = $error ?: 'OID tidak merespons.';
                continue;
            }
            $data['oids'][$name] = $value;
        }

        $snapshot = OltSnmpSnapshot::updateOrCreate(
            ['olt_id' => $olt->id, 'frame' => $frame],
            [
                'data' => $data,
                'error' => $errors ? json_encode($errors, JSON_UNESCAPED_SLASHES) : null,
                'collected_at' => now(),
            ],
        );
        $this->debug('snmp.snapshot.completed', [
            'olt' => $olt->name,
            'frame' => $frame,
            'oid_count' => count($data['oids']),
            'error_count' => count($errors),
        ]);

        return $snapshot;
    }

    private function activeOlt(string $oltName): ?Olt
    {
        return Olt::where('name', strtoupper($oltName))->where('is_active', true)->first();
    }

    private function olt(string $oltName): ?Olt
    {
        return Olt::where('name', strtoupper($oltName))->first();
    }

    private function command(string $oltName, string $command): ?string
    {
        $startedAt = microtime(true);

        $this->debug('ssh.command.started', [
            'olt' => $oltName,
            'command' => $command,
        ]);

        try {
            $olt = $this->activeOlt($oltName);

            if (!$olt) {
                $this->debug('ssh.command.skipped', [
                    'olt' => $oltName,
                    'reason' => 'OLT tidak aktif atau tidak ditemukan.',
                ]);

                return null;
            }

            $ssh = $this->session($olt);

            if (!$ssh->isConnected() || !$ssh->isAuthenticated()) {
                $this->close($olt->name);

                throw new \RuntimeException(
                    "SSH OLT {$olt->name} belum authenticated."
                );
            }

            $ssh->write($command . "\n");
            $output = $this->readUntilPrompt($ssh, $oltName);

            $this->debug('ssh.command.completed', [
                'olt' => $oltName,
                'command' => $command,
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'output_length' => strlen($output),
                // Output penuh bisa 12 KB per perintah; batasi agar log tidak berat.
                'output' => substr($output, 0, (int) config('janeta.debug_output_limit', 2000)),
            ]);

            return $output !== '' ? $output : null;

        } catch (\Throwable $e) {
            $this->debug('ssh.command.failed', [
                'olt' => $oltName,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            $this->close($oltName);

            throw $e;
        }
    }
    /**
     * Ambil satu slot sesi SSH untuk OLT (semaphore lintas worker via cache lock).
     * Maksimal sesi per OLT diatur lewat OLT_SSH_SESSION.
     */
    private function acquireSlot(Olt $olt): void
    {
        if (isset($this->slotLocks[$olt->name])) {
            return;
        }

        $max = max(1, (int) config('janeta.ssh_max_sessions', 3));
        $wait = (int) config('janeta.ssh_session_wait', 120);
        $ttl = (int) config('janeta.ssh_session_lock_ttl', 360);
        $deadline = microtime(true) + $wait;

        do {
            for ($i = 1; $i <= $max; $i++) {
                $lock = Cache::lock("olt-ssh:{$olt->id}:slot:{$i}", $ttl);

                if ($lock->get()) {
                    $this->slotLocks[$olt->name] = $lock;

                    $this->debug('ssh.slot.acquired', [
                        'olt' => $olt->name,
                        'slot' => $i,
                        'max' => $max,
                    ]);

                    return;
                }
            }

            usleep(random_int(300_000, 700_000));
        } while (microtime(true) < $deadline);

        throw new \RuntimeException(
            "Semua {$max} sesi SSH OLT {$olt->name} sedang dipakai. Coba lagi sebentar."
        );
    }

    private function releaseSlot(string $oltName): void
    {
        if (isset($this->slotLocks[$oltName])) {
            try {
                $this->slotLocks[$oltName]->release();
            } catch (\Throwable $e) {
                Log::warning('Gagal melepas slot sesi SSH', [
                    'olt' => $oltName,
                    'error' => $e->getMessage(),
                ]);
            }

            unset($this->slotLocks[$oltName]);

            $this->debug('ssh.slot.released', ['olt' => $oltName]);
        }
    }

    private function session(Olt $olt): SSH2
    {
        if (!$olt->ssh_enabled && $olt->connection_type !== 'ssh') {
            throw new \RuntimeException(
                "OLT {$olt->name} bukan koneksi SSH."
            );
        }

        if ($olt->transport_type !== 'tcp') {
            throw new \RuntimeException(
                "Koneksi SSH OLT {$olt->name} harus menggunakan TCP."
            );
        }

        if (isset($this->sessions[$olt->name])) {
            $existing = $this->sessions[$olt->name];

            if ($existing->isConnected() && $existing->isAuthenticated()) {
                $this->debug('ssh.session.reused', [
                    'olt' => $olt->name,
                    'authenticated' => true,
                ]);

                return $existing;
            }

            $this->debug('ssh.session.expired', [
                'olt' => $olt->name,
                'connected' => $existing->isConnected(),
                'authenticated' => $existing->isAuthenticated(),
            ]);

            $existing->disconnect();
            unset($this->sessions[$olt->name]);
            $this->releaseSlot($olt->name);
        }

        // Tunggu slot kosong sebelum membuka koneksi baru ke OLT.
        $this->acquireSlot($olt);

        try {
            $startedAt = microtime(true);

            $this->debug('ssh.session.connecting', [
                'olt' => $olt->name,
                'host' => $olt->host,
                'port' => $olt->ssh_port ?: $olt->port,
                'timeout' => config('janeta.ssh_timeout'),
            ]);

            $ssh = new SSH2(
                $olt->host,
                $olt->ssh_port ?: $olt->port,
                config('janeta.ssh_timeout')
            );

            $login = $ssh->login(
                $olt->ssh_username ?: $olt->username,
                $this->sshCredential($olt)
            );

            if (!$login || !$ssh->isAuthenticated()) {
                $this->debug('ssh.session.login_failed', [
                    'olt' => $olt->name,
                    'connected' => $ssh->isConnected(),
                    'authenticated' => $ssh->isAuthenticated(),
                ]);

                $ssh->disconnect();

                throw new \RuntimeException(
                    "Login SSH OLT {$olt->name} gagal."
                );
            }

            $ssh->setTimeout(15);

            $ssh->write("enable\n");
            $ssh->read('#');
            if (!$ssh->isConnected() || !$ssh->isAuthenticated()) {
                $ssh->disconnect();

                throw new \RuntimeException(
                    "SSH session OLT {$olt->name} terputus setelah enable."
                );
            }

// (usleep(300000) dihapus: tidak diperlukan)

            $ssh->write("scroll 512\n");
            $this->readUntilPrompt($ssh, $olt->name);

            if (!$ssh->isConnected() || !$ssh->isAuthenticated()) {
                $ssh->disconnect();

                throw new \RuntimeException(
                    "SSH session OLT {$olt->name} terputus saat konfigurasi terminal."
                );
            }

            $ssh->setTimeout((int) config('janeta.ssh_command_timeout', 30));

            $this->sessions[$olt->name] = $ssh;

            $this->debug('ssh.session.connected', [
                'olt' => $olt->name,
                'duration_ms' => round(
                    (microtime(true) - $startedAt) * 1000,
                    2
                ),
                'authenticated' => true,
            ]);

            return $ssh;
        } catch (\Throwable $e) {
            // Koneksi gagal: kembalikan slot supaya job lain bisa masuk.
            $this->releaseSlot($olt->name);

            throw $e;
        }
    }

    private function close(string $oltName): void
    {
        if (isset($this->sessions[$oltName])) {
            $this->sessions[$oltName]->disconnect();
            unset($this->sessions[$oltName]);
            $this->debug('ssh.session.closed', ['olt' => $oltName]);
        }

        $this->releaseSlot($oltName);
    }

    public function testConnection(string $oltName): array
    {
        $this->debug('connection.test.started', ['olt' => $oltName]);
        $olt = $this->olt($oltName);
        if (!$olt) {
            $this->debug('connection.test.not_found', ['olt' => $oltName]);
            return ['ok' => false, 'message' => 'OLT tidak ditemukan.'];
        }
        if (!$olt->host || ($olt->connection_type === 'ssh' ? ! ($olt->ssh_username ?: $olt->username) : ! ($olt->snmp_community ?: $olt->username))) {
            return $this->saveConnectionResult($olt, false, 'Konfigurasi host/username belum lengkap.');
        }

        try {
            $result = $this->activeConnectionType($olt) === 'snmp'
                ? $this->testSnmp($olt)
                : $this->testSsh($olt);
        } catch (\Throwable $e) {
            $this->close($olt->name);
            $result = ['ok' => false, 'message' => $e->getMessage()];
        }

        $savedResult = $this->saveConnectionResult($olt, $result['ok'], $result['message']);
        $this->debug('connection.test.completed', [
            'olt' => $olt->name,
            'connection_type' => $olt->connection_type,
            'ok' => $savedResult['ok'],
            'message' => $savedResult['message'],
        ]);

        return $savedResult;
    }

    public function testServices(Olt $olt): array
    {
        $results = [];
        foreach (['ssh', 'snmp'] as $service) {
            if (! $olt->{$service.'_enabled'}) {
                $olt->update([$service.'_status' => 'off']);
                $results[$service] = ['ok' => false, 'message' => 'Service tidak aktif.'];
                continue;
            }

            $caughtException = false;
            try {
                $result = $service === 'ssh' ? $this->testSsh($olt) : $this->testSnmp($olt);
            } catch (\Throwable $exception) {
                $caughtException = true;
                $this->close($olt->name);
                $result = ['ok' => false, 'message' => $exception->getMessage()];
                Log::error('OLT service connection failed', [
                    'olt' => $olt->name,
                    'service' => strtoupper($service),
                    'host' => $olt->host,
                    'port' => $service === 'ssh' ? ($olt->ssh_port ?: $olt->port) : ($olt->snmp_port ?: $olt->port),
                    'username' => $service === 'ssh' ? ($olt->ssh_username ?: $olt->username) : null,
                    'reason' => $exception->getMessage(),
                    'exception' => $exception::class,
                ]);
            }

            $results[$service] = $result;
            if (! $result['ok'] && ! $caughtException) {
                Log::error('OLT service connection rejected', [
                    'olt' => $olt->name,
                    'service' => strtoupper($service),
                    'host' => $olt->host,
                    'port' => $service === 'ssh' ? ($olt->ssh_port ?: $olt->port) : ($olt->snmp_port ?: $olt->port),
                    'username' => $service === 'ssh' ? ($olt->ssh_username ?: $olt->username) : null,
                    'reason' => $result['message'],
                ]);
            }
            $olt->update([
                $service.'_status' => $result['ok'] ? 'up' : 'down',
                $service.'_last_checked_at' => now(),
                $service.'_last_error' => $result['ok'] ? null : $result['message'],
            ]);
        }

        $activeResults = collect($results)->filter(fn (array $result, string $service): bool => $olt->{$service.'_enabled'});
        $overallOk = $activeResults->isNotEmpty() && $activeResults->every(fn (array $result): bool => $result['ok']);
        $firstFailure = $activeResults->first(fn (array $result): bool => ! $result['ok']);
        $olt->update([
            'status' => $overallOk ? 'online' : 'offline',
            'last_error' => $overallOk ? null : ($firstFailure['message'] ?? 'Tidak ada service aktif.'),
            'last_checked_at' => now(),
        ]);

        return $results;
    }

    private function testSsh(Olt $olt): array
    {
        if ($olt->transport_type !== 'tcp') {
            Log::error('OLT SSH connection rejected: invalid transport', [
                'olt' => $olt->name,
                'host' => $olt->host,
                'port' => $olt->ssh_port ?: $olt->port,
                'transport' => $olt->transport_type,
                'reason' => 'SSH requires TCP transport.',
            ]);

            return ['ok' => false, 'message' => 'Koneksi SSH harus menggunakan transport TCP.'];
        }

        $port = $olt->ssh_port ?: $olt->port;
        $username = $olt->ssh_username ?: $olt->username;
        $this->debug('ssh.connection.testing', [
            'olt' => $olt->name,
            'host' => $olt->host,
            'port' => $port,
            'username' => $username,
        ]);
        $ssh = new SSH2($olt->host, $port, min((int) config('janeta.ssh_timeout'), 5));
        $ok = $ssh->login($username, $this->sshCredential($olt));
        $ssh->disconnect();

        $message = $ok
            ? 'SSH login berhasil.'
            : "Login SSH gagal ke {$olt->host}:{$port}. Periksa port SSH, username, password/private key, dan firewall.";

        return ['ok' => $ok, 'message' => $message];
    }

    private function testSnmp(Olt $olt): array
    {
        if (!function_exists('snmp2_get')) {
            throw new \RuntimeException('Ekstensi PHP SNMP belum aktif. Aktifkan extension=snmp pada php.ini.');
        }

        $error = null;
        $value = $this->snmpGet($olt, self::SYSTEM_DESCRIPTION_OID, $error);
        $ok = $value !== false;

        return [
            'ok' => $ok,
            'message' => $ok
                ? 'Koneksi SNMP berhasil.'
                : ($error ?: 'SNMP tidak merespons. Cek community, versi SNMP, ACL, dan port.'),
        ];
    }

    private function activeConnectionType(Olt $olt): string
    {
        if ($olt->snmp_enabled) {
            return 'snmp';
        }

        if ($olt->ssh_enabled) {
            return 'ssh';
        }

        return $olt->connection_type;
    }

    private function saveConnectionResult(Olt $olt, bool $ok, string $message): array
    {
        $olt->update([
            'status' => $ok ? 'online' : 'offline',
            'last_error' => $ok ? null : $message,
            'last_checked_at' => now(),
        ]);

        return ['ok' => $ok, 'message' => $message];
    }

    private function search(string $command, ?string $preferred = null): ?array
    {
        $names = $preferred ? [$preferred] : $this->names();
        $this->debug('ssh.search.started', [
            'command' => $command,
            'preferred_olt' => $preferred,
            'olt_count' => count($names),
        ]);
        foreach ($names as $name) {
            try {
                $raw = $this->command($name, $command);
                if ($raw && !str_contains($raw, 'The required')) {
                    $this->debug('ssh.search.matched', [
                        'olt' => $name,
                        'command' => $command,
                        'output_length' => strlen($raw),
                    ]);
                    return [$name, $raw];
                }

                // OLT ini tidak cocok: tutup sesi supaya slotnya langsung bebas.
                $this->close($name);
            } catch (\Throwable $e) {
                Log::warning('OLT command failed', ['olt' => $name, 'error' => $e->getMessage()]);
                $this->debug('ssh.search.failed', [
                    'olt' => $name,
                    'command' => $command,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        $this->debug('ssh.search.not_found', ['command' => $command]);
        return null;
    }

    private function parse(array $match, string $raw, string $olt, ?string $id = null): array
    {
        [$all, $fsp, $ontId, $sn, $state] = $match;
        [$frame, $slot, $port] = explode('/', preg_replace('/\s+/', '', $fsp));
        $description = $this->extractDescription($raw, $id);
        [$customerId, $customerName] = array_pad(explode('-', $description, 2), 2, '-');
        return compact('olt', 'frame', 'slot', 'port', 'ontId', 'sn', 'state', 'customerId', 'customerName');
    }

    /**
     * Use the latest snapshot as a location hint, then verify on the OLT.
     * A stale or missing snapshot must not prevent the normal search.
     */
    private function snapshotLocation(string $value, bool $bySerial): ?array
    {
        $query = \App\Models\OntSnapshot::query()
            ->whereHas('olt', fn ($q) => $q->where('is_active', true));

        if ($bySerial) {
            $query->where('serial_number', strtoupper(trim($value)));
        } else {
            $query->where(function ($q) use ($value) {
                $q->where('customer_id', trim($value))
                    ->orWhere('description', trim($value));
            });
        }

        // Prioritaskan DUTA untuk konsistensi pencarian SN/description,
        // lalu BATAVIA; OLT lain tetap menjadi fallback.
        $oltPriority = Olt::query()
            ->where('is_active', true)
            ->orderByRaw("CASE UPPER(name) WHEN 'DUTA' THEN 0 WHEN 'BATAVIA' THEN 1 ELSE 2 END")
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        if ($oltPriority !== []) {
            $case = 'CASE olt_id ';
            foreach ($oltPriority as $priority => $oltId) {
                $case .= "WHEN {$oltId} THEN {$priority} ";
            }
            $query->orderByRaw($case . 'ELSE 999 END');
        }

        $snapshot = $query->with('olt')->orderByDesc('last_scraped_at')->first();
        if (!$snapshot || !$snapshot->olt) {
            return null;
        }

        // Snapshot is the fast location index; avoid a blocking SSH validation round-trip.
        $description = (string) ($snapshot->description ?? '-');
        [$customerId, $customerName] = array_pad(explode('-', $description, 2), 2, '-');

        return [
            'olt' => $snapshot->olt->name,
            'frame' => (string) $snapshot->frame,
            'slot' => (string) $snapshot->slot,
            'port' => (string) $snapshot->port,
            'ontId' => (string) $snapshot->ont_id,
            'sn' => strtoupper((string) $snapshot->serial_number),
            'state' => (string) ($snapshot->run_state ?? 'offline'),
            // Model/vendor sudah tersedia di snapshot hasil sinkronisasi billing.
            // Snapshot adalah sumber utama identitas perangkat untuk seluruh lookup.
            'type' => trim((string) ($snapshot->ont_model ?? '')) ?: null,
            'ont_model' => trim((string) ($snapshot->ont_model ?? '')) ?: null,
            'ont_vendor' => strtoupper(trim((string) ($snapshot->ont_vendor ?? ''))) ?: null,
            'brand' => match (strtoupper(trim((string) ($snapshot->ont_vendor ?? '')))) {
                'HWTC', 'HUAWEI' => 'Huawei',
                'CDTC', 'C-DATA', 'CDATA' => 'C-Data',
                'TPLG', 'TP-LINK', 'TPLINK' => 'TP-Link',
                default => trim((string) ($snapshot->ont_vendor ?? '')) ?: 'Unknown',
            },
            'ontVendorCode' => strtoupper(trim((string) ($snapshot->ont_vendor ?? ''))),
            'dualBand' => $snapshot->ont_dual_band,
            'description' => $description,
            'customerId' => trim((string) ($snapshot->customer_id ?: $customerId)),
            'customerName' => trim((string) ($snapshot->customer_name ?: $customerName)),
            'descriptionTarget' => trim((string) ($snapshot->customer_id ?: $customerId)),
        ];
    }

    public function byDescription(string $id): ?array
    {
        $id = trim($id);
        if ($loc = $this->snapshotLocation($id, false)) {
            $loc['descriptionTarget'] = $id;
            [$loc['customerId'], $loc['customerName']] = array_pad(explode('-', $loc['description'], 2), 2, '-');
            return $this->details($loc, ($loc['info'] ?? null) ?? null);
        }
        // Coba cari tanpa kutip, lalu fallback dengan kutip ganda jika mengandung spasi/karakter khusus
        $found = $this->search("display ont info by-desc {$id}")
            ?? $this->search('display ont info by-desc "' . $id . '"');

        if (!$found || !preg_match('/(\d+\s*\/\s*\d+\s*\/\s*\d+)\s+(\d+)\s+([A-Z0-9]{16})\s+\w+\s+(\w+)/i', $found[1], $m)) {
            if ($found) {
                $this->close($found[0]);
            }

            return null;
        }

        try {
            $data = $this->parse($m, $found[1], $found[0], $id);
            $data['descriptionTarget'] = $id;
            $data['customerName'] = trim($data['customerName']);

            return $this->details($data);
        } finally {
            $this->close($found[0]);
        }
    }

    public function bySerial(string $sn): ?array
    {
        $sn = strtoupper(trim($sn));
        if ($loc = $this->snapshotLocation($sn, true)) {
            [$loc['customerId'], $loc['customerName']] = array_pad(explode('-', $loc['description'], 2), 2, '-');
            $loc['descriptionTarget'] = trim($loc['customerId']);
            // Jalur SN dan description memakai enrichment live yang sama.
            return $this->apiVersion((string) $loc['customerId'], true, $loc);
        }
        $command = "display ont info by-sn {$sn}";
        $hintKey = 'olt:sn-olt:' . $sn;

        $hint = Cache::get($hintKey);
        $found = ($hint && strtoupper($hint) === 'DUTA' ? $this->search($command, $hint) : null) ?? $this->search($command);

        if (!$found) {
            return null;
        }

        Cache::put($hintKey, $found[0], now()->addDays(30));

        try {
            if (!preg_match('/F\/S\/P\s*:\s*([.\/\d]+)/i', $found[1], $fsp) ||
                !preg_match('/ONT-ID\s*:\s*(\d+)/i', $found[1], $ontId) ||
                !preg_match('/Run\s*state\s*:\s*([a-zA-Z0-9_-]+)/i', $found[1], $state)) return null;
            $serial = preg_match('/SN\s*:\s*([A-Z0-9]{16})/i', $found[1], $serialMatch) ? $serialMatch[1] : $sn;
            $description = preg_match('/Description\s*:\s*([^\r\n]+)/i', $found[1], $descriptionMatch) ? trim($descriptionMatch[1]) : '-';
            [$frame, $slot, $port] = explode('/', trim($fsp[1]));
            [$customerId, $customerName] = array_pad(explode('-', $description, 2), 2, '-');
            $data = compact('frame', 'slot', 'port') + ['olt' => $found[0], 'ontId' => $ontId[1], 'sn' => $serial, 'state' => $state[1], 'customerId' => trim($customerId), 'customerName' => trim($customerName), 'descriptionTarget' => trim($customerId)];

            return $this->apiVersion((string) $data['customerId'], true, $data);
        } finally {
            $this->close($found[0]);
        }
    }

    public function ping(string $oltName): array
    {
        $startedAt = microtime(true);

        try {
            $output = $this->command($oltName, 'display version');

            if ($output === null) {
                return ['ok' => false, 'message' => 'OLT tidak aktif atau tidak ditemukan.'];
            }

            if ($failure = $this->extractOltFailure($output)) {
                return ['ok' => false, 'message' => $failure['message']];
            }

            $ms = round((microtime(true) - $startedAt) * 1000);

            return ['ok' => true, 'message' => "SSH + command OK ({$ms} ms)."];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            $this->close($oltName);
        }
    }
    private function readOntInfo(string $olt, string $f, string $s, string $p, string $id): ?array
    {
        $info = $this->command($olt, "display ont info {$f} {$s} {$p} {$id}") ?? '';

        if (
            !preg_match('/Run\s*state\s*:\s*([A-Za-z0-9_-]+)/i', $info, $state) ||
            !preg_match('/\bSN\s*:\s*([A-Z0-9]{16})/i', $info, $sn)
        ) {
            return null;
        }

        $description = preg_match('/Description\s*:\s*([^\r\n]+)/i', $info, $d)
            ? trim($d[1])
            : '-';

        return [
            'olt' => $olt,
            'frame' => $f,
            'slot' => $s,
            'port' => $p,
            'ontId' => $id,
            'sn' => strtoupper($sn[1]),
            'state' => $state[1],
            'description' => $description,
            'info' => $info,
        ];
    }
    /**
     * Normalize ONT manufacturer/model metadata for every lookup path
     * (snapshot, serial, description and F/S/P).
     */
    private function resolveOntIdentity(array $data): array
    {
        $serial = strtoupper(preg_replace('/[^A-F0-9]/', '', (string) ($data['sn'] ?? $data['serial_number'] ?? '')));
        $vendorCode = strtoupper(trim((string) ($data['ontVendorCode'] ?? $data['ont_vendor'] ?? $data['vendorCode'] ?? '')));

        // Vendor/model untuk pencarian SN berasal dari ont_snapshots,
        // bukan ditebak dari prefix serial number.
        $model = strtoupper(trim((string) ($data['type'] ?? $data['ont_model'] ?? '')));
        $ontType = $model !== '' && ! in_array($model, ['-', 'UNKNOWN'], true)
            ? \App\Models\HrisOnt::query()->with('brand')->whereRaw('UPPER(type) = ?', [$model])->first()
            : null;

        if ($ontType) {
            $model = (string) $ontType->type;
            if ($vendorCode === '' && $ontType->brand) {
                $vendorCode = strtoupper((string) $ontType->brand->code);
            }
            if (! array_key_exists('dualBand', $data) || $data['dualBand'] === null) {
                $data['dualBand'] = (bool) $ontType->dual_band;
            }
        }

        $brandNames = [
            'HWTC' => 'Huawei',
            'CDTC' => 'C-Data',
            'TPLG' => 'TP-Link',
        ];
        $brand = null;
        if ($vendorCode !== '') {
            $brand = \App\Models\HrisBrand::query()
                ->where('code', $vendorCode)
                ->orWhere('name', $brandNames[$vendorCode] ?? $vendorCode)
                ->first();
        }
        if (! $brand && $ontType?->brand) {
            $brand = $ontType->brand;
        }

        $data['type'] = $model !== '' && ! in_array($model, ['-', 'UNKNOWN'], true) ? $model : null;
        $data['ont_model'] = $data['type'];
        $data['ontVendorCode'] = $vendorCode ?: null;
        $data['ont_vendor'] = $vendorCode ?: null;
        $data['brand'] = $brand?->name ?? ($brandNames[$vendorCode] ?? ($vendorCode ?: 'Unknown'));
        $data['brandCode'] = $brand?->code ?? ($vendorCode ?: null);
        $data['brandLogo'] = match ($data['brandCode']) {
            'HWTC' => asset('images/brands/huawei.svg'),
            'CDTC' => asset('images/brands/c-data.svg'),
            'TPLG' => asset('images/brands/tp-link.svg'),
            default => null,
        };

        return $data;
    }

    private function details(array $data, ?string $info = null): array
    {
        $info ??= $this->command(
            $data['olt'],
            "display ont info {$data['frame']} {$data['slot']} {$data['port']} {$data['ontId']}"
        ) ?? '';

        // Status operasional berasal dari ONT live; snapshot hanya indeks dan metadata.
        if (preg_match('/Run\s*state\s*:\s*([a-zA-Z0-9_-]+)/i', $info, $liveState)) {
            $data['state'] = strtolower(trim($liveState[1]));
            $data['statusSource'] = 'olt';
        } else {
            $data['state'] = 'unknown';
            $data['statusSource'] = 'unverified';
        }

        // Huawei may expose the hardware model as Equipment ID in display ont info.
        if (empty($data['type']) && empty($data['ont_model']) &&
            preg_match('/(?:Equipment\\s+ID|ONT\\s+(?:type|model))\\s*:\\s*([^\\r\\n]+)/i', $info, $modelMatch)) {
            $data['type'] = strtoupper(trim($modelMatch[1]));
        }

        $data = $this->resolveOntIdentity($data);

        $infoValue = function (string $pattern, string $default = '-') use ($info): string {
            return preg_match($pattern, $info, $m) ? trim($m[1]) : $default;
        };

        $raw = '';
        $portRaw = '';

        if (strtolower($data['state']) === 'online') {
            $this->command($data['olt'], 'config');
            $this->command($data['olt'], "interface gpon {$data['frame']}/{$data['slot']}");
            $raw = ($this->command($data['olt'], "display ont optical-info {$data['port']} {$data['ontId']}") ?? '') .
                ($this->command($data['olt'], "display ont wan-info {$data['port']} {$data['ontId']}") ?? '');
            $portRaw = $this->command($data['olt'], "display port state {$data['port']}") ?? '';
        }

        $portValue = function (string $pattern, ?string $default = null) use ($portRaw): ?string {
            return preg_match($pattern, $portRaw, $m) ? trim($m[1]) : $default;
        };

        $value = function (string $pattern, string $default) use ($raw): string {
            return preg_match($pattern, $raw, $m) ? trim($m[1]) : $default;
        };

        // Optical/WAN dibaca di mode config-if. Tutup sesi agar perintah
        // version/WLAN berikutnya selalu dimulai dari prompt user OLT.
        $this->close($data['olt']);

        return array_merge($data, [
            'runState' => $data['state'],
            'controlFlag' => strtolower(
                $infoValue('/Control\s*flag\s*:\s*([^\r\n]+)/i')
            ),
            'oltTxPower' => $portValue('/TX\s*power\s*\(dBm\)\s*:?\s*([-\d.]+)/i', '-'),
            'odnClass'   => $portValue('/Module\s*sub-type\s*:?\s*(CLASS\s*[A-D]\+{0,2})/i'),
            'ponType'    => preg_match('/Module\s*type\s*:?\s*(XG-?S-?PON|XGPON|GPON|EPON)/i', $portRaw, $pt) ? strtoupper($pt[1]) : 'GPON',
            'distance' => preg_match('/ONT\s+distance\(m\)\s*:\s*(\d+)/i', $info, $dm) ? (int) $dm[1] : null,
            'rxPower' => $value('/Rx\s*optical\s*power(?:\(dBm\))?\s*:\s*([-\d.]+)/i', '-'),
            'txPower' => $value('/Tx\s*optical\s*power(?:\(dBm\))?\s*:\s*([-\d.]+)/i', '-'),
            'oltRxPower' => $value('/OLT\s*Rx\s*ONT\s*optical\s*power(?:\(dBm\))?\s*:\s*([-\d.]+)/i', '-'),
            'temp' => $value('/Temperature(?:\(C\))?\s*:\s*([\d.]+)/i', '-'), 'voltage' => $value('/Voltage(?:\(V\))?\s*:\s*([\d.]+)/i', '0'),
            'wanConnType' => $value('/Connection\s+type\s*:\s*([^\r\n]+)/i', '-'), 'wanStatus' => $value('/IPv4\s+Connection\s+status\s*:\s*([^\r\n]+)/i', '-'),
            'wanAccessType' => $value('/IPv4\s+access\s+type\s*:\s*([^\r\n]+)/i', '-'), 'wanIp' => $value('/IPv4\s+address\s*:\s*([.\d]+)/i', '-'),
            'wanSubnet' => $value('/Subnet\s+mask\s*:\s*([.\d]+)/i', '-'), 'wanGateway' => $value('/Default\s+gateway\s*:\s*([.\d]+)/i', '-'),
            'wanDns1' => $value('/Primary\s+DNS\s*:\s*([.\d]+)/i', '-'), 'wanDns2' => $value('/Secondary\s+DNS\s*:\s*([.\d]+)/i', '-'),
            'lastDownCause' => $infoValue('/Last\s+down\s+cause\s*:\s*([^\r\n]+)/i'),
            'lastDownTime' => $this->normalizeDateTime($infoValue('/Last\s+down\s+time\s*:\s*([^\r\n]+)/i')),
            'lastUpTime' => $this->normalizeDateTime($infoValue('/Last\s+up\s+time\s*:\s*([^\r\n]+)/i')),
            'topology' => app(\App\Services\OntTopologyResolver::class)->resolve($data),
        ]);
    }

    private function normalizeDateTime(string $value): string
    {
        $value = trim($value);
        if ($value === '' || $value === '-') {
            return '-';
        }

        $formats = [
            ['d-m-Y H:i:sP', true],
            ['Y-m-d H:i:sP', true],
            ['Y-m-d\TH:i:sP', true],
            ['d-m-Y H:i:s', false],
            ['Y-m-d H:i:s', false],
        ];

        foreach ($formats as [$format, $hasZone]) {
            try {
                $date = \Carbon\Carbon::createFromFormat($format, $value);

                // Ubah format output sesuai keinginan, contoh: 'd M Y, H:i:s' (08 Nov 2026, 20:56:12)
                return $date->format('d-m-Y H:i:s');
            } catch (\Throwable) {
                // coba format berikutnya
            }
        }

        return $value;
    }

    public function apiByDescription(string $id): ?array
    {
        $data = $this->byDescription($id);
        return $data ? ['descriptionTarget' => $id, 'customerName' => $data['customerName'], 'sn' => $data['sn'], 'frame' => $data['frame'], 'slot' => $data['slot'], 'port' => $data['port'], 'ontID' => $data['ontId']] : null;
    }
    private function extractDescription(string $raw, ?string $id = null): string
    {
        if (preg_match('/Description\s*:\s*([^\r\n]+)/i', $raw, $m)) {
            return trim($m[1]);
        }

        if ($id !== null && preg_match('/' . preg_quote($id, '/') . '[ \t]*-[ \t]*([^\r\n]+)/i', $raw, $m)) {
            return trim($id) . '-' . trim($m[1]);
        }

        if (preg_match('/^\s*\d+\s*\/\s*\d+\s*\/\s*\d+\s+\d+\s+(\S+-[^\r\n]+)$/m', $raw, $m)) {
            return trim($m[1]);
        }

        return '-';
    }

    public function setOntState(string $olt, string $frame, string $slot, string $port, string $ontId, bool $activate): array
    {
        $action = $activate ? 'activate' : 'deactivate';
        $this->debug("ssh.ont_{$action}.started", compact('olt', 'frame', 'slot', 'port', 'ontId'));

        try {
            $this->command($olt, 'config');
            $this->command($olt, "interface gpon {$frame}/{$slot}");
            $output = $this->command($olt, "ont {$action} {$port} {$ontId}") ?? '';

            if (preg_match('/(Failure|Error|Parameter error|Unknown command)/i', $output)) {
                return ['ok' => false, 'message' => 'OLT menolak perintah: ' . trim(preg_replace('/\s+/', ' ', $output))];
            }

            // Verifikasi Control flag
            $this->command($olt, 'quit');
            $info = $this->command($olt, "display ont info {$frame} {$slot} {$port} {$ontId}") ?? '';
            $flag = preg_match('/Control\s*flag\s*:\s*(\w+)/i', $info, $m) ? strtolower($m[1]) : null;

            $expected = $activate ? 'active' : 'deactive';
            $ok = $flag === null || $flag === $expected;

            return [
                'ok' => $ok,
                'message' => $flag ? "Control flag: {$flag}" : 'Perintah terkirim (status belum bisa diverifikasi).',
            ];
        } finally {
            $this->close($olt);
        }
    }
    public function ontOfflineReason(string $state): string
    {
        return match (strtolower($state)) {
            'los' => 'ONT LOS: tidak ada sinyal optik (fiber putus/bermasalah atau ONT tidak terhubung).',
            'dying-gasp', 'dyinggasp' => 'ONT mati mendadak (dying gasp): kehilangan daya listrik.',
            'offline' => 'ONT offline: perangkat tidak terhubung ke OLT.',
            default => "ONT tidak online (state: {$state}).",
        };
    }

    private function versionFailureReason(string $message, string $state): string
    {
        if (stripos($message, 'not online') !== false) {
            return strtolower($state) === 'online'
                ? "ONT tidak online saat data versi dibaca (state terakhir: {$state})."
                : $this->ontOfflineReason($state);
        }

        return 'OLT menolak command version: ' . $message;
    }

    public function apiVersion(string $id, bool $includeVersion = true, ?array $location = null): ?array
    {
        $id = trim($id);
        $loc = $location ?? $this->locateByDescription($id);

        if (!$loc) {
            $this->debug('ssh.ont_lookup.not_found', ['customer_id' => $id]);

            return null;
        }

        $oltName = $loc['olt'];

        try {
            $frame = $loc['frame'];
            $slot = $loc['slot'];
            $port = $loc['port'];
            $ontId = $loc['ontId'];
            $state = $loc['state'];

            [, $customerName] = array_pad(explode('-', $loc['description'], 2), 2, '-');
            $customerName = trim($customerName) ?: '-';

            // Pertahankan metadata vendor/model dari ont_snapshots saat
            // detail tambahan dibaca dari OLT.
            $details = $this->details(array_merge($loc, [
                'olt' => $oltName,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'ontId' => $ontId,
                'sn' => $loc['sn'],
                'state' => $state,
                'customerId' => $id,
                'customerName' => $customerName,
                'descriptionTarget' => $id,
            ]), ($loc['info'] ?? null));

            // Keputusan membaca versi mengikuti status live, bukan snapshot.
            $state = $details['state'] ?? 'unknown';
            $raw = '';
            $versionReason = null;

            if (strtolower($state) !== 'online') {
                $versionReason = $this->ontOfflineReason($state);
            } elseif ($includeVersion) {
                $raw = $this->command($oltName, "display ont version {$frame} {$slot} {$port} {$ontId}") ?? '';

                if (preg_match('/Failure\s*:\s*([^\r\n]+)/i', $raw, $failure)) {
                    $versionReason = $this->versionFailureReason(trim($failure[1]), $state);
                }
            } else {
                $versionReason = 'Pembacaan versi ONT dilewati.';
            }

            $equipment = ($versionReason === null && preg_match('/Equipment-ID\s*:\s*([^\r\n]+)/i', $raw, $e))
                ? trim($e[1])
                : '-';

            $result = $this->resolveOntIdentity(array_merge($details, [
                'olt' => $oltName,
                'idcust' => $id,
                'customerId' => $id,
                'customerName' => $customerName,
                'runState' => $state,
                'state' => $state,
                'sn' => $loc['sn'],
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'ontId' => $ontId,
                // Identitas dari snapshot tetap utama; Equipment-ID hanya fallback.
                'type' => !empty($loc['ont_model'] ?? $loc['type'])
                    ? ($loc['ont_model'] ?? $loc['type'])
                    : ($equipment !== '-' ? $equipment : ($details['type'] ?? null)),
                'ont_model' => !empty($loc['ont_model'] ?? $loc['type'])
                    ? ($loc['ont_model'] ?? $loc['type'])
                    : ($details['ont_model'] ?? null),
                'ont_vendor' => $loc['ont_vendor'] ?? $details['ont_vendor'] ?? null,
                'wlanType' => 'Unknown',
                'versionAvailable' => $versionReason === null,
                'versionReason' => $versionReason,
            ]));

            $this->debug('ssh.ont_version.result', [
                'olt' => $oltName,
                'customer_id' => $id,
                'result' => $result,
            ]);

            return $result;
        } finally {
            $this->close($oltName);
        }
    }


    public function findPort(string $olt, string $frame, string $slot, string $port): ?array
    {
        try {
            $raw = $this->command(
                $olt,
                "display ont info {$frame} {$slot} {$port} all"
            );

            if (!$raw || str_contains($raw, 'The required port')) {
                return null;
            }

            $onts = [];

            $lines = preg_split('/\r\n|\r|\n/', $raw);

            foreach ($lines as $line) {
                /*
                * Contoh:
                * 0/ 2/1  0  48575443D3905CAA active online normal match no
                */
                if (!preg_match(
                    '/^\s*\d+\/\s*\d+\/\s*\d+\s+(\d+)\s+([A-Fa-f0-9]{12,20})\s+\S+\s+(online|offline)\b/i',
                    $line,
                    $m
                )) {
                    continue;
                }

                $ontId = (int) $m[1];

                $onts[$ontId] = [
                    'ontId' => $ontId,
                    'sn' => strtoupper($m[2]),
                    'runState' => strtolower($m[3]),
                    'description' => '-',
                ];
            }

            // Ambil tabel deskripsi pelanggan.
            // Parsing tabel Description
            $descriptionMode = false;

            foreach ($lines as $line) {
                if (preg_match('/ONT-ID\s+Description/i', $line)) {
                    $descriptionMode = true;
                    continue;
                }

                if (!$descriptionMode) {
                    continue;
                }

                if (preg_match('/In port/i', $line)) {
                    break;
                }

                if (preg_match(
                    '/^\s*\d+\/\s*\d+\/\s*\d+\s+(\d+)\s+(.+?)\s*$/',
                    $line,
                    $m
                )) {
                    $ontId = (int) $m[1];
                    $description = trim($m[2]);

                    if (!isset($onts[$ontId])) {
                        continue;
                    }

                    // Pisahkan ID pelanggan dan nama pelanggan.
                    [$customerId, $customerName] = array_pad(
                        explode('-', $description, 2),
                        2,
                        '-'
                    );

                    $onts[$ontId]['description'] = $description;
                    $onts[$ontId]['customerId'] = trim($customerId);
                    $onts[$ontId]['customerName'] = trim($customerName);
                }
            }

            ksort($onts);
            $onts = array_values($onts);

            $online = count(array_filter(
                $onts,
                fn ($ont) => $ont['runState'] === 'online'
            ));

            $offline = count(array_filter(
                $onts,
                fn ($ont) => $ont['runState'] === 'offline'
            ));

            Log::info('JANETA PORT SCAN PARSED', [
                'olt' => $olt,
                'port' => "{$frame}/{$slot}/{$port}",
                'total' => count($onts),
                'online' => $online,
                'offline' => $offline,
                'sample' => array_slice($onts, 0, 3),
            ]);

            return [
                'olt' => $olt,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'totalOnt' => count($onts),
                'online' => $online,
                'offline' => $offline,
                'los' => 0,
                'dyingGasp' => 0,
                'onts' => $onts,
            ];
        } finally {
            $this->close($olt);
        }
    }


    private function scanAllSnmpPorts(Olt $olt, string $frame, int $slotCount, int $portCount): array
    {
        $slots = [];
        for ($slot = 0; $slot < $slotCount; $slot++) {
            try {
                $slots[] = $this->scanSnmpPorts($olt, $frame, (string) $slot, $portCount);
            } catch (\Throwable $exception) {
                Log::info('SNMP slot has no GPON data', [
                    'olt' => $olt->name,
                    'frame' => $frame,
                    'slot' => $slot,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return [
            'olt' => $olt->name,
            'frame' => $frame,
            'slots' => $slots,
            'summary' => $this->summarizeSlots($slots),
            'scanned_at' => now(),
        ];
    }

    private function summarizePorts(array $ports): array
    {
        return [
            'totalOnt' => array_sum(array_map(
                static fn (array $port): int => (int) ($port['totalOnt'] ?? 0),
                $ports,
            )),
            'online' => array_sum(array_column($ports, 'online')),
            'offline' => array_sum(array_column($ports, 'offline')),
            'los' => array_sum(array_column($ports, 'los')),
            'dyingGasp' => array_sum(array_column($ports, 'dyingGasp')),
            'ports' => count($ports),
        ];
    }

    private function summarizeSlots(array $slots): array
    {
        $summary = [
            'totalOnt' => 0,
            'online' => 0,
            'offline' => 0,
            'los' => 0,
            'dyingGasp' => 0,
            'ports' => 0,
            'slots' => count($slots),
        ];

        foreach ($slots as $slot) {
            foreach (['totalOnt', 'online', 'offline', 'los', 'dyingGasp', 'ports'] as $key) {
                $summary[$key] += (int) ($slot['summary'][$key] ?? 0);
            }
        }

        return $summary;
    }

    private function scanSnmpPorts(Olt $olt, string $frame, string $slot, int $portCount): array
    {
        $this->debug('snmp.gpon_scan.started', [
            'olt' => $olt->name,
            'frame' => $frame,
            'slot' => $slot,
            'port_count' => $portCount,
        ]);
        if (! function_exists('snmp2_real_walk')) {
            throw new \RuntimeException('Ekstensi PHP SNMP belum aktif. Aktifkan extension=snmp pada php.ini.');
        }

        $peer = $this->snmpPeer($olt);
        $timeout = (int) config('janeta.snmp_timeout');
        $retries = (int) config('janeta.snmp_retries');
        $vendorError = null;
        $vendorStatuses = $this->snmpWalk($peer, $olt->snmp_community ?: $olt->username, self::HUAWEI_GPON_PORT_STATUS_OID, $timeout, $retries, $vendorError);
        if ($vendorStatuses !== false && $vendorStatuses !== []) {
            $this->debug('snmp.gpon_scan.vendor_result', [
                'olt' => $olt->name,
                'frame' => $frame,
                'slot' => $slot,
                'status_count' => count($vendorStatuses),
            ]);
            return $this->formatSnmpVendorPorts($olt, $frame, $slot, $vendorStatuses, $portCount);
        }
        $this->debug('snmp.gpon_scan.fallback_if_mib', [
            'olt' => $olt->name,
            'frame' => $frame,
            'slot' => $slot,
            'vendor_error' => $vendorError,
        ]);

        $descriptionError = null;
        $descriptions = $this->snmpWalk($peer, $olt->snmp_community ?: $olt->username, self::INTERFACE_DESCRIPTION_OID, $timeout, $retries, $descriptionError);
        if ($descriptions === false) {
            throw new \RuntimeException($vendorError ?: $descriptionError ?: 'SNMP tidak merespons saat membaca daftar port.');
        }
        $statusError = null;
        $statuses = $this->snmpWalk($peer, $olt->snmp_community ?: $olt->username, self::INTERFACE_STATUS_OID, $timeout, $retries, $statusError);
        if ($statuses === false) {
            throw new \RuntimeException($statusError ?: 'SNMP tidak merespons saat membaca status interface.');
        }
        $statusByIndex = [];
        foreach ($statuses as $oid => $status) {
            if (preg_match('/(\d+)$/', (string) $oid, $indexMatch)) {
                $statusByIndex[$indexMatch[1]] = (string) $status;
            }
        }

        $requestedSlot = (int) $slot;
        $ports = [];
        foreach ($descriptions as $oid => $description) {
            $label = trim(preg_replace('/^[^:]+:\s*/', '', (string) $description));
            if (! preg_match('/\b(gpon|pon)\b/i', $label)) {
                continue;
            }

            preg_match('/(\d+)$/', (string) $oid, $indexMatch);
            $index = $indexMatch[1] ?? null;
            if ($index === null) {
                continue;
            }
            if ((((int) $index - 0xFA000000) >> 13) !== $requestedSlot) {
                continue;
            }

            $status = $statusByIndex[$index] ?? '';
            $isUp = preg_match('/\bup\s*\(1\)|\b1\b/i', $status) === 1;
            $port = count($ports);
            if ($port >= $portCount) {
                break;
            }

            $ports[] = [
                'port' => $port,
                'label' => $label,
                'online' => $isUp ? 1 : 0,
                'offline' => $isUp ? 0 : 1,
                'los' => 0,
                'dyingGasp' => 0,
                'totalOnt' => null,
                'trafficIn' => null,
                'trafficOut' => null,
                'state' => $isUp ? 'online' : 'offline',
            ];
        }

        if ($ports === []) {
            throw new \RuntimeException("SNMP aktif, tetapi tidak ada interface GPON untuk slot {$slot}.");
        }

        $this->debug('snmp.gpon_scan.completed', [
            'olt' => $olt->name,
            'frame' => $frame,
            'slot' => $slot,
            'summary' => $this->summarizePorts($ports),
        ]);

        return [
            'olt' => $olt->name,
            'frame' => $frame,
            'slot' => $slot,
            'ports' => $ports,
            'monitor_mode' => 'snmp',
            'monitor_source' => 'if-mib',
            'ont_count_available' => false,
            'traffic_available' => false,
            'summary' => $this->summarizePorts($ports),
            'scanned_at' => now(),
        ];
    }

    private function snmpWalk(string $peer, string $community, string $oid, int $timeout, int $retries, ?string &$error): array|false
    {
        $startedAt = microtime(true);
        $this->debug('snmp.walk.started', [
            'peer' => $peer,
            'oid' => $oid,
            'timeout' => $timeout,
            'retries' => $retries,
        ]);
        set_error_handler(static function (int $severity, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });
        try {
            $result = snmp2_real_walk($peer, $community, $oid, $timeout, $retries);
            $this->debug('snmp.walk.completed', [
                'peer' => $peer,
                'oid' => $oid,
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'success' => $result !== false,
                'result_count' => is_array($result) ? count($result) : 0,
                'error' => $error,
            ]);

            return $result;
        } finally {
            restore_error_handler();
        }
    }

    private function snmpGet(Olt $olt, string $oid, ?string &$error): mixed
    {
        $peer = $this->snmpPeer($olt);
        $startedAt = microtime(true);
        $this->debug('snmp.get.started', [
            'olt' => $olt->name,
            'peer' => $peer,
            'oid' => $oid,
            'timeout' => config('janeta.snmp_timeout'),
            'retries' => config('janeta.snmp_retries'),
        ]);
        set_error_handler(static function (int $severity, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });
        try {
            $result = snmp2_get(
                $peer,
                $olt->snmp_community ?: $olt->username,
                $oid,
                (int) config('janeta.snmp_timeout'),
                (int) config('janeta.snmp_retries'),
            );
            $this->debug('snmp.get.completed', [
                'olt' => $olt->name,
                'peer' => $peer,
                'oid' => $oid,
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'success' => $result !== false,
                'result' => $result,
                'error' => $error,
            ]);

            return $result;
        } finally {
            restore_error_handler();
        }
    }

    private function snmpPeer(Olt $olt): string
    {
        $port = $olt->snmp_port ?: $olt->port;

        return "{$olt->host}:{$port}";
    }

    private function sshCredential(Olt $olt): string|\phpseclib3\Crypt\Common\PrivateKey
    {
        if ($olt->ssh_private_key) {
            return PublicKeyLoader::load($olt->ssh_private_key);
        }

        return $olt->ssh_password ?: $olt->password;
    }

    private function debug(string $event, array $context = []): void
    {
        if (! config('janeta.debug_enabled')) {
            return;
        }

        Log::channel((string) config('janeta.debug_log_channel', 'olt'))->debug($event, [
            'trace_id' => $this->traceId,
            ...$this->redact($context),
        ]);
    }

    private function redact(mixed $value): mixed
    {
        if (is_array($value)) {
            $redacted = [];
            foreach ($value as $key => $item) {
                $keyString = strtolower((string) $key);
                $redacted[$key] = str_contains($keyString, 'password')
                    || str_contains($keyString, 'passphrase')
                    || str_contains($keyString, 'pre-shared')
                    || str_contains($keyString, 'community')
                    || str_contains($keyString, 'secret')
                    || str_contains($keyString, 'token')
                    ? '[redacted]'
                    : $this->redact($item);
            }

            return $redacted;
        }

        if (! is_string($value)) {
            return $value;
        }

        return preg_replace(
            '/((?:password|passphrase|pre-shared\s+key|community|secret|token)\s*[:=]\s*)([^\s,;]+)/i',
            '$1[redacted]',
            $value,
        ) ?? $value;
    }

    private function formatSnmpVendorPorts(Olt $olt, string $frame, string $slot, array $statuses, int $portCount): array
    {
        $requestedSlot = (int) $slot;
        $ports = [];
        foreach ($statuses as $oid => $value) {
            if (count($ports) >= $portCount) {
                break;
            }
            preg_match('/(\d+)$/', (string) $oid, $indexMatch);
            $index = $indexMatch[1] ?? (string) count($ports);
            if ((((int) $index - 0xFA000000) >> 13) !== $requestedSlot) {
                continue;
            }
            $rawValue = trim((string) $value);
            $isUp = preg_match('/(?:INTEGER|GAUGE32|COUNTER32):\s*1\b/i', $rawValue) === 1
                || preg_match('/\bup\b/i', $rawValue) === 1
                || $rawValue === '1';
            $ports[] = [
                'port' => count($ports),
                'label' => "GPON {$index}",
                'online' => $isUp ? 1 : 0,
                'offline' => $isUp ? 0 : 1,
                'los' => 0,
                'dyingGasp' => 0,
                'totalOnt' => null,
                'trafficIn' => null,
                'trafficOut' => null,
                'state' => $isUp ? 'online' : 'offline',
            ];
        }

        return [
            'olt' => $olt->name,
            'frame' => $frame,
            'slot' => $slot,
            'ports' => $ports,
            'monitor_mode' => 'snmp',
            'monitor_source' => 'huawei',
            'ont_count_available' => false,
            'traffic_available' => false,
            'summary' => $this->summarizePorts($ports),
            'scanned_at' => now(),
        ];
    }

    public function lookupAtLocation(string $olt, string $frame, string $slot, string $port, string $ontId): ?array
    {
        $snapshot = \App\Models\OntSnapshot::query()
            ->whereHas('olt', fn ($query) => $query->where('name', strtoupper($olt))->where('is_active', true))
            ->where('frame', $frame)
            ->where('slot', $slot)
            ->where('port', $port)
            ->where('ont_id', $ontId)
            ->with('olt:id,name')
            ->first();

        if ($snapshot) {
            $description = (string) ($snapshot->description ?? '-');
            [$customerId, $customerName] = array_pad(explode('-', $description, 2), 2, '-');
            $loc = [
                'olt' => $snapshot->olt->name,
                'frame' => (string) $snapshot->frame,
                'slot' => (string) $snapshot->slot,
                'port' => (string) $snapshot->port,
                'ontId' => (string) $snapshot->ont_id,
                'sn' => strtoupper((string) $snapshot->serial_number),
                'state' => (string) ($snapshot->run_state ?? 'offline'),
                'description' => $description,
                'customerId' => trim((string) ($snapshot->customer_id ?: $customerId)),
                'customerName' => trim((string) ($snapshot->customer_name ?: $customerName)),
                'descriptionTarget' => trim((string) ($snapshot->customer_id ?: $customerId)),
            ];

            return $this->details($loc);
        }

        // Fallback to live lookup only when the requested location is absent from snapshots.
        try {
            $loc = $this->readOntInfo($olt, $frame, $slot, $port, $ontId);
            if (!$loc) {
                return null;
            }
            [$customerId, $customerName] = array_pad(explode('-', $loc['description'], 2), 2, '-');
            return $this->details($loc + [
                'customerId' => trim($customerId),
                'customerName' => trim($customerName),
                'descriptionTarget' => trim($customerId),
            ], ($loc['info'] ?? null));
        } finally {
            $this->close($olt);
        }
    }

    public function findPortOnt(string $frame, string $slot, string $port, string $ontId): ?array
    {
        $found = $this->search("display ont info {$frame} {$slot} {$port} {$ontId}");
        if (!$found) {
            return null;
        }

        try {
            if (!preg_match('/Run\s*state\s*:\s*([a-zA-Z0-9_-]+)/i', $found[1], $s) || !preg_match('/SN\s*:\s*([A-Z0-9]{16})/i', $found[1], $sn)) {
                return null;
            }

            $description = preg_match('/Description\s*:\s*([^\r\n]+)/i', $found[1], $d) ? trim($d[1]) : '-';
            [$id, $name] = array_pad(explode('-', $description, 2), 2, '-');

            return $this->details(['olt' => $found[0], 'frame' => $frame, 'slot' => $slot, 'port' => $port, 'ontId' => $ontId, 'sn' => $sn[1], 'state' => $s[1], 'customerId' => $id, 'customerName' => $name, 'descriptionTarget' => $id]);
        } finally {
            $this->close($found[0]);
        }
    }


    public function wlan(string $olt, string $frame, string $slot, string $port, string $ontId): array
    {
        $this->debug('ssh.wlan.started', compact('olt', 'frame', 'slot', 'port', 'ontId'));

        try {
            $command = "display ont wlan-info {$frame}/{$slot}/{$port} {$ontId}";
            $raw = $this->command($olt, $command) ?? '';

            /*
            * Deteksi Failure dari Huawei.
            * Contoh:
            * Failure: The ONT can not support
            */
            if (preg_match('/^\s*Failure\s*:\s*([^\r\n]+)/mi', $raw, $matches)) {
                $originalMessage = trim($matches[1]);

                $translations = [
                    '/The ONT can not support|The ONT cannot support/i'
                        => 'ONT tidak mendukung fitur atau perintah ini.',

                    '/The ONT is not online|ONT is not online/i'
                        => 'ONT sedang offline. Perintah tidak dapat dijalankan.',

                    '/The ONT does not exist|ONT does not exist/i'
                        => 'ONT tidak ditemukan pada port tersebut.',

                    '/The port does not exist|The port is not exist/i'
                        => 'Port GPON tidak ditemukan.',

                    '/Parameter error|The parameter is error/i'
                        => 'Parameter perintah tidak valid.',

                    '/Unknown command|Unsupported command/i'
                        => 'Perintah tidak dikenal atau tidak didukung oleh OLT.',

                    '/busy|resource is occupied/i'
                        => 'OLT atau ONT sedang sibuk. Silakan coba beberapa saat lagi.',

                    '/The operation is not allowed/i'
                        => 'OLT tidak mengizinkan operasi ini.',

                    '/not authorized|not been authorized/i'
                        => 'ONT belum diotorisasi atau belum terdaftar di OLT.',
                ];

                $translatedMessage = "OLT mengembalikan pesan: {$originalMessage}";

                foreach ($translations as $pattern => $translation) {
                    if (preg_match($pattern, $originalMessage)) {
                        $translatedMessage = $translation;
                        break;
                    }
                }

                $unsupported = preg_match(
                    '/The ONT can not support|The ONT cannot support/i',
                    $originalMessage
                ) === 1;

                $status = $unsupported ? 'unsupported' : 'rejected';

                Log::warning('OLT WLAN failure', [
                    'olt' => $olt,
                    'command' => $command,
                    'original_message' => $originalMessage,
                    'translated_message' => $translatedMessage,
                ]);

                $this->debug('ssh.wlan.failure', [
                    'olt' => $olt,
                    'frame' => $frame,
                    'slot' => $slot,
                    'port' => $port,
                    'ont_id' => $ontId,
                    'status' => $status,
                    'original_message' => $originalMessage,
                    'translated_message' => $translatedMessage,
                    'response' => $raw,
                ]);

                return [
                    'success' => false,
                    'status' => $status,
                    'message' => $translatedMessage,
                    'original_message' => $originalMessage,
                    'raw' => $raw,
                    'ssids' => [],
                ];
            }

            /*
            * Deteksi error selain Failure.
            */
            if (preg_match('/Parameter error|Error\s*:|Unknown command/i', $raw)) {
                $message = 'OLT menolak perintah WLAN. Periksa parameter atau perintah yang digunakan.';

                $this->debug('ssh.wlan.rejected', [
                    'olt' => $olt,
                    'frame' => $frame,
                    'slot' => $slot,
                    'port' => $port,
                    'ont_id' => $ontId,
                    'message' => $message,
                    'response' => $raw,
                ]);

                return [
                    'success' => false,
                    'status' => 'rejected',
                    'message' => $message,
                    'original_message' => null,
                    'raw' => $raw,
                    'ssids' => [],
                ];
            }

            /*
            * Parsing SSID.
            */
            preg_match_all(
                '/SSID\s*(?:Index|index)\s*:\s*(\d+)([\s\S]*?)(?=SSID\s*(?:Index|index)\s*:|Notes:|$)/i',
                $raw,
                $blocks,
                PREG_SET_ORDER
            );

            $ssids = array_map(fn ($m) => [
                'index' => $m[1],
                'name' => $this->field($m[2], '/(?:SSID|Service\s*set\s*identifier)\s*:\s*([^\r\n]+)/i'),
                'adminState' => $this->field($m[2], '/Administrative\s+state\s*:\s*([^\r\n]+)/i'),
                'opState' => $this->field($m[2], '/Operational\s+state\s*:\s*([^\r\n]+)/i'),
                'deviceMax' => $this->field($m[2], '/Maximum\s+associate\s+number\s*:\s*(\d+)/i'),
                'deviceCount' => $this->field($m[2], '/Current\s+associate\s+number\s*:\s*(\d+)/i', '0'),
            ], $blocks);

            if (empty($ssids)) {
                $message = 'Data WLAN tidak ditemukan atau format respons tidak dikenali.';

                $this->debug('ssh.wlan.no_data', [
                    'olt' => $olt,
                    'frame' => $frame,
                    'slot' => $slot,
                    'port' => $port,
                    'ont_id' => $ontId,
                    'response' => $raw,
                ]);

                return [
                    'success' => false,
                    'status' => 'no_data',
                    'message' => $message,
                    'original_message' => null,
                    'raw' => $raw,
                    'ssids' => [],
                ];
            }

            $this->debug('ssh.wlan.completed', [
                'olt' => $olt,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'ont_id' => $ontId,
                'ssid_count' => count($ssids),
                'output_length' => strlen($raw),
            ]);

            return [
                'success' => true,
                'status' => 'success',
                'message' => 'Data WLAN berhasil dibaca.',
                'original_message' => null,
                'raw' => $raw,
                'ssids' => $ssids,
            ];

        } finally {
            $this->close($olt);
        }
    }

    private function locateByDescription(string $id): ?array
    {
        if ($loc = $this->snapshotLocation($id, false)) {
            return $loc;
        }

        $key = 'olt:ont-loc:' . md5(strtolower($id));

        if (($hint = Cache::get($key)) && strtoupper($hint['olt'] ?? '') === 'DUTA') {
            try {
                $loc = $this->readOntInfo(
                    $hint['olt'], $hint['frame'], $hint['slot'], $hint['port'], $hint['ontId']
                );

                if ($loc && $this->descriptionMatches($loc['description'], $id)) {
                    $this->debug('ssh.ont_lookup.cache_hit', ['customer_id' => $id, 'olt' => $loc['olt']]);

                    return $loc;
                }
            } catch (\Throwable $e) {
                Log::warning('Cache lokasi ONT gagal divalidasi', [
                    'customer_id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }

            // ONT sudah pindah / dihapus / re-provisioning.
            Cache::forget($key);
            if (isset($hint['olt'])) {
                $this->close($hint['olt']);
            }
        }

        $found = $this->search("display ont info by-desc {$id}");

        // Fallback dengan kutip hanya jika ID mengandung spasi/karakter khusus.
        if (!$found && preg_match('/[\s"]/', $id)) {
            $found = $this->search('display ont info by-desc "' . $id . '"');
        }

        if (
            !$found ||
            !preg_match(
                '/(\d+\s*\/\s*\d+\s*\/\s*\d+)\s+(\d+)\s+([A-Z0-9]{12,20})\s+(\S+)\s+(\S+)/i',
                $found[1],
                $m
            )
        ) {
            Log::warning('ONT lookup response did not match expected format', [
                'olt' => $found[0] ?? null,
                'customer_id' => $id,
            ]);
            $this->debug('ssh.ont_lookup.unparseable_response', [
                'olt' => $found[0] ?? null,
                'customer_id' => $id,
                'response' => isset($found[1]) ? substr($found[1], 0, 1000) : null,
            ]);

            if ($found) {
                $this->close($found[0]);
            }

            return null;
        }

        [$frame, $slot, $port] = explode('/', preg_replace('/\s+/', '', $m[1]));

        $state = $m[5];
        if (preg_match('/Run\s*state\s*:\s*([a-zA-Z0-9_-]+)/i', $found[1], $stateMatch)) {
            $state = $stateMatch[1];
        }

        $loc = [
            'olt' => $found[0],
            'frame' => $frame,
            'slot' => $slot,
            'port' => $port,
            'ontId' => $m[2],
            'sn' => $m[3],
            'state' => $state,
            'description' => $this->extractDescription($found[1], $id),
            'info' => null,
        ];

        Cache::put($key, [
            'olt' => $loc['olt'],
            'frame' => $frame,
            'slot' => $slot,
            'port' => $port,
            'ontId' => $m[2],
        ], now()->addDays(30));

        return $loc;
    }

    private function field(string $raw, string $pattern, string $default = '-'): string
    {
        return preg_match($pattern, $raw, $m) ? trim($m[1]) : $default;
    }


    public function restart(
        string $olt,
        string $frame,
        string $slot,
        string $port,
        string $ontId
    ): array {
        $this->debug('ssh.ont_restart.started', compact(
            'olt', 'frame', 'slot', 'port', 'ontId'
        ));

        try {
            // 1. Pastikan OLT aktif
            $record = $this->activeOlt($olt);

            if (!$record) {
                throw new \RuntimeException(
                    "OLT {$olt} tidak aktif atau tidak ditemukan."
                );
            }

            // 2. Pre-check langsung ke OLT (jangan bergantung pada snapshot billing).
            $precheck = $this->command(
                $olt,
                "display ont info {$frame} {$slot} {$port} {$ontId}"
            ) ?? '';

            $locationFound = preg_match(
                '/F\/S\/P\s*:\s*'.preg_quote($frame, '/').'\s*\/\s*'
                .preg_quote($slot, '/').'\s*\/\s*'.preg_quote($port, '/').'/i',
                $precheck
            ) && preg_match(
                '/ONT-ID\s*:\s*'.preg_quote($ontId, '/').'/i',
                $precheck
            );

            if (!$locationFound || preg_match(
                '/Failure\s*:|Unknown command|Parameter error/i',
                $precheck
            )) {
                throw new \RuntimeException(
                    "ONT {$frame}/{$slot}/{$port}:{$ontId} tidak ditemukan pada OLT {$olt}. "
                    . trim($precheck)
                );
            }

            // 3. Masuk configuration mode
            $config = $this->command($olt, 'config') ?? '';

            if (preg_match(
                '/Failure|Error|Unknown command/i',
                $config
            )) {
                throw new \RuntimeException(
                    'Gagal masuk configuration mode: ' . trim($config)
                );
            }

            // 3. Masuk interface GPON
            $interfaceCommand = "interface gpon {$frame}/{$slot}";
            $interface = $this->command($olt, $interfaceCommand) ?? '';

            if (preg_match(
                '/Failure|Error|Unknown command|Parameter error/i',
                $interface
            )) {
                throw new \RuntimeException(
                    'Gagal masuk interface GPON: ' . trim($interface)
                );
            }

            // 4. Ambil SSH session yang sama
            $ssh = $this->session($record);
            $ssh->setTimeout(10);

            // 5. Kirim perintah reset
            $resetCommand = "ont reset {$port} {$ontId}";

            $this->debug('ssh.ont_restart.command', [
                'olt' => $olt,
                'command' => $resetCommand,
            ]);

            $ssh->write($resetCommand . "\n");

            // 6. Tunggu konfirmasi Huawei: (y/n)[n]:
            $confirmation = $ssh->read(
                '/\(y\/n\)\[n\]:\s*$/i',
                SSH2::READ_REGEX
            );

            if (
                $confirmation === false ||
                !preg_match('/\(y\/n\)\[n\]:/i', $confirmation)
            ) {
                throw new \RuntimeException(
                    'OLT tidak memberikan konfirmasi reset. Reset dibatalkan. Output: '
                    . (string) $confirmation
                );
            }

            $this->debug('ssh.ont_restart.confirmation_received', [
                'olt' => $olt,
                'response' => $confirmation,
            ]);

            // 7. Jawab Y untuk menyetujui reset
            $ssh->write("y\n");

            // 8. Tunggu respons dan prompt OLT kembali
            $result = $ssh->read('#');

            $result = (string) $confirmation . (string) $result;

            // 9. Periksa apakah OLT menolak perintah
            if (preg_match(
                '/Failure|Error|Parameter error|Unknown command/i',
                $result
            )) {
                throw new \RuntimeException(
                    'OLT menolak reset ONT: ' . trim($result)
                );
            }

            // Reset accepted by OLT; do not wait for the ONT to return online.
            $this->debug('ssh.ont_restart.completed', [
                'olt' => $olt, 'frame' => $frame, 'slot' => $slot,
                'port' => $port, 'ont_id' => $ontId,
                'success' => true, 'command_accepted' => true, 'response' => $result,
            ]);

            return [
                'ok' => true,
                'status' => 'command_accepted',
                'message' => "Perintah restart ONT {$frame}/{$slot}/{$port}:{$ontId} berhasil dikirim ke OLT.",
                'olt' => $olt,
                'frame' => (int) $frame,
                'slot' => (int) $slot,
                'port' => (int) $port,
                'ont_id' => (int) $ontId,
                'command_response' => trim($result),
            ];

        } catch (\Throwable $e) {
            $this->debug('ssh.ont_restart.failed', [
                'olt' => $olt,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'ont_id' => $ontId,
                'error' => $e->getMessage(),
            ]);

            throw $e;

        } finally {
            $this->close($olt);
        }
    }


    /**
     * Membaca daftar ONT yang ditemukan otomatis oleh Huawei MA5800.
     * Koneksi/session mengikuti semaphore SSH yang sudah digunakan JANETA.
     */
    public function scanAutoFind(string $oltName): array
    {
        $olt = $this->activeOlt($oltName);
        if (!$olt) {
            throw new \RuntimeException("OLT {$oltName} tidak aktif atau tidak ditemukan.");
        }
        if ($olt->connection_type !== 'ssh' || !$olt->ssh_enabled) {
            throw new \RuntimeException("OLT {$oltName} tidak menggunakan koneksi SSH.");
        }

        try {
            $raw = $this->command($olt->name, 'display ont autofind all') ?? '';
            if (preg_match('/Failure\\s*:\\s*The automatically found ONTs do not exist/i', $raw)) {
                return [];
            }
            if (preg_match('/Failure\\s*:|Unknown command|Parameter error/i', $raw)) {
                throw new \RuntimeException('Gagal membaca AutoFind OLT: '.trim($raw));
            }

            $rows = [];
            $blocks = preg_split('/(?=^\\s*F\\/S\\/P\\s*:)/mi', str_replace(["\r\n", "\r"], "\n", $raw));
            foreach ($blocks as $block) {
                if (!preg_match('/F\\/S\\/P\\s*:\\s*(\\d+)\\s*\\/\\s*(\\d+)\\s*\\/\\s*(\\d+)/i', $block, $loc)) {
                    continue;
                }
                if (!preg_match('/(?:Ont\\s*)?SN\\s*:\\s*([A-F0-9]{8,32})/i', $block, $sn)) {
                    continue;
                }
                $rows[] = [
                    'frame' => (int) $loc[1], 'slot' => (int) $loc[2], 'port' => (int) $loc[3],
                    'serial_number' => strtoupper($sn[1]),
                    'vendor_id' => $this->field($block, '/VendorID\\s*:\\s*([^\\r\\n]+)/i', ''),
                    'equipment_id' => $this->field($block, '/EquipmentID\\s*:\\s*([^\\r\\n]+)/i', ''),
                    'ont_mac' => $this->field($block, '/(?:Ont\\s*)?MAC\\s*:\\s*([^\\r\\n]+)/i', ''),
                    'autofind_time' => $this->field($block, '/(?:AutoFind|Autofind)\\s*(?:time)?\\s*:\\s*([^\\r\\n]+)/i', ''),
                ];
            }
            return collect($rows)->unique('serial_number')->values()->all();
        } finally {
            $this->close($olt->name);
        }
    }

    
    public function provisionAutoFindOnt(array $data): array
    {
        $oltName = strtoupper((string) $data['olt_name']);

        $frame = (int) $data['frame'];
        $slot = (int) $data['slot'];
        $port = (int) $data['port'];

        $sn = strtoupper((string) $data['serial_number']);
        $description = trim((string) ($data['description'] ?? $data['customer_id'] ?? ''));

        $lineProfileId = (int) $data['ont_lineprofile_id'];
        $srvProfileId = (int) $data['ont_srvprofile_id'];
        $gemport = (int) $data['gemport'];
        $vlanId = (int) $data['vlan_id'];

        if (
            $lineProfileId < 1 ||
            $srvProfileId < 1 ||
            $gemport < 1 ||
            $vlanId < 1
        ) {
            throw new \InvalidArgumentException(
                'Konfigurasi Line Profile, Service Profile, GEM Port, atau VLAN tidak valid.'
            );
        }

        $desc = preg_replace('/[^A-Za-z0-9_. -]/', '', $description) ?: $sn;
        $desc = substr($desc, 0, 32);

        $olt = $this->activeOlt($oltName);

        if (!$olt || $olt->connection_type !== 'ssh' || !$olt->ssh_enabled) {
            throw new \RuntimeException(
                "OLT {$oltName} tidak aktif atau bukan OLT SSH."
            );
        }

        if (!preg_match('/^[A-F0-9]{8,32}$/', $sn)) {
            throw new \InvalidArgumentException(
                'Format serial number ONT tidak valid.'
            );
        }

        $commands = [];

        try {
            /*
            * 1. Cek serial number secara global.
            */
            $checkCommand = "display ont info by-sn {$sn}";
            $check = $this->command($oltName, $checkCommand) ?? '';

            $commands[] = [$checkCommand, $check];

            if (
                preg_match('/Unknown command|Parameter error/i', $check) ||
                (
                    preg_match('/Failure\s*:/i', $check) &&
                    !preg_match('/does not exist|not exist|not found/i', $check)
                )
            ) {
                throw new \RuntimeException(
                    'Gagal memeriksa serial number pada OLT: '.trim($check)
                );
            }

            $existing = null;

            if (
                preg_match(
                    '/F\/S\/P\s*:\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)/i',
                    $check,
                    $loc
                ) &&
                preg_match('/ONT-ID\s*:\s*(\d+)/i', $check, $id)
            ) {
                $existing = [
                    'frame' => (int) $loc[1],
                    'slot' => (int) $loc[2],
                    'port' => (int) $loc[3],
                    'ont_id' => (int) $id[1],
                ];
            } elseif (
                preg_match(
                    '/(?:^|\n)\s*(\d+)\s*\/\s*(\d+)\s*\/\s*(\d+)\s+(\d+)\s+'.preg_quote($sn, '/').'/i',
                    $check,
                    $m
                )
            ) {
                $existing = [
                    'frame' => (int) $m[1],
                    'slot' => (int) $m[2],
                    'port' => (int) $m[3],
                    'ont_id' => (int) $m[4],
                ];
            }

            $hasSerialRecord = preg_match(
                '/(?:^|\R)\s*(?:ONT\s*)?SN\s*:\s*'.preg_quote($sn, '/').'\b/im',
                $check
            ) === 1;

            if (
                $hasSerialRecord &&
                !$existing &&
                !preg_match('/required ONT does not exist|ONT does not exist/i', $check)
            ) {
                throw new \RuntimeException(
                    'ONT dengan serial number ini terdeteksi di OLT, tetapi lokasi/ONT-ID tidak dapat dibaca. Registrasi dibatalkan untuk mencegah duplikasi.'
                );
            }

            if (
                $existing &&
                (
                    $existing['frame'] !== $frame ||
                    $existing['slot'] !== $slot ||
                    $existing['port'] !== $port
                )
            ) {
                throw new \RuntimeException(
                    "Serial number {$sn} sudah terdaftar pada GPON ".
                    "{$existing['frame']}/{$existing['slot']}/{$existing['port']} ".
                    "ONT-ID {$existing['ont_id']}."
                );
            }

            /*
            * 2. Registrasi ONT jika belum terdaftar.
            */
            $ontId = $existing['ont_id'] ?? null;

            if (!$ontId) {
                foreach ([
                    'config',
                    "interface gpon {$frame}/{$slot}",
                ] as $cmd) {
                    $out = $this->command($oltName, $cmd) ?? '';
                    $commands[] = [$cmd, $out];

                    if (
                        preg_match(
                            '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                            $out
                        )
                    ) {
                        throw new \RuntimeException(
                            'Gagal menyiapkan interface GPON: '.trim($out)
                        );
                    }
                }

                $add = 'ont add '.$port.
                    ' sn-auth '.$sn.
                    ' omci'.
                    ' ont-lineprofile-id '.$lineProfileId.
                    ' ont-srvprofile-id '.$srvProfileId.
                    ' desc "'.$desc.'"';

                $out = $this->command($oltName, $add) ?? '';
                $commands[] = [$add, $out];

                if (preg_match('/Failure\s*:\s*SN already exists/i', $out)) {
                    throw new \RuntimeException(
                        "Serial number {$sn} sudah digunakan ONT lain. Periksa registrasi ONT di OLT."
                    );
                }

                if (
                    preg_match(
                        '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                        $out
                    )
                ) {
                    throw new \RuntimeException(
                        'Registrasi ONT gagal: '.trim($out)
                    );
                }

                if (!preg_match('/ONTID\s*:\s*(\d+)/i', $out, $id)) {
                    throw new \RuntimeException(
                        'Perintah ont add belum memberikan ONT-ID. Output: '.trim($out)
                    );
                }

                $ontId = (int) $id[1];

                // Apply remote DHCP configuration immediately after ont add.
                $remotePackage = OltRemotePackage::where('olt_id', $olt->id)->where('is_active', true)->where('ip_config_enabled', true)->first();
                if ($remotePackage) {
                    $ipConfigCommand = "ont ipconfig {$port} {$ontId} {$remotePackage->ip_mode} vlan {$remotePackage->vlan_id} priority {$remotePackage->priority}";
                    $ipConfigOutput = $this->command($oltName, $ipConfigCommand) ?? '';
                    $commands[] = [$ipConfigCommand, $ipConfigOutput];
                    if (preg_match('/Failure\\s*:|Error\\s*:|Unknown command|Parameter error/i', $ipConfigOutput)) {
                        throw new \RuntimeException('Gagal mengatur IP remote ONT: '.trim($ipConfigOutput));
                    }
                }

                $quit = $this->command($oltName, 'quit') ?? '';
                $commands[] = ['quit', $quit];

            } else {
                $configOut = $this->command($oltName, 'config') ?? '';
                $commands[] = ['config', $configOut];

                if (
                    preg_match(
                        '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                        $configOut
                    )
                ) {
                    throw new \RuntimeException(
                        'Gagal masuk configuration mode: '.trim($configOut)
                    );
                }
                $remotePackage = OltRemotePackage::where('olt_id', $olt->id)->where('is_active', true)->where('ip_config_enabled', true)->first();
                if ($remotePackage) {
                    $interfaceCommand = "interface gpon {$frame}/{$slot}";
                    $interfaceOutput = $this->command($oltName, $interfaceCommand) ?? '';
                    $commands[] = [$interfaceCommand, $interfaceOutput];
                    if (preg_match('/Failure\\s*:|Error\\s*:|Unknown command|Parameter error/i', $interfaceOutput)) {
                        throw new \RuntimeException('Gagal masuk interface GPON untuk IP remote: '.trim($interfaceOutput));
                    }

                    $ipConfigCommand = "ont ipconfig {$port} {$ontId} {$remotePackage->ip_mode} vlan {$remotePackage->vlan_id} priority {$remotePackage->priority}";
                    $ipConfigOutput = $this->command($oltName, $ipConfigCommand) ?? '';
                    $commands[] = [$ipConfigCommand, $ipConfigOutput];
                    if (preg_match('/Failure\\s*:|Error\\s*:|Unknown command|Parameter error/i', $ipConfigOutput)) {
                        throw new \RuntimeException('Gagal mengatur IP remote ONT: '.trim($ipConfigOutput));
                    }

                    $quit = $this->command($oltName, 'quit') ?? '';
                    $commands[] = ['quit', $quit];
                }
            }

            /*
            * 3. Baca profile aktual ONT.
            */
            $profileCommand = "display ont info {$frame} {$slot} {$port} {$ontId}";
            $profileOutput = $this->command($oltName, $profileCommand) ?? '';

            $commands[] = [$profileCommand, $profileOutput];

            if (
                preg_match(
                    '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                    $profileOutput
                )
            ) {
                throw new \RuntimeException(
                    'Gagal membaca konfigurasi profile ONT: '.trim($profileOutput)
                );
            }

            $actualLineProfile = null;
            $actualSrvProfile = null;

            if (
                preg_match(
                    '/(?:ONT\s+)?Line\s+Profile\s+ID\s*:\s*(\d+)/i',
                    $profileOutput,
                    $lineMatch
                )
            ) {
                $actualLineProfile = (int) $lineMatch[1];
            }

            if (
                preg_match(
                    '/(?:ONT[-\s]*)?(?:SRV|Service)\s+Profile\s+ID\s*:\s*(\d+)/i',
                    $profileOutput,
                    $srvMatch
                )
            ) {
                $actualSrvProfile = (int) $srvMatch[1];
            }

            if ($actualLineProfile === null || $actualSrvProfile === null) {
                throw new \RuntimeException(
                    'Tidak dapat memverifikasi profile ONT. '.
                    'Output OLT tidak menampilkan Line Profile ID dan Service Profile ID. '.
                    'Provisioning service-port dibatalkan untuk keamanan.'
                );
            }

            /*
            * 4. Validasi profile aktual terhadap OltServicePackage.
            */
            if (
                $actualLineProfile !== $lineProfileId ||
                $actualSrvProfile !== $srvProfileId
            ) {
                throw new \RuntimeException(
                    "SERVICE PROFILE MISMATCH\n\n".
                    "ONT berhasil terdaftar, tetapi profile tidak sesuai dengan paket layanan.\n\n".
                    "ONT-ID: {$ontId}\n".
                    "GPON: {$frame}/{$slot}/{$port}\n\n".
                    "Profile aktual ONT:\n".
                    "Line Profile ID: {$actualLineProfile}\n".
                    "Service Profile ID: {$actualSrvProfile}\n\n".
                    "Profile yang diharapkan dari paket:\n".
                    "Line Profile ID: {$lineProfileId}\n".
                    "Service Profile ID: {$srvProfileId}\n\n".
                    "Service-port tidak dibuat. Periksa konfigurasi profile ONT."
                );
            }

            /*
            * 5. Buat service-port menggunakan GEM Port dari paket.
            */
            $servicePort = "service-port vlan {$vlanId}".
                " gpon {$frame}/{$slot}/{$port}".
                " ont {$ontId}".
                " gemport {$gemport}".
                " multi-service".
                " user-vlan {$vlanId}".
                " tag-transform translate";

            $spOut = $this->command($oltName, $servicePort) ?? '';
            $commands[] = [$servicePort, $spOut];

            if (
                preg_match(
                    '/Failure\s*:|Error\s*:|Unknown command|Parameter error/i',
                    $spOut
                ) &&
                !preg_match('/already exists|already exist|has existed/i', $spOut)
            ) {
                if (
                    preg_match(
                        '/GEM index does not exist|T-CONT binding.*does not bind a DBA profile/i',
                        $spOut
                    )
                ) {
                    throw new \RuntimeException(
                        "GEM PORT CONFIGURATION ERROR\n\n".
                        "ONT berhasil terdaftar dan profile ONT sudah sesuai.\n".
                        "Namun GEM Port {$gemport} tidak tersedia atau T-CONT belum terikat DBA Profile.\n\n".
                        "Line Profile ID: {$actualLineProfile}\n".
                        "GEM Port: {$gemport}\n".
                        "VLAN: {$vlanId}\n\n".
                        "Periksa konfigurasi GEM Port dan T-CONT pada OLT."
                    );
                }

                throw new \RuntimeException(
                    'ONT berhasil terdaftar (ONT-ID '.$ontId.
                    '), tetapi pembuatan service-port gagal: '.trim($spOut)
                );
            }

            // Add the dedicated remote/WAN service-port after the normal package service-port.
            $remotePackage = OltRemotePackage::where('olt_id', $olt->id)->where('is_active', true)->where('service_port_enabled', true)->first();
            if ($remotePackage) {
                $remoteVlan = (int) $remotePackage->vlan_id;
                $remoteGemport = (int) $remotePackage->gemport;
                if ($remoteVlan < 1 || $remoteGemport < 1) {
                    throw new \RuntimeException("Konfigurasi remote package OLT {$olt->id} tidak valid.");
                }

                $remoteServicePort = "service-port vlan {$remoteVlan}".
                    " gpon {$frame}/{$slot}/{$port}".
                    " ont {$ontId}".
                    " gemport {$remoteGemport}".
                    " multi-service".
                    " user-vlan {$remoteVlan}".
                    " tag-transform translate";
                $remoteSpOut = $this->command($oltName, $remoteServicePort) ?? '';
                $commands[] = [$remoteServicePort, $remoteSpOut];

                if (
                    preg_match('/Failure\\s*:|Error\\s*:|Unknown command|Parameter error/i', $remoteSpOut) &&
                    !preg_match('/already exists|already exist|has existed/i', $remoteSpOut)
                ) {
                    throw new \RuntimeException('Service-port remote gagal dibuat: '.trim($remoteSpOut));
                }
            }

            return [
                'ont_id' => $ontId,
                'already_registered' => (bool) $existing,
                'line_profile_id' => $actualLineProfile,
                'srv_profile_id' => $actualSrvProfile,
                'gemport' => $gemport,
                'vlan_id' => $vlanId,
                'commands' => $commands,
            ];

        } finally {
            $this->close($oltName);
        }
    }


    
}
