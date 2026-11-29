<?php

namespace App\Support;

/**
 * Keccak-256 (varian Ethereum, BUKAN SHA3-256 standar NIST) dalam PHP murni.
 * Tidak membutuhkan ekstensi tambahan (gmp/bcmath) sehingga aman di Laragon/Herd.
 */
final class Keccak
{
    private const RC = [
        [0x00000000, 0x00000001], [0x00000000, 0x00008082], [0x80000000, 0x0000808A], [0x80000000, 0x80008000],
        [0x00000000, 0x0000808B], [0x00000000, 0x80000001], [0x80000000, 0x80008081], [0x80000000, 0x00008009],
        [0x00000000, 0x0000008A], [0x00000000, 0x00000088], [0x00000000, 0x80008009], [0x00000000, 0x8000000A],
        [0x00000000, 0x8000808B], [0x80000000, 0x0000008B], [0x80000000, 0x00008089], [0x80000000, 0x00008003],
        [0x80000000, 0x00008002], [0x80000000, 0x00000080], [0x00000000, 0x0000800A], [0x80000000, 0x8000000A],
        [0x80000000, 0x80008081], [0x80000000, 0x00008080], [0x00000000, 0x80000001], [0x80000000, 0x80008008],
    ];

    private const ROTC = [1, 3, 6, 10, 15, 21, 28, 36, 45, 55, 2, 14, 27, 41, 56, 8, 25, 43, 62, 18, 39, 61, 20, 44];
    private const PILN = [10, 7, 11, 17, 18, 3, 5, 16, 8, 21, 24, 4, 15, 23, 19, 13, 12, 2, 20, 14, 22, 9, 6, 1];

    /** @return string hex 64 karakter tanpa awalan 0x */
    public static function hash(string $data): string
    {
        $rate = 136;
        $padLen = $rate - (strlen($data) % $rate);
        $padded = $data.str_repeat("\x00", $padLen);
        $padded[strlen($data)] = chr(ord($padded[strlen($data)]) | 0x01);
        $padded[strlen($padded) - 1] = chr(ord($padded[strlen($padded) - 1]) | 0x80);

        $st = array_fill(0, 25, 0);

        foreach (str_split($padded, $rate) as $block) {
            $lanes = array_values(unpack('P17', $block));
            for ($i = 0; $i < 17; $i++) {
                $st[$i] ^= $lanes[$i];
            }
            self::permute($st);
        }

        return bin2hex(pack('P4', $st[0], $st[1], $st[2], $st[3]));
    }

    public static function hashHex(string $hexWithOrWithout0x): string
    {
        return self::hash(hex2bin(preg_replace('/^0x/i', '', $hexWithOrWithout0x)));
    }

    private static function rotl(int $x, int $n): int
    {
        return ($x << $n) | (($x >> (64 - $n)) & ((1 << $n) - 1));
    }

    private static function permute(array &$st): void
    {
        for ($round = 0; $round < 24; $round++) {
            // theta
            $bc = [];
            for ($i = 0; $i < 5; $i++) {
                $bc[$i] = $st[$i] ^ $st[$i + 5] ^ $st[$i + 10] ^ $st[$i + 15] ^ $st[$i + 20];
            }
            for ($i = 0; $i < 5; $i++) {
                $t = $bc[($i + 4) % 5] ^ self::rotl($bc[($i + 1) % 5], 1);
                for ($j = 0; $j < 25; $j += 5) {
                    $st[$j + $i] ^= $t;
                }
            }
            // rho + pi
            $t = $st[1];
            for ($i = 0; $i < 24; $i++) {
                $j = self::PILN[$i];
                $tmp = $st[$j];
                $st[$j] = self::rotl($t, self::ROTC[$i]);
                $t = $tmp;
            }
            // chi
            for ($j = 0; $j < 25; $j += 5) {
                for ($i = 0; $i < 5; $i++) {
                    $bc[$i] = $st[$j + $i];
                }
                for ($i = 0; $i < 5; $i++) {
                    $st[$j + $i] ^= (~$bc[($i + 1) % 5]) & $bc[($i + 2) % 5];
                }
            }
            // iota
            [$hi, $lo] = self::RC[$round];
            $st[0] ^= (($hi << 32) | $lo);
        }
    }
}
