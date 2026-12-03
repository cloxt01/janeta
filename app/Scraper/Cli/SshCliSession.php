<?php

namespace App\Scraper\Cli;

use App\Scraper\Exceptions\OltConnectionException;
use App\Scraper\Exceptions\ScraperException;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class SshCliSession extends AbstractCliSession
{
    private ?SSH2 $ssh = null;

    public function open(): void
    {
        try {
            $this->ssh = new SSH2($this->host, $this->port, $this->connectTimeout);
            $this->ssh->setWindowSize(512, 1000); // lebar agar tabel tidak wrap
            $credential = $this->privateKey
                ? PublicKeyLoader::load($this->privateKey)
                : $this->password;
            $ok = $this->ssh->login($this->username, $credential);
        } catch (Throwable $e) {
            throw new OltConnectionException(
                "Tidak bisa terhubung ke {$this->host}:{$this->port} via SSH: ".$e->getMessage(), 0, $e
            );
        }

        if (! $ok) {
            throw new OltConnectionException('Login SSH ditolak OLT (username/password salah atau akun tidak diizinkan SSH).');
        }

        $this->readUntil($this->promptRegex(), $this->connectTimeout + 10); // banner sampai prompt
    }

    protected function write(string $data): void
    {
        $this->ssh?->write($data);
    }

    protected function readUntil(string $regex, int $timeout): string
    {
        if (! $this->ssh) {
            throw new OltConnectionException('Sesi SSH belum dibuka.');
        }
        $this->ssh->setTimeout(max(1, $timeout));
        $data = $this->ssh->read($regex, SSH2::READ_REGEX);

        if ($data === false || $data === '' && $this->ssh->isTimeout()) {
            throw new ScraperException('Timeout menunggu prompt OLT (SSH).');
        }

        return (string) $data;
    }

    public function close(): void
    {
        try {
            $this->ssh?->disconnect();
        } catch (Throwable) {
        }
        $this->ssh = null;
    }
}
