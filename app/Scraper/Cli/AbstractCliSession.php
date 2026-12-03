<?php

namespace App\Scraper\Cli;

use App\Scraper\Contracts\CliSession;
use App\Scraper\Exceptions\CommandRejectedException;
use App\Scraper\Exceptions\ScraperException;

abstract class AbstractCliSession implements CliSession
{
    protected string $eol = "\n";

    public function __construct(
        protected string $host,
        protected int $port,
        protected string $username,
        protected string $password,
        protected int $connectTimeout = 10,
        protected int $commandTimeout = 30,
        protected ?string $privateKey = null,
    ) {}

    abstract protected function write(string $data): void;

    /** Baca sampai buffer cocok regex. Lempar ScraperException jika timeout. */
    abstract protected function readUntil(string $regex, int $timeout): string;

    protected function promptRegex(): string
    {
        return '/(?:---- More \( Press \'Q\' to break \) ----\s*'
            .'|\{ <cr>[^\n]*\}:\s*'
            .'|(?:^|\n)[\w.\-]+(?:\([\w.\-\/]+\))?[#>]\s*'
            .')$/';
    }

    public function run(string $command, ?int $timeout = null): string
    {
        $command = trim($command);
        $this->assertAllowed($command);

        $deadline = microtime(true) + ($timeout ?? $this->commandTimeout);
        $this->write($command.$this->eol);

        $out = '';
        while (true) {
            if (microtime(true) > $deadline) {
                throw new ScraperException("Timeout menjalankan perintah: {$command}");
            }
            $remaining = max(1, (int) ceil($deadline - microtime(true)));
            $chunk = $this->readUntil($this->promptRegex(), $remaining);
            $out .= $chunk;

            if (preg_match('/---- More \( Press \'Q\' to break \) ----\s*$/', $chunk)) {
                $this->write(' ');

                continue;
            }
            if (preg_match('/\{ <cr>[^\n]*\}:\s*$/', $chunk)) {
                $this->write($this->eol);

                continue;
            }
            break;
        }

        return $this->clean($out, $command);
    }

    /** Scraper ini READ-ONLY: tolak perintah di luar whitelist. */
    protected function assertAllowed(string $command): void
    {
        if ($command === '' || preg_match('/[\r\n;|&]/', $command)
            || ! preg_match((string) config('scraper.cli.allowed_commands'), $command)) {
            throw new CommandRejectedException("Perintah ditolak (bukan read-only): {$command}");
        }
    }

    protected function clean(string $raw, string $command): string
    {
        $s = preg_replace('/\x1B\[[0-9;?]*[ -\/]*[@-~]/', '', $raw) ?? $raw;   // ANSI
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = preg_replace('/^[ \t]*Command:[ \t]*\n[ \t]*'.preg_quote($command, '/').'[ \t]*\n/m', '', $s) ?? $s;
        $s = preg_replace('/---- More \( Press \'Q\' to break \) ----/', '', $s);
        $s = preg_replace('/\{ <cr>[^\n]*\}:/', '', $s);
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s);

        $lines = explode("\n", $s);
        if ($lines && str_contains($lines[0], $command)) {
            array_shift($lines);                                   // echo perintah
        }
        while ($lines && trim((string) end($lines)) === '') {
            array_pop($lines);
        }
        if ($lines && preg_match('/^[\w.\-]+(?:\([\w.\-\/]+\))?[#>]\s*$/', trim((string) end($lines)))) {
            array_pop($lines);                                     // prompt
        }

        return trim(implode("\n", $lines), "\n");
    }
}
