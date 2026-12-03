<?php

namespace App\Scraper\Support;

final class SerialNumber
{
    /**
     * Terima: 485754430A1B2C3D | 4857-5443-0A1B-2C3D | HWTC0A1B2C3D | HWTC-0A1B2C3D
     * Kembalikan 16 hex uppercase, atau null jika tidak valid.
     */
    public static function normalize(string $value): ?string
    {
        $v = strtoupper(preg_replace('/[\s:\-_]/', '', trim($value)) ?? '');

        if (preg_match('/^[0-9A-F]{16}$/', $v)) {
            return $v;
        }
        if (preg_match('/^[A-Z]{4}[0-9A-F]{8}$/', $v)) {
            return strtoupper(bin2hex(substr($v, 0, 4))).substr($v, 4);
        }

        return null;
    }
}
