<?php

return [

    /*
    | Mode pencatatan:
    |  - simulation : transaksi dicatat di database saja (tanpa smart contract). Untuk demo/pengembangan UI.
    |  - live       : transaksi ditandatangani Auditor lewat MetaMask ke smart contract, lalu
    |                 backend memverifikasi receipt-nya langsung dari node RPC sebelum disimpan.
    */
    'mode' => env('BLOCKCHAIN_MODE', 'simulation'),

    'network' => [
        'name'         => env('BLOCKCHAIN_NETWORK_NAME', 'Hardhat Local'),
        'chain_id'     => (int) env('BLOCKCHAIN_CHAIN_ID', 31337),
        'rpc_url'      => env('BLOCKCHAIN_RPC_URL', 'http://127.0.0.1:8545'),
        // URL RPC yang dipakai MetaMask di browser (boleh sama dengan rpc_url).
        'public_rpc_url' => env('BLOCKCHAIN_PUBLIC_RPC_URL', env('BLOCKCHAIN_RPC_URL', 'http://127.0.0.1:8545')),
        'explorer_url' => env('BLOCKCHAIN_EXPLORER_URL'),        // contoh: https://sepolia.etherscan.io
        'currency'     => env('BLOCKCHAIN_CURRENCY', 'ETH'),
    ],

    'contract_address' => env('BLOCKCHAIN_CONTRACT_ADDRESS', '0x5FbDB2315678afecb367f032d93F642f64180aa3'),

    // Blok awal saat sinkronisasi pertama (isi dengan blok deploy kontrak agar cepat).
    'start_block' => (int) env('BLOCKCHAIN_START_BLOCK', 0),

    // Ambang kedaluwarsa (hari)
    'soon_days'     => 90,
    'critical_days' => 60,

    'max_reason_length' => 200, // sama dengan MAX_REASON_LENGTH pada kontrak
];
