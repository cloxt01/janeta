<?php

namespace App\Scraper\Cli;

use App\Models\Olt;
use App\Scraper\Contracts\CliSession;
use App\Scraper\Exceptions\OltConnectionException;

final class CliSessionFactory
{
    public function make(Olt $olt): CliSession
    {
        if (! $olt->ssh_enabled) {
            throw new OltConnectionException("SSH belum diaktifkan untuk OLT {$olt->name}.");
        }

        if ($olt->transport_type !== 'tcp') {
            throw new OltConnectionException("Koneksi SSH OLT {$olt->name} harus menggunakan TCP.");
        }

        $username = $olt->ssh_username ?: $olt->username;
        if (! $username) {
            throw new OltConnectionException("Username SSH belum dikonfigurasi untuk OLT {$olt->name}.");
        }

        return new SshCliSession(
            $olt->host,
            (int) ($olt->ssh_port ?: 22),
            $username,
            (string) ($olt->ssh_password ?: $olt->password ?: ''),
            (int) config('scraper.cli.connect_timeout', 10),
            (int) config('scraper.cli.command_timeout', 30),
            $olt->ssh_private_key ?: null,
        );
    }
}
