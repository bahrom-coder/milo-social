'use strict';

/**
 * Subtext v9.0 To'lov, Donat va Jonli Efir Sovg'alari (Payme, Click, Hamyon & Live Gifts)
 */

const LIVE_GIFTS_DEFAULT = [
    { code: 'rose',   emoji: '🌹', name: 'Atirgul', coins: 5,   uzs: 500,   gif_url: 'assets/gifts/rose.gif' },
    { code: 'coffee', emoji: '☕', name: 'Qahva',   coins: 15,  uzs: 1500,  gif_url: 'assets/gifts/coffee.gif' },
    { code: 'fire',   emoji: '🔥', name: 'Olov',    coins: 50,  uzs: 5000,  gif_url: 'assets/gifts/fire.gif' },
    { code: 'rocket', emoji: '🚀', name: 'Raketa',  coins: 150, uzs: 15000, gif_url: 'assets/gifts/rocket.gif' },
    { code: 'crown',  emoji: '👑', name: 'Toj',     coins: 500, uzs: 50000, gif_url: 'assets/gifts/crown.gif' },
];

const DONATE_GIFTS_DEFAULT = [
    { code: 'rose',     emoji: '🌹', name: 'Atirgul', uzs: 1000,   gif_url: 'assets/gifts/rose.gif',     accent: '#f43f5e' },
    { code: 'coffee',   emoji: '☕', name: 'Qahva',   uzs: 3000,   gif_url: 'assets/gifts/coffee.gif',   accent: '#f59e0b' },
    { code: 'heart',    emoji: '💖', name: 'Mehr',    uzs: 5000,   gif_url: 'assets/gifts/heart.gif',    accent: '#ec4899' },
    { code: 'fire',     emoji: '🔥', name: 'Olov',    uzs: 10000,  gif_url: 'assets/gifts/fire.gif',     accent: '#f97316' },
    { code: 'confetti', emoji: '🎉', name: 'Tabrik',  uzs: 15000,  gif_url: 'assets/gifts/confetti.gif', accent: '#8b5cf6' },
    { code: 'rocket',   emoji: '🚀', name: 'Raketa',  uzs: 25000,  gif_url: 'assets/gifts/rocket.gif',   accent: '#2563eb' },
    { code: 'trophy',   emoji: '🏆', name: 'Kubok',   uzs: 50000,  gif_url: 'assets/gifts/trophy.gif',   accent: '#eab308' },
    { code: 'crown',    emoji: '👑', name: 'Toj',     uzs: 100000, gif_url: 'assets/gifts/crown.gif',    accent: '#d97706' },
];

const paymentsState = {
    walletUzs: 0,
    coins: 0,
    sandboxEnabled: true,
    giftCatalog: LIVE_GIFTS_DEFAULT,
    donateGifts: DONATE_GIFTS_DEFAULT,
    giftsSynced: false,
};

function safeGiftGifUrl(url, code) {
    const raw = String(url || '').trim();
    if (/^assets\/gifts\/[a-z0-9_-]+\.gif$/i.test(raw)) {
        return raw;
    }
    const cleanCode = String(code || '').trim().toLowerCase();
    if (/^[a-z0-9_-]+$/.test(cleanCode)) {
        return `assets/gifts/${cleanCode}.gif`;
    }
    return '';
}

function createGiftMediaEl(gift, className, fallbackEmoji = '🎁') {
    const gifUrl = safeGiftGifUrl(gift && (gift.gif_url || gift.gift_gif_url), gift && (gift.code || gift.gift_code));
    if (gifUrl) {
        const img = document.createElement('img');
        img.src = gifUrl;
        img.alt = (gift && (gift.emoji || gift.gift_emoji)) || fallbackEmoji;
        img.className = className;
        img.loading = 'lazy';
        img.onerror = () => {
            const fb = document.createElement('span');
            fb.className = 'live-gift-emoji';
            fb.textContent = (gift && (gift.emoji || gift.gift_emoji)) || fallbackEmoji;
            img.replaceWith(fb);
        };
        return img;
    }
    const sp = document.createElement('span');
    sp.className = 'live-gift-emoji';
    sp.textContent = (gift && (gift.emoji || gift.gift_emoji)) || fallbackEmoji;
    return sp;
}

function formatUzs(val) {
    return `${Number(val || 0).toLocaleString('uz-UZ')} so'm`;
}

function updateTopbarWalletDisplay(walletUzs, coins) {
    paymentsState.walletUzs = Number(walletUzs || 0);
    paymentsState.coins = Number(coins || 0);
    const btn = document.getElementById('walletNavBtn');
    if (btn) {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('class', 'ui-icon ui-icon-xs');
        svg.setAttribute('aria-hidden', 'true');
        const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        rect.setAttribute('x', '2');
        rect.setAttribute('y', '5');
        rect.setAttribute('width', '20');
        rect.setAttribute('height', '14');
        rect.setAttribute('rx', '2');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'M16 12h4');
        svg.append(rect, path);

        const txt = document.createElement('span');
        txt.textContent = `${Number(walletUzs || 0).toLocaleString('uz-UZ')} so'm`;

        btn.replaceChildren(svg, txt);
        btn.title = `Hamyon: ${formatUzs(walletUzs)} • ${paymentsState.coins} Tanga`;
    }
    const liveBal = document.getElementById('liveGiftBalanceText');
    if (liveBal) {
        liveBal.textContent = `${formatUzs(paymentsState.walletUzs)} • ${paymentsState.coins} Tanga`;
    }
}

async function initPaymentsTopbar(meUser) {
    if (meUser) {
        updateTopbarWalletDisplay(meUser.wallet_balance_uzs || 0, meUser.coins_balance || 0);
    }
    const btn = document.getElementById('walletNavBtn');
    if (btn && !btn.dataset.bound) {
        btn.dataset.bound = '1';
        btn.addEventListener('click', () => openWalletModal());
    }
    const profWalletBtn = document.getElementById('profileWalletBtn');
    if (profWalletBtn && !profWalletBtn.dataset.bound) {
        profWalletBtn.dataset.bound = '1';
        profWalletBtn.addEventListener('click', () => openWalletModal());
    }
}

function ensurePaymentsModal() {
    let modal = document.getElementById('paymentsV9Modal');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'paymentsV9Modal';
    modal.className = 'modal-backdrop hidden';

    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.width = 'min(500px, 100%)';

    const head = document.createElement('div');
    head.className = 'dropdown-header';
    const title = document.createElement('strong');
    title.id = 'paymentsV9ModalTitle';
    title.textContent = 'Hamyon';
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-ghost btn-xs';
    closeBtn.textContent = '×';
    closeBtn.onclick = () => modal.classList.add('hidden');
    head.append(title, closeBtn);

    const body = document.createElement('div');
    body.id = 'paymentsV9ModalBody';
    body.className = 'admin-list';

    box.append(head, body);
    modal.appendChild(box);
    modal.addEventListener('click', (e) => {
        if (e.target === modal) modal.classList.add('hidden');
    });
    document.body.appendChild(modal);
    return modal;
}

function renderGatewayCheckoutStep(body, orderData, onConfirmed) {
    const tx = orderData.transaction;
    const isPayme = tx.provider === 'payme';

    body.textContent = '';

    const card = document.createElement('div');
    card.className = `pay-gateway-card ${isPayme ? 'payme-theme' : 'click-theme'}`;

    const brand = document.createElement('div');
    brand.className = 'pay-gateway-brand';
    brand.textContent = isPayme ? 'Payme Checkout' : 'CLICK Evolution';

    const amt = document.createElement('div');
    amt.className = 'pay-gateway-amount';
    amt.textContent = formatUzs(tx.amount_uzs);

    const meta = document.createElement('div');
    meta.className = 'muted';
    meta.style.fontSize = '0.82rem';
    meta.textContent = `Buyurtma: ${tx.order_code} • Maqsad: ${tx.purpose === 'post_donate' ? 'Postga Donat' : 'Hamyon to\'ldirish'}`;

    card.append(brand, amt, meta);
    body.appendChild(card);

    if (orderData.checkout_url) {
        const extLink = document.createElement('a');
        extLink.href = orderData.checkout_url;
        extLink.target = '_blank';
        extLink.rel = 'noopener noreferrer';
        extLink.className = 'btn btn-primary btn-block';
        extLink.textContent = isPayme ? 'Payme sahifasida to\'lash →' : 'CLICK sahifasida to\'lash →';
        body.appendChild(extLink);
    }

    if (orderData.sandbox_mode) {
        const note = document.createElement('p');
        note.className = 'muted';
        note.style.fontSize = '0.8rem';
        note.style.margin = '4px 0';
        note.textContent = orderData.checkout_url
            ? 'Test rejimi: mahalliy tasdiqlash tugmasidan ham foydalanishingiz mumkin:'
            : `Local Sandbox (${isPayme ? 'Payme' : 'Click'} test kassasi): real kalitlar .env/config.php ga qo'yilmaganligi sabab test tasdiqlash yoqilgan.`;

        const confirmBtn = document.createElement('button');
        confirmBtn.type = 'button';
        confirmBtn.className = `btn btn-block ${isPayme ? 'btn-payme' : 'btn-click'}`;
        confirmBtn.textContent = `${isPayme ? 'Payme' : 'CLICK'} Test To'lovini Tasdiqlash`;
        confirmBtn.onclick = async () => {
            confirmBtn.disabled = true;
            try {
                const res = await apiFetch('payments.php?action=confirm_sandbox', {
                    method: 'POST',
                    body: JSON.stringify({ order_code: tx.order_code }),
                });
                updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
                if (typeof showToast === 'function') showToast(res.message);
                if (typeof onConfirmed === 'function') onConfirmed(res);
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message);
                confirmBtn.disabled = false;
            }
        };
        body.append(note, confirmBtn);
    }
}

async function openWalletModal(onSuccess = null) {
    const modal = ensurePaymentsModal();
    const title = document.getElementById('paymentsV9ModalTitle');
    const body = document.getElementById('paymentsV9ModalBody');
    title.textContent = `${localStorage.getItem('social_mvp_app_name') || 'Milo'} Hamyon (Payme & Click)`;
    if (typeof createSkeletonRows === 'function') {
        body.replaceChildren(createSkeletonRows(2));
    } else {
        body.textContent = '';
    }
    modal.classList.remove('hidden');

    try {
        const res = await apiFetch('payments.php?action=wallet');
        updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
        paymentsState.sandboxEnabled = Boolean(res.providers?.sandbox_enabled);
        if (Array.isArray(res.gift_catalog)) paymentsState.giftCatalog = res.gift_catalog;
        if (Array.isArray(res.donate_gifts)) {
            paymentsState.donateGifts = res.donate_gifts;
            paymentsState.giftsSynced = true;
        }

        body.textContent = '';

        const balGrid = document.createElement('div');
        balGrid.className = 'wallet-summary-grid';
        const makeStat = (lbl, val) => {
            const d = document.createElement('div');
            d.className = 'admin-stat-box';
            const s = document.createElement('strong');
            s.style.display = 'block';
            s.style.fontSize = '1.08rem';
            s.textContent = val;
            const m = document.createElement('small');
            m.className = 'muted';
            m.textContent = lbl;
            d.append(s, m);
            return d;
        };
        balGrid.append(
            makeStat('Hamyon balansi', formatUzs(res.wallet_balance_uzs)),
            makeStat('Jonli efir tangalari', `${res.coins_balance} Tanga`),
            makeStat('Sovg\'alardan daromad', formatUzs(res.gifts_earned_uzs || 0)),
        );
        body.appendChild(balGrid);

        if (typeof window.openCoinShopModal === 'function') {
            const shopCta = document.createElement('button');
            shopCta.type = 'button';
            shopCta.className = 'btn btn-secondary btn-sm';
            shopCta.style.width = '100%';
            shopCta.style.marginBottom = '12px';
            shopCta.textContent = '🪙 Tanga do\'koni va Kunlik Omad Barabani →';
            shopCta.onclick = () => {
                modal.classList.add('hidden');
                window.openCoinShopModal();
            };
            body.appendChild(shopCta);
        }

        const donationsOn = typeof window.isFeatureOn === 'function' ? window.isFeatureOn('donations_enabled') : true;
        const payoutsOn = typeof window.isFeatureOn === 'function' ? window.isFeatureOn('payouts_enabled') : true;

        // Top-up section
        const topCard = document.createElement('div');
        topCard.className = 'verify-box';
        const topLbl = document.createElement('strong');
        topLbl.className = 'builder-title';
        topLbl.textContent = 'Payme yoki Click orqali hisob to\'ldirish';

        const chips = document.createElement('div');
        chips.className = 'trending-tags-row';
        const amtInput = document.createElement('input');
        amtInput.type = 'number';
        amtInput.min = '1000';
        amtInput.max = '5000000';
        amtInput.step = '1000';
        amtInput.value = '10000';
        amtInput.placeholder = 'Summa (so\'m)';
        amtInput.style.padding = '8px 12px';
        amtInput.style.borderRadius = '10px';
        amtInput.style.border = '1px solid var(--border-strong)';
        amtInput.style.background = 'var(--surface)';
        amtInput.style.color = 'var(--text)';

        [5000, 10000, 25000, 50000, 100000].forEach((val) => {
            const c = document.createElement('button');
            c.type = 'button';
            c.className = 'discover-tag-chip';
            c.textContent = formatUzs(val);
            c.onclick = () => { amtInput.value = String(val); };
            chips.appendChild(c);
        });

        const payBtns = document.createElement('div');
        payBtns.className = 'schedule-row';
        ['payme', 'click'].forEach((prov) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.style.flex = '1';
            b.className = `btn btn-sm ${prov === 'payme' ? 'btn-payme' : 'btn-click'}`;
            b.textContent = prov === 'payme' ? 'Payme bilan to\'ldirish' : 'CLICK bilan to\'ldirish';
            b.onclick = async () => {
                const amount = Number(amtInput.value || 0);
                if (amount < 1000) {
                    if (typeof showToast === 'function') showToast('Minimal summa 1 000 so\'m');
                    return;
                }
                b.disabled = true;
                try {
                    const order = await apiFetch('payments.php?action=create_order', {
                        method: 'POST',
                        body: JSON.stringify({
                            provider: prov,
                            purpose: 'wallet_topup',
                            amount_uzs: amount,
                            return_url: window.location.href,
                        }),
                    });
                    renderGatewayCheckoutStep(body, order, (doneRes) => {
                        if (typeof onSuccess === 'function') onSuccess(doneRes);
                        openWalletModal(onSuccess);
                    });
                } catch (err) {
                    if (typeof showToast === 'function') showToast(err.message);
                    b.disabled = false;
                }
            };
            payBtns.appendChild(b);
        });

        topCard.append(topLbl, chips, amtInput, payBtns);
        if (donationsOn) {
            body.appendChild(topCard);
        }

        // Buy Coins for Live Gifts
        const coinBox = document.createElement('div');
        coinBox.className = 'verify-box';
        const cTitle = document.createElement('strong');
        cTitle.className = 'builder-title';
        cTitle.textContent = `Jonli efir tangasi olish (1 Tanga = ${res.coin_price_uzs || 100} so'm)`;
        const cRow = document.createElement('div');
        cRow.className = 'trending-tags-row';
        [20, 50, 150, 500].forEach((cnt) => {
            const cb = document.createElement('button');
            cb.type = 'button';
            cb.className = 'btn btn-secondary btn-xs';
            cb.textContent = `+${cnt} Tanga (${formatUzs(cnt * (res.coin_price_uzs || 100))})`;
            cb.onclick = async () => {
                cb.disabled = true;
                try {
                    const r = await apiFetch('payments.php?action=buy_coins', {
                        method: 'POST',
                        body: JSON.stringify({ coins: cnt }),
                    });
                    updateTopbarWalletDisplay(r.wallet_balance_uzs, r.coins_balance);
                    if (typeof showToast === 'function') showToast(r.message);
                    if (typeof onSuccess === 'function') onSuccess(r);
                    openWalletModal(onSuccess);
                } catch (err) {
                    if (typeof showToast === 'function') showToast(err.message);
                    cb.disabled = false;
                }
            };
            cRow.appendChild(cb);
        });
        coinBox.append(cTitle, cRow);
        if (donationsOn) {
            body.appendChild(coinBox);
        }

        // Redeem Promo Code
        const promoBox = document.createElement('div');
        promoBox.className = 'verify-box';
        const pTitle = document.createElement('strong');
        pTitle.className = 'builder-title';
        pTitle.textContent = 'Promo kod faollashtirish';
        const pRow = document.createElement('div');
        pRow.className = 'input-action-row';
        const pInp = document.createElement('input');
        pInp.type = 'text';
        pInp.maxLength = 32;
        pInp.placeholder = 'Masalan: YANGIYIL2027';
        pInp.style.textTransform = 'uppercase';
        const pBtn = document.createElement('button');
        pBtn.type = 'button';
        pBtn.className = 'btn btn-primary btn-sm';
        pBtn.textContent = 'Faollashtirish';
        pBtn.onclick = async () => {
            const code = pInp.value.trim().toUpperCase();
            if (code.length < 3) {
                if (typeof showToast === 'function') showToast('Promo kodni kiriting');
                return;
            }
            pBtn.disabled = true;
            try {
                const r = await apiFetch('payments.php?action=redeem_promo', {
                    method: 'POST',
                    body: JSON.stringify({ code }),
                });
                updateTopbarWalletDisplay(r.wallet_balance_uzs, r.coins_balance);
                if (typeof showToast === 'function') showToast(r.message);
                if (typeof onSuccess === 'function') onSuccess(r);
                openWalletModal(onSuccess);
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message);
                pBtn.disabled = false;
            }
        };
        pRow.append(pInp, pBtn);
        promoBox.append(pTitle, pRow);
        if (donationsOn) {
            body.appendChild(promoBox);
        } else {
            const lockedDon = document.createElement('div');
            lockedDon.className = 'verify-box';
            const lockedMsg = document.createElement('p');
            lockedMsg.className = 'muted';
            lockedMsg.style.margin = '0';
            lockedMsg.textContent = 'Hisob to\'ldirish, tanga xaridi va promo kodlar administrator tomonidan vaqtincha o\'chirilgan.';
            lockedDon.appendChild(lockedMsg);
            body.appendChild(lockedDon);
        }

        // P2P Wallet Transfer (So'm / Tanga)
        const p2pBox = document.createElement('div');
        p2pBox.className = 'verify-box';
        const p2pTitle = document.createElement('strong');
        p2pTitle.className = 'builder-title';
        p2pTitle.textContent = '💸 Do\'stga pul yoki tanga o\'tkazish (P2P)';
        const p2pForm = document.createElement('form');
        p2pForm.style.display = 'grid';
        p2pForm.style.gap = '8px';

        const p2pRow = document.createElement('div');
        p2pRow.className = 'schedule-row';
        const p2pUser = document.createElement('input');
        p2pUser.type = 'text';
        p2pUser.maxLength = 40;
        p2pUser.placeholder = '@username';
        p2pUser.required = true;
        const p2pCur = document.createElement('select');
        p2pCur.className = 'lang-select';
        p2pCur.innerHTML = '<option value="uzs">So\'m (UZS)</option><option value="coins">🪙 Tanga</option>';
        const p2pAmt = document.createElement('input');
        p2pAmt.type = 'number';
        p2pAmt.min = '1';
        p2pAmt.step = '1';
        p2pAmt.value = '5000';
        p2pAmt.placeholder = 'Miqdor';
        p2pAmt.required = true;
        p2pCur.onchange = () => {
            p2pAmt.value = p2pCur.value === 'coins' ? '10' : '5000';
        };
        [p2pUser, p2pAmt].forEach((inp) => {
            inp.style.flex = '1';
            inp.style.padding = '8px 12px';
            inp.style.borderRadius = '10px';
            inp.style.border = '1px solid var(--border-strong)';
            inp.style.background = 'var(--surface)';
            inp.style.color = 'var(--text)';
        });
        p2pRow.append(p2pUser, p2pCur, p2pAmt);

        const p2pNote = document.createElement('input');
        p2pNote.type = 'text';
        p2pNote.maxLength = 120;
        p2pNote.placeholder = 'Izoh (ixtiyoriy, masalan: Kofe uchun)';
        p2pNote.style.cssText = 'padding:8px 12px;border-radius:10px;border:1px solid var(--border-strong);background:var(--surface);color:var(--text);';

        const p2pBtn = document.createElement('button');
        p2pBtn.type = 'submit';
        p2pBtn.className = 'btn btn-primary btn-sm';
        p2pBtn.textContent = '💸 Hozir o\'tkazish';

        p2pForm.onsubmit = async (e) => {
            e.preventDefault();
            const recipientUsername = p2pUser.value.trim().replace(/^@/, '');
            const currency = p2pCur.value;
            const amount = Number(p2pAmt.value || 0);
            if (!recipientUsername || amount <= 0) {
                if (typeof showToast === 'function') showToast('Foydalanuvchi va miqdorni kiriting');
                return;
            }
            p2pBtn.disabled = true;
            try {
                const r = await apiFetch('payments.php?action=transfer', {
                    method: 'POST',
                    body: JSON.stringify({
                        recipient_username: recipientUsername,
                        currency,
                        amount,
                        note: p2pNote.value.trim(),
                    }),
                });
                updateTopbarWalletDisplay(r.wallet_balance_uzs, r.coins_balance);
                if (typeof showToast === 'function') showToast(r.message);
                if (typeof onSuccess === 'function') onSuccess(r);
                openWalletModal(onSuccess);
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message);
                p2pBtn.disabled = false;
            }
        };
        p2pForm.append(p2pRow, p2pNote, p2pBtn);
        p2pBox.append(p2pTitle, p2pForm);
        if (donationsOn) {
            body.appendChild(p2pBox);
        }

        // Pul yechib olish (Uzcard / Humo Payouts)
        const payoutBox = document.createElement('div');
        payoutBox.className = 'verify-box';
        const poTitle = document.createElement('strong');
        poTitle.className = 'builder-title';
        poTitle.textContent = 'Kartaga pul yechish (Uzcard / Humo)';

        const poForm = document.createElement('form');
        poForm.style.display = 'grid';
        poForm.style.gap = '8px';

        const poAmt = document.createElement('input');
        poAmt.type = 'number';
        poAmt.min = '10000';
        poAmt.max = '20000000';
        poAmt.step = '1000';
        poAmt.placeholder = 'Miqdor (min 10 000 so\'m)';
        poAmt.required = true;

        const poCard = document.createElement('input');
        poCard.type = 'text';
        poCard.maxLength = 19;
        poCard.placeholder = '16 xonali karta raqami (8600 ...)';
        poCard.required = true;

        const poHolder = document.createElement('input');
        poHolder.type = 'text';
        poHolder.maxLength = 80;
        poHolder.placeholder = 'Karta egasi (ISM FAMILIYA)';
        poHolder.required = true;

        [poAmt, poCard, poHolder].forEach((inp) => {
            inp.style.padding = '8px 12px';
            inp.style.borderRadius = '10px';
            inp.style.border = '1px solid var(--border-strong)';
            inp.style.background = 'var(--surface)';
            inp.style.color = 'var(--text)';
        });

        const poBtn = document.createElement('button');
        poBtn.type = 'submit';
        poBtn.className = 'btn btn-secondary btn-sm';
        poBtn.textContent = 'Pul yechishga so\'rov yuborish';

        const poList = document.createElement('div');
        poList.className = 'admin-list';

        const loadMyPayouts = async () => {
            try {
                const pr = await apiFetch('features.php?action=payouts');
                poList.textContent = '';
                (Array.isArray(pr.payouts) ? pr.payouts : []).slice(0, 5).forEach((item) => {
                    const row = document.createElement('div');
                    row.className = 'payout-card-row';
                    const left = document.createElement('div');
                    const t = document.createElement('strong');
                    t.style.fontSize = '0.84rem';
                    t.textContent = `${formatUzs(item.amount_uzs)} • ${item.card_number}`;
                    const sub = document.createElement('div');
                    sub.className = 'muted';
                    sub.style.fontSize = '0.74rem';
                    sub.textContent = `${item.card_holder}${item.admin_note ? ' • ' + item.admin_note : ''}`;
                    left.append(t, sub);
                    const st = document.createElement('span');
                    st.className = `status-pill ${item.status}`;
                    st.textContent = item.status === 'approved' ? 'Tasdiqlandi' : (item.status === 'rejected' ? 'Rad etildi' : 'Kutilmoqda');
                    row.append(left, st);
                    poList.appendChild(row);
                });
            } catch {
                // ignore optional list error
            }
        };

        poForm.onsubmit = async (ev) => {
            ev.preventDefault();
            poBtn.disabled = true;
            try {
                const r = await apiFetch('features.php?action=payouts', {
                    method: 'POST',
                    body: JSON.stringify({
                        amount_uzs: Number(poAmt.value || 0),
                        card_number: poCard.value.trim(),
                        card_holder: poHolder.value.trim(),
                    }),
                });
                updateTopbarWalletDisplay(r.wallet_balance_uzs, paymentsState.coins);
                poForm.reset();
                if (typeof showToast === 'function') showToast(r.message);
                await loadMyPayouts();
                if (typeof onSuccess === 'function') onSuccess(r);
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message);
            } finally {
                poBtn.disabled = false;
            }
        };

        poForm.append(poAmt, poCard, poHolder, poBtn);
        payoutBox.append(poTitle, poForm, poList);
        if (payoutsOn) {
            body.appendChild(payoutBox);
            loadMyPayouts();
        } else {
            const lockedPo = document.createElement('div');
            lockedPo.className = 'verify-box';
            const lockedPoMsg = document.createElement('p');
            lockedPoMsg.className = 'muted';
            lockedPoMsg.style.margin = '0';
            lockedPoMsg.textContent = 'Kartaga pul yechish (Payouts) administrator tomonidan vaqtincha o\'chirilgan.';
            lockedPo.appendChild(lockedPoMsg);
            body.appendChild(lockedPo);
        }

        // Recent P2P Transfers
        const trs = Array.isArray(res.transfers) ? res.transfers : [];
        if (trs.length > 0) {
            const trLbl = document.createElement('strong');
            trLbl.className = 'builder-title';
            trLbl.textContent = 'So\'nggi P2P o\'tkazmalar';
            body.appendChild(trLbl);
            trs.slice(0, 6).forEach((tr) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const left = document.createElement('span');
                left.style.fontSize = '0.82rem';
                const who = tr.is_outgoing ? `↗ @${tr.recipient_username}` : `↙ @${tr.sender_username}`;
                left.textContent = `${who}${tr.note ? ' • ' + tr.note : ''}`;
                const right = document.createElement('strong');
                right.style.fontSize = '0.84rem';
                const amtStr = tr.currency === 'coins' ? `${tr.amount} 🪙` : formatUzs(tr.amount);
                right.textContent = (tr.is_outgoing ? '-' : '+') + amtStr;
                right.style.color = tr.is_outgoing ? 'var(--danger, #e11d48)' : 'var(--success, #16a34a)';
                row.append(left, right);
                body.appendChild(row);
            });
        }

        // Recent Transactions
        const txs = Array.isArray(res.transactions) ? res.transactions : [];
        if (txs.length > 0) {
            const hLbl = document.createElement('strong');
            hLbl.className = 'builder-title';
            hLbl.textContent = 'So\'nggi amaliyotlar';
            body.appendChild(hLbl);
            txs.slice(0, 6).forEach((t) => {
                const r = document.createElement('div');
                r.className = 'admin-row';
                const left = document.createElement('span');
                left.style.fontSize = '0.82rem';
                left.textContent = `${t.provider.toUpperCase()} • ${t.purpose === 'post_donate' ? 'Post donat' : 'To\'ldirish'} (${t.status})`;
                const right = document.createElement('strong');
                right.style.fontSize = '0.84rem';
                right.textContent = formatUzs(t.amount_uzs);
                r.append(left, right);
                body.appendChild(r);
            });
        }
    } catch (err) {
        body.textContent = err.message;
    }
}

function triggerPostGiftBurst(gift, recipientUsername, amountUzs) {
    const old = document.getElementById('donateGiftBurstCard');
    if (old) old.remove();

    const card = document.createElement('div');
    card.id = 'donateGiftBurstCard';
    card.className = 'donate-gift-burst-card';

    const media = createGiftMediaEl(gift || { code: 'confetti', emoji: '💎', gif_url: 'assets/gifts/confetti.gif' }, 'donate-gift-burst-img', '💎');
    const title = document.createElement('strong');
    title.style.fontSize = '1rem';
    title.textContent = gift
        ? `${gift.emoji || '🎁'} ${gift.name} sovg'asi yuborildi!`
        : '💎 Donat muvaffaqiyatli yuborildi!';

    const sub = document.createElement('span');
    sub.className = 'muted';
    sub.style.fontSize = '0.84rem';
    sub.textContent = `@${recipientUsername} ga +${formatUzs(amountUzs)}`;

    card.append(media, title, sub);
    document.body.appendChild(card);
    setTimeout(() => {
        if (card.parentNode) card.remove();
    }, 2650);
}

function buildGiftBadgesRow(badges) {
    const row = document.createElement('div');
    row.className = 'donate-gift-badges-row';
    badges.forEach((b) => {
        const chip = document.createElement('span');
        chip.className = 'donate-gift-mini-chip';
        chip.title = `${b.emoji || '🎁'} ${b.name || b.code} (${b.count || 1}×)`;
        const media = createGiftMediaEl(b, 'donate-gift-mini-gif', '🎁');
        const txt = document.createElement('span');
        txt.textContent = `${b.name || b.emoji || b.code}${Number(b.count || 1) > 1 ? ` ×${b.count}` : ''}`;
        chip.append(media, txt);
        row.appendChild(chip);
    });
    return row;
}

function buildGoalProgressNode(goalTitle, goalCurrent, goalTarget, goalPercent) {
    const card = document.createElement('div');
    card.className = 'goal-progress-card';

    const head = document.createElement('div');
    head.className = 'goal-progress-head';
    const ttl = document.createElement('strong');
    ttl.style.display = 'inline-flex';
    ttl.style.alignItems = 'center';
    ttl.style.gap = '6px';
    if (typeof createUiIcon === 'function') ttl.appendChild(createUiIcon('target', 'ui-icon-xs'));
    ttl.appendChild(document.createTextNode(goalTitle || 'Maqsadli yig\'im'));

    const pctVal = Number(goalPercent || 0);
    const badge = document.createElement('span');
    badge.className = 'verified-pill';
    badge.textContent = Number(goalCurrent || 0) >= Number(goalTarget || 0)
        ? 'Bajarildi'
        : `${pctVal}%`;
    head.append(ttl, badge);

    const track = document.createElement('div');
    track.className = 'goal-progress-track';
    const fill = document.createElement('div');
    fill.className = 'goal-progress-fill';
    fill.style.width = `${Math.max(0, Math.min(100, pctVal))}%`;
    track.appendChild(fill);

    const meta = document.createElement('div');
    meta.className = 'muted goal-progress-meta';
    meta.textContent = `${formatUzs(goalCurrent || 0)} / ${formatUzs(goalTarget || 0)} to'plandi`;

    card.append(head, track, meta);
    return card;
}

function renderPostDonationSummary(container, post, summary) {
    const tot = Number((summary && summary.donations_total_uzs) ?? post.donations_total_uzs ?? 0);
    const cnt = Number((summary && summary.donations_count) ?? post.donations_count ?? 0);
    const donors = (summary && (summary.recent_donors || summary.donors)) || post.recent_donors || [];
    const badges = (summary && summary.gift_badges) || post.gift_badges || [];
    const goalTitle = (summary && summary.goal_title) ?? post.goal_title ?? null;
    const goalTarget = Number((summary && summary.goal_target_uzs) ?? post.goal_target_uzs ?? 0);
    const goalPercent = goalTarget > 0
        ? (tot >= goalTarget ? 100 : (tot > 0 ? Math.max(1, Math.min(99, Math.round((tot * 100) / goalTarget))) : 0))
        : 0;

    post.donations_total_uzs = tot;
    post.donations_count = cnt;
    post.recent_donors = donors;
    post.gift_badges = badges;
    post.goal_percent = goalPercent;

    container.textContent = '';
    if ((tot <= 0 || cnt <= 0) && goalTarget <= 0) {
        container.classList.add('hidden');
        return;
    }
    container.classList.remove('hidden');

    if (goalTarget > 0) {
        container.appendChild(buildGoalProgressNode(goalTitle, tot, goalTarget, goalPercent));
    }

    if (tot > 0 && cnt > 0) {
        const head = document.createElement('span');
        head.className = 'donate-summary-total';
        head.textContent = `${formatUzs(tot)} (${cnt} ta donat)`;
        container.appendChild(head);
    }

    if (Array.isArray(badges) && badges.length > 0) {
        container.appendChild(buildGiftBadgesRow(badges));
    }

    if (Array.isArray(donors) && donors.length > 0) {
        const listSpan = document.createElement('span');
        listSpan.className = 'muted';
        listSpan.style.fontSize = '0.78rem';
        listSpan.textContent = donors
            .slice(0, 3)
            .map((d) => `${d.gift_emoji ? `${d.gift_emoji} ` : ''}@${d.username}: ${Number(d.amount_uzs).toLocaleString('uz-UZ')}`)
            .join(' • ');
        container.appendChild(listSpan);
    }
}

async function openPostDonateModal(post, summaryContainer) {
    const modal = ensurePaymentsModal();
    const title = document.getElementById('paymentsV9ModalTitle');
    const body = document.getElementById('paymentsV9ModalBody');

    title.textContent = post.is_owner
        ? `@${post.username} postiga tushgan donatlar`
        : `@${post.username} ga Gift & Donat yuborish`;
    body.textContent = '';
    modal.classList.remove('hidden');

    if (typeof window.isFeatureOn === 'function' && !window.isFeatureOn('donations_enabled')) {
        const msg = document.createElement('p');
        msg.className = 'muted';
        msg.textContent = 'Donatlar va giftlar administrator tomonidan vaqtincha o\'chirilgan.';
        body.appendChild(msg);
        return;
    }

    if (post.is_owner) {
        try {
            const res = await apiFetch(`payments.php?action=post_donations&post_id=${post.id}`);
            if (Array.isArray(res.donate_gifts)) {
                paymentsState.donateGifts = res.donate_gifts;
                paymentsState.giftsSynced = true;
            }
            const donors = Array.isArray(res.donors) ? res.donors : [];
            const badges = Array.isArray(res.gift_badges) ? res.gift_badges : [];
            const totEl = document.createElement('strong');
            totEl.textContent = `Jami: ${formatUzs(res.donations_total_uzs || 0)} (${res.donations_count || 0} ta donat)`;
            body.appendChild(totEl);
            if (badges.length > 0) {
                body.appendChild(buildGiftBadgesRow(badges));
            }
            if (donors.length === 0) {
                const p = document.createElement('p');
                p.className = 'muted';
                p.textContent = 'Bu postga hali donat yuborilmagan.';
                body.appendChild(p);
            } else {
                donors.forEach((d) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const l = document.createElement('div');
                    l.style.display = 'flex';
                    l.style.alignItems = 'center';
                    l.style.gap = '9px';

                    if (d.gif_url || d.gift_code) {
                        l.appendChild(createGiftMediaEl(d, 'donate-donor-gift-img', d.gift_emoji || '🎁'));
                    }

                    const textWrap = document.createElement('div');
                    const u = document.createElement('strong');
                    const gLabel = d.gift_name ? ` • ${d.gift_emoji || ''} ${d.gift_name}` : '';
                    u.textContent = `@${d.username} (${String(d.provider || 'wallet').toUpperCase()})${gLabel}`;
                    textWrap.appendChild(u);
                    if (d.message) {
                        const msg = document.createElement('div');
                        msg.className = 'muted';
                        msg.style.fontSize = '0.8rem';
                        msg.textContent = `"${d.message}"`;
                        textWrap.appendChild(msg);
                    }
                    l.appendChild(textWrap);

                    const r = document.createElement('strong');
                    r.textContent = formatUzs(d.amount_uzs);
                    row.append(l, r);
                    body.appendChild(row);
                });
            }
        } catch (err) {
            body.textContent = err.message;
        }
        return;
    }

    if (!paymentsState.giftsSynced) {
        apiFetch('payments.php?action=donate_gifts')
            .then((r) => {
                if (Array.isArray(r.donate_gifts)) {
                    paymentsState.donateGifts = r.donate_gifts;
                    paymentsState.giftsSynced = true;
                }
            })
            .catch(() => {});
    }

    const catalog = (Array.isArray(paymentsState.donateGifts) && paymentsState.donateGifts.length > 0)
        ? paymentsState.donateGifts
        : DONATE_GIFTS_DEFAULT;
    let selectedGift = catalog.find((g) => g.code === 'heart') || catalog[0] || null;

    const topMetaRow = document.createElement('div');
    topMetaRow.className = 'donate-gift-section-head';

    const balPill = document.createElement('div');
    balPill.className = 'verified-pill';
    balPill.textContent = `Hamyoningiz: ${formatUzs(paymentsState.walletUzs)}`;

    const topupShortcut = document.createElement('button');
    topupShortcut.type = 'button';
    topupShortcut.className = 'btn btn-secondary btn-xs';
    topupShortcut.textContent = '+ Hamyonni to\'ldirish';
    topupShortcut.onclick = () => openWalletModal();
    topMetaRow.append(balPill, topupShortcut);

    if (Number(post.goal_target_uzs || 0) > 0) {
        const goalNode = buildGoalProgressNode(
            post.goal_title,
            post.donations_total_uzs || 0,
            post.goal_target_uzs,
            post.goal_percent || 0
        );
        body.appendChild(goalNode);
    }

    const previewBox = document.createElement('div');
    previewBox.className = 'donate-gift-preview';

    const amtInput = document.createElement('input');
    amtInput.type = 'number';
    amtInput.min = '500';
    amtInput.max = '5000000';
    amtInput.step = '500';
    amtInput.value = String(selectedGift ? selectedGift.uzs : 5000);
    amtInput.style.padding = '9px 12px';
    amtInput.style.borderRadius = '10px';
    amtInput.style.border = '1px solid var(--border-strong)';
    amtInput.style.background = 'var(--surface)';
    amtInput.style.color = 'var(--text)';

    const renderPreview = () => {
        previewBox.textContent = '';
        if (selectedGift) {
            previewBox.appendChild(createGiftMediaEl(selectedGift, 'donate-gift-preview-img', selectedGift.emoji));
            const info = document.createElement('div');
            const ttl = document.createElement('strong');
            ttl.style.display = 'block';
            ttl.style.fontSize = '0.96rem';
            ttl.textContent = `${selectedGift.emoji} ${selectedGift.name} GIF stiker`;
            const hint = document.createElement('small');
            hint.className = 'muted';
            hint.textContent = `Tavsiya etilgan donat: ${formatUzs(selectedGift.uzs)} (istalgan summani o'zgartirish mumkin)`;
            info.append(ttl, hint);
            previewBox.appendChild(info);
        } else {
            const gem = document.createElement('span');
            if (typeof createUiIcon === 'function') gem.appendChild(createUiIcon('donate', ''));
            const info = document.createElement('div');
            const ttl = document.createElement('strong');
            ttl.style.display = 'block';
            ttl.textContent = 'Erkin summa (stikersiz donat)';
            const hint = document.createElement('small');
            hint.className = 'muted';
            hint.textContent = 'Pastdan summa yozing yoki gift stikerlardan birini tanlang.';
            info.append(ttl, hint);
            previewBox.append(gem, info);
        }
    };

    const giftHeadRow = document.createElement('div');
    giftHeadRow.className = 'donate-gift-section-head';
    const giftLbl = document.createElement('strong');
    giftLbl.style.fontSize = '0.86rem';
    giftLbl.textContent = 'Gift Stiker / GIF tanlang';
    const clearGiftBtn = document.createElement('button');
    clearGiftBtn.type = 'button';
    clearGiftBtn.className = 'discover-tag-chip';
    clearGiftBtn.textContent = 'Stikersiz yuborish';
    giftHeadRow.append(giftLbl, clearGiftBtn);

    const giftGrid = document.createElement('div');
    giftGrid.className = 'donate-gift-grid';
    const giftCards = [];

    const syncGiftActiveState = () => {
        giftCards.forEach(({ card, gift }) => {
            card.classList.toggle('active', Boolean(selectedGift && selectedGift.code === gift.code));
        });
        clearGiftBtn.classList.toggle('active', !selectedGift);
        renderPreview();
    };

    catalog.forEach((g) => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'donate-gift-card';
        card.title = `${g.emoji} ${g.name} — ${formatUzs(g.uzs)}`;

        const img = createGiftMediaEl(g, 'donate-gift-thumb', g.emoji);
        const nm = document.createElement('strong');
        nm.style.fontSize = '0.77rem';
        nm.textContent = g.name;
        const pr = document.createElement('small');
        pr.className = 'muted';
        pr.style.fontSize = '0.7rem';
        pr.textContent = formatUzs(g.uzs);

        card.append(img, nm, pr);
        card.onclick = () => {
            selectedGift = g;
            amtInput.value = String(g.uzs);
            syncGiftActiveState();
        };
        giftCards.push({ card, gift: g });
        giftGrid.appendChild(card);
    });

    clearGiftBtn.onclick = () => {
        selectedGift = null;
        syncGiftActiveState();
    };
    syncGiftActiveState();

    const chips = document.createElement('div');
    chips.className = 'trending-tags-row';
    [2000, 5000, 10000, 25000, 50000, 100000].forEach((val) => {
        const c = document.createElement('button');
        c.type = 'button';
        c.className = 'discover-tag-chip';
        c.textContent = formatUzs(val);
        c.onclick = () => { amtInput.value = String(val); };
        chips.appendChild(c);
    });

    const msgInput = document.createElement('input');
    msgInput.type = 'text';
    msgInput.maxLength = 240;
    msgInput.placeholder = 'Rahmat xabari (ixtiyoriy)...';
    msgInput.style.padding = '9px 12px';
    msgInput.style.borderRadius = '10px';
    msgInput.style.border = '1px solid var(--border-strong)';
    msgInput.style.background = 'var(--surface)';
    msgInput.style.color = 'var(--text)';

    const methodsRow = document.createElement('div');
    methodsRow.className = 'donate-methods-grid';

    const walletBtn = document.createElement('button');
    walletBtn.type = 'button';
    walletBtn.className = 'btn btn-primary btn-sm';
    walletBtn.textContent = 'Hamyondan';
    walletBtn.onclick = async () => {
        const sentAmt = Number(amtInput.value || 0);
        const giftUsed = selectedGift;
        walletBtn.disabled = true;
        try {
            const res = await apiFetch('payments.php?action=donate_post', {
                method: 'POST',
                body: JSON.stringify({
                    post_id: post.id,
                    amount_uzs: sentAmt,
                    message: msgInput.value.trim(),
                    gift_code: giftUsed ? giftUsed.code : '',
                }),
            });
            updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
            if (summaryContainer && res.post_donations) {
                renderPostDonationSummary(summaryContainer, post, res.post_donations);
            }
            modal.classList.add('hidden');
            triggerPostGiftBurst(res.sent_gift || giftUsed, post.username, sentAmt);
            if (typeof showToast === 'function') showToast(res.message);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            walletBtn.disabled = false;
        }
    };

    const paymeBtn = document.createElement('button');
    paymeBtn.type = 'button';
    paymeBtn.className = 'btn btn-sm btn-payme';
    paymeBtn.textContent = 'Payme orqali';

    const clickBtn = document.createElement('button');
    clickBtn.type = 'button';
    clickBtn.className = 'btn btn-sm btn-click';
    clickBtn.textContent = 'CLICK orqali';

    const startGatewayDonate = async (prov, btnEl) => {
        const sentAmt = Number(amtInput.value || 0);
        const giftUsed = selectedGift;
        btnEl.disabled = true;
        try {
            const order = await apiFetch('payments.php?action=create_order', {
                method: 'POST',
                body: JSON.stringify({
                    provider: prov,
                    purpose: 'post_donate',
                    post_id: post.id,
                    amount_uzs: sentAmt,
                    message: msgInput.value.trim(),
                    gift_code: giftUsed ? giftUsed.code : '',
                    return_url: window.location.href,
                }),
            });
            renderGatewayCheckoutStep(body, order, (doneRes) => {
                if (summaryContainer && doneRes.post_donations) {
                    renderPostDonationSummary(summaryContainer, post, doneRes.post_donations);
                }
                modal.classList.add('hidden');
                triggerPostGiftBurst(doneRes.sent_gift || giftUsed, post.username, sentAmt);
            });
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            btnEl.disabled = false;
        }
    };

    paymeBtn.onclick = () => startGatewayDonate('payme', paymeBtn);
    clickBtn.onclick = () => startGatewayDonate('click', clickBtn);

    methodsRow.append(walletBtn, paymeBtn, clickBtn);
    body.append(topMetaRow, previewBox, giftHeadRow, giftGrid, chips, amtInput, msgInput, methodsRow);
}

/* ---------------- Jonli Efir Sovg'alari (Live Gifts + PvP Boost) ---------------- */

function triggerLiveGiftBurst(gift) {
    const layer = document.getElementById('liveGiftOverlay');
    if (!layer || !gift) return;

    const pill = document.createElement('div');
    pill.className = 'live-gift-burst';
    const media = createGiftMediaEl(gift, 'live-gift-burst-gif', gift.gift_emoji || '🎁');
    const qty = Number(gift.quantity || 1);
    const sideHint = gift.pvp_side === 'challenger' ? ' (Team B)' : (gift.pvp_side === 'host' ? ' (Team A)' : '');
    const txt = document.createElement('span');
    txt.textContent = `@${gift.sender_username} → @${gift.recipient_username}${sideHint}: ${qty}× ${gift.gift_name}`;
    pill.append(media, txt);
    layer.appendChild(pill);

    setTimeout(() => {
        pill.remove();
    }, 3600);
}

function renderLiveGiftBar({ stream, isHost, isChallenger, onGiftSent }) {
    const bar = document.getElementById('liveGiftBar');
    if (!bar) return;

    bar.classList.remove('hidden');
    bar.textContent = '';

    const topRow = document.createElement('div');
    topRow.className = 'dropdown-header';
    topRow.style.marginBottom = '8px';

    const title = document.createElement('strong');
    title.style.fontSize = '0.88rem';
    title.textContent = 'Jonli Efir Sovg\'alari';

    const rightWrap = document.createElement('div');
    rightWrap.className = 'topbar-actions';

    const balEl = document.createElement('span');
    balEl.id = 'liveGiftBalanceText';
    balEl.className = 'verified-pill';
    balEl.textContent = `${formatUzs(paymentsState.walletUzs)} • ${paymentsState.coins} Tanga`;

    const topupBtn = document.createElement('button');
    topupBtn.type = 'button';
    topupBtn.className = 'btn btn-secondary btn-xs';
    topupBtn.textContent = '+ Payme / Click';
    topupBtn.onclick = () => openWalletModal();

    rightWrap.append(balEl, topupBtn);
    topRow.append(title, rightWrap);
    bar.appendChild(topRow);

    if (isHost) {
        const hint = document.createElement('div');
        hint.className = 'muted';
        hint.style.fontSize = '0.8rem';
        hint.textContent = 'Tomoshabinlar yuborgan sovg\'alar real vaqtda balansingizga so\'m ko\'rinishida tushadi va PvP ballini oshiradi.';
        bar.appendChild(hint);
        return;
    }

    let selectedSide = isChallenger ? 'host' : 'host';
    if (stream.stream_mode === 'pvp' && Number(stream.challenger_id || 0) > 0 && !isHost && !isChallenger) {
        const sideRow = document.createElement('div');
        sideRow.className = 'trending-tags-row';
        sideRow.style.marginBottom = '8px';
        const btnA = document.createElement('button');
        btnA.type = 'button';
        btnA.className = 'discover-tag-chip active';
        btnA.textContent = `@${stream.host_username} ga`;
        const btnB = document.createElement('button');
        btnB.type = 'button';
        btnB.className = 'discover-tag-chip';
        btnB.textContent = `@${stream.challenger_username} ga`;
        btnA.onclick = () => {
            selectedSide = 'host';
            btnA.classList.add('active');
            btnB.classList.remove('active');
        };
        btnB.onclick = () => {
            selectedSide = 'challenger';
            btnB.classList.add('active');
            btnA.classList.remove('active');
        };
        sideRow.append(btnA, btnB);
        bar.appendChild(sideRow);
    }

    const giftGrid = document.createElement('div');
    giftGrid.className = 'live-gift-grid';

    (paymentsState.giftCatalog || LIVE_GIFTS_DEFAULT).forEach((g) => {
        const card = document.createElement('button');
        card.type = 'button';
        card.className = 'live-gift-chip';

        const em = createGiftMediaEl(g, 'live-gift-gif', g.emoji);
        const nm = document.createElement('strong');
        nm.style.fontSize = '0.78rem';
        nm.textContent = g.name;
        const pr = document.createElement('small');
        pr.className = 'muted';
        pr.style.fontSize = '0.72rem';
        pr.textContent = `${g.coins} Tanga (${g.uzs.toLocaleString('uz-UZ')} so'm)`;

        card.append(em, nm, pr);
        card.onclick = async () => {
            card.disabled = true;
            try {
                const res = await apiFetch('rtc.php?action=stream_send_gift', {
                    method: 'POST',
                    body: JSON.stringify({
                        stream_id: stream.id,
                        gift_code: g.code,
                        quantity: 1,
                        pvp_side: stream.stream_mode === 'pvp' ? selectedSide : 'none',
                    }),
                });
                updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
                if (typeof onGiftSent === 'function') onGiftSent(res);
            } catch (err) {
                if (typeof showToast === 'function') showToast(err.message);
            } finally {
                card.disabled = false;
            }
        };
        giftGrid.appendChild(card);
    });

    bar.appendChild(giftGrid);
}

/* ---------------- Pullik Post, Efir Chiptasi va Stream Maqsadi Modallari ---------------- */

function openPaidPostUnlockModal(post, onUnlocked) {
    const modal = ensurePaymentsModal();
    const title = document.getElementById('paymentsV9ModalTitle');
    const body = document.getElementById('paymentsV9ModalBody');

    title.textContent = `Pullik postni ochish — @${post.username}`;
    body.textContent = '';
    modal.classList.remove('hidden');

    if (typeof window.isFeatureOn === 'function' && !window.isFeatureOn('donations_enabled')) {
        const msg = document.createElement('p');
        msg.className = 'muted';
        msg.textContent = 'Pullik postlar va donat to\'lovlari administrator tomonidan vaqtincha o\'chirilgan.';
        body.appendChild(msg);
        return;
    }

    const infoCard = document.createElement('div');
    infoCard.className = 'donate-gift-preview';
    const lockEm = document.createElement('span');
    if (typeof createUiIcon === 'function') lockEm.appendChild(createUiIcon('unlock', ''));
    const infoTxt = document.createElement('div');
    const pStrong = document.createElement('strong');
    pStrong.style.display = 'block';
    pStrong.textContent = `Bir martalik kirish narxi: ${formatUzs(post.price_uzs || 0)}`;
    const pHint = document.createElement('small');
    pHint.className = 'muted';
    pHint.textContent = `Hamyoningiz: ${formatUzs(paymentsState.walletUzs)}. To'lovdan so'ng to'liq matn, media va izohlar ochiladi.`;
    infoTxt.append(pStrong, pHint);
    infoCard.append(lockEm, infoTxt);

    const methodsRow = document.createElement('div');
    methodsRow.className = 'donate-methods-grid';

    const walletBtn = document.createElement('button');
    walletBtn.type = 'button';
    walletBtn.className = 'btn btn-primary btn-sm';
    walletBtn.textContent = `Hamyondan (${formatUzs(post.price_uzs || 0)})`;
    walletBtn.onclick = async () => {
        walletBtn.disabled = true;
        try {
            const res = await apiFetch('payments.php?action=unlock_paid_post', {
                method: 'POST',
                body: JSON.stringify({ post_id: post.id }),
            });
            updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
            modal.classList.add('hidden');
            if (typeof showToast === 'function') showToast(res.message || 'Pullik post ochildi!');
            if (typeof onUnlocked === 'function' && res.post) onUnlocked(res.post);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            walletBtn.disabled = false;
        }
    };

    const paymeBtn = document.createElement('button');
    paymeBtn.type = 'button';
    paymeBtn.className = 'btn btn-sm btn-payme';
    paymeBtn.textContent = 'Payme orqali';

    const clickBtn = document.createElement('button');
    clickBtn.type = 'button';
    clickBtn.className = 'btn btn-sm btn-click';
    clickBtn.textContent = 'CLICK orqali';

    const startGatewayUnlock = async (prov, btnEl) => {
        btnEl.disabled = true;
        try {
            const order = await apiFetch('payments.php?action=create_order', {
                method: 'POST',
                body: JSON.stringify({
                    provider: prov,
                    purpose: 'paid_post',
                    post_id: post.id,
                    return_url: window.location.href,
                }),
            });
            renderGatewayCheckoutStep(body, order, (doneRes) => {
                modal.classList.add('hidden');
                if (typeof onUnlocked === 'function' && doneRes.unlocked_post) {
                    onUnlocked(doneRes.unlocked_post);
                }
            });
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            btnEl.disabled = false;
        }
    };

    paymeBtn.onclick = () => startGatewayUnlock('payme', paymeBtn);
    clickBtn.onclick = () => startGatewayUnlock('click', clickBtn);

    const topupBtn = document.createElement('button');
    topupBtn.type = 'button';
    topupBtn.className = 'btn btn-secondary btn-xs';
    topupBtn.textContent = '+ Hamyonni to\'ldirish';
    topupBtn.onclick = () => openWalletModal();

    methodsRow.append(walletBtn, paymeBtn, clickBtn);
    body.append(infoCard, methodsRow, topupBtn);
}

function openStreamTicketModal(stream, onUnlocked) {
    const modal = ensurePaymentsModal();
    const title = document.getElementById('paymentsV9ModalTitle');
    const body = document.getElementById('paymentsV9ModalBody');

    title.textContent = `Pullik efir chiptasi — @${stream.host_username}`;
    body.textContent = '';
    modal.classList.remove('hidden');

    if (typeof window.isFeatureOn === 'function' && !window.isFeatureOn('donations_enabled')) {
        const msg = document.createElement('p');
        msg.className = 'muted';
        msg.textContent = 'Pullik efir chiptalari va donatlar administrator tomonidan vaqtincha o\'chirilgan.';
        body.appendChild(msg);
        return;
    }

    const infoCard = document.createElement('div');
    infoCard.className = 'donate-gift-preview';
    const ic = document.createElement('span');
    if (typeof createUiIcon === 'function') ic.appendChild(createUiIcon('ticket', ''));
    const infoTxt = document.createElement('div');
    const st = document.createElement('strong');
    st.style.display = 'block';
    st.textContent = `${stream.title} • ${formatUzs(stream.ticket_price_uzs || 0)}`;
    const sh = document.createElement('small');
    sh.className = 'muted';
    sh.textContent = `Hamyoningiz: ${formatUzs(paymentsState.walletUzs)}. Chipta olsangiz video oqim va chat ochiladi.`;
    infoTxt.append(st, sh);
    infoCard.append(ic, infoTxt);

    const methodsRow = document.createElement('div');
    methodsRow.className = 'donate-methods-grid';

    const walletBtn = document.createElement('button');
    walletBtn.type = 'button';
    walletBtn.className = 'btn btn-primary btn-sm';
    walletBtn.textContent = `Hamyondan (${formatUzs(stream.ticket_price_uzs || 0)})`;
    walletBtn.onclick = async () => {
        walletBtn.disabled = true;
        try {
            const res = await apiFetch('payments.php?action=buy_stream_ticket', {
                method: 'POST',
                body: JSON.stringify({ stream_id: stream.id }),
            });
            updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
            modal.classList.add('hidden');
            if (typeof showToast === 'function') showToast(res.message || 'Chipta faollashtirildi!');
            if (typeof onUnlocked === 'function') onUnlocked(res);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            walletBtn.disabled = false;
        }
    };

    const paymeBtn = document.createElement('button');
    paymeBtn.type = 'button';
    paymeBtn.className = 'btn btn-sm btn-payme';
    paymeBtn.textContent = 'Payme orqali';

    const clickBtn = document.createElement('button');
    clickBtn.type = 'button';
    clickBtn.className = 'btn btn-sm btn-click';
    clickBtn.textContent = 'CLICK orqali';

    const startGatewayTicket = async (prov, btnEl) => {
        btnEl.disabled = true;
        try {
            const order = await apiFetch('payments.php?action=create_order', {
                method: 'POST',
                body: JSON.stringify({
                    provider: prov,
                    purpose: 'stream_ticket',
                    stream_id: stream.id,
                    return_url: window.location.href,
                }),
            });
            renderGatewayCheckoutStep(body, order, (doneRes) => {
                modal.classList.add('hidden');
                if (typeof onUnlocked === 'function') onUnlocked(doneRes);
            });
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            btnEl.disabled = false;
        }
    };

    paymeBtn.onclick = () => startGatewayTicket('payme', paymeBtn);
    clickBtn.onclick = () => startGatewayTicket('click', clickBtn);

    methodsRow.append(walletBtn, paymeBtn, clickBtn);
    body.append(infoCard, methodsRow);
}

function openStreamDonateModal(stream, onDonated) {
    const modal = ensurePaymentsModal();
    const title = document.getElementById('paymentsV9ModalTitle');
    const body = document.getElementById('paymentsV9ModalBody');

    title.textContent = `Efir maqsadiga donat — @${stream.host_username}`;
    body.textContent = '';
    modal.classList.remove('hidden');

    if (typeof window.isFeatureOn === 'function' && !window.isFeatureOn('donations_enabled')) {
        const msg = document.createElement('p');
        msg.className = 'muted';
        msg.textContent = 'Efir donatlari administrator tomonidan vaqtincha o\'chirilgan.';
        body.appendChild(msg);
        return;
    }

    if (Number(stream.goal_target_uzs || 0) > 0) {
        body.appendChild(
            buildGoalProgressNode(
                stream.goal_title,
                stream.goal_current_uzs || 0,
                stream.goal_target_uzs,
                stream.goal_percent || 0
            )
        );
    }

    const balPill = document.createElement('div');
    balPill.className = 'verified-pill';
    balPill.textContent = `Hamyoningiz: ${formatUzs(paymentsState.walletUzs)}`;

    const amtInput = document.createElement('input');
    amtInput.type = 'number';
    amtInput.min = '1000';
    amtInput.max = '5000000';
    amtInput.step = '1000';
    amtInput.value = '10000';
    amtInput.style.padding = '9px 12px';
    amtInput.style.borderRadius = '10px';
    amtInput.style.border = '1px solid var(--border-strong)';
    amtInput.style.background = 'var(--surface)';
    amtInput.style.color = 'var(--text)';

    const chips = document.createElement('div');
    chips.className = 'trending-tags-row';
    [5000, 10000, 25000, 50000, 100000].forEach((val) => {
        const c = document.createElement('button');
        c.type = 'button';
        c.className = 'discover-tag-chip';
        c.textContent = formatUzs(val);
        c.onclick = () => { amtInput.value = String(val); };
        chips.appendChild(c);
    });

    const msgInput = document.createElement('input');
    msgInput.type = 'text';
    msgInput.maxLength = 240;
    msgInput.placeholder = 'Efirga tilak yoki xabar (ixtiyoriy)...';
    msgInput.style.padding = '9px 12px';
    msgInput.style.borderRadius = '10px';
    msgInput.style.border = '1px solid var(--border-strong)';
    msgInput.style.background = 'var(--surface)';
    msgInput.style.color = 'var(--text)';

    const methodsRow = document.createElement('div');
    methodsRow.className = 'donate-methods-grid';

    const walletBtn = document.createElement('button');
    walletBtn.type = 'button';
    walletBtn.className = 'btn btn-primary btn-sm';
    walletBtn.textContent = 'Hamyondan';
    walletBtn.onclick = async () => {
        const amt = Number(amtInput.value || 0);
        walletBtn.disabled = true;
        try {
            const res = await apiFetch('payments.php?action=donate_stream', {
                method: 'POST',
                body: JSON.stringify({
                    stream_id: stream.id,
                    amount_uzs: amt,
                    message: msgInput.value.trim(),
                }),
            });
            updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
            modal.classList.add('hidden');
            if (typeof showToast === 'function') showToast(res.message);
            if (typeof onDonated === 'function' && res.stream_donations) onDonated(res.stream_donations);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            walletBtn.disabled = false;
        }
    };

    const paymeBtn = document.createElement('button');
    paymeBtn.type = 'button';
    paymeBtn.className = 'btn btn-sm btn-payme';
    paymeBtn.textContent = 'Payme orqali';

    const clickBtn = document.createElement('button');
    clickBtn.type = 'button';
    clickBtn.className = 'btn btn-sm btn-click';
    clickBtn.textContent = 'CLICK orqali';

    const startGatewayStreamDonate = async (prov, btnEl) => {
        const amt = Number(amtInput.value || 0);
        btnEl.disabled = true;
        try {
            const order = await apiFetch('payments.php?action=create_order', {
                method: 'POST',
                body: JSON.stringify({
                    provider: prov,
                    purpose: 'stream_donate',
                    stream_id: stream.id,
                    amount_uzs: amt,
                    message: msgInput.value.trim(),
                    return_url: window.location.href,
                }),
            });
            renderGatewayCheckoutStep(body, order, (doneRes) => {
                modal.classList.add('hidden');
                if (typeof onDonated === 'function' && doneRes.stream_donations) {
                    onDonated(doneRes.stream_donations);
                }
            });
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            btnEl.disabled = false;
        }
    };

    paymeBtn.onclick = () => startGatewayStreamDonate('payme', paymeBtn);
    clickBtn.onclick = () => startGatewayStreamDonate('click', clickBtn);

    methodsRow.append(walletBtn, paymeBtn, clickBtn);
    body.append(balPill, chips, amtInput, msgInput, methodsRow);
}

window.openP2PTransferModal = function openP2PTransferModal(prefillUsername = '', onDone = null) {
    const cleanTarget = String(prefillUsername || '').trim().replace(/^@/, '');
    const modal = ensurePaymentModal();
    const title = document.getElementById('payModalTitle');
    const body = document.getElementById('payModalBody');
    title.textContent = cleanTarget ? `💸 @${cleanTarget} ga o'tkazma` : '💸 P2P O\'tkazma';
    body.textContent = '';

    const form = document.createElement('form');
    form.className = 'verify-box';
    form.style.display = 'grid';
    form.style.gap = '10px';

    const uInp = document.createElement('input');
    uInp.type = 'text';
    uInp.placeholder = '@username';
    uInp.value = cleanTarget;
    uInp.required = true;

    const curRow = document.createElement('div');
    curRow.className = 'schedule-row';
    const curSel = document.createElement('select');
    curSel.className = 'lang-select';
    curSel.innerHTML = '<option value="uzs">So\'m (UZS)</option><option value="coins">🪙 Tanga</option>';
    const amtInp = document.createElement('input');
    amtInp.type = 'number';
    amtInp.min = '1';
    amtInp.value = '5000';
    amtInp.required = true;
    curSel.onchange = () => { amtInp.value = curSel.value === 'coins' ? '10' : '5000'; };
    curRow.append(curSel, amtInp);

    const noteInp = document.createElement('input');
    noteInp.type = 'text';
    noteInp.maxLength = 120;
    noteInp.placeholder = 'Izoh (ixtiyoriy)...';

    [uInp, amtInp, noteInp].forEach((inp) => {
        inp.style.cssText = 'padding:9px 12px;border-radius:10px;border:1px solid var(--border-strong);background:var(--surface);color:var(--text);';
    });

    const sendBtn = document.createElement('button');
    sendBtn.type = 'submit';
    sendBtn.className = 'btn btn-primary btn-sm';
    sendBtn.textContent = '💸 O\'tkazishni tasdiqlash';

    form.onsubmit = async (e) => {
        e.preventDefault();
        const u = uInp.value.trim().replace(/^@/, '');
        const amt = Number(amtInp.value || 0);
        if (!u || amt <= 0) return;
        sendBtn.disabled = true;
        try {
            const res = await apiFetch('payments.php?action=transfer', {
                method: 'POST',
                body: JSON.stringify({
                    recipient_username: u,
                    currency: curSel.value,
                    amount: amt,
                    note: noteInp.value.trim(),
                }),
            });
            updateTopbarWalletDisplay(res.wallet_balance_uzs, res.coins_balance);
            if (typeof showToast === 'function') showToast(res.message);
            modal.classList.add('hidden');
            if (typeof onDone === 'function') onDone(res);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            sendBtn.disabled = false;
        }
    };

    form.append(uInp, curRow, noteInp, sendBtn);
    body.appendChild(form);
    modal.classList.remove('hidden');
};
