<?php

namespace App\Scraper\Contracts;

interface CliSession
{
    public function open(): void;

    /** Kirim satu perintah, tunggu prompt, kembalikan output bersih (tanpa echo & prompt). */
    public function run(string $command, ?int $timeout = null): string;

    public function close(): void;
}
