<?php

namespace App\Scraper\Contracts;

interface OltScraper
{
    /** Siapkan sesi (enable, config, disable paging). */
    public function initialize(CliSession $cli): void;

    /** @return array ONT ter-normalisasi */
    public function findBySerial(CliSession $cli, string $serial, array $opts = []): array;

    public function getOnt(CliSession $cli, int $frame, int $slot, int $port, int $ontId, array $opts = []): array;

    /** @return array{onts: array, errors: array, scanned_ports: array} */
    public function scrapeAll(CliSession $cli, array $opts = [], ?callable $progress = null): array;

    /** @return array informasi versi/identitas OLT */
    public function info(CliSession $cli): array;
}
