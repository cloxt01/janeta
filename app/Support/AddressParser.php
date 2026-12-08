<?php

namespace App\Support;

/**
 * Memecah alamat pelanggan perumahan menjadi jalan / blok / nomor.
 *
 *   "JALAN MELATI V BLOK F6 NOMOR 5" => jalan "MELATI V", blok "F6", nomor "5"
 *
 * Alamat yang polanya tidak dikenali dibiarkan null (bukan ditebak), supaya
 * pengelompokan per blok tidak tercemar data yang salah.
 */
class AddressParser
{
    /** @return array{jalan: ?string, blok: ?string, nomor: ?string} */
    public static function parse(?string $address): array
    {
        $out = ['jalan' => null, 'blok' => null, 'nomor' => null];

        $s = strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $address)));

        if ($s === '') {
            return $out;
        }

        $blokPos = null;

        if (preg_match('/\bBL(?:OK|K)\.?\s*([A-Z0-9]+(?:[-\/][A-Z0-9]+)?)/', $s, $m, PREG_OFFSET_CAPTURE)) {
            $blokPos = $m[0][1];
            $token = $m[1][0];

            // "C5/12" = blok C5 nomor 12 (bila nomor tidak disebut terpisah).
            if (str_contains($token, '/')) {
                [$token, $slashNo] = explode('/', $token, 2);
            }

            $out['blok'] = str_replace('-', '', $token);
        }

        if (preg_match('/\b(?:NOMOR|NMR|NO)\b\.?\s*:?\s*(\d+[A-Z]?(?:[-\/][0-9A-Z]+)?)/', $s, $n, PREG_OFFSET_CAPTURE)) {
            $out['nomor'] = $n[1][0];
            $noPos = $n[0][1];
        } elseif (isset($slashNo)) {
            $out['nomor'] = $slashNo;
        }

        // Jalan = teks sebelum BLOK (atau sebelum NO bila tidak ada blok).
        $cut = $blokPos ?? ($noPos ?? null);
        $street = $cut !== null ? substr($s, 0, $cut) : null;

        if ($street !== null) {
            $street = preg_replace('/^(?:JALAN|JLN|JL)\b\.?\s*/', '', trim($street));
            $street = trim($street, ' ,.-');
            $out['jalan'] = $street !== '' ? $street : null;
        }

        return $out;
    }
}
