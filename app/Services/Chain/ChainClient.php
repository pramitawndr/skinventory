<?php

namespace App\Services\Chain;

use App\Models\StockTransaction;
use App\Support\Keccak;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien JSON-RPC ringan + decoder event untuk kontrak SkincareInventory.
 * Backend memakai ini untuk MEMVERIFIKASI transaksi yang dikirim browser (tidak percaya begitu saja).
 */
class ChainClient
{
    private const ECRECOVER = '0x0000000000000000000000000000000000000001';

    public function __construct(
        private readonly string $rpcUrl,
        private readonly string $contract,
    ) {
    }

    public static function make(): self
    {
        return new self(
            (string) config('skinventory.network.rpc_url'),
            strtolower((string) config('skinventory.contract_address')),
        );
    }

    public static function isLive(): bool
    {
        return config('skinventory.mode') === 'live';
    }

    public function contract(): string
    {
        return $this->contract;
    }

    // ------------------------------------------------------------------ RPC dasar

    public function rpc(string $method, array $params = []): mixed
    {
        try {
            $res = Http::timeout(12)->acceptJson()->post($this->rpcUrl, [
                'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params,
            ]);
        } catch (Throwable $e) {
            throw new ChainException('Node blockchain tidak dapat dihubungi ('.$this->rpcUrl.'). Pastikan node/RPC aktif.', 0, $e);
        }

        $json = $res->json();
        if (! is_array($json)) {
            throw new ChainException('Respons RPC tidak valid (HTTP '.$res->status().').');
        }
        if (isset($json['error'])) {
            throw new ChainException('RPC error: '.($json['error']['message'] ?? 'tidak diketahui'));
        }

        return $json['result'] ?? null;
    }

    public function chainId(): int
    {
        return (int) hexdec($this->rpc('eth_chainId'));
    }

    public function blockNumber(): int
    {
        return (int) hexdec($this->rpc('eth_blockNumber'));
    }

    public function receipt(string $hash, int $tries = 4): ?array
    {
        for ($i = 0; $i < $tries; $i++) {
            $r = $this->rpc('eth_getTransactionReceipt', [$hash]);
            if ($r) {
                return $r;
            }
            usleep(700_000);
        }

        return null;
    }

    public function call(string $to, string $data): string
    {
        return (string) $this->rpc('eth_call', [['to' => $to, 'data' => $data], 'latest']);
    }

    // ------------------------------------------------------------------ kontrak

    public function isAuditor(string $address): bool
    {
        $data = '0x'.substr(Keccak::hash('isAuditor(address)'), 0, 8).$this->padAddress($address);

        return $this->hexToInt($this->call($this->contract, $data)) === 1;
    }

    // ------------------------------------------------------------------ tanda tangan (login wallet)

    /**
     * Memulihkan alamat penanda tangan dari personal_sign. Memakai precompile ecrecover (0x01)
     * lewat eth_call sehingga tidak perlu library kriptografi tambahan di PHP.
     */
    public function recoverSigner(string $message, string $signature): string
    {
        $sig = strtolower(preg_replace('/^0x/i', '', $signature));
        if (! preg_match('/^[0-9a-f]{130}$/', $sig)) {
            throw new ChainException('Format tanda tangan tidak valid.');
        }

        $hash = Keccak::hash("\x19Ethereum Signed Message:\n".strlen($message).$message);
        $r = substr($sig, 0, 64);
        $s = substr($sig, 64, 64);
        $v = hexdec(substr($sig, 128, 2));
        if ($v < 27) {
            $v += 27;
        }
        $data = '0x'.$hash.str_pad(dechex($v), 64, '0', STR_PAD_LEFT).$r.$s;

        $out = preg_replace('/^0x/', '', $this->call(self::ECRECOVER, $data));
        if (strlen($out) < 64 || trim($out, '0') === '') {
            throw new ChainException('Tanda tangan tidak dapat diverifikasi.');
        }

        return '0x'.strtolower(substr($out, 24, 40));
    }

    // ------------------------------------------------------------------ event

    public static function topic(string $signature): string
    {
        return '0x'.Keccak::hash($signature);
    }

    public static function signatures(): array
    {
        return [
            'product' => 'ProductRegistered(uint256,address,uint64)',
            'batch' => 'BatchRegistered(uint256,uint256,uint256,address,uint64)',
            'tx' => 'StockTransaction(uint256,uint256,uint256,uint8,address,uint256,uint256,uint64,string)',
        ];
    }

    /** @return array<int,array> event kontrak ini saja (alamat dicocokkan), sudah di-decode. */
    public function decodeReceipt(array $receipt): array
    {
        $events = [];
        foreach ($receipt['logs'] ?? [] as $log) {
            if (strtolower($log['address'] ?? '') !== $this->contract) {
                continue;
            }
            if ($ev = $this->decodeLog($log)) {
                $events[] = $ev;
            }
        }

        return $events;
    }

    /** Ambil & decode event dalam rentang blok. */
    public function logs(int $from, int $to): array
    {
        $sig = self::signatures();
        $logs = $this->rpc('eth_getLogs', [[
            'address' => $this->contract,
            'fromBlock' => '0x'.dechex($from),
            'toBlock' => '0x'.dechex($to),
            'topics' => [[self::topic($sig['product']), self::topic($sig['batch']), self::topic($sig['tx'])]],
        ]]) ?? [];

        $events = array_values(array_filter(array_map(fn ($l) => $this->decodeLog($l), $logs)));
        usort($events, fn ($a, $b) => [$a['blockNumber'], $a['logIndex']] <=> [$b['blockNumber'], $b['logIndex']]);

        return $events;
    }

    public function decodeLog(array $log): ?array
    {
        $sig = self::signatures();
        $topics = $log['topics'] ?? [];
        $t0 = strtolower($topics[0] ?? '');
        $data = preg_replace('/^0x/', '', $log['data'] ?? '0x');
        $base = [
            'txHash' => $log['transactionHash'] ?? null,
            'blockNumber' => isset($log['blockNumber']) ? (int) hexdec($log['blockNumber']) : null,
            'logIndex' => isset($log['logIndex']) ? (int) hexdec($log['logIndex']) : 0,
        ];

        if ($t0 === self::topic($sig['product'])) {
            return $base + [
                'event' => 'ProductRegistered',
                'productId' => $this->hexToInt($topics[1]),
                'actor' => $this->topicAddress($topics[2]),
                'timestamp' => $this->hexToInt(substr($data, 0, 64)),
            ];
        }

        if ($t0 === self::topic($sig['batch'])) {
            return $base + [
                'event' => 'BatchRegistered',
                'batchId' => $this->hexToInt($topics[1]),
                'productId' => $this->hexToInt($topics[2]),
                'actor' => $this->topicAddress($topics[3]),
                'initialStock' => $this->hexToInt(substr($data, 0, 64)),
                'timestamp' => $this->hexToInt(substr($data, 64, 64)),
            ];
        }

        if ($t0 === self::topic($sig['tx'])) {
            $word = fn (int $i) => substr($data, $i * 64, 64);
            $txType = $this->hexToInt($word(1));
            $offset = $this->hexToInt($word(5)) * 2;
            $len = $this->hexToInt(substr($data, $offset, 64));
            $reason = $len > 0 ? (string) hex2bin(substr($data, $offset + 64, $len * 2)) : '';

            return $base + [
                'event' => 'StockTransaction',
                'transactionId' => $this->hexToInt($topics[1]),
                'batchId' => $this->hexToInt($topics[2]),
                'actor' => $this->topicAddress($topics[3]),
                'productId' => $this->hexToInt($word(0)),
                'txType' => $txType,
                'type' => StockTransaction::CHAIN_TYPES[$txType] ?? null,
                'amount' => $this->hexToInt($word(2)),
                'balanceAfter' => $this->hexToInt($word(3)),
                'timestamp' => $this->hexToInt($word(4)),
                'reason' => $reason,
            ];
        }

        return null;
    }

    // ------------------------------------------------------------------ util

    private function padAddress(string $addr): string
    {
        return str_pad(strtolower(preg_replace('/^0x/i', '', $addr)), 64, '0', STR_PAD_LEFT);
    }

    private function topicAddress(string $topic): string
    {
        return '0x'.strtolower(substr(preg_replace('/^0x/', '', $topic), -40));
    }

    private function hexToInt(string $hex): int
    {
        $hex = ltrim(preg_replace('/^0x/i', '', $hex), '0');
        if ($hex === '') {
            return 0;
        }
        if (strlen($hex) > 15) {
            throw new ChainException('Nilai on-chain terlalu besar untuk diproses.');
        }

        return (int) hexdec($hex);
    }
}
