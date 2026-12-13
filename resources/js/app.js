import './uploads';
import './artwork';

document.addEventListener('click', (event) => {
    if (event.target.closest('[data-cookie-settings]')) {
        const banner = document.querySelector('[data-cookie-banner]');
        banner?.removeAttribute('hidden');
        banner?.querySelector('details')?.setAttribute('open', '');
        banner?.querySelector('input:not([disabled]), button')?.focus();
    }

    const opener = event.target.closest('[data-drawer-open]');
    const closer = event.target.closest('[data-drawer-close]');

    if (opener) {
        const drawer = document.getElementById(opener.dataset.drawerOpen);
        drawer?.classList.add('is-open');
        drawer?.querySelector('a, button')?.focus();
    }

    if (closer) {
        closer.closest('.hm-drawer')?.classList.remove('is-open');
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        document.querySelectorAll('.hm-drawer.is-open').forEach((drawer) => drawer.classList.remove('is-open'));
    }
});

document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();

        return;
    }

    const button = event.target.querySelector('button[type="submit"][data-loading-text]');

    if (button && !button.disabled) {
        button.setAttribute('aria-busy', 'true');
        button.classList.add('is-loading');
        button.querySelector('span:last-child')?.replaceChildren(button.dataset.loadingText);
    }
});

// Para çekme formu: tahmini Wise ücreti ve gönderilecek tutar (yalnızca gösterim;
// asıl hesap sunucuda yapılır). Kuruş cinsinden tam sayıyla hesaplanır.
const toCents = (value) => {
    const text = String(value ?? '').trim().replace(/\s|\$/g, '');
    const normalized = text.includes(',') ? text.replace(/\./g, '').replace(',', '.') : text;

    if (!/^\d+(\.\d{1,2})?$/.test(normalized)) {
        return null;
    }

    const [whole, fraction = ''] = normalized.split('.');

    return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
};

const formatUsd = (cents) => {
    const sign = cents < 0 ? '−' : '';
    const abs = Math.abs(cents);
    const whole = String(Math.floor(abs / 100)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `${sign}$${whole},${String(abs % 100).padStart(2, '0')}`;
};

document.addEventListener('input', (event) => {
    const input = event.target.closest('[data-fee-input]');
    const form = input?.closest('[data-fee-estimate]');

    if (!form) {
        return;
    }

    const amount = toCents(input.value);
    const fixed = toCents(form.dataset.feeFixed) ?? 0;
    const pct = Number(form.dataset.feePct || 0);
    const withholdingPct = Number(form.dataset.withholdingPct || 0);
    const feeOutput = form.querySelector('[data-fee-output]');
    const withholdingOutput = form.querySelector('[data-withholding-output]');
    const netOutput = form.querySelector('[data-net-output]');

    if (amount === null || amount === 0) {
        feeOutput.textContent = '—';
        netOutput.textContent = '—';

        if (withholdingOutput) {
            withholdingOutput.textContent = '—';
        }

        return;
    }

    const fee = fixed + Math.round((amount * pct) / 100);
    const withheld = Math.round((amount * withholdingPct) / 100);
    feeOutput.textContent = formatUsd(fee);

    if (withholdingOutput) {
        withholdingOutput.textContent = formatUsd(withheld);
    }

    netOutput.textContent = formatUsd(Math.max(amount - fee - withheld, 0));
});

const revealTargets = document.querySelectorAll('[data-reveal]');

if (revealTargets.length && 'IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('hm-reveal-ready');

    const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-revealed');
                observer.unobserve(entry.target);
            }
        });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });

    revealTargets.forEach((target) => observer.observe(target));
}

document.addEventListener('click', (event) => {
    const themeButton = event.target.closest('[data-theme-set]');

    if (themeButton) {
        const theme = themeButton.dataset.themeSet === 'light' ? 'light' : 'dark';
        document.documentElement.dataset.theme = theme;
        document.cookie = `hm_theme=${theme}; path=/; max-age=31536000; SameSite=Lax`;
        document.querySelectorAll('[data-theme-set]').forEach((button) => {
            button.setAttribute('aria-pressed', String(button.dataset.themeSet === theme));
        });
    }

    const copyButton = event.target.closest('[data-copy]');

    if (copyButton && navigator.clipboard) {
        navigator.clipboard.writeText(copyButton.dataset.copy).then(() => {
            const done = copyButton.querySelector('[data-copy-done]');
            done?.removeAttribute('hidden');
            setTimeout(() => done?.setAttribute('hidden', ''), 1800);
        }).catch(() => {});
    }
});

// Ana sayfa: Hova'nın Spotify hesabında o an çalan parça. Sekme görünürken 30 saniyede bir yenilenir.
const nowPlaying = document.querySelector('[data-now-playing]');

if (nowPlaying) {
    const art = nowPlaying.querySelector('[data-now-art]');
    const title = nowPlaying.querySelector('[data-now-title]');
    const label = nowPlaying.querySelector('[data-now-label]');
    const defaultLabel = label.textContent;

    const refresh = async () => {
        if (document.hidden) {
            return;
        }

        try {
            const response = await fetch(nowPlaying.dataset.nowPlaying, { headers: { Accept: 'application/json' } });
            const { playing } = await response.json();

            if (!playing) {
                nowPlaying.hidden = true;

                return;
            }

            title.textContent = playing.artists ? `${playing.name} — ${playing.artists}` : playing.name;
            label.textContent = playing.hova ? label.dataset.hova : defaultLabel;
            nowPlaying.href = playing.page || playing.url;
            nowPlaying.target = playing.page ? '_self' : '_blank';
            art.hidden = !playing.image;

            if (playing.image) {
                art.src = playing.image;
            }

            nowPlaying.hidden = false;
        } catch {
            nowPlaying.hidden = true;
        }
    };

    refresh();
    setInterval(refresh, 30000);
    document.addEventListener('visibilitychange', refresh);
}
