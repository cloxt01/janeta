<?php

namespace Tests\Unit;

use App\Support\AddressParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AddressParserTest extends TestCase
{
    public static function cases(): array
    {
        return [
            'format standar' => ['JALAN MELATI V BLOK F6 NOMOR 5', 'MELATI V', 'F6', '5'],
            'singkatan jl dan no' => ['Jl. Mawar 3 Blok A2 No 10', 'MAWAR 3', 'A2', '10'],
            'blok bertanda hubung' => ['JLN KENANGA BLOK B-12 NO.7', 'KENANGA', 'B12', '7'],
            'blok/nomor digabung' => ['JALAN ANGGREK BLOK C5/12', 'ANGGREK', 'C5', '12'],
            'blk dan nmr' => ['JL DAHLIA BLK D3 NMR 21', 'DAHLIA', 'D3', '21'],
            'spasi berlebih' => ['  JALAN   SERUNI   BLOK  E1   NOMOR  9 ', 'SERUNI', 'E1', '9'],
            'tanpa blok' => ['JALAN RAYA SERANG NO 12', 'RAYA SERANG', null, '12'],
            'kosong' => ['', null, null, null],
            'tak dikenali' => ['PERUMAHAN ASRI RT 01', null, null, null],
        ];
    }

    #[DataProvider('cases')]
    public function test_parse(string $address, ?string $jalan, ?string $blok, ?string $nomor): void
    {
        $this->assertSame(
            ['jalan' => $jalan, 'blok' => $blok, 'nomor' => $nomor],
            AddressParser::parse($address)
        );
    }

    public function test_null_address_is_safe(): void
    {
        $this->assertSame(['jalan' => null, 'blok' => null, 'nomor' => null], AddressParser::parse(null));
    }
}
