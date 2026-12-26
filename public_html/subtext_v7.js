'use strict';

/**
 * Subtext v7.0 moduli:
 * - Mahalliy QR-kod SVG generator (ISO/IEC 18004 Byte Mode, tashqi kutubxonasiz)
 * - Postni PNG rasm-karta qilib eksport qilish (Canvas API)
 * - Rasmga matn/mem qo'shish (Canvas API)
 * - Stikerlar katalogi va rendereri
 * - Audio post pleyer, Savolli qulf, Debat A/B, Thread timeline, AI Tarjima/TL;DR, AMA & Klublar
 */

const SUBTEXT_STICKERS = [
    { code: 'fire_yo', emoji: '🔥', label: 'Yondirdiz!', bg: '#fff7ed' },
    { code: 'subtext_bulb', emoji: '💡', label: 'Ajoyib fikr!', bg: '#fefce8' },
    { code: 'clap_qoyil', emoji: '👏', label: 'Qoyil!', bg: '#eff6ff' },
    { code: 'rocket_go', emoji: '🚀', label: "Olg'a!", bg: '#f5f3ff' },
    { code: 'coffee_hi', emoji: '☕', label: 'Kofe bormi?', bg: '#fdf4ff' },
    { code: 'heart_100', emoji: '💯', label: '100%', bg: '#fff1f2' },
    { code: 'handshake', emoji: '🤝', label: 'Kelishdik!', bg: '#ecfdf5' },
    { code: 'laugh_lol', emoji: '😂', label: "Zo'r hazil!", bg: '#fef3c7' },
];

/* ---------------- Stikerlar ---------------- */

function createStickerNode(sticker) {
    const s = sticker || SUBTEXT_STICKERS.find((x) => x.code === sticker?.code);
    if (!s) return null;
    const card = document.createElement('div');
    card.className = 'sticker-card';
    card.style.background = s.bg || 'var(--surface-soft)';

    const em = document.createElement('span');
    em.className = 'sticker-emoji';
    em.textContent = s.emoji || '✨';

    const lbl = document.createElement('span');
    lbl.className = 'sticker-label';
    lbl.textContent = s.label || '';

    card.append(em, lbl);
    return card;
}

function createStickerPopover(onSelect) {
    const pop = document.createElement('div');
    pop.className = 'card sticker-popover hidden';
    SUBTEXT_STICKERS.forEach((st) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sticker-pick-btn';
        btn.title = st.label;

        const em = document.createElement('span');
        em.textContent = st.emoji;
        const lbl = document.createElement('small');
        lbl.textContent = st.label;

        btn.append(em, lbl);
        btn.onclick = () => {
            pop.classList.add('hidden');
            onSelect(st);
        };
        pop.appendChild(btn);
    });
    return pop;
}

/* ---------------- Pure JS Scannable QR SVG Generator (Versions 1-6, ECC-L) ---------------- */

const QR_GF_EXP = new Uint8Array(512);
const QR_GF_LOG = new Uint8Array(256);
(() => {
    let x = 1;
    for (let i = 0; i < 255; i++) {
        QR_GF_EXP[i] = x;
        QR_GF_LOG[x] = i;
        x <<= 1;
        if (x & 0x100) x ^= 0x11d;
    }
    for (let i = 255; i < 512; i++) QR_GF_EXP[i] = QR_GF_EXP[i - 255];
})();

function qrGfMul(a, b) {
    if (a === 0 || b === 0) return 0;
    return QR_GF_EXP[QR_GF_LOG[a] + QR_GF_LOG[b]];
}

function qrRsPoly(ecLen) {
    let p = [1];
    for (let i = 0; i < ecLen; i++) {
        const q = [1, QR_GF_EXP[i]];
        const next = new Array(p.length + 1).fill(0);
        for (let j = 0; j < p.length; j++) {
            for (let k = 0; k < q.length; k++) {
                next[j + k] ^= qrGfMul(p[j], q[k]);
            }
        }
        p = next;
    }
    return p;
}

function qrRsEncode(data, ecLen) {
    const gen = qrRsPoly(ecLen);
    const res = new Uint8Array(data.length + ecLen);
    res.set(data);
    for (let i = 0; i < data.length; i++) {
        const coef = res[i];
        if (coef !== 0) {
            for (let j = 0; j < gen.length; j++) {
                res[i + j] ^= qrGfMul(gen[j], coef);
            }
        }
    }
    return res.slice(data.length);
}

// Versions 1..6 Level L params: [dataBytes, ecBytesPerBlock, alignPos[]]
const QR_VER_SPEC = {
    1: { data: 19, ec: 7, align: [] },
    2: { data: 34, ec: 10, align: [6, 18] },
    3: { data: 55, ec: 15, align: [6, 22] },
    4: { data: 80, ec: 20, align: [6, 26] },
    5: { data: 108, ec: 26, align: [6, 30] },
    6: { data: 136, ec: 18, blocks: 2, align: [6, 34] },
};

function buildQrMatrix(text) {
    const bytes = new TextEncoder().encode(text);
    let ver = 1;
    while (ver <= 6 && bytes.length + 2 > QR_VER_SPEC[ver].data) ver++;
    if (ver > 6) ver = 6;

    const spec = QR_VER_SPEC[ver];
    const maxData = spec.data;
    const payload = bytes.slice(0, maxData - 2);
    const bits = [];
    const pushBits = (val, len) => {
        for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1);
    };

    pushBits(0b0100, 4); // Byte mode
    pushBits(payload.length, 8);
    payload.forEach((b) => pushBits(b, 8));
    pushBits(0, Math.min(4, maxData * 8 - bits.length));
    while (bits.length % 8 !== 0) bits.push(0);

    const codewords = [];
    for (let i = 0; i < bits.length; i += 8) {
        let v = 0;
        for (let j = 0; j < 8; j++) v = (v << 1) | bits[i + j];
        codewords.push(v);
    }
    let padIdx = 0;
    while (codewords.length < maxData) {
        codewords.push(padIdx % 2 === 0 ? 0xec : 0x11);
        padIdx++;
    }

    let finalBytes;
    if (spec.blocks === 2) {
        const half = maxData / 2;
        const b1 = Uint8Array.from(codewords.slice(0, half));
        const b2 = Uint8Array.from(codewords.slice(half));
        const e1 = qrRsEncode(b1, spec.ec);
        const e2 = qrRsEncode(b2, spec.ec);
        const out = [];
        for (let i = 0; i < half; i++) { out.push(b1[i], b2[i]); }
        for (let i = 0; i < spec.ec; i++) { out.push(e1[i], e2[i]); }
        finalBytes = Uint8Array.from(out);
    } else {
        const dArr = Uint8Array.from(codewords);
        const ec = qrRsEncode(dArr, spec.ec);
        finalBytes = new Uint8Array(dArr.length + ec.length);
        finalBytes.set(dArr);
        finalBytes.set(ec, dArr.length);
    }

    const size = ver * 4 + 17;
    const mat = Array.from({ length: size }, () => new Int8Array(size).fill(-1));
    const fixed = Array.from({ length: size }, () => new Uint8Array(size));

    const setFixed = (r, c, v) => {
        if (r >= 0 && r < size && c >= 0 && c < size) {
            mat[r][c] = v ? 1 : 0;
            fixed[r][c] = 1;
        }
    };

    const drawFinder = (r0, c0) => {
        for (let r = -1; r <= 7; r++) {
            for (let c = -1; c <= 7; c++) {
                const rr = r0 + r;
                const cc = c0 + c;
                if (rr < 0 || rr >= size || cc < 0 || cc >= size) continue;
                const inOuter = r >= 0 && r <= 6 && c >= 0 && c <= 6 && (r === 0 || r === 6 || c === 0 || c === 6);
                const inCore = r >= 2 && r <= 4 && c >= 2 && c <= 4;
                setFixed(rr, cc, inOuter || inCore);
            }
        }
    };

    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    if (spec.align.length >= 2) {
        const p = spec.align[1];
        for (let dr = -2; dr <= 2; dr++) {
            for (let dc = -2; dc <= 2; dc++) {
                const on = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                setFixed(p + dr, p + dc, on);
            }
        }
    }

    for (let i = 8; i < size - 8; i++) {
        setFixed(6, i, i % 2 === 0);
        setFixed(i, 6, i % 2 === 0);
    }
    setFixed(size - 8, 8, 1);

    for (let i = 0; i < 9; i++) {
        if (i !== 6) {
            if (!fixed[8][i]) fixed[8][i] = 1;
            if (!fixed[i][8]) fixed[i][8] = 1;
        }
    }
    for (let i = 0; i < 8; i++) {
        fixed[8][size - 1 - i] = 1;
        fixed[size - 1 - i][8] = 1;
    }

    const totalBits = finalBytes.length * 8;
    let bitIdx = 0;
    let up = true;
    for (let col = size - 1; col >= 1; col -= 2) {
        if (col === 6) col--;
        for (let step = 0; step < size; step++) {
            const r = up ? size - 1 - step : step;
            for (let dc = 0; dc < 2; dc++) {
                const c = col - dc;
                if (fixed[r][c]) continue;
                let bit = 0;
                if (bitIdx < totalBits) {
                    const byteVal = finalBytes[bitIdx >> 3];
                    bit = (byteVal >>> (7 - (bitIdx & 7))) & 1;
                    bitIdx++;
                }
                // Mask 0: (r + c) % 2 === 0
                mat[r][c] = ((r + c) % 2 === 0) ? (bit ^ 1) : bit;
            }
        }
        up = !up;
    }

    // Format info for ECC-L (01) + Mask 0 (000) -> 15-bit pre-masked value 0x77c4
    const fmt = 0x77c4;
    const fmtBits = [];
    for (let i = 14; i >= 0; i--) fmtBits.push((fmt >>> i) & 1);
    const coords1 = [
        [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
        [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
    ];
    const coords2 = [
        [size - 1, 8], [size - 2, 8], [size - 3, 8], [size - 4, 8], [size - 5, 8], [size - 6, 8], [size - 7, 8],
        [8, size - 8], [8, size - 7], [8, size - 6], [8, size - 5], [8, size - 4], [8, size - 3], [8, size - 2], [8, size - 1],
    ];
    for (let i = 0; i < 15; i++) {
        mat[coords1[i][0]][coords1[i][1]] = fmtBits[i];
        mat[coords2[i][0]][coords2[i][1]] = fmtBits[i];
    }

    return mat;
}

function generateQrSvg(text, pixelSize = 216) {
    const mat = buildQrMatrix(text);
    const n = mat.length;
    const quiet = 3;
    const view = n + quiet * 2;
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${view} ${view}`);
    svg.setAttribute('width', String(pixelSize));
    svg.setAttribute('height', String(pixelSize));
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', 'Profil QR kodi');
    svg.classList.add('qr-svg');

    const bg = document.createElementNS(ns, 'rect');
    bg.setAttribute('width', String(view));
    bg.setAttribute('height', String(view));
    bg.setAttribute('fill', '#ffffff');
    bg.setAttribute('rx', '2');
    svg.appendChild(bg);

    let d = '';
    for (let r = 0; r < n; r++) {
        for (let c = 0; c < n; c++) {
            if (mat[r][c] === 1) {
                d += `M${c + quiet},${r + quiet}h1v1h-1z`;
            }
        }
    }
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', d);
    path.setAttribute('fill', '#0f172a');
    svg.appendChild(path);
    return svg;
}

/* ---------------- Postni PNG Karta qilib yuklab olish ---------------- */

function wrapCanvasText(ctx, text, maxWidth, maxLines) {
    const words = String(text || '').replace(/\s+/g, ' ').trim().split(' ');
    const lines = [];
    let line = '';
    for (const w of words) {
        const test = line ? `${line} ${w}` : w;
        if (ctx.measureText(test).width > maxWidth && line) {
            lines.push(line);
            line = w;
            if (lines.length >= maxLines) break;
        } else {
            line = test;
        }
    }
    if (line && lines.length < maxLines) lines.push(line);
    return lines;
}

function downloadPostShareCard(post) {
    const canvas = document.createElement('canvas');
    canvas.width = 1080;
    canvas.height = 1080;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const grad = ctx.createLinearGradient(0, 0, 1080, 1080);
    grad.addColorStop(0, '#1e3a8a');
    grad.addColorStop(0.55, '#4338ca');
    grad.addColorStop(1, '#6366f1');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 1080, 1080);

    // Inner glass card
    ctx.fillStyle = '#ffffff';
    ctx.beginPath();
    ctx.roundRect(72, 92, 936, 896, 36);
    ctx.fill();

    // Brand Pill
    ctx.fillStyle = '#2563eb';
    ctx.beginPath();
    ctx.roundRect(128, 150, 56, 56, 16);
    ctx.fill();
    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 32px system-ui, sans-serif';
    ctx.fillText('M', 143, 190);

    ctx.fillStyle = '#0f172a';
    ctx.font = 'bold 36px system-ui, sans-serif';
    ctx.fillText(`@${post.username}`, 206, 176);

    ctx.fillStyle = '#64748b';
    ctx.font = '24px system-ui, sans-serif';
    ctx.fillText('Milo ijtimoiy tarmog\'i', 206, 210);

    // Content
    ctx.fillStyle = '#0f172a';
    ctx.font = '500 38px system-ui, sans-serif';
    const rawBody = (post.content || (post.debate ? post.debate.topic : '[Media post]')).replace(/\|\|/g, '');
    const lines = wrapCanvasText(ctx, rawBody, 820, 9);
    let y = 310;
    lines.forEach((ln) => {
        ctx.fillText(ln, 128, y);
        y += 56;
    });

    // Subtext context note if promoted
    const topNote = Array.isArray(post.context_notes) && post.context_notes[0];
    if (topNote) {
        ctx.fillStyle = '#fffbeb';
        ctx.beginPath();
        ctx.roundRect(128, 760, 824, 112, 18);
        ctx.fill();
        ctx.fillStyle = '#d97706';
        ctx.fillRect(128, 760, 8, 112);

        ctx.fillStyle = '#b45309';
        ctx.font = 'bold 22px system-ui, sans-serif';
        ctx.fillText('SUBTEXT IZOHI:', 154, 796);
        ctx.fillStyle = '#0f172a';
        ctx.font = '24px system-ui, sans-serif';
        const noteLines = wrapCanvasText(ctx, topNote.note_text, 770, 2);
        noteLines.forEach((nl, idx) => ctx.fillText(nl, 154, 830 + idx * 28));
    }

    // Footer stats
    ctx.fillStyle = '#64748b';
    ctx.font = 'bold 26px system-ui, sans-serif';
    ctx.fillText(
        `${post.likes_count || 0} layk  •  ${post.comments_count || 0} izoh  •  ${post.views_count || 0} ko'rish`,
        128,
        938
    );
    ctx.fillStyle = '#1d61f2';
    ctx.fillText('milo.uz', 850, 938);

    canvas.toBlob((blob) => {
        if (!blob) return;
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `milo-post-${post.id}.png`;
        document.body.appendChild(a);
        a.click();
        setTimeout(() => {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 500);
        if (typeof showToast === 'function') showToast('Rasm-karta yuklab olindi!');
    }, 'image/png');
}

/* ---------------- Rasmga matn/mem chizish ---------------- */

function applyCaptionToImageFile(file, topText, bottomText) {
    return new Promise((resolve, reject) => {
        const img = new Image();
        const url = URL.createObjectURL(file);
        img.onload = () => {
            URL.revokeObjectURL(url);
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, 1400 / Math.max(img.width, img.height));
            canvas.width = Math.round(img.width * scale);
            canvas.height = Math.round(img.height * scale);
            const ctx = canvas.getContext('2d');
            if (!ctx) return reject(new Error('Canvas ishlamadi'));
            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

            const fontSize = Math.max(24, Math.round(canvas.width / 15));
            ctx.font = `900 ${fontSize}px system-ui, sans-serif`;
            ctx.textAlign = 'center';
            ctx.lineJoin = 'round';
            ctx.lineWidth = Math.max(4, Math.round(fontSize / 7));
            ctx.strokeStyle = 'rgba(15, 23, 42, 0.9)';
            ctx.fillStyle = '#ffffff';

            if (topText) {
                const tx = canvas.width / 2;
                const ty = fontSize + 18;
                ctx.strokeText(topText, tx, ty, canvas.width - 32);
                ctx.fillText(topText, tx, ty, canvas.width - 32);
            }
            if (bottomText) {
                const bx = canvas.width / 2;
                const by = canvas.height - 22;
                ctx.strokeText(bottomText, bx, by, canvas.width - 32);
                ctx.fillText(bottomText, bx, by, canvas.width - 32);
            }

            canvas.toBlob((blob) => {
                if (!blob) return reject(new Error('Rasmni saqlab bo\'lmadi'));
                resolve(new File([blob], 'milo_caption.png', { type: 'image/png' }));
            }, 'image/png');
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Rasmni o\'qib bo\'lmadi'));
        };
        img.src = url;
    });
}

/* ---------------- Post v7 bloklari ---------------- */

function renderPostV7MetaAndMedia(article, post) {
    // 1. Klub belgisi va Vaqt kapsulasi
    if (post.community_name || post.expires_at || post.max_views) {
        const badgesLine = document.createElement('div');
        badgesLine.className = 'badges-row';
        if (post.community_id && post.community_name) {
            const cLink = document.createElement('a');
            cLink.className = 'user-badge-pill';
            cLink.href = `clubs.html?club_id=${post.community_id}`;
            cLink.textContent = `${post.community_icon || '✨'} ${post.community_name}`;
            badgesLine.appendChild(cLink);
        }
        if (post.expires_at) {
            const exp = document.createElement('span');
            exp.className = 'user-badge-pill capsule-pill';
            exp.textContent = `⏳ Muddatli: ${typeof formatDate === 'function' ? formatDate(post.expires_at) : post.expires_at}`;
            badgesLine.appendChild(exp);
        }
        if (post.max_views) {
            const mv = document.createElement('span');
            mv.className = 'user-badge-pill capsule-pill';
            mv.textContent = `Limit: ${post.views_count || 0}/${post.max_views}`;
            badgesLine.appendChild(mv);
        }
        article.appendChild(badgesLine);
    }

    // 2. AMA Anonim Savol-Javob kartasi
    if (post.ama_question_text) {
        const amaCard = document.createElement('div');
        amaCard.className = 'ama-question-card';
        const lbl = document.createElement('div');
        lbl.className = 'ama-card-label';
        lbl.textContent = 'Anonim savol:';
        const qTxt = document.createElement('strong');
        qTxt.textContent = post.ama_question_text;
        amaCard.append(lbl, qTxt);
        article.appendChild(amaCard);
    }
}

function renderPostV7InteractiveBlocks(article, post) {
    // 3. Ovozli post pleyeri
    if (typeof isSafeUploadPath === 'function' && isSafeUploadPath(post.audio_path)) {
        const wrap = document.createElement('div');
        wrap.className = 'audio-post-card';

        const wave = document.createElement('div');
        wave.className = 'v7-waveform';
        for (let i = 0; i < 16; i++) {
            const bar = document.createElement('span');
            bar.style.setProperty('--h', `${30 + ((i * 23) % 65)}%`);
            wave.appendChild(bar);
        }

        const audio = document.createElement('audio');
        audio.className = 'chat-audio';
        audio.controls = true;
        audio.src = post.audio_path;
        audio.dataset.audioTitle = `🎙 @${post.username || 'milo'} ovozli posti`;
        audio.onplay = () => wave.classList.add('playing');
        audio.onpause = () => wave.classList.remove('playing');
        audio.onended = () => wave.classList.remove('playing');

        wrap.append(wave, audio);
        article.appendChild(wrap);
    }

    // 4. Savolli Qulf (Unlock with Answer)
    if (post.has_unlock_secret) {
        const box = document.createElement('div');
        box.className = 'unlock-secret-card';

        const drawUnlocked = (secretText) => {
            box.textContent = '';
            box.classList.add('unlocked');
            const head = document.createElement('strong');
            head.style.display = 'inline-flex';
            head.style.alignItems = 'center';
            head.style.gap = '6px';
            if (typeof createUiIcon === 'function') head.appendChild(createUiIcon('unlock', 'ui-icon-xs'));
            head.appendChild(document.createTextNode('Yashirin matn ochildi:'));
            const body = document.createElement('p');
            body.style.margin = '4px 0 0';
            body.textContent = secretText || '';
            box.append(head, body);
        };

        if (post.is_unlocked && post.unlock_secret_text !== null) {
            drawUnlocked(post.unlock_secret_text);
        } else {
            const qHead = document.createElement('strong');
            qHead.style.display = 'inline-flex';
            qHead.style.alignItems = 'center';
            qHead.style.gap = '6px';
            if (typeof createUiIcon === 'function') qHead.appendChild(createUiIcon('lock', 'ui-icon-xs'));
            qHead.appendChild(document.createTextNode(`Savol: ${post.unlock_question}`));
            const form = document.createElement('form');
            form.className = 'comment-form';
            const inp = document.createElement('input');
            inp.type = 'text';
            inp.placeholder = 'Sirli qismni ochish uchun javob yozing...';
            inp.required = true;
            const btn = document.createElement('button');
            btn.type = 'submit';
            btn.className = 'btn btn-primary btn-sm';
            btn.textContent = 'Ochish';
            form.append(inp, btn);
            box.append(qHead, form);

            form.onsubmit = async (ev) => {
                ev.preventDefault();
                btn.disabled = true;
                try {
                    const res = await apiFetch('posts.php?action=unlock', {
                        method: 'POST',
                        body: JSON.stringify({ post_id: post.id, answer: inp.value.trim() }),
                    });
                    post.is_unlocked = true;
                    post.unlock_secret_text = res.unlock_secret_text;
                    drawUnlocked(res.unlock_secret_text);
                    if (typeof showToast === 'function') showToast(res.message);
                } catch (err) {
                    if (typeof showToast === 'function') showToast(err.message);
                    btn.disabled = false;
                }
            };
        }
        article.appendChild(box);
    }

    // 5. Tarafma-taraf Debat kartasi
    if (post.debate) {
        const dWrap = document.createElement('div');
        dWrap.className = 'debate-card';

        const drawDebate = (d) => {
            dWrap.textContent = '';
            const topic = document.createElement('div');
            topic.className = 'poll-question';
            topic.textContent = d.topic;

            const total = (d.side_a_count || 0) + (d.side_b_count || 0);
            const pctA = total > 0 ? Math.round((d.side_a_count * 100) / total) : 50;
            const pctB = total > 0 ? 100 - pctA : 50;

            const bar = document.createElement('div');
            bar.className = 'debate-meter';
            const fillA = document.createElement('div');
            fillA.className = 'debate-meter-a';
            fillA.style.width = `${pctA}%`;
            const fillB = document.createElement('div');
            fillB.className = 'debate-meter-b';
            fillB.style.width = `${pctB}%`;
            bar.append(fillA, fillB);

            const cols = document.createElement('div');
            cols.className = 'debate-cols';

            const makeCol = (sideKey, label, count, pct, recents) => {
                const col = document.createElement('div');
                col.className = `debate-side${d.my_side === sideKey ? ' active' : ''}`;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = `btn btn-sm ${d.my_side === sideKey ? 'btn-primary' : 'btn-secondary'} btn-block`;
                btn.textContent = `${label} (${count} • ${pct}%)`;
                if (typeof isFeatureOn === 'function' && !isFeatureOn('polls_quiz_enabled')) {
                    btn.disabled = true;
                    btn.title = 'Debat ovoz berish vaqtincha o\'chirilgan';
                }
                btn.onclick = async () => {
                    const arg = typeof window.miloModal !== 'undefined'
                        ? await window.miloModal.prompt({
                            title: `"${label}" tarafi`,
                            message: 'Qisqa dalilingizni yozishingiz mumkin (ixtiyoriy).',
                            placeholder: 'Dalil yoki fikringiz...',
                            defaultValue: d.my_argument || '',
                            multiline: true,
                            confirmLabel: 'Ovoz berish',
                        })
                        : null;
                    if (arg === null) return;
                    btn.disabled = true;
                    try {
                        const res = await apiFetch('posts.php?action=debate_vote', {
                            method: 'POST',
                            body: JSON.stringify({ post_id: post.id, side: sideKey, argument: arg.trim() }),
                        });
                        if (res.debate) drawDebate(res.debate);
                        if (typeof showToast === 'function') showToast(res.message);
                    } catch (err) {
                        if (typeof showToast === 'function') showToast(err.message);
                        btn.disabled = false;
                    }
                };
                col.appendChild(btn);

                (recents || []).forEach((item) => {
                    const note = document.createElement('div');
                    note.className = 'debate-arg-item';
                    note.textContent = `@${item.username}: ${item.argument}`;
                    col.appendChild(note);
                });
                return col;
            };

            cols.append(
                makeCol('A', d.side_a_label, d.side_a_count || 0, pctA, d.recent_a),
                makeCol('B', d.side_b_label, d.side_b_count || 0, pctB, d.recent_b)
            );
            dWrap.append(topic, bar, cols);
        };

        drawDebate(post.debate);
        article.appendChild(dWrap);
    }

    // 6. Thread seriyasi (1/N, 2/N...)
    if (Array.isArray(post.thread_items) && post.thread_items.length > 0) {
        const thBox = document.createElement('div');
        thBox.className = 'thread-series-box';
        const totalParts = post.thread_items.length + 1;
        const header = document.createElement('div');
        header.className = 'muted';
        header.style.fontSize = '0.78rem';
        header.style.fontWeight = '700';
        header.textContent = `Post ipi (1/${totalParts} — ${totalParts} qism)`;
        thBox.appendChild(header);

        post.thread_items.forEach((part) => {
            const item = document.createElement('div');
            item.className = 'thread-series-item';
            const badge = document.createElement('span');
            badge.className = 'muted';
            badge.style.fontSize = '0.74rem';
            badge.textContent = `${part.thread_order}/${totalParts}`;
            const pTxt = document.createElement('p');
            pTxt.className = 'post-content';
            if (typeof renderRichText === 'function') renderRichText(pTxt, part.content);
            else pTxt.textContent = part.content;
            item.append(badge, pTxt);
            thBox.appendChild(item);
        });
        article.appendChild(thBox);
    }
}

/* ---------------- Profil QR & AMA Modallari ---------------- */

function openProfileQrModal(username) {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;

    const url = `${window.location.origin}${window.location.pathname}?username=${encodeURIComponent(username)}`;
    title.textContent = `@${username} QR-kodi`;
    body.textContent = '';

    const wrap = document.createElement('div');
    wrap.className = 'qr-modal-center';
    wrap.appendChild(generateQrSvg(url, 210));

    const linkLbl = document.createElement('div');
    linkLbl.className = 'muted';
    linkLbl.style.fontSize = '0.8rem';
    linkLbl.style.wordBreak = 'break-all';
    linkLbl.textContent = url;

    const copyBtn = document.createElement('button');
    copyBtn.type = 'button';
    copyBtn.className = 'btn btn-primary btn-sm';
    copyBtn.textContent = 'Havolani nusxalash';
    copyBtn.onclick = async () => {
        try {
            await navigator.clipboard.writeText(url);
            if (typeof showToast === 'function') showToast('Havola nusxalandi!');
        } catch {
            if (typeof showToast === 'function') showToast(url);
        }
    };

    wrap.append(linkLbl, copyBtn);
    body.appendChild(wrap);
    modal.classList.remove('hidden');
}

function openAskAmaModal(targetUser) {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;

    title.textContent = `@${targetUser.username} ga anonim savol`;
    body.textContent = '';

    const hint = document.createElement('p');
    hint.className = 'muted';
    hint.textContent = 'Kimligingiz mutlaqo sir saqlanadi.';

    const form = document.createElement('form');
    form.className = 'auth-form';

    const ta = document.createElement('textarea');
    ta.rows = 3;
    ta.maxLength = 500;
    ta.placeholder = 'Savolingizni yozing (4-500 belgi)...';
    ta.required = true;

    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.className = 'btn btn-primary btn-sm';
    submit.textContent = 'Anonim yuborish';

    form.append(ta, submit);
    body.append(hint, form);
    modal.classList.remove('hidden');

    form.onsubmit = async (e) => {
        e.preventDefault();
        submit.disabled = true;
        try {
            const res = await apiFetch('ama.php?action=ask', {
                method: 'POST',
                body: JSON.stringify({ recipient_id: targetUser.id, question_text: ta.value.trim() }),
            });
            modal.classList.add('hidden');
            if (typeof showToast === 'function') showToast(res.message);
        } catch (err) {
            if (typeof showToast === 'function') showToast(err.message);
            submit.disabled = false;
        }
    };
}

async function openAmaInboxModal(userId) {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;

    title.textContent = 'Anonim Savol-Javob (AMA)';
    if (typeof createSkeletonRows === 'function') {
        body.replaceChildren(createSkeletonRows(2));
    } else {
        body.textContent = '';
    }
    modal.classList.remove('hidden');

    try {
        const res = await apiFetch(`ama.php?user_id=${userId}`);
        body.textContent = '';

        const inbox = Array.isArray(res.inbox) ? res.inbox : [];
        if (inbox.length === 0) {
            if (typeof createEmptyState === 'function') {
                body.appendChild(createEmptyState({
                    icon: 'mail',
                    title: 'Javobsiz savollar yo\'q',
                    subtitle: 'Profil havolangizni ulashing va anonim savollar oling.',
                    compact: true,
                }));
            }
        } else {
            inbox.forEach((q) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                row.style.flexDirection = 'column';
                row.style.alignItems = 'stretch';

                const qEl = document.createElement('strong');
                qEl.textContent = q.question_text;

                const inp = document.createElement('input');
                inp.type = 'text';
                inp.placeholder = 'Javobingizni yozing...';
                inp.style.padding = '8px 10px';
                inp.style.borderRadius = '8px';
                inp.style.border = '1px solid var(--border)';
                inp.style.background = 'var(--surface)';
                inp.style.color = 'var(--text)';

                const act = document.createElement('div');
                act.className = 'admin-row-actions';

                const postBtn = document.createElement('button');
                postBtn.type = 'button';
                postBtn.className = 'btn btn-primary btn-xs';
                postBtn.textContent = 'Javob + Lentaga post';
                postBtn.onclick = async () => {
                    const ans = inp.value.trim();
                    if (!ans) return;
                    postBtn.disabled = true;
                    try {
                        const r = await apiFetch('ama.php?action=answer', {
                            method: 'POST',
                            body: JSON.stringify({ ama_id: q.id, answer_text: ans, publish_post: true }),
                        });
                        row.remove();
                        if (typeof showToast === 'function') showToast(r.message);
                        if (r.post && typeof loadProfileData === 'function') loadProfileData(true);
                    } catch (err) {
                        if (typeof showToast === 'function') showToast(err.message);
                        postBtn.disabled = false;
                    }
                };

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('ama.php?action=delete', {
                        method: 'POST',
                        body: JSON.stringify({ ama_id: q.id }),
                    });
                    row.remove();
                };

                act.append(postBtn, delBtn);
                row.append(qEl, inp, act);
                body.appendChild(row);
            });
        }
    } catch (err) {
        if (typeof showToast === 'function') showToast(err.message);
    }
}

/* ---------------- Qiziqish Klublari (clubs.html) ---------------- */

async function initClubsPage() {
    if (typeof initAuthenticatedShell !== 'function') return;
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (typeof isFeatureOn === 'function' && !isFeatureOn('clubs_enabled') && typeof renderDisabledFeaturePage === 'function') {
        renderDisabledFeaturePage('.shell-content', 'Klublar o\'chirilgan', 'Administrator klublar bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const listEl = document.getElementById('clubsList');
    const searchInput = document.getElementById('clubSearchInput');
    const catTabs = document.querySelectorAll('#clubCategoryTabs .tab-btn');
    const createForm = document.getElementById('createClubForm');
    const openCreateBtn = document.getElementById('openCreateClubBtn');
    const detailSection = document.getElementById('clubDetailSection');
    const clubsLobby = document.getElementById('clubsLobbySection');
    const backBtn = document.getElementById('backToClubsBtn');

    let activeCategory = 'all';
    let activeClub = null;

    if (openCreateBtn && createForm) {
        openCreateBtn.onclick = () => createForm.classList.toggle('hidden');
    }

    const loadClubs = async () => {
        if (!listEl) return;
        if (typeof createSkeletonRows === 'function') {
            listEl.replaceChildren(createSkeletonRows(3));
        }
        try {
            const q = searchInput ? searchInput.value.trim() : '';
            const res = await apiFetch(`clubs.php?category=${encodeURIComponent(activeCategory)}&q=${encodeURIComponent(q)}`);
            listEl.textContent = '';
            const clubs = Array.isArray(res.clubs) ? res.clubs : [];
            if (clubs.length === 0) {
                if (typeof createEmptyState === 'function') {
                    listEl.appendChild(createEmptyState({
                        icon: 'users',
                        title: 'Klublar topilmadi',
                        subtitle: 'Bu yo\'nalishda hali klublar yo\'q. Birinchi klubni o\'zingiz oching.',
                        compact: true,
                    }));
                }
                return;
            }
        clubs.forEach((c) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = `${c.icon_emoji} ${c.name}`;
            const meta = document.createElement('div');
            meta.className = 'muted';
            meta.style.fontSize = '0.82rem';
            meta.textContent = `${c.members_count} a'zo • ${c.posts_count} post • #${c.category}`;
            const desc = document.createElement('div');
            desc.style.fontSize = '0.86rem';
            desc.textContent = c.description || '';
            info.append(title, meta, desc);

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';

            const joinBtn = document.createElement('button');
            joinBtn.type = 'button';
            joinBtn.className = c.is_member ? 'btn btn-secondary btn-xs' : 'btn btn-primary btn-xs';
            joinBtn.textContent = c.is_member ? 'A\'zosiz' : '+ Qo\'shilish';
            joinBtn.onclick = async () => {
                joinBtn.disabled = true;
                try {
                    const r = await apiFetch('clubs.php?action=join', {
                        method: 'POST',
                        body: JSON.stringify({ community_id: c.id }),
                    });
                    c.is_member = Boolean(r.joined);
                    joinBtn.textContent = c.is_member ? 'A\'zosiz' : '+ Qo\'shilish';
                    joinBtn.className = c.is_member ? 'btn btn-secondary btn-xs' : 'btn btn-primary btn-xs';
                    meta.textContent = `${r.members_count} a'zo • ${c.posts_count} post • #${c.category}`;
                } catch (err) {
                    showToast(err.message);
                } finally {
                    joinBtn.disabled = false;
                }
            };

            const openBtn = document.createElement('button');
            openBtn.type = 'button';
            openBtn.className = 'btn btn-ghost btn-xs';
            openBtn.textContent = 'Ochish';
            openBtn.onclick = () => openClubDetail(c.id);

            acts.append(joinBtn, openBtn);
            row.append(info, acts);
            listEl.appendChild(row);
        });
        } catch (err) {
            if (typeof createErrorState === 'function') {
                listEl.replaceChildren(createErrorState({
                    title: 'Klublarni yuklab bo\'lmadi',
                    subtitle: err.message,
                    onRetry: loadClubs,
                    compact: true,
                }));
            }
            if (typeof showToast === 'function') showToast(err.message);
        }
    };

    const openClubDetail = async (clubId) => {
        const res = await apiFetch(`clubs.php?id=${clubId}`);
        activeClub = res.club;
        clubsLobby.classList.add('hidden');
        detailSection.classList.remove('hidden');

        document.getElementById('clubDetailTitle').textContent = `${activeClub.icon_emoji} ${activeClub.name}`;
        document.getElementById('clubDetailMeta').textContent = `@${activeClub.owner_username} • ${activeClub.members_count} a'zo • #${activeClub.category}`;
        document.getElementById('clubDetailDesc').textContent = activeClub.description || '';
        const rulesBox = document.getElementById('clubRulesBox');
        if (activeClub.rules) {
            rulesBox.textContent = `Klub qoidalari: ${activeClub.rules}`;
            rulesBox.classList.remove('hidden');
        } else {
            rulesBox.classList.add('hidden');
        }

        const joinBtn = document.getElementById('clubDetailJoinBtn');
        const postForm = document.getElementById('clubPostForm');
        const syncClubBtn = () => {
            joinBtn.textContent = activeClub.is_member ? 'Klubdan chiqish' : '+ Qo\'shilish';
            postForm.classList.toggle('hidden', !activeClub.is_member);
        };
        syncClubBtn();
        joinBtn.onclick = async () => {
            try {
                const r = await apiFetch('clubs.php?action=join', {
                    method: 'POST',
                    body: JSON.stringify({ community_id: activeClub.id }),
                });
                activeClub.is_member = Boolean(r.joined);
                syncClubBtn();
            } catch (err) {
                showToast(err.message);
            }
        };

        const postsRes = await apiFetch(`posts.php?feed=all&community_id=${clubId}&limit=20&offset=0`);
        const feedEl = document.getElementById('clubPostsFeed');
        feedEl.textContent = '';
        (postsRes.posts || []).forEach((p) => feedEl.appendChild(createPostElement(p)));

        postForm.onsubmit = async (ev) => {
            ev.preventDefault();
            const inp = document.getElementById('clubPostInput');
            const content = inp.value.trim();
            if (!content) return;
            const fd = new FormData();
            fd.append('content', content);
            fd.append('community_id', String(activeClub.id));
            try {
                const cr = await apiFetch('posts.php', { method: 'POST', body: fd });
                inp.value = '';
                feedEl.prepend(createPostElement(cr.post));
                showToast('Klubga post joylandi!');
            } catch (err) {
                showToast(err.message);
            }
        };
    };

    if (backBtn) {
        backBtn.onclick = () => {
            activeClub = null;
            detailSection.classList.add('hidden');
            clubsLobby.classList.remove('hidden');
            loadClubs();
        };
    }

    catTabs.forEach((b) => {
        b.onclick = () => {
            activeCategory = b.dataset.cat || 'all';
            catTabs.forEach((t) => t.classList.toggle('active', t === b));
            loadClubs();
        };
    });

    if (searchInput) {
        searchInput.addEventListener('input', () => loadClubs());
    }

    if (createForm) {
        createForm.onsubmit = async (ev) => {
            ev.preventDefault();
            const payload = {
                name: document.getElementById('clubNameInput').value.trim(),
                description: document.getElementById('clubDescInput').value.trim(),
                rules: document.getElementById('clubRulesInput').value.trim(),
                category: document.getElementById('clubCategorySelect').value,
                icon_emoji: document.getElementById('clubEmojiInput').value.trim() || '✨',
            };
            try {
                const r = await apiFetch('clubs.php?action=create', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                createForm.reset();
                createForm.classList.add('hidden');
                showToast(r.message);
                await loadClubs();
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const params = new URLSearchParams(window.location.search);
    const initialClub = Number(params.get('club_id') || 0);
    if (initialClub > 0) {
        await openClubDetail(initialClub);
    } else {
        await loadClubs();
    }
}
