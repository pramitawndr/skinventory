import abi from './abi.json';
import { createChain, friendlyError } from './chain';

const cfgEl = document.getElementById('skin-config');
const config = cfgEl ? JSON.parse(cfgEl.textContent) : null;
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const live = config?.mode === 'live';
const chain = live ? createChain({ ethereum: window.ethereum, config, abi, csrf }) : null;

/* ---------------------------------------------------------------- UI umum */
const $ = (s, r = document) => r.querySelector(s);

const sidebar = $('#sidebar');
const overlay = $('#sidebar-overlay');
const toggleSidebar = (open) => {
    sidebar?.classList.toggle('-translate-x-full', !open);
    overlay?.classList.toggle('hidden', !open);
};
document.addEventListener('click', (e) => {
    if (e.target.closest('[data-sidebar-open]')) toggleSidebar(true);
    if (e.target.closest('[data-sidebar-close]')) toggleSidebar(false);

    const copy = e.target.closest('[data-copy]');
    if (copy) {
        navigator.clipboard?.writeText(copy.dataset.copy);
        copy.classList.add('text-ok');
        setTimeout(() => copy.classList.remove('text-ok'), 900);
    }
});

/* ---------------------------------------------------------------- toast transaksi */
const toast = {
    el: $('#chain-toast'),
    show(title, body, tone = 'info', retry = null) {
        if (!this.el) return;
        const icons = { info: '⏳', ok: '✓', err: '!' };
        $('#chain-toast-icon').textContent = icons[tone];
        $('#chain-toast-icon').className = 'mt-0.5 grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold ' +
            ({ info: 'bg-tint-2 text-navy-2', ok: 'bg-ok-bg text-ok', err: 'bg-bad-bg text-bad' })[tone];
        $('#chain-toast-title').textContent = title;
        $('#chain-toast-body').textContent = body ?? '';
        const btn = $('#chain-toast-retry');
        btn.classList.toggle('hidden', !retry);
        btn.onclick = retry;
        this.el.classList.remove('hidden');
    },
    hide() { this.el?.classList.add('hidden'); },
};
$('#chain-toast-close')?.addEventListener('click', () => toast.hide());

/* ---------------------------------------------------------------- menjalankan langkah transaksi */
async function runSteps(steps, from = 0) {
    if (!chain) return;
    for (let i = from; i < steps.length; i++) {
        const step = steps[i];
        const head = `Langkah ${i + 1} dari ${steps.length}`;
        try {
            await chain.runStep(step, (phase, hash) => {
                if (phase === 'sign') toast.show(`${head}: ${step.label}`, 'Buka MetaMask dan setujui transaksi.');
                if (phase === 'mine') toast.show(`${head}: menunggu blok`, `Tx ${hash.slice(0, 12)}… sedang diproses jaringan.`);
                if (phase === 'verify') toast.show(`${head}: memverifikasi`, 'Server memeriksa receipt langsung dari blockchain.');
            });
        } catch (e) {
            toast.show('Transaksi belum selesai', friendlyError(e), 'err', () => runSteps(steps, i));
            return;
        }
    }
    toast.show('Berhasil tercatat di blockchain', 'Memuat ulang data…', 'ok');
    setTimeout(() => location.reload(), 1200);
}

document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-chain]:not(#autochain)');
    if (!el) return;
    e.preventDefault();
    if (!live) return;
    runSteps(JSON.parse(el.dataset.chain).steps);
});

const auto = $('#autochain');
if (auto && live) {
    runSteps(JSON.parse(auto.dataset.chain).steps);
}

/* ---------------------------------------------------------------- status wallet & jaringan di header */
async function refreshHeader() {
    if (!live || !chain) return;
    const label = $('[data-wallet-label]');
    const pill = $('#net-pill');
    try {
        const [acc] = await chain.accounts();
        if (acc && label) label.textContent = acc.slice(0, 6) + '...' + acc.slice(-4);
        if (pill && chain.hasWallet()) {
            const ok = await chain.onCorrectNetwork();
            pill.dataset.state = ok ? 'ok' : 'wrong';
            $('[data-net-label]', pill).textContent = ok ? config.network.name : `Ganti ke ${config.network.name}`;
        }
    } catch { /* MetaMask belum siap: biarkan keadaan awal */ }
}
document.addEventListener('click', async (e) => {
    if (!e.target.closest('[data-wallet-connect]') || !chain) return;
    try { await chain.connect(); await chain.ensureNetwork(); } catch (err) { toast.show('Wallet', friendlyError(err), 'err'); }
    refreshHeader();
});
if (live && window.ethereum) {
    window.ethereum.on?.('accountsChanged', refreshHeader);
    window.ethereum.on?.('chainChanged', refreshHeader);
    refreshHeader();
}

/* ---------------------------------------------------------------- halaman login (MetaMask) */
const loginBtn = $('#wallet-login');
if (loginBtn) {
    const status = $('#wallet-status');
    const steps = [...document.querySelectorAll('[data-step]')];
    const setStep = (n) => steps.forEach((s) => {
        const on = Number(s.dataset.step) <= n;
        s.querySelector('span').className = 'grid size-6 place-items-center rounded-full text-xs font-bold ' + (on ? 'bg-navy-2 text-white' : 'bg-tint-2 text-slate');
    });
    const say = (txt, color = 'bg-gold') => { status.querySelector('span').textContent = txt; status.querySelector('i').className = `size-2 rounded-full ${color}`; };

    loginBtn.addEventListener('click', async () => {
        const signer = createChain({ ethereum: window.ethereum, config, abi, csrf });
        loginBtn.disabled = true;
        try {
            say('Menghubungkan wallet…'); setStep(1);
            const res = await signer.signIn(config.auth);
            say('Verifikasi role berhasil', 'bg-emerald-500'); setStep(3);
            location.href = res.redirect;
        } catch (e) {
            say(friendlyError(e), 'bg-bad'); setStep(1);
            loginBtn.disabled = false;
        }
    });
}
