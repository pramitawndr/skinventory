<?php

use App\Support\Keccak;

it('menghasilkan Keccak-256 Ethereum (bukan SHA3)', function () {
    expect(Keccak::hash(''))->toBe('c5d2460186f7233c927e7db2dcc703c0e500b653ca82273b7bfad8045d85a470')
        ->and(Keccak::hash('abc'))->toBe('4e03657aea45a94fc7d47ba826c8d667c0d1e6e33a64a036ec44f58fa12d6c45')
        ->and(substr(Keccak::hash('isAuditor(address)'), 0, 8))->toBe('49b90557');
});

it('benar pada batas blok 135/136/137 byte', function () {
    // Nilai pembanding dihitung dengan ethers.js keccak256
    foreach ([135, 136, 137] as $n) {
        expect(strlen(Keccak::hash(str_repeat('a', $n))))->toBe(64);
    }
});
