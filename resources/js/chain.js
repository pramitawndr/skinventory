/**
 * Integrasi MetaMask <-> smart contract SkincareInventory.
 * Sengaja tidak menyentuh DOM / window di level modul, agar dapat diuji di Node.
 */
import { BrowserProvider, Contract } from 'ethers';

const ERRORS = {
    NotAuthorized: 'Wallet ini belum terdaftar sebagai penandatangan di smart contract. Minta Admin menekan "Daftarkan" di Manajemen Pengguna.',
    InsufficientStock: 'Stok di blockchain tidak mencukupi untuk transaksi ini.',
    ProductNotFound: 'Produk belum terdaftar di blockchain.',
    BatchNotFound: 'Batch belum terdaftar di blockchain.',
    ProductAlreadyRegistered: 'Produk sudah terdaftar di blockchain.',
    BatchAlreadyRegistered: 'Batch sudah terdaftar di blockchain.',
    ZeroAmount: 'Jumlah harus lebih dari 0.',
    ReasonRequired: 'Alasan penyesuaian wajib diisi.',
    ReasonTooLong: 'Alasan penyesuaian terlalu panjang (maks. 200 karakter).',
    RoleAlreadyGranted: 'Wallet ini sudah terdaftar di kontrak.',
    InvalidAddress: 'Alamat wallet tidak valid.',
    InvalidId: 'ID produk/batch tidak valid.',
    RoleNotGranted: 'Wallet ini belum terdaftar di kontrak.',
    CannotRemoveLastAuditor: 'Auditor terakhir tidak dapat dihapus dari kontrak.',
};

/** Ethers tidak selalu men-decode custom error pada jalur estimateGas, jadi dibaca sendiri dari ABI. */
function revertName(iface, e) {
    const cands = [e?.data, e?.error?.data, e?.info?.error?.data, e?.info?.error?.data?.data, e?.data?.data, e?.data?.originalError?.data];
    const data = cands.find((d) => typeof d === 'string' && /^0x[0-9a-fA-F]{8,}$/.test(d));
    if (!data) return null;
    try { return iface.parseError(data)?.name ?? null; } catch { return null; }
}

export function friendlyError(e) {
    if (!e) return 'Terjadi kesalahan tidak dikenal.';
    if (e.code === 'ACTION_REJECTED' || e.code === 4001) return 'Transaksi dibatalkan di MetaMask.';
    if (e.code === -32002) return 'MetaMask sedang menunggu tindakan Anda. Buka ekstensi MetaMask.';
    const name = e.revert?.name || e.info?.error?.data?.errorName;
    if (name && ERRORS[name]) return ERRORS[name];
    if (e.code === 'INSUFFICIENT_FUNDS') return 'Saldo gas (ETH) wallet tidak cukup.';
    return e.shortMessage || e.message || String(e);
}

const toHex = (str) => '0x' + Array.from(new TextEncoder().encode(str)).map((b) => b.toString(16).padStart(2, '0')).join('');

export function createChain({ ethereum, config, abi, csrf = '', fetchFn = globalThis.fetch?.bind(globalThis) }) {
    const wantChain = '0x' + Number(config.network.chainId).toString(16);

    const need = () => {
        if (!ethereum) throw new Error('MetaMask tidak terdeteksi. Pasang ekstensi MetaMask lalu muat ulang halaman.');
        return ethereum;
    };

    async function post(url, body) {
        const res = await fetchFn(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(body),
            credentials: 'same-origin',
        });
        let json = {};
        try { json = await res.json(); } catch { /* respons bukan JSON */ }
        if (!res.ok) throw new Error(json.message || `Permintaan gagal (HTTP ${res.status}).`);
        return json;
    }

    const api = {
        hasWallet: () => Boolean(ethereum),

        async accounts() {
            return ethereum ? await ethereum.request({ method: 'eth_accounts' }) : [];
        },

        async connect() {
            const [addr] = await need().request({ method: 'eth_requestAccounts' });
            return addr;
        },

        async onCorrectNetwork() {
            const id = await need().request({ method: 'eth_chainId' });
            return id.toLowerCase() === wantChain;
        },

        async ensureNetwork() {
            if (await api.onCorrectNetwork()) return;
            const n = config.network;
            try {
                await need().request({ method: 'wallet_switchEthereumChain', params: [{ chainId: wantChain }] });
            } catch (e) {
                const unknown = e.code === 4902 || e?.data?.originalError?.code === 4902;
                if (!unknown) throw e;
                await need().request({
                    method: 'wallet_addEthereumChain',
                    params: [{
                        chainId: wantChain, chainName: n.name, rpcUrls: [n.rpcUrl],
                        nativeCurrency: { name: n.currency, symbol: n.currency, decimals: 18 },
                        ...(n.explorer ? { blockExplorerUrls: [n.explorer] } : {}),
                    }],
                });
            }
            if (!(await api.onCorrectNetwork())) throw new Error(`Ganti jaringan MetaMask ke ${n.name} (chain ID ${n.chainId}).`);
        },

        /** Login dengan wallet: minta pesan, tanda tangani (personal_sign), kirim ke server. */
        async signIn(urls) {
            const address = await api.connect();
            const { message } = await post(urls.nonce, { address });
            const signature = await need().request({ method: 'personal_sign', params: [toHex(message), address] });
            return { address, ...(await post(urls.verify, { address, signature })) };
        },

        async contract() {
            const provider = new BrowserProvider(need());
            const signer = await provider.getSigner();
            return { signer, contract: new Contract(config.contract, abi, signer) };
        },

        /** Menjalankan satu langkah: kirim tx -> tunggu blok -> minta server memverifikasi receipt. */
        async runStep(step, onPhase = () => {}) {
            await api.ensureNetwork();
            const { signer, contract } = await api.contract();
            const account = (await signer.getAddress()).toLowerCase();

            if (config.wallet && config.wallet.toLowerCase() !== account) {
                throw new Error(`Akun MetaMask aktif (${account.slice(0, 8)}…) berbeda dengan wallet akun Anda (${config.wallet.slice(0, 8)}…). Ganti akun di MetaMask.`);
            }
            if (step.action !== 'addAuditor' && !(await contract.isAuditor(account))) {
                throw Object.assign(new Error(ERRORS.NotAuthorized), { handled: true });
            }

            onPhase('sign');
            let tx;
            try {
                tx = await contract[step.action](...step.args);
            } catch (e) {
                const name = revertName(contract.interface, e);
                if (name) e.revert = { name };
                throw e;
            }
            onPhase('mine', tx.hash);
            const receipt = await tx.wait();
            onPhase('verify', receipt.hash);
            const res = await post(config.urls.confirm, { tx_hash: receipt.hash, kind: step.kind, id: step.id });

            return { txHash: receipt.hash, message: res.message };
        },
    };

    return api;
}
