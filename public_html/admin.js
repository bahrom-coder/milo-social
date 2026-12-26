'use strict';

const adminState = {
    activeTab: 'overview',
    meId: 0,
    stats: null,
    settings: null,
    health: null,
    pulseTimer: null,
};

async function initAdminDashboardPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;

    if (me.role !== 'admin') {
        showToast('Faqat administratorlar uchun ruxsat etilgan');
        setTimeout(() => window.location.replace('index.html'), 900);
        return;
    }

    adminState.meId = Number(me.id || 0);
    bindAdminUiEvents();
    await loadAdminOverview();
}

function bindAdminUiEvents() {
    document.querySelectorAll('[data-admin-tab]').forEach((btn) => {
        btn.addEventListener('click', () => switchAdminTab(btn.dataset.adminTab));
    });

    const refreshBtn = document.getElementById('adminRefreshAllBtn');
    if (refreshBtn) {
        refreshBtn.addEventListener('click', () => reloadActiveAdminTab());
    }

    const pulseBtn = document.getElementById('adminLivePulseBtn');
    if (pulseBtn) {
        pulseBtn.addEventListener('click', toggleAdminLivePulse);
    }

    const gsBtn = document.getElementById('adminGlobalSearchBtn');
    const gsInput = document.getElementById('adminGlobalSearchInput');
    if (gsBtn) gsBtn.addEventListener('click', runAdminGlobalSearch);
    if (gsInput) {
        gsInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                runAdminGlobalSearch();
            }
        });
    }

    const qNewUser = document.getElementById('adminQuickNewUser');
    if (qNewUser) qNewUser.addEventListener('click', openCreateUserModal);
    const qNewPromo = document.getElementById('adminQuickNewPromo');
    if (qNewPromo) qNewPromo.addEventListener('click', () => switchAdminTab('promos'));
    const qSpam = document.getElementById('adminQuickSpamScan');
    if (qSpam) qSpam.addEventListener('click', async () => {
        await switchAdminTab('content');
        await runAdminSpamScan();
    });
    const qClean = document.getElementById('adminQuickCleanup');
    if (qClean) qClean.addEventListener('click', runAdminCleanupSystem);

    const spamBtn = document.getElementById('adminSpamScanBtn');
    if (spamBtn) spamBtn.addEventListener('click', runAdminSpamScan);

    const promoForm = document.getElementById('adminCreatePromoForm');
    if (promoForm) {
        promoForm.addEventListener('submit', handleCreatePromoSubmit);
    }

    const jumpAuditBtn = document.getElementById('adminJumpAuditBtn');
    if (jumpAuditBtn) {
        jumpAuditBtn.addEventListener('click', () => switchAdminTab('settings'));
    }

    const repBtn = document.getElementById('adminReportFilterBtn');
    if (repBtn) repBtn.addEventListener('click', loadAdminReports);
    const repStatus = document.getElementById('adminReportStatusFilter');
    if (repStatus) repStatus.addEventListener('change', loadAdminReports);
    const repSearch = document.getElementById('adminReportSearch');
    if (repSearch) repSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminReports(); });

    const usrBtn = document.getElementById('adminUserFilterBtn');
    if (usrBtn) usrBtn.addEventListener('click', loadAdminUsers);
    const usrFilter = document.getElementById('adminUserFilter');
    if (usrFilter) usrFilter.addEventListener('change', loadAdminUsers);
    const usrSearch = document.getElementById('adminUserSearch');
    if (usrSearch) usrSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminUsers(); });
    const createUserBtn = document.getElementById('adminCreateUserBtn');
    if (createUserBtn) createUserBtn.addEventListener('click', openCreateUserModal);
    const refreshVerifBtn = document.getElementById('adminRefreshVerifBtn');
    if (refreshVerifBtn) refreshVerifBtn.addEventListener('click', loadAdminVerificationRequests);
    const exportUsersBtn = document.getElementById('adminExportUsersBtn');
    if (exportUsersBtn) exportUsersBtn.addEventListener('click', () => downloadAdminCsv('users'));

    const postBtn = document.getElementById('adminPostFilterBtn');
    if (postBtn) postBtn.addEventListener('click', loadAdminContent);
    const postFilter = document.getElementById('adminPostStatusFilter');
    if (postFilter) postFilter.addEventListener('change', loadAdminContent);
    const postSearch = document.getElementById('adminPostSearch');
    if (postSearch) postSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminContent(); });
    const cmtBtn = document.getElementById('adminCommentFilterBtn');
    if (cmtBtn) cmtBtn.addEventListener('click', loadAdminComments);
    const cmtSearch = document.getElementById('adminCommentSearch');
    if (cmtSearch) cmtSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminComments(); });

    const commBtn = document.getElementById('adminCommunityFilterBtn');
    if (commBtn) commBtn.addEventListener('click', loadAdminCommunities);
    const commSearch = document.getElementById('adminCommunitySearch');
    if (commSearch) commSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminCommunities(); });
    const commKindFilter = document.getElementById('adminGroupKindFilter');
    if (commKindFilter) commKindFilter.addEventListener('change', loadAdminCommunities);
    const createOffGroupBtn = document.getElementById('adminCreateOfficialGroupBtn');
    if (createOffGroupBtn) createOffGroupBtn.addEventListener('click', openCreateOfficialGroupModal);

    const payBtn = document.getElementById('adminPayFilterBtn');
    if (payBtn) payBtn.addEventListener('click', loadAdminPayments);
    const payProv = document.getElementById('adminPayProviderFilter');
    if (payProv) payProv.addEventListener('change', loadAdminPayments);
    const payStat = document.getElementById('adminPayStatusFilter');
    if (payStat) payStat.addEventListener('change', loadAdminPayments);
    const paySearch = document.getElementById('adminPaySearch');
    if (paySearch) paySearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminPayments(); });
    const exportPayBtn = document.getElementById('adminExportPaymentsBtn');
    if (exportPayBtn) exportPayBtn.addEventListener('click', () => downloadAdminCsv('payments'));

    const payoutFilterBtn = document.getElementById('adminPayoutFilterBtn');
    if (payoutFilterBtn) payoutFilterBtn.addEventListener('click', loadAdminPayouts);
    const payoutStatusEl = document.getElementById('adminPayoutStatusFilter');
    if (payoutStatusEl) payoutStatusEl.addEventListener('change', loadAdminPayouts);

    const enableAllFeatBtn = document.getElementById('adminEnableAllFeaturesBtn');
    if (enableAllFeatBtn) enableAllFeatBtn.addEventListener('click', () => setAllAdminFeatures(true));
    const disableAllFeatBtn = document.getElementById('adminDisableAllFeaturesBtn');
    if (disableAllFeatBtn) disableAllFeatBtn.addEventListener('click', () => setAllAdminFeatures(false));

    const cleanupBtn = document.getElementById('adminCleanupSystemBtn');
    if (cleanupBtn) cleanupBtn.addEventListener('click', runAdminCleanupSystem);
    const loadOtpBtn = document.getElementById('adminLoadOtpBtn');
    if (loadOtpBtn) loadOtpBtn.addEventListener('click', loadAdminSmsOtps);
    const auditBtn = document.getElementById('adminAuditFilterBtn');
    if (auditBtn) auditBtn.addEventListener('click', loadAdminAuditOnly);
    const auditType = document.getElementById('adminAuditTypeFilter');
    if (auditType) auditType.addEventListener('change', loadAdminAuditOnly);
    const auditSearch = document.getElementById('adminAuditSearch');
    if (auditSearch) auditSearch.addEventListener('keydown', (e) => { if (e.key === 'Enter') loadAdminAuditOnly(); });
    const exportAuditBtn = document.getElementById('adminExportAuditBtn');
    if (exportAuditBtn) exportAuditBtn.addEventListener('click', () => downloadAdminCsv('audit'));

    const settingsForm = document.getElementById('adminSettingsForm');
    if (settingsForm) {
        settingsForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            try {
                const payload = {
                    registration_enabled: Boolean(document.getElementById('setRegEnabled')?.checked),
                    donations_enabled: Boolean(document.getElementById('setDonationsEnabled')?.checked),
                    live_enabled: Boolean(document.getElementById('setLiveEnabled')?.checked),
                    maintenance_mode: Boolean(document.getElementById('setMaintenanceMode')?.checked),
                    phone_auth_mode: document.getElementById('setPhoneAuthMode')?.value || 'direct',
                    banned_words: (document.getElementById('setBannedWords')?.value || '').trim(),
                    site_announcement: (document.getElementById('setSiteAnnouncement')?.value || '').trim(),
                };
                const res = await apiFetch('admin.php?action=save_settings', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                adminState.settings = res.settings || null;
                renderAdminFlagsSummary(adminState.settings);
                showToast(res.message || 'Sozlamalar saqlandi');
                await loadAdminSettingsAndAudit();
            } catch (err) {
                showToast(err.message);
            }
        });
    }

    const broadcastForm = document.getElementById('adminBroadcastForm');
    if (broadcastForm) {
        broadcastForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const targetEl = document.getElementById('adminBroadcastTarget');
            const txtEl = document.getElementById('adminBroadcastText');
            const bannerEl = document.getElementById('adminBroadcastBanner');
            const message = (txtEl?.value || '').trim();
            const targetUsername = (targetEl?.value || '').trim();
            if (message.length < 3) {
                showToast('Kamida 3 ta belgi kiriting');
                return;
            }
            try {
                const res = await apiFetch('admin.php?action=broadcast_notification', {
                    method: 'POST',
                    body: JSON.stringify({
                        message,
                        target_username: targetUsername,
                        set_banner: Boolean(bannerEl?.checked) && !targetUsername,
                    }),
                });
                if (txtEl) txtEl.value = '';
                if (targetEl) targetEl.value = '';
                showToast(res.message || 'Yuborildi');
                await loadAdminSettingsAndAudit();
            } catch (err) {
                showToast(err.message);
            }
        });
    }

    const closeModalBtn = document.getElementById('closeAdminModalBtn');
    const modal = document.getElementById('adminActionModal');
    if (closeModalBtn && modal) {
        closeModalBtn.addEventListener('click', () => modal.classList.add('hidden'));
        modal.addEventListener('click', (e) => {
            if (e.target === modal) modal.classList.add('hidden');
        });
    }
}

async function switchAdminTab(tab) {
    adminState.activeTab = tab;
    const paneMap = {
        overview: 'adminPaneOverview',
        reports: 'adminPaneReports',
        users: 'adminPaneUsers',
        content: 'adminPaneContent',
        streams: 'adminPaneStreams',
        communities: 'adminPaneCommunities',
        payments: 'adminPanePayments',
        payouts: 'adminPanePayouts',
        promos: 'adminPanePromos',
        features: 'adminPaneFeatures',
        settings: 'adminPaneSettings',
    };

    document.querySelectorAll('[data-admin-tab]').forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.adminTab === tab);
    });
    Object.entries(paneMap).forEach(([k, id]) => {
        const el = document.getElementById(id);
        if (el) el.classList.toggle('hidden', k !== tab);
    });

    await reloadActiveAdminTab();
}

async function reloadActiveAdminTab() {
    switch (adminState.activeTab) {
        case 'overview':
            await loadAdminOverview();
            break;
        case 'reports':
            await loadAdminReports();
            break;
        case 'users':
            await Promise.all([loadAdminUsers(), loadAdminVerificationRequests()]);
            break;
        case 'content':
            await loadAdminContent();
            break;
        case 'streams':
            await loadAdminStreams();
            break;
        case 'communities':
            await loadAdminCommunities();
            break;
        case 'payments':
            await loadAdminPayments();
            break;
        case 'payouts':
            await loadAdminPayouts();
            break;
        case 'promos':
            await loadAdminPromosAndGifts();
            break;
        case 'features':
            await loadAdminFeaturesPanel();
            break;
        case 'settings':
            await loadAdminSettingsAndAudit();
            break;
        default:
            await loadAdminOverview();
    }
}

function formatAdminUzs(num) {
    return `${Number(num || 0).toLocaleString('uz-UZ')} so'm`;
}

function createEmptyNote(text) {
    if (typeof createEmptyState === 'function') {
        return createEmptyState({
            icon: 'sparkles',
            title: text || 'Ma\'lumot topilmadi',
            compact: true,
        });
    }
    const p = document.createElement('p');
    p.className = 'muted';
    p.textContent = text;
    return p;
}

function renderStatGrid(containerId, pairs) {
    const el = document.getElementById(containerId);
    if (!el) return;
    el.textContent = '';
    pairs.forEach(([label, val, tone]) => {
        const box = document.createElement('div');
        box.className = `admin-stat-box${tone ? ' tone-' + tone : ''}`;
        const strong = document.createElement('strong');
        strong.textContent = String(val);
        const span = document.createElement('div');
        span.className = 'muted';
        span.textContent = label;
        box.append(strong, span);
        el.appendChild(box);
    });
}

function renderAdminFlagsSummary(settings) {
    const wrap = document.getElementById('adminFlagsSummary');
    if (!wrap || !settings) return;
    wrap.textContent = '';
    const items = [
        ['Ro\'yxatdan o\'tish', settings.registration_enabled === '1'],
        ['Postlar', (settings.posts_create_enabled ?? '1') === '1'],
        ['Reels', (settings.reels_enabled ?? '1') === '1'],
        ['Xabarlar', (settings.messages_enabled ?? '1') === '1'],
        ['Donat & Gift', settings.donations_enabled === '1'],
        ['Jonli Efir', settings.live_enabled === '1'],
    ];
    if (settings.maintenance_mode === '1') {
        items.push(['Texnik rejim', false]);
    }
    items.forEach(([label, on]) => {
        const pill = document.createElement('span');
        pill.className = `admin-pill ${on ? 'ok' : 'off'}`;
        pill.textContent = `${on ? '●' : '○'} ${label}`;
        wrap.appendChild(pill);
    });
}

function toggleAdminLivePulse() {
    const btn = document.getElementById('adminLivePulseBtn');
    if (adminState.pulseTimer) {
        clearInterval(adminState.pulseTimer);
        adminState.pulseTimer = null;
        if (btn) {
            btn.textContent = 'Auto: O\'chiq';
            btn.classList.remove('active');
        }
        showToast('Avtomatik yangilash to\'xtatildi');
    } else {
        adminState.pulseTimer = setInterval(() => {
            if (!document.hidden) reloadActiveAdminTab();
        }, 15000);
        if (btn) {
            btn.textContent = 'Live Pulse (15s)';
            btn.classList.add('active');
        }
        showToast('Avtomatik yangilash yoqildi (har 15 soniya)');
    }
}

async function runAdminGlobalSearch() {
    const inp = document.getElementById('adminGlobalSearchInput');
    const box = document.getElementById('adminGlobalSearchResults');
    if (!inp || !box) return;
    const q = inp.value.trim();
    if (q.length < 2) {
        box.classList.add('hidden');
        showToast('Kamida 2 ta belgi kiriting');
        return;
    }
    try {
        const res = await apiFetch(`admin.php?action=global_search&q=${encodeURIComponent(q)}`);
        box.textContent = '';
        box.classList.remove('hidden');

        const head = document.createElement('div');
        head.className = 'dropdown-header';
        const ttl = document.createElement('strong');
        ttl.textContent = `"${q}" bo'yicha tezkor natijalar`;
        const cls = document.createElement('button');
        cls.type = 'button';
        cls.className = 'btn btn-ghost btn-xs';
        cls.textContent = '× Yopish';
        cls.onclick = () => box.classList.add('hidden');
        head.append(ttl, cls);
        box.appendChild(head);

        const users = res.users || [];
        const posts = res.posts || [];
        const orders = res.orders || [];
        const promos = res.promos || [];

        if (!users.length && !posts.length && !orders.length && !promos.length) {
            box.appendChild(createEmptyNote('Hech narsa topilmadi.'));
            return;
        }

        users.forEach((u) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const span = document.createElement('span');
            span.textContent = `@${u.username} (${u.role}) • ${formatAdminUzs(u.wallet_balance_uzs)}${u.is_banned ? ' [BAN]' : ''}`;
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-secondary btn-xs';
            b.textContent = 'Profil';
            b.onclick = () => openUserDetailModal(u.id);
            row.append(span, b);
            box.appendChild(row);
        });

        posts.forEach((p) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const span = document.createElement('span');
            span.textContent = `Post #${p.id} (@${p.username}): ${String(p.content || '').slice(0, 75)}`;
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-ghost btn-xs';
            b.textContent = 'Postlar tabiga';
            b.onclick = () => {
                const sInp = document.getElementById('adminPostSearch');
                if (sInp) sInp.value = p.username;
                box.classList.add('hidden');
                switchAdminTab('content');
            };
            row.append(span, b);
            box.appendChild(row);
        });

        orders.forEach((o) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const span = document.createElement('span');
            span.textContent = `${o.order_code} • @${o.username} • ${formatAdminUzs(o.amount_uzs)} [${o.status}]`;
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-ghost btn-xs';
            b.textContent = 'Moliya tabiga';
            b.onclick = () => {
                const pInp = document.getElementById('adminPaySearch');
                if (pInp) pInp.value = o.order_code;
                box.classList.add('hidden');
                switchAdminTab('payments');
            };
            row.append(span, b);
            box.appendChild(row);
        });

        promos.forEach((pr) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const span = document.createElement('span');
            span.textContent = `Promo ${pr.code} (${pr.used_count}/${pr.max_uses}) • ${formatAdminUzs(pr.reward_uzs)} + ${pr.reward_coins} Tanga`;
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-ghost btn-xs';
            b.textContent = 'Promo tabiga';
            b.onclick = () => {
                box.classList.add('hidden');
                switchAdminTab('promos');
            };
            row.append(span, b);
            box.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

async function downloadAdminCsv(type) {
    try {
        const res = await apiFetch(`admin.php?action=export_csv&type=${encodeURIComponent(type)}`);
        const blob = new Blob([res.csv || ''], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = res.filename || `milo_${type}.csv`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        showToast(`${res.filename || 'CSV'} yuklab olindi`);
    } catch (err) {
        showToast(err.message);
    }
}

function renderAnalytics7d(days) {
    const el = document.getElementById('adminAnalytics7d');
    if (!el) return;
    el.textContent = '';
    if (!Array.isArray(days) || days.length === 0) {
        el.appendChild(createEmptyNote('7 kunlik statistika mavjud emas.'));
        return;
    }

    const legend = document.createElement('div');
    legend.className = 'admin-chart-legend';
    [['Foydalanuvchi', '#10b981'], ['Post', '#2563eb'], ['Tushum/Donat', '#f59e0b']].forEach(([lbl, col]) => {
        const item = document.createElement('span');
        item.className = 'admin-legend-item';
        const dot = document.createElement('span');
        dot.className = 'admin-legend-dot';
        dot.style.background = col;
        item.append(dot, document.createTextNode(lbl));
        legend.appendChild(item);
    });
    el.appendChild(legend);

    const colsWrap = document.createElement('div');
    colsWrap.className = 'admin-chart-columns';
    const maxCount = Math.max(1, ...days.map((d) => Math.max(Number(d.new_users || 0), Number(d.new_posts || 0))));
    const maxMoney = Math.max(1, ...days.map((d) => Number(d.donations_uzs || 0) + Number(d.revenue_uzs || 0)));

    days.forEach((d) => {
        const col = document.createElement('div');
        col.className = 'admin-chart-col';
        const uCnt = Number(d.new_users || 0);
        const pCnt = Number(d.new_posts || 0);
        const rev = Number(d.donations_uzs || 0) + Number(d.revenue_uzs || 0);
        col.title = `${d.date}: +${uCnt} user, +${pCnt} post, ${formatAdminUzs(rev)}`;

        const bars = document.createElement('div');
        bars.className = 'admin-chart-bars';

        const mkBar = (pct, cls) => {
            const b = document.createElement('div');
            b.className = `admin-chart-bar ${cls}`;
            b.style.height = `${pct > 0 ? Math.max(8, Math.round(pct)) : 3}%`;
            return b;
        };
        bars.append(
            mkBar((uCnt / maxCount) * 100, 'bar-users'),
            mkBar((pCnt / maxCount) * 100, 'bar-posts'),
            mkBar((rev / maxMoney) * 100, 'bar-rev')
        );

        const dateLbl = document.createElement('small');
        dateLbl.className = 'muted';
        dateLbl.textContent = String(d.date).slice(5);

        const valLbl = document.createElement('small');
        valLbl.style.fontWeight = '700';
        valLbl.style.fontSize = '0.68rem';
        valLbl.textContent = `${uCnt}/${pCnt}`;

        col.append(bars, valLbl, dateLbl);
        colsWrap.appendChild(col);
    });
    el.appendChild(colsWrap);
}

function renderTopCreators(creators) {
    const el = document.getElementById('adminTopCreators');
    if (!el) return;
    el.textContent = '';
    if (!Array.isArray(creators) || creators.length === 0) {
        el.appendChild(createEmptyNote('Hozircha mualliflar ma\'lumoti yo\'q.'));
        return;
    }
    creators.forEach((c, idx) => {
        const row = document.createElement('div');
        row.className = 'admin-row';
        const left = document.createElement('div');
        const t = document.createElement('strong');
        t.textContent = `${idx + 1}. @${c.username}${c.role === 'admin' ? ' (Admin)' : ''}`;
        const s = document.createElement('div');
        s.className = 'muted';
        s.textContent = `${c.posts_count} post • ${c.karma_points} Karma • ${formatAdminUzs((c.donations_uzs || 0) + (c.gifts_uzs || 0))}`;
        left.append(t, s);

        const viewBtn = document.createElement('button');
        viewBtn.type = 'button';
        viewBtn.className = 'btn btn-ghost btn-xs';
        viewBtn.textContent = 'Ko\'rish';
        viewBtn.onclick = () => openUserDetailModal(c.id);
        row.append(left, viewBtn);
        el.appendChild(row);
    });
}

function renderAdminHealth(health) {
    if (!health) return;
    renderStatGrid('adminHealthGrid', [
        ['PHP / MySQL', `${health.php_version || '?'} / ${String(health.mysql_version || '').split('-')[0]}`, 'primary'],
        ['Uploads papkasi', `${health.uploads_files_count || 0} fayl (${health.uploads_mb || 0} MB)`, ''],
        ['Faol seanslar', health.active_tokens_count || 0, 'ok'],
        ['Muddati o\'tgan seans/OTP', `${health.expired_tokens_count || 0} / ${health.expired_otps_count || 0}`, (health.expired_tokens_count || 0) > 20 ? 'danger' : ''],
        ['Payme / Click rejim', health.payment_sandbox ? 'Sandbox (Test)' : 'Production', health.payment_sandbox ? 'primary' : 'ok'],
        ['SMS Gateway', health.has_sms_gateway ? `${health.sms_provider} (Tayyor)` : `${health.sms_provider} (Local)`, ''],
    ]);
}

async function loadAdminOverview() {
    try {
        const res = await apiFetch('admin.php?action=dashboard');
        const st = res.stats || {};
        adminState.stats = st;
        adminState.settings = res.settings || null;
        adminState.health = res.health || null;
        renderAdminFlagsSummary(adminState.settings);

        const openBadge = document.getElementById('adminOpenReportsBadge');
        if (openBadge) {
            const cnt = Number(st.open_reports_count || 0);
            openBadge.textContent = String(cnt);
            openBadge.classList.toggle('hidden', cnt <= 0);
        }

        renderStatGrid('adminStatsGrid', [
            ['Foydalanuvchilar', st.users_count || 0, 'primary'],
            ['Aktiv (24 soat)', st.active_24h_count || 0, 'ok'],
            ['Bloklanganlar', st.banned_users_count || 0, 'danger'],
            ['Ochiq shikoyatlar', st.open_reports_count || 0, (st.open_reports_count || 0) > 0 ? 'danger' : ''],
            ['Postlar', st.posts_count || 0, ''],
            ['Izohlar', st.comments_count || 0, ''],
            ['Jonli efirlar', `${st.active_streams_count || 0} (PvP: ${st.pvp_streams_count || 0})`, 'primary'],
            ['Audio xonalar', st.active_spaces_count || 0, ''],
            ['Klublar', st.clubs_count || 0, ''],
            ['Guruh / Kanallar', `${st.groups_count || 0} / ${st.channels_count || 0}`, ''],
            ['To\'lovlar tushumi', formatAdminUzs(st.paid_revenue_uzs || 0), 'ok'],
            ['Donat + Gift', formatAdminUzs((st.donations_total_uzs || 0) + (st.gifts_total_uzs || 0)), 'ok'],
        ]);

        renderAnalytics7d(res.analytics_7d || []);
        renderTopCreators(res.top_creators || []);
        renderAuditList('adminOverviewAuditList', res.audit_logs || []);
        renderAdminHealth(res.health || null);
    } catch (err) {
        showToast(err.message);
    }
}

function renderAuditList(containerId, logs) {
    const el = document.getElementById(containerId);
    if (!el) return;
    el.textContent = '';
    if (!logs.length) {
        el.appendChild(createEmptyNote('Hozircha audit yozuvlari yo\'q.'));
        return;
    }
    logs.forEach((log) => {
        const row = document.createElement('div');
        row.className = 'admin-row';
        const left = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = `@${log.admin_username} → ${log.action_type} (${log.target_type} #${log.target_id})`;
        const sub = document.createElement('div');
        sub.className = 'muted';
        const detText = log.details ? ` • ${JSON.stringify(log.details)}` : '';
        sub.textContent = `${formatDate(log.created_at)} • IP: ${log.ip_address || '-'}${detText}`;
        left.append(title, sub);
        row.appendChild(left);
        el.appendChild(row);
    });
}

async function loadAdminReports() {
    const list = document.getElementById('adminReportsList');
    if (!list) return;
    try {
        const status = document.getElementById('adminReportStatusFilter')?.value || 'all';
        const q = (document.getElementById('adminReportSearch')?.value || '').trim();
        const res = await apiFetch(`admin.php?action=reports&status=${encodeURIComponent(status)}&q=${encodeURIComponent(q)}`);
        const reports = res.reports || [];
        list.textContent = '';
        if (!reports.length) {
            list.appendChild(createEmptyNote('Shikoyatlar topilmadi.'));
            return;
        }
        reports.forEach((r) => {
            const row = document.createElement('div');
            row.className = 'admin-row';

            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = `#${r.id} [${r.status}] ${String(r.target_type).toUpperCase()} #${r.target_id} — @${r.reporter_username}`;
            const body = document.createElement('p');
            body.className = 'comment-body';
            body.textContent = `Sabab: ${r.reason} | Mazmun: ${r.target_preview}`;
            const meta = document.createElement('div');
            meta.className = 'muted';
            meta.textContent = formatDate(r.created_at);
            info.append(title, body, meta);

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';

            if (r.target_type === 'post') {
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'Postni o\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_post', { method: 'POST', body: JSON.stringify({ post_id: r.target_id }) });
                    await apiFetch('admin.php?action=resolve_report', { method: 'POST', body: JSON.stringify({ report_id: r.id, status: 'resolved' }) });
                    showToast('Post o\'chirildi va shikoyat yopildi');
                    await loadAdminReports();
                    loadAdminOverview();
                };
                acts.appendChild(delBtn);
            } else if (r.target_type === 'comment') {
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'Izohni o\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_comment', { method: 'POST', body: JSON.stringify({ comment_id: r.target_id }) });
                    await apiFetch('admin.php?action=resolve_report', { method: 'POST', body: JSON.stringify({ report_id: r.id, status: 'resolved' }) });
                    showToast('Izoh o\'chirildi');
                    await loadAdminReports();
                    loadAdminOverview();
                };
                acts.appendChild(delBtn);
            }

            if (r.target_owner_id && r.target_owner_id !== adminState.meId) {
                const warnBtn = document.createElement('button');
                warnBtn.type = 'button';
                warnBtn.className = 'btn btn-ghost btn-xs';
                warnBtn.textContent = 'Ogohlantirish';
                warnBtn.onclick = () => openWarnUserModal({ id: r.target_owner_id, username: `ID:${r.target_owner_id}` }, r.id, async () => {
                    await loadAdminReports();
                    loadAdminOverview();
                });
                acts.appendChild(warnBtn);

                const banBtn = document.createElement('button');
                banBtn.type = 'button';
                banBtn.className = 'btn btn-secondary btn-xs';
                banBtn.textContent = 'Muallifni bloklash';
                banBtn.onclick = () => openBanUserModal({ id: r.target_owner_id, username: `ID:${r.target_owner_id}`, is_banned: false }, async () => {
                    await loadAdminReports();
                });
                acts.appendChild(banBtn);
            }

            if (r.status === 'open') {
                const resBtn = document.createElement('button');
                resBtn.type = 'button';
                resBtn.className = 'btn btn-primary btn-xs';
                resBtn.textContent = 'Hal qilindi';
                resBtn.onclick = async () => {
                    await apiFetch('admin.php?action=resolve_report', { method: 'POST', body: JSON.stringify({ report_id: r.id, status: 'resolved' }) });
                    await loadAdminReports();
                    loadAdminOverview();
                };
                const disBtn = document.createElement('button');
                disBtn.type = 'button';
                disBtn.className = 'btn btn-secondary btn-xs';
                disBtn.textContent = 'Rad etish';
                disBtn.onclick = async () => {
                    await apiFetch('admin.php?action=resolve_report', { method: 'POST', body: JSON.stringify({ report_id: r.id, status: 'dismissed' }) });
                    await loadAdminReports();
                    loadAdminOverview();
                };
                acts.append(resBtn, disBtn);
            } else {
                const reopenBtn = document.createElement('button');
                reopenBtn.type = 'button';
                reopenBtn.className = 'btn btn-ghost btn-xs';
                reopenBtn.textContent = 'Qayta ochish';
                reopenBtn.onclick = async () => {
                    await apiFetch('admin.php?action=resolve_report', { method: 'POST', body: JSON.stringify({ report_id: r.id, status: 'open' }) });
                    await loadAdminReports();
                    loadAdminOverview();
                };
                acts.appendChild(reopenBtn);
            }

            row.append(info, acts);
            list.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminUsers() {
    const list = document.getElementById('adminUsersList');
    if (!list) return;
    try {
        const filter = document.getElementById('adminUserFilter')?.value || 'all';
        const q = (document.getElementById('adminUserSearch')?.value || '').trim();
        const res = await apiFetch(`admin.php?action=users&filter=${encodeURIComponent(filter)}&q=${encodeURIComponent(q)}`);
        const users = res.users || [];
        list.textContent = '';
        if (!users.length) {
            list.appendChild(createEmptyNote('Foydalanuvchilar topilmadi.'));
            return;
        }
        users.forEach((u) => {
            const row = document.createElement('div');
            row.className = 'admin-row';

            const info = document.createElement('div');
            const title = document.createElement('strong');
            const vTag = (u.email_verified || u.phone_verified) ? ' [Tasdiqlangan]' : '';
            const roleTag = u.role === 'admin' ? 'Yagona Admin' : 'user';
            const banTag = u.is_banned ? ' [BLOKLANGAN]' : '';
            title.textContent = `@${u.username}${vTag} (${roleTag})${banTag}`;
            const mail = document.createElement('div');
            mail.className = 'muted';
            const contact = [u.email, u.phone].filter(Boolean).join(' • ') || 'Kontakt yo\'q';
            mail.textContent = `${contact} • Postlar: ${u.posts_count} • Seans: ${u.sessions_count}`;
            const fin = document.createElement('div');
            fin.className = 'muted';
            fin.textContent = `${formatAdminUzs(u.wallet_balance_uzs)} • ${u.coins_balance} Tanga • ${u.karma_points} Karma`;
            info.append(title, mail, fin);
            if (u.ban_reason) {
                const br = document.createElement('div');
                br.className = 'muted';
                br.textContent = `Sabab: ${u.ban_reason}`;
                info.appendChild(br);
            }

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';

            const detailBtn = document.createElement('button');
            detailBtn.type = 'button';
            detailBtn.className = 'btn btn-ghost btn-xs';
            detailBtn.textContent = 'Batafsil';
            detailBtn.onclick = () => openUserDetailModal(u.id);
            acts.appendChild(detailBtn);

            const verifyBtn = document.createElement('button');
            verifyBtn.type = 'button';
            verifyBtn.className = 'btn btn-ghost btn-xs';
            verifyBtn.textContent = u.email_verified ? 'Tasdiqni yechish' : 'Tasdiqlash';
            verifyBtn.onclick = async () => {
                const r = await apiFetch('admin.php?action=toggle_verify', { method: 'POST', body: JSON.stringify({ user_id: u.id }) });
                showToast(r.message || 'Yangilandi');
                await loadAdminUsers();
            };
            acts.appendChild(verifyBtn);

            const walletBtn = document.createElement('button');
            walletBtn.type = 'button';
            walletBtn.className = 'btn btn-secondary btn-xs';
            walletBtn.textContent = 'Balans / Karma';
            walletBtn.onclick = () => openAdjustWalletModal(u);
            acts.appendChild(walletBtn);

            if (u.id !== adminState.meId) {
                if (u.role !== 'admin') {
                    const banBtn = document.createElement('button');
                    banBtn.type = 'button';
                    banBtn.className = `btn btn-xs ${u.is_banned ? 'btn-primary' : 'btn-ghost btn-danger-text'}`;
                    banBtn.textContent = u.is_banned ? 'Blokdan chiqarish' : 'Bloklash';
                    banBtn.onclick = () => openBanUserModal(u, loadAdminUsers);
                    acts.appendChild(banBtn);
                }

                if (u.sessions_count > 0) {
                    const kickBtn = document.createElement('button');
                    kickBtn.type = 'button';
                    kickBtn.className = 'btn btn-ghost btn-xs';
                    kickBtn.textContent = 'Seansni uzish';
                    kickBtn.onclick = async () => {
                        const r = await apiFetch('admin.php?action=revoke_user_sessions', { method: 'POST', body: JSON.stringify({ user_id: u.id }) });
                        showToast(r.message || 'Seanslar uzildi');
                        await loadAdminUsers();
                    };
                    acts.appendChild(kickBtn);
                }
            }

            row.append(info, acts);
            list.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminVerificationRequests() {
    const list = document.getElementById('adminVerifList');
    if (!list) return;
    try {
        const res = await apiFetch('admin.php?action=verification_requests');
        const reqs = Array.isArray(res.requests) ? res.requests : [];
        list.textContent = '';
        if (!reqs.length) {
            list.appendChild(createEmptyNote('Ko\'k belgi (Verifikatsiya) arizalari hozircha yo\'q.'));
            return;
        }
        reqs.forEach((vr) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const info = document.createElement('div');
            const ttl = document.createElement('strong');
            const stMap = { pending: '⏳ Kutilmoqda', approved: '✅ Tasdiqlandi', rejected: '❌ Rad etildi' };
            ttl.textContent = `@${vr.username} • ${vr.full_name} [${vr.category}] — ${stMap[vr.status] || vr.status}`;
            const sub = document.createElement('div');
            sub.className = 'muted';
            sub.style.fontSize = '0.82rem';
            sub.textContent = `${vr.reason}${vr.social_link ? ' • Havola: ' + vr.social_link : ''} • Obunachilar: ${vr.followers_count}`;
            info.append(ttl, sub);

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';
            if (vr.status === 'pending') {
                const okBtn = document.createElement('button');
                okBtn.type = 'button';
                okBtn.className = 'btn btn-primary btn-xs';
                okBtn.textContent = '✓ Tasdiqlash';
                okBtn.onclick = async () => {
                    const r = await apiFetch('admin.php?action=review_verification', {
                        method: 'POST',
                        body: JSON.stringify({ request_id: vr.id, decision: 'approve' }),
                    });
                    showToast(r.message || 'Tasdiqlandi');
                    await Promise.all([loadAdminVerificationRequests(), loadAdminUsers()]);
                };
                const noBtn = document.createElement('button');
                noBtn.type = 'button';
                noBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                noBtn.textContent = 'Rad etish';
                noBtn.onclick = async () => {
                    const r = await apiFetch('admin.php?action=review_verification', {
                        method: 'POST',
                        body: JSON.stringify({ request_id: vr.id, decision: 'reject' }),
                    });
                    showToast(r.message || 'Rad etildi');
                    await loadAdminVerificationRequests();
                };
                acts.append(okBtn, noBtn);
            }
            row.append(info, acts);
            list.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

function openBanUserModal(user, onDone) {
    if (user.is_banned) {
        apiFetch('admin.php?action=toggle_ban', {
            method: 'POST',
            body: JSON.stringify({ user_id: user.id }),
        }).then((res) => {
            showToast(res.message || 'Blokdan chiqarildi');
            if (onDone) onDone();
        }).catch((err) => showToast(err.message));
        return;
    }

    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = `Foydalanuvchini bloklash (@${user.username})`;
    body.textContent = '';

    const form = document.createElement('form');
    form.className = 'admin-settings-form';
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.maxLength = 250;
    inp.placeholder = 'Bloklash sababi (ixtiyoriy)...';
    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.className = 'btn btn-primary btn-sm';
    submit.textContent = 'Tasdiqlash va bloklash';
    form.append(inp, submit);
    form.onsubmit = async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('admin.php?action=toggle_ban', {
                method: 'POST',
                body: JSON.stringify({ user_id: user.id, reason: inp.value.trim() }),
            });
            modal.classList.add('hidden');
            showToast(res.message || 'Bloklandi');
            if (onDone) await onDone();
            loadAdminOverview();
        } catch (err) {
            showToast(err.message);
        }
    };
    body.appendChild(form);
    modal.classList.remove('hidden');
}

function openAdjustWalletModal(user) {
    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = `@${user.username} — Balans va Karma tuzatish`;
    body.textContent = '';

    const cur = document.createElement('p');
    cur.className = 'muted';
    cur.textContent = `Joriy: ${formatAdminUzs(user.wallet_balance_uzs)} • ${user.coins_balance} Coins • ${user.karma_points} Karma`;

    const form = document.createElement('form');
    form.className = 'admin-settings-form';

    const uzsInp = document.createElement('input');
    uzsInp.type = 'number';
    uzsInp.placeholder = 'UZS qo\'shish/ayirish (masalan: 10000 yoki -5000)';
    uzsInp.value = '0';

    const coinInp = document.createElement('input');
    coinInp.type = 'number';
    coinInp.placeholder = 'Coins qo\'shish/ayirish (masalan: 50)';
    coinInp.value = '0';

    const karmaInp = document.createElement('input');
    karmaInp.type = 'number';
    karmaInp.placeholder = 'Karma o\'zgarishi (masalan: 25)';
    karmaInp.value = '0';

    const noteInp = document.createElement('input');
    noteInp.type = 'text';
    noteInp.maxLength = 200;
    noteInp.placeholder = 'Izoh (audit log uchun)';

    const btn = document.createElement('button');
    btn.type = 'submit';
    btn.className = 'btn btn-primary btn-sm';
    btn.textContent = 'Balansni yangilash';

    form.append(uzsInp, coinInp, karmaInp, noteInp, btn);
    form.onsubmit = async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('admin.php?action=adjust_wallet', {
                method: 'POST',
                body: JSON.stringify({
                    user_id: user.id,
                    uzs_delta: Number(uzsInp.value || 0),
                    coins_delta: Number(coinInp.value || 0),
                    karma_delta: Number(karmaInp.value || 0),
                    note: noteInp.value.trim(),
                }),
            });
            modal.classList.add('hidden');
            showToast(res.message || 'Yangilandi');
            await loadAdminUsers();
            if (typeof initPaymentsTopbar === 'function' && user.id === adminState.meId) {
                initPaymentsTopbar({ id: user.id, wallet_balance_uzs: res.wallet_balance_uzs, coins_balance: res.coins_balance });
            }
        } catch (err) {
            showToast(err.message);
        }
    };

    body.append(cur, form);
    modal.classList.remove('hidden');
}

function openCreateUserModal() {
    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = '+ Yangi foydalanuvchi yaratish';
    body.textContent = '';

    const form = document.createElement('form');
    form.className = 'admin-settings-form';

    const uInp = document.createElement('input');
    uInp.type = 'text';
    uInp.required = true;
    uInp.placeholder = 'Username (3-30 belgi, masalan: dilshod_uz)';

    const eInp = document.createElement('input');
    eInp.type = 'email';
    eInp.placeholder = 'Email (ixtiyoriy, agar telefon bo\'sh bo\'lsa shart)';

    const pInp = document.createElement('input');
    pInp.type = 'tel';
    pInp.placeholder = 'Telefon (ixtiyoriy, masalan +998901234567)';

    const pwInp = document.createElement('input');
    pwInp.type = 'password';
    pwInp.required = true;
    pwInp.minLength = 6;
    pwInp.placeholder = 'Parol (kamida 6 belgi)';

    const walInp = document.createElement('input');
    walInp.type = 'number';
    walInp.min = '0';
    walInp.value = '0';
    walInp.placeholder = 'Boshlang\'ich hamyon (UZS)';

    const verWrap = document.createElement('label');
    verWrap.className = 'admin-check-row';
    const verChk = document.createElement('input');
    verChk.type = 'checkbox';
    verChk.checked = true;
    const verTxt = document.createElement('span');
    verTxt.textContent = 'Tasdiqlangan (Verified) qilib yaratish';
    verWrap.append(verChk, verTxt);

    const submit = document.createElement('button');
    submit.type = 'submit';
    submit.className = 'btn btn-primary btn-sm';
    submit.textContent = 'Foydalanuvchini yaratish';

    form.append(uInp, eInp, pInp, pwInp, walInp, verWrap, submit);
    form.onsubmit = async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('admin.php?action=create_user', {
                method: 'POST',
                body: JSON.stringify({
                    username: uInp.value.trim(),
                    email: eInp.value.trim(),
                    phone: pInp.value.trim(),
                    password: pwInp.value,
                    wallet_uzs: Number(walInp.value || 0),
                    verified: verChk.checked,
                }),
            });
            modal.classList.add('hidden');
            showToast(res.message || 'Yaratildi');
            await loadAdminUsers();
            loadAdminOverview();
        } catch (err) {
            showToast(err.message);
        }
    };

    body.appendChild(form);
    modal.classList.remove('hidden');
}

function openWarnUserModal(user, reportId, onDone) {
    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = `@${user.username} ga rasmiy ogohlantirish`;
    body.textContent = '';

    const form = document.createElement('form');
    form.className = 'admin-settings-form';
    const inp = document.createElement('textarea');
    inp.rows = 3;
    inp.maxLength = 250;
    inp.required = true;
    inp.placeholder = 'Ogohlantirish sababi (masalan: Hamjamiyat qoidalariga rioya qiling)...';
    const btn = document.createElement('button');
    btn.type = 'submit';
    btn.className = 'btn btn-primary btn-sm';
    btn.textContent = 'Ogohlantirish yuborish';

    form.append(inp, btn);
    form.onsubmit = async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('admin.php?action=warn_user', {
                method: 'POST',
                body: JSON.stringify({
                    user_id: user.id,
                    reason: inp.value.trim(),
                    report_id: reportId || 0,
                }),
            });
            modal.classList.add('hidden');
            showToast(res.message || 'Ogohlantirish yuborildi');
            if (onDone) await onDone();
        } catch (err) {
            showToast(err.message);
        }
    };

    body.appendChild(form);
    modal.classList.remove('hidden');
}

function openResetPasswordModal(user) {
    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = `@${user.username} parolini tiklash`;
    body.textContent = '';

    const form = document.createElement('form');
    form.className = 'admin-settings-form';
    const inp = document.createElement('input');
    inp.type = 'password';
    inp.minLength = 6;
    inp.required = true;
    inp.placeholder = 'Yangi parol (kamida 6 ta belgi)';
    const btn = document.createElement('button');
    btn.type = 'submit';
    btn.className = 'btn btn-primary btn-sm';
    btn.textContent = 'Parolni yangilash';

    form.append(inp, btn);
    form.onsubmit = async (e) => {
        e.preventDefault();
        try {
            const res = await apiFetch('admin.php?action=reset_user_password', {
                method: 'POST',
                body: JSON.stringify({ user_id: user.id, new_password: inp.value }),
            });
            modal.classList.add('hidden');
            showToast(res.message || 'Parol tiklandi');
            await loadAdminUsers();
        } catch (err) {
            showToast(err.message);
        }
    };

    body.appendChild(form);
    modal.classList.remove('hidden');
}

async function openUserDetailModal(userId) {
    const modal = document.getElementById('adminActionModal');
    const title = document.getElementById('adminModalTitle');
    const body = document.getElementById('adminModalBody');
    if (!modal || !title || !body) return;

    title.textContent = 'Foydalanuvchi profili...';
    if (typeof createSkeletonRows === 'function') {
        body.replaceChildren(createSkeletonRows(2));
    } else {
        body.textContent = '';
    }
    modal.classList.remove('hidden');

    try {
        const res = await apiFetch(`admin.php?action=user_detail&user_id=${userId}`);
        const u = res.user;
        title.textContent = `@${u.username}${u.role === 'admin' ? ' (Admin)' : ''}`;
        body.textContent = '';

        const grid = document.createElement('div');
        grid.className = 'admin-detail-grid';
        [
            ['Email', `${u.email || '-'} ${u.email_verified ? '(Tasdiqlangan)' : ''}`],
            ['Telefon', `${u.phone || '-'} ${u.phone_verified ? '(Tasdiqlangan)' : ''}`],
            ['Hamyon / Tangalar', `${formatAdminUzs(u.wallet_balance_uzs)} • ${u.coins_balance} Tanga`],
            ['Karma / Streak', `${u.karma_points} • ${u.streak_days} kun`],
            ['Obunachilar / Obuna', `${u.followers_count} / ${u.following_count}`],
            ['Yuborgan / Olgan donat', `${formatAdminUzs(u.donations_sent_uzs)} / ${formatAdminUzs(u.donations_received_uzs)}`],
            ['Post / Izoh', `${u.posts_count} / ${u.comments_count}`],
            ['Xavfsizlik', `2FA: ${u.two_factor_enabled ? 'Ha' : 'Yo\'q'} • Seanslar: ${u.sessions_count}`],
        ].forEach(([k, v]) => {
            const box = document.createElement('div');
            box.className = 'admin-stat-box';
            const lbl = document.createElement('small');
            lbl.className = 'muted';
            lbl.textContent = k;
            const val = document.createElement('div');
            val.style.fontWeight = '700';
            val.style.fontSize = '0.84rem';
            val.textContent = v;
            box.append(lbl, val);
            grid.appendChild(box);
        });
        body.appendChild(grid);

        if (u.bio) {
            const bioEl = document.createElement('p');
            bioEl.className = 'muted';
            bioEl.textContent = `Bio: ${u.bio}`;
            body.appendChild(bioEl);
        }

        if (u.id !== adminState.meId && u.role !== 'admin') {
            const actRow = document.createElement('div');
            actRow.className = 'admin-row-actions';

            const warnBtn = document.createElement('button');
            warnBtn.type = 'button';
            warnBtn.className = 'btn btn-secondary btn-xs';
            warnBtn.textContent = 'Ogohlantirish';
            warnBtn.onclick = () => openWarnUserModal(u, 0, loadAdminUsers);

            const pwBtn = document.createElement('button');
            pwBtn.type = 'button';
            pwBtn.className = 'btn btn-secondary btn-xs';
            pwBtn.textContent = 'Parolni tiklash';
            pwBtn.onclick = () => openResetPasswordModal(u);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
            delBtn.textContent = 'Akkauntni o\'chirish';
            delBtn.onclick = async () => {
                const confirmed = typeof window.miloModal !== 'undefined'
                    ? await window.miloModal.confirm({
                        title: `@${u.username} akkauntini o'chirish`,
                        message: 'Ushbu foydalanuvchi va unga tegishli barcha ma\'lumotlar butunlay o\'chiriladi.',
                        confirmLabel: 'O\'chirish',
                        danger: true,
                        icon: 'trash',
                    })
                    : false;
                if (!confirmed) return;
                const r = await apiFetch('admin.php?action=delete_user', {
                    method: 'POST',
                    body: JSON.stringify({ user_id: u.id }),
                });
                modal.classList.add('hidden');
                showToast(r.message || 'O\'chirildi');
                await loadAdminUsers();
                loadAdminOverview();
            };

            actRow.append(warnBtn, pwBtn, delBtn);
            body.appendChild(actRow);
        }

        const sess = res.active_sessions || [];
        if (sess.length > 0) {
            const sHead = document.createElement('strong');
            sHead.style.fontSize = '0.86rem';
            sHead.textContent = 'Faol seanslar:';
            body.appendChild(sHead);
            sess.forEach((s) => {
                const line = document.createElement('div');
                line.className = 'muted';
                line.style.fontSize = '0.78rem';
                line.textContent = `${s.device_label || 'Qurilma'} • IP: ${s.ip_address || '-'} • Muddati: ${formatDate(s.expires_at)}`;
                body.appendChild(line);
            });
        }
    } catch (err) {
        body.textContent = err.message;
    }
}

async function loadAdminContent() {
    const postsList = document.getElementById('adminPostsList');
    const storiesList = document.getElementById('adminStoriesList');
    if (!postsList || !storiesList) return;
    try {
        const status = document.getElementById('adminPostStatusFilter')?.value || 'all';
        const q = (document.getElementById('adminPostSearch')?.value || '').trim();
        const [pRes, sRes, cRes] = await Promise.all([
            apiFetch(`admin.php?action=posts&status=${encodeURIComponent(status)}&q=${encodeURIComponent(q)}`),
            apiFetch('admin.php?action=stories'),
            apiFetch(`admin.php?action=comments&q=${encodeURIComponent((document.getElementById('adminCommentSearch')?.value || '').trim())}`),
        ]);

        const posts = pRes.posts || [];
        postsList.textContent = '';
        if (!posts.length) {
            postsList.appendChild(createEmptyNote('Postlar topilmadi.'));
        } else {
            posts.forEach((p) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                info.style.display = 'flex';
                info.style.gap = '10px';
                info.style.alignItems = 'flex-start';

                if (p.image_path && /^[a-zA-Z0-9_\/.-]+$/.test(p.image_path)) {
                    const img = document.createElement('img');
                    img.src = p.image_path;
                    img.alt = 'Post media';
                    img.className = 'admin-post-thumb';
                    img.loading = 'lazy';
                    info.appendChild(img);
                }

                const textWrap = document.createElement('div');
                const title = document.createElement('strong');
                const repBadge = p.open_reports > 0 ? ` [${p.open_reports} shikoyat]` : '';
                const mediaTags = `${p.has_video ? ' [Video]' : ''}${p.has_audio ? ' [Audio]' : ''}`;
                title.textContent = `#${p.id} @${p.username} [${p.status}]${mediaTags}${repBadge}`;
                const txt = document.createElement('p');
                txt.className = 'comment-body';
                txt.textContent = (p.content || '[Media post]').slice(0, 160);
                const meta = document.createElement('div');
                meta.className = 'muted';
                meta.textContent = `${p.likes_count} layk • ${p.comments_count} izoh • ${p.views_count} ko'rish • ${formatAdminUzs(p.donations_total_uzs)} • ${formatDate(p.created_at)}`;
                textWrap.append(title, txt, meta);
                info.appendChild(textWrap);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';

                const toggleStatusBtn = document.createElement('button');
                toggleStatusBtn.type = 'button';
                toggleStatusBtn.className = 'btn btn-secondary btn-xs';
                const nextStatus = p.status === 'published' ? 'draft' : 'published';
                toggleStatusBtn.textContent = p.status === 'published' ? 'Yashirish' : 'Nashr qilish';
                toggleStatusBtn.onclick = async () => {
                    const r = await apiFetch('admin.php?action=set_post_status', {
                        method: 'POST',
                        body: JSON.stringify({ post_id: p.id, status: nextStatus }),
                    });
                    showToast(r.message || 'Yangilandi');
                    await loadAdminContent();
                };

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_post', { method: 'POST', body: JSON.stringify({ post_id: p.id }) });
                    showToast('Post o\'chirildi');
                    await loadAdminContent();
                };
                acts.append(toggleStatusBtn, delBtn);

                row.append(info, acts);
                postsList.appendChild(row);
            });
        }

        renderAdminCommentsList(cRes.comments || []);

        const stories = sRes.stories || [];
        storiesList.textContent = '';
        if (!stories.length) {
            storiesList.appendChild(createEmptyNote('Storylar yo\'q.'));
        } else {
            stories.forEach((s) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = `Story #${s.id} @${s.username} ${s.is_active ? '[FAOL]' : '[MUDDATI O\'TGAN]'}`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `${s.text_content || '[Rasm]'} • ${s.views_count} ko'rish • ${formatDate(s.created_at)}`;
                info.append(title, sub);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_story', { method: 'POST', body: JSON.stringify({ story_id: s.id }) });
                    showToast('Story o\'chirildi');
                    await loadAdminContent();
                };
                row.append(info, delBtn);
                storiesList.appendChild(row);
            });
        }
    } catch (err) {
        showToast(err.message);
    }
}

function renderAdminCommentsList(comments) {
    const list = document.getElementById('adminCommentsList');
    if (!list) return;
    list.textContent = '';
    if (!comments.length) {
        list.appendChild(createEmptyNote('Izohlar topilmadi.'));
        return;
    }
    comments.forEach((c) => {
        const row = document.createElement('div');
        row.className = 'admin-row';
        const info = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = `#${c.id} @${c.username} -> Post #${c.post_id}${c.open_reports > 0 ? ` [${c.open_reports} shikoyat]` : ''}`;
        const body = document.createElement('p');
        body.className = 'comment-body';
        body.textContent = c.content;
        const meta = document.createElement('div');
        meta.className = 'muted';
        meta.textContent = `Post: "${(c.post_preview || '').slice(0, 60)}" • ${formatDate(c.created_at)}`;
        info.append(title, body, meta);

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
        delBtn.textContent = 'O\'chirish';
        delBtn.onclick = async () => {
            await apiFetch('admin.php?action=delete_comment', { method: 'POST', body: JSON.stringify({ comment_id: c.id }) });
            showToast('Izoh o\'chirildi');
            await loadAdminComments();
        };
        row.append(info, delBtn);
        list.appendChild(row);
    });
}

async function loadAdminComments() {
    try {
        const q = (document.getElementById('adminCommentSearch')?.value || '').trim();
        const res = await apiFetch(`admin.php?action=comments&q=${encodeURIComponent(q)}`);
        renderAdminCommentsList(res.comments || []);
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminStreams() {
    const streamsList = document.getElementById('adminStreamsList');
    const spacesList = document.getElementById('adminSpacesList');
    if (!streamsList || !spacesList) return;
    try {
        const res = await apiFetch('admin.php?action=streams');
        const streams = res.streams || [];
        streamsList.textContent = '';
        if (!streams.length) {
            streamsList.appendChild(createEmptyNote('Jonli efirlar mavjud emas.'));
        } else {
            streams.forEach((s) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const title = document.createElement('strong');
                const pvpTag = s.stream_mode === 'pvp' ? '[PvP]' : '[Solo]';
                const chal = s.challenger_username ? ` vs @${s.challenger_username}` : '';
                title.textContent = `#${s.id} [${s.status.toUpperCase()}] ${pvpTag}: ${s.title} (@${s.host_username}${chal})`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `${s.viewers_count} tomoshabin • Hisob: ${s.host_score}:${s.challenger_score} • ${formatDate(s.started_at)}`;
                info.append(title, sub);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                if (s.status === 'live') {
                    const endBtn = document.createElement('button');
                    endBtn.type = 'button';
                    endBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                    endBtn.textContent = 'Efirni tugatish';
                    endBtn.onclick = async () => {
                        await apiFetch('admin.php?action=end_stream', { method: 'POST', body: JSON.stringify({ stream_id: s.id }) });
                        showToast('Jonli efir tugatildi');
                        await loadAdminStreams();
                    };
                    acts.appendChild(endBtn);
                }
                row.append(info, acts);
                streamsList.appendChild(row);
            });
        }

        const spaces = res.spaces || [];
        spacesList.textContent = '';
        if (!spaces.length) {
            spacesList.appendChild(createEmptyNote('Audio xonalar mavjud emas.'));
        } else {
            spaces.forEach((sp) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = `#${sp.id} [${sp.status.toUpperCase()}] ${sp.title} (@${sp.host_username})`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `Ishtirokchilar: ${sp.participants_count} • ${formatDate(sp.created_at)}`;
                info.append(title, sub);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                if (sp.status === 'live') {
                    const endBtn = document.createElement('button');
                    endBtn.type = 'button';
                    endBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                    endBtn.textContent = 'Xonani yopish';
                    endBtn.onclick = async () => {
                        await apiFetch('admin.php?action=end_space', { method: 'POST', body: JSON.stringify({ space_id: sp.id }) });
                        showToast('Audio xona yopildi');
                        await loadAdminStreams();
                    };
                    acts.appendChild(endBtn);
                }
                row.append(info, acts);
                spacesList.appendChild(row);
            });
        }
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminCommunities() {
    const clubsList = document.getElementById('adminClubsList');
    const groupsList = document.getElementById('adminGroupsList');
    if (!clubsList || !groupsList) return;
    try {
        const q = (document.getElementById('adminCommunitySearch')?.value || '').trim();
        const kind = (document.getElementById('adminGroupKindFilter')?.value || 'all').trim();
        const res = await apiFetch(`admin.php?action=communities&q=${encodeURIComponent(q)}&kind=${encodeURIComponent(kind)}`);

        const clubs = res.clubs || [];
        clubsList.textContent = '';
        if (!clubs.length) {
            clubsList.appendChild(createEmptyNote('Klublar topilmadi.'));
        } else {
            clubs.forEach((c) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = `${c.icon_emoji} ${c.name} (#${c.slug})`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `Egasi: @${c.owner_username} • A'zolar: ${c.members_count} • Postlar: ${c.posts_count}`;
                info.append(title, sub);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_club', { method: 'POST', body: JSON.stringify({ club_id: c.id }) });
                    showToast('Klub o\'chirildi');
                    await loadAdminCommunities();
                };
                row.append(info, delBtn);
                clubsList.appendChild(row);
            });
        }

        const groups = res.groups || [];
        groupsList.textContent = '';
        if (!groups.length) {
            groupsList.appendChild(createEmptyNote('Guruh va kanallar topilmadi.'));
        } else {
            groups.forEach((g) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const title = document.createElement('strong');
                const kindLabel = g.kind === 'channel' ? '📢 Kanal' : '👥 Guruh';
                title.textContent = `${kindLabel}: ${g.name}`;
                if (g.is_verified) {
                    const vb = document.createElement('span');
                    vb.className = 'verified-pill';
                    vb.style.marginLeft = '6px';
                    vb.textContent = '✓ Rasmiy';
                    title.appendChild(vb);
                }
                if (g.is_frozen) {
                    const fb = document.createElement('span');
                    fb.className = 'verified-pill';
                    fb.style.cssText = 'margin-left:6px;background:rgba(239,68,68,0.16);color:#ef4444;';
                    fb.textContent = '🔒 Muzlatilgan';
                    title.appendChild(fb);
                }

                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `Egasi: @${g.owner_username} • A'zolar: ${g.members_count} • Xabarlar: ${g.messages_count} • 👁 ${g.total_views || 0}${g.is_private ? ' • 🔐 Yopiq' : ''}${g.slow_mode_sec > 0 ? ' • ⏱ ' + g.slow_mode_sec + 's' : ''}${g.invite_token ? ' • Kod: ' + g.invite_token : ''}`;
                info.append(title, sub);

                const acts = document.createElement('div');
                acts.className = 'admin-actions';

                const inspectBtn = document.createElement('button');
                inspectBtn.type = 'button';
                inspectBtn.className = 'btn btn-primary btn-xs';
                inspectBtn.textContent = '⚙ Boshqarish';
                inspectBtn.onclick = () => openAdminGroupInspectModal(g);

                const verBtn = document.createElement('button');
                verBtn.type = 'button';
                verBtn.className = `btn btn-xs ${g.is_verified ? 'btn-primary' : 'btn-secondary'}`;
                verBtn.textContent = g.is_verified ? '✓ Tasdiqlangan' : 'Tasdiqlash';
                verBtn.onclick = async () => {
                    try {
                        const r = await apiFetch('admin.php?action=toggle_group_verify', { method: 'POST', body: JSON.stringify({ group_id: g.id }) });
                        showToast(r.message);
                        await loadAdminCommunities();
                    } catch (err) { showToast(err.message); }
                };

                const frzBtn = document.createElement('button');
                frzBtn.type = 'button';
                frzBtn.className = `btn btn-xs ${g.is_frozen ? 'btn-danger' : 'btn-ghost'}`;
                frzBtn.textContent = g.is_frozen ? '🔓 Ochish' : '🔒 Muzlatish';
                frzBtn.onclick = async () => {
                    try {
                        const r = await apiFetch('admin.php?action=toggle_group_freeze', { method: 'POST', body: JSON.stringify({ group_id: g.id }) });
                        showToast(r.message);
                        await loadAdminCommunities();
                    } catch (err) { showToast(err.message); }
                };

                const msgsBtn = document.createElement('button');
                msgsBtn.type = 'button';
                msgsBtn.className = 'btn btn-secondary btn-xs';
                msgsBtn.textContent = '💬 Xabarlar';
                msgsBtn.onclick = () => openAdminGroupMessagesModal(g);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_group', { method: 'POST', body: JSON.stringify({ group_id: g.id }) });
                    showToast('Guruh/Kanal o\'chirildi');
                    await loadAdminCommunities();
                };

                acts.append(inspectBtn, verBtn, frzBtn, msgsBtn, delBtn);
                row.append(info, acts);
                groupsList.appendChild(row);
            });
        }
    } catch (err) {
        showToast(err.message);
    }
}

async function openAdminGroupInspectModal(group) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '620px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `🛡 Platforma Boshqaruvi — ${group.name}`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const body = document.createElement('div');
    body.style.cssText = 'display:grid;gap:12px;max-height:74vh;overflow-y:auto;';
    body.textContent = 'Yuklanmoqda...';
    box.append(hd, body);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);

    try {
        const res = await apiFetch(`admin.php?action=group_overview&group_id=${group.id}`);
        const g = res.group || group;
        body.textContent = '';

        const form = document.createElement('form');
        form.className = 'verify-box';
        form.style.cssText = 'display:grid;gap:8px;margin:0;';
        const nInp = document.createElement('input');
        nInp.className = 'admin-input';
        nInp.value = g.name || '';
        nInp.placeholder = 'Nomi';
        const dInp = document.createElement('input');
        dInp.className = 'admin-input';
        dInp.value = g.description || '';
        dInp.placeholder = 'Tavsif';
        const ownerInp = document.createElement('input');
        ownerInp.className = 'admin-input';
        ownerInp.placeholder = `Egasini o'zgartirish (@yangi_username, hozir: @${g.owner_username})`;

        const rowSel = document.createElement('div');
        rowSel.className = 'schedule-row';
        const kSel = document.createElement('select');
        kSel.className = 'admin-input';
        kSel.innerHTML = '<option value="group">👥 Guruh</option><option value="channel">📢 Kanal</option>';
        kSel.value = g.kind || 'group';
        const sSel = document.createElement('select');
        sSel.className = 'admin-input';
        sSel.innerHTML = '<option value="0">⏱ Slow Mode: 0s</option><option value="5">⏱ 5s</option><option value="15">⏱ 15s</option><option value="30">⏱ 30s</option><option value="60">⏱ 60s</option><option value="300">⏱ 300s</option>';
        sSel.value = String(g.slow_mode_sec || 0);
        rowSel.append(kSel, sSel);

        const flagsRow = document.createElement('div');
        flagsRow.style.cssText = 'display:flex;gap:12px;flex-wrap:wrap;font-size:0.84rem;';
        const chkVer = document.createElement('input'); chkVer.type = 'checkbox'; chkVer.checked = Boolean(g.is_verified);
        const chkFrz = document.createElement('input'); chkFrz.type = 'checkbox'; chkFrz.checked = Boolean(g.is_frozen);
        const chkPrv = document.createElement('input'); chkPrv.type = 'checkbox'; chkPrv.checked = Boolean(g.is_private);
        [['✓ Rasmiy', chkVer], ['🔒 Muzlatish', chkFrz], ['🔐 Yopiq', chkPrv]].forEach(([lbl, chk]) => {
            const lb = document.createElement('label');
            lb.style.cssText = 'display:inline-flex;align-items:center;gap:5px;';
            lb.append(chk, document.createTextNode(lbl));
            flagsRow.appendChild(lb);
        });

        const bwInp = document.createElement('input');
        bwInp.className = 'admin-input';
        bwInp.value = g.banned_words || '';
        bwInp.placeholder = 'Taqiqlangan so\'zlar (vergul bilan)';

        const saveBtn = document.createElement('button');
        saveBtn.type = 'submit';
        saveBtn.className = 'btn btn-primary btn-sm';
        saveBtn.textContent = 'Admin Sozlamalarini Saqlash';
        form.onsubmit = async (ev) => {
            ev.preventDefault();
            try {
                const sv = await apiFetch('admin.php?action=update_group_admin_settings', {
                    method: 'POST',
                    body: JSON.stringify({
                        group_id: g.id,
                        name: nInp.value.trim(),
                        description: dInp.value.trim(),
                        kind: kSel.value,
                        slow_mode_sec: Number(sSel.value || 0),
                        is_verified: chkVer.checked,
                        is_frozen: chkFrz.checked,
                        is_private: chkPrv.checked,
                        banned_words: bwInp.value.trim(),
                        transfer_owner_username: ownerInp.value.trim(),
                    }),
                });
                showToast(sv.message);
                backdrop.remove();
                await loadAdminCommunities();
            } catch (err) { showToast(err.message); }
        };
        form.append(nInp, dInp, rowSel, flagsRow, bwInp, ownerInp, saveBtn);
        body.appendChild(form);

        const memTitle = document.createElement('strong');
        memTitle.textContent = `👥 A'zolar (${(res.members || []).length}) • 🚫 Bloklanganlar (${(res.bans || []).length})`;
        body.appendChild(memTitle);
        (res.members || []).slice(0, 12).forEach((m) => {
            const mr = document.createElement('div');
            mr.className = 'admin-row';
            mr.textContent = `@${m.username} (${m.role})${m.muted_until ? ' • 🔇 ' + m.muted_until : ''}`;
            body.appendChild(mr);
        });

        const logTitle = document.createElement('strong');
        logTitle.textContent = `🛡 Oxirgi Guruh Admin Jurnali (${(res.logs || []).length})`;
        body.appendChild(logTitle);
        (res.logs || []).slice(0, 12).forEach((l) => {
            const lr = document.createElement('div');
            lr.className = 'group-log-row';
            lr.textContent = `@${l.actor_username} -> ${l.action_type}${l.target_username ? ' @' + l.target_username : ''}${l.details ? ' (' + l.details + ')' : ''}`;
            body.appendChild(lr);
        });
    } catch (err) {
        body.textContent = err.message;
    }
}

async function openAdminGroupMessagesModal(group) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '560px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `💬 ${group.name} — Xabarlar moderatsiyasi`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const listEl = document.createElement('div');
    listEl.style.cssText = 'display:grid;gap:8px;max-height:380px;overflow-y:auto;';
    listEl.textContent = 'Yuklanmoqda...';
    box.append(hd, listEl);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);

    const loadMsgs = async () => {
        try {
            const res = await apiFetch(`admin.php?action=group_messages&group_id=${group.id}`);
            const msgs = Array.isArray(res.messages) ? res.messages : [];
            listEl.textContent = '';
            if (!msgs.length) {
                listEl.appendChild(createEmptyNote('Bu guruh/kanalda xabarlar yo\'q.'));
                return;
            }
            msgs.forEach((m) => {
                const r = document.createElement('div');
                r.className = 'admin-row';
                const info = document.createElement('div');
                const who = document.createElement('strong');
                who.style.fontSize = '0.84rem';
                who.textContent = `@${m.username} • ${m.created_at}`;
                const txt = document.createElement('div');
                txt.style.fontSize = '0.84rem';
                txt.textContent = m.content || (m.file_name ? `📎 ${m.file_name}` : '[Media/So\'rovnoma]');
                info.append(who, txt);

                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'btn btn-ghost btn-xs btn-danger-text';
                del.textContent = 'O\'chirish';
                del.onclick = async () => {
                    try {
                        const d = await apiFetch('admin.php?action=delete_group_message', {
                            method: 'POST',
                            body: JSON.stringify({ message_id: m.id }),
                        });
                        showToast(d.message);
                        await loadMsgs();
                        await loadAdminCommunities();
                    } catch (err) { showToast(err.message); }
                };
                r.append(info, del);
                listEl.appendChild(r);
            });
        } catch (err) {
            listEl.textContent = err.message;
        }
    };
    loadMsgs();
}

function openCreateOfficialGroupModal() {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '420px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '✓ Rasmiy Kanal yoki Guruh yaratish';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.style.cssText = 'display:grid;gap:10px;';
    const nameInp = document.createElement('input');
    nameInp.type = 'text';
    nameInp.className = 'admin-input';
    nameInp.placeholder = 'Nomi (masalan: Milo Yangiliklari)';
    nameInp.required = true;
    const descInp = document.createElement('input');
    descInp.type = 'text';
    descInp.className = 'admin-input';
    descInp.placeholder = 'Tavsif (ixtiyoriy)';
    const kindSel = document.createElement('select');
    kindSel.className = 'admin-input';
    kindSel.innerHTML = '<option value="channel">📢 Rasmiy Kanal</option><option value="group">👥 Rasmiy Guruh</option>';
    const subBtn = document.createElement('button');
    subBtn.type = 'submit';
    subBtn.className = 'btn btn-primary btn-sm';
    subBtn.textContent = '✓ Tasdiqlangan holda yaratish';

    form.onsubmit = async (e) => {
        e.preventDefault();
        subBtn.disabled = true;
        try {
            const res = await apiFetch('admin.php?action=create_official_group', {
                method: 'POST',
                body: JSON.stringify({
                    name: nameInp.value.trim(),
                    description: descInp.value.trim(),
                    kind: kindSel.value,
                }),
            });
            showToast(res.message);
            backdrop.remove();
            await loadAdminCommunities();
        } catch (err) {
            showToast(err.message);
            subBtn.disabled = false;
        }
    };
    form.append(nameInp, descInp, kindSel, subBtn);
    box.append(hd, form);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

async function loadAdminPayments() {
    try {
        const provider = document.getElementById('adminPayProviderFilter')?.value || 'all';
        const status = document.getElementById('adminPayStatusFilter')?.value || 'all';
        const q = (document.getElementById('adminPaySearch')?.value || '').trim();
        const res = await apiFetch(`admin.php?action=payments&provider=${encodeURIComponent(provider)}&status=${encodeURIComponent(status)}&q=${encodeURIComponent(q)}`);

        const sum = res.summary || {};
        renderStatGrid('adminFinanceSummaryGrid', [
            ['Jami to\'lovlar', formatAdminUzs(sum.total_paid_uzs || 0), 'ok'],
            ['Payme orqali', formatAdminUzs(sum.payme_paid_uzs || 0), 'primary'],
            ['Click orqali', formatAdminUzs(sum.click_paid_uzs || 0), 'primary'],
            ['Kutilayotgan', sum.pending_count || 0, (sum.pending_count || 0) > 0 ? 'danger' : ''],
            ['Post donatlari', formatAdminUzs(sum.donations_sum_uzs || 0), 'ok'],
            ['Live sovg\'alar', formatAdminUzs(sum.gifts_sum_uzs || 0), 'ok'],
        ]);

        const txList = document.getElementById('adminTransactionsList');
        if (txList) {
            const txs = res.transactions || [];
            txList.textContent = '';
            if (!txs.length) {
                txList.appendChild(createEmptyNote('Tranzaksiyalar topilmadi.'));
            } else {
                txs.forEach((tx) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const info = document.createElement('div');
                    const title = document.createElement('strong');
                    title.textContent = `${tx.order_code} • ${String(tx.provider).toUpperCase()} • ${formatAdminUzs(tx.amount_uzs)} [${tx.status}]`;
                    const sub = document.createElement('div');
                    sub.className = 'muted';
                    const toText = tx.recipient_username ? ` → @${tx.recipient_username} (Post #${tx.target_post_id || ''})` : '';
                    sub.textContent = `@${tx.payer_username}${toText} • ${tx.purpose} • ${formatDate(tx.created_at)}`;
                    info.append(title, sub);

                    const acts = document.createElement('div');
                    acts.className = 'admin-row-actions';
                    if (tx.status === 'pending' || tx.status === 'prepared') {
                        const aBtn = document.createElement('button');
                        aBtn.type = 'button';
                        aBtn.className = 'btn btn-primary btn-xs';
                        aBtn.textContent = 'Tasdiqlash';
                        aBtn.onclick = async () => {
                            await apiFetch('admin.php?action=approve_payment', { method: 'POST', body: JSON.stringify({ transaction_id: tx.id }) });
                            showToast('To\'lov qo\'lda tasdiqlandi');
                            await loadAdminPayments();
                            loadAdminOverview();
                        };

                        const cBtn = document.createElement('button');
                        cBtn.type = 'button';
                        cBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                        cBtn.textContent = 'Bekor qilish';
                        cBtn.onclick = async () => {
                            await apiFetch('admin.php?action=cancel_payment', { method: 'POST', body: JSON.stringify({ transaction_id: tx.id }) });
                            showToast('Tranzaksiya bekor qilindi');
                            await loadAdminPayments();
                        };
                        acts.append(aBtn, cBtn);
                    }
                    row.append(info, acts);
                    txList.appendChild(row);
                });
            }
        }

        const donList = document.getElementById('adminDonationsList');
        if (donList) {
            const dons = res.donations || [];
            donList.textContent = '';
            if (!dons.length) {
                donList.appendChild(createEmptyNote('Hozircha donatlar yo\'q.'));
            } else {
                dons.forEach((d) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const info = document.createElement('div');
                    info.style.display = 'flex';
                    info.style.alignItems = 'center';
                    info.style.gap = '9px';
                    if (d.gif_url && /^assets\/gifts\/[a-z0-9_-]+\.gif$/i.test(d.gif_url)) {
                        const img = document.createElement('img');
                        img.src = d.gif_url;
                        const alt1 = d.gift_name || 'Sovg\'a';
        img.alt = alt1;
                        img.className = 'donate-donor-gift-img';
                        info.appendChild(img);
                    }
                    const txtWrap = document.createElement('div');
                    const t = document.createElement('strong');
                    const giftLabel = d.gift_name ? ` • ${d.gift_emoji || ''} ${d.gift_name}` : '';
                    t.textContent = `@${d.sender_username} → @${d.recipient_username}: ${formatAdminUzs(d.amount_uzs)} (${d.provider})${giftLabel}`;
                    const s = document.createElement('div');
                    s.className = 'muted';
                    s.textContent = `Post #${d.post_id}${d.message ? ' • "' + d.message + '"' : ''} • ${formatDate(d.created_at)}`;
                    txtWrap.append(t, s);
                    info.appendChild(txtWrap);
                    row.appendChild(info);
                    donList.appendChild(row);
                });
            }
        }

        const giftList = document.getElementById('adminGiftsList');
        if (giftList) {
            const gifts = res.gifts || [];
            giftList.textContent = '';
            if (!gifts.length) {
                giftList.appendChild(createEmptyNote('Hozircha Live sovg\'alar yo\'q.'));
            } else {
                gifts.forEach((g) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const info = document.createElement('div');
                    info.style.display = 'flex';
                    info.style.alignItems = 'center';
                    info.style.gap = '9px';
                    if (g.gif_url && /^assets\/gifts\/[a-z0-9_-]+\.gif$/i.test(g.gif_url)) {
                        const img = document.createElement('img');
                        img.src = g.gif_url;
                        const alt2 = g.gift_name || 'Sovg\'a';
        img.alt = alt2;
                        img.className = 'donate-donor-gift-img';
                        info.appendChild(img);
                    }
                    const txtWrap = document.createElement('div');
                    const t = document.createElement('strong');
                    t.textContent = `${g.gift_emoji} ${g.gift_name} ×${g.quantity} — @${g.sender_username} → @${g.recipient_username}`;
                    const s = document.createElement('div');
                    s.className = 'muted';
                    s.textContent = `Efir #${g.stream_id} • ${g.coins_cost} Coins (${formatAdminUzs(g.amount_uzs)}) • ${formatDate(g.created_at)}`;
                    txtWrap.append(t, s);
                    info.appendChild(txtWrap);
                    row.appendChild(info);
                    giftList.appendChild(row);
                });
            }
        }
    } catch (err) {
        showToast(err.message);
    }
}

function renderAdminSmsOtpsList(otps) {
    const list = document.getElementById('adminSmsOtpList');
    if (!list) return;
    list.textContent = '';
    if (!otps.length) {
        list.appendChild(createEmptyNote('SMS OTP so\'rovlari hali yo\'q.'));
        return;
    }
    otps.forEach((o) => {
        const row = document.createElement('div');
        row.className = 'admin-row';
        const info = document.createElement('div');
        const t = document.createElement('strong');
        t.textContent = `${o.phone} (${o.purpose}) [${o.status}]`;
        const s = document.createElement('div');
        s.className = 'muted';
        s.textContent = `Urinish: ${o.attempts} • IP: ${o.ip_address || '-'} • ${formatDate(o.created_at)}`;
        info.append(t, s);
        row.appendChild(info);
        list.appendChild(row);
    });
}

async function runAdminCleanupSystem() {
    try {
        const res = await apiFetch('admin.php?action=cleanup_system', { method: 'POST', body: JSON.stringify({}) });
        showToast(res.message || 'Tizim tozalandi');
        await loadAdminOverview();
        await loadAdminSettingsAndAudit();
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminSmsOtps() {
    try {
        const res = await apiFetch('admin.php?action=sms_otps&limit=25');
        renderAdminSmsOtpsList(res.otps || []);
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminAuditOnly() {
    try {
        const actionType = document.getElementById('adminAuditTypeFilter')?.value || 'all';
        const q = (document.getElementById('adminAuditSearch')?.value || '').trim();
        const logRes = await apiFetch(`admin.php?action=audit_logs&limit=100&action_type=${encodeURIComponent(actionType)}&q=${encodeURIComponent(q)}`);
        renderAuditList('adminFullAuditList', logRes.audit_logs || []);
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminSettingsAndAudit() {
    try {
        const actionType = document.getElementById('adminAuditTypeFilter')?.value || 'all';
        const q = (document.getElementById('adminAuditSearch')?.value || '').trim();
        const [setRes, logRes, otpRes] = await Promise.all([
            apiFetch('admin.php?action=settings'),
            apiFetch(`admin.php?action=audit_logs&limit=100&action_type=${encodeURIComponent(actionType)}&q=${encodeURIComponent(q)}`),
            apiFetch('admin.php?action=sms_otps&limit=25'),
        ]);
        const settings = setRes.settings || {};
        adminState.settings = settings;
        renderAdminFlagsSummary(settings);
        if (adminState.health) {
            renderAdminHealth(adminState.health);
        } else {
            loadAdminOverview();
        }

        const regEl = document.getElementById('setRegEnabled');
        const donEl = document.getElementById('setDonationsEnabled');
        const liveEl = document.getElementById('setLiveEnabled');
        const maintEl = document.getElementById('setMaintenanceMode');
        const phoneModeEl = document.getElementById('setPhoneAuthMode');
        const bannedEl = document.getElementById('setBannedWords');
        const annEl = document.getElementById('setSiteAnnouncement');
        if (regEl) regEl.checked = settings.registration_enabled === '1';
        if (donEl) donEl.checked = settings.donations_enabled === '1';
        if (liveEl) liveEl.checked = settings.live_enabled === '1';
        if (maintEl) maintEl.checked = settings.maintenance_mode === '1';
        if (phoneModeEl) phoneModeEl.value = settings.phone_auth_mode === 'otp' ? 'otp' : 'direct';
        if (bannedEl) bannedEl.value = settings.banned_words || '';
        if (annEl) annEl.value = settings.site_announcement || '';

        renderAdminSmsOtpsList(otpRes.otps || []);
        renderAuditList('adminFullAuditList', logRes.audit_logs || []);
    } catch (err) {
        showToast(err.message);
    }
}

async function runAdminSpamScan() {
    const list = document.getElementById('adminSpamScanList');
    if (!list) return;
    list.textContent = 'Skanerlanmoqda...';
    try {
        const res = await apiFetch('admin.php?action=spam_scan');
        list.textContent = '';
        if (res.message && !(res.words || []).length) {
            list.appendChild(createEmptyNote(res.message));
            return;
        }
        const matches = res.matches || [];
        if (!matches.length) {
            list.appendChild(createEmptyNote(`Tekshirildi (${(res.words || []).length} ta so'z): taqiqlangan kontent topilmadi.`));
            return;
        }
        matches.forEach((m) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const info = document.createElement('div');
            const t = document.createElement('strong');
            t.textContent = `[${m.kind.toUpperCase()}] #${m.id} @${m.username} (so'z: "${m.matched}")`;
            const s = document.createElement('div');
            s.className = 'muted';
            s.textContent = m.excerpt;
            info.append(t, s);

            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
            delBtn.textContent = 'O\'chirish';
            delBtn.onclick = async () => {
                const act = m.kind === 'comment' ? 'delete_comment' : 'delete_post';
                const payload = m.kind === 'comment' ? { comment_id: m.id } : { post_id: m.id };
                await apiFetch(`admin.php?action=${act}`, { method: 'POST', body: JSON.stringify(payload) });
                showToast('O\'chirildi');
                await runAdminSpamScan();
            };
            row.append(info, delBtn);
            list.appendChild(row);
        });
    } catch (err) {
        list.textContent = err.message;
    }
}

async function handleCreatePromoSubmit(e) {
    e.preventDefault();
    try {
        const res = await apiFetch('admin.php?action=create_promo', {
            method: 'POST',
            body: JSON.stringify({
                code: (document.getElementById('promoCodeInput')?.value || '').trim(),
                reward_uzs: Number(document.getElementById('promoUzsInput')?.value || 0),
                reward_coins: Number(document.getElementById('promoCoinsInput')?.value || 0),
                max_uses: Number(document.getElementById('promoMaxUsesInput')?.value || 100),
                days_valid: Number(document.getElementById('promoDaysInput')?.value || 30),
                note: (document.getElementById('promoNoteInput')?.value || '').trim(),
            }),
        });
        showToast(res.message || 'Promo yaratildi');
        e.target.reset();
        await loadAdminPromosAndGifts();
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminPromosAndGifts() {
    const promosList = document.getElementById('adminPromosList');
    const giftsList = document.getElementById('adminGiftCatalogList');
    if (!promosList || !giftsList) return;
    try {
        const res = await apiFetch('admin.php?action=promos');
        const promos = res.promos || [];
        promosList.textContent = '';
        if (!promos.length) {
            promosList.appendChild(createEmptyNote('Hozircha promo kodlar yaratilmagan. Yuqoridagi formadan yarating.'));
        } else {
            promos.forEach((p) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const t = document.createElement('strong');
                t.textContent = `${p.code} ${p.is_active ? '[FAOL]' : '[TO\'XTATILGAN]'}`;
                const s = document.createElement('div');
                s.className = 'muted';
                const expTxt = p.expires_at ? ` • Muddat: ${formatDate(p.expires_at)}` : ' • Cheksiz';
                s.textContent = `${formatAdminUzs(p.reward_uzs)} + ${p.reward_coins} Tanga • Ishlatildi: ${p.used_count}/${p.max_uses}${expTxt}${p.note ? ' • ' + p.note : ''}`;
                info.append(t, s);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                const togBtn = document.createElement('button');
                togBtn.type = 'button';
                togBtn.className = 'btn btn-secondary btn-xs';
                togBtn.textContent = p.is_active ? 'To\'xtatish' : 'Yoqish';
                togBtn.onclick = async () => {
                    const r = await apiFetch('admin.php?action=toggle_promo', { method: 'POST', body: JSON.stringify({ promo_id: p.id }) });
                    showToast(r.message || 'Yangilandi');
                    await loadAdminPromosAndGifts();
                };
                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                delBtn.textContent = 'O\'chirish';
                delBtn.onclick = async () => {
                    await apiFetch('admin.php?action=delete_promo', { method: 'POST', body: JSON.stringify({ promo_id: p.id }) });
                    showToast('Promo o\'chirildi');
                    await loadAdminPromosAndGifts();
                };
                acts.append(togBtn, delBtn);
                row.append(info, acts);
                promosList.appendChild(row);
            });
        }

        const donGifts = res.donate_gifts || [];
        const liveMap = new Map((res.live_gifts || []).map((g) => [g.code, g]));
        giftsList.textContent = '';
        donGifts.forEach((g) => {
            const liveItem = liveMap.get(g.code);
            const row = document.createElement('div');
            row.className = 'admin-row';

            const info = document.createElement('div');
            info.style.display = 'flex';
            info.style.alignItems = 'center';
            info.style.gap = '10px';
            if (g.gif_url && /^assets\/gifts\/[a-z0-9_-]+\.gif$/i.test(g.gif_url)) {
                const img = document.createElement('img');
                img.src = g.gif_url;
                img.alt = g.emoji;
                img.className = 'donate-donor-gift-img';
                info.appendChild(img);
            }
            const ttlWrap = document.createElement('div');
            const nm = document.createElement('strong');
            nm.textContent = `${g.emoji} ${g.name} (${g.code})`;
            const sub = document.createElement('div');
            sub.className = 'muted';
            sub.textContent = liveItem ? 'Post Donat + Live Efir' : 'Post Donat stikeri';
            ttlWrap.append(nm, sub);
            info.appendChild(ttlWrap);

            const controls = document.createElement('div');
            controls.className = 'admin-filter-group';

            const uzsInp = document.createElement('input');
            uzsInp.type = 'number';
            uzsInp.className = 'admin-input';
            uzsInp.style.width = '115px';
            uzsInp.min = '500';
            uzsInp.step = '500';
            uzsInp.value = String(g.uzs);
            uzsInp.title = 'Donat narxi (UZS)';

            let coinsInp = null;
            if (liveItem) {
                coinsInp = document.createElement('input');
                coinsInp.type = 'number';
                coinsInp.className = 'admin-input';
                coinsInp.style.width = '88px';
                coinsInp.min = '1';
                coinsInp.value = String(liveItem.coins);
                coinsInp.title = 'Live efir tangasi (Coins)';
            }

            const chkWrap = document.createElement('label');
            chkWrap.className = 'admin-check-row';
            const enChk = document.createElement('input');
            enChk.type = 'checkbox';
            enChk.checked = g.enabled !== false;
            chkWrap.append(enChk, document.createTextNode('Faol'));

            const saveBtn = document.createElement('button');
            saveBtn.type = 'button';
            saveBtn.className = 'btn btn-primary btn-xs';
            saveBtn.textContent = 'Saqlash';
            saveBtn.onclick = async () => {
                const payload = {
                    code: g.code,
                    donate_uzs: Number(uzsInp.value || g.uzs),
                    enabled: enChk.checked,
                };
                if (coinsInp) payload.coins = Number(coinsInp.value || liveItem.coins);
                const r = await apiFetch('admin.php?action=save_gift_config', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                showToast(r.message || 'Saqlandi');
            };

            controls.appendChild(uzsInp);
            if (coinsInp) controls.appendChild(coinsInp);
            controls.append(chkWrap, saveBtn);

            row.append(info, controls);
            giftsList.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

async function loadAdminPayouts() {
    const list = document.getElementById('adminPayoutsList');
    if (!list) return;
    const status = document.getElementById('adminPayoutStatusFilter')?.value || 'all';
    list.replaceChildren(createSkeletonRows(3));
    try {
        const res = await apiFetch(`admin.php?action=payouts&status=${encodeURIComponent(status)}`);
        list.textContent = '';
        const rows = Array.isArray(res.payouts) ? res.payouts : [];
        if (rows.length === 0) {
            list.appendChild(createEmptyState({
                icon: 'wallet',
                title: 'Pul yechish so\'rovlari yo\'q',
                subtitle: 'Hozircha Uzcard/Humo kartaga chiqarish so\'rovlari kelib tushmagan.',
                compact: true,
            }));
            return;
        }
        rows.forEach((p) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const info = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = `@${p.username} — ${Number(p.amount_uzs || 0).toLocaleString('uz-UZ')} so'm`;
            const sub = document.createElement('div');
            sub.className = 'muted';
            sub.style.fontSize = '0.8rem';
            sub.textContent = `${p.card_number} (${p.card_holder}) • ${formatDate(p.created_at)}${p.admin_note ? ' • ' + p.admin_note : ''}`;
            info.append(title, sub);

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';
            const badge = document.createElement('span');
            badge.className = `status-pill ${p.status}`;
            badge.textContent = p.status === 'approved' ? 'Tasdiqlangan' : (p.status === 'rejected' ? 'Rad etilgan' : 'Kutilmoqda');
            acts.appendChild(badge);

            if (p.status === 'pending') {
                const appBtn = document.createElement('button');
                appBtn.type = 'button';
                appBtn.className = 'btn btn-primary btn-xs';
                appBtn.textContent = 'Tasdiqlash';
                appBtn.onclick = async () => {
                    appBtn.disabled = true;
                    try {
                        const r = await apiFetch('admin.php?action=process_payout', {
                            method: 'POST',
                            body: JSON.stringify({ payout_id: p.id, decision: 'approve' }),
                        });
                        showToast(r.message);
                        await loadAdminPayouts();
                    } catch (err) {
                        showToast(err.message);
                        appBtn.disabled = false;
                    }
                };

                const rejBtn = document.createElement('button');
                rejBtn.type = 'button';
                rejBtn.className = 'btn btn-danger btn-xs';
                rejBtn.textContent = 'Rad etish';
                rejBtn.onclick = async () => {
                    const note = typeof window.miloModal !== 'undefined'
                        ? await window.miloModal.prompt({
                            title: 'So\'rovni rad etish',
                            message: 'Sababini kiriting (mablag\' foydalanuvchi hamyoniga qaytariladi):',
                            placeholder: 'Masalan: Karta egasi mos kelmadi',
                            confirmLabel: 'Rad etish va qaytarish',
                        })
                        : '';
                    if (note === null) return;
                    rejBtn.disabled = true;
                    try {
                        const r = await apiFetch('admin.php?action=process_payout', {
                            method: 'POST',
                            body: JSON.stringify({ payout_id: p.id, decision: 'reject', admin_note: note.trim() }),
                        });
                        showToast(r.message);
                        await loadAdminPayouts();
                    } catch (err) {
                        showToast(err.message);
                        rejBtn.disabled = false;
                    }
                };
                acts.append(appBtn, rejBtn);
            }

            row.append(info, acts);
            list.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

function syncAdminFeaturesCounter(defs, settings) {
    const badge = document.getElementById('adminFeaturesCountBadge');
    if (!badge || !defs) return;
    const keys = Object.keys(defs);
    const onCount = keys.filter((k) => (settings?.[k] ?? '1') === '1').length;
    badge.textContent = `${onCount} / ${keys.length} faol`;
}

async function saveAdminFeatureFlagsBatch(flagsObj, successToast = null) {
    const res = await apiFetch('admin.php?action=save_feature_flags', {
        method: 'POST',
        body: JSON.stringify({ flags: flagsObj }),
    });
    adminState.settings = res.settings || adminState.settings;
    if (res.feature_definitions) adminState.featureDefinitions = res.feature_definitions;
    renderAdminFlagsSummary(adminState.settings);
    syncAdminFeaturesCounter(adminState.featureDefinitions || {}, adminState.settings || {});
    if (successToast || res.message) showToast(successToast || res.message);
    return res;
}

async function setAllAdminFeatures(enableAll) {
    const defs = adminState.featureDefinitions || {};
    const keys = Object.keys(defs);
    if (!keys.length) return;

    if (!enableAll && typeof window.miloModal !== 'undefined') {
        const confirmed = await window.miloModal.confirm({
            title: 'Barcha funksiyalarni o\'chirish',
            message: 'Platformadagi barcha 21 ta foydalanuvchi funksiyasini vaqtincha o\'chirib qo\'yishga ishonchingiz komilmi? Admin panel ishlayveradi.',
            confirmLabel: 'Hammasini o\'chirish',
            danger: true,
        });
        if (!confirmed) return;
    }

    const payload = {};
    keys.forEach((k) => { payload[k] = enableAll; });
    try {
        await saveAdminFeatureFlagsBatch(
            payload,
            enableAll ? 'Barcha funksiyalar yoqildi!' : 'Barcha funksiyalar o\'chirildi!'
        );
        renderAdminFeaturesGrid(defs, adminState.settings);
    } catch (err) {
        showToast(err.message);
    }
}

function renderAdminFeaturesGrid(defs, settings) {
    const grid = document.getElementById('adminFeaturesGrid');
    if (!grid) return;
    grid.textContent = '';

    const groups = new Map();
    Object.entries(defs || {}).forEach(([key, meta]) => {
        const gName = meta.group || 'Boshqa';
        if (!groups.has(gName)) groups.set(gName, []);
        groups.get(gName).push({ key, label: meta.label || key, enabled: (settings?.[key] ?? '1') === '1' });
    });

    syncAdminFeaturesCounter(defs, settings);

    groups.forEach((items, groupName) => {
        const section = document.createElement('div');
        section.className = 'admin-feature-group';

        const title = document.createElement('h3');
        title.className = 'admin-feature-group-title';
        title.textContent = groupName;
        section.appendChild(title);

        const list = document.createElement('div');
        list.className = 'admin-feature-list';

        items.forEach((item) => {
            const row = document.createElement('label');
            row.className = 'admin-feature-row';

            const left = document.createElement('div');
            left.className = 'admin-feature-meta';
            const lbl = document.createElement('strong');
            lbl.textContent = item.label;
            const code = document.createElement('small');
            code.className = 'muted';
            code.textContent = item.enabled ? 'Holati: Yoqiq' : 'Holati: O\'chiq';
            left.append(lbl, code);

            const sw = document.createElement('span');
            sw.className = 'admin-switch';
            const inp = document.createElement('input');
            inp.type = 'checkbox';
            inp.checked = item.enabled;
            inp.dataset.featureKey = item.key;
            const slider = document.createElement('span');
            slider.className = 'admin-switch-slider';
            sw.append(inp, slider);

            inp.addEventListener('change', async () => {
                const nextState = inp.checked;
                inp.disabled = true;
                try {
                    await saveAdminFeatureFlagsBatch(
                        { [item.key]: nextState },
                        `${item.label}: ${nextState ? 'Yoqildi' : 'O\'chirildi'}`
                    );
                    code.textContent = nextState ? 'Holati: Yoqiq' : 'Holati: O\'chiq';
                } catch (err) {
                    inp.checked = !nextState;
                    showToast(err.message);
                } finally {
                    inp.disabled = false;
                }
            });

            row.append(left, sw);
            list.appendChild(row);
        });

        section.appendChild(list);
        grid.appendChild(section);
    });
}

async function loadAdminFeaturesPanel() {
    const grid = document.getElementById('adminFeaturesGrid');
    if (grid) grid.replaceChildren(createSkeletonRows(4));
    try {
        const res = await apiFetch('admin.php?action=settings');
        adminState.settings = res.settings || {};
        adminState.featureDefinitions = res.feature_definitions || {};
        renderAdminFlagsSummary(adminState.settings);
        renderAdminFeaturesGrid(adminState.featureDefinitions, adminState.settings);
    } catch (err) {
        if (grid) grid.textContent = err.message;
        showToast(err.message);
    }
}
