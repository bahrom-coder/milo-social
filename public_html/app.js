'use strict';

const API_BASE = 'api';
const TOKEN_KEY = 'social_mvp_token';
const USER_KEY = 'social_mvp_user';
const THEME_KEY = 'social_mvp_theme';
const APP_NAME_KEY = 'social_mvp_app_name';
const APP_TAGLINE_KEY = 'social_mvp_app_tagline';
const MAX_IMAGE_BYTES = 3 * 1024 * 1024;
const MAX_VIDEO_BYTES = 25 * 1024 * 1024;
const MAX_AUDIO_BYTES = 10 * 1024 * 1024;
const MAX_DOC_BYTES = 10 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
const ALLOWED_VIDEO_TYPES = ['video/mp4', 'video/webm'];
const POST_REACTIONS = [
    { key: 'like', emoji: '👍' },
    { key: 'love', emoji: '❤️' },
    { key: 'fire', emoji: '🔥' },
    { key: 'laugh', emoji: '😂' },
    { key: 'wow', emoji: '😮' },
];
const MSG_EMOJIS = ['❤️', '🔥', '😂', '👍', '😮'];
const PAGE_LIMIT = 10;

const state = {
    offset: 0,
    hasMore: false,
    loading: false,
    feedMode: 'all',
    activeTag: null,
    profileQuery: null,
    profileTab: 'posts',
    chatFolder: 'all',
    chatPartnerArchived: false,
    toastTimer: null,
    notifPollTimer: null,
    dmPollTimer: null,
    activeChatUserId: 0,
    lastMessageId: 0,
    replyToMessage: null,
    sseSource: null,
    siteFlags: null,
};

function isFeatureOn(key) {
    const flags = state.siteFlags || window.__miloSiteFlags || null;
    if (!flags || typeof flags !== 'object') return true;
    return flags[key] !== false;
}
window.isFeatureOn = isFeatureOn;

function applyFeatureVisibilityToChrome() {
    const linkFlagRules = [
        ['a[href="reels.html"]', 'reels_enabled'],
        ['a[href="watch.html"]', 'watch_party_enabled'],
        ['a[href="leaderboard.html"]', 'leaderboard_enabled'],
        ['a[href="messages.html"]', 'messages_enabled'],
        ['a[href^="groups.html"]', 'groups_enabled'],
        ['a[href="clubs.html"]', 'clubs_enabled'],
        ['a[href="spaces.html"]', 'spaces_enabled'],
        ['a[href="live.html"]', 'live_enabled'],
        ['a[href="market.html"]', 'market_enabled'],
        ['a[href="events.html"]', 'events_enabled'],
        ['a[href="jobs.html"]', 'jobs_enabled'],
    ];
    linkFlagRules.forEach(([sel, flag]) => {
        const enabled = isFeatureOn(flag);
        document.querySelectorAll(sel).forEach((el) => {
            if (el.closest('.nav-rail, .mobile-bottom-nav, .topbar-actions, .user-menu-panel')) {
                el.classList.toggle('hidden', !enabled);
            }
        });
    });

    const dmNavLink = document.getElementById('dmNavLink');
    if (dmNavLink) dmNavLink.classList.toggle('hidden', !isFeatureOn('messages_enabled'));

    const sideSearchBtn = document.getElementById('sideSearchTriggerBtn');
    if (sideSearchBtn) sideSearchBtn.classList.toggle('hidden', !isFeatureOn('search_enabled'));

    const mobileComposeBtn = document.getElementById('mobileComposeShortcutBtn');
    if (mobileComposeBtn) mobileComposeBtn.classList.toggle('hidden', !isFeatureOn('posts_create_enabled'));
}

function renderDisabledFeaturePage(selector, title, subtitle) {
    const target = document.querySelector(selector) || document.querySelector('.shell-content, .chat-layout, .rtc-stage-wrap, main');
    if (!target) return false;
    const card = document.createElement('section');
    card.className = 'card profile-card';
    card.appendChild(createEmptyState({
        icon: 'lock',
        title: title || 'Bo\'lim vaqtincha o\'chirilgan',
        subtitle: subtitle || 'Administrator ushbu funksiyani hozircha o\'chirib qo\'ygan.',
        actionLabel: 'Lentaga qaytish',
        onAction: () => {
            window.location.href = 'index.html';
        },
    }));
    target.replaceChildren(card);
    return true;
}
window.renderDisabledFeaturePage = renderDisabledFeaturePage;

document.addEventListener('DOMContentLoaded', () => {
    registerServiceWorker();
    initTheme();
    applyAppBranding();
    if (typeof initLanguageSelector === 'function') {
        initLanguageSelector();
    }

    const page = document.body.dataset.page;
    if (page === 'login') {
        initLoginPage();
    } else if (page === 'feed') {
        initFeedPage();
    } else if (page === 'reels') {
        initReelsPage();
    } else if (page === 'watch') {
        initWatchPage();
    } else if (page === 'leaderboard') {
        initLeaderboardPage();
    } else if (page === 'profile') {
        initProfilePage();
    } else if (page === 'messages') {
        initMessagesPage();
    } else if (page === 'groups') {
        initGroupsPage();
    } else if (page === 'spaces') {
        initSpacesPage();
    } else if (page === 'clubs') {
        if (typeof initClubsPage === 'function') initClubsPage();
    } else if (page === 'admin') {
        initAdminPage();
    } else if (page === 'call') {
        initCallPage();
    } else if (page === 'live') {
        initLivePage();
    } else if (page === 'market') {
        initMarketPage();
    } else if (page === 'events') {
        initEventsPage();
    } else if (page === 'jobs') {
        initJobsPage();
    }
});

/* ---------------- PWA Service Worker & Theme ---------------- */

function registerServiceWorker() {
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js').catch(() => {});
    }
}

function createUiIcon(name, sizeClass = 'ui-icon-sm') {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', sizeClass ? `ui-icon ${sizeClass}` : 'ui-icon');

    const paths = {
        sun: [
            ['circle', { cx: '12', cy: '12', r: '4' }],
            ['path', { d: 'M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41' }],
        ],
        moon: [
            ['path', { d: 'M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z' }],
        ],
        heart: [
            ['path', { d: 'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z' }],
        ],
        'heart-filled': [
            ['path', { d: 'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z', fill: 'currentColor' }],
        ],
        comment: [
            ['path', { d: 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z' }],
        ],
        repost: [
            ['polyline', { points: '17 1 21 5 17 9' }],
            ['path', { d: 'M3 11V9a4 4 0 0 1 4-4h14' }],
            ['polyline', { points: '7 23 3 19 7 15' }],
            ['path', { d: 'M21 13v2a4 4 0 0 1-4 4H3' }],
        ],
        bookmark: [
            ['path', { d: 'M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z' }],
        ],
        'bookmark-filled': [
            ['path', { d: 'M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z', fill: 'currentColor' }],
        ],
        note: [
            ['path', { d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' }],
            ['polyline', { points: '14 2 14 8 20 8' }],
            ['line', { x1: '16', y1: '13', x2: '8', y2: '13' }],
        ],
        image: [
            ['rect', { x: '3', y: '3', width: '18', height: '18', rx: '2' }],
            ['circle', { cx: '8.5', cy: '8.5', r: '1.5' }],
            ['polyline', { points: '21 15 16 10 5 21' }],
        ],
        globe: [
            ['circle', { cx: '12', cy: '12', r: '10' }],
            ['line', { x1: '2', y1: '12', x2: '22', y2: '12' }],
            ['path', { d: 'M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z' }],
        ],
        sparkles: [
            ['path', { d: 'M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z' }],
            ['path', { d: 'M19 3v4M21 5h-4' }],
        ],
        eye: [
            ['path', { d: 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z' }],
            ['circle', { cx: '12', cy: '12', r: '3' }],
        ],
        smile: [
            ['circle', { cx: '12', cy: '12', r: '10' }],
            ['path', { d: 'M8 14s1.5 2 4 2 4-2 4-2' }],
            ['line', { x1: '9', y1: '9', x2: '9.01', y2: '9' }],
            ['line', { x1: '15', y1: '9', x2: '15.01', y2: '9' }],
        ],
        donate: [
            ['circle', { cx: '12', cy: '12', r: '9' }],
            ['path', { d: 'M12 7v10' }],
            ['path', { d: 'M15 9.5a3 2.5 0 0 0-6 0c0 1.8 6 1.5 6 3.5a3 2.5 0 0 1-6 0' }],
        ],
        user: [
            ['path', { d: 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2' }],
            ['circle', { cx: '12', cy: '7', r: '4' }],
        ],
        settings: [
            ['circle', { cx: '12', cy: '12', r: '3' }],
            ['path', { d: 'M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.08a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.08a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z' }],
        ],
        wallet: [
            ['rect', { x: '2', y: '5', width: '20', height: '14', rx: '2' }],
            ['path', { d: 'M16 12h4' }],
            ['circle', { cx: '16', cy: '12', r: '1', fill: 'currentColor' }],
        ],
        shield: [
            ['path', { d: 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z' }],
        ],
        logout: [
            ['path', { d: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4' }],
            ['polyline', { points: '16 17 21 12 16 7' }],
            ['line', { x1: '21', y1: '12', x2: '9', y2: '12' }],
        ],
        lock: [
            ['rect', { x: '3', y: '11', width: '18', height: '11', rx: '2' }],
            ['path', { d: 'M7 11V7a5 5 0 0 1 10 0v4' }],
        ],
        unlock: [
            ['rect', { x: '3', y: '11', width: '18', height: '11', rx: '2' }],
            ['path', { d: 'M7 11V7a5 5 0 0 1 9.9-1' }],
        ],
        target: [
            ['circle', { cx: '12', cy: '12', r: '10' }],
            ['circle', { cx: '12', cy: '12', r: '6' }],
            ['circle', { cx: '12', cy: '12', r: '2' }],
        ],
        swords: [
            ['polyline', { points: '14.5 17.5 3 6 3 3 6 3 17.5 14.5' }],
            ['line', { x1: '13', y1: '19', x2: '19', y2: '13' }],
            ['line', { x1: '16', y1: '16', x2: '20', y2: '20' }],
            ['polyline', { points: '9.5 17.5 21 6 21 3 18 3 6.5 14.5' }],
        ],
        ticket: [
            ['path', { d: 'M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z' }],
            ['path', { d: 'M13 5v2M13 17v2M13 11v2' }],
        ],
        trophy: [
            ['path', { d: 'M6 9H4.5a2.5 2.5 0 0 1 0-5H6M18 9h1.5a2.5 2.5 0 0 0 0-5H18M4 22h16M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22M18 2H6v7a6 6 0 0 0 12 0V2Z' }],
        ],
        refresh: [
            ['polyline', { points: '23 4 23 10 17 10' }],
            ['path', { d: 'M20.49 15a9 9 0 1 1-2.12-9.36L23 10' }],
        ],
        mic: [
            ['path', { d: 'M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z' }],
            ['path', { d: 'M19 10v2a7 7 0 0 1-14 0v-2M12 19v3' }],
        ],
        'mic-off': [
            ['line', { x1: '2', y1: '2', x2: '22', y2: '22' }],
            ['path', { d: 'M18.89 13.23A7.12 7.12 0 0 0 19 12v-2M5 10v2a7 7 0 0 0 12 5M15 9.34V5a3 3 0 0 0-5.68-1.33M9 9v3a3 3 0 0 0 5.12 2.12M12 19v3' }],
        ],
        video: [
            ['polygon', { points: '23 7 16 12 23 17 23 7' }],
            ['rect', { x: '1', y: '5', width: '15', height: '14', rx: '2' }],
        ],
        'video-off': [
            ['path', { d: 'M16 16v1a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2m5.66 0H14a2 2 0 0 1 2 2v3.34l1 1L23 7v10M1 1l22 22' }],
        ],
        screen: [
            ['rect', { x: '2', y: '3', width: '20', height: '14', rx: '2' }],
            ['line', { x1: '8', y1: '21', x2: '16', y2: '21' }],
            ['line', { x1: '12', y1: '17', x2: '12', y2: '21' }],
        ],
        phone: [
            ['path', { d: 'M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z' }],
        ],
        search: [
            ['circle', { cx: '11', cy: '11', r: '8' }],
            ['line', { x1: '21', y1: '21', x2: '16.65', y2: '16.65' }],
        ],
        trash: [
            ['polyline', { points: '3 6 5 6 21 6' }],
            ['path', { d: 'M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2' }],
        ],
        flag: [
            ['path', { d: 'M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z' }],
            ['line', { x1: '4', y1: '22', x2: '4', y2: '15' }],
        ],
        users: [
            ['path', { d: 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2' }],
            ['circle', { cx: '9', cy: '7', r: '4' }],
            ['path', { d: 'M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75' }],
        ],
        megaphone: [
            ['path', { d: 'M3 11l18-5v12L3 13v-2zM11.6 16.8a3 3 0 1 1-5.8-1.6' }],
        ],
        mail: [
            ['rect', { x: '2', y: '4', width: '20', height: '16', rx: '2' }],
            ['polyline', { points: '22,6 12,13 2,6' }],
        ],
        check: [
            ['polyline', { points: '20 6 9 17 4 12' }],
        ],
        alert: [
            ['circle', { cx: '12', cy: '12', r: '10' }],
            ['line', { x1: '12', y1: '8', x2: '12', y2: '12' }],
            ['line', { x1: '12', y1: '16', x2: '12.01', y2: '16' }],
        ],
        key: [
            ['path', { d: 'M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4' }],
        ],
        qr: [
            ['rect', { x: '3', y: '3', width: '7', height: '7' }],
            ['rect', { x: '14', y: '3', width: '7', height: '7' }],
            ['rect', { x: '3', y: '14', width: '7', height: '7' }],
            ['path', { d: 'M14 14h3v3h-3zM17 17h4v4h-4zM14 21v-1M21 14v1' }],
        ],
        gift: [
            ['polyline', { points: '20 12 20 22 4 22 4 12' }],
            ['rect', { x: '2', y: '7', width: '20', height: '5' }],
            ['line', { x1: '12', y1: '22', x2: '12', y2: '7' }],
            ['path', { d: 'M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z' }],
        ],
        'more-horizontal': [
            ['circle', { cx: '12', cy: '12', r: '1', fill: 'currentColor' }],
            ['circle', { cx: '19', cy: '12', r: '1', fill: 'currentColor' }],
            ['circle', { cx: '5', cy: '12', r: '1', fill: 'currentColor' }],
        ],
        pin: [
            ['path', { d: 'M12 17v5M9 10.76a2 2 0 0 1-1.11 1.79l-1.78.9A2 2 0 0 0 5 15.24V16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.76a2 2 0 0 0-1.11-1.79l-1.78-.9A2 2 0 0 1 15 10.76V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z' }],
        ],
        edit: [
            ['path', { d: 'M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7' }],
            ['path', { d: 'M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z' }],
        ],
        reply: [
            ['polyline', { points: '9 17 4 12 9 7' }],
            ['path', { d: 'M20 18v-2a4 4 0 0 0-4-4H4' }],
        ],
        calendar: [
            ['rect', { x: '3', y: '4', width: '18', height: '18', rx: '2' }],
            ['line', { x1: '16', y1: '2', x2: '16', y2: '6' }],
            ['line', { x1: '8', y1: '2', x2: '8', y2: '6' }],
            ['line', { x1: '3', y1: '10', x2: '21', y2: '10' }],
        ],
        bell: [
            ['path', { d: 'M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9' }],
            ['path', { d: 'M13.73 21a2 2 0 0 1-3.46 0' }],
        ],
        plus: [
            ['line', { x1: '12', y1: '5', x2: '12', y2: '19' }],
            ['line', { x1: '5', y1: '12', x2: '19', y2: '12' }],
        ],
        x: [
            ['line', { x1: '18', y1: '6', x2: '6', y2: '18' }],
            ['line', { x1: '6', y1: '6', x2: '18', y2: '18' }],
        ],
        'thumbs-up': [
            ['path', { d: 'M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3' }],
        ],
        'thumbs-down': [
            ['path', { d: 'M10 15v4a3 3 0 0 0 3 3l4-9V2H5.72a2 2 0 0 0-2 1.7l-1.38 9a2 2 0 0 0 2 2.3zm7-13h2.67A2.31 2.31 0 0 1 22 4v7a2.31 2.31 0 0 1-2.33 2H17' }],
        ],
        play: [
            ['polygon', { points: '5 3 19 12 5 21 5 3', fill: 'currentColor' }],
        ],
        pause: [
            ['rect', { x: '6', y: '4', width: '4', height: '16', fill: 'currentColor' }],
            ['rect', { x: '14', y: '4', width: '4', height: '16', fill: 'currentColor' }],
        ],
        maximize: [
            ['polyline', { points: '15 3 21 3 21 9' }],
            ['polyline', { points: '9 21 3 21 3 15' }],
            ['line', { x1: '21', y1: '3', x2: '14', y2: '10' }],
            ['line', { x1: '3', y1: '21', x2: '10', y2: '14' }],
        ],
        minimize: [
            ['polyline', { points: '4 14 10 14 10 20' }],
            ['polyline', { points: '20 10 14 10 14 4' }],
            ['line', { x1: '14', y1: '10', x2: '21', y2: '3' }],
            ['line', { x1: '3', y1: '21', x2: '10', y2: '14' }],
        ],
        'arrow-left': [
            ['line', { x1: '19', y1: '12', x2: '5', y2: '12' }],
            ['polyline', { points: '12 19 5 12 12 5' }],
        ],
        file: [
            ['path', { d: 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z' }],
            ['polyline', { points: '14 2 14 8 20 8' }],
        ],
        forward: [
            ['polyline', { points: '15 17 20 12 15 7' }],
            ['path', { d: 'M4 18v-2a4 4 0 0 1 4-4h12' }],
        ],
        archive: [
            ['polyline', { points: '21 8 21 21 3 21 3 8' }],
            ['rect', { x: '1', y: '3', width: '22', height: '5' }],
            ['line', { x1: '10', y1: '12', x2: '14', y2: '12' }],
        ],
    };

    (paths[name] || []).forEach(([tag, attrs]) => {
        const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
        Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, v));
        svg.appendChild(el);
    });
    return svg;
}

function createMiloMarkSvg() {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', 'M5 17V7.4c0-.9.7-1.6 1.6-1.6.5 0 1 .2 1.3.7L12 12l4.1-5.5c.3-.5.8-.7 1.3-.7.9 0 1.6.7 1.6 1.6V17');
    path.setAttribute('fill', 'none');
    path.setAttribute('stroke', 'currentColor');
    path.setAttribute('stroke-width', '2.5');
    path.setAttribute('stroke-linecap', 'round');
    path.setAttribute('stroke-linejoin', 'round');
    svg.appendChild(path);
    return svg;
}

function createSkeletonFeed(count = 3) {
    const wrap = document.createElement('div');
    wrap.className = 'skeleton-stack';
    for (let i = 0; i < count; i += 1) {
        const card = document.createElement('div');
        card.className = 'card skeleton-card';
        const row = document.createElement('div');
        row.className = 'skeleton-row';
        const av = document.createElement('div');
        av.className = 'skeleton skeleton-avatar';
        const col = document.createElement('div');
        col.className = 'skeleton-col';
        const l1 = document.createElement('div');
        l1.className = 'skeleton skeleton-line w-40';
        const l2 = document.createElement('div');
        l2.className = 'skeleton skeleton-line w-25';
        col.append(l1, l2);
        row.append(av, col);

        const body1 = document.createElement('div');
        body1.className = 'skeleton skeleton-line h-14 w-85';
        const body2 = document.createElement('div');
        body2.className = 'skeleton skeleton-line w-65';
        card.append(row, body1, body2);
        if (i === 0) {
            const media = document.createElement('div');
            media.className = 'skeleton skeleton-media';
            card.appendChild(media);
        }
        const pills = document.createElement('div');
        pills.className = 'skeleton-pill-row';
        for (let p = 0; p < 3; p += 1) {
            const pill = document.createElement('div');
            pill.className = 'skeleton skeleton-pill';
            pills.appendChild(pill);
        }
        card.appendChild(pills);
        wrap.appendChild(card);
    }
    return wrap;
}

function createSkeletonRows(count = 3) {
    const wrap = document.createElement('div');
    wrap.className = 'skeleton-stack';
    for (let i = 0; i < count; i += 1) {
        const card = document.createElement('div');
        card.className = 'card skeleton-card';
        const row = document.createElement('div');
        row.className = 'skeleton-row';
        const av = document.createElement('div');
        av.className = 'skeleton skeleton-avatar';
        const col = document.createElement('div');
        col.className = 'skeleton-col';
        const l1 = document.createElement('div');
        l1.className = 'skeleton skeleton-line w-65';
        const l2 = document.createElement('div');
        l2.className = 'skeleton skeleton-line w-40';
        col.append(l1, l2);
        row.append(av, col);
        card.appendChild(row);
        wrap.appendChild(card);
    }
    return wrap;
}

function createEmptyState({ icon = 'sparkles', title, subtitle = '', actionLabel = '', onAction = null, compact = false }) {
    const box = document.createElement('div');
    box.className = `empty-state${compact ? ' compact' : ''}`;
    const ic = document.createElement('div');
    ic.className = 'empty-state-icon';
    ic.appendChild(createUiIcon(icon, ''));
    const h = document.createElement('h3');
    h.className = 'empty-state-title';
    h.textContent = title || 'Hozircha bo\'sh';
    box.append(ic, h);
    if (subtitle) {
        const p = document.createElement('p');
        p.className = 'empty-state-desc';
        p.textContent = subtitle;
        box.appendChild(p);
    }
    if (actionLabel && typeof onAction === 'function') {
        const acts = document.createElement('div');
        acts.className = 'empty-state-actions';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-primary btn-sm';
        btn.textContent = actionLabel;
        btn.onclick = onAction;
        acts.appendChild(btn);
        box.appendChild(acts);
    }
    return box;
}

function createErrorState({ title = 'Ma\'lumotni yuklab bo\'lmadi', subtitle = '', retryLabel = 'Qayta urinish', onRetry = null, compact = false }) {
    const box = document.createElement('div');
    box.className = `error-state${compact ? ' compact' : ''}`;
    const ic = document.createElement('div');
    ic.className = 'error-state-icon';
    ic.appendChild(createUiIcon('alert', ''));
    const h = document.createElement('h3');
    h.className = 'error-state-title';
    h.textContent = title;
    box.append(ic, h);
    if (subtitle) {
        const p = document.createElement('p');
        p.className = 'error-state-desc';
        p.textContent = subtitle;
        box.appendChild(p);
    }
    if (typeof onRetry === 'function') {
        const acts = document.createElement('div');
        acts.className = 'error-state-actions';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-secondary btn-sm';
        btn.append(createUiIcon('refresh', 'ui-icon-xs'), document.createTextNode(retryLabel));
        btn.onclick = onRetry;
        acts.appendChild(btn);
        box.appendChild(acts);
    }
    return box;
}

window.miloModal = (() => {
    const open = ({
        mode = 'confirm',
        title = 'Tasdiqlash',
        message = '',
        placeholder = '',
        defaultValue = '',
        multiline = false,
        required = false,
        minLength = 0,
        maxLength = 1000,
        confirmLabel = 'Saqlash',
        cancelLabel = 'Bekor qilish',
        danger = false,
        icon = '',
    } = {}) => new Promise((resolve) => {
        const existing = document.getElementById('miloDialogBackdrop');
        if (existing) existing.remove();

        const backdrop = document.createElement('div');
        backdrop.id = 'miloDialogBackdrop';
        backdrop.className = 'modal-backdrop';
        backdrop.setAttribute('role', 'dialog');
        backdrop.setAttribute('aria-modal', 'true');

        const box = document.createElement('div');
        box.className = 'card modal-box milo-dialog-box';

        const head = document.createElement('div');
        head.className = 'milo-dialog-head';
        const titleWrap = document.createElement('div');
        titleWrap.className = 'milo-dialog-title-wrap';
        const iconName = icon || (danger ? 'alert' : (mode === 'prompt' ? 'edit' : 'sparkles'));
        const iconWrap = document.createElement('div');
        iconWrap.className = `milo-dialog-icon${danger ? ' danger' : ''}`;
        iconWrap.appendChild(createUiIcon(iconName, ''));
        const titleEl = document.createElement('h3');
        titleEl.className = 'milo-dialog-title';
        titleEl.textContent = title;
        titleWrap.append(iconWrap, titleEl);

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn btn-ghost btn-xs icon-btn';
        closeBtn.setAttribute('aria-label', 'Yopish');
        closeBtn.appendChild(createUiIcon('x', 'ui-icon-xs'));
        head.append(titleWrap, closeBtn);
        box.appendChild(head);

        if (message) {
            const msgEl = document.createElement('p');
            msgEl.className = 'milo-dialog-message';
            msgEl.textContent = message;
            box.appendChild(msgEl);
        }

        let inputEl = null;
        const errEl = document.createElement('div');
        errEl.className = 'milo-dialog-error hidden';

        if (mode === 'prompt') {
            inputEl = multiline ? document.createElement('textarea') : document.createElement('input');
            inputEl.className = multiline ? 'milo-dialog-textarea' : 'milo-dialog-input';
            if (multiline) {
                inputEl.rows = 3;
            } else {
                inputEl.type = 'text';
            }
            if (placeholder) inputEl.placeholder = placeholder;
            inputEl.maxLength = maxLength;
            inputEl.value = defaultValue ?? '';
            box.append(inputEl, errEl);
        }

        const actions = document.createElement('div');
        actions.className = 'milo-dialog-actions';
        const cancelBtn = document.createElement('button');
        cancelBtn.type = 'button';
        cancelBtn.className = 'btn btn-secondary btn-sm';
        cancelBtn.textContent = cancelLabel;

        const okBtn = document.createElement('button');
        okBtn.type = 'button';
        okBtn.className = `btn btn-sm ${danger ? 'btn-danger' : 'btn-primary'}`;
        okBtn.textContent = confirmLabel;

        if (mode !== 'info') actions.appendChild(cancelBtn);
        actions.appendChild(okBtn);
        box.appendChild(actions);
        backdrop.appendChild(box);
        document.body.appendChild(backdrop);

        const cleanup = (val) => {
            document.removeEventListener('keydown', onKeyDown);
            backdrop.remove();
            resolve(val);
        };

        const cancelValue = mode === 'prompt' ? null : false;

        const submit = () => {
            if (mode === 'prompt' && inputEl) {
                const v = inputEl.value;
                const trimmed = v.trim();
                if (required && !trimmed) {
                    errEl.textContent = 'Maydonni to\'ldiring';
                    errEl.classList.remove('hidden');
                    inputEl.focus();
                    return;
                }
                if (minLength > 0 && trimmed.length < minLength) {
                    errEl.textContent = `Kamida ${minLength} ta belgi kiriting`;
                    errEl.classList.remove('hidden');
                    inputEl.focus();
                    return;
                }
                cleanup(v);
                return;
            }
            cleanup(true);
        };

        const onKeyDown = (ev) => {
            if (ev.key === 'Escape') {
                ev.preventDefault();
                cleanup(cancelValue);
            } else if (ev.key === 'Enter' && (!multiline || ev.ctrlKey || ev.metaKey)) {
                ev.preventDefault();
                submit();
            }
        };
        document.addEventListener('keydown', onKeyDown);

        closeBtn.onclick = () => cleanup(cancelValue);
        cancelBtn.onclick = () => cleanup(cancelValue);
        backdrop.onclick = (ev) => {
            if (ev.target === backdrop) cleanup(cancelValue);
        };
        okBtn.onclick = submit;

        setTimeout(() => {
            if (inputEl) {
                inputEl.focus();
                inputEl.select();
            } else {
                okBtn.focus();
            }
        }, 20);
    });

    return {
        confirm: (opts = {}) => open({ mode: 'confirm', confirmLabel: 'Tasdiqlash', ...opts }),
        prompt: (opts = {}) => open({ mode: 'prompt', confirmLabel: 'Davom etish', ...opts }),
        info: (opts = {}) => open({ mode: 'info', confirmLabel: 'Tushunarli', ...opts }),
    };
})();

function initTheme() {
    const saved = localStorage.getItem(THEME_KEY);
    applyTheme(saved || 'dark');

    const toggle = () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        localStorage.setItem(THEME_KEY, next);
        applyTheme(next);
    };

    const btn = document.getElementById('themeToggleBtn');
    if (btn && !btn.dataset.boundTheme) {
        btn.dataset.boundTheme = '1';
        btn.addEventListener('click', toggle);
    }
    window.__toggleMiloTheme = toggle;
}

function applyTheme(theme) {
    const root = document.documentElement;
    root.classList.add('theme-switching');
    root.dataset.theme = theme;
    const isDark = theme === 'dark';
    const btn = document.getElementById('themeToggleBtn');
    if (btn) {
        btn.replaceChildren(createUiIcon(isDark ? 'sun' : 'moon', ''));
        btn.title = isDark ? 'Yorug\' mavzu' : 'Tungi mavzu';
    }
    const navTrack = document.getElementById('navThemePillTrack');
    const navBtn = document.getElementById('navThemeSwitchBtn');
    if (navTrack) navTrack.classList.toggle('on', isDark);
    if (navBtn) navBtn.setAttribute('aria-pressed', String(isDark));
    void root.offsetHeight;
    window.requestAnimationFrame(() => root.classList.remove('theme-switching'));
}

function setupNavRailEnhancements() {
    const railCard = document.querySelector('.nav-rail-card');
    if (!railCard) return;

    const dmLink = railCard.querySelector('a[href="messages.html"]');
    if (dmLink && !document.getElementById('navDmBadge')) {
        const b = document.createElement('span');
        b.id = 'navDmBadge';
        b.className = 'nav-rail-badge hidden';
        dmLink.appendChild(b);
    }

    if (!document.getElementById('navRailThemeFooter')) {
        const footer = document.createElement('div');
        footer.id = 'navRailThemeFooter';
        footer.className = 'nav-rail-footer nav-rail-desktop-only';

        const swBtn = document.createElement('button');
        swBtn.type = 'button';
        swBtn.id = 'navThemeSwitchBtn';
        swBtn.className = 'nav-theme-switch-btn';
        const isDark = document.documentElement.dataset.theme === 'dark';
        swBtn.setAttribute('aria-pressed', String(isDark));

        const left = document.createElement('span');
        left.className = 'nav-theme-switch-left';
        const lbl = document.createElement('span');
        lbl.textContent = 'Kecha rejimi';
        left.append(createUiIcon('moon', 'ui-icon-sm'), lbl);

        const track = document.createElement('span');
        track.id = 'navThemePillTrack';
        track.className = `theme-pill-track${isDark ? ' on' : ''}`;
        const thumb = document.createElement('span');
        thumb.className = 'theme-pill-thumb';
        track.appendChild(thumb);

        swBtn.append(left, track);
        swBtn.addEventListener('click', () => {
            if (typeof window.__toggleMiloTheme === 'function') {
                window.__toggleMiloTheme();
            }
        });

        footer.appendChild(swBtn);
        railCard.appendChild(footer);
    }

    const mobileComposeBtn = document.getElementById('mobileComposeShortcutBtn');
    if (mobileComposeBtn && !mobileComposeBtn.dataset.boundCompose) {
        mobileComposeBtn.dataset.boundCompose = '1';
        mobileComposeBtn.addEventListener('click', () => {
            const box = document.getElementById('postContent');
            if (box) {
                box.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => box.focus(), 180);
            } else {
                window.location.href = 'index.html';
            }
        });
    }

    const sideSearchBtn = document.getElementById('sideSearchTriggerBtn');
    if (sideSearchBtn && !sideSearchBtn.dataset.boundSearch) {
        sideSearchBtn.dataset.boundSearch = '1';
        sideSearchBtn.addEventListener('click', () => {
            const inp = document.getElementById('searchInput');
            if (inp) {
                inp.focus();
                inp.select();
            }
        });
    }
}

function applyAppBranding(appNameInput, appTaglineInput) {
    const cleanName = typeof appNameInput === 'string' && appNameInput.trim()
        ? appNameInput.trim().slice(0, 40)
        : (localStorage.getItem(APP_NAME_KEY) || 'Milo');
    const cleanTagline = typeof appTaglineInput === 'string' && appTaglineInput.trim()
        ? appTaglineInput.trim().slice(0, 120)
        : (localStorage.getItem(APP_TAGLINE_KEY) || '');

    if (typeof appNameInput === 'string' && appNameInput.trim()) {
        localStorage.setItem(APP_NAME_KEY, cleanName);
    }
    if (typeof appTaglineInput === 'string') {
        localStorage.setItem(APP_TAGLINE_KEY, cleanTagline);
    }

    const monogram = cleanName.slice(0, 1).toUpperCase() || 'M';
    document.querySelectorAll('.topbar-brand .brand-text').forEach((el) => {
        el.textContent = cleanName;
    });
    document.querySelectorAll('.topbar-brand .brand-logo, .auth-brand .brand-logo').forEach((el) => {
        if (cleanName.toLowerCase() === 'milo') {
            el.replaceChildren(createMiloMarkSvg());
        } else {
            el.textContent = monogram;
        }
    });
    document.querySelectorAll('.auth-brand h1').forEach((el) => {
        el.textContent = cleanName;
    });
    if (cleanTagline) {
        document.querySelectorAll('.auth-tagline').forEach((el) => {
            el.textContent = cleanTagline;
        });
    }
    if (document.title && (document.title.includes('Subtext') || document.title.includes('Milo'))) {
        document.title = document.title.replace(/Subtext|Milo/g, cleanName);
    }
}

/* ---------------- Storage & API ---------------- */

function getToken() {
    return localStorage.getItem(TOKEN_KEY);
}

function getSavedUser() {
    try {
        const raw = localStorage.getItem(USER_KEY);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

function saveSession(token, user) {
    localStorage.setItem(TOKEN_KEY, token);
    localStorage.setItem(USER_KEY, JSON.stringify(user));
}

function clearSession() {
    localStorage.removeItem(TOKEN_KEY);
    localStorage.removeItem(USER_KEY);
}

function isSafeUploadPath(path) {
    return typeof path === 'string' && /^uploads\/[a-zA-Z0-9._-]+$/.test(path);
}

async function apiFetch(endpoint, options = {}) {
    const headers = new Headers(options.headers || {});
    const token = getToken();

    if (token) {
        headers.set('Authorization', `Bearer ${token}`);
    }

    if (options.body && !(options.body instanceof FormData) && !headers.has('Content-Type')) {
        headers.set('Content-Type', 'application/json');
    }

    const response = await fetch(`${API_BASE}/${endpoint}`, {
        ...options,
        headers,
    });

    let data = {};
    try {
        data = await response.json();
    } catch {
        data = {};
    }

    if (response.status === 401 && !endpoint.startsWith('auth.php?action=login')) {
        clearSession();
        if (document.body.dataset.page !== 'login') {
            window.location.replace('login.html');
        }
        throw new Error(data.error || 'Sessiya tugadi, qayta kiring');
    }

    if (!response.ok || data.success === false) {
        if (data.needs_install && !window.location.pathname.endsWith('install.php')) {
            const alertBox = document.getElementById('authAlert');
            if (alertBox) {
                alertBox.textContent = '';
                alertBox.append(
                    document.createTextNode("Tizim hali sozlanmagan. "),
                    Object.assign(document.createElement('a'), {
                        href: 'install.php',
                        textContent: "O'rnatish sahifasini ochish (install.php)",
                        style: 'font-weight:700;text-decoration:underline;',
                    })
                );
                alertBox.classList.remove('hidden');
            }
        }
        throw new Error(data.error || `Server xatosi (${response.status})`);
    }

    return data;
}

function showToast(message) {
    const toast = document.getElementById('toast');
    if (!toast) return;

    toast.textContent = message;
    toast.classList.remove('hidden');

    clearTimeout(state.toastTimer);
    state.toastTimer = setTimeout(() => {
        toast.classList.add('hidden');
    }, 3200);
}

function formatDate(dateStr) {
    if (!dateStr) return '';
    const parsed = new Date(dateStr.replace(' ', 'T') + 'Z');
    if (Number.isNaN(parsed.getTime())) {
        return dateStr;
    }
    const now = new Date();
    const diffMs = now.getTime() - parsed.getTime();
    if (diffMs >= 0 && diffMs < 60 * 1000) return 'Hozirgina';
    if (diffMs >= 60 * 1000 && diffMs < 60 * 60 * 1000) {
        return `${Math.floor(diffMs / 60000)} daq oldin`;
    }

    const months = ['yan', 'fev', 'mar', 'apr', 'may', 'iyn', 'iyl', 'avg', 'sen', 'okt', 'noy', 'dek'];
    const pad2 = (n) => String(n).padStart(2, '0');
    const hhmm = `${pad2(parsed.getHours())}:${pad2(parsed.getMinutes())}`;

    const todayKey = `${now.getFullYear()}-${now.getMonth()}-${now.getDate()}`;
    const yest = new Date(now.getTime() - 86400000);
    const yestKey = `${yest.getFullYear()}-${yest.getMonth()}-${yest.getDate()}`;
    const targetKey = `${parsed.getFullYear()}-${parsed.getMonth()}-${parsed.getDate()}`;

    if (targetKey === todayKey) return `Bugun, ${hhmm}`;
    if (targetKey === yestKey) return `Kecha, ${hhmm}`;

    const mName = months[parsed.getMonth()] || '';
    if (parsed.getFullYear() === now.getFullYear()) {
        return `${parsed.getDate()}-${mName}, ${hhmm}`;
    }
    return `${parsed.getDate()}-${mName} ${parsed.getFullYear()}, ${hhmm}`;
}

function getShopBadgeEmoji(code) {
    switch (code) {
        case 'badge_star': return '⭐';
        case 'badge_bolt': return '⚡';
        case 'badge_trophy': return '🏆';
        case 'badge_crown': return '👑';
        default: return '';
    }
}

function applyShopFrame(el, frameCode) {
    if (!el) return;
    el.classList.remove('shop-frame-gold', 'shop-frame-neon', 'shop-frame-fire', 'shop-frame-royal');
    switch (frameCode) {
        case 'frame_gold': el.classList.add('shop-frame-gold'); break;
        case 'frame_neon': el.classList.add('shop-frame-neon'); break;
        case 'frame_fire': el.classList.add('shop-frame-fire'); break;
        case 'frame_royal': el.classList.add('shop-frame-royal'); break;
        default: break;
    }
}

function createAvatarNode(username, avatarPath, large = false, frameCode = null) {
    if (isSafeUploadPath(avatarPath)) {
        const img = document.createElement('img');
        img.className = `avatar-img${large ? ' avatar-lg' : ''}`;
        img.src = avatarPath;
        img.alt = `${username} avatari`;
        img.loading = 'lazy';
        applyShopFrame(img, frameCode);
        return img;
    }
    const span = document.createElement('span');
    span.className = `avatar${large ? ' avatar-lg' : ''}`;
    span.textContent = (username || '?').slice(0, 1);
    applyShopFrame(span, frameCode);
    return span;
}

/**
 * XSS xavfsiz matn chiqarish: #hashtag va @mention larni bosiladigan linkka aylantiradi
 */
function renderRichText(container, text) {
    container.textContent = '';
    if (!text) return;

    const regex = /(\|\|[^|\n]{1,300}\|\||https?:\/\/[^\s<>"']+|#[\p{L}\p{N}_]{2,50}|@[a-zA-Z0-9_]{3,30})/gu;
    let lastIndex = 0;
    let match;

    while ((match = regex.exec(text)) !== null) {
        if (match.index > lastIndex) {
            container.appendChild(document.createTextNode(text.slice(lastIndex, match.index)));
        }
        const token = match[0];
        if (token.startsWith('||') && token.endsWith('||') && token.length > 4) {
            const spoiler = document.createElement('span');
            spoiler.className = 'spoiler-text';
            spoiler.title = 'Ochish uchun bosing';
            spoiler.textContent = token.slice(2, -2);
            spoiler.addEventListener('click', (ev) => {
                ev.stopPropagation();
                spoiler.classList.toggle('revealed');
            });
            container.appendChild(spoiler);
        } else if (/^https?:\/\//i.test(token)) {
            const cleanUrl = token.replace(/[.,!?)];]+$/, '');
            const trail = token.slice(cleanUrl.length);
            const link = document.createElement('a');
            link.className = 'rich-link';
            link.href = cleanUrl;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
            link.textContent = cleanUrl;
            container.appendChild(link);
            if (trail) container.appendChild(document.createTextNode(trail));
        } else {
            const link = document.createElement('a');
            link.className = 'rich-link';
            if (token.startsWith('#')) {
                const tag = token.slice(1).toLowerCase();
                link.href = `index.html?tag=${encodeURIComponent(tag)}`;
            } else {
                const uname = token.slice(1);
                link.href = `profile.html?username=${encodeURIComponent(uname)}`;
            }
            link.textContent = token;
            container.appendChild(link);
        }
        lastIndex = regex.lastIndex;
    }

    if (lastIndex < text.length) {
        container.appendChild(document.createTextNode(text.slice(lastIndex)));
    }
}

/* ---------------- Umumiy Topbar ---------------- */

function syncNavRailActiveState() {
    const page = document.body.dataset.page || '';
    const params = new URLSearchParams(window.location.search);
    const kind = params.get('kind');
    document.querySelectorAll('.nav-rail-link').forEach((link) => {
        const href = link.getAttribute('href') || '';
        let match = false;
        if (page === 'feed' && href === 'index.html') match = true;
        else if (page === 'reels' && href === 'reels.html') match = true;
        else if (page === 'watch' && href === 'watch.html') match = true;
        else if (page === 'leaderboard' && href === 'leaderboard.html') match = true;
        else if (page === 'clubs' && href === 'clubs.html') match = true;
        else if (page === 'spaces' && href === 'spaces.html') match = true;
        else if (page === 'live' && href === 'live.html') match = true;
        else if (page === 'messages' && href === 'messages.html') match = true;
        else if (page === 'admin' && href === 'admin.html') match = true;
        else if (page === 'groups') {
            if (kind === 'channel' && href.includes('kind=channel')) match = true;
            else if (kind !== 'channel' && href.includes('kind=group')) match = true;
        }
        link.classList.toggle('active', match);
    });
}

async function initAuthenticatedShell() {
    syncNavRailActiveState();
    if (!getToken()) {
        window.location.replace('login.html');
        return null;
    }

    const userLink = document.getElementById('currentUserLink');
    const adminLink = document.getElementById('adminLink');
    const saved = getSavedUser();
    if (saved && saved.username && userLink) {
        userLink.textContent = `@${saved.username}`;
    }

    let meUser = null;
    try {
        const me = await apiFetch('auth.php?action=me');
        meUser = me.user;
        state.me = meUser;
        state.siteFlags = (me.site_flags && typeof me.site_flags === 'object') ? me.site_flags : {};
        window.__miloSiteFlags = state.siteFlags;
        applyAppBranding(me.app_name || 'Milo', me.app_tagline || '');
        localStorage.setItem(USER_KEY, JSON.stringify(meUser));
        if (userLink) {
            userLink.textContent = `@${meUser.username}`;
        }
        if (adminLink && meUser.role === 'admin') {
            adminLink.classList.remove('hidden');
        }
        document.querySelectorAll('.admin-nav-only').forEach((el) => {
            if (meUser.role === 'admin') el.classList.remove('hidden');
        });
        const bannerText = me.site_announcement
            || (me.site_flags && me.site_flags.maintenance_mode
                ? 'Tizimda texnik ishlar ketmoqda — yangi post va izohlar vaqtincha cheklangan.'
                : '');
        renderSiteAnnouncementBanner(bannerText);
    } catch (err) {
        if (!getToken()) return null;
        showToast(err.message);
        return null;
    }

    setupUserProfileMenu(meUser);
    setupNavRailEnhancements();
    setupLogout();
    setupSearchBar();
    setupNotifications();
    applyFeatureVisibilityToChrome();
    if (typeof initPaymentsTopbar === 'function') initPaymentsTopbar(meUser);
    if (isFeatureOn('messages_enabled')) refreshDmBadge();
    if (isFeatureOn('calls_enabled')) setupIncomingCallPolling();
    if (typeof setupPersistentMiniAudio === 'function') setupPersistentMiniAudio();
    startSseStream();
    return meUser;
}

function startSseStream(chatPartnerId = 0) {
    if (typeof EventSource === 'undefined') return;
    const token = getToken();
    if (!token) return;
    if (state.sseSource) {
        state.sseSource.close();
        state.sseSource = null;
    }
    const qPartner = chatPartnerId > 0 ? `&chat_partner_id=${chatPartnerId}` : '';
    const es = new EventSource(`${API_BASE}/sse.php?token=${encodeURIComponent(token)}${qPartner}`);
    state.sseSource = es;

    es.addEventListener('state', (ev) => {
        try {
            const d = JSON.parse(ev.data || '{}');
            const notifBadge = document.getElementById('notifBadge');
            if (notifBadge) {
                const n = Number(d.unread_notifications || 0);
                notifBadge.textContent = n > 99 ? '99+' : String(n);
                notifBadge.classList.toggle('hidden', n <= 0);
            }
            const dmBadge = document.getElementById('dmBadge');
            const navDmBadge = document.getElementById('navDmBadge');
            const mobileDmBadge = document.getElementById('mobileNavDmBadge');
            const m = Number(d.unread_messages || 0);
            const mText = m > 99 ? '99+' : String(m);
            if (dmBadge) {
                dmBadge.textContent = mText;
                dmBadge.classList.toggle('hidden', m <= 0);
            }
            if (navDmBadge) {
                navDmBadge.textContent = mText;
                navDmBadge.classList.toggle('hidden', m <= 0);
            }
            if (mobileDmBadge) {
                mobileDmBadge.textContent = mText;
                mobileDmBadge.classList.toggle('hidden', m <= 0);
            }
            if (document.body.dataset.page === 'messages' && state.activeChatUserId > 0) {
                renderPartnerChatStatus({
                    is_online: Boolean(d.partner_online),
                    is_typing: Boolean(d.partner_typing),
                });
                if (Number(d.max_message_id || 0) > state.lastMessageId) {
                    pollNewMessages(state.activeChatUserId);
                    loadConversations();
                }
            }
        } catch {
            // Davom etish
        }
    });
}

async function performLogout(triggerEl = null) {
    if (triggerEl) triggerEl.disabled = true;
    try {
        await apiFetch('auth.php?action=logout', { method: 'POST' });
    } catch {
        // Davom etish
    } finally {
        clearSession();
        window.location.replace('login.html');
    }
}

function setupUserProfileMenu(meUser) {
    if (!meUser) return;
    const actionsEl = document.querySelector('.topbar-actions');
    const oldUserLink = document.getElementById('currentUserLink');
    const oldLogoutBtn = document.getElementById('logoutBtn');
    if (!actionsEl || !oldUserLink) return;

    if (oldLogoutBtn) {
        oldLogoutBtn.classList.add('hidden');
    }

    let wrap = document.getElementById('userProfileMenuWrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'userProfileMenuWrap';
        wrap.className = 'user-menu-wrap';
        oldUserLink.replaceWith(wrap);
    }
    wrap.textContent = '';

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.id = 'userProfileMenuBtn';
    trigger.className = 'user-menu-trigger';
    trigger.setAttribute('aria-haspopup', 'menu');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-label', `@${meUser.username} — Profil menyusi`);
    trigger.title = `@${meUser.username} — Profil menyusi`;

    const buildAvatarNode = (sizeClass) => {
        if (isSafeUploadPath(meUser.avatar_path)) {
            const img = document.createElement('img');
            img.src = meUser.avatar_path;
            img.alt = `@${meUser.username}`;
            img.className = `topbar-avatar-img ${sizeClass}`;
            return img;
        }
        const sp = document.createElement('span');
        sp.className = `topbar-avatar-init ${sizeClass}`;
        sp.textContent = (meUser.username || '?').slice(0, 1).toUpperCase();
        return sp;
    };

    trigger.appendChild(buildAvatarNode('sm'));

    const panel = document.createElement('div');
    panel.id = 'userProfileMenuPanel';
    panel.className = 'card dropdown-panel user-menu-panel hidden';
    panel.setAttribute('role', 'menu');

    const header = document.createElement('div');
    header.className = 'user-menu-header';
    const headMeta = document.createElement('div');
    headMeta.className = 'user-menu-head-meta';
    const headName = document.createElement('strong');
    headName.textContent = `@${meUser.username}`;
    const headSub = document.createElement('small');
    headSub.className = 'muted';
    const roleTag = meUser.role === 'admin' ? 'Admin' : ((meUser.email_verified || meUser.phone_verified) ? 'Tasdiqlangan' : 'Foydalanuvchi');
    headSub.textContent = `${roleTag}${meUser.email ? ' • ' + meUser.email : (meUser.phone ? ' • ' + meUser.phone : '')}`;
    headMeta.append(headName, headSub);
    header.append(buildAvatarNode('md'), headMeta);
    panel.appendChild(header);

    const closeMenu = () => {
        panel.classList.add('hidden');
        trigger.setAttribute('aria-expanded', 'false');
        wrap.classList.remove('open');
    };

    const makeMenuLink = (iconName, label, href, onClick = null) => {
        const el = href ? document.createElement('a') : document.createElement('button');
        if (href) {
            el.href = href;
        } else {
            el.type = 'button';
        }
        el.className = 'user-menu-item';
        el.setAttribute('role', 'menuitem');
        const ic = document.createElement('span');
        ic.className = 'user-menu-icon';
        ic.appendChild(createUiIcon(iconName, 'ui-icon-xs'));
        const tx = document.createElement('span');
        tx.textContent = label;
        el.append(ic, tx);
        if (onClick) {
            el.addEventListener('click', (e) => onClick(e, el, closeMenu));
        }
        return el;
    };

    panel.appendChild(makeMenuLink('user', 'Profilim', 'profile.html'));
    if (isFeatureOn('reels_enabled')) panel.appendChild(makeMenuLink('video', 'Reels', 'reels.html'));
    if (isFeatureOn('watch_party_enabled')) panel.appendChild(makeMenuLink('screen', 'Watch Party', 'watch.html'));
    if (isFeatureOn('market_enabled')) panel.appendChild(makeMenuLink('wallet', 'Milo Market', 'market.html'));
    if (isFeatureOn('events_enabled')) panel.appendChild(makeMenuLink('calendar', 'Tadbirlar (QR)', 'events.html'));
    if (isFeatureOn('jobs_enabled')) panel.appendChild(makeMenuLink('note', 'Milo Jobs (Ishlar)', 'jobs.html'));
    if (isFeatureOn('leaderboard_enabled')) panel.appendChild(makeMenuLink('trophy', 'TOP Reyting', 'leaderboard.html'));
    if (isFeatureOn('clubs_enabled')) panel.appendChild(makeMenuLink('users', 'Klublar', 'clubs.html'));
    if (isFeatureOn('spaces_enabled')) panel.appendChild(makeMenuLink('mic', 'Audio Xonalar', 'spaces.html'));
    if (isFeatureOn('groups_enabled')) panel.appendChild(makeMenuLink('comment', 'Guruhlar', 'groups.html?kind=group'));
    panel.appendChild(makeMenuLink('settings', 'Profil sozlamalari', 'profile.html?tab=settings', (e, _el, done) => {
        if (document.body.dataset.page === 'profile') {
            const editForm = document.getElementById('editProfileForm');
            const editBtn = document.getElementById('editProfileBtn');
            if (editForm && editBtn && !editBtn.classList.contains('hidden')) {
                e.preventDefault();
                if (editForm.classList.contains('hidden')) editBtn.click();
                editForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                done();
            }
        }
    }));

    panel.appendChild(makeMenuLink('gift', 'Tanga do\'koni & Baraban', null, (_e, _el, done) => {
        done();
        openCoinShopModal();
    }));

    if (typeof openWalletModal === 'function') {
        panel.appendChild(makeMenuLink('wallet', 'Hamyon (Payme & Click)', null, (_e, _el, done) => {
            done();
            openWalletModal();
        }));
    }

    panel.appendChild(makeMenuLink('bell', 'Bildirishnoma sozlamalari (DND)', null, (_e, _el, done) => {
        done();
        if (typeof openNotificationPrefsModal === 'function') openNotificationPrefsModal();
    }));

    if (meUser.role === 'admin') {
        panel.appendChild(makeMenuLink('shield', 'Admin Panel', 'admin.html'));
    }

    const div = document.createElement('div');
    div.className = 'user-menu-divider';
    panel.appendChild(div);

    const exitBtn = makeMenuLink('logout', 'Chiqish (Exit)', null, (_e, el) => {
        performLogout(el);
    });
    exitBtn.id = 'userMenuExitBtn';
    exitBtn.classList.add('danger');
    panel.appendChild(exitBtn);

    trigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const willOpen = panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !willOpen);
        trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        wrap.classList.toggle('open', willOpen);
    });

    if (!document.body.dataset.userMenuGlobalBound) {
        document.body.dataset.userMenuGlobalBound = '1';
        document.addEventListener('click', (e) => {
            const activeWrap = document.getElementById('userProfileMenuWrap');
            const activePanel = document.getElementById('userProfileMenuPanel');
            const activeBtn = document.getElementById('userProfileMenuBtn');
            if (activeWrap && activePanel && !activeWrap.contains(e.target)) {
                activePanel.classList.add('hidden');
                activeWrap.classList.remove('open');
                if (activeBtn) activeBtn.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                const activeWrap = document.getElementById('userProfileMenuWrap');
                const activePanel = document.getElementById('userProfileMenuPanel');
                const activeBtn = document.getElementById('userProfileMenuBtn');
                if (activePanel) activePanel.classList.add('hidden');
                if (activeWrap) activeWrap.classList.remove('open');
                if (activeBtn) activeBtn.setAttribute('aria-expanded', 'false');
                document.querySelectorAll('.post-more-menu:not(.hidden)').forEach((el) => el.classList.add('hidden'));
            }
        });
    }

    wrap.append(trigger, panel);
}

function setupLogout() {
    const logoutBtn = document.getElementById('logoutBtn');
    if (!logoutBtn || logoutBtn.dataset.bound) return;
    logoutBtn.dataset.bound = '1';
    logoutBtn.addEventListener('click', () => performLogout(logoutBtn));
}

async function refreshDmBadge() {
    const badge = document.getElementById('dmBadge');
    const navBadge = document.getElementById('navDmBadge');
    const mobileBadge = document.getElementById('mobileNavDmBadge');
    if (!badge && !navBadge && !mobileBadge) return;
    try {
        const res = await apiFetch('messages.php');
        const unread = Number(res.total_unread || 0);
        const text = unread > 99 ? '99+' : String(unread);
        if (badge) {
            badge.textContent = text;
            badge.classList.toggle('hidden', unread <= 0);
        }
        if (navBadge) {
            navBadge.textContent = text;
            navBadge.classList.toggle('hidden', unread <= 0);
        }
        if (mobileBadge) {
            mobileBadge.textContent = text;
            mobileBadge.classList.toggle('hidden', unread <= 0);
        }
    } catch {
        // E'tiborsiz qoldirish
    }
}

function setupSearchBar() {
    const input = document.getElementById('searchInput');
    const panel = document.getElementById('searchResults');
    if (!input || !panel) return;
    const box = input.closest('.search-box');
    if (!isFeatureOn('search_enabled')) {
        if (box) box.classList.add('hidden');
        panel.classList.add('hidden');
        return;
    }
    if (box) box.classList.remove('hidden');

    let timer = null;

    input.addEventListener('input', () => {
        clearTimeout(timer);
        const q = input.value.trim();
        if (!q) {
            panel.classList.add('hidden');
            panel.textContent = '';
            return;
        }
        timer = setTimeout(() => runSearch(q, panel), 280);
    });

    document.addEventListener('click', (e) => {
        if (!input.contains(e.target) && !panel.contains(e.target)) {
            panel.classList.add('hidden');
        }
    });
}

async function runSearch(q, panel) {
    try {
        const res = await apiFetch(`search.php?q=${encodeURIComponent(q)}&limit=8`);
        panel.textContent = '';

        const users = Array.isArray(res.users) ? res.users : [];
        const hashtags = Array.isArray(res.hashtags) ? res.hashtags : [];
        const posts = Array.isArray(res.posts) ? res.posts : [];

        if (users.length === 0 && hashtags.length === 0 && posts.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'Hech narsa topilmadi.';
            panel.appendChild(empty);
            panel.classList.remove('hidden');
            return;
        }

        const isChatPage = document.body.dataset.page === 'messages';

        users.forEach((u) => {
            const row = document.createElement('a');
            row.className = 'search-item';
            row.href = isChatPage
                ? `messages.html?user_id=${u.id}`
                : `profile.html?username=${encodeURIComponent(u.username)}`;

            const left = document.createElement('div');
            left.className = 'post-author-wrap';
            left.appendChild(createAvatarNode(u.username, u.avatar_path));

            const name = document.createElement('strong');
            name.textContent = `@${u.username}`;
            left.appendChild(name);

            const count = document.createElement('span');
            count.className = 'muted';
            count.textContent = `${u.followers_count} obunachi`;

            row.append(left, count);
            panel.appendChild(row);
        });

        hashtags.forEach((h) => {
            const row = document.createElement('a');
            row.className = 'search-item';
            row.href = `index.html?tag=${encodeURIComponent(h.tag)}`;

            const tagName = document.createElement('strong');
            tagName.className = 'rich-link';
            tagName.textContent = `#${h.tag}`;

            const count = document.createElement('span');
            count.className = 'muted';
            count.textContent = `${h.posts_count} post`;

            row.append(tagName, count);
            panel.appendChild(row);
        });

        posts.forEach((p) => {
            const row = document.createElement('div');
            row.className = 'search-item';
            row.addEventListener('click', () => {
                window.location.href = `profile.html?username=${encodeURIComponent(p.username)}#post-${p.id}`;
            });

            const preview = document.createElement('div');
            preview.className = 'notif-text';

            const author = document.createElement('strong');
            author.textContent = `@${p.username}: `;

            const snippet = document.createElement('span');
            snippet.textContent = (p.content || '[Rasm/Repost]').slice(0, 60);

            preview.append(author, snippet);
            row.appendChild(preview);
            panel.appendChild(row);
        });

        panel.classList.remove('hidden');
    } catch (err) {
        showToast(err.message);
    }
}

function setupNotifications() {
    const btn = document.getElementById('notifBtn');
    const panel = document.getElementById('notifPanel');
    const badge = document.getElementById('notifBadge');
    const list = document.getElementById('notifList');
    const markAllBtn = document.getElementById('markAllReadBtn');
    if (!btn || !panel || !badge || !list) return;

    const refreshNotifications = async (openList = false) => {
        try {
            const res = await apiFetch('notifications.php?limit=20&offset=0');
            const unread = Number(res.unread_count || 0);
            badge.textContent = unread > 99 ? '99+' : String(unread);
            badge.classList.toggle('hidden', unread <= 0);

            if (openList || !panel.classList.contains('hidden')) {
                renderNotifications(res.notifications || [], list, badge, panel);
            }
        } catch {
            // Jim o'tkazish
        }
    };

    btn.addEventListener('click', async () => {
        const willOpen = panel.classList.toggle('hidden') === false;
        if (willOpen) {
            await refreshNotifications(true);
        }
    });

    if (markAllBtn) {
        const hdr = markAllBtn.parentElement;
        if (hdr && !document.getElementById('notifSettingsBtn')) {
            const gearBtn = document.createElement('button');
            gearBtn.type = 'button';
            gearBtn.id = 'notifSettingsBtn';
            gearBtn.className = 'btn btn-ghost btn-xs';
            gearBtn.title = 'Bildirishnoma sozlamalari & DND';
            gearBtn.textContent = '⚙ Sozlamalar';
            gearBtn.onclick = (e) => {
                e.stopPropagation();
                panel.classList.add('hidden');
                openNotificationPrefsModal();
            };
            hdr.insertBefore(gearBtn, markAllBtn);
        }
        markAllBtn.addEventListener('click', async () => {
            try {
                const res = await apiFetch('notifications.php?action=read', {
                    method: 'POST',
                    body: JSON.stringify({}),
                });
                badge.textContent = String(res.unread_count || 0);
                badge.classList.toggle('hidden', Number(res.unread_count || 0) <= 0);
                list.querySelectorAll('.notif-item.unread').forEach((el) => el.classList.remove('unread'));
            } catch (err) {
                showToast(err.message);
            }
        });
    }

    document.addEventListener('click', (e) => {
        if (!btn.contains(e.target) && !panel.contains(e.target)) {
            panel.classList.add('hidden');
        }
    });

    refreshNotifications(false);
    clearInterval(state.notifPollTimer);
    state.notifPollTimer = setInterval(() => {
        refreshNotifications(false);
        refreshDmBadge();
    }, 25000);
}

async function openNotificationPrefsModal() {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '430px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '🔔 Bildirishnomalar & Bezovta qilmaslik';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const body = document.createElement('div');
    body.textContent = 'Sozlamalar yuklanmoqda...';
    box.append(hd, body);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);

    try {
        const res = await apiFetch('notifications.php?action=preferences');
        const prefs = Object.assign({
            likes: true,
            comments: true,
            follows: true,
            messages: true,
            live: true,
            market: true,
            dnd: false,
        }, res.prefs || {});

        body.textContent = '';
        const list = document.createElement('div');
        list.style.cssText = 'display:grid;gap:8px;';

        const fields = [
            ['dnd', '🔕 Bezovta qilmaslik (DND)', 'Vaqtincha barcha bildirishnomalarni o\'chirish'],
            ['messages', '✉️ Shaxsiy xabarlar', 'Yangi DM xabar kelganda'],
            ['likes', '❤️ Layklar va reaksiyalar', 'Postingizga layk bosilganda'],
            ['comments', '💬 Izohlar va eslatmalar', 'Izoh yoki @mention bo\'lganda'],
            ['follows', '👥 Obunachilar', 'Yangi obuna yoki so\'rov'],
            ['live', '📺 Jonli efirlar', 'Kuzatuvchilaringiz efir ochganda'],
            ['market', '🛍 Donat va Bozor', 'Donat, sovg\'a yoki buyurtma'],
        ];

        const checks = {};
        fields.forEach(([key, label, subText]) => {
            const row = document.createElement('label');
            row.className = 'notif-pref-row';
            const left = document.createElement('div');
            const st = document.createElement('strong');
            st.style.fontSize = '0.88rem';
            st.style.display = 'block';
            st.textContent = label;
            const sm = document.createElement('small');
            sm.className = 'muted';
            sm.textContent = subText;
            left.append(st, sm);

            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.checked = Boolean(prefs[key]);
            checks[key] = cb;
            row.append(left, cb);
            list.appendChild(row);
        });

        const statNote = document.createElement('p');
        statNote.className = 'muted';
        statNote.style.cssText = 'font-size:0.8rem;margin:6px 0 10px;';
        statNote.textContent = `Ovozsiz qilingan suhbatlar: ${res.muted_chats || 0} • Guruh/Kanallar: ${res.muted_groups || 0}`;

        const saveBtn = document.createElement('button');
        saveBtn.type = 'button';
        saveBtn.className = 'btn btn-primary btn-sm';
        saveBtn.style.width = '100%';
        saveBtn.textContent = 'Saqlash';
        saveBtn.onclick = async () => {
            saveBtn.disabled = true;
            const payload = {};
            Object.keys(checks).forEach((k) => { payload[k] = checks[k].checked; });
            try {
                const sv = await apiFetch('notifications.php?action=preferences', {
                    method: 'POST',
                    body: JSON.stringify(payload),
                });
                showToast(sv.message);
                backdrop.remove();
            } catch (err) {
                showToast(err.message);
                saveBtn.disabled = false;
            }
        };

        body.append(list, statNote, saveBtn);
    } catch (err) {
        body.textContent = err.message;
    }
}

function renderNotifications(items, list, badge, panel) {
    list.textContent = '';

    if (items.length === 0) {
        list.appendChild(createEmptyState({
            icon: 'bell',
            title: 'Bildirishnomalar yo\'q',
            subtitle: 'Yangi layk, izoh va obuna xabarlari shu yerda ko\'rinadi.',
            compact: true,
        }));
        return;
    }

    items.forEach((n) => {
        const item = document.createElement('div');
        item.className = `notif-item${n.is_read ? '' : ' unread'}`;

        const textWrap = document.createElement('div');
        textWrap.className = 'notif-text';

        const desc = document.createElement('span');
        const map = {
            like: `@${n.actor_username} postingizga layk bosdi`,
            comment: `@${n.actor_username} postingizga izoh yozdi`,
            follow: `@${n.actor_username} sizga obuna bo'ldi`,
            mention: `@${n.actor_username} sizni eslab o'tdi`,
            repost: `@${n.actor_username} postingizni ulashdi`,
            message: `@${n.actor_username} sizga xabar yubordi`,
            call: `@${n.actor_username} sizga qo'ng'iroq qilmoqda`,
            live: `@${n.actor_username} jonli efir boshladi`,
            follow_request: `@${n.actor_username} sizga obuna so'rovi yubordi`,
            donate: `@${n.actor_username} postingizga donat yubordi`,
            gift: `@${n.actor_username} jonli efirda sovg'a yubordi`,
            system: 'Administrator xabarnomasi',
        };
        desc.textContent = map[n.type] || 'Yangi bildirishnoma';

        const time = document.createElement('span');
        time.className = 'notif-time';
        time.textContent = formatDate(n.created_at);

        textWrap.append(desc, time);
        item.append(createAvatarNode(n.actor_username, n.actor_avatar), textWrap);

        item.addEventListener('click', async () => {
            if (!n.is_read) {
                try {
                    const res = await apiFetch('notifications.php?action=read', {
                        method: 'POST',
                        body: JSON.stringify({ id: n.id }),
                    });
                    badge.textContent = String(res.unread_count || 0);
                    badge.classList.toggle('hidden', Number(res.unread_count || 0) <= 0);
                    item.classList.remove('unread');
                } catch {
                    // Davom etish
                }
            }
            panel.classList.add('hidden');
            if (n.type === 'message') {
                window.location.href = `messages.html?user_id=${n.actor_id}`;
            } else if (n.type === 'live') {
                window.location.href = 'live.html';
            } else if (n.type === 'follow') {
                window.location.href = `profile.html?username=${encodeURIComponent(n.actor_username)}`;
            } else if (n.post_id) {
                window.location.href = `index.html#post-${n.post_id}`;
            }
        });

        list.appendChild(item);
    });
}

/* ---------------- Login / Register / Forgot Password ---------------- */

async function initLoginPage() {
    if (getToken()) {
        try {
            await apiFetch('auth.php?action=me');
            window.location.replace('index.html');
            return;
        } catch {
            clearSession();
        }
    }

    const tabBtns = document.querySelectorAll('.tab-btn');
    const loginForm = document.getElementById('loginForm');
    const twoFactorForm = document.getElementById('twoFactorForm');
    const registerForm = document.getElementById('registerForm');
    const forgotForm = document.getElementById('forgotForm');
    const alertBox = document.getElementById('authAlert');
    let pending2faToken = '';

    const showAlert = (msg, isSuccess = false) => {
        alertBox.textContent = msg;
        alertBox.classList.toggle('success', isSuccess);
        alertBox.classList.remove('hidden');
    };

    const hideAlert = () => {
        alertBox.classList.add('hidden');
        alertBox.textContent = '';
    };

    const regModeBtnPhone = document.getElementById('regMethodPhoneBtn');
    const regModeBtnEmail = document.getElementById('regMethodEmailBtn');
    const regPhoneFields = document.getElementById('regPhoneFields');
    const regEmailFields = document.getElementById('regEmailFields');
    const loginModePassBtn = document.getElementById('loginModePassBtn');
    const loginModeSmsBtn = document.getElementById('loginModeSmsBtn');
    const loginPassFields = document.getElementById('loginPasswordFields');
    const loginSmsFields = document.getElementById('loginSmsFields');
    let loginChannel = 'password';
    let registerChannel = 'phone';
    let smsRequiredOnRegister = false;
    let registrationEnabled = true;

    const regSmsLabel = document.getElementById('regSmsCodeLabel');
    const regSmsInputEl = document.getElementById('regSmsCode');
    const regSmsHintEl = document.getElementById('regSmsModeHint');

    tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            if (tab === 'register' && !registrationEnabled) {
                showAlert('Yangi ro\'yxatdan o\'tish administrator tomonidan vaqtincha o\'chirilgan');
                return;
            }
            hideAlert();

            tabBtns.forEach((b) => {
                const active = b === btn;
                b.classList.toggle('active', active);
                b.setAttribute('aria-selected', String(active));
            });

            forgotForm.classList.add('hidden');
            if (twoFactorForm) twoFactorForm.classList.add('hidden');
            pending2faToken = '';
            loginForm.classList.toggle('hidden', tab !== 'login');
            registerForm.classList.toggle('hidden', tab !== 'register');
        });
    });

    document.querySelectorAll('.pw-toggle-btn[data-pw-target]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.pwTarget || '');
            if (!target) return;
            const show = target.type === 'password';
            target.type = show ? 'text' : 'password';
            btn.setAttribute('aria-pressed', String(show));
        });
    });

    const loginParams = new URLSearchParams(window.location.search);
    const refParam = (loginParams.get('ref') || '').trim().replace(/^@+/, '');
    if (refParam) {
        const refInp = document.getElementById('regReferralCode');
        const refBanner = document.getElementById('refCodeBanner');
        const refName = document.getElementById('refInviterName');
        if (refInp) refInp.value = refParam;
        if (refName) refName.textContent = `@${refParam}`;
        if (refBanner) refBanner.classList.remove('hidden');
        document.querySelector('.tab-btn[data-tab="register"]')?.click();
    } else if (loginParams.get('tab') === 'register') {
        document.querySelector('.tab-btn[data-tab="register"]')?.click();
    }

    apiFetch('auth.php?action=config')
        .then((cfg) => {
            if (cfg && cfg.app_name) {
                applyAppBranding(cfg.app_name, cfg.app_tagline || '');
            }
            const flags = (cfg && cfg.site_flags && typeof cfg.site_flags === 'object') ? cfg.site_flags : {};
            window.__miloSiteFlags = flags;
            registrationEnabled = flags.registration_enabled !== false;
            const regTabBtn = document.querySelector('.tab-btn[data-tab="register"]');
            if (regTabBtn) {
                regTabBtn.classList.toggle('hidden', !registrationEnabled);
            }
            if (!registrationEnabled && !registerForm.classList.contains('hidden')) {
                registerForm.classList.add('hidden');
                loginForm.classList.remove('hidden');
                document.querySelector('.tab-btn[data-tab="login"]')?.click();
                showAlert('Yangi ro\'yxatdan o\'tish administrator tomonidan vaqtincha o\'chirilgan');
            }
            smsRequiredOnRegister = Boolean(cfg && cfg.sms_required_on_register);
            const loginMethodRow = document.getElementById('loginMethodRow');
            const sendRegSmsBtnEl = document.getElementById('sendRegSmsBtn');
            const regSmsFieldEl = document.getElementById('regSmsCodeField');
            if (loginMethodRow) {
                loginMethodRow.classList.toggle('hidden', !smsRequiredOnRegister);
            }
            if (!smsRequiredOnRegister && loginChannel === 'sms') {
                loginChannel = 'password';
                if (loginPassFields) loginPassFields.classList.remove('hidden');
                if (loginSmsFields) loginSmsFields.classList.add('hidden');
                if (loginModePassBtn) loginModePassBtn.classList.add('active');
                if (loginModeSmsBtn) loginModeSmsBtn.classList.remove('active');
            }
            if (regModeBtnPhone) {
                const svgEl = regModeBtnPhone.querySelector('svg');
                regModeBtnPhone.textContent = smsRequiredOnRegister ? ' Telefon (SMS)' : ' Telefon raqami';
                if (svgEl) regModeBtnPhone.prepend(svgEl);
            }
            if (sendRegSmsBtnEl) {
                sendRegSmsBtnEl.classList.toggle('hidden', !smsRequiredOnRegister);
            }
            if (regSmsFieldEl) {
                regSmsFieldEl.classList.toggle('hidden', !smsRequiredOnRegister);
            }
            if (!smsRequiredOnRegister && regSmsInputEl) {
                regSmsInputEl.value = '';
            }
            if (regSmsLabel) {
                regSmsLabel.textContent = 'SMS tasdiqlash kodi';
            }
            if (regSmsInputEl) {
                regSmsInputEl.placeholder = 'SMS dan kelgan 6 xonali kod';
            }
            if (regSmsHintEl) {
                regSmsHintEl.textContent = 'Tasdiqlash uchun 6 xonali SMS kodini kiriting';
            }
        })
        .catch(() => {});

    const startSmsCooldown = (btn, defaultText = 'SMS kod olish', sec = 45) => {
        if (!btn) return;
        let left = sec;
        btn.disabled = true;
        btn.textContent = `${left}s`;
        const iv = setInterval(() => {
            left -= 1;
            if (left <= 0) {
                clearInterval(iv);
                btn.disabled = false;
                btn.textContent = defaultText;
            } else {
                btn.textContent = `${left}s`;
            }
        }, 1000);
    };

    const requestSmsOtp = async (phoneRaw, purpose, triggerBtn, targetInputId = '') => {
        hideAlert();
        const phone = String(phoneRaw || '').trim();
        if (!phone) {
            showAlert('Telefon raqamini kiriting (masalan: +998901234567)');
            return;
        }
        if (triggerBtn) triggerBtn.disabled = true;
        try {
            const res = await apiFetch('auth.php?action=send_sms_code', {
                method: 'POST',
                body: JSON.stringify({ phone, purpose }),
            });
            const hint = res.dev_code ? ` (Virtual SMS kodi: ${res.dev_code})` : '';
            showAlert(res.message + hint, true);
            if (res.dev_code && typeof showVirtualSmsPopup === 'function') {
                showVirtualSmsPopup(res.phone || phone, res.dev_code, targetInputId);
            }
            startSmsCooldown(triggerBtn, 'Qayta yuborish', 45);
        } catch (err) {
            if (triggerBtn) triggerBtn.disabled = false;
            showAlert(err.message);
        }
    };

    if (loginModePassBtn && loginModeSmsBtn && loginPassFields && loginSmsFields) {
        loginModePassBtn.addEventListener('click', () => {
            hideAlert();
            loginChannel = 'password';
            loginModePassBtn.classList.add('active');
            loginModeSmsBtn.classList.remove('active');
            loginPassFields.classList.remove('hidden');
            loginSmsFields.classList.add('hidden');
        });
        loginModeSmsBtn.addEventListener('click', () => {
            hideAlert();
            loginChannel = 'sms';
            loginModeSmsBtn.classList.add('active');
            loginModePassBtn.classList.remove('active');
            loginSmsFields.classList.remove('hidden');
            loginPassFields.classList.add('hidden');
        });
    }

    if (regModeBtnPhone && regModeBtnEmail && regPhoneFields && regEmailFields) {
        regModeBtnPhone.addEventListener('click', () => {
            hideAlert();
            registerChannel = 'phone';
            regModeBtnPhone.classList.add('active');
            regModeBtnEmail.classList.remove('active');
            regPhoneFields.classList.remove('hidden');
            regEmailFields.classList.add('hidden');
        });
        regModeBtnEmail.addEventListener('click', () => {
            hideAlert();
            registerChannel = 'email';
            regModeBtnEmail.classList.add('active');
            regModeBtnPhone.classList.remove('active');
            regEmailFields.classList.remove('hidden');
            regPhoneFields.classList.add('hidden');
        });
    }

    const sendRegSmsBtn = document.getElementById('sendRegSmsBtn');
    if (sendRegSmsBtn) {
        sendRegSmsBtn.addEventListener('click', () => {
            requestSmsOtp(document.getElementById('regPhone')?.value, 'register', sendRegSmsBtn, 'regSmsCode');
        });
    }
    const sendLoginSmsBtn = document.getElementById('sendLoginSmsBtn');
    if (sendLoginSmsBtn) {
        sendLoginSmsBtn.addEventListener('click', () => {
            requestSmsOtp(document.getElementById('loginSmsPhone')?.value, 'login', sendLoginSmsBtn, 'loginSmsCode');
        });
    }

    document.getElementById('forgotOpenBtn').addEventListener('click', () => {
        hideAlert();
        loginForm.classList.add('hidden');
        if (twoFactorForm) twoFactorForm.classList.add('hidden');
        registerForm.classList.add('hidden');
        forgotForm.classList.remove('hidden');
    });

    document.getElementById('backToLoginBtn').addEventListener('click', () => {
        hideAlert();
        forgotForm.classList.add('hidden');
        loginForm.classList.remove('hidden');
    });

    document.getElementById('sendResetCodeBtn').addEventListener('click', async () => {
        hideAlert();
        const target = document.getElementById('forgotEmail').value.trim();
        if (!target) {
            showAlert('Email manzilingiz yoki telefon raqamingizni kiriting');
            return;
        }
        const isPhone = !target.includes('@');
        try {
            const res = await apiFetch('auth.php?action=forgot_password', {
                method: 'POST',
                body: JSON.stringify(isPhone ? { phone: target } : { email: target }),
            });
            document.getElementById('resetStep2').classList.remove('hidden');
            const hint = res.dev_code ? ` (Test kodi: ${res.dev_code})` : '';
            showAlert(res.message + hint, true);
            if (res.dev_code && isPhone && typeof showVirtualSmsPopup === 'function') {
                showVirtualSmsPopup(res.phone || target, res.dev_code, 'resetCode');
            }
        } catch (err) {
            showAlert(err.message);
        }
    });

    forgotForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        hideAlert();
        const target = document.getElementById('forgotEmail').value.trim();
        const code = document.getElementById('resetCode').value.trim();
        const newPassword = document.getElementById('resetNewPass').value;
        const isPhone = !target.includes('@');

        try {
            const payload = isPhone
                ? { phone: target, code, new_password: newPassword }
                : { email: target, code, new_password: newPassword };
            const res = await apiFetch('auth.php?action=reset_password', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            forgotForm.classList.add('hidden');
            loginForm.classList.remove('hidden');
            showAlert(res.message, true);
        } catch (err) {
            showAlert(err.message);
        }
    });

    loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        hideAlert();

        const loginBtn = document.getElementById('loginBtn');
        if (loginChannel === 'sms') {
            const phone = (document.getElementById('loginSmsPhone')?.value || '').trim();
            const smsCode = (document.getElementById('loginSmsCode')?.value || '').trim();
            if (!phone || !/^\d{6}$/.test(smsCode)) {
                showAlert('Telefon raqami va 6 xonali SMS kodini kiriting');
                return;
            }
            loginBtn.disabled = true;
            loginBtn.textContent = 'Kirilmoqda...';
            try {
                const data = await apiFetch('auth.php?action=login_sms', {
                    method: 'POST',
                    body: JSON.stringify({ phone, sms_code: smsCode }),
                });
                saveSession(data.token, data.user);
                window.location.replace('index.html');
            } catch (err) {
                showAlert(err.message);
            } finally {
                loginBtn.disabled = false;
                loginBtn.textContent = typeof t === 'function' ? t('btn_login') : 'Kirish';
            }
            return;
        }

        const login = document.getElementById('loginInput').value.trim();
        const password = document.getElementById('loginPassword').value;

        if (!login || !password) {
            showAlert('Username, email yoki telefon hamda parolni kiriting');
            return;
        }

        loginBtn.disabled = true;
        loginBtn.textContent = 'Kirilmoqda...';

        try {
            const data = await apiFetch('auth.php?action=login', {
                method: 'POST',
                body: JSON.stringify({ login, password }),
            });
            if (data.requires_2fa && twoFactorForm) {
                pending2faToken = data.temp_token || '';
                loginForm.classList.add('hidden');
                twoFactorForm.classList.remove('hidden');
                const codeEl = document.getElementById('twoFactorCode');
                if (codeEl) {
                    codeEl.value = '';
                    codeEl.focus();
                }
                const hint = data.dev_code ? `${data.message} (Test kodi: ${data.dev_code})` : data.message;
                showAlert(hint, true);
                return;
            }
            saveSession(data.token, data.user);
            window.location.replace('index.html');
        } catch (err) {
            showAlert(err.message);
        } finally {
            loginBtn.disabled = false;
            loginBtn.textContent = typeof t === 'function' ? t('btn_login') : 'Kirish';
        }
    });

    if (twoFactorForm) {
        const cancel2faBtn = document.getElementById('cancel2faBtn');
        if (cancel2faBtn) {
            cancel2faBtn.addEventListener('click', () => {
                hideAlert();
                pending2faToken = '';
                twoFactorForm.classList.add('hidden');
                loginForm.classList.remove('hidden');
            });
        }

        twoFactorForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            hideAlert();
            const verifyBtn = document.getElementById('verify2faBtn');
            const code = (document.getElementById('twoFactorCode').value || '').trim();
            if (!pending2faToken || !/^\d{6}$/.test(code)) {
                showAlert('6 xonali 2FA kodini kiriting');
                return;
            }
            verifyBtn.disabled = true;
            try {
                const data = await apiFetch('auth.php?action=verify_2fa', {
                    method: 'POST',
                    body: JSON.stringify({ temp_token: pending2faToken, code }),
                });
                saveSession(data.token, data.user);
                window.location.replace('index.html');
            } catch (err) {
                showAlert(err.message);
            } finally {
                verifyBtn.disabled = false;
            }
        });
    }

    registerForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        hideAlert();
        if (!registrationEnabled) {
            showAlert('Yangi ro\'yxatdan o\'tish administrator tomonidan vaqtincha o\'chirilgan');
            return;
        }

        const registerBtn = document.getElementById('registerBtn');
        const username = document.getElementById('regUsername').value.trim();
        const password = document.getElementById('regPassword').value;
        const referralCode = (document.getElementById('regReferralCode')?.value || '').trim().replace(/^@+/, '');

        if (!/^[a-zA-Z0-9_]{3,30}$/.test(username)) {
            showAlert('Username 3-30 belgi, faqat harf, raqam va _ bo\'lishi kerak');
            return;
        }
        if (password.length < 6) {
            showAlert('Parol kamida 6 ta belgidan iborat bo\'lishi kerak');
            return;
        }

        if (registerChannel === 'phone') {
            const phone = (document.getElementById('regPhone')?.value || '').trim();
            const smsCode = (document.getElementById('regSmsCode')?.value || '').trim();
            if (!phone) {
                showAlert('Telefon raqamini kiriting');
                return;
            }
            if ((smsRequiredOnRegister || smsCode !== '') && !/^\d{6}$/.test(smsCode)) {
                showAlert('6 xonali SMS kodini kiriting');
                return;
            }
            registerBtn.disabled = true;
            registerBtn.textContent = 'Yaratilmoqda...';
            try {
                const data = await apiFetch('auth.php?action=register_phone', {
                    method: 'POST',
                    body: JSON.stringify({ username, phone, sms_code: smsCode, password, referral_code: referralCode }),
                });
                saveSession(data.token, data.user);
                window.location.replace('index.html');
            } catch (err) {
                showAlert(err.message);
            } finally {
                registerBtn.disabled = false;
                registerBtn.textContent = 'Ro\'yxatdan o\'tish';
            }
            return;
        }

        const email = document.getElementById('regEmail').value.trim();
        if (!email) {
            showAlert('To\'g\'ri email kiriting');
            return;
        }

        registerBtn.disabled = true;
        registerBtn.textContent = 'Yaratilmoqda...';

        try {
            const data = await apiFetch('auth.php?action=register', {
                method: 'POST',
                body: JSON.stringify({ username, email, password, referral_code: referralCode }),
            });
            saveSession(data.token, data.user);
            window.location.replace('index.html');
        } catch (err) {
            showAlert(err.message);
        } finally {
            registerBtn.disabled = false;
            registerBtn.textContent = 'Ro\'yxatdan o\'tish';
        }
    });
}

/* ---------------- Lenta (Feed) ---------------- */

async function initFeedPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;

    const compAvatar = document.getElementById('composerAvatar');
    if (compAvatar) {
        compAvatar.replaceChildren(createAvatarNode(me.username, me.avatar_path));
    }

    const params = new URLSearchParams(window.location.search);
    const initialTag = params.get('tag');
    if (initialTag) {
        setActiveTag(initialTag, false);
    }

    const storiesEnabled = isFeatureOn('stories_enabled');
    const storiesSec = document.getElementById('storiesSection');
    if (storiesSec) storiesSec.classList.toggle('hidden', !storiesEnabled);

    setupFeedTabs();
    setupComposer();
    setupLoadMore(() => loadPosts(false));
    if (storiesEnabled) initStories();

    document.getElementById('clearTagFilterBtn').addEventListener('click', () => {
        document.querySelectorAll('#topicChipsRow .topic-chip').forEach((c) => c.classList.remove('active'));
        setActiveTag(null, true);
    });

    document.querySelectorAll('#topicChipsRow .topic-chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            const tp = chip.dataset.topic;
            const willActivate = state.activeTag !== tp;
            document.querySelectorAll('#topicChipsRow .topic-chip').forEach((c) => {
                c.classList.toggle('active', willActivate && c === chip);
            });
            setActiveTag(willActivate ? tp : null, true);
        });
    });

    await Promise.all([storiesEnabled ? loadStories() : Promise.resolve(), loadDiscover(), loadPosts(true)]);

    const scrollTopBtn = document.getElementById('scrollTopFab');
    if (scrollTopBtn) {
        window.addEventListener('scroll', () => {
            scrollTopBtn.classList.toggle('hidden', window.scrollY < 420);
        }, { passive: true });
        scrollTopBtn.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
}

function initStories() {
    const addBtn = document.getElementById('addStoryBtn');
    const modal = document.getElementById('storyModal');
    const dialog = document.getElementById('storyModalDialog');
    const studioHeader = document.getElementById('storyStudioHeader');
    const closeBtn = document.getElementById('closeStoryModalBtn');
    const closeViewerBtn = document.getElementById('closeStoryViewerBtn');
    const viewerBody = document.getElementById('storyViewerBody');
    const createForm = document.getElementById('storyCreateForm');
    if (!addBtn || !modal || !createForm) return;

    const previewFrame = document.getElementById('storyPreviewFrame');
    const previewImg = document.getElementById('storyPreviewImg');
    const camVideo = document.getElementById('storyCameraVideo');
    const shutterBar = document.getElementById('storyCameraShutterBar');
    const previewCaption = document.getElementById('storyPreviewCaption');
    const textInput = document.getElementById('storyTextInput');
    const charCountEl = document.getElementById('storyCharCount');
    const colorInput = document.getElementById('storyColorInput');
    const imageInput = document.getElementById('storyImageInput');
    const videoInput = document.getElementById('storyVideoInput');
    const clearMediaBtn = document.getElementById('storyClearMediaBtn');
    const camBtn = document.getElementById('storyCameraBtn');
    const snapBtn = document.getElementById('storySnapPhotoBtn');
    const cancelCamBtn = document.getElementById('storyCancelCamBtn');
    const publishBtn = document.getElementById('storyPublishBtn');
    const storyVisibilitySelect = document.getElementById('storyVisibilitySelect');

    let selectedStoryFile = null;
    let selectedStoryVideoFile = null;
    let previewUrl = '';
    let activeBgGrad = '';
    let activeTextStyle = 'normal';
    let camStream = null;

    const stopCamera = () => {
        if (camStream) {
            camStream.getTracks().forEach((t) => t.stop());
            camStream = null;
        }
        if (camVideo) {
            camVideo.srcObject = null;
            camVideo.classList.add('hidden');
        }
        if (shutterBar) shutterBar.classList.add('hidden');
    };

    const clearSelectedMedia = () => {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = '';
        }
        selectedStoryFile = null;
        selectedStoryVideoFile = null;
        if (imageInput) imageInput.value = '';
        if (videoInput) videoInput.value = '';
        if (previewImg) {
            previewImg.removeAttribute('src');
            previewImg.classList.add('hidden');
        }
        if (clearMediaBtn) clearMediaBtn.classList.add('hidden');
    };

    const syncPreview = () => {
        const bgHex = colorInput ? colorInput.value : '#1d61f2';
        if (previewFrame) {
            previewFrame.style.background = activeBgGrad || bgHex;
            previewFrame.style.color = !selectedStoryFile && !activeBgGrad && bgHex.toLowerCase() === '#ffffff'
                ? '#0f172a'
                : '#ffffff';
        }
        if (previewCaption && textInput) {
            previewCaption.textContent = textInput.value || '';
            previewCaption.className = 'story-preview-caption';
            if (activeTextStyle === 'bold') previewCaption.classList.add('style-bold');
            else if (activeTextStyle === 'italic') previewCaption.classList.add('style-italic');
            else if (activeTextStyle === 'gradient') previewCaption.classList.add('style-gradient');
            previewCaption.classList.toggle('hidden', !(textInput.value || '').trim());
        }
        if (charCountEl && textInput) {
            charCountEl.textContent = `${(textInput.value || '').length}/200`;
        }
    };

    const closeModal = () => {
        stopCamera();
        if (typeof window.__stopStoryViewerTimer === 'function') {
            window.__stopStoryViewerTimer();
        }
        modal.classList.add('hidden');
    };
    window.__closeStoryModal = closeModal;

    if (closeBtn) closeBtn.onclick = closeModal;
    if (closeViewerBtn) closeViewerBtn.onclick = closeModal;
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });

    if (textInput) {
        textInput.addEventListener('input', syncPreview);
    }

    document.querySelectorAll('#storyColorSwatches .story-swatch-btn').forEach((sw) => {
        sw.addEventListener('click', () => {
            document.querySelectorAll('#storyColorSwatches .story-swatch-btn').forEach((b) => b.classList.remove('active'));
            sw.classList.add('active');
            if (colorInput) colorInput.value = sw.dataset.color || '#1d61f2';
            activeBgGrad = sw.dataset.grad || '';
            syncPreview();
        });
    });

    document.querySelectorAll('#storyStylePills .story-style-pill').forEach((pill) => {
        pill.addEventListener('click', () => {
            document.querySelectorAll('#storyStylePills .story-style-pill').forEach((b) => b.classList.remove('active'));
            pill.classList.add('active');
            activeTextStyle = pill.dataset.style || 'normal';
            syncPreview();
        });
    });

    if (clearMediaBtn) {
        clearMediaBtn.addEventListener('click', () => {
            clearSelectedMedia();
            syncPreview();
        });
    }

    const setStoryPreviewFile = (file) => {
        stopCamera();
        clearSelectedMedia();
        selectedStoryFile = file;
        previewUrl = URL.createObjectURL(file);
        if (previewImg) {
            previewImg.src = previewUrl;
            previewImg.classList.remove('hidden');
        }
        if (clearMediaBtn) clearMediaBtn.classList.remove('hidden');
        syncPreview();
    };

    if (imageInput) {
        imageInput.addEventListener('change', () => {
            const f = imageInput.files[0];
            if (!f) return;
            if (!ALLOWED_IMAGE_TYPES.includes(f.type) || f.size > MAX_IMAGE_BYTES) {
                showToast('Story rasmi JPG/PNG/WEBP/GIF va max 3 MB bo\'lishi kerak');
                imageInput.value = '';
                return;
            }
            setStoryPreviewFile(f);
        });
    }

    if (videoInput) {
        videoInput.addEventListener('change', () => {
            const vFile = videoInput.files[0];
            if (!vFile) return;
            if (!ALLOWED_VIDEO_TYPES.includes(vFile.type) || vFile.size > MAX_VIDEO_BYTES) {
                showToast('Video MP4/WEBM va max 25 MB bo\'lishi kerak');
                videoInput.value = '';
                return;
            }
            const vEl = document.createElement('video');
            vEl.muted = true;
            vEl.playsInline = true;
            const vUrl = URL.createObjectURL(vFile);
            vEl.src = vUrl;
            vEl.onloadeddata = () => {
                vEl.currentTime = Math.min(0.4, Math.max(0, (vEl.duration || 1) * 0.1));
            };
            vEl.onseeked = () => {
                const c = document.createElement('canvas');
                c.width = vEl.videoWidth || 720;
                c.height = vEl.videoHeight || 1280;
                const ctx = c.getContext('2d');
                if (ctx) ctx.drawImage(vEl, 0, 0, c.width, c.height);
                URL.revokeObjectURL(vUrl);
                c.toBlob((blob) => {
                    if (blob) {
                        setStoryPreviewFile(new File([blob], 'story_video_frame.jpg', { type: 'image/jpeg' }));
                        selectedStoryVideoFile = vFile;
                        showToast('Video klip Story uchun tayyor');
                    } else {
                        selectedStoryVideoFile = vFile;
                    }
                }, 'image/jpeg', 0.9);
            };
            vEl.onerror = () => {
                URL.revokeObjectURL(vUrl);
                selectedStoryVideoFile = vFile;
                showToast('Video fayl Storyga biriktirildi');
            };
        });
    }

    if (camBtn) {
        camBtn.addEventListener('click', async () => {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                if (imageInput) imageInput.click();
                return;
            }
            try {
                stopCamera();
                camStream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                    audio: false,
                });
                if (previewImg) previewImg.classList.add('hidden');
                if (camVideo) {
                    camVideo.srcObject = camStream;
                    camVideo.classList.remove('hidden');
                }
                if (shutterBar) shutterBar.classList.remove('hidden');
            } catch {
                if (imageInput) imageInput.click();
            }
        });
    }

    if (cancelCamBtn) {
        cancelCamBtn.addEventListener('click', () => {
            stopCamera();
            if (selectedStoryFile && previewImg && previewUrl) {
                previewImg.classList.remove('hidden');
            }
        });
    }

    if (snapBtn && camVideo) {
        snapBtn.addEventListener('click', () => {
            const c = document.createElement('canvas');
            c.width = camVideo.videoWidth || 720;
            c.height = camVideo.videoHeight || 1280;
            const ctx = c.getContext('2d');
            if (ctx) ctx.drawImage(camVideo, 0, 0, c.width, c.height);
            c.toBlob((blob) => {
                if (blob) {
                    setStoryPreviewFile(new File([blob], 'story_camera.jpg', { type: 'image/jpeg' }));
                }
            }, 'image/jpeg', 0.92);
        });
    }

    addBtn.onclick = () => {
        if (typeof window.__stopStoryViewerTimer === 'function') {
            window.__stopStoryViewerTimer();
        }
        stopCamera();
        clearSelectedMedia();
        createForm.reset();
        activeBgGrad = '';
        activeTextStyle = 'normal';
        if (colorInput) colorInput.value = '#1d61f2';
        document.querySelectorAll('#storyColorSwatches .story-swatch-btn').forEach((b) => {
            b.classList.toggle('active', b.dataset.color === '#1d61f2' && !b.dataset.grad);
        });
        document.querySelectorAll('#storyStylePills .story-style-pill').forEach((b) => {
            b.classList.toggle('active', b.dataset.style === 'normal');
        });
        if (dialog) dialog.classList.remove('viewer-mode');
        if (studioHeader) studioHeader.classList.remove('hidden');
        viewerBody.classList.add('hidden');
        createForm.classList.remove('hidden');
        syncPreview();
        modal.classList.remove('hidden');
    };

    createForm.onsubmit = async (e) => {
        e.preventDefault();
        const text = (textInput ? textInput.value : '').trim();
        const bgColor = (colorInput ? colorInput.value : '') || '#1d61f2';
        const visibility = storyVisibilitySelect ? storyVisibilitySelect.value : 'public';
        let uploadFile = selectedStoryFile || (imageInput ? imageInput.files[0] : null) || null;
        const vidFile = selectedStoryVideoFile || (videoInput ? videoInput.files[0] : null) || null;

        if (!text && !uploadFile && !vidFile) {
            showToast('Story matni yozing yoki media tanlang');
            return;
        }
        if (uploadFile && (!ALLOWED_IMAGE_TYPES.includes(uploadFile.type) || uploadFile.size > MAX_IMAGE_BYTES)) {
            showToast('Story rasmi JPG/PNG/WEBP/GIF va max 3 MB bo\'lishi kerak');
            return;
        }
        if (!uploadFile && !vidFile && activeBgGrad) {
            const c = document.createElement('canvas');
            c.width = 720;
            c.height = 1280;
            const ctx = c.getContext('2d');
            if (ctx) {
                const g = ctx.createLinearGradient(0, 0, c.width, c.height);
                g.addColorStop(0, '#2563eb');
                g.addColorStop(0.55, '#ec4899');
                g.addColorStop(1, '#f59e0b');
                ctx.fillStyle = g;
                ctx.fillRect(0, 0, c.width, c.height);
                uploadFile = await new Promise((resolve) => c.toBlob(
                    (b) => resolve(b ? new File([b], 'story_grad.jpg', { type: 'image/jpeg' }) : null),
                    'image/jpeg',
                    0.9
                ));
            }
        }

        const fd = new FormData();
        fd.append('text_content', text);
        fd.append('bg_color', bgColor);
        fd.append('visibility', visibility);
        if (uploadFile) fd.append('image', uploadFile);
        if (vidFile) fd.append('video', vidFile);

        if (publishBtn) publishBtn.disabled = true;
        try {
            await apiFetch('stories.php', { method: 'POST', body: fd });
            closeModal();
            showToast('Story joylandi!');
            await loadStories();
        } catch (err) {
            showToast(err.message);
        } finally {
            if (publishBtn) publishBtn.disabled = false;
        }
    };
}

async function loadStories() {
    const track = document.getElementById('storiesTrack');
    if (!track) return;
    try {
        const res = await apiFetch('stories.php');
        track.textContent = '';
        const groups = Array.isArray(res.groups) ? res.groups : [];
        state.storyGroups = groups;
        if (groups.length === 0) {
            const note = document.createElement('span');
            note.className = 'muted';
            note.style.fontSize = '0.82rem';
            note.style.alignSelf = 'center';
            note.textContent = 'Hozircha faol story yo\'q';
            track.appendChild(note);
            return;
        }
        groups.forEach((g, groupIdx) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = `story-chip${g.has_unseen ? ' unseen' : ''}${g.has_close_friends ? ' close-friends' : ''}`;
            const ring = document.createElement('span');
            ring.className = 'story-ring';
            ring.appendChild(createAvatarNode(g.username, g.avatar_path));
            if (Array.isArray(g.stories) && g.stories.length > 1) {
                const cnt = document.createElement('span');
                cnt.className = 'story-count-pill';
                cnt.textContent = String(g.stories.length);
                ring.appendChild(cnt);
            }
            const label = document.createElement('span');
            label.className = 'story-name-lbl';
            label.textContent = `@${g.username}`;
            chip.append(ring, label);
            chip.title = `@${g.username} (${g.stories.length} story)`;
            chip.onclick = () => openStoryGroupViewer(g, groupIdx);
            track.appendChild(chip);
        });
    } catch {
        // Jim o'tkazish
    }
}

async function openStoryGroupViewer(group, initialGroupIndex = 0) {
    const modal = document.getElementById('storyModal');
    const dialog = document.getElementById('storyModalDialog');
    const studioHeader = document.getElementById('storyStudioHeader');
    const viewerBody = document.getElementById('storyViewerBody');
    const createForm = document.getElementById('storyCreateForm');
    const canvas = document.getElementById('storyCanvas');
    const progressBar = document.getElementById('storyProgressBar');
    const avatarSlot = document.getElementById('storyViewerAvatarSlot');
    const authorEl = document.getElementById('storyViewerAuthor');
    const timeEl = document.getElementById('storyViewerTime');
    const pauseBtn = document.getElementById('storyPauseBtn');
    const imgEl = document.getElementById('storyViewerImg');
    const txtEl = document.getElementById('storyViewerText');
    const viewsEl = document.getElementById('storyViewsCount');
    const delBtn = document.getElementById('deleteStoryBtn');
    const prevBtn = document.getElementById('storyPrevBtn');
    const nextBtn = document.getElementById('storyNextBtn');
    const replyForm = document.getElementById('storyReplyForm');
    const replyInput = document.getElementById('storyReplyInput');
    const quickHeartBtn = document.getElementById('storyQuickHeartBtn');

    const allGroups = Array.isArray(state.storyGroups) && state.storyGroups.length > 0
        ? state.storyGroups
        : [group];
    let currentGroupIdx = Math.max(0, Math.min(allGroups.length - 1, initialGroupIndex));
    let currentGroup = allGroups[currentGroupIdx] || group;
    let stories = Array.isArray(currentGroup.stories) ? currentGroup.stories : [];
    if (!modal || stories.length === 0) return;

    const STORY_DURATION_MS = 6000;
    let rafId = null;
    let elapsedMs = 0;
    let lastTickTs = 0;
    let isPaused = false;
    let activePos = stories.findIndex((s) => !s.is_viewed);
    if (activePos < 0) activePos = 0;

    const stopTimer = () => {
        if (rafId) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
    };
    window.__stopStoryViewerTimer = stopTimer;

    const syncPauseBtn = () => {
        if (pauseBtn) {
            pauseBtn.replaceChildren(createUiIcon(isPaused ? 'play' : 'pause', 'ui-icon-xs'));
        }
    };

    const goNext = () => {
        if (activePos + 1 < stories.length) {
            showAt(activePos + 1);
        } else if (currentGroupIdx + 1 < allGroups.length) {
            currentGroupIdx += 1;
            currentGroup = allGroups[currentGroupIdx];
            stories = Array.isArray(currentGroup.stories) ? currentGroup.stories : [];
            if (stories.length > 0) {
                showAt(0);
            } else {
                stopTimer();
                modal.classList.add('hidden');
            }
        } else {
            stopTimer();
            modal.classList.add('hidden');
            loadStories();
        }
    };

    const goPrev = () => {
        if (activePos > 0) {
            showAt(activePos - 1);
        } else if (currentGroupIdx > 0) {
            currentGroupIdx -= 1;
            currentGroup = allGroups[currentGroupIdx];
            stories = Array.isArray(currentGroup.stories) ? currentGroup.stories : [];
            if (stories.length > 0) {
                showAt(stories.length - 1);
            }
        } else {
            showAt(0);
        }
    };

    const startTimer = () => {
        stopTimer();
        lastTickTs = performance.now();
        const step = (now) => {
            if (!modal || modal.classList.contains('hidden')) return;
            if (!isPaused) {
                elapsedMs += now - lastTickTs;
                const fills = progressBar ? progressBar.querySelectorAll('.story-progress-fill') : [];
                const activeFill = fills[activePos];
                const pct = Math.min(100, (elapsedMs / STORY_DURATION_MS) * 100);
                if (activeFill) activeFill.style.width = `${pct}%`;
                if (elapsedMs >= STORY_DURATION_MS) {
                    goNext();
                    return;
                }
            }
            lastTickTs = now;
            rafId = requestAnimationFrame(step);
        };
        rafId = requestAnimationFrame(step);
    };

    const showAt = async (pos) => {
        activePos = pos;
        elapsedMs = 0;
        isPaused = false;
        syncPauseBtn();
        const st = stories[pos];
        if (!st) return;

        if (dialog) dialog.classList.add('viewer-mode');
        if (studioHeader) studioHeader.classList.add('hidden');
        createForm.classList.add('hidden');
        viewerBody.classList.remove('hidden');

        if (progressBar) {
            progressBar.textContent = '';
            stories.forEach((_, idx) => {
                const seg = document.createElement('div');
                seg.className = `story-progress-seg${idx < pos ? ' done' : ''}`;
                const fill = document.createElement('div');
                fill.className = 'story-progress-fill';
                if (idx < pos) fill.style.width = '100%';
                seg.appendChild(fill);
                progressBar.appendChild(seg);
            });
        }

        if (avatarSlot) {
            avatarSlot.replaceChildren(createAvatarNode(currentGroup.username, currentGroup.avatar_path));
        }
        if (authorEl) authorEl.textContent = `@${currentGroup.username}`;
        if (timeEl) timeEl.textContent = formatDate(st.created_at);

        const bgHex = /^#[0-9a-fA-F]{6}$/.test(st.bg_color || '') ? st.bg_color : '#1d61f2';
        canvas.style.background = bgHex;
        let vidViewerEl = document.getElementById('storyViewerVideo');
        if (!vidViewerEl && imgEl && imgEl.parentNode) {
            vidViewerEl = document.createElement('video');
            vidViewerEl.id = 'storyViewerVideo';
            vidViewerEl.className = 'story-viewer-img hidden';
            vidViewerEl.playsInline = true;
            vidViewerEl.autoplay = true;
            vidViewerEl.loop = true;
            vidViewerEl.controls = true;
            imgEl.parentNode.insertBefore(vidViewerEl, imgEl.nextSibling);
        }
        if (vidViewerEl) {
            vidViewerEl.pause();
            vidViewerEl.removeAttribute('src');
            vidViewerEl.classList.add('hidden');
        }
        if (isSafeUploadPath(st.video_path) && vidViewerEl) {
            imgEl.classList.add('hidden');
            vidViewerEl.src = st.video_path;
            vidViewerEl.classList.remove('hidden');
            vidViewerEl.play().catch(() => {});
            txtEl.style.color = '#ffffff';
        } else if (isSafeUploadPath(st.image_path)) {
            imgEl.src = st.image_path;
            imgEl.classList.remove('hidden');
            txtEl.style.color = '#ffffff';
        } else {
            imgEl.removeAttribute('src');
            imgEl.classList.add('hidden');
            txtEl.style.color = bgHex.toLowerCase() === '#ffffff' ? '#0f172a' : '#ffffff';
        }
        txtEl.textContent = st.text_content || '';
        txtEl.classList.toggle('hidden', !(st.text_content || '').trim());

        viewsEl.replaceChildren(createUiIcon('eye', 'ui-icon-xs'), document.createTextNode(String(st.views_count || 0)));
        if (st.visibility === 'close_friends') {
            const cfTag = document.createElement('span');
            cfTag.className = 'vis-pill vis-pill--cf';
            cfTag.style.marginLeft = '8px';
            cfTag.textContent = 'Yaqin do\'stlar';
            viewsEl.appendChild(cfTag);
        }
        let hlBtn = document.getElementById('storySaveHighlightBtn');
        if (!hlBtn && delBtn && delBtn.parentNode) {
            hlBtn = document.createElement('button');
            hlBtn.type = 'button';
            hlBtn.id = 'storySaveHighlightBtn';
            hlBtn.className = 'btn btn-ghost btn-xs';
            hlBtn.textContent = 'Highlightga';
            delBtn.parentNode.insertBefore(hlBtn, delBtn);
        }
        if (hlBtn) {
            hlBtn.classList.toggle('hidden', !st.is_owner);
            hlBtn.onclick = async (ev) => {
                ev.stopPropagation();
                isPaused = true;
                syncPauseBtn();
                const title = await window.miloModal.prompt({
                    title: 'Story Highlightga saqlash',
                    message: 'Albom nomini kiriting (masalan: Sayohat, Loyihalar):',
                    placeholder: 'Highlight nomi',
                    required: true,
                    confirmLabel: 'Saqlash',
                });
                if (!title || !title.trim()) {
                    isPaused = false;
                    syncPauseBtn();
                    return;
                }
                try {
                    const hr = await apiFetch('features.php?action=highlights', {
                        method: 'POST',
                        body: JSON.stringify({ sub_action: 'create_from_story', story_id: st.id, title: title.trim() }),
                    });
                    showToast(hr.message || 'Highlightga saqlandi!');
                } catch (err) {
                    showToast(err.message);
                } finally {
                    isPaused = false;
                    syncPauseBtn();
                }
            };
        }
        if (delBtn) {
            delBtn.replaceChildren(createUiIcon('trash', 'ui-icon-xs'));
            delBtn.classList.toggle('hidden', !st.is_owner);
            delBtn.onclick = async (ev) => {
                ev.stopPropagation();
                isPaused = true;
                syncPauseBtn();
                const confirmed = await window.miloModal.confirm({
                    title: 'Story ni o\'chirish',
                    message: 'Ushbu 24 soatlik storyni o\'chirishga ishonchingiz komilmi?',
                    confirmLabel: 'O\'chirish',
                    danger: true,
                    icon: 'trash',
                });
                if (!confirmed) {
                    isPaused = false;
                    syncPauseBtn();
                    return;
                }
                delBtn.disabled = true;
                try {
                    await apiFetch('stories.php?action=delete', {
                        method: 'POST',
                        body: JSON.stringify({ story_id: st.id }),
                    });
                    stopTimer();
                    modal.classList.add('hidden');
                    showToast('Story o\'chirildi');
                    await loadStories();
                } catch (err) {
                    showToast(err.message);
                } finally {
                    delBtn.disabled = false;
                }
            };
        }

        if (replyForm) {
            replyForm.classList.toggle('hidden', Boolean(st.is_owner));
            if (replyInput) replyInput.value = '';
            replyForm.onsubmit = async (ev) => {
                ev.preventDefault();
                const txt = (replyInput ? replyInput.value : '').trim();
                if (!txt) return;
                try {
                    await apiFetch('messages.php', {
                        method: 'POST',
                        body: JSON.stringify({
                            receiver_id: st.user_id,
                            content: `Story javobi: ${txt}`,
                        }),
                    });
                    if (replyInput) replyInput.value = '';
                    showToast(`@${currentGroup.username} ga javob yuborildi`);
                    isPaused = false;
                    syncPauseBtn();
                } catch (err) {
                    showToast(err.message);
                }
            };
        }

        if (quickHeartBtn) {
            quickHeartBtn.onclick = async (ev) => {
                ev.stopPropagation();
                try {
                    await apiFetch('stories.php?action=react', {
                        method: 'POST',
                        body: JSON.stringify({ story_id: st.id, emoji: '❤️' }),
                    });
                    if (!st.is_owner) {
                        await apiFetch('stories.php?action=reply', {
                            method: 'POST',
                            body: JSON.stringify({ story_id: st.id, content: '❤️' }),
                        }).catch(() => {});
                    }
                    showToast('❤️ Reaksiya yuborildi!');
                } catch (err) {
                    showToast(err.message);
                }
            };
        }

        modal.classList.remove('hidden');
        startTimer();

        try {
            await apiFetch('stories.php?action=view', {
                method: 'POST',
                body: JSON.stringify({ story_id: st.id }),
            });
            st.is_viewed = true;
            if (st.is_owner) {
                const vr = await apiFetch(`stories.php?action=viewers&story_id=${st.id}`);
                const viewersList = Array.isArray(vr.viewers) ? vr.viewers : [];
                st.views_count = Math.max(st.views_count || 0, viewersList.length);
                const names = viewersList.map((v) => `@${v.username}`).slice(0, 5).join(', ');
                viewsEl.replaceChildren(
                    createUiIcon('eye', 'ui-icon-xs'),
                    document.createTextNode(names ? `${st.views_count} · ${names}` : String(st.views_count))
                );
            }
        } catch {
            // Davom etish
        }
    };

    if (pauseBtn) {
        pauseBtn.onclick = (ev) => {
            ev.stopPropagation();
            isPaused = !isPaused;
            syncPauseBtn();
        };
    }
    if (prevBtn) {
        prevBtn.onclick = (ev) => {
            ev.stopPropagation();
            goPrev();
        };
    }
    if (nextBtn) {
        nextBtn.onclick = (ev) => {
            ev.stopPropagation();
            goNext();
        };
    }
    if (replyInput) {
        replyInput.onfocus = () => {
            isPaused = true;
            syncPauseBtn();
        };
    }

    await showAt(activePos);
}

async function loadDiscover() {
    const card = document.getElementById('discoverCard');
    const tagsRow = document.getElementById('trendingTagsRow');
    const usersRow = document.getElementById('suggestedUsersRow');
    if (!card || !tagsRow || !usersRow) return;

    try {
        const res = await apiFetch('discover.php');
        const tags = Array.isArray(res.trending_tags) ? res.trending_tags : [];
        const users = Array.isArray(res.suggested_users) ? res.suggested_users : [];
        tagsRow.textContent = '';
        usersRow.textContent = '';

        if (tags.length === 0 && users.length === 0) {
            card.classList.add('hidden');
            return;
        }
        card.classList.remove('hidden');

        tags.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'discover-tag-chip';
            btn.textContent = `#${item.tag} (${item.posts_count})`;
            btn.onclick = () => setActiveTag(item.tag, true);
            tagsRow.appendChild(btn);
        });

        users.forEach((u) => {
            const wrap = document.createElement('div');
            wrap.className = 'suggested-user-chip';
            const link = document.createElement('a');
            link.href = `profile.html?username=${encodeURIComponent(u.username)}`;
            link.style.color = 'inherit';
            link.style.textDecoration = 'none';
            link.style.fontWeight = '600';
            link.textContent = `@${u.username}`;

            const fBtn = document.createElement('button');
            fBtn.type = 'button';
            fBtn.className = 'btn btn-primary btn-xs';
            fBtn.textContent = '+ Obuna';
            fBtn.onclick = async () => {
                fBtn.disabled = true;
                try {
                    const r = await apiFetch('follow.php', {
                        method: 'POST',
                        body: JSON.stringify({ user_id: u.id }),
                    });
                    fBtn.textContent = r.following ? 'Obunadasiz' : '+ Obuna';
                    fBtn.className = r.following ? 'btn btn-secondary btn-xs' : 'btn btn-primary btn-xs';
                } catch (err) {
                    showToast(err.message);
                } finally {
                    fBtn.disabled = false;
                }
            };
            wrap.append(link, fBtn);
            usersRow.appendChild(wrap);
        });
    } catch {
        // Jim o'tkazish
    }
}

function setActiveTag(tag, reload = true) {
    state.activeTag = tag ? tag.replace(/^#/, '').toLowerCase() : null;
    const banner = document.getElementById('tagFilterBanner');
    const text = document.getElementById('tagFilterText');
    if (banner && text) {
        if (state.activeTag) {
            text.textContent = `#${state.activeTag} bo'yicha postlar`;
            banner.classList.remove('hidden');
        } else {
            banner.classList.add('hidden');
            if (window.location.search.includes('tag=')) {
                const url = new URL(window.location.href);
                url.searchParams.delete('tag');
                window.history.replaceState(null, '', url.pathname + url.search + url.hash);
            }
        }
    }
    if (reload) loadPosts(true);
}

function setupFeedTabs() {
    const tabs = document.querySelectorAll('.feed-tabs .tab-btn');
    tabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            const mode = btn.dataset.feed;
            if (mode === state.feedMode) return;
            state.feedMode = mode;

            tabs.forEach((t) => {
                const active = t === btn;
                t.classList.toggle('active', active);
                t.setAttribute('aria-selected', String(active));
            });

            loadPosts(true);
        });
    });
}

function setupComposer() {
    const form = document.getElementById('postForm');
    const textarea = document.getElementById('postContent');
    const charCount = document.getElementById('charCount');
    const imageInput = document.getElementById('postImage');
    const videoInput = document.getElementById('postVideo');
    const videoBadge = document.getElementById('videoSelectedBadge');
    const statusSelect = document.getElementById('postStatusSelect');
    const scheduleInput = document.getElementById('postScheduleInput');
    const togglePollBtn = document.getElementById('togglePollBtn');
    const pollBuilder = document.getElementById('pollBuilder');
    const pollQuestionInput = document.getElementById('pollQuestionInput');
    const pollOptInputs = document.querySelectorAll('.poll-opt-input');
    const previewWrap = document.getElementById('imagePreviewWrap');
    const previewImg = document.getElementById('imagePreview');
    const multiPreview = document.getElementById('multiImagePreview');
    const removeImgBtn = document.getElementById('removeImageBtn');
    const captionBtn = document.getElementById('openCaptionOverlayBtn');
    const audioBtn = document.getElementById('recordAudioPostBtn');
    const audioBadge = document.getElementById('audioPostSelectedBadge');
    const expiresSelect = document.getElementById('postExpiresSelect');
    const toggleThreadBtn = document.getElementById('toggleThreadBtn');
    const threadBuilder = document.getElementById('threadBuilder');
    const threadPartsList = document.getElementById('threadPartsList');
    const addThreadPartBtn = document.getElementById('addThreadPartBtn');
    const toggleDebateBtn = document.getElementById('toggleDebateBtn');
    const debateBuilder = document.getElementById('debateBuilder');
    const toggleUnlockBtn = document.getElementById('toggleUnlockBtn');
    const unlockBuilder = document.getElementById('unlockBuilder');
    const togglePaidBtn = document.getElementById('togglePaidBtn');
    const paidPostBuilder = document.getElementById('paidPostBuilder');
    const toggleGoalBtn = document.getElementById('toggleGoalBtn');
    const goalPostBuilder = document.getElementById('goalPostBuilder');
    const toggleQuizBtn = document.getElementById('toggleQuizBtn');
    const quizBuilder = document.getElementById('quizBuilder');
    const visibilitySelect = document.getElementById('postVisibilitySelect');
    const publishBtn = document.getElementById('publishBtn');

    const composerCard = form ? form.closest('.composer-card') : null;
    if (!isFeatureOn('posts_create_enabled')) {
        if (composerCard) composerCard.classList.add('hidden');
        return;
    }
    if (composerCard) composerCard.classList.remove('hidden');

    const pollsOn = isFeatureOn('polls_quiz_enabled');
    const vipOn = isFeatureOn('vip_enabled');
    const storiesOn = isFeatureOn('stories_enabled');
    const donationsOn = isFeatureOn('donations_enabled');

    if (togglePollBtn) togglePollBtn.classList.toggle('hidden', !pollsOn);
    if (toggleQuizBtn) toggleQuizBtn.classList.toggle('hidden', !pollsOn);
    if (toggleDebateBtn) toggleDebateBtn.classList.toggle('hidden', !pollsOn);
    if (!pollsOn) {
        if (pollBuilder) pollBuilder.classList.add('hidden');
        if (quizBuilder) quizBuilder.classList.add('hidden');
        if (debateBuilder) debateBuilder.classList.add('hidden');
    }

    if (togglePaidBtn) togglePaidBtn.classList.toggle('hidden', !donationsOn);
    if (toggleGoalBtn) toggleGoalBtn.classList.toggle('hidden', !donationsOn);
    if (!donationsOn) {
        if (paidPostBuilder) paidPostBuilder.classList.add('hidden');
        if (goalPostBuilder) goalPostBuilder.classList.add('hidden');
    }

    if (visibilitySelect) {
        const cfOpt = visibilitySelect.querySelector('option[value="close_friends"]');
        const vipOpt = visibilitySelect.querySelector('option[value="vip"]');
        if (cfOpt) cfOpt.hidden = !storiesOn;
        if (vipOpt) vipOpt.hidden = !vipOn;
        if ((!storiesOn && visibilitySelect.value === 'close_friends') || (!vipOn && visibilitySelect.value === 'vip')) {
            visibilitySelect.value = 'public';
        }
    }

    let previewUrls = [];
    let selectedImages = [];
    let selectedAudioBlob = null;
    let postRecorder = null;
    let postMicStream = null;
    let postAudioChunks = [];

    const clearImageSelection = () => {
        imageInput.value = '';
        previewUrls.forEach((u) => URL.revokeObjectURL(u));
        previewUrls = [];
        selectedImages = [];
        previewImg.removeAttribute('src');
        previewWrap.classList.add('hidden');
        if (multiPreview) {
            multiPreview.textContent = '';
            multiPreview.classList.add('hidden');
        }
    };

    const clearAudioSelection = () => {
        selectedAudioBlob = null;
        if (audioBadge) {
            audioBadge.textContent = '';
            audioBadge.classList.add('hidden');
        }
    };
    if (audioBadge) audioBadge.addEventListener('click', clearAudioSelection);

    if (captionBtn) {
        captionBtn.addEventListener('click', async () => {
            if (!selectedImages[0] || typeof applyCaptionToImageFile !== 'function') return;
            const topText = await window.miloModal.prompt({
                title: 'Rasm yuqori matni',
                message: 'Rasmning yuqori qismiga yoziladigan sarlavhani kiriting (ixtiyoriy).',
                placeholder: 'Masalan: Bugungi kayfiyat',
                icon: 'image',
                confirmLabel: 'Keyingisi',
            });
            if (topText === null) return;
            const bottomText = await window.miloModal.prompt({
                title: 'Rasm pastki matni',
                message: 'Rasmning pastki qismiga yoziladigan matnni kiriting (ixtiyoriy).',
                placeholder: 'Izoh yoki manba...',
                icon: 'image',
                confirmLabel: 'Chizish',
            });
            if (bottomText === null) return;
            if (!topText.trim() && !bottomText.trim()) return;
            try {
                const newFile = await applyCaptionToImageFile(selectedImages[0], topText.trim(), bottomText.trim());
                selectedImages[0] = newFile;
                const url = URL.createObjectURL(newFile);
                previewUrls.push(url);
                previewImg.src = url;
                showToast('Matn rasmga chizildi!');
            } catch (err) {
                showToast(err.message);
            }
        });
    }

    if (audioBtn) {
        audioBtn.addEventListener('click', async () => {
            if (postRecorder && postRecorder.state === 'recording') {
                postRecorder.stop();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                showToast('Brauzer ovoz yozishni qo\'llamaydi');
                return;
            }
            try {
                postMicStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                postAudioChunks = [];
                postRecorder = new MediaRecorder(postMicStream);
                postRecorder.ondataavailable = (ev) => {
                    if (ev.data && ev.data.size > 0) postAudioChunks.push(ev.data);
                };
                postRecorder.onstop = () => {
                    audioBtn.classList.remove('recording-active');
                    audioBtn.replaceChildren(createUiIcon('mic', 'ui-icon-sm'), document.createTextNode('Ovoz'));
                    if (postMicStream) {
                        postMicStream.getTracks().forEach((t) => t.stop());
                        postMicStream = null;
                    }
                    const blob = new Blob(postAudioChunks, { type: postRecorder.mimeType || 'audio/webm' });
                    if (blob.size > 0 && blob.size <= MAX_AUDIO_BYTES) {
                        selectedAudioBlob = blob;
                        if (audioBadge) {
                            const kb = Math.max(1, Math.round(blob.size / 1024));
                            audioBadge.replaceChildren(
                                createUiIcon('mic', 'ui-icon-xs'),
                                document.createTextNode(`Ovozli post (${kb} KB)`),
                                createUiIcon('x', 'ui-icon-xs')
                            );
                            audioBadge.classList.remove('hidden');
                        }
                    } else {
                        showToast('Audio hajmi ruxsat etilgan limitdan oshdi');
                    }
                };
                postRecorder.start();
                audioBtn.classList.add('recording-active');
                audioBtn.replaceChildren(createUiIcon('x', 'ui-icon-sm'), document.createTextNode('To\'xtatish'));
            } catch (err) {
                showToast(`Mikrofon: ${err.message}`);
            }
        });
    }

    const addThreadPartField = () => {
        if (!threadPartsList || threadPartsList.children.length >= 6) return;
        const ta = document.createElement('textarea');
        ta.rows = 2;
        ta.maxLength = 2000;
        ta.className = 'thread-part-input';
        ta.placeholder = `${threadPartsList.children.length + 2}-qism matni...`;
        threadPartsList.appendChild(ta);
    };
    if (toggleThreadBtn && threadBuilder) {
        toggleThreadBtn.addEventListener('click', () => {
            const hidden = threadBuilder.classList.toggle('hidden');
            toggleThreadBtn.classList.toggle('active', !hidden);
            if (!hidden && threadPartsList && threadPartsList.children.length === 0) {
                addThreadPartField();
            }
        });
    }
    if (addThreadPartBtn) addThreadPartBtn.addEventListener('click', addThreadPartField);

    const toggleMoreBtn = document.getElementById('toggleComposerMoreBtn');
    const moreDrawer = document.getElementById('composerMoreDrawer');
    if (toggleMoreBtn && moreDrawer) {
        toggleMoreBtn.addEventListener('click', () => {
            const hidden = moreDrawer.classList.toggle('hidden');
            toggleMoreBtn.classList.toggle('active', !hidden);
            toggleMoreBtn.setAttribute('aria-expanded', String(!hidden));
        });
    }

    if (toggleDebateBtn && debateBuilder) {
        toggleDebateBtn.addEventListener('click', () => {
            const hidden = debateBuilder.classList.toggle('hidden');
            toggleDebateBtn.classList.toggle('active', !hidden);
        });
    }
    if (toggleUnlockBtn && unlockBuilder) {
        toggleUnlockBtn.addEventListener('click', () => {
            const hidden = unlockBuilder.classList.toggle('hidden');
            toggleUnlockBtn.classList.toggle('active', !hidden);
        });
    }
    if (togglePaidBtn && paidPostBuilder) {
        togglePaidBtn.addEventListener('click', () => {
            const hidden = paidPostBuilder.classList.toggle('hidden');
            togglePaidBtn.classList.toggle('active', !hidden);
        });
    }
    if (toggleGoalBtn && goalPostBuilder) {
        toggleGoalBtn.addEventListener('click', () => {
            const hidden = goalPostBuilder.classList.toggle('hidden');
            toggleGoalBtn.classList.toggle('active', !hidden);
        });
    }
    if (toggleQuizBtn && quizBuilder) {
        toggleQuizBtn.addEventListener('click', () => {
            const hidden = quizBuilder.classList.toggle('hidden');
            toggleQuizBtn.classList.toggle('active', !hidden);
        });
    }

    const clearV7Builders = () => {
        clearAudioSelection();
        if (moreDrawer) moreDrawer.classList.add('hidden');
        if (toggleMoreBtn) {
            toggleMoreBtn.classList.remove('active');
            toggleMoreBtn.setAttribute('aria-expanded', 'false');
        }
        if (expiresSelect) expiresSelect.value = '';
        if (visibilitySelect) visibilitySelect.value = 'public';
        if (toggleThreadBtn) toggleThreadBtn.classList.remove('active');
        if (toggleDebateBtn) toggleDebateBtn.classList.remove('active');
        if (toggleUnlockBtn) toggleUnlockBtn.classList.remove('active');
        if (togglePaidBtn) togglePaidBtn.classList.remove('active');
        if (toggleGoalBtn) toggleGoalBtn.classList.remove('active');
        if (toggleQuizBtn) toggleQuizBtn.classList.remove('active');
        if (quizBuilder) {
            quizBuilder.classList.add('hidden');
            const qIn = document.getElementById('quizQuestionInput');
            if (qIn) qIn.value = '';
            document.querySelectorAll('.quiz-opt-input').forEach((el) => { el.value = ''; });
            const qAns = document.getElementById('quizAnswerIdx');
            if (qAns) qAns.value = '0';
            const qCoins = document.getElementById('quizRewardCoinsInput');
            if (qCoins) qCoins.value = '10';
        }
        if (threadBuilder && threadPartsList) {
            threadBuilder.classList.add('hidden');
            threadPartsList.textContent = '';
        }
        if (debateBuilder) {
            debateBuilder.classList.add('hidden');
            ['debateTopicInput', 'debateSideAInput', 'debateSideBInput'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }
        if (unlockBuilder) {
            unlockBuilder.classList.add('hidden');
            ['unlockQuestionInput', 'unlockAnswerInput', 'unlockSecretInput'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }
        if (paidPostBuilder) {
            paidPostBuilder.classList.add('hidden');
            ['postPriceInput', 'postTeaserInput'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }
        if (goalPostBuilder) {
            goalPostBuilder.classList.add('hidden');
            ['postGoalTitleInput', 'postGoalTargetInput'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }
    };

    if (statusSelect && scheduleInput) {
        statusSelect.addEventListener('change', () => {
            scheduleInput.classList.toggle('hidden', statusSelect.value !== 'scheduled');
        });
    }

    const clearVideoSelection = () => {
        if (!videoInput || !videoBadge) return;
        videoInput.value = '';
        videoBadge.textContent = '';
        videoBadge.classList.add('hidden');
    };

    const clearPollBuilder = () => {
        if (!pollBuilder) return;
        pollBuilder.classList.add('hidden');
        if (togglePollBtn) togglePollBtn.classList.remove('active');
        if (pollQuestionInput) pollQuestionInput.value = '';
        pollOptInputs.forEach((inp) => { inp.value = ''; });
    };

    textarea.addEventListener('input', () => {
        charCount.textContent = `${textarea.value.length} / 2000`;
    });

    imageInput.addEventListener('change', () => {
        const files = Array.from(imageInput.files || []).slice(0, 4);
        if (files.length === 0) {
            clearImageSelection();
            return;
        }

        for (const file of files) {
            if (!ALLOWED_IMAGE_TYPES.includes(file.type)) {
                showToast('Faqat JPG, PNG, WEBP yoki GIF rasm tanlang');
                clearImageSelection();
                return;
            }
            if (file.size > MAX_IMAGE_BYTES) {
                showToast('Har bir rasm 3 MB dan oshmasligi kerak');
                clearImageSelection();
                return;
            }
        }

        previewUrls.forEach((u) => URL.revokeObjectURL(u));
        previewUrls = [];
        selectedImages = files;

        if (files.length === 1 && !multiPreview) {
            const url = URL.createObjectURL(files[0]);
            previewUrls.push(url);
            previewImg.src = url;
            previewWrap.classList.remove('hidden');
            return;
        }

        if (files.length === 1) {
            const url = URL.createObjectURL(files[0]);
            previewUrls.push(url);
            previewImg.src = url;
            previewWrap.classList.remove('hidden');
            multiPreview.classList.add('hidden');
            multiPreview.textContent = '';
        } else {
            previewWrap.classList.add('hidden');
            multiPreview.textContent = '';
            files.forEach((f) => {
                const url = URL.createObjectURL(f);
                previewUrls.push(url);
                const img = document.createElement('img');
                img.src = url;
                img.alt = f.name;
                multiPreview.appendChild(img);
            });
            multiPreview.classList.remove('hidden');
        }
    });

    if (videoInput && videoBadge) {
        videoInput.addEventListener('change', () => {
            const vFile = videoInput.files[0];
            if (!vFile) {
                clearVideoSelection();
                return;
            }
            if (!ALLOWED_VIDEO_TYPES.includes(vFile.type)) {
                showToast('Faqat MP4 yoki WEBM video tanlang');
                clearVideoSelection();
                return;
            }
            if (vFile.size > MAX_VIDEO_BYTES) {
                showToast('Video hajmi 25 MB dan oshmasligi kerak');
                clearVideoSelection();
                return;
            }
            const mb = (vFile.size / (1024 * 1024)).toFixed(1);
            videoBadge.replaceChildren(
                createUiIcon('video', 'ui-icon-xs'),
                document.createTextNode(`${vFile.name} (${mb} MB)`),
                createUiIcon('x', 'ui-icon-xs')
            );
            videoBadge.classList.remove('hidden');
        });
        videoBadge.addEventListener('click', clearVideoSelection);
    }

    if (togglePollBtn && pollBuilder) {
        togglePollBtn.addEventListener('click', () => {
            const hidden = pollBuilder.classList.toggle('hidden');
            togglePollBtn.classList.toggle('active', !hidden);
        });
    }

    removeImgBtn.addEventListener('click', clearImageSelection);

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const content = textarea.value.trim();
        const videoFile = videoInput ? (videoInput.files[0] || null) : null;
        const postStatus = statusSelect ? statusSelect.value : 'published';
        const schedVal = scheduleInput ? scheduleInput.value : '';
        const pollOpen = pollBuilder && !pollBuilder.classList.contains('hidden');
        const pollQuestion = pollOpen && pollQuestionInput ? pollQuestionInput.value.trim() : '';
        const pollOptions = pollOpen
            ? Array.from(pollOptInputs).map((i) => i.value.trim()).filter((v) => v.length > 0)
            : [];

        const debateOpen = debateBuilder && !debateBuilder.classList.contains('hidden');
        const debTopic = debateOpen ? (document.getElementById('debateTopicInput')?.value.trim() || '') : '';
        const debA = debateOpen ? (document.getElementById('debateSideAInput')?.value.trim() || '') : '';
        const debB = debateOpen ? (document.getElementById('debateSideBInput')?.value.trim() || '') : '';

        const unlockOpen = unlockBuilder && !unlockBuilder.classList.contains('hidden');
        const unQ = unlockOpen ? (document.getElementById('unlockQuestionInput')?.value.trim() || '') : '';
        const unA = unlockOpen ? (document.getElementById('unlockAnswerInput')?.value.trim() || '') : '';
        const unS = unlockOpen ? (document.getElementById('unlockSecretInput')?.value.trim() || '') : '';

        const paidOpen = paidPostBuilder && !paidPostBuilder.classList.contains('hidden');
        const priceUzs = paidOpen ? Math.max(0, Number(document.getElementById('postPriceInput')?.value || 0)) : 0;
        const teaserText = paidOpen ? (document.getElementById('postTeaserInput')?.value.trim() || '') : '';

        const goalOpen = goalPostBuilder && !goalPostBuilder.classList.contains('hidden');
        const goalTitle = goalOpen ? (document.getElementById('postGoalTitleInput')?.value.trim() || '') : '';
        const goalTargetUzs = goalOpen ? Math.max(0, Number(document.getElementById('postGoalTargetInput')?.value || 0)) : 0;

        const quizOpen = quizBuilder && !quizBuilder.classList.contains('hidden');
        const quizQ = quizOpen ? (document.getElementById('quizQuestionInput')?.value.trim() || '') : '';
        const quizOpts = quizOpen
            ? Array.from(document.querySelectorAll('.quiz-opt-input')).map((i) => i.value.trim()).filter(Boolean)
            : [];
        const quizAnsIdx = Number(document.getElementById('quizAnswerIdx')?.value || 0);
        const quizRewardCoins = Math.max(0, Math.min(50, Number(document.getElementById('quizRewardCoinsInput')?.value || 5)));
        const visibility = visibilitySelect ? visibilitySelect.value : 'public';

        if (priceUzs > 0 && (priceUzs < 1000 || priceUzs > 5000000)) {
            showToast('Pullik post narxi 1 000 dan 5 000 000 so\'mgacha bo\'lishi kerak');
            return;
        }
        if ((goalTitle || goalTargetUzs > 0) && (goalTargetUzs < 1000 || goalTargetUzs > 50000000)) {
            showToast('Maqsadli donat summasi 1 000 dan 50 000 000 so\'mgacha bo\'lishi kerak');
            return;
        }

        const threadParts = (threadBuilder && !threadBuilder.classList.contains('hidden') && threadPartsList)
            ? Array.from(threadPartsList.querySelectorAll('.thread-part-input')).map((i) => i.value.trim()).filter(Boolean)
            : [];

        if (postStatus === 'scheduled' && !schedVal) {
            showToast('Rejalashtirish vaqtini tanlang');
            return;
        }
        if (pollQuestion && pollOptions.length < 2) {
            showToast('So\'rovnomada kamida 2 ta variant bo\'lishi kerak');
            return;
        }
        if (quizOpen && (quizQ || quizOpts.length > 0)) {
            if (!quizQ || quizOpts.length < 2) {
                showToast('Viktorina savoli va kamida 2 ta variant kiriting');
                return;
            }
            if (quizAnsIdx < 0 || quizAnsIdx >= quizOpts.length) {
                showToast('To\'g\'ri javob varianti mavjud emas');
                return;
            }
        }
        if (debTopic && (!debA || !debB)) {
            showToast('Debat uchun A va B taraf nomlarini kiriting');
            return;
        }
        if ((unQ || unA || unS) && (!unQ || !unA || !unS)) {
            showToast('Savolli qulf uchun savol, javob va yashirin matnni to\'ldiring');
            return;
        }

        if (!content && selectedImages.length === 0 && !videoFile && !selectedAudioBlob && !pollQuestion && !debTopic && !quizQ) {
            showToast('Post matnini yozing, media, so\'rovnoma yoki viktorina yarating');
            return;
        }

        const formData = new FormData();
        formData.append('content', content);
        formData.append('status', postStatus);
        formData.append('visibility', visibility);
        if (postStatus === 'scheduled' && schedVal) {
            formData.append('scheduled_at', schedVal);
        }
        if (expiresSelect && expiresSelect.value) {
            const [kind, num] = expiresSelect.value.split(':');
            if (kind === 'time') formData.append('expires_in_minutes', num);
            if (kind === 'views') formData.append('max_views', num);
        }
        selectedImages.forEach((f) => formData.append('images[]', f));
        if (videoFile) formData.append('video', videoFile);
        if (selectedAudioBlob) formData.append('audio', selectedAudioBlob, 'post_voice.webm');
        if (pollQuestion) {
            formData.append('poll_question', pollQuestion);
            formData.append('poll_options', JSON.stringify(pollOptions));
        }
        if (quizQ && quizOpts.length >= 2) {
            formData.append('quiz_question', quizQ);
            formData.append('quiz_options', JSON.stringify(quizOpts));
            formData.append('quiz_answer_idx', String(quizAnsIdx));
            formData.append('quiz_reward_coins', String(quizRewardCoins));
        }
        if (threadParts.length > 0) {
            formData.append('thread_parts', JSON.stringify(threadParts));
        }
        if (debTopic) {
            formData.append('debate_topic', debTopic);
            formData.append('debate_side_a', debA);
            formData.append('debate_side_b', debB);
        }
        if (unQ) {
            formData.append('unlock_question', unQ);
            formData.append('unlock_answer', unA);
            formData.append('unlock_secret_text', unS);
        }
        if (priceUzs > 0) {
            formData.append('price_uzs', String(Math.round(priceUzs)));
            if (teaserText) formData.append('teaser_text', teaserText);
        }
        if (goalTargetUzs > 0) {
            formData.append('goal_title', goalTitle || 'Maqsadli yig\'im');
            formData.append('goal_target_uzs', String(Math.round(goalTargetUzs)));
        }

        const pubLbl = publishBtn.querySelector('[data-i18n]') || publishBtn;
        publishBtn.disabled = true;
        pubLbl.textContent = 'Joylanmoqda...';

        try {
            const data = await apiFetch('posts.php', {
                method: 'POST',
                body: formData,
            });

            textarea.value = '';
            charCount.textContent = '0 / 2000';
            clearImageSelection();
            clearVideoSelection();
            clearPollBuilder();
            clearV7Builders();
            if (statusSelect) statusSelect.value = 'published';
            if (scheduleInput) {
                scheduleInput.value = '';
                scheduleInput.classList.add('hidden');
            }

            const feedList = document.getElementById('feedList');
            const emptyBox = document.getElementById('feedEmpty');
            if ((postStatus === 'published' && state.feedMode === 'all')
                || (postStatus !== 'published' && state.feedMode === 'drafts')) {
                emptyBox.classList.add('hidden');
                feedList.prepend(createPostElement(data.post));
                state.offset += 1;
            }
            showToast(data.message || 'Post saqlandi!');
        } catch (err) {
            showToast(err.message);
        } finally {
            publishBtn.disabled = false;
            pubLbl.textContent = typeof t === 'function' ? t('btn_publish') : 'Ulashish';
        }
    });
}

function setupLoadMore(handler) {
    const btn = document.getElementById('loadMoreBtn');
    if (btn) {
        btn.addEventListener('click', handler);
    }
}

async function loadPosts(reset = false) {
    if (state.loading) return;
    state.loading = true;

    const feedList = document.getElementById('feedList');
    const loadingBox = document.getElementById('feedLoading');
    const emptyBox = document.getElementById('feedEmpty');
    const loadMoreBtn = document.getElementById('loadMoreBtn');

    if (reset) {
        state.offset = 0;
        feedList.textContent = '';
        emptyBox.classList.add('hidden');
        emptyBox.textContent = '';
    }

    loadingBox.replaceChildren(createSkeletonFeed(reset ? 3 : 1));
    loadingBox.classList.remove('hidden');
    loadMoreBtn.disabled = true;

    try {
        const tagPart = state.activeTag ? `&tag=${encodeURIComponent(state.activeTag)}` : '';
        const data = await apiFetch(
            `posts.php?feed=${encodeURIComponent(state.feedMode)}&limit=${PAGE_LIMIT}&offset=${state.offset}${tagPart}`
        );
        const posts = Array.isArray(data.posts) ? data.posts : [];

        posts.forEach((post) => {
            feedList.appendChild(createPostElement(post));
        });

        if (posts.length > 0 && state.feedMode !== 'drafts') {
            apiFetch('posts.php?action=view', {
                method: 'POST',
                body: JSON.stringify({ post_ids: posts.map((p) => p.id) }),
            }).catch(() => {});
        }

        state.offset += posts.length;
        state.hasMore = Boolean(data.pagination && data.pagination.has_more);

        if (state.offset === 0) {
            emptyBox.replaceChildren(createEmptyState({
                icon: 'sparkles',
                title: state.feedMode === 'bookmarks' ? 'Saqlangan postlar yo\'q' : (state.feedMode === 'drafts' ? 'Qoralamalar bo\'sh' : 'Lenta hozircha bo\'sh'),
                subtitle: state.activeTag
                    ? `#${state.activeTag} tegi bo'yicha post topilmadi.`
                    : 'Ilk postingizni yozing yoki qiziqarli mualliflarga obuna bo\'ling.',
                actionLabel: state.activeTag ? 'Filtrni tozalash' : 'Post yozish',
                onAction: () => {
                    if (state.activeTag) {
                        state.activeTag = null;
                        loadPosts(true);
                    } else {
                        const ta = document.getElementById('postContent');
                        if (ta) {
                            ta.focus();
                            ta.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    }
                },
            }));
            emptyBox.classList.remove('hidden');
        }

        loadMoreBtn.classList.toggle('hidden', !state.hasMore);
    } catch (err) {
        if (state.offset === 0) {
            emptyBox.replaceChildren(createErrorState({
                title: 'Lentani yuklab bo\'lmadi',
                subtitle: err.message || 'Server bilan ulanishda xatolik yuz berdi.',
                onRetry: () => loadPosts(true),
            }));
            emptyBox.classList.remove('hidden');
        }
        showToast(err.message);
    } finally {
        state.loading = false;
        loadingBox.classList.add('hidden');
        loadingBox.textContent = '';
        loadMoreBtn.disabled = false;
    }
}

/* ---------------- Profil sahifasi ---------------- */

async function initProfilePage() {
    const me = await initAuthenticatedShell();
    if (!me) return;

    try {
        const cfg = await apiFetch('auth.php?action=config');
        window.__miloAuthConfig = cfg || {};
    } catch {
        window.__miloAuthConfig = {};
    }

    const profMoreBtn = document.getElementById('profileMoreBtn');
    const profMoreMenu = document.getElementById('profileMoreMenu');
    if (profMoreBtn && profMoreMenu && !profMoreBtn.dataset.bound) {
        profMoreBtn.dataset.bound = '1';
        profMoreBtn.addEventListener('click', (ev) => {
            ev.stopPropagation();
            profMoreMenu.classList.toggle('hidden');
        });
        profMoreMenu.addEventListener('click', (ev) => {
            if (ev.target.closest('button, a')) {
                profMoreMenu.classList.add('hidden');
            }
        });
        document.addEventListener('click', (ev) => {
            if (!ev.target.closest('.profile-more-wrap')) {
                profMoreMenu.classList.add('hidden');
            }
        });
    }

    const params = new URLSearchParams(window.location.search);
    const qUserId = params.get('user_id');
    const qUsername = params.get('username');

    state.profileTab = 'posts';
    state.savedCollection = '';
    state.profileQuery = qUserId
        ? `user_id=${encodeURIComponent(qUserId)}`
        : (qUsername ? `username=${encodeURIComponent(qUsername)}` : '');

    document.querySelectorAll('#profileTabs [data-profile-tab]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.profileTab = btn.dataset.profileTab || 'posts';
            if (state.profileTab !== 'saved') state.savedCollection = '';
            document.querySelectorAll('#profileTabs [data-profile-tab]').forEach((b) => {
                b.classList.toggle('active', b === btn);
            });
            loadProfileData(true);
        });
    });

    setupLoadMore(() => loadProfileData(false));
    await loadProfileData(true);
}

async function loadProfileData(reset = false) {
    if (state.loading) return;
    state.loading = true;

    const feedList = document.getElementById('feedList');
    const loadingBox = document.getElementById('feedLoading');
    const emptyBox = document.getElementById('feedEmpty');
    const loadMoreBtn = document.getElementById('loadMoreBtn');

    if (reset) {
        state.offset = 0;
        feedList.textContent = '';
        emptyBox.classList.add('hidden');
        emptyBox.textContent = '';
    }

    loadingBox.replaceChildren(createSkeletonFeed(reset ? 2 : 1));
    loadingBox.classList.remove('hidden');
    loadMoreBtn.disabled = true;

    try {
        const prefix = state.profileQuery ? `${state.profileQuery}&` : '';
        const colParam = state.profileTab === 'saved' && state.savedCollection
            ? `&collection=${encodeURIComponent(state.savedCollection)}`
            : '';
        const res = await apiFetch(`profile.php?${prefix}tab=${encodeURIComponent(state.profileTab || 'posts')}${colParam}&limit=${PAGE_LIMIT}&offset=${state.offset}`);

        if (reset) {
            renderProfileHeader(res.user, res.stats);
            loadProfileHighlights(res.user.id);
        }

        const bmBar = document.getElementById('bookmarkCollectionsBar');
        if (bmBar) {
            if (state.profileTab === 'saved' && res.stats && res.stats.is_self) {
                const cols = Array.isArray(res.bookmark_collections) ? res.bookmark_collections : [];
                bmBar.classList.remove('hidden');
                bmBar.textContent = '';
                const addPill = (label, val) => {
                    const pill = document.createElement('button');
                    pill.type = 'button';
                    pill.className = `bm-col-pill${(state.savedCollection || '') === val ? ' active' : ''}`;
                    pill.textContent = label;
                    pill.onclick = () => {
                        state.savedCollection = val;
                        loadProfileData(true);
                    };
                    bmBar.appendChild(pill);
                };
                addPill('Barchasi', '');
                cols.forEach((c) => addPill(`📁 ${c.name} (${c.count})`, c.name));
            } else {
                bmBar.classList.add('hidden');
                bmBar.textContent = '';
            }
        }

        if (res.stats && res.stats.can_view_posts === false) {
            emptyBox.replaceChildren(createEmptyState({
                icon: 'lock',
                title: 'Yopiq profil',
                subtitle: 'Postlarni ko\'rish uchun ushbu muallifga obuna so\'rovi yuboring.',
            }));
            emptyBox.classList.remove('hidden');
            loadMoreBtn.classList.add('hidden');
            return;
        }

        const posts = Array.isArray(res.posts) ? res.posts : [];
        posts.forEach((post) => {
            feedList.appendChild(createPostElement(post));
        });

        if (posts.length > 0 && state.feedMode !== 'drafts') {
            apiFetch('posts.php?action=view', {
                method: 'POST',
                body: JSON.stringify({ post_ids: posts.map((p) => p.id) }),
            }).catch(() => {});
        }

        state.offset += posts.length;
        state.hasMore = Boolean(res.pagination && res.pagination.has_more);

        if (state.offset === 0) {
            emptyBox.replaceChildren(createEmptyState({
                icon: 'note',
                title: 'Hali postlar yo\'q',
                subtitle: 'Bu profilda hozircha nashr qilingan postlar mavjud emas.',
            }));
            emptyBox.classList.remove('hidden');
        }
        loadMoreBtn.classList.toggle('hidden', !state.hasMore);
    } catch (err) {
        if (reset) {
            const unameEl = document.getElementById('profileUsername');
            const bioEl = document.getElementById('profileBio');
            if (unameEl && unameEl.textContent === '@yuklanmoqda') {
                unameEl.textContent = 'Profil yuklanmadi';
            }
            if (bioEl && !bioEl.textContent.trim()) {
                bioEl.textContent = err.message || 'Server xatoligi';
            }
            emptyBox.replaceChildren(createErrorState({
                title: 'Profil ma\'lumotlari yuklanmadi',
                subtitle: err.message || 'Qayta urinib ko\'ring.',
                onRetry: () => loadProfileData(true),
            }));
            emptyBox.classList.remove('hidden');
        }
        showToast(err.message);
    } finally {
        state.loading = false;
        loadingBox.classList.add('hidden');
        loadingBox.textContent = '';
        loadMoreBtn.disabled = false;
    }
}

function renderProfileHeader(user, stats) {
    const appTitle = localStorage.getItem(APP_NAME_KEY) || 'Milo';
    document.title = `@${user.username} — ${appTitle}`;
    const profBadge = getShopBadgeEmoji(user.equipped_badge);
    document.getElementById('profileUsername').textContent = profBadge ? `@${user.username} ${profBadge}` : `@${user.username}`;
    document.getElementById('profileBio').textContent = user.bio || 'Bio kiritilmagan.';
    document.getElementById('statPosts').textContent = String(stats.posts_count || 0);
    document.getElementById('statFollowers').textContent = String(stats.followers_count || 0);
    document.getElementById('statFollowing').textContent = String(stats.following_count || 0);
    document.getElementById('verifiedBadge').classList.toggle('hidden', !(user.email_verified || user.phone_verified));
    const privatePill = document.getElementById('privateAccountPill');
    if (privatePill) privatePill.classList.toggle('hidden', !user.is_private);

    const badgesEl = document.getElementById('profileBadges');
    if (badgesEl) {
        badgesEl.textContent = '';
        (Array.isArray(user.badges) ? user.badges : []).forEach((b) => {
            const pill = document.createElement('span');
            pill.className = 'user-badge-pill';
            pill.textContent = b;
            badgesEl.appendChild(pill);
        });
    }

    const avatarInitial = document.getElementById('profileAvatarInitial');
    const avatarImg = document.getElementById('profileAvatarImg');

    if (isSafeUploadPath(user.avatar_path)) {
        avatarImg.src = user.avatar_path;
        avatarImg.classList.remove('hidden');
        avatarInitial.classList.add('hidden');
    } else {
        avatarInitial.textContent = (user.username || '?').slice(0, 1);
        avatarInitial.classList.remove('hidden');
        avatarImg.classList.add('hidden');
    }
    applyShopFrame(avatarImg, user.equipped_frame);
    applyShopFrame(avatarInitial, user.equipped_frame);

    const coverImg = document.getElementById('profileCoverImg');
    const editCoverBtn = document.getElementById('editCoverBtn');
    const closeFriendsBtn = document.getElementById('closeFriendsBtn');
    const vipSettingsBtn = document.getElementById('vipSettingsBtn');
    const vipSubscribeBtn = document.getElementById('vipSubscribeBtn');
    const vipBanner = document.getElementById('profileVipBanner');
    const vipBannerDesc = document.getElementById('profileVipDesc');
    const vipBannerBtn = document.getElementById('profileVipBannerBtn');
    const archTabBtn = document.getElementById('profileTabArchivedBtn');

    if (coverImg) {
        if (isSafeUploadPath(user.cover_path)) {
            coverImg.src = user.cover_path;
            coverImg.classList.remove('hidden');
        } else {
            coverImg.removeAttribute('src');
            coverImg.classList.add('hidden');
        }
    }
    if (archTabBtn) archTabBtn.classList.toggle('hidden', !stats.is_self);
    if (editCoverBtn) editCoverBtn.classList.toggle('hidden', !stats.is_self);

    const followBtn = document.getElementById('followBtn');
    const msgBtn = document.getElementById('messageUserBtn');
    const callAudioBtn = document.getElementById('callAudioUserBtn');
    const callVideoBtn = document.getElementById('callVideoUserBtn');
    const blockBtn = document.getElementById('blockUserBtn');
    const reportBtn = document.getElementById('reportUserBtn');
    const editBtn = document.getElementById('editProfileBtn');
    const toggle2faBtn = document.getElementById('toggle2faBtn');
    const togglePrivateBtn = document.getElementById('togglePrivateBtn');
    const followRequestsBtn = document.getElementById('followRequestsBtn');
    const analyticsBtn = document.getElementById('analyticsBtn');
    const sessionsBtn = document.getElementById('sessionsBtn');
    const askAmaBtn = document.getElementById('askAmaBtn');
    const amaInboxBtn = document.getElementById('amaInboxBtn');
    const profileWalletBtn = document.getElementById('profileWalletBtn');
    const profileQrBtn = document.getElementById('profileQrBtn');
    const enablePushBtn = document.getElementById('enableWebPushBtn');
    const editForm = document.getElementById('editProfileForm');
    const verifyBox = document.getElementById('verifyEmailBox');
    const extraModal = document.getElementById('profileExtraModal');
    const closeExtraBtn = document.getElementById('closeProfileModalBtn');
    if (extraModal && closeExtraBtn) {
        closeExtraBtn.onclick = () => extraModal.classList.add('hidden');
        extraModal.onclick = (ev) => {
            if (ev.target === extraModal) extraModal.classList.add('hidden');
        };
    }

    if (profileQrBtn && typeof openProfileQrModal === 'function') {
        profileQrBtn.classList.remove('hidden');
        profileQrBtn.onclick = () => openProfileQrModal(user.username);
    }

    if (stats.is_self) {
        if (askAmaBtn) askAmaBtn.classList.add('hidden');
        if (amaInboxBtn) {
            if (isFeatureOn('ama_enabled') && typeof openAmaInboxModal === 'function') {
                const ac = Number(stats.unanswered_amas_count || 0);
                amaInboxBtn.classList.remove('hidden');
                amaInboxBtn.replaceChildren(
                    createUiIcon('mail', 'ui-icon-xs'),
                    document.createTextNode(ac > 0 ? `AMA (${ac})` : 'AMA Quti')
                );
                amaInboxBtn.onclick = () => openAmaInboxModal(user.id);
            } else {
                amaInboxBtn.classList.add('hidden');
            }
        }
        if (profileWalletBtn && typeof openWalletModal === 'function') {
            profileWalletBtn.classList.remove('hidden');
            profileWalletBtn.onclick = () => openWalletModal();
        }
        let profShopBtn = document.getElementById('profileCoinShopBtn');
        if (!profShopBtn && profileWalletBtn && profileWalletBtn.parentNode) {
            profShopBtn = document.createElement('button');
            profShopBtn.type = 'button';
            profShopBtn.id = 'profileCoinShopBtn';
            profShopBtn.className = 'btn btn-ghost btn-sm';
            profShopBtn.textContent = '🪙 Tanga do\'koni';
            profileWalletBtn.parentNode.insertBefore(profShopBtn, profileWalletBtn.nextSibling);
        }
        if (profShopBtn) {
            profShopBtn.classList.remove('hidden');
            profShopBtn.onclick = () => openCoinShopModal();
        }
        const reqVerifBtn = document.getElementById('requestVerifyBtn');
        if (reqVerifBtn) {
            if (user.email_verified || user.verification_status === 'verified') {
                reqVerifBtn.classList.add('hidden');
            } else if (user.verification_status === 'pending') {
                reqVerifBtn.classList.remove('hidden');
                reqVerifBtn.textContent = '⏳ Ariza ko\'rib chiqilmoqda';
                reqVerifBtn.onclick = () => showToast('Verifikatsiya arizangiz moderatorlar tomonidan ko\'rib chiqilmoqda');
            } else {
                reqVerifBtn.classList.remove('hidden');
                reqVerifBtn.textContent = user.verification_status === 'rejected'
                    ? '✓ Ko\'k belgi (Qayta yuborish)'
                    : '✓ Ko\'k belgi so\'rash';
                reqVerifBtn.onclick = () => openVerificationRequestModal(user);
            }
        }
        followBtn.classList.add('hidden');
        msgBtn.classList.add('hidden');
        if (callAudioBtn) callAudioBtn.classList.add('hidden');
        if (callVideoBtn) callVideoBtn.classList.add('hidden');
        blockBtn.classList.add('hidden');
        reportBtn.classList.add('hidden');
        editBtn.classList.remove('hidden');

        if (toggle2faBtn) {
            toggle2faBtn.classList.remove('hidden');
            const sync2faLabel = (enabled) => {
                toggle2faBtn.textContent = enabled ? '2FA: Yoqiq' : '2FA: O\'chiq';
                toggle2faBtn.classList.toggle('btn-primary', Boolean(enabled));
                toggle2faBtn.classList.toggle('btn-ghost', !enabled);
            };
            sync2faLabel(Boolean(user.two_factor_enabled));
            toggle2faBtn.onclick = async () => {
                toggle2faBtn.disabled = true;
                try {
                    const r = await apiFetch('auth.php?action=toggle_2fa', { method: 'POST' });
                    user.two_factor_enabled = Boolean(r.two_factor_enabled);
                    sync2faLabel(user.two_factor_enabled);
                    const saved = getSavedUser();
                    if (saved) {
                        saved.two_factor_enabled = user.two_factor_enabled;
                        localStorage.setItem(USER_KEY, JSON.stringify(saved));
                    }
                    showToast(r.message);
                } catch (err) {
                    showToast(err.message);
                } finally {
                    toggle2faBtn.disabled = false;
                }
            };
        }

        if (enablePushBtn) {
            enablePushBtn.classList.remove('hidden');
            enablePushBtn.onclick = async () => {
                if (!('Notification' in window)) {
                    showToast('Brauzer Web bildirishnomalarni qo\'llamaydi');
                    return;
                }
                const perm = await Notification.requestPermission();
                if (perm !== 'granted') {
                    showToast('Bildirishnoma ruxsati berilmadi');
                    return;
                }
                try {
                    const vRes = await apiFetch('notifications.php?action=vapid_public_key');
                    const vapid = vRes.vapid_public_key || '';
                    if ('serviceWorker' in navigator && 'PushManager' in window && vapid) {
                        const reg = await navigator.serviceWorker.ready;
                        const pad = '='.repeat((4 - (vapid.length % 4)) % 4);
                        const base64 = (vapid + pad).replace(/-/g, '+').replace(/_/g, '/');
                        const raw = atob(base64);
                        const appKey = Uint8Array.from(raw, (c) => c.charCodeAt(0));
                        const sub = await reg.pushManager.subscribe({
                            userVisibleOnly: true,
                            applicationServerKey: appKey,
                        });
                        await apiFetch('notifications.php?action=subscribe_web_push', {
                            method: 'POST',
                            body: JSON.stringify(sub.toJSON()),
                        });
                    }
                    if ('serviceWorker' in navigator) {
                        const reg = await navigator.serviceWorker.ready;
                        reg.showNotification(localStorage.getItem(APP_NAME_KEY) || 'Milo', {
                            body: 'Web Push bildirishnomalari faollashtirildi!',
                            icon: 'icon.svg',
                        });
                    }
                    enablePushBtn.replaceChildren(createUiIcon('check', 'ui-icon-xs'), document.createTextNode('Web Push'));
                    showToast('Web Push faollashtirildi!');
                } catch (err) {
                    showToast(err.message || 'Push obunasida xatolik');
                }
            };
        }

        if (togglePrivateBtn) {
            togglePrivateBtn.classList.remove('hidden');
            const syncPrivateLabel = (priv) => {
                togglePrivateBtn.replaceChildren(
                    createUiIcon(priv ? 'lock' : 'globe', 'ui-icon-xs'),
                    document.createTextNode(priv ? 'Profil: Yopiq' : 'Profil: Ochiq')
                );
                togglePrivateBtn.classList.toggle('btn-primary', Boolean(priv));
                togglePrivateBtn.classList.toggle('btn-ghost', !priv);
            };
            syncPrivateLabel(Boolean(user.is_private));
            togglePrivateBtn.onclick = async () => {
                togglePrivateBtn.disabled = true;
                try {
                    const r = await apiFetch('auth.php?action=toggle_private', { method: 'POST' });
                    user.is_private = Boolean(r.is_private);
                    syncPrivateLabel(user.is_private);
                    if (privatePill) privatePill.classList.toggle('hidden', !user.is_private);
                    showToast(r.message);
                } catch (err) {
                    showToast(err.message);
                } finally {
                    togglePrivateBtn.disabled = false;
                }
            };
        }

        if (followRequestsBtn) {
            const reqCount = Number(stats.pending_requests_count || 0);
            followRequestsBtn.classList.remove('hidden');
            followRequestsBtn.textContent = reqCount > 0 ? `So'rovlar (${reqCount})` : 'So\'rovlar';
            followRequestsBtn.onclick = () => openFollowRequestsModal();
        }

        if (analyticsBtn) {
            analyticsBtn.classList.remove('hidden');
            analyticsBtn.onclick = () => openAnalyticsModal();
        }

        if (sessionsBtn) {
            sessionsBtn.classList.remove('hidden');
            sessionsBtn.onclick = () => openSessionsModal();
        }

        const showEmailVerify = Boolean(user.email) && !user.email_verified;
        verifyBox.classList.toggle('hidden', !showEmailVerify);
        if (showEmailVerify) {
            setupEmailVerification(user.email);
        }

        const verifyPhoneBox = document.getElementById('verifyPhoneBox');
        const smsVerifyEnabled = Boolean(window.__miloAuthConfig && window.__miloAuthConfig.sms_required_on_register);
        if (verifyPhoneBox) {
            const showPhoneVerify = smsVerifyEnabled && !user.phone_verified;
            verifyPhoneBox.classList.toggle('hidden', !showPhoneVerify);
            if (showPhoneVerify) {
                setupPhoneVerification(user.phone);
            }
        }

        editBtn.onclick = () => {
            document.getElementById('editBioInput').value = user.bio || '';
            document.getElementById('removeAvatarChk').checked = false;
            document.getElementById('avatarInput').value = '';
            const remCov = document.getElementById('removeCoverChk');
            const covIn = document.getElementById('coverInput');
            if (remCov) remCov.checked = false;
            if (covIn) covIn.value = '';
            editForm.classList.toggle('hidden');
        };
        if (editCoverBtn) {
            editCoverBtn.onclick = () => {
                editForm.classList.remove('hidden');
                const covIn = document.getElementById('coverInput');
                if (covIn) covIn.click();
            };
        }
        if (closeFriendsBtn) {
            if (isFeatureOn('stories_enabled')) {
                closeFriendsBtn.classList.remove('hidden');
                closeFriendsBtn.onclick = () => openCloseFriendsModal();
            } else {
                closeFriendsBtn.classList.add('hidden');
            }
        }
        if (vipSettingsBtn) {
            if (isFeatureOn('vip_enabled')) {
                vipSettingsBtn.classList.remove('hidden');
                const curVip = Number(user.vip_monthly_uzs || 0);
                vipSettingsBtn.textContent = curVip > 0 ? `VIP: ${curVip.toLocaleString('uz-UZ')} so'm` : 'VIP narxi';
                vipSettingsBtn.onclick = async () => {
                    const raw = await window.miloModal.prompt({
                        title: 'VIP Fan Club narxi (30 kun)',
                        message: 'Oylik obuna narxini kiriting (so\'m). O\'chirish uchun 0 kiriting (5 000 — 5 000 000):',
                        defaultValue: String(curVip || 25000),
                        confirmLabel: 'Saqlash',
                    });
                    if (raw === null) return;
                    const price = Math.max(0, Number(raw.replace(/\s+/g, '') || 0));
                    try {
                        const vr = await apiFetch('features.php?action=vip', {
                            method: 'POST',
                            body: JSON.stringify({ sub_action: 'set_price', vip_monthly_uzs: price }),
                        });
                        user.vip_monthly_uzs = Number(vr.vip_monthly_uzs || 0);
                        vipSettingsBtn.textContent = user.vip_monthly_uzs > 0
                            ? `VIP: ${user.vip_monthly_uzs.toLocaleString('uz-UZ')} so'm`
                            : 'VIP narxi';
                        showToast(vr.message);
                    } catch (err) {
                        showToast(err.message);
                    }
                };
            } else {
                vipSettingsBtn.classList.add('hidden');
            }
        }
        if (vipSubscribeBtn) vipSubscribeBtn.classList.add('hidden');
        if (vipBanner) vipBanner.classList.add('hidden');

        if (new URLSearchParams(window.location.search).get('tab') === 'settings') {
            document.getElementById('editBioInput').value = user.bio || '';
            document.getElementById('removeAvatarChk').checked = false;
            document.getElementById('avatarInput').value = '';
            editForm.classList.remove('hidden');
            setTimeout(() => editForm.scrollIntoView({ behavior: 'smooth', block: 'nearest' }), 120);
        }

        document.getElementById('cancelEditProfileBtn').onclick = () => {
            editForm.classList.add('hidden');
        };

        editForm.onsubmit = async (e) => {
            e.preventDefault();
            const saveBtn = document.getElementById('saveProfileBtn');
            const avatarFile = document.getElementById('avatarInput').files[0] || null;
            const coverFile = document.getElementById('coverInput')?.files[0] || null;

            for (const f of [avatarFile, coverFile].filter(Boolean)) {
                if (!ALLOWED_IMAGE_TYPES.includes(f.type)) {
                    showToast('Faqat JPG, PNG, WEBP yoki GIF rasm tanlang');
                    return;
                }
                if (f.size > MAX_IMAGE_BYTES) {
                    showToast('Rasm hajmi 3 MB dan oshmasligi kerak');
                    return;
                }
            }

            const formData = new FormData();
            formData.append('bio', document.getElementById('editBioInput').value.trim());
            if (document.getElementById('removeAvatarChk').checked) {
                formData.append('remove_avatar', '1');
            }
            if (document.getElementById('removeCoverChk')?.checked) {
                formData.append('remove_cover', '1');
            }
            if (avatarFile) formData.append('avatar', avatarFile);
            if (coverFile) formData.append('cover', coverFile);

            saveBtn.disabled = true;
            try {
                const updated = await apiFetch('profile.php?action=update', {
                    method: 'POST',
                    body: formData,
                });
                localStorage.setItem(USER_KEY, JSON.stringify(updated.user));
                setupUserProfileMenu(updated.user);
                editForm.classList.add('hidden');
                showToast('Profil yangilandi');
                await loadProfileData(true);
            } catch (err) {
                showToast(err.message);
            } finally {
                saveBtn.disabled = false;
            }
        };
    } else {
        editBtn.classList.add('hidden');
        if (toggle2faBtn) toggle2faBtn.classList.add('hidden');
        if (togglePrivateBtn) togglePrivateBtn.classList.add('hidden');
        if (followRequestsBtn) followRequestsBtn.classList.add('hidden');
        if (analyticsBtn) analyticsBtn.classList.add('hidden');
        if (sessionsBtn) sessionsBtn.classList.add('hidden');
        if (amaInboxBtn) amaInboxBtn.classList.add('hidden');
        if (profileWalletBtn) profileWalletBtn.classList.add('hidden');
        if (closeFriendsBtn) closeFriendsBtn.classList.add('hidden');
        if (vipSettingsBtn) vipSettingsBtn.classList.add('hidden');
        if (enablePushBtn) enablePushBtn.classList.add('hidden');
        const profShopBtn = document.getElementById('profileCoinShopBtn');
        if (profShopBtn) profShopBtn.classList.add('hidden');

        const vipPrice = Number(user.vip_monthly_uzs || 0);
        if (vipSubscribeBtn && vipBanner) {
            if (vipPrice > 0) {
                const subbed = Boolean(user.is_vip_subscribed);
                vipSubscribeBtn.classList.toggle('hidden', subbed);
                vipSubscribeBtn.textContent = `VIP (${vipPrice.toLocaleString('uz-UZ')} so'm)`;
                vipBanner.classList.remove('hidden');
                if (vipBannerDesc) {
                    vipBannerDesc.textContent = subbed
                        ? 'Siz ushbu ijodkorning faol VIP a\'zosisiz (barcha VIP postlar ochiq)'
                        : `30 kunlik yopiq VIP kontentlar narxi: ${vipPrice.toLocaleString('uz-UZ')} so'm`;
                }
                if (vipBannerBtn) {
                    vipBannerBtn.classList.toggle('hidden', subbed);
                    vipBannerBtn.textContent = `VIP Obuna — ${vipPrice.toLocaleString('uz-UZ')} so'm`;
                }
                const doSubscribe = async () => {
                    const ok = await window.miloModal.confirm({
                        title: `VIP Fan Club — @${user.username}`,
                        message: `Hamyoningizdan ${vipPrice.toLocaleString('uz-UZ')} so'm yechib, 30 kunlik VIP obunani faollashtirasizmi?`,
                        confirmLabel: 'Faollashtirish',
                    });
                    if (!ok) return;
                    try {
                        const sr = await apiFetch('features.php?action=vip', {
                            method: 'POST',
                            body: JSON.stringify({ sub_action: 'subscribe', creator_id: user.id }),
                        });
                        if (typeof updateTopbarWalletDisplay === 'function' && sr.wallet_balance_uzs !== undefined) {
                            updateTopbarWalletDisplay(sr.wallet_balance_uzs, Number(localStorage.getItem('social_mvp_coins') || 0));
                        }
                        showToast(sr.message || 'VIP obuna faollashtirildi!');
                        await loadProfileData(true);
                    } catch (err) {
                        showToast(err.message);
                    }
                };
                vipSubscribeBtn.onclick = doSubscribe;
                if (vipBannerBtn) vipBannerBtn.onclick = doSubscribe;
            } else {
                vipSubscribeBtn.classList.add('hidden');
                vipBanner.classList.add('hidden');
            }
        }
        if (!isFeatureOn('vip_enabled')) {
            if (vipSubscribeBtn) vipSubscribeBtn.classList.add('hidden');
            if (vipBanner) vipBanner.classList.add('hidden');
        }
        if (askAmaBtn) {
            if (isFeatureOn('ama_enabled') && typeof openAskAmaModal === 'function') {
                askAmaBtn.classList.remove('hidden');
                askAmaBtn.onclick = () => openAskAmaModal(user);
            } else {
                askAmaBtn.classList.add('hidden');
            }
        }
        editForm.classList.add('hidden');
        verifyBox.classList.add('hidden');
        const verifyPhoneBox = document.getElementById('verifyPhoneBox');
        if (verifyPhoneBox) verifyPhoneBox.classList.add('hidden');
        followBtn.classList.remove('hidden');
        msgBtn.classList.toggle('hidden', !isFeatureOn('messages_enabled'));
        if (callAudioBtn) {
            if (isFeatureOn('calls_enabled')) {
                callAudioBtn.classList.remove('hidden');
                callAudioBtn.href = `call.html?user_id=${user.id}&type=audio&role=caller&peer=${encodeURIComponent(user.username)}`;
            } else {
                callAudioBtn.classList.add('hidden');
            }
        }
        if (callVideoBtn) {
            if (isFeatureOn('calls_enabled')) {
                callVideoBtn.classList.remove('hidden');
                callVideoBtn.href = `call.html?user_id=${user.id}&type=video&role=caller&peer=${encodeURIComponent(user.username)}`;
            } else {
                callVideoBtn.classList.add('hidden');
            }
        }
        blockBtn.classList.remove('hidden');
        reportBtn.classList.remove('hidden');

        msgBtn.href = `messages.html?user_id=${user.id}`;
        blockBtn.textContent = stats.is_blocked ? 'Blokdan chiqarish' : 'Bloklash';

        const updateFollowBtn = (isFollowing, hasRequested = false) => {
            if (isFollowing) {
                followBtn.textContent = 'Obunadasiz';
                followBtn.classList.add('btn-secondary');
                followBtn.classList.remove('btn-primary');
            } else if (hasRequested) {
                followBtn.textContent = 'So\'rov yuborildi';
                followBtn.classList.add('btn-secondary');
                followBtn.classList.remove('btn-primary');
            } else {
                followBtn.textContent = 'Obuna bo\'lish';
                followBtn.classList.remove('btn-secondary');
                followBtn.classList.add('btn-primary');
            }
        };
        updateFollowBtn(stats.is_following, stats.has_pending_request);

        followBtn.onclick = async () => {
            followBtn.disabled = true;
            try {
                const res = await apiFetch('follow.php', {
                    method: 'POST',
                    body: JSON.stringify({ user_id: user.id }),
                });
                updateFollowBtn(res.following, res.requested);
                document.getElementById('statFollowers').textContent = String(res.followers_count);
            } catch (err) {
                showToast(err.message);
            } finally {
                followBtn.disabled = false;
            }
        };

        blockBtn.onclick = async () => {
            try {
                const res = await apiFetch('reports.php?action=block', {
                    method: 'POST',
                    body: JSON.stringify({ user_id: user.id }),
                });
                blockBtn.textContent = res.blocked ? 'Blokdan chiqarish' : 'Bloklash';
                showToast(res.message);
            } catch (err) {
                showToast(err.message);
            }
        };

        reportBtn.onclick = () => submitReportPrompt('user', user.id);
    }

    document.getElementById('statFollowersBtn').onclick = () => openFollowList(user.id, 'followers');
    document.getElementById('statFollowingBtn').onclick = () => openFollowList(user.id, 'following');
    document.getElementById('closeFollowListBtn').onclick = () => {
        document.getElementById('followListPanel').classList.add('hidden');
    };
}

function buildDocAttachmentEl(filePath, fileName, fileSize) {
    const a = document.createElement('a');
    a.className = 'msg-doc-card';
    a.href = filePath;
    a.target = '_blank';
    a.rel = 'noopener noreferrer';
    if (fileName) a.download = fileName;

    const ext = document.createElement('span');
    ext.className = 'msg-doc-ext';
    const rawExt = (fileName || filePath || 'FILE').split('.').pop() || 'FILE';
    ext.textContent = rawExt.toUpperCase().slice(0, 4);

    const meta = document.createElement('div');
    meta.className = 'msg-doc-meta';
    const nm = document.createElement('div');
    nm.className = 'msg-doc-name';
    nm.textContent = fileName || 'Hujjat';
    const sz = document.createElement('div');
    sz.className = 'msg-doc-size';
    const kb = Math.max(1, Math.round(Number(fileSize || 0) / 1024));
    sz.textContent = kb >= 1024 ? `${(kb / 1024).toFixed(1)} MB` : `${kb} KB`;
    meta.append(nm, sz);
    a.append(ext, meta);
    return a;
}

async function loadProfileHighlights(userId) {
    const sec = document.getElementById('highlightsSection');
    const track = document.getElementById('highlightsTrack');
    if (!sec || !track) return;
    if (!isFeatureOn('stories_enabled')) {
        sec.classList.add('hidden');
        return;
    }
    try {
        const res = await apiFetch(`features.php?action=highlights&user_id=${encodeURIComponent(userId)}`);
        const list = Array.isArray(res.highlights) ? res.highlights : [];
        if (list.length === 0) {
            sec.classList.add('hidden');
            return;
        }
        sec.classList.remove('hidden');
        track.textContent = '';
        list.forEach((hl) => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'highlight-chip';
            const ring = document.createElement('span');
            ring.className = 'highlight-ring';
            const inner = document.createElement('span');
            inner.className = 'highlight-inner';
            inner.style.background = hl.cover_color || 'var(--brand-grad)';
            if (isSafeUploadPath(hl.cover_image)) {
                const img = document.createElement('img');
                img.src = hl.cover_image;
                img.alt = hl.title;
                inner.appendChild(img);
            } else {
                inner.textContent = (hl.title || 'H').slice(0, 2).toUpperCase();
            }
            ring.appendChild(inner);
            const lbl = document.createElement('span');
            lbl.className = 'highlight-title';
            lbl.textContent = hl.title;
            chip.append(ring, lbl);
            chip.onclick = () => openHighlightModal(hl);
            track.appendChild(chip);
        });
    } catch {
        sec.classList.add('hidden');
    }
}

function openHighlightModal(hl) {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;
    title.textContent = `Highlight: ${hl.title} (${hl.items_count || 0})`;
    body.textContent = '';
    const items = Array.isArray(hl.items) ? hl.items : [];
    if (items.length === 0) {
        body.textContent = 'Bu albomda hozircha storylar yo\'q.';
    } else {
        items.forEach((it) => {
            const card = document.createElement('div');
            card.className = 'card';
            card.style.padding = '12px';
            card.style.background = it.bg_color || 'var(--surface-soft)';
            if (isSafeUploadPath(it.video_path)) {
                const v = document.createElement('video');
                v.src = it.video_path;
                v.controls = true;
                v.playsInline = true;
                v.style.width = '100%';
                v.style.borderRadius = '12px';
                card.appendChild(v);
            } else if (isSafeUploadPath(it.image_path)) {
                const img = document.createElement('img');
                img.src = it.image_path;
                img.alt = hl.title;
                img.style.width = '100%';
                img.style.borderRadius = '12px';
                card.appendChild(img);
            }
            if (it.text_content) {
                const p = document.createElement('p');
                p.style.margin = '8px 0 0';
                p.style.color = '#fff';
                p.textContent = it.text_content;
                card.appendChild(p);
            }
            body.appendChild(card);
        });
    }
    modal.classList.remove('hidden');
}

async function openCloseFriendsModal() {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;
    title.textContent = 'Yaqin do\'stlar ro\'yxati';
    body.replaceChildren(createSkeletonRows(3));
    modal.classList.remove('hidden');
    try {
        const res = await apiFetch('features.php?action=close_friends');
        body.textContent = '';
        const mergedMap = new Map();
        (res.close_friends || []).forEach((u) => mergedMap.set(u.id, { ...u, is_close_friend: true }));
        (res.candidates || []).forEach((u) => {
            if (!mergedMap.has(u.id)) mergedMap.set(u.id, u);
        });
        const list = Array.from(mergedMap.values());
        if (list.length === 0) {
            body.appendChild(createEmptyState({
                icon: 'users',
                title: 'Nomzodlar topilmadi',
                subtitle: 'Avval do\'stlaringizga obuna bo\'ling yoki profilidan qo\'shing.',
                compact: true,
            }));
            return;
        }
        list.forEach((u) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const left = document.createElement('div');
            left.className = 'post-author-wrap';
            left.appendChild(createAvatarNode(u.username, u.avatar_path));
            const nm = document.createElement('strong');
            nm.textContent = `@${u.username}`;
            left.appendChild(nm);

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `btn btn-xs ${u.is_close_friend ? 'btn-primary' : 'btn-secondary'}`;
            btn.textContent = u.is_close_friend ? 'Yaqin do\'st ✓' : '+ Qo\'shish';
            btn.onclick = async () => {
                btn.disabled = true;
                try {
                    const tr = await apiFetch('features.php?action=close_friends', {
                        method: 'POST',
                        body: JSON.stringify({ friend_id: u.id }),
                    });
                    u.is_close_friend = Boolean(tr.is_close_friend);
                    btn.className = `btn btn-xs ${u.is_close_friend ? 'btn-primary' : 'btn-secondary'}`;
                    btn.textContent = u.is_close_friend ? 'Yaqin do\'st ✓' : '+ Qo\'shish';
                } catch (err) {
                    showToast(err.message);
                } finally {
                    btn.disabled = false;
                }
            };
            row.append(left, btn);
            body.appendChild(row);
        });
    } catch (err) {
        body.textContent = err.message;
    }
}

async function openFollowRequestsModal() {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;
    title.textContent = 'Obuna so\'rovlari';
    body.textContent = 'Yuklanmoqda...';
    modal.classList.remove('hidden');
    try {
        const res = await apiFetch('follow.php?action=requests');
        body.textContent = '';
        const reqs = Array.isArray(res.requests) ? res.requests : [];
        if (reqs.length === 0) {
            const p = document.createElement('p');
            p.className = 'muted';
            p.textContent = 'Yangi obuna so\'rovlari yo\'q.';
            body.appendChild(p);
            return;
        }
        reqs.forEach((r) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const u = document.createElement('strong');
            u.textContent = `@${r.username}`;
            const btns = document.createElement('div');
            btns.className = 'topbar-actions';

            const acc = document.createElement('button');
            acc.type = 'button';
            acc.className = 'btn btn-primary btn-xs';
            acc.textContent = 'Qabul qilish';
            acc.onclick = async () => {
                await apiFetch('follow.php?action=respond_request', {
                    method: 'POST',
                    body: JSON.stringify({ user_id: r.user_id, accept: true }),
                });
                row.remove();
                showToast('So\'rov qabul qilindi');
                loadProfileData(true);
            };

            const dec = document.createElement('button');
            dec.type = 'button';
            dec.className = 'btn btn-ghost btn-xs';
            dec.textContent = 'Rad etish';
            dec.onclick = async () => {
                await apiFetch('follow.php?action=respond_request', {
                    method: 'POST',
                    body: JSON.stringify({ user_id: r.user_id, accept: false }),
                });
                row.remove();
                showToast('So\'rov rad etildi');
            };

            btns.append(acc, dec);
            row.append(u, btns);
            body.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

async function openAnalyticsModal(days = 30) {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;
    title.textContent = 'Kreator Studiyasi & Tahlil';
    body.replaceChildren(createSkeletonRows(3));
    modal.classList.remove('hidden');
    try {
        const res = await apiFetch(`analytics.php?days=${days}`);
        const a = res.analytics || {};
        body.textContent = '';

        const rangeRow = document.createElement('div');
        rangeRow.style.cssText = 'display:flex;gap:8px;margin-bottom:10px;';
        [7, 30].forEach((d) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = `btn btn-xs ${Number(days) === d ? 'btn-primary' : 'btn-secondary'}`;
            b.textContent = `Oxirgi ${d} kun`;
            b.onclick = () => openAnalyticsModal(d);
            rangeRow.appendChild(b);
        });
        body.appendChild(rangeRow);

        const grid = document.createElement('div');
        grid.className = 'admin-stats-grid';
        const rev = a.revenue || {};
        const metrics = [
            ['Karma', a.karma_points || 0],
            ['Streak', `${a.streak_days || 0} kun`],
            ['Postlar', a.published_count || 0],
            ['Ko\'rishlar', a.total_views || 0],
            ['Layklar', a.total_likes || 0],
            ['Izohlar', a.total_comments || 0],
            ['Repostlar', a.total_reposts || 0],
            ['VIP Muxlis', rev.vip_count || 0],
            ['Jami Daromad', `${Number(rev.total_uzs || 0).toLocaleString('uz-UZ')} so'm`],
        ];
        metrics.forEach(([lbl, val]) => {
            const c = document.createElement('div');
            c.className = 'admin-stat-box';
            const st = document.createElement('strong');
            st.textContent = String(val);
            const sp = document.createElement('span');
            sp.className = 'muted';
            sp.textContent = lbl;
            c.append(st, sp);
            grid.appendChild(c);
        });
        body.appendChild(grid);

        const revTitle = document.createElement('strong');
        revTitle.style.cssText = 'display:block;margin:10px 0 4px;';
        revTitle.textContent = 'Daromadlar taqsimoti:';
        const revInfo = document.createElement('div');
        revInfo.className = 'muted';
        revInfo.style.cssText = 'font-size:0.82rem;margin-bottom:10px;';
        revInfo.textContent = `Donat & Gift: ${Number(rev.donations_uzs || 0).toLocaleString('uz-UZ')} so'm • Pullik postlar: ${Number(rev.paid_posts_uzs || 0).toLocaleString('uz-UZ')} so'm • Market: ${Number(rev.market_uzs || 0).toLocaleString('uz-UZ')} so'm • Tadbirlar: ${Number(rev.events_uzs || 0).toLocaleString('uz-UZ')} so'm`;
        body.append(revTitle, revInfo);

        const series = Array.isArray(a.daily_series) ? a.daily_series : [];
        if (series.length > 0) {
            const chartH = document.createElement('strong');
            chartH.style.cssText = 'display:block;margin:6px 0;';
            chartH.textContent = `Kunlik ko'rishlar va faollik (${days} kun):`;
            const chart = document.createElement('div');
            chart.className = 'studio-chart';
            const maxVal = Math.max(1, ...series.map((s) => Number(s.views || 0) + Number(s.likes || 0) * 5 + Number(s.posts || 0) * 10));
            series.forEach((s, idx) => {
                const col = document.createElement('div');
                col.className = 'studio-bar-col';
                const score = Number(s.views || 0) + Number(s.likes || 0) * 5 + Number(s.posts || 0) * 10;
                col.title = `${s.date}: ${s.views} ko'rish, ${s.likes} layk, ${s.posts} post`;
                const fill = document.createElement('div');
                fill.className = 'studio-bar-fill';
                fill.style.height = `${Math.max(6, Math.round((score / maxVal) * 76))}%`;
                const lbl = document.createElement('span');
                lbl.className = 'studio-bar-lbl';
                const showTick = series.length <= 10 || idx === 0 || idx === series.length - 1 || idx % 6 === 0;
                lbl.textContent = showTick ? (s.label || '') : '\u00A0';
                col.append(fill, lbl);
                chart.appendChild(col);
            });
            body.append(chartH, chart);
        }

        const sups = Array.isArray(a.top_supporters) ? a.top_supporters : [];
        if (sups.length > 0) {
            const sh = document.createElement('strong');
            sh.style.cssText = 'display:block;margin:10px 0 4px;';
            sh.textContent = 'Top muxlislar (Donat & Sovg\'alar):';
            body.appendChild(sh);
            sups.forEach((sup) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const u = document.createElement('strong');
                u.textContent = `@${sup.username}`;
                const amt = document.createElement('span');
                amt.className = 'verified-pill';
                amt.textContent = `${Number(sup.total_uzs || 0).toLocaleString('uz-UZ')} so'm`;
                row.append(u, amt);
                body.appendChild(row);
            });
        }

        const topList = Array.isArray(a.top_posts) ? a.top_posts : [];
        if (topList.length > 0) {
            const h = document.createElement('strong');
            h.style.cssText = 'display:block;margin:10px 0 4px;';
            h.textContent = 'Top postlar:';
            body.appendChild(h);
            topList.forEach((tp) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const txt = document.createElement('span');
                txt.textContent = tp.preview;
                const stat = document.createElement('span');
                stat.className = 'muted';
                stat.style.display = 'inline-flex';
                stat.style.alignItems = 'center';
                stat.style.gap = '6px';
                stat.append(
                    createUiIcon('eye', 'ui-icon-xs'),
                    document.createTextNode(`${tp.views_count}`),
                    createUiIcon('heart', 'ui-icon-xs'),
                    document.createTextNode(`${tp.likes_count}`)
                );
                row.append(txt, stat);
                body.appendChild(row);
            });
        }
    } catch (err) {
        showToast(err.message);
    }
}

async function openSessionsModal() {
    const modal = document.getElementById('profileExtraModal');
    const title = document.getElementById('profileModalTitle');
    const body = document.getElementById('profileModalBody');
    if (!modal || !title || !body) return;
    title.textContent = 'Faol qurilmalarim & Arxiv';
    body.replaceChildren(createSkeletonRows(2));
    modal.classList.remove('hidden');
    try {
        const res = await apiFetch('auth.php?action=sessions');
        body.textContent = '';
        const list = Array.isArray(res.sessions) ? res.sessions : [];

        const toolbar = document.createElement('div');
        toolbar.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;';
        const exportBtn = document.createElement('button');
        exportBtn.type = 'button';
        exportBtn.className = 'btn btn-secondary btn-xs';
        exportBtn.textContent = '📦 Ma\'lumotlarimni yuklash (JSON)';
        exportBtn.onclick = async () => {
            exportBtn.disabled = true;
            try {
                const ex = await apiFetch('auth.php?action=export_data');
                const blob = new Blob([JSON.stringify(ex.export || {}, null, 2)], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = `milo_archive_${ex.export?.profile?.username || 'user'}.json`;
                a.click();
                setTimeout(() => URL.revokeObjectURL(url), 4000);
                showToast('Profil arxivi yuklab olindi');
            } catch (err) {
                showToast(err.message);
            } finally {
                exportBtn.disabled = false;
            }
        };
        toolbar.appendChild(exportBtn);

        if (list.length > 1) {
            const otherBtn = document.createElement('button');
            otherBtn.type = 'button';
            otherBtn.className = 'btn btn-danger btn-xs';
            otherBtn.textContent = 'Boshqa barcha qurilmalardan chiqish';
            otherBtn.onclick = async () => {
                await apiFetch('auth.php?action=revoke_session', {
                    method: 'POST',
                    body: JSON.stringify({ other_only: true }),
                });
                showToast('Boshqa qurilmalar yopildi');
                openSessionsModal();
            };
            toolbar.appendChild(otherBtn);
        }
        body.appendChild(toolbar);

        list.forEach((s) => {
            const row = document.createElement('div');
            row.className = 'admin-row';
            const info = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = s.device_label + (s.is_current ? ' (Joriy)' : '');
            const sub = document.createElement('div');
            sub.className = 'muted';
            sub.style.fontSize = '0.78rem';
            sub.textContent = `${s.ip_address} • ${formatDate(s.last_used_at)}`;
            info.append(name, sub);

            row.appendChild(info);
            if (!s.is_current) {
                const revBtn = document.createElement('button');
                revBtn.type = 'button';
                revBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                revBtn.textContent = 'Chiqarish';
                revBtn.onclick = async () => {
                    await apiFetch('auth.php?action=revoke_session', {
                        method: 'POST',
                        body: JSON.stringify({ session_id: s.id }),
                    });
                    row.remove();
                    showToast('Sessiya yopildi');
                };
                row.appendChild(revBtn);
            }
            body.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

function setupEmailVerification(email) {
    const sendBtn = document.getElementById('sendVerifyBtn');
    const form = document.getElementById('verifyCodeForm');
    const infoText = document.getElementById('verifyEmailText');
    infoText.textContent = `Email (${email || ''}) tasdiqlanmagan`;

    sendBtn.onclick = async () => {
        sendBtn.disabled = true;
        try {
            const res = await apiFetch('auth.php?action=send_verification', {
                method: 'POST',
                body: JSON.stringify({}),
            });
            form.classList.remove('hidden');
            const hint = res.dev_code ? ` (Local kod: ${res.dev_code})` : '';
            showToast(res.message + hint);
        } catch (err) {
            showToast(err.message);
        } finally {
            sendBtn.disabled = false;
        }
    };

    form.onsubmit = async (e) => {
        e.preventDefault();
        const code = document.getElementById('verifyCodeInput').value.trim();
        try {
            const res = await apiFetch('auth.php?action=verify_email', {
                method: 'POST',
                body: JSON.stringify({ code }),
            });
            showToast(res.message);
            await loadProfileData(true);
        } catch (err) {
            showToast(err.message);
        }
    };
}

function showVirtualSmsPopup(phone, code, targetInputId) {
    const existing = document.getElementById('virtualSmsBanner');
    if (existing) existing.remove();

    const box = document.createElement('div');
    box.id = 'virtualSmsBanner';
    box.className = 'card virtual-sms-popup';
    box.setAttribute('role', 'status');

    const head = document.createElement('div');
    head.className = 'virtual-sms-head';
    const title = document.createElement('strong');
    title.style.display = 'inline-flex';
    title.style.alignItems = 'center';
    title.style.gap = '6px';
    title.append(createUiIcon('phone', 'ui-icon-xs'), document.createTextNode(`Virtual SMS — ${localStorage.getItem(APP_NAME_KEY) || 'Milo'}`));
    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-ghost btn-xs icon-btn';
    closeBtn.setAttribute('aria-label', 'Yopish');
    closeBtn.appendChild(createUiIcon('x', 'ui-icon-xs'));
    closeBtn.onclick = () => box.remove();
    head.append(title, closeBtn);

    const body = document.createElement('div');
    body.className = 'virtual-sms-body';
    body.textContent = `${phone} uchun kod: `;
    const codeSpan = document.createElement('strong');
    codeSpan.textContent = code;
    body.appendChild(codeSpan);

    const actions = document.createElement('div');
    actions.className = 'virtual-sms-actions';
    if (targetInputId) {
        const fillBtn = document.createElement('button');
        fillBtn.type = 'button';
        fillBtn.className = 'btn btn-primary btn-xs';
        fillBtn.textContent = 'Kodni qo\'yish';
        fillBtn.onclick = () => {
            const inp = document.getElementById(targetInputId);
            if (inp) {
                inp.value = code;
                inp.focus();
            }
            box.remove();
        };
        actions.appendChild(fillBtn);
    }

    box.append(head, body, actions);
    document.body.appendChild(box);
}

function setupPhoneVerification(existingPhone) {
    const infoEl = document.getElementById('verifyPhoneText');
    const phoneInput = document.getElementById('verifyPhoneInput');
    const sendBtn = document.getElementById('sendPhoneCodeBtn');
    const codeForm = document.getElementById('verifyPhoneCodeForm');
    if (!infoEl || !phoneInput || !sendBtn || !codeForm) return;

    infoEl.textContent = existingPhone
        ? `Telefon (${existingPhone}) tasdiqlanmagan`
        : 'Telefon raqamingizni SMS orqali ulang va tasdiqlang';
    if (existingPhone && !phoneInput.value) phoneInput.value = existingPhone;

    sendBtn.onclick = async () => {
        const phone = phoneInput.value.trim();
        if (!phone) {
            showToast('Telefon raqamini kiriting');
            return;
        }
        sendBtn.disabled = true;
        try {
            const res = await apiFetch('auth.php?action=send_sms_code', {
                method: 'POST',
                body: JSON.stringify({ phone, purpose: 'verify_phone' }),
            });
            codeForm.classList.remove('hidden');
            const hint = res.dev_code ? ` (Virtual SMS: ${res.dev_code})` : '';
            showToast(res.message + hint);
            if (res.dev_code && typeof showVirtualSmsPopup === 'function') {
                showVirtualSmsPopup(res.phone || phone, res.dev_code, 'verifyPhoneCodeInput');
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            sendBtn.disabled = false;
        }
    };

    codeForm.onsubmit = async (e) => {
        e.preventDefault();
        const phone = phoneInput.value.trim();
        const smsCode = document.getElementById('verifyPhoneCodeInput').value.trim();
        try {
            const res = await apiFetch('auth.php?action=verify_phone', {
                method: 'POST',
                body: JSON.stringify({ phone, sms_code: smsCode }),
            });
            showToast(res.message);
            await loadProfileData(true);
        } catch (err) {
            showToast(err.message);
        }
    };
}

async function openFollowList(userId, type) {
    const panel = document.getElementById('followListPanel');
    const title = document.getElementById('followListTitle');
    const body = document.getElementById('followListBody');

    title.textContent = type === 'following' ? 'Obunalar' : 'Obunachilar';
    body.textContent = 'Yuklanmoqda...';
    panel.classList.remove('hidden');

    try {
        const res = await apiFetch(`follow.php?user_id=${userId}&type=${type}`);
        body.textContent = '';

        const users = Array.isArray(res.users) ? res.users : [];
        if (users.length === 0) {
            const p = document.createElement('p');
            p.className = 'muted';
            p.textContent = 'Ro\'yxat bo\'sh.';
            body.appendChild(p);
            return;
        }

        users.forEach((u) => {
            const row = document.createElement('a');
            row.className = 'follow-user-row';
            row.href = `profile.html?username=${encodeURIComponent(u.username)}`;

            const left = document.createElement('div');
            left.className = 'post-author-wrap';
            left.appendChild(createAvatarNode(u.username, u.avatar_path));

            const name = document.createElement('strong');
            name.textContent = `@${u.username}`;
            left.appendChild(name);

            row.appendChild(left);
            body.appendChild(row);
        });
    } catch (err) {
        body.textContent = '';
        showToast(err.message);
    }
}

/* ---------------- Shaxsiy chat (messages.html) ---------------- */

async function initMessagesPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('messages_enabled')) {
        renderDisabledFeaturePage('.chat-layout', 'Shaxsiy xabarlar o\'chirilgan', 'Administrator shaxsiy xabar almashish bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const params = new URLSearchParams(window.location.search);
    const targetUserId = Number(params.get('user_id') || 0);

    const chatLayout = document.querySelector('.chat-layout');
    const convSearchInput = document.getElementById('convSearchInput');
    if (convSearchInput) {
        convSearchInput.addEventListener('input', () => {
            const q = convSearchInput.value.trim().toLowerCase();
            document.querySelectorAll('#conversationsList .conv-item').forEach((item) => {
                const txt = (item.textContent || '').toLowerCase();
                item.classList.toggle('hidden', q !== '' && !txt.includes(q));
            });
        });
    }
    const mobileBackBtn = document.getElementById('chatMobileBackBtn');
    if (mobileBackBtn && chatLayout) {
        mobileBackBtn.addEventListener('click', () => {
            chatLayout.classList.remove('chat-mobile-active');
        });
    }

    await loadConversations();
    if (targetUserId > 0) {
        await openChatThread(targetUserId);
    }

    document.querySelectorAll('#chatFoldersBar [data-folder]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.chatFolder = btn.dataset.folder || 'all';
            document.querySelectorAll('#chatFoldersBar [data-folder]').forEach((b) => {
                b.classList.toggle('active', b === btn);
            });
            loadConversations();
        });
    });

    const archiveToggleBtn = document.getElementById('chatArchiveToggleBtn');
    if (archiveToggleBtn) {
        archiveToggleBtn.onclick = async () => {
            if (!state.activeChatUserId) return;
            const nextArch = !state.chatPartnerArchived;
            try {
                const ar = await apiFetch('messages.php?action=archive', {
                    method: 'POST',
                    body: JSON.stringify({ partner_id: state.activeChatUserId, is_archived: nextArch }),
                });
                state.chatPartnerArchived = Boolean(ar.is_archived);
                archiveToggleBtn.textContent = state.chatPartnerArchived ? 'Arxivdan chiqarish' : 'Arxiv';
                showToast(state.chatPartnerArchived ? 'Suhbat arxivlandi' : 'Arxivdan chiqarildi');
                await loadConversations();
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const unpinChatBtn = document.getElementById('chatUnpinBtn');
    if (unpinChatBtn) {
        unpinChatBtn.onclick = async () => {
            const bar = document.getElementById('chatPinnedBar');
            const pinId = Number(bar?.dataset.pinId || 0);
            if (!pinId) return;
            try {
                await apiFetch('messages.php?action=pin', {
                    method: 'POST',
                    body: JSON.stringify({ message_id: pinId }),
                });
                bar.classList.add('hidden');
                showToast('Qadalgan xabar olindi');
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const chatForm = document.getElementById('chatForm');
    const chatInput = document.getElementById('chatInput');
    const chatImgInput = document.getElementById('chatImageInput');
    const chatDocInput = document.getElementById('chatDocInput');
    const chatVideoNoteBtn = document.getElementById('chatVideoNoteBtn');
    const chatRecordBtn = document.getElementById('chatRecordBtn');
    const cancelReplyBtn = document.getElementById('cancelChatReplyBtn');
    if (cancelReplyBtn) {
        cancelReplyBtn.onclick = () => clearChatReply();
    }

    if (chatDocInput) {
        chatDocInput.addEventListener('change', async () => {
            const f = chatDocInput.files[0];
            if (!f || !state.activeChatUserId) return;
            if (f.size > MAX_DOC_BYTES) {
                showToast('Fayl hajmi max 10 MB bo\'lishi kerak');
                chatDocInput.value = '';
                return;
            }
            const fd = new FormData();
            fd.append('receiver_id', String(state.activeChatUserId));
            fd.append('document', f);
            try {
                showToast('Hujjat yuborilmoqda...');
                const res = await apiFetch('messages.php', { method: 'POST', body: fd });
                chatDocInput.value = '';
                appendMessageBubble(res.message);
                state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
                await loadConversations();
            } catch (err) {
                showToast(err.message);
                chatDocInput.value = '';
            }
        });
    }

    // Dumaloq Video Xabar (Video Note)
    const vnModal = document.getElementById('videoNoteModal');
    const vnPreview = document.getElementById('videoNotePreviewEl');
    const vnTimer = document.getElementById('videoNoteTimerText');
    const vnToggleBtn = document.getElementById('videoNoteToggleBtn');
    const vnSendBtn = document.getElementById('videoNoteSendBtn');
    const vnCloseBtn = document.getElementById('closeVideoNoteBtn');
    if (chatVideoNoteBtn && vnModal && vnPreview && vnToggleBtn && vnSendBtn) {
        let vnStream = null;
        let vnRec = null;
        let vnChunks = [];
        let vnBlob = null;
        let vnTick = null;
        let vnSec = 0;

        const stopVnStream = () => {
            clearInterval(vnTick);
            if (vnRec && vnRec.state === 'recording') {
                try { vnRec.stop(); } catch {}
            }
            if (vnStream) {
                vnStream.getTracks().forEach((t) => t.stop());
                vnStream = null;
            }
            vnPreview.srcObject = null;
        };

        const closeVnModal = () => {
            stopVnStream();
            vnModal.classList.add('hidden');
            vnBlob = null;
            vnSendBtn.classList.add('hidden');
            vnToggleBtn.textContent = 'Yozishni boshlash';
        };

        if (vnCloseBtn) vnCloseBtn.onclick = closeVnModal;
        vnModal.addEventListener('click', (e) => {
            if (e.target === vnModal) closeVnModal();
        });

        chatVideoNoteBtn.onclick = async () => {
            if (!state.activeChatUserId) return;
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                showToast('Brauzer video xabarni qo\'llamaydi');
                return;
            }
            vnBlob = null;
            vnSec = 0;
            vnSendBtn.classList.add('hidden');
            vnToggleBtn.textContent = 'Yozishni boshlash';
            vnTimer.textContent = 'Kamera tayyor • 30 soniyagacha';
            vnModal.classList.remove('hidden');
            try {
                vnStream = await navigator.mediaDevices.getUserMedia({ video: { width: 480, height: 480, facingMode: 'user' }, audio: true });
                vnPreview.srcObject = vnStream;
            } catch (err) {
                vnTimer.textContent = `Kamera/mikrofon topilmadi: ${err.message}`;
            }
        };

        vnToggleBtn.onclick = () => {
            if (!vnStream) {
                showToast('Kamera faol emas');
                return;
            }
            if (vnRec && vnRec.state === 'recording') {
                vnRec.stop();
                return;
            }
            vnChunks = [];
            vnBlob = null;
            vnSec = 0;
            vnSendBtn.classList.add('hidden');
            vnRec = new MediaRecorder(vnStream);
            vnRec.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) vnChunks.push(ev.data);
            };
            vnRec.onstop = () => {
                clearInterval(vnTick);
                vnToggleBtn.textContent = 'Qayta yozish';
                vnBlob = new Blob(vnChunks, { type: vnRec.mimeType || 'video/webm' });
                if (vnBlob.size > 0) {
                    vnSendBtn.classList.remove('hidden');
                    vnTimer.textContent = `Tayyor (${vnSec} soniya)`;
                }
            };
            vnRec.start();
            vnToggleBtn.textContent = 'To\'xtatish';
            vnTimer.textContent = 'Yozilmoqda: 0s / 30s';
            vnTick = setInterval(() => {
                vnSec += 1;
                vnTimer.textContent = `Yozilmoqda: ${vnSec}s / 30s`;
                if (vnSec >= 30 && vnRec && vnRec.state === 'recording') {
                    vnRec.stop();
                }
            }, 1000);
        };

        vnSendBtn.onclick = async () => {
            if (!vnBlob || !state.activeChatUserId) return;
            if (vnBlob.size > MAX_VIDEO_BYTES) {
                showToast('Video hajmi juda katta');
                return;
            }
            vnSendBtn.disabled = true;
            const fd = new FormData();
            fd.append('receiver_id', String(state.activeChatUserId));
            fd.append('video_note', vnBlob, 'video_note.webm');
            if (state.chatViewOnce) fd.append('is_view_once', '1');
            try {
                const res = await apiFetch('messages.php', { method: 'POST', body: fd });
                appendMessageBubble(res.message);
                state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
                closeVnModal();
                await loadConversations();
            } catch (err) {
                showToast(err.message);
            } finally {
                vnSendBtn.disabled = false;
            }
        };
    }

    let lastTypingSentAt = 0;
    chatInput.addEventListener('input', () => {
        if (!state.activeChatUserId) return;
        const now = Date.now();
        if (now - lastTypingSentAt < 2500) return;
        lastTypingSentAt = now;
        apiFetch('messages.php?action=typing', {
            method: 'POST',
            body: JSON.stringify({ receiver_id: state.activeChatUserId }),
        }).catch(() => {});
    });

    if (chatRecordBtn) {
        let recorder = null;
        let chunks = [];
        let micStream = null;
        chatRecordBtn.addEventListener('click', async () => {
            if (!state.activeChatUserId) return;
            if (recorder && recorder.state === 'recording') {
                recorder.stop();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                showToast('Brauzer ovoz yozishni qo\'llamaydi');
                return;
            }
            try {
                micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
                chunks = [];
                recorder = new MediaRecorder(micStream);
                recorder.ondataavailable = (ev) => {
                    if (ev.data && ev.data.size > 0) chunks.push(ev.data);
                };
                recorder.onstop = async () => {
                    chatRecordBtn.classList.remove('recording-active');
                    chatRecordBtn.replaceChildren(createUiIcon('mic', 'ui-icon-sm'));
                    if (micStream) {
                        micStream.getTracks().forEach((t) => t.stop());
                        micStream = null;
                    }
                    const blob = new Blob(chunks, { type: recorder.mimeType || 'audio/webm' });
                    if (blob.size <= 0 || blob.size > MAX_AUDIO_BYTES) {
                        showToast('Ovozli xabar hajmi noto\'g\'ri (max 5 MB)');
                        return;
                    }
                    const fd = new FormData();
                    fd.append('receiver_id', String(state.activeChatUserId));
                    fd.append('audio', blob, 'voice.webm');
                    try {
                        const res = await apiFetch('messages.php', { method: 'POST', body: fd });
                        appendMessageBubble(res.message);
                        state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
                        await loadConversations();
                    } catch (err) {
                        showToast(err.message);
                    }
                };
                recorder.start();
                chatRecordBtn.classList.add('recording-active');
                chatRecordBtn.textContent = '⏹';
            } catch (err) {
                showToast(`Mikrofon xatosi: ${err.message}`);
            }
        });
    }

    const viewOnceBtn = document.getElementById('chatViewOnceBtn');
    const gameBtn = document.getElementById('chatGameBtn');
    state.chatViewOnce = false;
    if (viewOnceBtn) {
        viewOnceBtn.onclick = () => {
            state.chatViewOnce = !state.chatViewOnce;
            viewOnceBtn.classList.toggle('btn-primary', state.chatViewOnce);
            viewOnceBtn.setAttribute('aria-pressed', String(state.chatViewOnce));
            showToast(state.chatViewOnce ? '👁 Bir martalik media rejimi yoqildi (keyingi rasm/video)' : '👁 Oddiy rejim');
        };
    }
    if (gameBtn) {
        gameBtn.onclick = async () => {
            if (!state.activeChatUserId) return;
            const pick = await window.miloModal.prompt({
                title: 'Chatda Mini-O\'yin boshlash',
                message: 'O\'yin kodini yozing: `xo` (X-O) yoki `rock` / `paper` / `scissors` (Tosh-Qaychi-Qog\'oz):',
                defaultValue: 'xo',
                confirmLabel: 'Yuborish',
            });
            if (!pick) return;
            const norm = pick.trim().toLowerCase();
            const isRps = ['rock', 'paper', 'scissors', 'rps'].includes(norm);
            try {
                const res = await apiFetch('messages.php?action=game_start', {
                    method: 'POST',
                    body: JSON.stringify({
                        receiver_id: state.activeChatUserId,
                        game_type: isRps ? 'rps' : 'xo',
                        move: ['rock', 'paper', 'scissors'].includes(norm) ? norm : 'rock',
                    }),
                });
                appendMessageBubble(res.message);
                state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
                await loadConversations();
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const ttlSelect = document.getElementById('chatTtlSelect');
    const stickerHost = document.getElementById('chatStickerHost');
    const stickerBtn = document.getElementById('chatStickerBtn');
    if (stickerHost && stickerBtn && typeof createStickerPopover === 'function') {
        const pop = createStickerPopover(async (st) => {
            if (!state.activeChatUserId) return;
            const fd = new FormData();
            fd.append('receiver_id', String(state.activeChatUserId));
            fd.append('content', '');
            fd.append('sticker_code', st.code);
            if (ttlSelect && Number(ttlSelect.value) > 0) {
                fd.append('ttl_seconds', ttlSelect.value);
            }
            try {
                const res = await apiFetch('messages.php', { method: 'POST', body: fd });
                appendMessageBubble(res.message);
                state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
                await loadConversations();
            } catch (err) {
                showToast(err.message);
            }
        });
        stickerHost.appendChild(pop);
        stickerBtn.onclick = () => pop.classList.toggle('hidden');
    }

    chatForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!state.activeChatUserId) return;

        const text = chatInput.value.trim();
        const file = chatImgInput.files[0] || null;
        if (!text && !file) return;

        const fd = new FormData();
        fd.append('receiver_id', String(state.activeChatUserId));
        fd.append('content', text);
        if (ttlSelect && Number(ttlSelect.value) > 0) {
            fd.append('ttl_seconds', ttlSelect.value);
        }
        if (state.replyToMessage && state.replyToMessage.id) {
            fd.append('reply_to_id', String(state.replyToMessage.id));
        }
        if (file) {
            fd.append('image', file);
            if (state.chatViewOnce) fd.append('is_view_once', '1');
        }

        try {
            const res = await apiFetch('messages.php', { method: 'POST', body: fd });
            chatInput.value = '';
            chatImgInput.value = '';
            if (file && state.chatViewOnce && viewOnceBtn) {
                state.chatViewOnce = false;
                viewOnceBtn.classList.remove('btn-primary');
                viewOnceBtn.setAttribute('aria-pressed', 'false');
            }
            clearChatReply();
            appendMessageBubble(res.message);
            state.lastMessageId = Math.max(state.lastMessageId, res.message.id);
            await loadConversations();
        } catch (err) {
            showToast(err.message);
        }
    });

    clearInterval(state.dmPollTimer);
    state.dmPollTimer = setInterval(async () => {
        if (state.activeChatUserId > 0) {
            await pollNewMessages(state.activeChatUserId);
        }
        await loadConversations();
    }, 4000);
}

async function loadConversations() {
    const list = document.getElementById('conversationsList');
    if (!list) return;

    try {
        const res = await apiFetch(`messages.php?folder=${encodeURIComponent(state.chatFolder || 'all')}`);
        list.textContent = '';

        const convs = Array.isArray(res.conversations) ? res.conversations : [];
        if (convs.length === 0) {
            list.appendChild(createEmptyState({
                icon: 'comment',
                title: 'Suhbatlar yo\'q',
                subtitle: 'Yuqoridagi qidiruv orqali do\'stingizni topib yozing.',
                compact: true,
            }));
            return;
        }

        convs.forEach((c) => {
            const item = document.createElement('div');
            item.className = `conv-item${c.partner_id === state.activeChatUserId ? ' active' : ''}`;
            item.appendChild(createAvatarNode(c.partner_username, c.partner_avatar));

            const meta = document.createElement('div');
            meta.className = 'conv-meta';

            const top = document.createElement('div');
            top.className = 'conv-name-row';

            const nameWrap = document.createElement('strong');
            if (c.partner_online) {
                const dot = document.createElement('span');
                dot.className = 'online-dot';
                nameWrap.appendChild(dot);
            }
            nameWrap.appendChild(document.createTextNode(`@${c.partner_username}`));
            if (c.is_muted) {
                const mTag = document.createElement('span');
                mTag.className = 'mute-badge';
                mTag.title = 'Ovozsiz suhbat';
                mTag.textContent = '🔇';
                nameWrap.appendChild(mTag);
            }
            top.appendChild(nameWrap);

            if (c.unread_count > 0) {
                const cnt = document.createElement('span');
                cnt.className = 'verified-pill';
                cnt.textContent = String(c.unread_count);
                top.appendChild(cnt);
            }

            const prev = document.createElement('div');
            prev.className = 'conv-preview';
            prev.textContent = c.last_message;

            meta.append(top, prev);
            item.appendChild(meta);
            item.addEventListener('click', () => openChatThread(c.partner_id));
            list.appendChild(item);
        });
    } catch (err) {
        showToast(err.message);
    }
}

function renderPartnerChatStatus(partner) {
    const statusEl = document.getElementById('chatPartnerStatus');
    if (!statusEl || !partner) return;
    statusEl.textContent = '';
    if (partner.is_typing) {
        statusEl.textContent = 'Yozmoqda...';
    } else if (partner.is_online) {
        const dot = document.createElement('span');
        dot.className = 'online-dot';
        statusEl.appendChild(dot);
        statusEl.appendChild(document.createTextNode('Onlayn'));
    } else if (partner.last_seen_at) {
        statusEl.textContent = `Oxirgi marta: ${formatDate(partner.last_seen_at)}`;
    }
}

async function openChatThread(partnerId) {
    const meRef = state.me || getSavedUser();
    if (meRef && Number(partnerId) === Number(meRef.id)) {
        state.activeChatUserId = 0;
        if (window.location.search.includes('user_id=')) {
            window.history.replaceState({}, '', 'messages.html');
        }
        showToast("O'zingiz bilan chat ochib bo'lmaydi");
        return;
    }

    state.activeChatUserId = partnerId;
    state.lastMessageId = 0;

    const container = document.getElementById('chatMessages');
    const partnerTitle = document.getElementById('chatPartnerName');
    const form = document.getElementById('chatForm');
    container.textContent = '';

    try {
        const res = await apiFetch(`messages.php?user_id=${partnerId}&after_id=0`);
        const chatLayoutEl = document.querySelector('.chat-layout');
        if (chatLayoutEl) chatLayoutEl.classList.add('chat-mobile-active');
        partnerTitle.textContent = `@${res.partner.username}`;
        state.activeChatPartnerName = res.partner.username;
        clearChatReply();
        renderPartnerChatStatus(res.partner);
        startSseStream(partnerId);
        form.classList.remove('hidden');

        const callActions = document.getElementById('chatCallActions');
        const audioBtn = document.getElementById('chatAudioCallBtn');
        const videoBtn = document.getElementById('chatVideoCallBtn');
        const muteBtn = document.getElementById('chatMuteToggleBtn');
        const transferBtn = document.getElementById('chatTransferBtn');
        if (callActions && audioBtn && videoBtn) {
            callActions.classList.remove('hidden');
            const callsOn = isFeatureOn('calls_enabled');
            audioBtn.classList.toggle('hidden', !callsOn);
            videoBtn.classList.toggle('hidden', !callsOn);
            audioBtn.href = `call.html?user_id=${partnerId}&type=audio&role=caller&peer=${encodeURIComponent(res.partner.username)}`;
            videoBtn.href = `call.html?user_id=${partnerId}&type=video&role=caller&peer=${encodeURIComponent(res.partner.username)}`;
        }
        if (transferBtn) {
            transferBtn.classList.toggle('hidden', !isFeatureOn('donations_enabled'));
            transferBtn.onclick = () => {
                if (typeof window.openP2PTransferModal === 'function') {
                    window.openP2PTransferModal(res.partner.username, async () => {
                        await pollNewMessages(partnerId);
                        await loadConversations();
                    });
                }
            };
        }
        if (muteBtn) {
            state.chatPartnerMuted = Boolean(res.partner.is_muted);
            muteBtn.textContent = state.chatPartnerMuted ? '🔇 Ovozsiz' : '🔔';
            muteBtn.onclick = async () => {
                try {
                    const mr = await apiFetch('messages.php?action=mute', {
                        method: 'POST',
                        body: JSON.stringify({ partner_id: partnerId }),
                    });
                    state.chatPartnerMuted = Boolean(mr.is_muted);
                    muteBtn.textContent = state.chatPartnerMuted ? '🔇 Ovozsiz' : '🔔';
                    showToast(mr.message);
                    await loadConversations();
                } catch (err) {
                    showToast(err.message);
                }
            };
        }

        const msgs = Array.isArray(res.messages) ? res.messages : [];
        const pinBar = document.getElementById('chatPinnedBar');
        const pinTxt = document.getElementById('chatPinnedText');
        if (pinBar && pinTxt) {
            if (res.pinned_message && res.pinned_message.id) {
                pinBar.dataset.pinId = String(res.pinned_message.id);
                pinTxt.textContent = `Qadalgan (@${res.pinned_message.sender_username}): ${res.pinned_message.preview}`;
                pinBar.classList.remove('hidden');
            } else {
                pinBar.classList.add('hidden');
                pinBar.dataset.pinId = '0';
            }
        }
        const archBtn = document.getElementById('chatArchiveToggleBtn');
        if (archBtn) {
            state.chatPartnerArchived = state.chatFolder === 'archived';
            archBtn.textContent = state.chatPartnerArchived ? 'Arxivdan chiqarish' : 'Arxiv';
        }
        if (msgs.length === 0) {
            container.appendChild(createEmptyState({
                icon: 'mail',
                title: 'Birinchi xabarni yozing',
                subtitle: 'Ushbu suhbat hozircha bo\'sh.',
                compact: true,
            }));
        } else {
            msgs.forEach((m) => {
                appendMessageBubble(m);
                state.lastMessageId = Math.max(state.lastMessageId, m.id);
            });
        }
        await loadConversations();
    } catch (err) {
        state.activeChatUserId = 0;
        showToast(err.message);
    }
}

async function pollNewMessages(partnerId) {
    const meRef = state.me || getSavedUser();
    if (!partnerId || (meRef && Number(partnerId) === Number(meRef.id))) {
        state.activeChatUserId = 0;
        return;
    }
    try {
        const res = await apiFetch(`messages.php?user_id=${partnerId}&after_id=${state.lastMessageId}`);
        if (res.partner) {
            renderPartnerChatStatus(res.partner);
        }
        const updates = Array.isArray(res.updated_messages) ? res.updated_messages : [];
        updates.forEach((um) => syncUpdatedMessageBubble(um));

        const msgs = Array.isArray(res.messages) ? res.messages : [];
        msgs.forEach((m) => {
            appendMessageBubble(m);
            state.lastMessageId = Math.max(state.lastMessageId, m.id);
        });
    } catch {
        // Jim o'tkazish
    }
}

function setChatReply(msg) {
    state.replyToMessage = msg;
    const banner = document.getElementById('chatReplyBanner');
    const txt = document.getElementById('chatReplyText');
    if (banner && txt) {
        const who = msg.is_mine ? 'Siz' : `@${state.activeChatPartnerName || 'user'}`;
        txt.textContent = `↩ ${who}: ${(msg.content || '[Media]').slice(0, 70)}`;
        banner.classList.remove('hidden');
    }
    const input = document.getElementById('chatInput');
    if (input) input.focus();
}

function clearChatReply() {
    state.replyToMessage = null;
    const banner = document.getElementById('chatReplyBanner');
    if (banner) banner.classList.add('hidden');
}

function syncUpdatedMessageBubble(msg) {
    const existing = document.querySelector(`.msg-bubble[data-msg-id="${msg.id}"]`);
    if (existing) {
        populateBubbleDOM(existing, msg);
    }
}

function appendMessageBubble(msg) {
    const container = document.getElementById('chatMessages');
    if (!container) return;

    const empty = container.querySelector('.status-box');
    if (empty) empty.remove();

    if (container.querySelector(`.msg-bubble[data-msg-id="${msg.id}"]`)) {
        syncUpdatedMessageBubble(msg);
        return;
    }

    const bubble = document.createElement('div');
    bubble.dataset.msgId = String(msg.id);
    populateBubbleDOM(bubble, msg);

    container.appendChild(bubble);
    container.scrollTop = container.scrollHeight;
}

function populateBubbleDOM(bubble, msg) {
    bubble.textContent = '';
    const hasVideoNote = !msg.is_deleted && isSafeUploadPath(msg.video_note_path);
    const isStandaloneVideoNote = hasVideoNote
        && !msg.content
        && !isSafeUploadPath(msg.image_path)
        && !isSafeUploadPath(msg.audio_path)
        && !isSafeUploadPath(msg.file_path)
        && !msg.sticker;
    bubble.className = `msg-bubble${msg.is_mine ? ' mine' : ''}${isStandaloneVideoNote ? ' msg-bubble-video-note' : ''}`;

    if (msg.is_deleted) {
        const del = document.createElement('div');
        del.className = 'msg-deleted';
        del.textContent = 'Xabar o\'chirildi';
        const meta = document.createElement('span');
        meta.className = 'msg-meta';
        meta.textContent = formatDate(msg.created_at);
        bubble.append(del, meta);
        return;
    }

    if (msg.forwarded_from) {
        const fwd = document.createElement('div');
        fwd.className = 'msg-forward-tag';
        fwd.append(createUiIcon('forward', 'ui-icon-xs'), document.createTextNode(`@${msg.forwarded_from} dan uzatilgan`));
        bubble.appendChild(fwd);
    }

    if (msg.reply_to) {
        const q = document.createElement('div');
        q.className = 'chat-reply-quote';
        q.textContent = `@${msg.reply_to.username}: ${msg.reply_to.content}`;
        bubble.appendChild(q);
    }

    if (msg.is_view_once) {
        if (msg.is_viewed) {
            const voDone = document.createElement('div');
            voDone.className = 'muted';
            voDone.style.fontSize = '0.82rem';
            voDone.textContent = '👁 Bir martalik media ko\'rildi va yopildi';
            bubble.appendChild(voDone);
        } else if (msg.is_mine) {
            const voMine = document.createElement('div');
            voMine.className = 'muted';
            voMine.style.fontSize = '0.82rem';
            voMine.textContent = '👁 1 marta ko\'riladigan media yuborildi';
            bubble.appendChild(voMine);
        } else {
            const voBtn = document.createElement('button');
            voBtn.type = 'button';
            voBtn.className = 'view-once-pill';
            voBtn.textContent = '👁 1 marta ko\'rish — Ochish';
            voBtn.onclick = async () => {
                voBtn.disabled = true;
                try {
                    const r = await apiFetch('messages.php?action=view_once', {
                        method: 'POST',
                        body: JSON.stringify({ message_id: msg.id }),
                    });
                    msg.is_viewed = true;
                    const wrap = document.createElement('div');
                    wrap.className = 'modal-backdrop';
                    const box = document.createElement('div');
                    box.className = 'card modal-box';
                    box.style.maxWidth = '420px';
                    const hd = document.createElement('div');
                    hd.className = 'dropdown-header';
                    const ttl = document.createElement('strong');
                    ttl.textContent = '👁 Bir martalik media';
                    const xBtn = document.createElement('button');
                    xBtn.type = 'button';
                    xBtn.className = 'btn btn-ghost btn-xs';
                    xBtn.textContent = 'Yopish';
                    xBtn.onclick = () => wrap.remove();
                    hd.append(ttl, xBtn);
                    box.appendChild(hd);
                    if (isSafeUploadPath(r.image_path)) {
                        const im = document.createElement('img');
                        im.src = r.image_path;
                        im.style.cssText = 'width:100%;border-radius:12px;margin-top:10px;';
                        box.appendChild(im);
                    } else if (isSafeUploadPath(r.video_note_path)) {
                        const vid = document.createElement('video');
                        vid.src = r.video_note_path;
                        vid.controls = true;
                        vid.autoplay = true;
                        vid.playsInline = true;
                        vid.style.cssText = 'width:100%;border-radius:12px;margin-top:10px;';
                        box.appendChild(vid);
                    }
                    wrap.appendChild(box);
                    document.body.appendChild(wrap);
                    populateBubbleDOM(bubble, msg);
                } catch (err) {
                    showToast(err.message);
                    voBtn.disabled = false;
                }
            };
            bubble.appendChild(voBtn);
        }
    }

    if (!msg.is_view_once && isSafeUploadPath(msg.video_note_path)) {
        const vWrap = document.createElement('div');
        vWrap.className = 'msg-video-note-wrap';
        const v = document.createElement('video');
        v.className = 'msg-video-note';
        v.src = msg.video_note_path;
        v.playsInline = true;
        v.loop = true;
        v.muted = true;
        const badge = document.createElement('span');
        badge.className = 'msg-video-note-badge';
        badge.textContent = 'Video doira ▶';
        vWrap.onclick = () => {
            if (v.paused) {
                v.muted = false;
                v.play().catch(() => { v.muted = true; v.play().catch(() => {}); });
                badge.textContent = '⏸';
            } else {
                v.pause();
                badge.textContent = '▶';
            }
        };
        vWrap.append(v, badge);
        bubble.appendChild(vWrap);
    }

    if (isSafeUploadPath(msg.file_path)) {
        bubble.appendChild(buildDocAttachmentEl(msg.file_path, msg.file_name, msg.file_size));
    }

    if (msg.message_type === 'transfer' && msg.game_data) {
        const td = msg.game_data;
        const card = document.createElement('div');
        card.className = 'msg-transfer-card';
        const lbl = document.createElement('div');
        lbl.className = 'msg-transfer-badge';
        lbl.textContent = '💸 P2P O\'tkazma';
        const amt = document.createElement('strong');
        amt.className = 'msg-transfer-amount';
        amt.textContent = td.currency === 'coins'
            ? `${Number(td.amount || 0)} 🪙`
            : `${Number(td.amount || 0).toLocaleString('uz-UZ')} so'm`;
        card.append(lbl, amt);
        if (td.note) {
            const nt = document.createElement('div');
            nt.className = 'muted';
            nt.style.fontSize = '0.8rem';
            nt.textContent = td.note;
            card.appendChild(nt);
        }
        bubble.appendChild(card);
    } else if (msg.content) {
        const p = document.createElement('div');
        p.textContent = msg.content;
        bubble.appendChild(p);
    }

    if (msg.message_type === 'game' && msg.game_data) {
        const gd = msg.game_data;
        const gWrap = document.createElement('div');
        gWrap.style.marginTop = '6px';
        if (gd.type === 'xo') {
            const stText = document.createElement('div');
            stText.style.cssText = 'font-size:0.78rem;opacity:0.9;margin-bottom:4px;';
            if (gd.status === 'finished') {
                stText.textContent = gd.draw ? '🤝 Durrang!' : (Number(gd.winner_id) === Number(getSavedUser()?.id) ? '🏆 Siz yutdingiz!' : '❌ Raqib yutdi');
            } else {
                stText.textContent = Number(gd.turn_id) === Number(getSavedUser()?.id) ? '🎯 Sizning navbatingiz!' : '⏳ Raqib navbati...';
            }
            const brd = document.createElement('div');
            brd.className = 'xo-board';
            const cells = Array.isArray(gd.board) ? gd.board : Array(9).fill(null);
            cells.forEach((val, idx) => {
                const cb = document.createElement('button');
                cb.type = 'button';
                cb.className = 'xo-cell';
                cb.textContent = val || '';
                cb.disabled = Boolean(val) || gd.status === 'finished' || Number(gd.turn_id) !== Number(getSavedUser()?.id);
                cb.onclick = async () => {
                    cb.disabled = true;
                    try {
                        const r = await apiFetch('messages.php?action=game_move', {
                            method: 'POST',
                            body: JSON.stringify({ message_id: msg.id, cell: idx }),
                        });
                        msg.game_data = r.game_data;
                        populateBubbleDOM(bubble, msg);
                    } catch (err) {
                        showToast(err.message);
                    }
                };
                brd.appendChild(cb);
            });
            gWrap.append(stText, brd);
        } else if (gd.type === 'rps') {
            const mvLbl = { rock: '✊ Tosh', paper: '✋ Qog\'oz', scissors: '✌ Qaychi', hidden: '🔒 Yashirin' };
            if (gd.status === 'finished') {
                const resLbl = gd.draw ? '🤝 Durrang!' : (Number(gd.winner_id) === Number(getSavedUser()?.id) ? '🏆 Siz yutdingiz!' : '❌ Raqib yutdi');
                const tx = document.createElement('div');
                tx.style.fontSize = '0.82rem';
                tx.textContent = `${mvLbl[gd.p1_move] || gd.p1_move} vs ${mvLbl[gd.p2_move] || gd.p2_move} • ${resLbl}`;
                gWrap.appendChild(tx);
            } else if (Number(gd.p2) === Number(getSavedUser()?.id)) {
                const row = document.createElement('div');
                row.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;';
                [['rock', '✊ Tosh'], ['scissors', '✌ Qaychi'], ['paper', '✋ Qog\'oz']].forEach(([mv, lbl]) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'btn btn-secondary btn-xs';
                    b.textContent = lbl;
                    b.onclick = async () => {
                        try {
                            const r = await apiFetch('messages.php?action=game_move', {
                                method: 'POST',
                                body: JSON.stringify({ message_id: msg.id, move: mv }),
                            });
                            msg.game_data = r.game_data;
                            populateBubbleDOM(bubble, msg);
                        } catch (err) {
                            showToast(err.message);
                        }
                    };
                    row.appendChild(b);
                });
                gWrap.appendChild(row);
            } else {
                const wait = document.createElement('div');
                wait.className = 'muted';
                wait.style.fontSize = '0.78rem';
                wait.textContent = `Tanlovingiz: ${mvLbl[gd.p1_move] || ''} • Raqib javobi kutilmoqda...`;
                gWrap.appendChild(wait);
            }
        }
        bubble.appendChild(gWrap);
    }

    if (msg.sticker && typeof createStickerNode === 'function') {
        const sn = createStickerNode(msg.sticker);
        if (sn) bubble.appendChild(sn);
    }

    if (msg.expires_at) {
        const expTag = document.createElement('div');
        expTag.style.fontSize = '0.7rem';
        expTag.style.opacity = '0.85';
        expTag.textContent = `⏱ ${formatDate(msg.expires_at)} gacha`;
        bubble.appendChild(expTag);
    }

    if (!msg.is_view_once && isSafeUploadPath(msg.image_path)) {
        const img = document.createElement('img');
        img.className = 'msg-image';
        img.src = msg.image_path;
        img.alt = 'Xabar rasmi';
        bubble.appendChild(img);
    }

    if (isSafeUploadPath(msg.audio_path)) {
        const audio = document.createElement('audio');
        audio.className = 'chat-audio';
        audio.controls = true;
        audio.src = msg.audio_path;
        audio.dataset.audioTitle = `🎙 @${state.activeChatPartnerName || 'Suhbat'} ovozli xabari`;
        bubble.appendChild(audio);
    }

    const reactStrip = document.createElement('div');
    reactStrip.className = 'msg-reactions';

    const drawReactions = (list) => {
        reactStrip.textContent = '';
        const counts = {};
        (Array.isArray(list) ? list : []).forEach((em) => {
            counts[em] = (counts[em] || 0) + 1;
        });
        MSG_EMOJIS.forEach((em) => {
            const c = counts[em] || 0;
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'msg-react-btn';
            btn.textContent = c > 0 ? `${em} ${c}` : em;
            btn.onclick = async () => {
                try {
                    const r = await apiFetch('messages.php?action=react', {
                        method: 'POST',
                        body: JSON.stringify({ message_id: msg.id, emoji: em }),
                    });
                    drawReactions(r.reactions || []);
                } catch (err) {
                    showToast(err.message);
                }
            };
            reactStrip.appendChild(btn);
        });
    };
    drawReactions(msg.reactions || []);
    bubble.appendChild(reactStrip);

    const actionsRow = document.createElement('div');
    actionsRow.className = 'msg-actions-row';

    const repBtn = document.createElement('button');
    repBtn.type = 'button';
    repBtn.className = 'msg-react-btn';
    repBtn.appendChild(createUiIcon('reply', 'ui-icon-xs'));
    repBtn.title = 'Javob';
    repBtn.onclick = () => setChatReply(msg);
    actionsRow.appendChild(repBtn);

    const pinMsgBtn = document.createElement('button');
    pinMsgBtn.type = 'button';
    pinMsgBtn.className = 'msg-react-btn';
    pinMsgBtn.appendChild(createUiIcon('pin', 'ui-icon-xs'));
    pinMsgBtn.title = msg.is_pinned ? 'Qadashdan olish' : 'Suhbatga qadash';
    pinMsgBtn.onclick = async () => {
        try {
            const pr = await apiFetch('messages.php?action=pin', {
                method: 'POST',
                body: JSON.stringify({ message_id: msg.id }),
            });
            msg.is_pinned = Boolean(pr.is_pinned);
            showToast(msg.is_pinned ? 'Xabar chat tepasiga qadaldi' : 'Qadalgan xabar olindi');
            if (state.activeChatUserId) await openChatThread(state.activeChatUserId);
        } catch (err) {
            showToast(err.message);
        }
    };
    actionsRow.appendChild(pinMsgBtn);

    const fwdBtn = document.createElement('button');
    fwdBtn.type = 'button';
    fwdBtn.className = 'msg-react-btn';
    fwdBtn.appendChild(createUiIcon('forward', 'ui-icon-xs'));
    fwdBtn.title = 'Boshqa suhbatga uzatish';
    fwdBtn.onclick = async () => {
        const uname = await window.miloModal.prompt({
            title: 'Xabarni uzatish (Forward)',
            message: 'Kimga yubormoqchisiz? Foydalanuvchi @username kiriting:',
            placeholder: 'masalan: test_user',
            required: true,
            confirmLabel: 'Uzatish',
        });
        if (!uname || !uname.trim()) return;
        const cleanU = uname.trim().replace(/^@/, '');
        try {
            const sr = await apiFetch(`search.php?q=${encodeURIComponent(cleanU)}&type=users`);
            const match = (sr.users || []).find((u) => u.username.toLowerCase() === cleanU.toLowerCase()) || (sr.users || [])[0];
            if (!match) {
                showToast(`@${cleanU} topilmadi`);
                return;
            }
            const fr = await apiFetch('messages.php?action=forward', {
                method: 'POST',
                body: JSON.stringify({ message_id: msg.id, receiver_id: match.id }),
            });
            showToast(fr.message || `@${match.username} ga uzatildi!`);
        } catch (err) {
            showToast(err.message);
        }
    };
    actionsRow.appendChild(fwdBtn);

    if (msg.content && msg.message_type !== 'game') {
        const trMsgBtn = document.createElement('button');
        trMsgBtn.type = 'button';
        trMsgBtn.className = 'msg-react-btn';
        trMsgBtn.title = 'Xabarni tarjima qilish';
        trMsgBtn.textContent = '🌐';
        trMsgBtn.onclick = async () => {
            trMsgBtn.disabled = true;
            try {
                const lang = typeof getCurrentLang === 'function' ? getCurrentLang() : 'uz';
                const tr = await apiFetch('ai_tools.php?action=translate', {
                    method: 'POST',
                    body: JSON.stringify({ text: msg.content, target_lang: lang === 'uz' ? 'en' : lang }),
                });
                let box = bubble.querySelector('.msg-translated-line');
                if (!box) {
                    box = document.createElement('div');
                    box.className = 'msg-translated-line muted';
                    box.style.cssText = 'font-size:0.78rem;margin-top:4px;border-left:2px solid #6366f1;padding-left:6px;';
                    bubble.insertBefore(box, reactStrip);
                }
                box.textContent = `🌐 ${tr.translated_text || ''}`;
            } catch (err) {
                showToast(err.message);
            } finally {
                trMsgBtn.disabled = false;
            }
        };
        actionsRow.appendChild(trMsgBtn);
    }

    if (msg.is_mine) {
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'msg-react-btn';
        editBtn.appendChild(createUiIcon('edit', 'ui-icon-xs'));
        editBtn.title = 'Tahrirlash';
        editBtn.onclick = async () => {
            const next = await window.miloModal.prompt({
                title: 'Xabarni tahrirlash',
                defaultValue: msg.content || '',
                multiline: true,
                required: true,
                confirmLabel: 'Saqlash',
                icon: 'edit',
            });
            if (next === null) return;
            const trimmed = next.trim();
            if (!trimmed) return;
            try {
                const res = await apiFetch('messages.php?action=edit', {
                    method: 'POST',
                    body: JSON.stringify({ message_id: msg.id, content: trimmed }),
                });
                populateBubbleDOM(bubble, res.message);
            } catch (err) {
                showToast(err.message);
            }
        };

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'msg-react-btn';
        delBtn.appendChild(createUiIcon('trash', 'ui-icon-xs'));
        delBtn.title = 'Hammada o\'chirish';
        delBtn.onclick = async () => {
            const confirmed = await window.miloModal.confirm({
                title: 'Xabarni o\'chirish',
                message: 'Xabarni suhbatdagi barcha ishtirokchilardan o\'chirmoqchimisiz?',
                confirmLabel: 'O\'chirish',
                danger: true,
                icon: 'trash',
            });
            if (!confirmed) return;
            try {
                await apiFetch('messages.php?action=delete', {
                    method: 'POST',
                    body: JSON.stringify({ message_id: msg.id }),
                });
                populateBubbleDOM(bubble, {
                    ...msg,
                    is_deleted: true,
                    content: '',
                    image_path: null,
                    audio_path: null,
                    video_note_path: null,
                    file_path: null,
                });
            } catch (err) {
                showToast(err.message);
            }
        };

        actionsRow.append(editBtn, delBtn);
    }
    bubble.appendChild(actionsRow);

    const meta = document.createElement('span');
    meta.className = 'msg-meta';
    const editedMark = msg.updated_at ? ' (tahrir)' : '';
    meta.textContent = formatDate(msg.created_at) + editedMark;
    if (msg.is_mine) {
        const tick = document.createElement('span');
        tick.className = 'msg-check-icon';
        tick.title = msg.is_read ? 'O\'qildi' : 'Yuborildi';
        tick.appendChild(createUiIcon('check', 'ui-icon-xs'));
        if (msg.is_read) {
            tick.appendChild(createUiIcon('check', 'ui-icon-xs'));
        }
        meta.appendChild(tick);
    }

    bubble.appendChild(meta);
}

function renderSiteAnnouncementBanner(text) {
    const clean = String(text || '').trim();
    const banner = document.getElementById('siteAnnouncementBar');
    if (!banner) return;
    if (!clean) {
        banner.classList.add('hidden');
        banner.textContent = '';
        return;
    }
    banner.textContent = '';
    const icon = document.createElement('span');
    icon.style.display = 'inline-flex';
    icon.appendChild(createUiIcon('megaphone', 'ui-icon-sm'));
    const msg = document.createElement('span');
    msg.textContent = clean;
    banner.append(icon, msg);
    banner.classList.remove('hidden');
}

/* ---------------- Admin Panel (admin.html) ---------------- */

async function initAdminPage() {
    if (typeof initAdminDashboardPage === 'function') {
        return initAdminDashboardPage();
    }
    const me = await initAuthenticatedShell();
    if (!me) return;

    if (me.role !== 'admin') {
        showToast('Faqat administratorlar uchun ruxsat etilgan');
        setTimeout(() => window.location.replace('index.html'), 1000);
        return;
    }

    await loadAdminDashboard();
}

async function loadAdminDashboard() {
    try {
        const res = await apiFetch('admin.php');
        const statsGrid = document.getElementById('adminStatsGrid');
        statsGrid.textContent = '';

        const statItems = [
            ['Foydalanuvchilar', res.stats.users_count],
            ['Postlar', res.stats.posts_count],
            ['Izohlar', res.stats.comments_count],
            ['Xabarlar', res.stats.messages_count],
            ['Ochiq shikoyatlar', res.stats.open_reports_count],
        ];
        statItems.forEach(([label, val]) => {
            const box = document.createElement('div');
            box.className = 'admin-stat-box';
            const strong = document.createElement('strong');
            strong.textContent = String(val);
            const span = document.createElement('div');
            span.className = 'muted';
            span.textContent = label;
            box.append(strong, span);
            statsGrid.appendChild(box);
        });

        const reportsList = document.getElementById('adminReportsList');
        reportsList.textContent = '';
        if (res.reports.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'Shikoyatlar yo\'q.';
            reportsList.appendChild(empty);
        } else {
            res.reports.forEach((r) => {
                const row = document.createElement('div');
                row.className = 'admin-row';

                const info = document.createElement('div');
                const title = document.createElement('strong');
                title.textContent = `#${r.id} [${r.status}] ${r.target_type.toUpperCase()} #${r.target_id} — @${r.reporter_username}`;
                const reason = document.createElement('p');
                reason.className = 'comment-body';
                reason.textContent = `Sabab: ${r.reason} | Matn: ${r.target_preview}`;
                info.append(title, reason);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';

                if (r.target_type === 'post') {
                    const delPostBtn = document.createElement('button');
                    delPostBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                    delPostBtn.textContent = 'Postni o\'chirish';
                    delPostBtn.onclick = async () => {
                        await apiFetch('admin.php?action=delete_post', {
                            method: 'POST',
                            body: JSON.stringify({ post_id: r.target_id }),
                        });
                        await apiFetch('admin.php?action=resolve_report', {
                            method: 'POST',
                            body: JSON.stringify({ report_id: r.id, status: 'resolved' }),
                        });
                        showToast('Post o\'chirildi');
                        await loadAdminDashboard();
                    };
                    acts.appendChild(delPostBtn);
                }

                if (r.status === 'open') {
                    const resolveBtn = document.createElement('button');
                    resolveBtn.className = 'btn btn-primary btn-xs';
                    resolveBtn.textContent = 'Hal qilindi';
                    resolveBtn.onclick = async () => {
                        await apiFetch('admin.php?action=resolve_report', {
                            method: 'POST',
                            body: JSON.stringify({ report_id: r.id, status: 'resolved' }),
                        });
                        await loadAdminDashboard();
                    };

                    const dismissBtn = document.createElement('button');
                    dismissBtn.className = 'btn btn-secondary btn-xs';
                    dismissBtn.textContent = 'Rad etish';
                    dismissBtn.onclick = async () => {
                        await apiFetch('admin.php?action=resolve_report', {
                            method: 'POST',
                            body: JSON.stringify({ report_id: r.id, status: 'dismissed' }),
                        });
                        await loadAdminDashboard();
                    };
                    acts.append(resolveBtn, dismissBtn);
                }

                row.append(info, acts);
                reportsList.appendChild(row);
            });
        }

        const usersList = document.getElementById('adminUsersList');
        usersList.textContent = '';
        res.users.forEach((u) => {
            const row = document.createElement('div');
            row.className = 'admin-row';

            const info = document.createElement('div');
            const name = document.createElement('strong');
            name.textContent = `@${u.username} (${u.role}) ${u.is_banned ? '[BLOKLANGAN]' : ''}`;
            const mail = document.createElement('div');
            mail.className = 'muted';
            mail.textContent = u.email;
            info.append(name, mail);

            const acts = document.createElement('div');
            acts.className = 'admin-row-actions';
            if (u.role !== 'admin') {
                const banBtn = document.createElement('button');
                banBtn.className = 'btn btn-secondary btn-xs';
                banBtn.textContent = u.is_banned ? 'Blokdan chiqarish' : 'Bloklash';
                banBtn.onclick = async () => {
                    await apiFetch('admin.php?action=toggle_ban', {
                        method: 'POST',
                        body: JSON.stringify({ user_id: u.id }),
                    });
                    await loadAdminDashboard();
                };
                acts.appendChild(banBtn);
            }
            row.append(info, acts);
            usersList.appendChild(row);
        });
    } catch (err) {
        showToast(err.message);
    }
}

/* ---------------- Shikoyat yuborish yordamchisi ---------------- */

async function submitReportPrompt(targetType, targetId) {
    const reason = await window.miloModal.prompt({
        title: 'Shikoyat yuborish',
        message: 'Moderatsiya jamoasi ko\'rib chiqishi uchun shikoyat sababini qisqacha yozing.',
        placeholder: 'Sabab (kamida 3 ta belgi)...',
        multiline: true,
        required: true,
        minLength: 3,
        maxLength: 500,
        confirmLabel: 'Yuborish',
        danger: true,
        icon: 'flag',
    });
    if (reason === null) return;
    const trimmed = reason.trim();
    if (trimmed.length < 3) {
        showToast('Sabab kamida 3 ta belgidan iborat bo\'lishi kerak');
        return;
    }
    try {
        const res = await apiFetch('reports.php', {
            method: 'POST',
            body: JSON.stringify({ target_type: targetType, target_id: targetId, reason: trimmed }),
        });
        showToast(res.message);
    } catch (err) {
        showToast(err.message);
    }
}

/* ---------------- Post va Izoh DOM yaratish ---------------- */

function createPostElement(post) {
    const article = document.createElement('article');
    article.className = 'card post-card';
    article.id = `post-${post.id}`;
    article.dataset.postId = String(post.id);

    if (post.is_pinned) {
        const pinBanner = document.createElement('div');
        pinBanner.className = 'pinned-banner';
        pinBanner.append(createUiIcon('pin', 'ui-icon-xs'), document.createTextNode('Profilga qadalgan post'));
        article.appendChild(pinBanner);
    }

    if (post.status && post.status !== 'published') {
        const draftBanner = document.createElement('div');
        draftBanner.className = 'pinned-banner';
        draftBanner.append(
            createUiIcon(post.status === 'scheduled' ? 'calendar' : 'edit', 'ui-icon-xs'),
            document.createTextNode(
                post.status === 'scheduled'
                    ? `Rejalashtirilgan: ${formatDate(post.scheduled_at)}`
                    : 'Qoralama'
            )
        );
        const pubNowBtn = document.createElement('button');
        pubNowBtn.type = 'button';
        pubNowBtn.className = 'btn btn-primary btn-xs';
        pubNowBtn.style.marginLeft = '8px';
        pubNowBtn.textContent = 'Hozir ulashish';
        pubNowBtn.onclick = async () => {
            pubNowBtn.disabled = true;
            try {
                await apiFetch('posts.php?action=publish_draft', {
                    method: 'POST',
                    body: JSON.stringify({ post_id: post.id }),
                });
                article.remove();
                showToast('Post nashr qilindi!');
            } catch (err) {
                showToast(err.message);
                pubNowBtn.disabled = false;
            }
        };
        draftBanner.appendChild(pubNowBtn);
        article.appendChild(draftBanner);
    }

    // Header
    const header = document.createElement('div');
    header.className = 'post-header';

    const authorWrap = document.createElement('div');
    authorWrap.className = 'post-author-wrap';
    authorWrap.appendChild(createAvatarNode(post.username, post.author_avatar, false, post.equipped_frame));

    const meta = document.createElement('div');
    meta.className = 'post-meta';

    const author = document.createElement('a');
    author.className = 'post-author';
    author.href = `profile.html?username=${encodeURIComponent(post.username)}`;
    const postBadge = getShopBadgeEmoji(post.equipped_badge);
    author.textContent = postBadge ? `@${post.username} ${postBadge}` : `@${post.username}`;

    const time = document.createElement('time');
    time.className = 'post-time';
    time.textContent = formatDate(post.created_at) + (post.updated_at ? ' (tahrirlangan)' : '');

    meta.append(author, time);
    if (post.visibility && post.visibility !== 'public') {
        const vp = document.createElement('span');
        vp.className = `vis-pill ${post.visibility === 'close_friends' ? 'vis-pill--cf' : (post.visibility === 'vip' ? 'vis-pill--vip' : 'vis-pill--arch')}`;
        vp.textContent = post.visibility === 'close_friends' ? 'Yaqin do\'stlar' : (post.visibility === 'vip' ? 'VIP' : 'Arxiv');
        meta.appendChild(vp);
    }
    authorWrap.appendChild(meta);
    header.appendChild(authorWrap);

    const ownerActions = document.createElement('div');
    ownerActions.className = 'post-owner-actions post-more-wrap';

    const moreTrigger = document.createElement('button');
    moreTrigger.type = 'button';
    moreTrigger.className = 'btn btn-ghost btn-xs icon-btn post-more-trigger';
    moreTrigger.setAttribute('aria-label', 'Post amallari');
    moreTrigger.setAttribute('aria-expanded', 'false');
    moreTrigger.appendChild(createUiIcon('more-horizontal', 'ui-icon-sm'));

    const moreMenu = document.createElement('div');
    moreMenu.className = 'post-more-menu hidden';
    moreMenu.setAttribute('role', 'menu');

    const closeMore = () => {
        moreMenu.classList.add('hidden');
        moreTrigger.setAttribute('aria-expanded', 'false');
    };

    const addMenuAction = (iconName, label, onClick, isDanger = false) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = `post-more-item${isDanger ? ' danger' : ''}`;
        item.setAttribute('role', 'menuitem');
        const labelSpan = document.createElement('span');
        labelSpan.textContent = label;
        item.append(createUiIcon(iconName, 'ui-icon-xs'), labelSpan);
        item.onclick = () => {
            closeMore();
            onClick(item, labelSpan);
        };
        moreMenu.appendChild(item);
        return { item, labelSpan };
    };

    if (post.is_owner) {
        if (post.status === 'published' || !post.status) {
            addMenuAction('pin', post.is_pinned ? 'Profil qadashini olish' : 'Profilga qadash', async (btn, lbl) => {
                btn.disabled = true;
                try {
                    const res = await apiFetch('posts.php?action=pin', {
                        method: 'POST',
                        body: JSON.stringify({ post_id: post.id }),
                    });
                    post.is_pinned = Boolean(res.is_pinned);
                    lbl.textContent = res.is_pinned ? 'Profil qadashini olish' : 'Profilga qadash';
                    showToast(res.message);
                } catch (err) {
                    showToast(err.message);
                } finally {
                    btn.disabled = false;
                }
            });
        }

        addMenuAction('archive', post.visibility === 'archived' ? 'Arxivdan chiqarish' : 'Arxivlash', async (btn) => {
            btn.disabled = true;
            const nextVis = post.visibility === 'archived' ? 'public' : 'archived';
            try {
                await apiFetch('posts.php?action=set_visibility', {
                    method: 'POST',
                    body: JSON.stringify({ post_id: post.id, visibility: nextVis }),
                });
                article.remove();
                showToast(nextVis === 'archived' ? 'Post arxivga ko\'chirildi' : 'Post ommaviy lentaga qaytarildi');
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
            }
        });

        addMenuAction('edit', 'Tahrirlash', () => togglePostEditBox(article, post));
        addMenuAction('trash', 'O\'chirish', async (btn) => {
            const confirmed = await window.miloModal.confirm({
                title: 'Postni o\'chirish',
                message: 'Ushbu post va unga yozilgan izohlarni o\'chirishga ishonchingiz komilmi?',
                confirmLabel: 'O\'chirish',
                danger: true,
                icon: 'trash',
            });
            if (!confirmed) return;
            btn.disabled = true;
            try {
                await apiFetch('posts.php?action=delete', {
                    method: 'POST',
                    body: JSON.stringify({ post_id: post.id }),
                });
                article.remove();
                showToast('Post o\'chirildi');
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
            }
        }, true);
    } else {
        addMenuAction('flag', 'Shikoyat qilish', () => submitReportPrompt('post', post.id), true);
    }

    moreTrigger.addEventListener('click', (e) => {
        e.stopPropagation();
        const willOpen = moreMenu.classList.contains('hidden');
        document.querySelectorAll('.post-more-menu:not(.hidden)').forEach((el) => el.classList.add('hidden'));
        moreMenu.classList.toggle('hidden', !willOpen);
        moreTrigger.setAttribute('aria-expanded', String(willOpen));
    });
    document.addEventListener('click', (e) => {
        if (!ownerActions.contains(e.target)) closeMore();
    });

    ownerActions.append(moreTrigger, moreMenu);

    header.appendChild(ownerActions);
    article.appendChild(header);

    if (typeof renderPostV7MetaAndMedia === 'function') {
        renderPostV7MetaAndMedia(article, post);
    }

    // Pullik post nishoni (Locked / Unlocked)
    if (post.is_paid) {
        const paidBadge = document.createElement('div');
        paidBadge.className = `paid-badge-pill${post.is_paid_locked ? '' : ' unlocked'}`;
        const priceLabel = `${Number(post.price_uzs || 0).toLocaleString('uz-UZ')} so'm`;
        const buyers = Number(post.paid_buyers_count || 0);
        if (post.is_paid_locked) {
            paidBadge.append(createUiIcon('lock', 'ui-icon-xs'), document.createTextNode(`Pullik post • ${priceLabel}`));
        } else if (post.is_owner) {
            paidBadge.append(createUiIcon('donate', 'ui-icon-xs'), document.createTextNode(`Pullik post • ${priceLabel}${buyers > 0 ? ` (${buyers} ta xaridor)` : ''}`));
        } else {
            paidBadge.append(createUiIcon('unlock', 'ui-icon-xs'), document.createTextNode(`Sotib olingan • ${priceLabel}`));
        }
        article.appendChild(paidBadge);
    }

    // Matn (#hashtag va @mention linklari bilan)
    if (post.content) {
        const body = document.createElement('p');
        body.className = 'post-content';
        renderRichText(body, post.content);
        article.appendChild(body);
    }

    // Pullik post qulfi (Pay-to-unlock paywall)
    if (post.is_paid_locked) {
        const paywall = document.createElement('div');
        paywall.className = 'paid-paywall-card';

        const pTitle = document.createElement('div');
        pTitle.className = 'paid-paywall-title';
        pTitle.style.display = 'inline-flex';
        pTitle.style.alignItems = 'center';
        pTitle.style.gap = '7px';
        pTitle.append(createUiIcon('lock', 'ui-icon-sm'), document.createTextNode('Eksklyuziv pullik kontent'));

        const pDesc = document.createElement('div');
        pDesc.className = 'paid-paywall-desc';
        pDesc.textContent = `To'lov qilingandan so'ng postning to'liq matni, media fayllari va izohlari darhol ochiladi. Hozirgacha ${Number(post.paid_buyers_count || 0)} kishi ochgan.`;

        const unlockBtn = document.createElement('button');
        unlockBtn.type = 'button';
        unlockBtn.className = 'btn btn-primary btn-sm';
        unlockBtn.append(createUiIcon('unlock', 'ui-icon-xs'), document.createTextNode(`${Number(post.price_uzs || 0).toLocaleString('uz-UZ')} so'm to'lab ochish`));
        unlockBtn.onclick = () => {
            if (typeof openPaidPostUnlockModal === 'function') {
                openPaidPostUnlockModal(post, (unlockedPost) => {
                    article.replaceWith(createPostElement(unlockedPost));
                });
            }
        };

        paywall.append(pTitle, pDesc, unlockBtn);
        article.appendChild(paywall);
    }

    // VIP Fan Club Paywall
    if (post.is_vip_locked) {
        const vipWall = document.createElement('div');
        vipWall.className = 'vip-lock-card';
        const vt = document.createElement('strong');
        vt.style.display = 'inline-flex';
        vt.style.alignItems = 'center';
        vt.style.gap = '6px';
        vt.append(createUiIcon('lock', 'ui-icon-xs'), document.createTextNode(`@${post.username} VIP Fan Club posti`));
        const vd = document.createElement('div');
        vd.className = 'muted';
        vd.style.fontSize = '0.84rem';
        const vipAmt = Number(post.vip_monthly_uzs || 0);
        vd.textContent = vipAmt > 0
            ? `Ushbu post faqat 30 kunlik VIP obunachilar uchun (${vipAmt.toLocaleString('uz-UZ')} so'm/oy).`
            : 'Ushbu post faqat VIP obunachilar uchun.';
        vipWall.append(vt, vd);
        if (vipAmt > 0) {
            const subBtn = document.createElement('button');
            subBtn.type = 'button';
            subBtn.className = 'btn btn-primary btn-sm';
            subBtn.textContent = `VIP Obuna — ${vipAmt.toLocaleString('uz-UZ')} so'm`;
            subBtn.onclick = async () => {
                const ok = await window.miloModal.confirm({
                    title: `VIP Obuna — @${post.username}`,
                    message: `Hamyondan ${vipAmt.toLocaleString('uz-UZ')} so'm yechib VIP kontentni ochasizmi?`,
                    confirmLabel: 'Ochish',
                });
                if (!ok) return;
                try {
                    const sr = await apiFetch('features.php?action=vip', {
                        method: 'POST',
                        body: JSON.stringify({ sub_action: 'subscribe', creator_id: post.user_id }),
                    });
                    showToast(sr.message);
                    if (typeof loadPosts === 'function') await loadPosts(true);
                } catch (err) {
                    showToast(err.message);
                }
            };
            vipWall.appendChild(subBtn);
        }
        article.appendChild(vipWall);
    }

    if (typeof renderPostV7InteractiveBlocks === 'function') {
        renderPostV7InteractiveBlocks(article, post);
    }

    // Rasmlar galereyasi (1..4 ta rasm)
    const gallery = Array.isArray(post.images) && post.images.length > 0
        ? post.images.filter((p) => isSafeUploadPath(p))
        : (isSafeUploadPath(post.image_path) ? [post.image_path] : []);

    if (gallery.length === 1) {
        const img = document.createElement('img');
        img.className = 'post-image';
        img.src = gallery[0];
        img.alt = `${post.username} posti rasmi`;
        img.loading = 'lazy';
        article.appendChild(img);
    } else if (gallery.length > 1) {
        const grid = document.createElement('div');
        grid.className = 'post-gallery';
        gallery.forEach((src, i) => {
            const img = document.createElement('img');
            img.src = src;
            img.alt = `${post.username} rasmi ${i + 1}`;
            img.loading = 'lazy';
            img.onclick = () => window.open(src, '_blank', 'noopener,noreferrer');
            grid.appendChild(img);
        });
        article.appendChild(grid);
    }

    // Havola Preview kartasi
    if (post.link_preview && /^https?:\/\//i.test(post.link_preview.url || '')) {
        const lp = post.link_preview;
        const card = document.createElement('a');
        card.className = 'link-preview-card';
        card.href = lp.url;
        card.target = '_blank';
        card.rel = 'noopener noreferrer';

        const dom = document.createElement('span');
        dom.className = 'muted link-preview-domain';
        dom.textContent = lp.domain || '';
        const ttl = document.createElement('strong');
        ttl.textContent = lp.title || lp.url;
        card.append(dom, ttl);
        if (lp.description) {
            const dsc = document.createElement('span');
            dsc.className = 'muted';
            dsc.style.fontSize = '0.82rem';
            dsc.textContent = lp.description;
            card.appendChild(dsc);
        }
        article.appendChild(card);
    }

    // Qisqa video (yoki Duet / Stitch remiks)
    if (isSafeUploadPath(post.video_path)) {
        if (post.remix_of && isSafeUploadPath(post.remix_of.video_path)) {
            const rBadge = document.createElement('div');
            rBadge.className = 'verified-pill';
            rBadge.style.marginBottom = '6px';
            rBadge.textContent = post.remix_mode === 'stitch'
                ? `✂ Stitch • @${post.remix_of.username} videosiga javob`
                : `🎬 Duet • @${post.remix_of.username} bilan`;
            article.appendChild(rBadge);

            if (post.remix_mode === 'duet') {
                const dGrid = document.createElement('div');
                dGrid.className = 'duet-grid';
                const vOrig = document.createElement('video');
                vOrig.controls = true;
                vOrig.playsInline = true;
                vOrig.preload = 'metadata';
                vOrig.src = post.remix_of.video_path;
                const vResp = document.createElement('video');
                vResp.controls = true;
                vResp.playsInline = true;
                vResp.preload = 'metadata';
                vResp.src = post.video_path;
                vResp.onplay = () => { if (vOrig.paused) vOrig.play().catch(() => {}); };
                vResp.onpause = () => { if (!vOrig.paused) vOrig.pause(); };
                dGrid.append(vOrig, vResp);
                article.appendChild(dGrid);
            } else {
                const stitchOrig = document.createElement('video');
                stitchOrig.className = 'post-video';
                stitchOrig.controls = true;
                stitchOrig.playsInline = true;
                stitchOrig.preload = 'metadata';
                stitchOrig.src = post.remix_of.video_path;
                stitchOrig.style.marginBottom = '6px';
                const vWrap = document.createElement('div');
                vWrap.className = 'post-video-wrap';
                const video = document.createElement('video');
                video.className = 'post-video';
                video.controls = true;
                video.playsInline = true;
                video.preload = 'metadata';
                video.src = post.video_path;
                stitchOrig.onended = () => { video.play().catch(() => {}); };
                vWrap.append(video);
                article.append(stitchOrig, vWrap);
            }
        } else {
            const vWrap = document.createElement('div');
            vWrap.className = 'post-video-wrap';
            const video = document.createElement('video');
            video.className = 'post-video';
            video.controls = true;
            video.playsInline = true;
            video.preload = 'metadata';
            video.src = post.video_path;
            const expandBtn = document.createElement('button');
            expandBtn.type = 'button';
            expandBtn.className = 'video-expand-btn';
            expandBtn.title = 'To\'liq ekranda ko\'rish';
            expandBtn.setAttribute('aria-label', 'To\'liq ekranda ko\'rish');
            expandBtn.appendChild(createUiIcon('maximize', 'ui-icon-xs'));
            expandBtn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                video.pause();
                openVideoTheater(post.video_path, video.currentTime || 0);
            });
            vWrap.append(video, expandBtn);
            article.appendChild(vWrap);
        }
    }

    // Repost qilingan asl post
    if (post.repost_of) {
        const embed = document.createElement('div');
        embed.className = 'repost-embed';

        const embedHead = document.createElement('div');
        embedHead.className = 'repost-embed-head';
        embedHead.appendChild(createAvatarNode(post.repost_of.username, post.repost_of.author_avatar));

        const embedAuthor = document.createElement('a');
        embedAuthor.className = 'post-author';
        embedAuthor.href = `profile.html?username=${encodeURIComponent(post.repost_of.username)}`;
        embedAuthor.textContent = `@${post.repost_of.username}`;
        embedHead.appendChild(embedAuthor);
        embed.appendChild(embedHead);

        if (post.repost_of.content) {
            const embedBody = document.createElement('p');
            embedBody.className = 'post-content';
            renderRichText(embedBody, post.repost_of.content);
            embed.appendChild(embedBody);
        }
        if (isSafeUploadPath(post.repost_of.image_path)) {
            const embedImg = document.createElement('img');
            embedImg.className = 'post-image';
            embedImg.src = post.repost_of.image_path;
            embedImg.alt = 'Ulashilgan rasm';
            embedImg.loading = 'lazy';
            embed.appendChild(embedImg);
        }
        if (isSafeUploadPath(post.repost_of.video_path)) {
            const evWrap = document.createElement('div');
            evWrap.className = 'post-video-wrap';
            const embedVid = document.createElement('video');
            embedVid.className = 'post-video';
            embedVid.controls = true;
            embedVid.playsInline = true;
            embedVid.src = post.repost_of.video_path;
            const evBtn = document.createElement('button');
            evBtn.type = 'button';
            evBtn.className = 'video-expand-btn';
            evBtn.title = 'To\'liq ekranda ko\'rish';
            evBtn.setAttribute('aria-label', 'To\'liq ekranda ko\'rish');
            evBtn.appendChild(createUiIcon('maximize', 'ui-icon-xs'));
            evBtn.addEventListener('click', (ev) => {
                ev.stopPropagation();
                embedVid.pause();
                openVideoTheater(post.repost_of.video_path, embedVid.currentTime || 0);
            });
            evWrap.append(embedVid, evBtn);
            embed.appendChild(evWrap);
        }
        article.appendChild(embed);
    } else if (post.repost_deleted) {
        const deletedNote = document.createElement('div');
        deletedNote.className = 'repost-embed muted';
        deletedNote.textContent = 'Asl post o\'chirilgan.';
        article.appendChild(deletedNote);
    }

    // So'rovnoma (Poll)
    if (post.poll) {
        let pollCard = renderPollCard(post.poll, (updatedPoll) => {
            const nextCard = renderPollCard(updatedPoll, () => {});
            pollCard.replaceWith(nextCard);
            pollCard = nextCard;
        });
        article.appendChild(pollCard);
    }

    // Yutuqli Viktorina (Prize Quiz)
    if (post.quiz && Array.isArray(post.quiz.options) && post.quiz.options.length > 0) {
        const qBox = document.createElement('div');
        qBox.className = 'quiz-card';
        const drawQuiz = (qData) => {
            qBox.textContent = '';
            const qHead = document.createElement('div');
            qHead.className = 'quiz-head';
            const qTitle = document.createElement('div');
            qTitle.className = 'quiz-question';
            qTitle.textContent = qData.question;
            const qPill = document.createElement('span');
            qPill.className = 'quiz-reward-pill';
            qPill.textContent = qData.reward_coins > 0 ? `+${qData.reward_coins} Tanga` : 'Viktorina';
            qHead.append(qTitle, qPill);
            qBox.appendChild(qHead);

            const optsWrap = document.createElement('div');
            optsWrap.className = 'quiz-options-grid';
            const answered = qData.user_selected_idx !== null && qData.user_selected_idx !== undefined;

            qData.options.forEach((optText, idx) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'quiz-opt-btn';
                btn.disabled = answered || !isFeatureOn('polls_quiz_enabled');
                const sp = document.createElement('span');
                sp.textContent = `${['A', 'B', 'C', 'D'][idx] || idx + 1}. ${optText}`;
                btn.appendChild(sp);

                if (answered) {
                    if (qData.answer_idx === idx) {
                        btn.classList.add('is-correct');
                        const mk = document.createElement('strong');
                        mk.textContent = 'To\'g\'ri ✓';
                        btn.appendChild(mk);
                    } else if (Number(qData.user_selected_idx) === idx && !qData.is_correct) {
                        btn.classList.add('is-wrong');
                        const mk = document.createElement('strong');
                        mk.textContent = 'Xato ✕';
                        btn.appendChild(mk);
                    }
                } else {
                    btn.onclick = async () => {
                        btn.disabled = true;
                        try {
                            const qr = await apiFetch('posts.php?action=answer_quiz', {
                                method: 'POST',
                                body: JSON.stringify({ post_id: post.id, selected_idx: idx }),
                            });
                            if (qr.quiz) drawQuiz(qr.quiz);
                            if (typeof updateTopbarWalletDisplay === 'function' && qr.coins_balance !== undefined && typeof paymentsState !== 'undefined') {
                                updateTopbarWalletDisplay(paymentsState.walletUzs, qr.coins_balance);
                            }
                            showToast(qr.message || 'Javob qabul qilindi!');
                        } catch (err) {
                            showToast(err.message);
                            btn.disabled = false;
                        }
                    };
                }
                optsWrap.appendChild(btn);
            });

            const foot = document.createElement('small');
            foot.className = 'muted';
            foot.textContent = `${qData.total_answers || 0} kishi qatnashdi`;
            qBox.append(optsWrap, foot);
        };
        drawQuiz(post.quiz);
        article.appendChild(qBox);
    }

    // Tugmalar (Like, Comment, Repost, Bookmark)
    const actions = document.createElement('div');
    actions.className = 'post-actions';
    const primaryActions = document.createElement('div');
    primaryActions.className = 'post-actions-primary';
    const toolActions = document.createElement('div');
    toolActions.className = 'post-actions-tools';

    const likeBtn = document.createElement('button');
    likeBtn.type = 'button';
    likeBtn.className = `action-btn${post.is_liked ? ' liked' : ''}`;
    likeBtn.title = 'Yoqtirish';
    const likeIcon = document.createElement('span');
    likeIcon.style.display = 'inline-flex';
    likeIcon.appendChild(createUiIcon(post.is_liked ? 'heart-filled' : 'heart'));
    const likeCount = document.createElement('span');
    likeCount.textContent = String(post.likes_count || 0);
    likeBtn.append(likeIcon, likeCount);

    const reactionBar = document.createElement('div');
    reactionBar.className = 'reaction-bar hidden';
    const reactionBtns = {};
    let reactionsExpanded = false;

    const syncReactionUI = (liked, likesTotal, myReaction, summaryObj) => {
        likeBtn.classList.toggle('liked', Boolean(liked));
        likeIcon.replaceChildren(createUiIcon(liked ? 'heart-filled' : 'heart'));
        likeCount.textContent = String(likesTotal || 0);
        const sum = summaryObj && typeof summaryObj === 'object' ? summaryObj : {};
        let hasAnyCount = false;
        POST_REACTIONS.forEach((r) => {
            const rb = reactionBtns[r.key];
            if (!rb) return;
            const c = Number(sum[r.key] || 0);
            if (c > 0) hasAnyCount = true;
            rb.classList.toggle('active', myReaction === r.key);
            rb.classList.toggle('has-count', c > 0);
            rb.classList.toggle('hidden', !reactionsExpanded && c <= 0 && myReaction !== r.key);
            rb.textContent = c > 0 ? `${r.emoji} ${c}` : r.emoji;
        });
        reactionBar.classList.toggle('hidden', !reactionsExpanded && !hasAnyCount && !myReaction);
    };

    const reactToggleBtn = document.createElement('button');
    reactToggleBtn.type = 'button';
    reactToggleBtn.className = 'action-btn';
    reactToggleBtn.title = 'Reaksiya bildirish';
    reactToggleBtn.appendChild(createUiIcon('smile', 'ui-icon-sm'));
    reactToggleBtn.onclick = () => {
        reactionsExpanded = !reactionsExpanded;
        syncReactionUI(post.is_liked, Number(likeCount.textContent || 0), post.my_reaction, post.reactions_summary);
    };

    const sendReaction = async (reactionKey) => {
        try {
            const payload = reactionKey ? { post_id: post.id, reaction: reactionKey } : { post_id: post.id };
            const res = await apiFetch('like.php', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            post.is_liked = Boolean(res.liked);
            post.my_reaction = res.my_reaction;
            post.reactions_summary = res.reactions_summary;
            syncReactionUI(res.liked, res.likes_count, res.my_reaction, res.reactions_summary);
        } catch (err) {
            showToast(err.message);
        }
    };

    likeBtn.addEventListener('click', async () => {
        likeBtn.disabled = true;
        await sendReaction(null);
        likeBtn.disabled = false;
    });

    POST_REACTIONS.forEach((r) => {
        const rb = document.createElement('button');
        rb.type = 'button';
        rb.className = 'reaction-btn';
        rb.addEventListener('click', async () => {
            rb.disabled = true;
            await sendReaction(r.key);
            rb.disabled = false;
        });
        reactionBtns[r.key] = rb;
        reactionBar.appendChild(rb);
    });
    syncReactionUI(post.is_liked, post.likes_count, post.my_reaction, post.reactions_summary);

    const commentBtn = document.createElement('button');
    commentBtn.type = 'button';
    commentBtn.className = 'action-btn';
    commentBtn.title = 'Izohlar';
    const commentCount = document.createElement('span');
    commentCount.textContent = String(post.comments_count || 0);
    commentBtn.append(createUiIcon('comment'), commentCount);

    const repostBtn = document.createElement('button');
    repostBtn.type = 'button';
    repostBtn.className = 'action-btn';
    repostBtn.title = 'Ulashish (Repost)';
    const repostCount = document.createElement('span');
    repostCount.textContent = String(post.reposts_count || 0);
    repostBtn.append(createUiIcon('repost'), repostCount);

    repostBtn.addEventListener('click', async () => {
        const quote = await window.miloModal.prompt({
            title: 'Postni ulashish (Repost)',
            message: 'Repostga o\'z fikringizni qo\'shishingiz mumkin (ixtiyoriy).',
            placeholder: 'Izoh qo\'shing...',
            multiline: true,
            confirmLabel: 'Ulashish',
            icon: 'repost',
        });
        if (quote === null) return;
        repostBtn.disabled = true;
        try {
            const targetId = post.repost_of_id || post.id;
            const res = await apiFetch('posts.php', {
                method: 'POST',
                body: JSON.stringify({ content: quote.trim(), repost_of_id: targetId }),
            });
            repostCount.textContent = String((post.reposts_count || 0) + 1);
            const feedList = document.getElementById('feedList');
            if (feedList && document.body.dataset.page === 'feed' && state.feedMode === 'all') {
                feedList.prepend(createPostElement(res.post));
            }
            showToast('Post ulashildi!');
        } catch (err) {
            showToast(err.message);
        } finally {
            repostBtn.disabled = false;
        }
    });

    const bookmarkBtn = document.createElement('button');
    bookmarkBtn.type = 'button';
    bookmarkBtn.className = `action-btn${post.is_bookmarked ? ' bookmarked' : ''}`;
    bookmarkBtn.title = 'Saqlash';
    const bmLabel = document.createElement('span');
    bmLabel.textContent = post.is_bookmarked ? 'Saqlandi' : '';
    bookmarkBtn.append(createUiIcon(post.is_bookmarked ? 'bookmark-filled' : 'bookmark'), bmLabel);

    bookmarkBtn.addEventListener('click', async () => {
        bookmarkBtn.disabled = true;
        try {
            const res = await apiFetch('bookmarks.php', {
                method: 'POST',
                body: JSON.stringify({ post_id: post.id }),
            });
            bookmarkBtn.classList.toggle('bookmarked', Boolean(res.bookmarked));
            bookmarkBtn.replaceChildren(
                createUiIcon(res.bookmarked ? 'bookmark-filled' : 'bookmark'),
                (() => {
                    const s = document.createElement('span');
                    s.textContent = res.bookmarked ? 'Saqlandi' : '';
                    return s;
                })(),
            );
            if (!res.bookmarked && state.feedMode === 'bookmarks') {
                article.remove();
            }
        } catch (err) {
            showToast(err.message);
        } finally {
            bookmarkBtn.disabled = false;
        }
    });

    // Context Notes ("Subtext") bo'limi
    const notesContainer = document.createElement('div');
    renderContextNotesBlock(notesContainer, post.id, post.context_notes || []);
    article.appendChild(notesContainer);

    const viewPill = document.createElement('span');
    viewPill.className = 'action-btn muted';
    viewPill.style.cursor = 'default';
    viewPill.title = 'Ko\'rishlar soni';
    const viewCount = document.createElement('span');
    viewCount.textContent = String(post.views_count || 0);
    viewPill.append(createUiIcon('eye'), viewCount);

    const addNoteBtn = document.createElement('button');
    addNoteBtn.type = 'button';
    addNoteBtn.className = 'action-btn action-btn-pill';
    addNoteBtn.title = 'Postga kontekst izoh (Subtext) qo\'shish';
    addNoteBtn.append(createUiIcon('note', 'ui-icon-xs'), document.createTextNode('Subtext'));
    addNoteBtn.onclick = async () => {
        const txt = await window.miloModal.prompt({
            title: 'Kontekst izoh (Subtext)',
            message: 'Postga foydali tushuntirish, fakt yoki manba qo\'shing (5–500 belgi).',
            placeholder: 'Tushuntirish matnini yozing...',
            multiline: true,
            required: true,
            minLength: 5,
            maxLength: 500,
            confirmLabel: 'Qo\'shish',
            icon: 'note',
        });
        if (txt === null) return;
        const trimmed = txt.trim();
        if (trimmed.length < 5) {
            showToast('Kamida 5 ta belgi kiriting');
            return;
        }
        addNoteBtn.disabled = true;
        try {
            const res = await apiFetch('notes.php?action=create', {
                method: 'POST',
                body: JSON.stringify({ post_id: post.id, note_text: trimmed }),
            });
            renderContextNotesBlock(notesContainer, post.id, res.context_notes || []);
            showToast(res.message);
        } catch (err) {
            showToast(err.message);
        } finally {
            addNoteBtn.disabled = false;
        }
    };

    const shareCardBtn = document.createElement('button');
    shareCardBtn.type = 'button';
    shareCardBtn.className = 'action-btn action-btn-pill';
    shareCardBtn.title = 'PNG karta qilib yuklab olish';
    shareCardBtn.append(createUiIcon('image', 'ui-icon-xs'), document.createTextNode('Karta'));
    shareCardBtn.onclick = () => {
        if (typeof downloadPostShareCard === 'function') downloadPostShareCard(post);
    };

    const aiResultBox = document.createElement('div');
    aiResultBox.className = 'ai-result-box hidden';

    const translateBtn = document.createElement('button');
    translateBtn.type = 'button';
    translateBtn.className = 'action-btn action-btn-pill';
    translateBtn.title = 'Postni tarjima qilish';
    translateBtn.append(createUiIcon('globe', 'ui-icon-xs'), document.createTextNode('Tarjima'));
    translateBtn.onclick = async () => {
        if (!post.content) return;
        const activeLang = typeof getCurrentLang === 'function'
            ? getCurrentLang()
            : (document.getElementById('langSelect')?.value || 'uz');
        const target = activeLang === 'uz' ? 'en' : activeLang;
        translateBtn.disabled = true;
        try {
            const r = await apiFetch('ai_tools.php?action=translate', {
                method: 'POST',
                body: JSON.stringify({ text: post.content, target_lang: target }),
            });
            aiResultBox.textContent = r.translated_text || '';
            aiResultBox.classList.remove('hidden');
        } catch (err) {
            showToast(err.message);
        } finally {
            translateBtn.disabled = false;
        }
    };

    const tldrBtn = document.createElement('button');
    tldrBtn.type = 'button';
    tldrBtn.className = 'action-btn action-btn-pill';
    tldrBtn.title = 'Qisqa xulosa (TL;DR)';
    tldrBtn.append(createUiIcon('sparkles', 'ui-icon-xs'), document.createTextNode('TL;DR'));
    tldrBtn.onclick = async () => {
        tldrBtn.disabled = true;
        try {
            const r = await apiFetch('ai_tools.php?action=summarize', {
                method: 'POST',
                body: JSON.stringify({ post_id: post.id }),
            });
            aiResultBox.textContent = r.summary || '';
            aiResultBox.classList.remove('hidden');
        } catch (err) {
            showToast(err.message);
        } finally {
            tldrBtn.disabled = false;
        }
    };

    const donateSummary = document.createElement('div');
    donateSummary.className = 'donate-summary-bar hidden';
    if (typeof renderPostDonationSummary === 'function') {
        renderPostDonationSummary(donateSummary, post);
    }

    const donateBtn = document.createElement('button');
    donateBtn.type = 'button';
    donateBtn.className = 'action-btn action-btn-pill action-btn-donate';
    donateBtn.title = post.is_owner ? 'Postga tushgan donatlar' : 'Post muallifini Payme/Click/Hamyon bilan qo\'llab-quvvatlash';
    donateBtn.append(
        createUiIcon('donate', 'ui-icon-xs'),
        document.createTextNode(post.is_owner ? 'Donatlar' : 'Donat')
    );
    donateBtn.onclick = () => {
        if (typeof openPostDonateModal === 'function') openPostDonateModal(post, donateSummary);
    };

    if (isFeatureOn('likes_enabled')) {
        primaryActions.append(likeBtn, reactToggleBtn);
    } else {
        reactionBar.classList.add('hidden');
    }
    primaryActions.append(commentBtn);
    if (!post.is_paid && isFeatureOn('posts_create_enabled')) {
        primaryActions.append(repostBtn);
    }
    primaryActions.append(bookmarkBtn);
    if (isFeatureOn('donations_enabled')) {
        toolActions.append(donateBtn);
    }
    toolActions.append(viewPill);
    if (!post.is_paid_locked) {
        const divider = document.createElement('div');
        divider.className = 'post-more-divider';
        moreMenu.prepend(divider);

        const addToolItem = (iconName, label, fn) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'post-more-item';
            item.setAttribute('role', 'menuitem');
            const span = document.createElement('span');
            span.textContent = label;
            item.append(createUiIcon(iconName, 'ui-icon-xs'), span);
            item.onclick = () => {
                moreMenu.classList.add('hidden');
                moreTrigger.setAttribute('aria-expanded', 'false');
                fn();
            };
            moreMenu.prepend(item);
        };
        addToolItem('bookmark', post.collection_name ? `To'plam: ${post.collection_name}` : 'To\'plamga saqlash', () => openBookmarkCollectionPicker(post, bookmarkBtn, bmLabel));
        addToolItem('image', 'PNG karta yuklab olish', () => shareCardBtn.click());
        addToolItem('note', 'Kontekst izoh qo\'shish', () => addNoteBtn.click());
        if (isSafeUploadPath(post.video_path) && isFeatureOn('posts_create_enabled')) {
            addToolItem('video', 'Duet / Stitch video javob', () => openDuetStitchModal(post));
        }
        if (post.content && isFeatureOn('ai_tools_enabled')) {
            addToolItem('sparkles', 'AI xulosa (TL;DR)', () => tldrBtn.click());
            addToolItem('globe', 'Postni tarjima qilish', () => translateBtn.click());
        }
    }
    actions.append(primaryActions, toolActions);
    article.appendChild(donateSummary);
    article.appendChild(actions);
    article.appendChild(aiResultBox);
    article.appendChild(reactionBar);

    // Izohlar paneli
    const commentsPanel = createCommentsPanel(post.id, commentCount);
    article.appendChild(commentsPanel);

    let commentsLoaded = false;
    commentBtn.addEventListener('click', async () => {
        if (post.is_paid_locked) {
            if (typeof openPaidPostUnlockModal === 'function') {
                openPaidPostUnlockModal(post, (unlockedPost) => {
                    article.replaceWith(createPostElement(unlockedPost));
                });
            } else {
                showToast('Izohlarni ko\'rish uchun avval pullik postni oching');
            }
            return;
        }
        const isHidden = commentsPanel.classList.toggle('hidden');
        if (!isHidden && !commentsLoaded) {
            commentsLoaded = true;
            await fetchAndRenderComments(post.id, commentsPanel, commentCount);
        }
    });

    return article;
}

function togglePostEditBox(article, post) {
    const existing = article.querySelector('.post-edit-box');
    if (existing) {
        existing.remove();
        return;
    }

    const box = document.createElement('form');
    box.className = 'post-edit-box';

    const textarea = document.createElement('textarea');
    textarea.rows = 3;
    textarea.maxLength = 2000;
    textarea.value = post.content || '';

    const controls = document.createElement('div');
    controls.className = 'edit-actions';

    let removeImgChk = null;
    if (post.image_path) {
        const lbl = document.createElement('label');
        lbl.className = 'checkbox-inline';
        removeImgChk = document.createElement('input');
        removeImgChk.type = 'checkbox';
        const span = document.createElement('span');
        span.textContent = 'Rasmni olib tashlash';
        lbl.append(removeImgChk, span);
        controls.appendChild(lbl);
    }

    const btnWrap = document.createElement('div');
    btnWrap.className = 'post-owner-actions';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'btn btn-ghost btn-sm';
    cancelBtn.textContent = 'Bekor';
    cancelBtn.addEventListener('click', () => box.remove());

    const saveBtn = document.createElement('button');
    saveBtn.type = 'submit';
    saveBtn.className = 'btn btn-primary btn-sm';
    saveBtn.textContent = 'Saqlash';

    btnWrap.append(cancelBtn, saveBtn);
    controls.appendChild(btnWrap);
    box.append(textarea, controls);

    const actionsEl = article.querySelector('.post-actions');
    article.insertBefore(box, actionsEl);

    box.addEventListener('submit', async (e) => {
        e.preventDefault();
        saveBtn.disabled = true;
        try {
            const payload = {
                post_id: post.id,
                content: textarea.value.trim(),
                remove_image: removeImgChk ? removeImgChk.checked : false,
            };
            const res = await apiFetch('posts.php?action=update', {
                method: 'POST',
                body: JSON.stringify(payload),
            });
            article.replaceWith(createPostElement(res.post));
            showToast('Post yangilandi');
        } catch (err) {
            showToast(err.message);
            saveBtn.disabled = false;
        }
    });
}

function createCommentsPanel(postId, commentCountEl) {
    const panel = document.createElement('div');
    panel.className = 'comments-panel hidden';

    const list = document.createElement('div');
    list.className = 'comments-list';

    const replyBanner = document.createElement('div');
    replyBanner.className = 'chat-reply-banner hidden';
    const replyLabel = document.createElement('span');
    replyLabel.className = 'muted';
    const cancelReply = document.createElement('button');
    cancelReply.type = 'button';
    cancelReply.className = 'btn btn-ghost btn-xs';
    cancelReply.textContent = '×';
    replyBanner.append(replyLabel, cancelReply);

    let activeParentId = null;
    const setReplyTarget = (comment) => {
        activeParentId = comment.id;
        replyLabel.textContent = `↩ @${comment.username} izohiga javob`;
        replyBanner.classList.remove('hidden');
        input.focus();
    };
    const clearReplyTarget = () => {
        activeParentId = null;
        replyBanner.classList.add('hidden');
    };
    cancelReply.onclick = clearReplyTarget;
    panel._setReplyHandler = setReplyTarget;

    const form = document.createElement('form');
    form.className = 'comment-form';
    form.style.position = 'relative';

    const input = document.createElement('input');
    input.type = 'text';
    input.placeholder = 'Izoh yozing... (yoki ||spoiler||)';
    input.maxLength = 1000;

    if (typeof createStickerPopover === 'function') {
        const sBtn = document.createElement('button');
        sBtn.type = 'button';
        sBtn.className = 'btn btn-ghost btn-sm icon-btn';
        sBtn.appendChild(createUiIcon('smile'));
        sBtn.title = 'Stiker';
        sBtn.setAttribute('aria-label', 'Stiker');
        const sPop = createStickerPopover(async (st) => {
            try {
                const payload = { post_id: postId, content: '', sticker_code: st.code };
                if (activeParentId) payload.parent_comment_id = activeParentId;
                const res = await apiFetch('comments.php', { method: 'POST', body: JSON.stringify(payload) });
                commentCountEl.textContent = String(res.comments_count);
                clearReplyTarget();
                await fetchAndRenderComments(postId, panel, commentCountEl);
            } catch (err) {
                showToast(err.message);
            }
        });
        sBtn.onclick = () => sPop.classList.toggle('hidden');
        form.append(sBtn, sPop);
    }

    const submitBtn = document.createElement('button');
    submitBtn.type = 'submit';
    submitBtn.className = 'btn btn-primary btn-sm';
    submitBtn.textContent = 'Yuborish';

    form.append(input, submitBtn);
    if (!isFeatureOn('comments_enabled')) {
        form.classList.add('hidden');
        const note = document.createElement('p');
        note.className = 'muted';
        note.style.fontSize = '0.82rem';
        note.textContent = 'Izoh qoldirish administrator tomonidan vaqtincha o\'chirilgan.';
        panel.append(list, note);
        return panel;
    }
    panel.append(list, replyBanner, form);

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const content = input.value.trim();
        if (!content) return;

        submitBtn.disabled = true;
        try {
            const payload = { post_id: postId, content };
            if (activeParentId) payload.parent_comment_id = activeParentId;
            const res = await apiFetch('comments.php', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            commentCountEl.textContent = String(res.comments_count);
            input.value = '';
            clearReplyTarget();
            await fetchAndRenderComments(postId, panel, commentCountEl);
        } catch (err) {
            showToast(err.message);
        } finally {
            submitBtn.disabled = false;
        }
    });

    return panel;
}

async function fetchAndRenderComments(postId, panel, commentCountEl) {
    const list = panel.querySelector('.comments-list');
    list.textContent = '';

    const loading = document.createElement('p');
    loading.className = 'muted';
    loading.textContent = 'Izohlar yuklanmoqda...';
    list.appendChild(loading);

    try {
        const res = await apiFetch(`comments.php?post_id=${postId}`);
        list.textContent = '';

        const comments = Array.isArray(res.comments) ? res.comments : [];
        if (comments.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'muted empty-comments-note';
            empty.textContent = 'Hozircha izohlar yo\'q.';
            list.appendChild(empty);
            return;
        }

        comments.forEach((comment) => {
            list.appendChild(createCommentItem(comment, commentCountEl, panel._setReplyHandler));
        });
    } catch (err) {
        list.textContent = '';
        showToast(err.message);
    }
}

function createCommentItem(comment, commentCountEl, onReplyClick = null) {
    const item = document.createElement('div');
    item.className = `comment-item${comment.parent_comment_id ? ' comment-reply' : ''}`;

    const top = document.createElement('div');
    top.className = 'comment-top';

    const author = document.createElement('a');
    author.className = 'comment-author';
    author.href = `profile.html?username=${encodeURIComponent(comment.username)}`;
    author.textContent = `@${comment.username}`;

    const right = document.createElement('div');
    right.className = 'comment-meta-right';

    const time = document.createElement('span');
    time.className = 'comment-time';
    time.textContent = formatDate(comment.created_at) + (comment.updated_at ? ' (tahrirlangan)' : '');
    right.appendChild(time);

    if (onReplyClick) {
        const repLink = document.createElement('button');
        repLink.type = 'button';
        repLink.className = 'btn btn-ghost btn-xs';
        repLink.append(createUiIcon('reply', 'ui-icon-xs'), document.createTextNode('Javob'));
        repLink.onclick = () => onReplyClick(comment);
        right.appendChild(repLink);
    }

    const body = document.createElement('p');
    body.className = 'comment-body';
    if (comment.content) {
        renderRichText(body, comment.content);
    }
    let stickerNode = null;
    if (comment.sticker && typeof createStickerNode === 'function') {
        stickerNode = createStickerNode(comment.sticker);
    }

    if (comment.is_owner) {
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn btn-ghost btn-xs';
        editBtn.textContent = 'Tahrir';
        right.appendChild(editBtn);

        editBtn.addEventListener('click', async () => {
            const nextText = await window.miloModal.prompt({
                title: 'Izohni tahrirlash',
                defaultValue: comment.content || '',
                multiline: true,
                required: true,
                maxLength: 1000,
                confirmLabel: 'Saqlash',
                icon: 'edit',
            });
            if (nextText === null) return;
            const trimmed = nextText.trim();
            if (!trimmed) {
                showToast('Izoh bo\'sh bo\'lmasligi kerak');
                return;
            }
            apiFetch('comments.php?action=update', {
                method: 'POST',
                body: JSON.stringify({ comment_id: comment.id, content: trimmed }),
            })
                .then((res) => {
                    comment.content = res.comment.content;
                    renderRichText(body, res.comment.content);
                    time.textContent = formatDate(res.comment.created_at) + ' (tahrirlangan)';
                    showToast('Izoh yangilandi');
                })
                .catch((err) => showToast(err.message));
        });
    } else {
        const repBtn = document.createElement('button');
        repBtn.type = 'button';
        repBtn.className = 'btn btn-ghost btn-xs icon-btn';
        repBtn.appendChild(createUiIcon('flag', 'ui-icon-xs'));
        repBtn.title = 'Shikoyat';
        repBtn.onclick = () => submitReportPrompt('comment', comment.id);
        right.appendChild(repBtn);
    }

    if (comment.can_delete) {
        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn btn-ghost btn-xs btn-danger-text icon-btn';
        delBtn.appendChild(createUiIcon('x', 'ui-icon-xs'));
        delBtn.title = 'O\'chirish';
        right.appendChild(delBtn);

        delBtn.addEventListener('click', async () => {
            delBtn.disabled = true;
            try {
                const res = await apiFetch('comments.php?action=delete', {
                    method: 'POST',
                    body: JSON.stringify({ comment_id: comment.id }),
                });
                item.remove();
                if (commentCountEl) {
                    commentCountEl.textContent = String(res.comments_count);
                }
                showToast('Izoh o\'chirildi');
            } catch (err) {
                showToast(err.message);
                delBtn.disabled = false;
            }
        });
    }

    top.append(author, right);
    item.append(top);
    if (comment.content) item.appendChild(body);
    if (stickerNode) item.appendChild(stickerNode);
    return item;
}

/* ---------------- Kiruvchi qo'ng'iroqlarni kuzatish ---------------- */

let incomingCallPollTimer = null;
let callToneTimer = null;
let callToneCtx = null;
let callToneMode = '';

function stopWebCallTone() {
    callToneMode = '';
    if (callToneTimer) {
        clearInterval(callToneTimer);
        callToneTimer = null;
    }
}

function playTonePulse(freqs, durationMs, gainAmount = 0.08) {
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;
        if (!callToneCtx) {
            callToneCtx = new AudioCtx();
        }
        if (callToneCtx.state === 'suspended') {
            callToneCtx.resume().catch(() => {});
        }
        const now = callToneCtx.currentTime;
        const dur = durationMs / 1000;
        const master = callToneCtx.createGain();
        master.gain.setValueAtTime(0.0001, now);
        master.gain.exponentialRampToValueAtTime(gainAmount, now + 0.025);
        master.gain.setValueAtTime(gainAmount, Math.max(now + 0.03, now + dur - 0.04));
        master.gain.exponentialRampToValueAtTime(0.0001, now + dur);
        master.connect(callToneCtx.destination);

        freqs.forEach((hz) => {
            const osc = callToneCtx.createOscillator();
            osc.type = 'sine';
            osc.frequency.setValueAtTime(hz, now);
            osc.connect(master);
            osc.start(now);
            osc.stop(now + dur);
        });
    } catch {
        // Web Audio bloklangan bo'lsa jim o'tkazish
    }
}

function startWebCallTone(mode) {
    if (callToneMode === mode && callToneTimer) return;
    stopWebCallTone();
    callToneMode = mode;

    const triggerCycle = () => {
        if (!callToneMode) return;
        if (callToneMode === 'ringback') {
            playTonePulse([425], 900, 0.06);
        } else {
            playTonePulse([440, 480], 350, 0.08);
            setTimeout(() => {
                if (callToneMode === 'incoming') {
                    playTonePulse([440, 480], 350, 0.08);
                }
            }, 500);
        }
    };

    const unlockResume = () => {
        if (callToneCtx && callToneCtx.state === 'suspended') {
            callToneCtx.resume().then(() => triggerCycle()).catch(() => {});
        }
    };
    window.addEventListener('pointerdown', unlockResume, { once: true, passive: true });
    window.addEventListener('keydown', unlockResume, { once: true, passive: true });

    triggerCycle();
    callToneTimer = setInterval(triggerCycle, mode === 'ringback' ? 3200 : 2600);
}

function setupIncomingCallPolling() {
    if (document.body.dataset.page === 'call') return;

    const pollIncoming = async () => {
        try {
            const res = await apiFetch('rtc.php?action=incoming_calls');
            const calls = Array.isArray(res.calls) ? res.calls : [];
            renderIncomingCallBanner(calls[0] || null);
        } catch {
            // Jim o'tkazish
        }
    };

    pollIncoming();
    clearInterval(incomingCallPollTimer);
    incomingCallPollTimer = setInterval(pollIncoming, 3000);
    window.addEventListener('pagehide', stopWebCallTone);
}

function renderIncomingCallBanner(call) {
    let banner = document.getElementById('incomingCallBanner');
    if (!call) {
        stopWebCallTone();
        if (banner) banner.remove();
        return;
    }

    if (banner && Number(banner.dataset.callId) === call.id) {
        startWebCallTone('incoming');
        return;
    }
    if (banner) banner.remove();
    startWebCallTone('incoming');

    banner = document.createElement('div');
    banner.id = 'incomingCallBanner';
    banner.className = 'card incoming-call-banner';
    banner.dataset.callId = String(call.id);

    const title = document.createElement('strong');
    title.style.display = 'inline-flex';
    title.style.alignItems = 'center';
    title.style.gap = '7px';
    title.append(
        createUiIcon(call.call_type === 'audio' ? 'phone' : 'video', 'ui-icon-sm'),
        document.createTextNode(`${call.call_type === 'audio' ? 'Audio' : 'Video'} qo'ng'iroq: @${call.caller_username}`)
    );

    const btnRow = document.createElement('div');
    btnRow.className = 'rtc-controls';

    const acceptBtn = document.createElement('button');
    acceptBtn.type = 'button';
    acceptBtn.className = 'btn btn-primary btn-sm';
    acceptBtn.textContent = 'Javob berish';
    acceptBtn.onclick = () => {
        stopWebCallTone();
        const url = `call.html?call_id=${call.id}&role=callee&type=${encodeURIComponent(call.call_type)}&peer=${encodeURIComponent(call.caller_username)}&peer_id=${call.caller_id}`;
        window.location.href = url;
    };

    const rejectBtn = document.createElement('button');
    rejectBtn.type = 'button';
    rejectBtn.className = 'btn btn-danger btn-sm';
    rejectBtn.textContent = 'Rad etish';
    rejectBtn.onclick = async () => {
        stopWebCallTone();
        try {
            await apiFetch('rtc.php?action=call_status', {
                method: 'POST',
                body: JSON.stringify({ call_id: call.id, status: 'rejected' }),
            });
        } catch {
            // Davom etish
        }
        banner.remove();
    };

    btnRow.append(acceptBtn, rejectBtn);
    banner.append(title, btnRow);
    document.body.appendChild(banner);
}

function openVideoTheater(src, startTime = 0) {
    if (!src) return;
    const prev = document.getElementById('videoTheaterBackdrop');
    if (prev) prev.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'videoTheaterBackdrop';
    backdrop.className = 'video-theater-backdrop';

    const box = document.createElement('div');
    box.className = 'video-theater-box';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'video-theater-close';
    closeBtn.setAttribute('aria-label', 'Yopish');
    closeBtn.appendChild(createUiIcon('x', 'ui-icon-sm'));

    const vid = document.createElement('video');
    vid.src = src;
    vid.controls = true;
    vid.autoplay = true;
    vid.playsInline = true;
    vid.onloadedmetadata = () => {
        if (startTime > 0 && Number.isFinite(startTime)) {
            try { vid.currentTime = startTime; } catch { /* ignore */ }
        }
    };

    const cleanup = () => {
        vid.pause();
        backdrop.remove();
        document.removeEventListener('keydown', onKey);
    };
    const onKey = (e) => {
        if (e.key === 'Escape') cleanup();
    };
    closeBtn.addEventListener('click', cleanup);
    backdrop.addEventListener('click', (e) => {
        if (e.target === backdrop) cleanup();
    });
    document.addEventListener('keydown', onKey);

    box.append(vid, closeBtn);
    backdrop.appendChild(box);
    document.body.appendChild(backdrop);
}

/* ---------------- WebRTC 1-on-1 Audio/Video Qo'ng'iroq (call.html) ---------------- */

async function initCallPage() {
    if (!getToken()) {
        window.location.replace('login.html');
        return;
    }

    try {
        const me = await apiFetch('auth.php?action=me');
        state.me = me.user;
        state.siteFlags = (me.site_flags && typeof me.site_flags === 'object') ? me.site_flags : {};
        window.__miloSiteFlags = state.siteFlags;
    } catch {
        clearSession();
        window.location.replace('login.html');
        return;
    }
    if (!isFeatureOn('calls_enabled')) {
        renderDisabledFeaturePage('.rtc-stage-wrap', 'Qo\'ng\'iroqlar o\'chirilgan', 'Administrator audio va video qo\'ng\'iroqlar bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const params = new URLSearchParams(window.location.search);
    const role = params.get('role') || 'caller';
    const callType = params.get('type') === 'audio' ? 'audio' : 'video';
    const targetUserId = Number(params.get('user_id') || 0);
    let callId = Number(params.get('call_id') || 0);
    let peerId = Number(params.get('peer_id') || targetUserId);
    const peerName = params.get('peer') || 'foydalanuvchi';

    const peerNameEl = document.getElementById('callPeerName');
    const statusEl = document.getElementById('callStatusText');
    const timerEl = document.getElementById('callTimer');
    const localVideo = document.getElementById('localVideo');
    const remoteVideo = document.getElementById('remoteVideo');
    let remoteAudio = document.getElementById('remoteAudio');
    if (!remoteAudio) {
        remoteAudio = document.createElement('audio');
        remoteAudio.autoplay = true;
        remoteAudio.playsInline = true;
    }
    const unlockAudioBtn = document.getElementById('unlockAudioBtn');
    const audioHolder = document.getElementById('audioCallAvatar');
    const audioPeerInitial = document.getElementById('audioPeerInitial');
    const muteBtn = document.getElementById('muteAudioBtn');
    const videoBtn = document.getElementById('toggleVideoBtn');
    const shareScreenBtn = document.getElementById('shareScreenBtn');
    const hangupBtn = document.getElementById('hangupBtn');

    peerNameEl.textContent = `@${peerName}`;
    audioPeerInitial.textContent = peerName.slice(0, 1).toUpperCase();
    if (callType === 'audio') {
        audioHolder.classList.remove('hidden');
        localVideo.classList.add('hidden');
        videoBtn.classList.add('hidden');
        if (shareScreenBtn) shareScreenBtn.classList.add('hidden');
    }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof RTCPeerConnection === 'undefined') {
        statusEl.textContent = 'Brauzeringiz WebRTC/kamera ulanishini qo\'llamaydi (HTTPS yoki 127.0.0.1 kerak)';
        return;
    }

    let localStream = null;
    try {
        localStream = await navigator.mediaDevices.getUserMedia({
            audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
            video: callType === 'video' ? { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' } : false,
        });
        localVideo.srcObject = localStream;
        localVideo.play().catch(() => {});
    } catch (err) {
        statusEl.textContent = `Kamera/mikrofonga ruxsat berilmadi: ${err.message}`;
        return;
    }

    const callFsBtn = document.getElementById('callFullscreenBtn');
    const callStage = document.querySelector('.call-stage-fullscreen');
    if (callFsBtn && callStage) {
        callFsBtn.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else if (callStage.requestFullscreen) {
                    await callStage.requestFullscreen();
                }
            } catch {
                // Fullscreen ruxsati berilmasa e'tiborsiz
            }
        });
    }

    let pc = null;
    let screenStream = null;
    let remoteStream = new MediaStream();
    let pollTimer = null;
    let timerInterval = null;
    let callSeconds = 0;
    let lastSignalId = 0;
    let offerHandled = false;
    let answerHandled = false;
    let ended = false;
    const pendingIce = [];

    const attachAndPlayRemoteMedia = async (allowMuteFallback = true) => {
        if (!remoteStream || remoteStream.getTracks().length === 0) return;
        if (callType === 'audio') {
            remoteVideo.muted = true;
            remoteAudio.srcObject = remoteStream;
            remoteAudio.muted = false;
            remoteAudio.volume = 1;
            try {
                await remoteAudio.play();
                if (unlockAudioBtn) unlockAudioBtn.classList.add('hidden');
            } catch {
                if (unlockAudioBtn) unlockAudioBtn.classList.remove('hidden');
                showToast('Ovozni eshitish uchun «🔊 Ovozni yoqish» tugmasini bosing');
            }
        } else {
            remoteAudio.srcObject = null;
            remoteVideo.srcObject = remoteStream;
            remoteVideo.muted = false;
            remoteVideo.volume = 1;
            try {
                await remoteVideo.play();
                if (unlockAudioBtn) unlockAudioBtn.classList.add('hidden');
            } catch {
                if (allowMuteFallback) {
                    remoteVideo.muted = true;
                    remoteVideo.play().catch(() => {});
                }
                if (unlockAudioBtn) unlockAudioBtn.classList.remove('hidden');
                showToast('Ovozni eshitish uchun «🔊 Ovozni yoqish» tugmasini bosing');
            }
        }
    };

    if (unlockAudioBtn) {
        unlockAudioBtn.onclick = () => attachAndPlayRemoteMedia(false);
    }

    const stopMediaAndClose = () => {
        stopWebCallTone();
        clearInterval(pollTimer);
        clearInterval(timerInterval);
        remoteVideo.srcObject = null;
        remoteAudio.srcObject = null;
        remoteStream.getTracks().forEach((t) => t.stop());
        if (screenStream) {
            screenStream.getTracks().forEach((t) => t.stop());
            screenStream = null;
        }
        if (localStream) {
            localStream.getTracks().forEach((t) => t.stop());
            localStream = null;
        }
        if (pc) {
            pc.close();
            pc = null;
        }
    };

    const finishCall = async (newStatus = 'ended') => {
        if (ended) return;
        ended = true;
        stopMediaAndClose();
        statusEl.textContent = newStatus === 'rejected' ? 'Qo\'ng\'iroq rad etildi' : 'Qo\'ng\'iroq yakunlandi';
        if (callId > 0) {
            try {
                await apiFetch('rtc.php?action=call_status', {
                    method: 'POST',
                    body: JSON.stringify({ call_id: callId, status: newStatus }),
                });
            } catch {
                // Davom etish
            }
        }
        setTimeout(() => window.location.replace('index.html'), 900);
    };

    const startTimer = () => {
        if (timerInterval) return;
        timerInterval = setInterval(() => {
            callSeconds += 1;
            const mm = String(Math.floor(callSeconds / 60)).padStart(2, '0');
            const ss = String(callSeconds % 60).padStart(2, '0');
            timerEl.textContent = `${mm}:${ss}`;
        }, 1000);
    };

    const createPeer = (iceServers) => {
        pc = new RTCPeerConnection({ iceServers });
        localStream.getTracks().forEach((track) => pc.addTrack(track, localStream));

        pc.ontrack = (event) => {
            stopWebCallTone();
            if (event.track && !remoteStream.getTracks().some((t) => t.id === event.track.id)) {
                remoteStream.addTrack(event.track);
            }
            if (event.streams && event.streams[0]) {
                event.streams[0].getTracks().forEach((t) => {
                    if (!remoteStream.getTracks().some((x) => x.id === t.id)) {
                        remoteStream.addTrack(t);
                    }
                });
            }
            attachAndPlayRemoteMedia(true);
            statusEl.textContent = 'Aloqa o\'rnatildi';
            startTimer();
        };

        pc.onicecandidate = async (event) => {
            if (event.candidate && callId > 0 && peerId > 0) {
                try {
                    await apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'call',
                            channel_id: callId,
                            target_id: peerId,
                            signal_type: 'ice',
                            payload: event.candidate,
                        }),
                    });
                } catch {
                    // ICE xatosini o'tkazish
                }
            }
        };

        pc.onconnectionstatechange = () => {
            if (!pc) return;
            if (pc.connectionState === 'connected') {
                stopWebCallTone();
                statusEl.textContent = 'Jonli aloqa';
                startTimer();
                attachAndPlayRemoteMedia(true);
            } else if (pc.connectionState === 'disconnected') {
                statusEl.textContent = 'Qayta ulanilmoqda...';
            } else if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                finishCall('ended');
            }
        };
    };

    const flushIce = async () => {
        while (pendingIce.length > 0 && pc && pc.remoteDescription) {
            const c = pendingIce.shift();
            try {
                await pc.addIceCandidate(new RTCIceCandidate(c));
            } catch {
                // E'tiborsiz qoldirish
            }
        }
    };

    try {
        if (role === 'caller') {
            if (targetUserId <= 0) {
                statusEl.textContent = 'Foydalanuvchi ID ko\'rsatilmagan';
                stopMediaAndClose();
                return;
            }
            statusEl.textContent = 'Chaqirilmoqda...';
            startWebCallTone('ringback');
            const started = await apiFetch('rtc.php?action=call_start', {
                method: 'POST',
                body: JSON.stringify({ callee_id: targetUserId, call_type: callType }),
            });
            callId = started.call.id;
            peerId = started.call.callee_id;
            peerNameEl.textContent = `@${started.call.callee_username}`;

            createPeer(started.ice_servers || []);
            const offer = await pc.createOffer({
                offerToReceiveAudio: true,
                offerToReceiveVideo: callType === 'video',
            });
            await pc.setLocalDescription(offer);
            await apiFetch('rtc.php?action=signal', {
                method: 'POST',
                body: JSON.stringify({
                    channel_type: 'call',
                    channel_id: callId,
                    target_id: peerId,
                    signal_type: 'offer',
                    payload: offer,
                }),
            });
        } else {
            if (callId <= 0) {
                statusEl.textContent = 'Qo\'ng\'iroq ID noto\'g\'ri';
                stopMediaAndClose();
                return;
            }
            statusEl.textContent = 'Ulanmoqda...';
            await apiFetch('rtc.php?action=call_status', {
                method: 'POST',
                body: JSON.stringify({ call_id: callId, status: 'accepted' }),
            });
            const initial = await apiFetch(`rtc.php?action=call_poll&call_id=${callId}&after_id=0`);
            peerId = initial.call.caller_id;
            peerNameEl.textContent = `@${initial.call.caller_username}`;
            createPeer(initial.ice_servers || []);
            await processCallSignals(initial.signals || []);
        }
    } catch (err) {
        statusEl.textContent = err.message;
        stopMediaAndClose();
        return;
    }

    async function processCallSignals(signals) {
        for (const sig of signals) {
            lastSignalId = Math.max(lastSignalId, sig.id);
            let data = null;
            try {
                data = JSON.parse(sig.payload);
            } catch {
                data = null;
            }

            if (sig.signal_type === 'offer' && !offerHandled && data) {
                offerHandled = true;
                await pc.setRemoteDescription(new RTCSessionDescription(data));
                await flushIce();
                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);
                await apiFetch('rtc.php?action=signal', {
                    method: 'POST',
                    body: JSON.stringify({
                        channel_type: 'call',
                        channel_id: callId,
                        target_id: peerId,
                        signal_type: 'answer',
                        payload: answer,
                    }),
                });
            } else if (sig.signal_type === 'answer' && !answerHandled && data) {
                answerHandled = true;
                stopWebCallTone();
                await pc.setRemoteDescription(new RTCSessionDescription(data));
                await flushIce();
            } else if (sig.signal_type === 'ice' && data) {
                if (pc && pc.remoteDescription) {
                    try {
                        await pc.addIceCandidate(new RTCIceCandidate(data));
                    } catch {
                        // O'tkazish
                    }
                } else {
                    pendingIce.push(data);
                }
            } else if (sig.signal_type === 'hangup') {
                await finishCall((data && data.status) || 'ended');
                return;
            }
        }
    }

    pollTimer = setInterval(async () => {
        if (ended || callId <= 0) return;
        try {
            const res = await apiFetch(`rtc.php?action=call_poll&call_id=${callId}&after_id=${lastSignalId}`);
            if (['rejected', 'ended', 'missed'].includes(res.call.status)) {
                await finishCall(res.call.status);
                return;
            }
            if (res.call.status === 'accepted' && role === 'caller' && callSeconds === 0) {
                stopWebCallTone();
                statusEl.textContent = 'Ulanmoqda...';
            }
            await processCallSignals(res.signals || []);
        } catch {
            // Davom etish
        }
    }, 1000);

    muteBtn.onclick = () => {
        if (!localStream) return;
        const track = localStream.getAudioTracks()[0];
        if (!track) return;
        track.enabled = !track.enabled;
        muteBtn.replaceChildren(
            createUiIcon(track.enabled ? 'mic' : 'mic-off', 'ui-icon-xs'),
            document.createTextNode(track.enabled ? 'Ovoz yoqiq' : 'Ovoz o\'chiq')
        );
    };

    videoBtn.onclick = () => {
        if (!localStream) return;
        const track = localStream.getVideoTracks()[0];
        if (!track) return;
        track.enabled = !track.enabled;
        videoBtn.replaceChildren(
            createUiIcon(track.enabled ? 'video' : 'video-off', 'ui-icon-xs'),
            document.createTextNode(track.enabled ? 'Kamera yoqiq' : 'Kamera o\'chiq')
        );
    };

    if (shareScreenBtn) {
        const stopScreenShare = async () => {
            if (screenStream) {
                screenStream.getTracks().forEach((t) => t.stop());
                screenStream = null;
            }
            const camTrack = localStream ? localStream.getVideoTracks()[0] : null;
            if (pc && camTrack) {
                const sender = pc.getSenders().find((s) => s.track && s.track.kind === 'video');
                if (sender) await sender.replaceTrack(camTrack);
            }
            localVideo.srcObject = localStream;
            shareScreenBtn.classList.remove('recording-active');
            shareScreenBtn.replaceChildren(createUiIcon('screen', 'ui-icon-xs'), document.createTextNode('Ekran ulashish'));
        };

        shareScreenBtn.onclick = async () => {
            if (screenStream) {
                await stopScreenShare();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
                showToast('Brauzer ekran ulashishni qo\'llamaydi');
                return;
            }
            try {
                screenStream = await navigator.mediaDevices.getDisplayMedia({ video: true });
                const screenTrack = screenStream.getVideoTracks()[0];
                if (pc && screenTrack) {
                    const sender = pc.getSenders().find((s) => s.track && s.track.kind === 'video');
                    if (sender) await sender.replaceTrack(screenTrack);
                }
                localVideo.srcObject = screenStream;
                shareScreenBtn.classList.add('recording-active');
                shareScreenBtn.replaceChildren(createUiIcon('screen', 'ui-icon-xs'), document.createTextNode('Ekranni to\'xtatish'));
                if (screenTrack) {
                    screenTrack.onended = () => { stopScreenShare(); };
                }
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    hangupBtn.onclick = () => finishCall('ended');

    window.addEventListener('pagehide', () => {
        if (!ended && callId > 0 && getToken()) {
            fetch(`${API_BASE}/rtc.php?action=call_status`, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${getToken()}`,
                },
                body: JSON.stringify({ call_id: callId, status: 'ended' }),
            }).catch(() => {});
        }
        stopMediaAndClose();
    });
}

/* ---------------- WebRTC Jonli Efir (live.html) ---------------- */

async function initLivePage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('live_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Jonli Efir o\'chirilgan', 'Administrator jonli efir va PvP bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const lobbySection = document.getElementById('liveLobbySection');
    const stageSection = document.getElementById('liveStageSection');
    const streamsList = document.getElementById('liveStreamsList');
    const startForm = document.getElementById('startStreamForm');
    const titleInput = document.getElementById('streamTitleInput');
    const modeSelect = document.getElementById('streamModeSelect');
    const durationSelect = document.getElementById('pvpDurationSelect');
    const ticketPriceInput = document.getElementById('streamTicketPriceInput');
    const goalTitleInput = document.getElementById('streamGoalTitleInput');
    const goalTargetInput = document.getElementById('streamGoalTargetInput');
    const liveGoalCard = document.getElementById('liveGoalCard');
    const liveGoalTitleEl = document.getElementById('liveGoalTitle');
    const liveGoalPctBadge = document.getElementById('liveGoalPctBadge');
    const liveGoalFill = document.getElementById('liveGoalFill');
    const liveGoalAmounts = document.getElementById('liveGoalAmounts');
    const liveGoalDonateBtn = document.getElementById('liveGoalDonateBtn');
    if (!isFeatureOn('donations_enabled')) {
        if (ticketPriceInput) ticketPriceInput.classList.add('hidden');
        if (goalTitleInput) goalTitleInput.classList.add('hidden');
        if (goalTargetInput) goalTargetInput.classList.add('hidden');
        if (liveGoalDonateBtn) liveGoalDonateBtn.classList.add('hidden');
    }
    const liveVideo = document.getElementById('liveVideo');
    const liveChallengerVideo = document.getElementById('liveChallengerVideo');
    const liveVideoBox = document.getElementById('liveVideoBox');
    const liveChallengerSlot = document.getElementById('liveChallengerSlot');
    const pvpWaitingOverlay = document.getElementById('pvpWaitingOverlay');
    const pvpVsBadge = document.getElementById('pvpVsBadge');
    const liveHostTag = document.getElementById('liveHostTag');
    const liveChallengerTag = document.getElementById('liveChallengerTag');
    const liveModeBadge = document.getElementById('liveModeBadge');
    const pvpHud = document.getElementById('pvpHud');
    const pvpTeamALabel = document.getElementById('pvpTeamALabel');
    const pvpTeamBLabel = document.getElementById('pvpTeamBLabel');
    const pvpTimerBadge = document.getElementById('pvpTimerBadge');
    const pvpBarHost = document.getElementById('pvpBarHost');
    const pvpBarChallenger = document.getElementById('pvpBarChallenger');
    const pvpResultRow = document.getElementById('pvpResultRow');
    const pvpWinnerBanner = document.getElementById('pvpWinnerBanner');
    const pvpRematchBtn = document.getElementById('pvpRematchBtn');
    const pvpVoteBar = document.getElementById('pvpVoteBar');
    const convertToPvpBtn = document.getElementById('convertToPvpBtn');
    const joinPvpInlineBtn = document.getElementById('joinPvpInlineBtn');
    const leavePvpSeatBtn = document.getElementById('leavePvpSeatBtn');
    const screenShareBtn = document.getElementById('liveScreenShareBtn');
    const assignLiveModBtn = document.getElementById('assignLiveModBtn');
    const saveLiveVodBtn = document.getElementById('saveLiveVodBtn');
    const inviteGuestBtn = document.getElementById('inviteLiveGuestBtn');
    const joinGuestBtn = document.getElementById('joinLiveGuestBtn');
    const leaveGuestBtn = document.getElementById('leaveLiveGuestBtn');
    const stageTitle = document.getElementById('liveStageTitle');
    const stageHost = document.getElementById('liveStageHost');
    const viewersBadge = document.getElementById('liveViewersBadge');
    const endOrLeaveBtn = document.getElementById('endOrLeaveLiveBtn');
    const unmuteBtn = document.getElementById('liveUnmuteBtn');
    const recordLiveBtn = document.getElementById('recordLiveBtn');
    const commentsList = document.getElementById('liveCommentsList');
    const commentForm = document.getElementById('liveCommentForm');
    const commentInput = document.getElementById('liveCommentInput');

    let activeStreamId = 0;
    let activeStreamObj = null;
    let isHost = false;
    let isStreamModerator = false;
    let isChallenger = false;
    let isGuest = false;
    let hostId = 0;
    let challengerId = 0;
    let guestId = 0;
    let connectedChallengerId = 0;
    let localStream = null;
    let liveScreenStream = null;
    let iceServers = [];
    let lastSignalId = 0;
    let lastCommentId = 0;
    let lastGiftId = 0;
    let lastGiftBarKey = '';
    let pollTimer = null;
    const hostPeers = new Map();
    const hostIceQueues = new Map();
    const challengerPeers = new Map();
    const challengerIceQueues = new Map();
    let viewerPc = null;
    const viewerIceQueue = [];
    let viewerChallengerPc = null;
    const viewerChallengerIceQueue = [];

    if (modeSelect && durationSelect) {
        modeSelect.addEventListener('change', () => {
            durationSelect.classList.toggle('hidden', modeSelect.value !== 'pvp');
        });
    }

    const formatClock = (totalSec) => {
        const s = Math.max(0, Number(totalSec || 0));
        const m = Math.floor(s / 60);
        const rem = s % 60;
        return `${String(m).padStart(2, '0')}:${String(rem).padStart(2, '0')}`;
    };

    const acquireBroadcastMedia = async (labelText) => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error('Brauzer WebRTC/kamerani qo\'llamaydi');
        }
        try {
            return await navigator.mediaDevices.getUserMedia({
                audio: true,
                video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' },
            });
        } catch (err) {
            if (err && (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError')) {
                const canvas = document.createElement('canvas');
                canvas.width = 1280;
                canvas.height = 720;
                const ctx = canvas.getContext('2d');
                if (ctx && typeof canvas.captureStream === 'function') {
                    ctx.fillStyle = '#0b0e14';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                    ctx.fillStyle = '#2563eb';
                    ctx.font = 'bold 42px system-ui, sans-serif';
                    ctx.textAlign = 'center';
                    ctx.fillText(`Milo LIVE — @${labelText}`, canvas.width / 2, 340);
                    ctx.fillStyle = '#93a1b8';
                    ctx.font = '24px system-ui, sans-serif';
                    ctx.fillText('Kamera qurilmasi ulanmagan (Namoyish rejimi)', canvas.width / 2, 395);
                    showToast('Kamera topilmadi — namoyish oqimi yoqildi');
                    return canvas.captureStream(5);
                }
            }
            throw err;
        }
    };

    const liveFsBtn = document.getElementById('liveFullscreenBtn');
    if (liveFsBtn && stageSection) {
        liveFsBtn.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement) {
                    await document.exitFullscreen();
                } else if (stageSection.requestFullscreen) {
                    await stageSection.requestFullscreen();
                }
            } catch {
                // Fullscreen rad etilsa jim davom etish
            }
        });
    }

    const liveFitBtn = document.getElementById('liveFitToggleBtn');
    if (liveFitBtn && liveVideoBox) {
        liveFitBtn.addEventListener('click', () => {
            liveVideoBox.classList.toggle('fit-contain');
        });
    }

    const syncLiveGoalUI = (stream) => {
        if (!liveGoalCard || !stream) return;
        const target = Number(stream.goal_target_uzs || 0);
        if (target <= 0) {
            liveGoalCard.classList.add('hidden');
            return;
        }
        const current = Number(stream.goal_current_uzs || 0);
        const pct = Number(stream.goal_percent || 0);
        liveGoalCard.classList.remove('hidden');
        if (liveGoalTitleEl) {
            liveGoalTitleEl.replaceChildren(
                createUiIcon('target', 'ui-icon-xs'),
                document.createTextNode(stream.goal_title || 'Jonli efir maqsadi')
            );
        }
        if (liveGoalPctBadge) liveGoalPctBadge.textContent = current >= target ? 'Bajarildi' : `${pct}%`;
        if (liveGoalFill) liveGoalFill.style.width = `${Math.max(0, Math.min(100, pct))}%`;
        if (liveGoalAmounts) {
            liveGoalAmounts.textContent = `${current.toLocaleString('uz-UZ')} / ${target.toLocaleString('uz-UZ')} so'm`;
        }
        if (liveGoalDonateBtn) {
            liveGoalDonateBtn.classList.toggle('hidden', isHost);
        }
    };

    if (liveGoalDonateBtn) {
        liveGoalDonateBtn.onclick = () => {
            if (!activeStreamObj || typeof openStreamDonateModal !== 'function') return;
            openStreamDonateModal(activeStreamObj, (summary) => {
                if (activeStreamObj && summary) {
                    activeStreamObj.goal_current_uzs = summary.goal_current_uzs;
                    activeStreamObj.goal_target_uzs = summary.goal_target_uzs;
                    activeStreamObj.goal_percent = summary.goal_percent;
                    syncLiveGoalUI(activeStreamObj);
                }
            });
        };
    }

    const syncPvpStageUI = (stream) => {
        if (!stream) return;
        activeStreamObj = stream;
        hostId = Number(stream.host_id || 0);
        challengerId = Number(stream.challenger_id || 0);
        guestId = Number(stream.guest_id || 0);
        isHost = Number(stream.host_id || 0) === Number(me.id);
        isStreamModerator = Boolean(stream.is_moderator);
        isGuest = Boolean(stream.is_guest);
        syncLiveGoalUI(stream);
        const isPvp = stream.stream_mode === 'pvp';
        const hasGuestSlot = !isPvp && guestId > 0;
        const showSplit = isPvp || hasGuestSlot;
        const coLabel = hasGuestSlot ? `@${stream.guest_username || 'mehmon'} (Mehmon)` : `@${stream.challenger_username || 'raqib'}`;

        if (liveModeBadge) liveModeBadge.classList.toggle('hidden', !isPvp);
        if (liveVideoBox) liveVideoBox.classList.toggle('pvp-split', showSplit);
        if (pvpVsBadge) pvpVsBadge.classList.toggle('hidden', !isPvp);
        if (liveChallengerSlot) liveChallengerSlot.classList.toggle('hidden', !showSplit);
        if (liveHostTag) {
            liveHostTag.classList.toggle('hidden', !showSplit);
            liveHostTag.textContent = `@${stream.host_username || 'host'}`;
        }
        if (liveChallengerTag) {
            liveChallengerTag.classList.toggle('hidden', !showSplit || (!challengerId && !guestId));
            liveChallengerTag.textContent = (challengerId > 0 || guestId > 0) ? coLabel : '@raqib';
        }
        if (pvpWaitingOverlay) {
            pvpWaitingOverlay.classList.toggle('hidden', !isPvp || challengerId > 0);
        }

        if (pvpHud) {
            pvpHud.classList.toggle('hidden', !isPvp);
            if (isPvp) {
                const hScore = Number(stream.host_score || 0);
                const cScore = Number(stream.challenger_score || 0);
                if (pvpTeamALabel) pvpTeamALabel.textContent = `@${stream.host_username || 'host'} — ${hScore}`;
                if (pvpTeamBLabel) {
                    const bName = challengerId > 0 ? `@${stream.challenger_username || 'raqib'}` : 'Raqib kutilmoqda';
                    pvpTeamBLabel.textContent = `${bName} — ${cScore}`;
                }
                const total = hScore + cScore;
                const hostPct = total === 0 ? 50 : Math.min(90, Math.max(10, Math.round((hScore / total) * 100)));
                if (pvpBarHost) pvpBarHost.style.width = `${hostPct}%`;
                if (pvpBarChallenger) pvpBarChallenger.style.width = `${100 - hostPct}%`;

                if (pvpTimerBadge) {
                    if (stream.pvp_status === 'active') {
                        pvpTimerBadge.textContent = formatClock(stream.remaining_sec);
                    } else if (stream.pvp_status === 'finished') {
                        pvpTimerBadge.textContent = 'Raund tugadi';
                    } else {
                        pvpTimerBadge.textContent = 'Kutilmoqda';
                    }
                }

                const isFinished = stream.pvp_status === 'finished';
                if (pvpResultRow && pvpWinnerBanner) {
                    pvpResultRow.classList.toggle('hidden', !isFinished && !(isHost || isChallenger) || (stream.pvp_status === 'waiting'));
                    if (isFinished) {
                        if (stream.pvp_winner === 'host') {
                            pvpWinnerBanner.replaceChildren(createUiIcon('trophy', 'ui-icon-xs'), document.createTextNode(`@${stream.host_username} g'olib bo'ldi (+15 Karma)`));
                        } else if (stream.pvp_winner === 'challenger') {
                            pvpWinnerBanner.replaceChildren(createUiIcon('trophy', 'ui-icon-xs'), document.createTextNode(`@${stream.challenger_username || 'raqib'} g'olib bo'ldi (+15 Karma)`));
                        } else {
                            pvpWinnerBanner.textContent = 'Durrang natija';
                        }
                    } else if (stream.pvp_status === 'active') {
                        pvpWinnerBanner.replaceChildren(createUiIcon('swords', 'ui-icon-xs'), document.createTextNode('Jonli PvP raundi ketmoqda'));
                    }
                }
                if (pvpRematchBtn) {
                    pvpRematchBtn.classList.toggle('hidden', !(isHost || isChallenger) || challengerId <= 0 || stream.pvp_status === 'waiting');
                }
            }
        }

        if (pvpVoteBar) {
            const canVote = isPvp && stream.pvp_status === 'active' && !isHost && !isChallenger;
            pvpVoteBar.classList.toggle('hidden', !canVote);
        }
        if (convertToPvpBtn) {
            convertToPvpBtn.classList.toggle('hidden', !(isHost && stream.stream_mode === 'solo'));
        }
        if (joinPvpInlineBtn) {
            joinPvpInlineBtn.classList.toggle('hidden', !(!isHost && !isChallenger && isPvp && challengerId <= 0));
        }
        if (leavePvpSeatBtn) {
            leavePvpSeatBtn.classList.toggle('hidden', !isChallenger);
        }
        if (screenShareBtn) {
            screenShareBtn.classList.toggle('hidden', !(isHost || isChallenger || isGuest));
        }
        if (assignLiveModBtn) {
            assignLiveModBtn.classList.toggle('hidden', !isHost);
        }
        if (saveLiveVodBtn) {
            saveLiveVodBtn.classList.toggle('hidden', !isHost);
        }
        if (inviteGuestBtn) {
            inviteGuestBtn.classList.toggle('hidden', !(isHost && !isPvp));
        }
        if (joinGuestBtn) {
            joinGuestBtn.classList.toggle('hidden', !(!isHost && !isChallenger && !isGuest && !isPvp && guestId <= 0));
        }
        if (leaveGuestBtn) {
            leaveGuestBtn.classList.toggle('hidden', !(!isPvp && guestId > 0 && (isHost || isGuest)));
            leaveGuestBtn.textContent = isHost ? 'Mehmonni uzish' : 'Mehmonlikdan chiqish';
        }
        if (stageHost) {
            const scrBadge = stream.screen_sharing ? ' • 🖥 Ekran' : '';
            stageHost.textContent = (isPvp && challengerId > 0
                ? `@${stream.host_username} vs @${stream.challenger_username}`
                : (hasGuestSlot ? `@${stream.host_username} & @${stream.guest_username}` : `@${stream.host_username}${isHost ? ' (Efir egasi)' : ''}`)) + scrBadge;
        }
        if (endOrLeaveBtn) {
            endOrLeaveBtn.textContent = isHost ? 'Efirni tugatish' : 'Efirdan chiqish';
        }
        const giftBarKey = `${stream.id}:${stream.stream_mode}:${challengerId}:${isHost ? 1 : 0}:${isChallenger ? 1 : 0}`;
        if (typeof renderLiveGiftBar === 'function' && giftBarKey !== lastGiftBarKey) {
            lastGiftBarKey = giftBarKey;
            renderLiveGiftBar({
                stream,
                isHost,
                isChallenger,
                onGiftSent: (res) => {
                    if (res.gift) {
                        lastGiftId = Math.max(lastGiftId, Number(res.gift.id || 0));
                        if (typeof triggerLiveGiftBurst === 'function') triggerLiveGiftBurst(res.gift);
                    }
                    if (res.stream) syncPvpStageUI(res.stream);
                },
            });
        }
    };

    const loadStreams = async () => {
        streamsList.replaceChildren(createSkeletonRows(2));
        try {
            const res = await apiFetch('rtc.php?action=streams');
            streamsList.textContent = '';
            const list = Array.isArray(res.streams) ? res.streams : [];
            if (list.length === 0) {
                streamsList.appendChild(createEmptyState({
                    icon: 'video',
                    title: 'Faol jonli efirlar yo\'q',
                    subtitle: 'Yuqoridagi forma orqali solo efir yoki 1v1 PvP jang boshlang.',
                    compact: true,
                }));
                return;
            }
            list.forEach((s) => {
                const row = document.createElement('div');
                row.className = 'admin-row';

                const info = document.createElement('div');
                const t = document.createElement('strong');
                t.style.display = 'inline-flex';
                t.style.alignItems = 'center';
                t.style.gap = '6px';
                if (Number(s.ticket_price_uzs || 0) > 0) {
                    t.appendChild(createUiIcon(s.is_ticket_locked ? 'lock' : 'ticket', 'ui-icon-xs'));
                }
                if (s.stream_mode === 'pvp') {
                    t.appendChild(createUiIcon('swords', 'ui-icon-xs'));
                }
                t.appendChild(document.createTextNode(s.title));
                const sub = document.createElement('div');
                sub.className = 'muted';
                const opp = s.challenger_username ? ` vs @${s.challenger_username} (${s.host_score}:${s.challenger_score})` : (s.stream_mode === 'pvp' ? ' • Raqib kutilmoqda' : '');
                const ticketPart = Number(s.ticket_price_uzs || 0) > 0
                    ? ` • Chipta: ${Number(s.ticket_price_uzs).toLocaleString('uz-UZ')} so'm`
                    : '';
                const goalPart = Number(s.goal_target_uzs || 0) > 0
                    ? ` • ${s.goal_title || 'Maqsad'} (${s.goal_percent || 0}%)`
                    : '';
                sub.textContent = `@${s.host_username}${opp} • ${s.viewers_count} tomoshabin${ticketPart}${goalPart}`;
                info.append(t, sub);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';

                if (s.stream_mode === 'pvp' && !s.challenger_id && Number(s.host_id) !== Number(me.id)) {
                    const pvpBtn = document.createElement('button');
                    pvpBtn.type = 'button';
                    pvpBtn.className = 'btn btn-primary btn-sm';
                    pvpBtn.append(createUiIcon('swords', 'ui-icon-xs'), document.createTextNode('Jangga qo\'shilish'));
                    pvpBtn.onclick = () => {
                        if (s.is_ticket_locked && typeof openStreamTicketModal === 'function') {
                            openStreamTicketModal(s, () => joinStreamAsChallenger(s.id));
                        } else {
                            joinStreamAsChallenger(s.id);
                        }
                    };
                    acts.appendChild(pvpBtn);
                }

                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = s.stream_mode === 'pvp' && !s.challenger_id && Number(s.host_id) !== Number(me.id)
                    ? 'btn btn-secondary btn-sm'
                    : 'btn btn-primary btn-sm';
                if (s.is_ticket_locked) {
                    btn.append(createUiIcon('ticket', 'ui-icon-xs'), document.createTextNode(`Chipta (${Number(s.ticket_price_uzs || 0).toLocaleString('uz-UZ')} so'm)`));
                } else {
                    btn.textContent = 'Tomosha qilish';
                }
                btn.onclick = () => {
                    if (s.is_ticket_locked && typeof openStreamTicketModal === 'function') {
                        openStreamTicketModal(s, () => joinStreamAsViewer(s.id));
                    } else {
                        joinStreamAsViewer(s.id);
                    }
                };
                acts.appendChild(btn);

                row.append(info, acts);
                streamsList.appendChild(row);
            });
        } catch (err) {
            streamsList.replaceChildren(createErrorState({
                title: 'Efirlarni yuklab bo\'lmadi',
                subtitle: err.message,
                onRetry: loadStreams,
                compact: true,
            }));
            showToast(err.message);
        }
    };

    const cleanupChallengerConn = () => {
        if (viewerChallengerPc) {
            viewerChallengerPc.close();
            viewerChallengerPc = null;
        }
        viewerChallengerIceQueue.length = 0;
        connectedChallengerId = 0;
        if (liveChallengerVideo) liveChallengerVideo.srcObject = null;
    };

    const cleanupLiveStage = () => {
        clearInterval(pollTimer);
        pollTimer = null;
        if (window.__liveRecorder && window.__liveRecorder.state === 'recording') {
            try { window.__liveRecorder.stop(); } catch {}
        }
        window.__liveRecorder = null;
        if (recordLiveBtn) {
            recordLiveBtn.classList.remove('recording-active');
            recordLiveBtn.textContent = 'Yozib olish';
        }
        if (localStream) {
            localStream.getTracks().forEach((t) => t.stop());
            localStream = null;
        }
        hostPeers.forEach((pc) => pc.close());
        hostPeers.clear();
        hostIceQueues.clear();
        challengerPeers.forEach((pc) => pc.close());
        challengerPeers.clear();
        challengerIceQueues.clear();
        if (viewerPc) {
            viewerPc.close();
            viewerPc = null;
        }
        viewerIceQueue.length = 0;
        cleanupChallengerConn();
        if (liveScreenStream) {
            liveScreenStream.getTracks().forEach((t) => t.stop());
            liveScreenStream = null;
        }
        liveVideo.srcObject = null;
        activeStreamId = 0;
        activeStreamObj = null;
        isHost = false;
        isChallenger = false;
        isGuest = false;
        hostId = 0;
        challengerId = 0;
        guestId = 0;
        lastSignalId = 0;
        lastCommentId = 0;
        lastGiftId = 0;
        lastGiftBarKey = '';
        if (liveGoalCard) liveGoalCard.classList.add('hidden');
        const giftBarEl = document.getElementById('liveGiftBar');
        if (giftBarEl) giftBarEl.classList.add('hidden');
        const giftOv = document.getElementById('liveGiftOverlay');
        if (giftOv) giftOv.textContent = '';
        stageSection.classList.add('hidden');
        lobbySection.classList.remove('hidden');
        unmuteBtn.classList.add('hidden');
        loadStreams();
    };

    const connectViewerToChallenger = async (targetChallengerId) => {
        if (!targetChallengerId || targetChallengerId <= 0 || connectedChallengerId === targetChallengerId) return;
        cleanupChallengerConn();
        connectedChallengerId = targetChallengerId;

        viewerChallengerPc = new RTCPeerConnection({ iceServers });
        viewerChallengerPc.ontrack = (event) => {
            if (event.streams && event.streams[0] && liveChallengerVideo) {
                liveChallengerVideo.srcObject = event.streams[0];
                liveChallengerVideo.muted = false;
                liveChallengerVideo.play().catch(() => {
                    liveChallengerVideo.muted = true;
                    liveChallengerVideo.play().catch(() => {});
                });
            }
        };
        viewerChallengerPc.onicecandidate = (event) => {
            if (event.candidate && activeStreamId > 0) {
                apiFetch('rtc.php?action=signal', {
                    method: 'POST',
                    body: JSON.stringify({
                        channel_type: 'stream',
                        channel_id: activeStreamId,
                        target_id: targetChallengerId,
                        signal_type: 'ice',
                        payload: event.candidate,
                    }),
                }).catch(() => {});
            }
        };

        await apiFetch('rtc.php?action=signal', {
            method: 'POST',
            body: JSON.stringify({
                channel_type: 'stream',
                channel_id: activeStreamId,
                target_id: targetChallengerId,
                signal_type: 'join',
                payload: { viewer_id: me.id, viewer_username: me.username, role: 'viewer' },
            }),
        }).catch(() => {});
    };

    const appendLiveComment = (c) => {
        const div = document.createElement('div');
        div.className = 'comment-item';
        div.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:6px;';
        const txtWrap = document.createElement('span');
        const author = document.createElement('strong');
        author.textContent = `@${c.username}: `;
        const body = document.createElement('span');
        body.textContent = c.content;
        txtWrap.append(author, body);
        div.appendChild(txtWrap);
        if ((isHost || isStreamModerator) && Number(c.user_id) !== Number(me.id) && activeStreamId > 0) {
            const modActs = document.createElement('span');
            modActs.style.cssText = 'display:inline-flex;gap:3px;flex-shrink:0;';
            const mkModBtn = (lbl, title, fn) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-ghost btn-xs';
                b.style.padding = '2px 5px';
                b.textContent = lbl;
                b.title = title;
                b.onclick = fn;
                return b;
            };
            modActs.append(
                mkModBtn('🔇', 'Chatda ovozini o\'chirish', async () => {
                    try {
                        const r = await apiFetch('rtc.php?action=stream_kick_user', {
                            method: 'POST',
                            body: JSON.stringify({ stream_id: activeStreamId, target_user_id: c.user_id, kind: 'mute' }),
                        });
                        showToast(r.message);
                    } catch (err) { showToast(err.message); }
                }),
                mkModBtn('🚫', 'Efirdan chiqarish', async () => {
                    try {
                        const r = await apiFetch('rtc.php?action=stream_kick_user', {
                            method: 'POST',
                            body: JSON.stringify({ stream_id: activeStreamId, target_user_id: c.user_id, kind: 'kick' }),
                        });
                        showToast(r.message);
                    } catch (err) { showToast(err.message); }
                }),
                mkModBtn('🗑', 'Izohni o\'chirish', async () => {
                    try {
                        await apiFetch('rtc.php?action=stream_delete_comment', {
                            method: 'POST',
                            body: JSON.stringify({ stream_id: activeStreamId, comment_id: c.id }),
                        });
                        div.remove();
                    } catch (err) { showToast(err.message); }
                })
            );
            div.appendChild(modActs);
        }
        commentsList.appendChild(div);
        commentsList.scrollTop = commentsList.scrollHeight;
    };

    startForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (typeof RTCPeerConnection === 'undefined') {
            showToast('Brauzer WebRTC ni qo\'llamaydi');
            return;
        }
        const title = titleInput.value.trim() || 'Jonli efir';
        const streamMode = modeSelect ? modeSelect.value : 'solo';
        const pvpDurationSec = durationSelect ? Number(durationSelect.value || 180) : 180;
        const ticketPriceUzs = ticketPriceInput ? Math.max(0, Number(ticketPriceInput.value || 0)) : 0;
        const goalTitle = goalTitleInput ? goalTitleInput.value.trim() : '';
        const goalTargetUzs = goalTargetInput ? Math.max(0, Number(goalTargetInput.value || 0)) : 0;
        if (ticketPriceUzs > 0 && (ticketPriceUzs < 1000 || ticketPriceUzs > 1000000)) {
            showToast('Chipta narxi 1 000 dan 1 000 000 so\'mgacha bo\'lishi kerak');
            return;
        }
        if ((goalTitle || goalTargetUzs > 0) && (goalTargetUzs < 1000 || goalTargetUzs > 50000000)) {
            showToast('Efir maqsadi summasi 1 000 dan 50 000 000 so\'mgacha bo\'lishi kerak');
            return;
        }
        try {
            localStream = await acquireBroadcastMedia(me.username);
            const res = await apiFetch('rtc.php?action=stream_start', {
                method: 'POST',
                body: JSON.stringify({
                    title,
                    stream_mode: streamMode,
                    pvp_duration_sec: pvpDurationSec,
                    ticket_price_uzs: Math.round(ticketPriceUzs),
                    goal_title: goalTargetUzs > 0 ? (goalTitle || 'Jonli efir maqsadi') : '',
                    goal_target_uzs: Math.round(goalTargetUzs),
                }),
            });
            if (ticketPriceInput) ticketPriceInput.value = '';
            if (goalTitleInput) goalTitleInput.value = '';
            if (goalTargetInput) goalTargetInput.value = '';
            activeStreamId = res.stream.id;
            isHost = true;
            isChallenger = false;
            iceServers = res.ice_servers || [];

            liveVideo.muted = true;
            liveVideo.srcObject = localStream;
            if (liveChallengerVideo) liveChallengerVideo.srcObject = null;
            stageTitle.textContent = res.stream.title;
            viewersBadge.textContent = '0';
            commentsList.textContent = '';

            syncPvpStageUI(res.stream);
            lobbySection.classList.add('hidden');
            stageSection.classList.remove('hidden');
            startLivePolling();
        } catch (err) {
            if (localStream) {
                localStream.getTracks().forEach((t) => t.stop());
                localStream = null;
            }
            showToast(err.message);
        }
    });

    async function joinStreamAsChallenger(streamId) {
        if (typeof RTCPeerConnection === 'undefined') {
            showToast('Brauzer WebRTC ni qo\'llamaydi');
            return;
        }
        try {
            if (activeStreamId === streamId && viewerPc) {
                viewerPc.close();
                viewerPc = null;
                viewerIceQueue.length = 0;
                cleanupChallengerConn();
            }
            if (!localStream) {
                localStream = await acquireBroadcastMedia(me.username);
            }
            const res = await apiFetch('rtc.php?action=stream_join_pvp', {
                method: 'POST',
                body: JSON.stringify({ stream_id: streamId }),
            });
            activeStreamId = res.stream.id;
            isHost = false;
            isChallenger = true;
            iceServers = res.ice_servers || [];

            if (liveChallengerVideo) {
                liveChallengerVideo.muted = true;
                liveChallengerVideo.srcObject = localStream;
            }

            // Challenger connects bidirectionally to Host via viewerPc
            viewerPc = new RTCPeerConnection({ iceServers });
            localStream.getTracks().forEach((track) => viewerPc.addTrack(track, localStream));
            viewerPc.ontrack = (event) => {
                if (event.streams && event.streams[0]) {
                    liveVideo.srcObject = event.streams[0];
                    liveVideo.muted = false;
                    liveVideo.play().catch(() => {
                        liveVideo.muted = true;
                        liveVideo.play().catch(() => {});
                        unmuteBtn.classList.remove('hidden');
                    });
                }
            };
            viewerPc.onicecandidate = (event) => {
                if (event.candidate && activeStreamId > 0) {
                    apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'stream',
                            channel_id: activeStreamId,
                            target_id: res.stream.host_id,
                            signal_type: 'ice',
                            payload: event.candidate,
                        }),
                    }).catch(() => {});
                }
            };

            stageTitle.textContent = res.stream.title;
            viewersBadge.textContent = String(res.stream.viewers_count || 0);
            commentsList.textContent = '';

            syncPvpStageUI(res.stream);
            lobbySection.classList.add('hidden');
            stageSection.classList.remove('hidden');
            startLivePolling();
            showToast('PvP jangiga qo\'shildingiz');
        } catch (err) {
            if (!activeStreamId && localStream) {
                localStream.getTracks().forEach((t) => t.stop());
                localStream = null;
            }
            showToast(err.message);
        }
    }

    async function joinStreamAsViewer(streamId) {
        if (typeof RTCPeerConnection === 'undefined') {
            showToast('Brauzer WebRTC ni qo\'llamaydi');
            return;
        }
        try {
            const res = await apiFetch('rtc.php?action=stream_join', {
                method: 'POST',
                body: JSON.stringify({ stream_id: streamId }),
            });
            activeStreamId = res.stream.id;
            isHost = Boolean(res.stream.is_host);
            isChallenger = Boolean(res.stream.is_challenger);
            hostId = res.stream.host_id;
            iceServers = res.ice_servers || [];

            viewerPc = new RTCPeerConnection({ iceServers });
            viewerPc.ontrack = (event) => {
                if (event.streams && event.streams[0]) {
                    liveVideo.srcObject = event.streams[0];
                    liveVideo.muted = false;
                    liveVideo.play().catch(() => {
                        liveVideo.muted = true;
                        liveVideo.play().catch(() => {});
                        unmuteBtn.classList.remove('hidden');
                    });
                }
            };
            viewerPc.onicecandidate = async (event) => {
                if (event.candidate && activeStreamId > 0) {
                    apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'stream',
                            channel_id: activeStreamId,
                            target_id: hostId,
                            signal_type: 'ice',
                            payload: event.candidate,
                        }),
                    }).catch(() => {});
                }
            };

            stageTitle.textContent = res.stream.title;
            viewersBadge.textContent = String(res.stream.viewers_count || 0);
            commentsList.textContent = '';

            syncPvpStageUI(res.stream);
            lobbySection.classList.add('hidden');
            stageSection.classList.remove('hidden');
            startLivePolling();

            const coHostUid = Number(res.stream.challenger_id || res.stream.guest_id || 0);
            if (!isHost && !isChallenger && !isGuest && coHostUid > 0) {
                await connectViewerToChallenger(coHostUid);
            }
        } catch (err) {
            showToast(err.message);
        }
    }

    const stopLiveScreenShare = async () => {
        if (liveScreenStream) {
            liveScreenStream.getTracks().forEach((t) => t.stop());
            liveScreenStream = null;
        }
        const camTrack = localStream ? localStream.getVideoTracks()[0] : null;
        const pcs = [...hostPeers.values(), ...challengerPeers.values(), viewerPc].filter(Boolean);
        for (const pc of pcs) {
            const sender = pc.getSenders().find((s) => s.track && s.track.kind === 'video');
            if (sender && camTrack) await sender.replaceTrack(camTrack).catch(() => {});
        }
        if (isHost) liveVideo.srcObject = localStream;
        else if (liveChallengerVideo) liveChallengerVideo.srcObject = localStream;
        if (screenShareBtn) {
            screenShareBtn.classList.remove('recording-active');
            screenShareBtn.textContent = 'Ekran ulashish';
        }
        if (isHost && activeStreamId > 0) {
            apiFetch('rtc.php?action=stream_toggle_screen', {
                method: 'POST',
                body: JSON.stringify({ stream_id: activeStreamId, screen_sharing: false }),
            }).catch(() => {});
        }
    };

    if (screenShareBtn) {
        screenShareBtn.onclick = async () => {
            if (liveScreenStream) {
                await stopLiveScreenShare();
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
                showToast('Brauzer ekran ulashishni qo\'llamaydi');
                return;
            }
            try {
                liveScreenStream = await navigator.mediaDevices.getDisplayMedia({ video: true });
                const sTrack = liveScreenStream.getVideoTracks()[0];
                const pcs = [...hostPeers.values(), ...challengerPeers.values(), viewerPc].filter(Boolean);
                for (const pc of pcs) {
                    const sender = pc.getSenders().find((st) => st.track && st.track.kind === 'video');
                    if (sender && sTrack) await sender.replaceTrack(sTrack).catch(() => {});
                }
                if (isHost) liveVideo.srcObject = liveScreenStream;
                else if (liveChallengerVideo) liveChallengerVideo.srcObject = liveScreenStream;
                screenShareBtn.classList.add('recording-active');
                screenShareBtn.textContent = 'Ekranni to\'xtatish';
                if (isHost && activeStreamId > 0) {
                    apiFetch('rtc.php?action=stream_toggle_screen', {
                        method: 'POST',
                        body: JSON.stringify({ stream_id: activeStreamId, screen_sharing: true }),
                    }).catch(() => {});
                }
                if (sTrack) sTrack.onended = () => { stopLiveScreenShare(); };
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (assignLiveModBtn) {
        assignLiveModBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            const uname = await window.miloModal.prompt({
                title: 'Efir moderatori tayinlash',
                message: 'Moderator qilmoqchi bo\'lgan foydalanuvchi @username kiriting:',
                placeholder: 'masalan: alisher',
                required: true,
                confirmLabel: 'Tayinlash',
            });
            if (!uname || !uname.trim()) return;
            try {
                const r = await apiFetch('rtc.php?action=stream_assign_mod', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId, username: uname.trim() }),
                });
                showToast(r.message);
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (saveLiveVodBtn) {
        saveLiveVodBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            const cap = await window.miloModal.prompt({
                title: 'Efir yozuvini lentaga saqlash (VOD)',
                message: 'Post tavsifini yozing (ixtiyoriy; agar yozib olingan video bo\'lsa u ham qo\'shiladi):',
                defaultValue: `🎥 Jonli efir yozuvi: ${stageTitle?.textContent || 'Milo Live'}`,
                confirmLabel: 'Postga saqlash',
            });
            if (cap === null) return;
            saveLiveVodBtn.disabled = true;
            try {
                const fd = new FormData();
                fd.append('stream_id', String(activeStreamId));
                if (cap.trim()) fd.append('caption', cap.trim());
                if (window.__liveLastRecordedBlob && window.__liveLastRecordedBlob.size > 0 && window.__liveLastRecordedBlob.size <= MAX_VIDEO_BYTES) {
                    fd.append('video', window.__liveLastRecordedBlob, `vod_${activeStreamId}.webm`);
                }
                const r = await apiFetch('rtc.php?action=stream_save_vod', { method: 'POST', body: fd });
                showToast(r.message || 'VOD post saqlandi!');
            } catch (err) {
                showToast(err.message);
            } finally {
                saveLiveVodBtn.disabled = false;
            }
        };
    }

    if (inviteGuestBtn) {
        inviteGuestBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            const uname = await window.miloModal.prompt({
                title: 'Efirga mehmon (Co-Host) chaqirish',
                message: 'Taklif qilinadigan foydalanuvchi @username kiriting:',
                placeholder: 'masalan: alisher',
                required: true,
                confirmLabel: 'Taklif qilish',
            });
            if (!uname || !uname.trim()) return;
            try {
                const r = await apiFetch('rtc.php?action=stream_invite_guest', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId, username: uname.trim() }),
                });
                if (r.stream) syncPvpStageUI(r.stream);
                showToast(r.message);
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const joinStreamAsGuest = async (streamId) => {
        if (typeof RTCPeerConnection === 'undefined') {
            showToast('Brauzer WebRTC ni qo\'llamaydi');
            return;
        }
        try {
            if (!localStream) localStream = await acquireBroadcastMedia(me.username);
            const r = await apiFetch('rtc.php?action=stream_join_guest', {
                method: 'POST',
                body: JSON.stringify({ stream_id: streamId }),
            });
            activeStreamId = r.stream.id;
            isHost = false;
            isChallenger = false;
            isGuest = true;
            iceServers = r.ice_servers || iceServers || [];

            if (viewerPc) viewerPc.close();
            if (liveChallengerVideo) {
                liveChallengerVideo.muted = true;
                liveChallengerVideo.srcObject = localStream;
            }
            viewerPc = new RTCPeerConnection({ iceServers });
            localStream.getTracks().forEach((tr) => viewerPc.addTrack(tr, localStream));
            viewerPc.ontrack = (ev) => {
                if (ev.streams && ev.streams[0]) {
                    liveVideo.srcObject = ev.streams[0];
                    liveVideo.muted = false;
                    liveVideo.play().catch(() => { liveVideo.muted = true; liveVideo.play().catch(() => {}); });
                }
            };
            viewerPc.onicecandidate = (ev) => {
                if (ev.candidate && activeStreamId > 0) {
                    apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({ channel_type: 'stream', channel_id: activeStreamId, target_id: r.stream.host_id, signal_type: 'ice', payload: ev.candidate }),
                    }).catch(() => {});
                }
            };
            syncPvpStageUI(r.stream);
            showToast(r.message || 'Mehmon sifatida qo\'shildingiz');
            await apiFetch('rtc.php?action=signal', {
                method: 'POST',
                body: JSON.stringify({
                    channel_type: 'stream',
                    channel_id: activeStreamId,
                    target_id: r.stream.host_id,
                    signal_type: 'join',
                    payload: { role: 'challenger', challenger_id: me.id },
                }),
            }).catch(() => {});
        } catch (err) {
            showToast(err.message);
        }
    };

    if (joinGuestBtn) {
        joinGuestBtn.onclick = () => {
            if (activeStreamId > 0) joinStreamAsGuest(activeStreamId);
        };
    }

    if (leaveGuestBtn) {
        leaveGuestBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            try {
                const r = await apiFetch('rtc.php?action=stream_leave_guest', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId }),
                });
                if (isGuest) cleanupLiveStage();
                else if (r.stream) syncPvpStageUI(r.stream);
                showToast(r.message);
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (convertToPvpBtn) {
        convertToPvpBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            try {
                const dur = durationSelect ? Number(durationSelect.value || 180) : 180;
                const r = await apiFetch('rtc.php?action=stream_convert_pvp', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId, stream_mode: 'pvp', pvp_duration_sec: dur }),
                });
                syncPvpStageUI(r.stream);
                showToast('Efir PvP jang rejimiga o\'tkazildi');
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (joinPvpInlineBtn) {
        joinPvpInlineBtn.onclick = () => {
            if (activeStreamId > 0) joinStreamAsChallenger(activeStreamId);
        };
    }

    if (leavePvpSeatBtn) {
        leavePvpSeatBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            try {
                await apiFetch('rtc.php?action=stream_leave_pvp', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId }),
                });
            } catch {}
            cleanupLiveStage();
        };
    }

    if (pvpRematchBtn) {
        pvpRematchBtn.onclick = async () => {
            if (activeStreamId <= 0) return;
            try {
                const r = await apiFetch('rtc.php?action=stream_rematch_pvp', {
                    method: 'POST',
                    body: JSON.stringify({ stream_id: activeStreamId }),
                });
                syncPvpStageUI(r.stream);
                showToast('Yangi PvP raundi boshlandi');
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (pvpVoteBar) {
        pvpVoteBar.querySelectorAll('.pvp-vote-btn').forEach((btn) => {
            btn.addEventListener('click', async () => {
                if (activeStreamId <= 0) return;
                const side = btn.dataset.side || 'host';
                const points = Number(btn.dataset.points || 1);
                btn.disabled = true;
                try {
                    const r = await apiFetch('rtc.php?action=stream_pvp_vote', {
                        method: 'POST',
                        body: JSON.stringify({ stream_id: activeStreamId, side, points }),
                    });
                    syncPvpStageUI(r.stream);
                } catch (err) {
                    showToast(err.message);
                } finally {
                    btn.disabled = false;
                }
            });
        });
    }

    unmuteBtn.onclick = () => {
        liveVideo.muted = false;
        if (liveChallengerVideo) liveChallengerVideo.muted = false;
        unmuteBtn.classList.add('hidden');
    };

    if (recordLiveBtn) {
        let chunks = [];
        recordLiveBtn.onclick = () => {
            if (window.__liveRecorder && window.__liveRecorder.state === 'recording') {
                window.__liveRecorder.stop();
                return;
            }
            const streamToRec = liveVideo.srcObject || localStream;
            if (!streamToRec || typeof MediaRecorder === 'undefined') {
                showToast('Efir oqimi yozib olishga tayyor emas');
                return;
            }
            try {
                chunks = [];
                const rec = new MediaRecorder(streamToRec);
                rec.ondataavailable = (ev) => {
                    if (ev.data && ev.data.size > 0) chunks.push(ev.data);
                };
                rec.onstop = () => {
                    recordLiveBtn.classList.remove('recording-active');
                    recordLiveBtn.textContent = 'Yozib olish';
                    if (chunks.length === 0) return;
                    const blob = new Blob(chunks, { type: rec.mimeType || 'video/webm' });
                    window.__liveLastRecordedBlob = blob;
                    const url = URL.createObjectURL(blob);
                    const a = document.createElement('a');
                    a.href = url;
                    a.download = `milo-live-${activeStreamId || Date.now()}.webm`;
                    a.click();
                    setTimeout(() => URL.revokeObjectURL(url), 5000);
                    showToast('Efir yozuvi yuklab olindi!');
                };
                window.__liveRecorder = rec;
                rec.start();
                recordLiveBtn.classList.add('recording-active');
                recordLiveBtn.textContent = 'Yozuvni saqlash';
            } catch (err) {
                showToast(`Yozib olish xatosi: ${err.message}`);
            }
        };
    }

    function startLivePolling() {
        clearInterval(pollTimer);
        pollTimer = setInterval(async () => {
            if (activeStreamId <= 0) return;
            try {
                const res = await apiFetch(
                    `rtc.php?action=stream_poll&stream_id=${activeStreamId}&after_id=${lastSignalId}&after_comment_id=${lastCommentId}&after_gift_id=${lastGiftId}`
                );
                viewersBadge.textContent = String(res.stream.viewers_count || 0);
                if (res.stream.status !== 'live') {
                    showToast('Jonli efir yakunlandi');
                    cleanupLiveStage();
                    return;
                }

                syncPvpStageUI(res.stream);

                if (!isHost && !isChallenger && !isGuest) {
                    const nextChal = Number(res.stream.challenger_id || res.stream.guest_id || 0);
                    if (nextChal > 0 && connectedChallengerId !== nextChal) {
                        await connectViewerToChallenger(nextChal);
                    } else if (nextChal === 0 && connectedChallengerId > 0) {
                        cleanupChallengerConn();
                    }
                }

                for (const g of res.gifts || []) {
                    lastGiftId = Math.max(lastGiftId, Number(g.id || 0));
                    if (typeof triggerLiveGiftBurst === 'function') triggerLiveGiftBurst(g);
                }

                for (const c of res.comments || []) {
                    lastCommentId = Math.max(lastCommentId, c.id);
                    appendLiveComment(c);
                }

                for (const sig of res.signals || []) {
                    lastSignalId = Math.max(lastSignalId, sig.id);
                    await handleLiveSignal(sig);
                }
            } catch {
                // Davom etish
            }
        }, 1000);
    }

    const setupOutboundOfferPeer = async (peerMap, iceMap, targetUid) => {
        if (peerMap.size >= 15) return;
        if (peerMap.has(targetUid)) {
            peerMap.get(targetUid).close();
        }
        const pc = new RTCPeerConnection({ iceServers });
        peerMap.set(targetUid, pc);
        iceMap.set(targetUid, []);
        localStream.getTracks().forEach((track) => pc.addTrack(track, localStream));

        if (isHost && targetUid === (challengerId || guestId) && liveChallengerVideo) {
            pc.ontrack = (ev) => {
                if (ev.streams && ev.streams[0]) {
                    liveChallengerVideo.srcObject = ev.streams[0];
                    liveChallengerVideo.muted = false;
                    liveChallengerVideo.play().catch(() => {
                        liveChallengerVideo.muted = true;
                        liveChallengerVideo.play().catch(() => {});
                    });
                }
            };
        }

        pc.onicecandidate = (ev) => {
            if (ev.candidate && activeStreamId > 0) {
                apiFetch('rtc.php?action=signal', {
                    method: 'POST',
                    body: JSON.stringify({
                        channel_type: 'stream',
                        channel_id: activeStreamId,
                        target_id: targetUid,
                        signal_type: 'ice',
                        payload: ev.candidate,
                    }),
                }).catch(() => {});
            }
        };

        const offer = await pc.createOffer();
        await pc.setLocalDescription(offer);
        await apiFetch('rtc.php?action=signal', {
            method: 'POST',
            body: JSON.stringify({
                channel_type: 'stream',
                channel_id: activeStreamId,
                target_id: targetUid,
                signal_type: 'offer',
                payload: offer,
            }),
        });
    };

    async function handleLiveSignal(sig) {
        let data = null;
        try {
            data = JSON.parse(sig.payload);
        } catch {
            data = null;
        }

        const peerUid = sig.sender_id;

        if (isHost) {
            if (sig.signal_type === 'join') {
                if (data && data.role === 'challenger') {
                    challengerId = Number(data.challenger_id || peerUid);
                }
                await setupOutboundOfferPeer(hostPeers, hostIceQueues, peerUid);
            } else if (sig.signal_type === 'answer' && data) {
                const pc = hostPeers.get(peerUid);
                if (pc) {
                    await pc.setRemoteDescription(new RTCSessionDescription(data));
                    const q = hostIceQueues.get(peerUid) || [];
                    while (q.length > 0) {
                        await pc.addIceCandidate(new RTCIceCandidate(q.shift())).catch(() => {});
                    }
                }
            } else if (sig.signal_type === 'ice' && data) {
                const pc = hostPeers.get(peerUid);
                if (pc && pc.remoteDescription) {
                    await pc.addIceCandidate(new RTCIceCandidate(data)).catch(() => {});
                } else if (pc) {
                    (hostIceQueues.get(peerUid) || []).push(data);
                }
            } else if (sig.signal_type === 'leave') {
                const pc = hostPeers.get(peerUid);
                if (pc) pc.close();
                hostPeers.delete(peerUid);
                hostIceQueues.delete(peerUid);
                if (peerUid === challengerId && liveChallengerVideo) {
                    liveChallengerVideo.srcObject = null;
                    challengerId = 0;
                }
            }
        } else if (isChallenger || isGuest) {
            if (peerUid === hostId) {
                if (sig.signal_type === 'offer' && data && viewerPc) {
                    await viewerPc.setRemoteDescription(new RTCSessionDescription(data));
                    while (viewerIceQueue.length > 0) {
                        await viewerPc.addIceCandidate(new RTCIceCandidate(viewerIceQueue.shift())).catch(() => {});
                    }
                    const answer = await viewerPc.createAnswer();
                    await viewerPc.setLocalDescription(answer);
                    await apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'stream',
                            channel_id: activeStreamId,
                            target_id: hostId,
                            signal_type: 'answer',
                            payload: answer,
                        }),
                    });
                } else if (sig.signal_type === 'ice' && data && viewerPc) {
                    if (viewerPc.remoteDescription) {
                        await viewerPc.addIceCandidate(new RTCIceCandidate(data)).catch(() => {});
                    } else {
                        viewerIceQueue.push(data);
                    }
                }
            } else if (sig.signal_type === 'join') {
                await setupOutboundOfferPeer(challengerPeers, challengerIceQueues, peerUid);
            } else if (sig.signal_type === 'answer' && data) {
                const pc = challengerPeers.get(peerUid);
                if (pc) {
                    await pc.setRemoteDescription(new RTCSessionDescription(data));
                    const q = challengerIceQueues.get(peerUid) || [];
                    while (q.length > 0) {
                        await pc.addIceCandidate(new RTCIceCandidate(q.shift())).catch(() => {});
                    }
                }
            } else if (sig.signal_type === 'ice' && data) {
                const pc = challengerPeers.get(peerUid);
                if (pc && pc.remoteDescription) {
                    await pc.addIceCandidate(new RTCIceCandidate(data)).catch(() => {});
                } else if (pc) {
                    (challengerIceQueues.get(peerUid) || []).push(data);
                }
            } else if (sig.signal_type === 'leave') {
                const pc = challengerPeers.get(peerUid);
                if (pc) pc.close();
                challengerPeers.delete(peerUid);
                challengerIceQueues.delete(peerUid);
            }
        } else {
            const isFromChallenger = peerUid === connectedChallengerId && viewerChallengerPc;
            const targetPc = isFromChallenger ? viewerChallengerPc : viewerPc;
            const targetIceQ = isFromChallenger ? viewerChallengerIceQueue : viewerIceQueue;
            const replyTarget = isFromChallenger ? connectedChallengerId : hostId;
            if (!targetPc) return;

            if (sig.signal_type === 'offer' && data) {
                await targetPc.setRemoteDescription(new RTCSessionDescription(data));
                while (targetIceQ.length > 0) {
                    await targetPc.addIceCandidate(new RTCIceCandidate(targetIceQ.shift())).catch(() => {});
                }
                const answer = await targetPc.createAnswer();
                await targetPc.setLocalDescription(answer);
                await apiFetch('rtc.php?action=signal', {
                    method: 'POST',
                    body: JSON.stringify({
                        channel_type: 'stream',
                        channel_id: activeStreamId,
                        target_id: replyTarget,
                        signal_type: 'answer',
                        payload: answer,
                    }),
                });
            } else if (sig.signal_type === 'ice' && data) {
                if (targetPc.remoteDescription) {
                    await targetPc.addIceCandidate(new RTCIceCandidate(data)).catch(() => {});
                } else {
                    targetIceQ.push(data);
                }
            }
        }
    }

    endOrLeaveBtn.onclick = async () => {
        if (activeStreamId <= 0) return;
        const action = isHost ? 'stream_end' : (isChallenger ? 'stream_leave_pvp' : 'stream_leave');
        try {
            await apiFetch(`rtc.php?action=${action}`, {
                method: 'POST',
                body: JSON.stringify({ stream_id: activeStreamId }),
            });
        } catch {
            // Davom etish
        }
        cleanupLiveStage();
    };

    commentForm.onsubmit = async (e) => {
        e.preventDefault();
        const content = commentInput.value.trim();
        if (!content || activeStreamId <= 0) return;
        try {
            const res = await apiFetch('rtc.php?action=stream_comment', {
                method: 'POST',
                body: JSON.stringify({ stream_id: activeStreamId, content }),
            });
            commentInput.value = '';
            lastCommentId = Math.max(lastCommentId, res.comment.id);
            appendLiveComment(res.comment);
        } catch (err) {
            showToast(err.message);
        }
    };

    document.getElementById('refreshStreamsBtn').onclick = loadStreams;

    window.addEventListener('pagehide', () => {
        if (activeStreamId > 0 && getToken()) {
            const action = isHost ? 'stream_end' : (isChallenger ? 'stream_leave_pvp' : 'stream_leave');
            fetch(`${API_BASE}/rtc.php?action=${action}`, {
                method: 'POST',
                keepalive: true,
                headers: {
                    'Content-Type': 'application/json',
                    Authorization: `Bearer ${getToken()}`,
                },
                body: JSON.stringify({ stream_id: activeStreamId }),
            }).catch(() => {});
        }
    });

    await loadStreams();
    const qStreamId = Number(new URLSearchParams(window.location.search).get('stream_id') || 0);
    if (qStreamId > 0) {
        await joinStreamAsViewer(qStreamId);
    }
}

/* ---------------- So'rovnomalar (Polls) ---------------- */

function renderPollCard(poll, onVoted) {
    const card = document.createElement('div');
    card.className = 'poll-card';

    const q = document.createElement('div');
    q.className = 'poll-question';
    q.textContent = poll.question;
    card.appendChild(q);

    const options = Array.isArray(poll.options) ? poll.options : [];
    options.forEach((opt) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        const isVoted = Number(poll.user_voted_option_id) === Number(opt.id);
        btn.className = `poll-option-btn${isVoted ? ' voted' : ''}`;
        if (!isFeatureOn('polls_quiz_enabled')) {
            btn.disabled = true;
            btn.title = 'So\'rovnomalar vaqtincha o\'chirilgan';
        }

        const fill = document.createElement('span');
        fill.className = 'poll-fill';
        fill.style.width = `${Math.max(0, Math.min(100, Number(opt.percentage || 0)))}%`;

        const label = document.createElement('span');
        label.className = 'poll-option-label';
        if (isVoted) {
            label.style.display = 'inline-flex';
            label.style.alignItems = 'center';
            label.style.gap = '5px';
            label.append(createUiIcon('check', 'ui-icon-xs'), document.createTextNode(opt.text));
        } else {
            label.textContent = opt.text;
        }

        const pct = document.createElement('span');
        pct.className = 'poll-option-pct';
        pct.textContent = `${opt.percentage || 0}% (${opt.votes_count || 0})`;

        btn.append(fill, label, pct);
        btn.onclick = async () => {
            btn.disabled = true;
            try {
                const res = await apiFetch('posts.php?action=vote_poll', {
                    method: 'POST',
                    body: JSON.stringify({ option_id: opt.id }),
                });
                if (res.poll) {
                    const updated = renderPollCard(res.poll, onVoted);
                    card.replaceWith(updated);
                }
            } catch (err) {
                showToast(err.message);
                btn.disabled = false;
            }
        };
        card.appendChild(btn);
    });

    const meta = document.createElement('div');
    meta.className = 'muted poll-meta';
    meta.textContent = `Jami ovozlar: ${poll.total_votes || 0}`;
    card.appendChild(meta);

    return card;
}

/* ---------------- Guruhlar va Kanallar (groups.html) ---------------- */

async function initGroupsPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('groups_enabled')) {
        renderDisabledFeaturePage('.chat-layout', 'Guruhlar va Kanallar o\'chirilgan', 'Administrator guruhlar va kanallar bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const listEl = document.getElementById('groupsList');
    const openCreateBtn = document.getElementById('openCreateGroupBtn');
    const createForm = document.getElementById('createGroupForm');
    const titleEl = document.getElementById('groupTitleName');
    const descEl = document.getElementById('groupDescText');
    const joinBtn = document.getElementById('joinLeaveGroupBtn');
    const msgsEl = document.getElementById('groupMessages');
    const msgForm = document.getElementById('groupMsgForm');
    const msgInput = document.getElementById('groupMsgInput');
    const imgInput = document.getElementById('groupImageInput');
    const docInput = document.getElementById('groupDocInput');
    const groupPinnedBar = document.getElementById('groupPinnedBar');
    const groupPinnedText = document.getElementById('groupPinnedText');
    const groupUnpinBtn = document.getElementById('groupUnpinBtn');
    const groupMuteBtn = document.getElementById('groupMuteBtn');
    const groupManageBtn = document.getElementById('groupManageBtn');
    const groupRulesBtn = document.getElementById('groupRulesBtn');
    const groupReadOnlyNote = document.getElementById('groupReadOnlyNote');
    const groupPollToggleBtn = document.getElementById('groupPollToggleBtn');
    const inviteCodeInp = document.getElementById('groupInviteCodeInput');
    const inviteJoinBtn = document.getElementById('joinByInviteBtn');

    let activeGroupId = 0;
    let activeGroupMeta = null;
    let lastGroupMsgId = 0;
    let groupPollTimer = null;

    if (groupUnpinBtn) {
        groupUnpinBtn.onclick = async () => {
            const pid = Number(groupPinnedBar?.dataset.pinId || 0);
            if (!pid) return;
            try {
                await apiFetch('groups.php?action=pin', {
                    method: 'POST',
                    body: JSON.stringify({ message_id: pid }),
                });
                groupPinnedBar.classList.add('hidden');
                showToast('Qadalgan xabar olindi');
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const appendGroupMessage = (m) => {
        const empty = msgsEl.querySelector('.status-box');
        if (empty) empty.remove();

        const bubble = document.createElement('div');
        bubble.className = `msg-bubble${m.is_mine ? ' mine' : ''}`;

        const sender = document.createElement('strong');
        sender.style.fontSize = '0.75rem';
        sender.textContent = `@${m.username}`;
        bubble.appendChild(sender);

        if (m.content) {
            const p = document.createElement('div');
            p.className = 'group-msg-body-txt';
            p.textContent = m.content;
            bubble.appendChild(p);
        }
        if (m.poll && Array.isArray(m.poll.options)) {
            const pollBox = document.createElement('div');
            pollBox.className = 'group-poll-card';
            const renderPollState = (pollObj) => {
                pollBox.textContent = '';
                const pq = document.createElement('strong');
                pq.className = 'group-poll-q';
                pq.textContent = `📊 ${pollObj.question}`;
                pollBox.appendChild(pq);
                const total = Math.max(0, Number(pollObj.total_votes || 0));
                const hasVote = pollObj.my_vote !== null && pollObj.my_vote !== undefined;
                pollObj.options.forEach((opt, arrIdx) => {
                    const optIdx = Number(opt.index ?? opt.idx ?? arrIdx);
                    const isVoted = hasVote && Number(pollObj.my_vote) === optIdx;
                    const ob = document.createElement('button');
                    ob.type = 'button';
                    ob.className = `group-poll-opt${isVoted ? ' voted' : ''}`;
                    const pct = total > 0 ? Math.round((Number(opt.votes || 0) / total) * 100) : 0;
                    const row = document.createElement('div');
                    row.className = 'group-poll-opt-row';
                    const lTxt = document.createElement('span');
                    lTxt.textContent = `${isVoted ? '✓ ' : ''}${opt.text}`;
                    const rTxt = document.createElement('small');
                    rTxt.textContent = `${opt.votes || 0} (${pct}%)`;
                    row.append(lTxt, rTxt);
                    const bar = document.createElement('div');
                    bar.className = 'group-poll-bar';
                    bar.style.width = `${pct}%`;
                    ob.append(bar, row);
                    ob.onclick = async () => {
                        try {
                            const vr = await apiFetch('groups.php?action=vote_poll', {
                                method: 'POST',
                                body: JSON.stringify({ message_id: m.id, option_idx: optIdx }),
                            });
                            if (vr.poll) {
                                m.poll = vr.poll;
                                renderPollState(vr.poll);
                            }
                        } catch (err) {
                            showToast(err.message);
                        }
                    };
                    pollBox.appendChild(ob);
                });
                const tot = document.createElement('small');
                tot.className = 'muted';
                tot.textContent = `Jami ovozlar: ${total}`;
                pollBox.appendChild(tot);
            };
            renderPollState(m.poll);
            bubble.appendChild(pollBox);
        }
        if (isSafeUploadPath(m.file_path)) {
            bubble.appendChild(buildDocAttachmentEl(m.file_path, m.file_name, m.file_size));
        }
        if (isSafeUploadPath(m.image_path)) {
            const img = document.createElement('img');
            img.className = 'msg-image';
            img.src = m.image_path;
            img.alt = 'Guruh rasmi';
            bubble.appendChild(img);
        }
        if (isSafeUploadPath(m.audio_path)) {
            const audio = document.createElement('audio');
            audio.className = 'chat-audio';
            audio.controls = true;
            audio.src = m.audio_path;
            audio.dataset.audioTitle = `🎙 ${activeGroupMeta?.name || 'Guruh'} (@${m.username})`;
            bubble.appendChild(audio);
        }
        const rxBar = document.createElement('div');
        rxBar.className = 'group-react-bar';
        const drawRx = (rxList, myRx) => {
            rxBar.textContent = '';
            const countMap = {};
            (Array.isArray(rxList) ? rxList : []).forEach((it) => { countMap[it.emoji] = Number(it.count || 0); });
            ['❤️', '👍', '🔥', '👏', '😂'].forEach((em) => {
                const cnt = countMap[em] || 0;
                const rb = document.createElement('button');
                rb.type = 'button';
                rb.className = `msg-react-btn${myRx === em ? ' active' : ''}`;
                rb.textContent = cnt > 0 ? `${em} ${cnt}` : em;
                rb.onclick = async () => {
                    try {
                        const rr = await apiFetch('groups.php?action=react', {
                            method: 'POST',
                            body: JSON.stringify({ message_id: m.id, emoji: em }),
                        });
                        drawRx(rr.reactions || [], rr.my_reaction || null);
                    } catch (err) { showToast(err.message); }
                };
                rxBar.appendChild(rb);
            });
        };
        drawRx(m.reactions, m.my_reaction);
        bubble.appendChild(rxBar);

        const acts = document.createElement('div');
        acts.className = 'msg-actions-row';
        if (m.content && (m.is_mine || (activeGroupMeta && activeGroupMeta.is_admin))) {
            const eBtn = document.createElement('button');
            eBtn.type = 'button';
            eBtn.className = 'msg-react-btn';
            eBtn.title = 'Xabarni tahrirlash';
            eBtn.textContent = '✏';
            eBtn.onclick = () => {
                openGroupEditMessageModal(m, (newTxt) => {
                    m.content = newTxt;
                    m.is_edited = true;
                    const txtNode = bubble.querySelector('.group-msg-body-txt');
                    if (txtNode) txtNode.textContent = newTxt;
                    meta.textContent = `${formatDate(m.created_at)} • tahr. • 👁 ${m.views_count || 0}`;
                });
            };
            acts.appendChild(eBtn);
        }
        if (activeGroupMeta && activeGroupMeta.is_admin) {
            const pBtn = document.createElement('button');
            pBtn.type = 'button';
            pBtn.className = 'msg-react-btn';
            pBtn.appendChild(createUiIcon('pin', 'ui-icon-xs'));
            pBtn.title = 'Guruh tepasiga qadash';
            pBtn.onclick = async () => {
                try {
                    const pr = await apiFetch('groups.php?action=pin', {
                        method: 'POST',
                        body: JSON.stringify({ message_id: m.id }),
                    });
                    showToast(pr.is_pinned ? 'Guruhga qadaldi' : 'Qadash olindi');
                    if (activeGroupId) await openGroupThread(activeGroupId);
                } catch (err) {
                    showToast(err.message);
                }
            };
            acts.appendChild(pBtn);
        }
        if (m.is_mine || (activeGroupMeta && activeGroupMeta.is_admin)) {
            const dBtn = document.createElement('button');
            dBtn.type = 'button';
            dBtn.className = 'msg-react-btn';
            dBtn.title = 'Xabarni o\'chirish';
            dBtn.textContent = '🗑';
            dBtn.onclick = async () => {
                try {
                    const dr = await apiFetch('groups.php?action=delete_message', {
                        method: 'POST',
                        body: JSON.stringify({ message_id: m.id }),
                    });
                    showToast(dr.message);
                    bubble.remove();
                } catch (err) {
                    showToast(err.message);
                }
            };
            acts.appendChild(dBtn);
        }
        if (acts.childElementCount > 0) {
            bubble.appendChild(acts);
        }

        const meta = document.createElement('span');
        meta.className = 'msg-meta';
        meta.textContent = `${formatDate(m.created_at)}${m.is_edited ? ' • tahr.' : ''} • 👁 ${m.views_count || 0}`;
        bubble.appendChild(meta);

        msgsEl.appendChild(bubble);
        msgsEl.scrollTop = msgsEl.scrollHeight;
    };

    const kindTabs = document.querySelectorAll('.group-filter-tabs .tab-btn');
    const kindParam = new URLSearchParams(window.location.search).get('kind');
    let activeKindFilter = (kindParam === 'group' || kindParam === 'channel') ? kindParam : 'all';

    const syncKindTabs = () => {
        kindTabs.forEach((btn) => {
            btn.classList.toggle('active', btn.dataset.kind === activeKindFilter);
        });
        const sel = document.getElementById('groupKindSelect');
        if (sel && (activeKindFilter === 'group' || activeKindFilter === 'channel')) {
            sel.value = activeKindFilter;
        }
    };
    syncKindTabs();

    kindTabs.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeKindFilter = btn.dataset.kind || 'all';
            syncKindTabs();
            loadGroups();
        });
    });

    const loadGroups = async () => {
        listEl.replaceChildren(createSkeletonRows(3));
        try {
            const res = await apiFetch('groups.php');
            listEl.textContent = '';
            const allItems = Array.isArray(res.groups) ? res.groups : [];
            const items = activeKindFilter === 'all'
                ? allItems
                : allItems.filter((g) => g.kind === activeKindFilter);
            if (items.length === 0) {
                listEl.appendChild(createEmptyState({
                    icon: activeKindFilter === 'channel' ? 'megaphone' : 'users',
                    title: activeKindFilter === 'channel' ? 'Kanallar yo\'q' : (activeKindFilter === 'group' ? 'Guruhlar yo\'q' : 'Ro\'yxat bo\'sh'),
                    subtitle: 'Yangi hamjamiyat yaratish uchun "+ Yangi" tugmasini bosing.',
                    compact: true,
                }));
                return;
            }
            items.forEach((g) => {
                const row = document.createElement('div');
                row.className = `conv-item${g.id === activeGroupId ? ' active' : ''}`;

                const meta = document.createElement('div');
                meta.className = 'conv-meta';
                const top = document.createElement('div');
                top.className = 'conv-name-row';
                const name = document.createElement('strong');
                name.style.display = 'inline-flex';
                name.style.alignItems = 'center';
                name.style.gap = '6px';
                name.append(createUiIcon(g.kind === 'channel' ? 'megaphone' : 'users', 'ui-icon-xs'), document.createTextNode(g.name));
                if (g.is_verified) {
                    const vf = document.createElement('span');
                    vf.title = 'Tasdiqlangan';
                    vf.textContent = ' ✓';
                    vf.style.color = 'var(--primary)';
                    name.appendChild(vf);
                }
                if (g.is_private) {
                    const pv = document.createElement('span');
                    pv.title = 'Yopiq (tasdiq talab qiladi)';
                    pv.textContent = ' 🔐';
                    name.appendChild(pv);
                }
                if (g.is_frozen) {
                    const fr = document.createElement('span');
                    fr.title = 'Muzlatilgan';
                    fr.textContent = ' 🔒';
                    name.appendChild(fr);
                }
                if (g.is_muted) {
                    const mt = document.createElement('span');
                    mt.className = 'mute-badge';
                    mt.textContent = '🔇';
                    name.appendChild(mt);
                }
                const badge = document.createElement('span');
                badge.className = 'verified-pill';
                badge.textContent = g.pending_requests_count > 0
                    ? `🛡 ${g.members_count} (+${g.pending_requests_count})`
                    : (g.is_admin ? `🛡 ${g.members_count}` : `${g.members_count}`);
                top.append(name, badge);

                const sub = document.createElement('div');
                sub.className = 'conv-preview';
                sub.textContent = `@${g.owner_username}${g.slow_mode_sec > 0 ? ` • ⏱ ${g.slow_mode_sec}s` : ''}${g.description ? ' • ' + g.description : ''}`;

                meta.append(top, sub);
                row.appendChild(meta);
                row.onclick = () => openGroupThread(g.id);
                listEl.appendChild(row);
            });
        } catch (err) {
            showToast(err.message);
        }
    };

    const groupChatLayout = document.querySelector('.chat-layout');
    const groupBackBtn = document.getElementById('groupMobileBackBtn');
    if (groupBackBtn && groupChatLayout) {
        groupBackBtn.addEventListener('click', () => {
            groupChatLayout.classList.remove('chat-mobile-active');
        });
    }

    const openGroupThread = async (gid) => {
        activeGroupId = gid;
        lastGroupMsgId = 0;
        msgsEl.textContent = '';
        if (groupChatLayout) groupChatLayout.classList.add('chat-mobile-active');
        try {
            const res = await apiFetch(`groups.php?group_id=${gid}&after_id=0`);
            const g = res.group;
            activeGroupMeta = g;
            titleEl.replaceChildren(
                createUiIcon(g.kind === 'channel' ? 'megaphone' : 'users', 'ui-icon-sm'),
                document.createTextNode(g.name + (g.is_verified ? ' ✓' : '') + (g.is_private ? ' 🔐' : '') + (g.is_frozen ? ' 🔒' : ''))
            );
            const slowNote = g.slow_mode_sec > 0 ? `⏱ Slow Mode: ${g.slow_mode_sec}s • ` : '';
            descEl.textContent = g.is_frozen
                ? '🔒 Ushbu guruh/kanal platforma administratori tomonidan vaqtincha muzlatilgan'
                : (slowNote + (g.description || (g.kind === 'channel' ? 'Kanal — egasi va adminlar yozadi' : 'Guruh suhbati')));

            if (groupRulesBtn) {
                groupRulesBtn.classList.toggle('hidden', !g.rules_text);
                groupRulesBtn.onclick = () => openGroupRulesModal(g);
            }

            if (groupMuteBtn) {
                groupMuteBtn.classList.toggle('hidden', !g.is_member);
                groupMuteBtn.textContent = g.is_muted ? '🔇 Ovozsiz' : '🔔';
                groupMuteBtn.onclick = async () => {
                    try {
                        const mr = await apiFetch('groups.php?action=mute_chat', {
                            method: 'POST',
                            body: JSON.stringify({ group_id: gid }),
                        });
                        g.is_muted = Boolean(mr.is_muted);
                        groupMuteBtn.textContent = g.is_muted ? '🔇 Ovozsiz' : '🔔';
                        showToast(mr.message);
                        await loadGroups();
                    } catch (err) { showToast(err.message); }
                };
            }

            if (groupManageBtn) {
                groupManageBtn.classList.toggle('hidden', !g.is_member && !g.is_admin);
                groupManageBtn.textContent = g.is_admin
                    ? (g.pending_requests_count > 0 ? `⚙ Boshqarish (${g.pending_requests_count})` : '⚙ Boshqarish')
                    : '👥 A\'zolar';
                groupManageBtn.onclick = () => openGroupManageModal(g, async () => {
                    await openGroupThread(gid);
                });
            }

            if (g.is_owner || g.is_banned_me) {
                joinBtn.classList.add('hidden');
            } else {
                joinBtn.classList.remove('hidden');
                joinBtn.textContent = g.is_member
                    ? 'Chiqish'
                    : (g.my_join_pending ? '⏳ So\'rov yuborildi' : (g.is_private ? '🔐 So\'rov yuborish' : 'Qo\'shilish'));
                joinBtn.onclick = async () => {
                    joinBtn.disabled = true;
                    try {
                        const jr = await apiFetch('groups.php?action=join', {
                            method: 'POST',
                            body: JSON.stringify({ group_id: gid }),
                        });
                        if (jr.message) showToast(jr.message);
                        await openGroupThread(gid);
                        await loadGroups();
                    } catch (err) {
                        showToast(err.message);
                    } finally {
                        joinBtn.disabled = false;
                    }
                };
            }

            msgForm.classList.toggle('hidden', !g.can_post);
            if (groupReadOnlyNote) {
                if (g.can_post) {
                    groupReadOnlyNote.classList.add('hidden');
                } else {
                    groupReadOnlyNote.classList.remove('hidden');
                    groupReadOnlyNote.textContent = g.is_banned_me
                        ? '🚫 Siz ushbu guruh/kanalda admin tomonidan bloklangansiz.'
                        : (g.my_muted_until
                            ? `🔇 Siz yozishdan vaqtincha cheklangansiz (${g.my_muted_until} gacha).`
                            : (g.is_frozen
                                ? '🔒 Muzlatilgan: hozircha yangi xabar yozib bo\'lmaydi.'
                                : (!g.is_member ? (g.is_private ? '🔐 Yopiq guruh/kanal — xabarlarni ko\'rish uchun so\'rov yuboring yoki taklif kodi kiriting.' : 'Xabar yozish yoki ovoz berish uchun avval "Qo\'shilish" tugmasini bosing.') : '📢 Kanalga faqat egasi va tayinlangan adminlar post yozishi mumkin.')));
                }
            }

            const pinData = res.pinned_message || g.pinned_message;
            if (groupPinnedBar && groupPinnedText) {
                if (pinData && pinData.id) {
                    groupPinnedBar.dataset.pinId = String(pinData.id);
                    const pSender = pinData.sender_username || pinData.sender || 'admin';
                    groupPinnedText.textContent = `Qadalgan (@${pSender}): ${pinData.preview}`;
                    groupPinnedBar.classList.remove('hidden');
                } else {
                    groupPinnedBar.classList.add('hidden');
                }
            }

            const msgs = Array.isArray(res.messages) ? res.messages : [];
            if (msgs.length === 0) {
                const p = document.createElement('p');
                p.className = 'muted status-box';
                p.textContent = 'Bu yerda hali xabarlar yo\'q.';
                msgsEl.appendChild(p);
            } else {
                msgs.forEach((m) => {
                    appendGroupMessage(m);
                    lastGroupMsgId = Math.max(lastGroupMsgId, m.id);
                });
            }
            await loadGroups();
        } catch (err) {
            showToast(err.message);
        }
    };

    openCreateBtn.onclick = () => {
        const sel = document.getElementById('groupKindSelect');
        if (sel && (activeKindFilter === 'group' || activeKindFilter === 'channel')) {
            sel.value = activeKindFilter;
        }
        createForm.classList.toggle('hidden');
    };

    createForm.onsubmit = async (e) => {
        e.preventDefault();
        const name = document.getElementById('groupNameInput').value.trim();
        const description = document.getElementById('groupDescInput').value.trim();
        const kind = document.getElementById('groupKindSelect').value;
        const slowMode = Number(document.getElementById('groupSlowSelect')?.value || 0);
        const isPrivate = Boolean(document.getElementById('groupPrivateChk')?.checked);
        try {
            const res = await apiFetch('groups.php?action=create', {
                method: 'POST',
                body: JSON.stringify({ name, description, kind, slow_mode_sec: slowMode, is_private: isPrivate }),
            });
            createForm.reset();
            createForm.classList.add('hidden');
            activeKindFilter = kind;
            syncKindTabs();
            showToast(res.message);
            await openGroupThread(res.group_id);
        } catch (err) {
            showToast(err.message);
        }
    };

    if (docInput) {
        docInput.addEventListener('change', async () => {
            const doc = docInput.files[0];
            if (!doc || !activeGroupId) return;
            if (doc.size > MAX_DOC_BYTES) {
                showToast('Fayl max 10 MB bo\'lishi kerak');
                docInput.value = '';
                return;
            }
            const fd = new FormData();
            fd.append('group_id', String(activeGroupId));
            fd.append('document', doc);
            try {
                showToast('Hujjat guruhga yuborilmoqda...');
                const res = await apiFetch('groups.php?action=send', { method: 'POST', body: fd });
                docInput.value = '';
                appendGroupMessage(res.message);
                lastGroupMsgId = Math.max(lastGroupMsgId, res.message.id);
            } catch (err) {
                showToast(err.message);
                docInput.value = '';
            }
        });
    }

    msgForm.onsubmit = async (e) => {
        e.preventDefault();
        if (!activeGroupId) return;
        const content = msgInput.value.trim();
        const img = imgInput.files[0] || null;
        if (!content && !img) return;
        const fd = new FormData();
        fd.append('group_id', String(activeGroupId));
        fd.append('content', content);
        if (img) fd.append('image', img);
        try {
            const res = await apiFetch('groups.php?action=send', { method: 'POST', body: fd });
            msgInput.value = '';
            imgInput.value = '';
            appendGroupMessage(res.message);
            lastGroupMsgId = Math.max(lastGroupMsgId, res.message.id);
        } catch (err) {
            showToast(err.message);
        }
    };

    clearInterval(groupPollTimer);
    groupPollTimer = setInterval(async () => {
        if (!activeGroupId) return;
        try {
            const res = await apiFetch(`groups.php?group_id=${activeGroupId}&after_id=${lastGroupMsgId}`);
            (res.messages || []).forEach((m) => {
                appendGroupMessage(m);
                lastGroupMsgId = Math.max(lastGroupMsgId, m.id);
            });
        } catch {
            // Davom etish
        }
    }, 4000);

    await loadGroups();

    const joinWithCode = async (codeRaw) => {
        const token = String(codeRaw || '').trim().toUpperCase();
        if (!token) {
            showToast('Taklif kodini kiriting');
            return;
        }
        try {
            const r = await apiFetch('groups.php?action=join_by_invite', {
                method: 'POST',
                body: JSON.stringify({ invite_token: token }),
            });
            showToast(r.message);
            if (inviteCodeInp) inviteCodeInp.value = '';
            await openGroupThread(r.group_id);
        } catch (err) {
            showToast(err.message);
        }
    };

    if (inviteJoinBtn && inviteCodeInp) {
        inviteJoinBtn.onclick = () => joinWithCode(inviteCodeInp.value);
    }

    const inviteParam = new URLSearchParams(window.location.search).get('invite');
    if (inviteParam) {
        await joinWithCode(inviteParam);
    }

    if (groupPollToggleBtn) {
        groupPollToggleBtn.onclick = () => {
            if (!activeGroupId) return;
            openGroupPollModal(activeGroupId, (msg) => {
                appendGroupMessage(msg);
                lastGroupMsgId = Math.max(lastGroupMsgId, msg.id);
            });
        };
    }
}

function openGroupPollModal(groupId, onCreated) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '420px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '📊 Guruh/Kanal so\'rovnomasi';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.style.cssText = 'display:grid;gap:8px;';
    const qInp = document.createElement('input');
    qInp.type = 'text';
    qInp.maxLength = 180;
    qInp.placeholder = 'Savol (masalan: Qaysi vaqt qulay?)';
    qInp.required = true;
    const optsTa = document.createElement('textarea');
    optsTa.rows = 4;
    optsTa.placeholder = 'Har bir variantni yangi qatordan yozing (min 2, max 6)...';
    optsTa.required = true;
    [qInp, optsTa].forEach((el) => {
        el.style.cssText = 'padding:9px 12px;border-radius:10px;border:1px solid var(--border-strong);background:var(--surface);color:var(--text);';
    });
    const subBtn = document.createElement('button');
    subBtn.type = 'submit';
    subBtn.className = 'btn btn-primary btn-sm';
    subBtn.textContent = 'So\'rovnomani yuborish';

    form.onsubmit = async (e) => {
        e.preventDefault();
        const opts = optsTa.value.split(/\r?\n/).map((s) => s.trim()).filter(Boolean);
        if (opts.length < 2) {
            showToast('Kamida 2 ta variant kiriting');
            return;
        }
        subBtn.disabled = true;
        try {
            const r = await apiFetch('groups.php?action=send', {
                method: 'POST',
                body: JSON.stringify({
                    group_id: groupId,
                    poll_question: qInp.value.trim(),
                    poll_options: opts,
                }),
            });
            backdrop.remove();
            if (onCreated && r.message) onCreated(r.message);
        } catch (err) {
            showToast(err.message);
            subBtn.disabled = false;
        }
    };
    form.append(qInp, optsTa, subBtn);
    box.append(hd, form);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

function openGroupRulesModal(g) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '420px';
    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `📜 ${g.name} — Qoidalar`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);
    const body = document.createElement('div');
    body.style.cssText = 'white-space:pre-wrap;line-height:1.5;font-size:0.9rem;';
    body.textContent = g.rules_text || 'Qoidalar kiritilmagan.';
    box.append(hd, body);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

function openGroupEditMessageModal(msg, onUpdated) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '420px';
    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '✏ Xabarni tahrirlash';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);
    const ta = document.createElement('textarea');
    ta.rows = 4;
    ta.maxLength = 2000;
    ta.value = msg.content || '';
    ta.style.cssText = 'width:100%;padding:9px 12px;border-radius:10px;border:1px solid var(--border-strong);background:var(--surface);color:var(--text);margin-bottom:10px;';
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-primary btn-sm';
    btn.style.width = '100%';
    btn.textContent = 'Saqlash';
    btn.onclick = async () => {
        const txt = ta.value.trim();
        if (!txt) return;
        btn.disabled = true;
        try {
            const r = await apiFetch('groups.php?action=edit_message', {
                method: 'POST',
                body: JSON.stringify({ message_id: msg.id, content: txt }),
            });
            showToast(r.message);
            backdrop.remove();
            if (onUpdated) onUpdated(txt);
        } catch (err) {
            showToast(err.message);
            btn.disabled = false;
        }
    };
    box.append(hd, ta, btn);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

async function openGroupManageModal(group, onRefresh) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '580px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `${group.is_admin ? '⚙ Guruh/Kanal Admin Paneli' : '👥 A\'zolar'} — ${group.name}`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const tabsBar = document.createElement('div');
    tabsBar.className = 'group-admin-tabs';
    const body = document.createElement('div');
    body.style.cssText = 'display:grid;gap:12px;max-height:70vh;overflow-y:auto;';
    body.textContent = 'Yuklanmoqda...';
    box.append(hd, tabsBar, body);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);

    let activeTab = group.is_admin ? 'settings' : 'members';

    const drawTabs = (meta) => {
        tabsBar.textContent = '';
        if (!meta.is_admin) return;
        const defs = [
            ['settings', '📝 Sozlamalar'],
            ['members', `👥 A'zolar (${(meta.members || []).length})`],
            ['requests', `📩 So'rovlar${meta.pending_requests_count > 0 ? ' (' + meta.pending_requests_count + ')' : ''}`],
            ['stats', '📊 Statistika'],
            ['logs', '🛡 Jurnal'],
        ];
        defs.forEach(([key, label]) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = `btn btn-xs ${activeTab === key ? 'btn-primary' : 'btn-ghost'}`;
            b.textContent = label;
            b.onclick = () => {
                activeTab = key;
                loadTab();
            };
            tabsBar.appendChild(b);
        });
    };

    const loadTab = async () => {
        try {
            const res = await apiFetch(`groups.php?action=members&group_id=${group.id}`);
            const gFull = res.group || group;
            drawTabs(res);
            body.textContent = '';

            if (activeTab === 'settings' && res.is_admin) {
                const editForm = document.createElement('form');
                editForm.className = 'verify-box';
                editForm.style.cssText = 'display:grid;gap:8px;margin:0;';

                const nInp = document.createElement('input');
                nInp.type = 'text';
                nInp.value = gFull.name || '';
                nInp.placeholder = 'Nomi';
                nInp.required = true;

                const dInp = document.createElement('input');
                dInp.type = 'text';
                dInp.value = gFull.description || '';
                dInp.placeholder = 'Tavsif...';

                const rowSel = document.createElement('div');
                rowSel.className = 'schedule-row';
                const kindSel = document.createElement('select');
                kindSel.className = 'lang-select';
                kindSel.disabled = !res.is_owner;
                kindSel.innerHTML = '<option value="group">👥 Guruh (hamma)</option><option value="channel">📢 Kanal (egasi/admin)</option>';
                kindSel.value = gFull.kind || 'group';

                const slowSel = document.createElement('select');
                slowSel.className = 'lang-select';
                slowSel.innerHTML = '<option value="0">⏱ Slow Mode: O\'chiq</option><option value="5">⏱ 5 soniya</option><option value="15">⏱ 15 soniya</option><option value="30">⏱ 30 soniya</option><option value="60">⏱ 1 daqiqa</option><option value="300">⏱ 5 daqiqa</option>';
                slowSel.value = String(gFull.slow_mode_sec || 0);
                rowSel.append(kindSel, slowSel);

                const privRow = document.createElement('label');
                privRow.className = 'notif-pref-row';
                const privLbl = document.createElement('span');
                privLbl.textContent = '🔐 Yopiq guruh/kanal (qo\'shilish tasdiq bilan)';
                const privChk = document.createElement('input');
                privChk.type = 'checkbox';
                privChk.checked = Boolean(gFull.is_private);
                privRow.append(privLbl, privChk);

                const rulesInp = document.createElement('textarea');
                rulesInp.rows = 2;
                rulesInp.value = gFull.rules_text || '';
                rulesInp.placeholder = '📜 Guruh/kanal qoidalari (ixtiyoriy)...';

                const banWordsInp = document.createElement('input');
                banWordsInp.type = 'text';
                banWordsInp.value = gFull.banned_words || '';
                banWordsInp.placeholder = '🚫 Taqiqlangan so\'zlar (vergul bilan: reklama, spam...)';

                [nInp, dInp, rulesInp, banWordsInp].forEach((i) => {
                    i.style.cssText = 'padding:8px 10px;border-radius:10px;border:1px solid var(--border-strong);background:var(--surface);color:var(--text);width:100%;';
                });

                const sBtn = document.createElement('button');
                sBtn.type = 'submit';
                sBtn.className = 'btn btn-primary btn-sm';
                sBtn.textContent = 'Saqlash';
                editForm.onsubmit = async (ev) => {
                    ev.preventDefault();
                    try {
                        const ur = await apiFetch('groups.php?action=update_info', {
                            method: 'POST',
                            body: JSON.stringify({
                                group_id: group.id,
                                name: nInp.value.trim(),
                                description: dInp.value.trim(),
                                kind: kindSel.value,
                                slow_mode_sec: Number(slowSel.value || 0),
                                is_private: privChk.checked,
                                rules_text: rulesInp.value.trim(),
                                banned_words: banWordsInp.value.trim(),
                            }),
                        });
                        showToast(ur.message);
                        group.name = nInp.value.trim();
                        if (onRefresh) await onRefresh();
                    } catch (err) { showToast(err.message); }
                };
                editForm.append(nInp, dInp, rowSel, privRow, rulesInp, banWordsInp, sBtn);
                body.appendChild(editForm);

                const avRow = document.createElement('div');
                avRow.className = 'verify-box';
                avRow.style.margin = '0';
                const avLbl = document.createElement('strong');
                avLbl.style.display = 'block';
                avLbl.textContent = '🖼 Guruh/Kanal rasmi (Avatar)';
                const avInp = document.createElement('input');
                avInp.type = 'file';
                avInp.accept = 'image/jpeg,image/png,image/webp';
                avInp.onchange = async () => {
                    const f = avInp.files[0];
                    if (!f) return;
                    const fd = new FormData();
                    fd.append('group_id', String(group.id));
                    fd.append('avatar', f);
                    try {
                        const ar = await apiFetch('groups.php?action=upload_avatar', { method: 'POST', body: fd });
                        showToast(ar.message);
                        if (onRefresh) await onRefresh();
                    } catch (err) { showToast(err.message); }
                };
                avRow.append(avLbl, avInp);
                body.appendChild(avRow);

                const invBox = document.createElement('div');
                invBox.className = 'verify-box';
                invBox.style.margin = '0';
                const iLbl = document.createElement('strong');
                iLbl.style.display = 'block';
                iLbl.textContent = '🔗 Taklif kodi & Havolasi';
                const iCode = document.createElement('code');
                iCode.style.cssText = 'display:inline-block;margin:6px 0;font-weight:700;font-size:0.95rem;';
                iCode.textContent = res.invite_token || 'Yo\'q';
                const iBtns = document.createElement('div');
                iBtns.className = 'schedule-row';
                const cpyBtn = document.createElement('button');
                cpyBtn.type = 'button';
                cpyBtn.className = 'btn btn-secondary btn-xs';
                cpyBtn.textContent = 'Havolani nusxalash';
                cpyBtn.onclick = () => {
                    const tok = iCode.textContent;
                    const link = `${window.location.origin}${window.location.pathname}?invite=${encodeURIComponent(tok)}`;
                    if (navigator.clipboard) navigator.clipboard.writeText(link).catch(() => {});
                    showToast(`Nusxalandi: ${tok}`);
                };
                const regBtn = document.createElement('button');
                regBtn.type = 'button';
                regBtn.className = 'btn btn-ghost btn-xs';
                regBtn.textContent = '🔄 Yangilash';
                regBtn.onclick = async () => {
                    try {
                        const rr = await apiFetch('groups.php?action=regenerate_invite', {
                            method: 'POST',
                            body: JSON.stringify({ group_id: group.id }),
                        });
                        iCode.textContent = rr.invite_token;
                        showToast(rr.message);
                    } catch (err) { showToast(err.message); }
                };
                iBtns.append(cpyBtn, regBtn);
                invBox.append(iLbl, iCode, iBtns);
                body.appendChild(invBox);
            } else if (activeTab === 'members') {
                if (res.is_admin) {
                    const addForm = document.createElement('form');
                    addForm.className = 'input-action-row';
                    const uInp = document.createElement('input');
                    uInp.type = 'text';
                    uInp.placeholder = '@username bilan a\'zo qo\'shish...';
                    const aBtn = document.createElement('button');
                    aBtn.type = 'submit';
                    aBtn.className = 'btn btn-primary btn-xs';
                    aBtn.textContent = '+ Qo\'shish';
                    addForm.onsubmit = async (ev) => {
                        ev.preventDefault();
                        const uname = uInp.value.trim().replace(/^@/, '');
                        if (!uname) return;
                        try {
                            const ar = await apiFetch('groups.php?action=add_member', {
                                method: 'POST',
                                body: JSON.stringify({ group_id: group.id, username: uname }),
                            });
                            showToast(ar.message);
                            uInp.value = '';
                            await loadTab();
                            if (onRefresh) await onRefresh();
                        } catch (err) { showToast(err.message); }
                    };
                    addForm.append(uInp, aBtn);
                    body.appendChild(addForm);
                }

                const mList = document.createElement('div');
                mList.style.cssText = 'display:grid;gap:6px;';
                (res.members || []).forEach((mem) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const left = document.createElement('span');
                    const roleTag = mem.role === 'owner' ? '👑 Egasi' : (mem.role === 'admin' ? '🛡 Admin' : 'A\'zo');
                    const mTag = mem.muted_until ? ' • 🔇' : '';
                    left.textContent = `@${mem.username} • ${roleTag}${mTag}`;
                    row.appendChild(left);

                    if (res.is_admin && mem.role !== 'owner') {
                        const acts = document.createElement('div');
                        acts.className = 'admin-actions';
                        if (res.is_owner) {
                            const pBtn = document.createElement('button');
                            pBtn.type = 'button';
                            pBtn.className = 'btn btn-secondary btn-xs';
                            pBtn.textContent = mem.role === 'admin' ? 'Adminni olish' : '🛡 Admin';
                            pBtn.onclick = async () => {
                                const mr = await apiFetch('groups.php?action=manage_member', {
                                    method: 'POST',
                                    body: JSON.stringify({ group_id: group.id, target_user_id: mem.user_id, operation: mem.role === 'admin' ? 'demote' : 'promote' }),
                                });
                                showToast(mr.message);
                                await loadTab();
                            };
                            acts.appendChild(pBtn);

                            const trBtn = document.createElement('button');
                            trBtn.type = 'button';
                            trBtn.className = 'btn btn-ghost btn-xs';
                            trBtn.title = 'Egalikni topshirish';
                            trBtn.textContent = '👑';
                            trBtn.onclick = async () => {
                                if (!window.confirm(`@${mem.username} ga guruh egaligini topshirasizmi?`)) return;
                                try {
                                    const tr = await apiFetch('groups.php?action=manage_member', {
                                        method: 'POST',
                                        body: JSON.stringify({ group_id: group.id, target_user_id: mem.user_id, operation: 'transfer_owner' }),
                                    });
                                    showToast(tr.message);
                                    await loadTab();
                                    if (onRefresh) await onRefresh();
                                } catch (err) { showToast(err.message); }
                            };
                            acts.appendChild(trBtn);
                        }
                        if (res.is_owner || mem.role !== 'admin') {
                            const muBtn = document.createElement('button');
                            muBtn.type = 'button';
                            muBtn.className = 'btn btn-ghost btn-xs';
                            muBtn.textContent = mem.muted_until ? '🔊 Ochish' : '🔇 1s';
                            muBtn.onclick = async () => {
                                const op = mem.muted_until ? 'unmute' : 'mute';
                                const mr = await apiFetch('groups.php?action=manage_member', {
                                    method: 'POST',
                                    body: JSON.stringify({ group_id: group.id, target_user_id: mem.user_id, operation: op, duration_minutes: 60 }),
                                });
                                showToast(mr.message);
                                await loadTab();
                            };
                            acts.appendChild(muBtn);

                            const bBtn = document.createElement('button');
                            bBtn.type = 'button';
                            bBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
                            bBtn.textContent = '🚫 Ban';
                            bBtn.onclick = async () => {
                                const br = await apiFetch('groups.php?action=manage_member', {
                                    method: 'POST',
                                    body: JSON.stringify({ group_id: group.id, target_user_id: mem.user_id, operation: 'ban' }),
                                });
                                showToast(br.message);
                                await loadTab();
                                if (onRefresh) await onRefresh();
                            };
                            acts.appendChild(bBtn);
                        }
                        row.appendChild(acts);
                    }
                    mList.appendChild(row);
                });
                body.appendChild(mList);

                if (res.is_admin && (res.bans_count || 0) > 0) {
                    const bansRes = await apiFetch(`groups.php?action=bans&group_id=${group.id}`);
                    const bHead = document.createElement('strong');
                    bHead.textContent = `🚫 Bloklangan foydalanuvchilar (${(bansRes.bans || []).length})`;
                    body.appendChild(bHead);
                    (bansRes.bans || []).forEach((b) => {
                        const row = document.createElement('div');
                        row.className = 'admin-row';
                        const left = document.createElement('span');
                        left.textContent = `@${b.username}${b.reason ? ' — ' + b.reason : ''}`;
                        const ub = document.createElement('button');
                        ub.type = 'button';
                        ub.className = 'btn btn-secondary btn-xs';
                        ub.textContent = 'Blokdan ochish';
                        ub.onclick = async () => {
                            const ur = await apiFetch('groups.php?action=manage_member', {
                                method: 'POST',
                                body: JSON.stringify({ group_id: group.id, target_user_id: b.user_id, operation: 'unban' }),
                            });
                            showToast(ur.message);
                            await loadTab();
                        };
                        row.append(left, ub);
                        body.appendChild(row);
                    });
                }
            } else if (activeTab === 'requests' && res.is_admin) {
                const jrRes = await apiFetch(`groups.php?action=join_requests&group_id=${group.id}`);
                const reqs = jrRes.requests || [];
                if (!reqs.length) {
                    body.appendChild(createEmptyState({
                        icon: 'users',
                        title: 'So\'rovlar yo\'q',
                        subtitle: 'Kutilayotgan qo\'shilish so\'rovlari hozircha mavjud emas.',
                        compact: true,
                    }));
                } else {
                    reqs.forEach((rq) => {
                        const row = document.createElement('div');
                        row.className = 'admin-row';
                        const left = document.createElement('div');
                        const t = document.createElement('strong');
                        t.textContent = `@${rq.username}`;
                        const s = document.createElement('div');
                        s.className = 'muted';
                        s.textContent = rq.note || formatDate(rq.created_at);
                        left.append(t, s);

                        const acts = document.createElement('div');
                        acts.className = 'admin-actions';
                        ['approve', 'reject'].forEach((dec) => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            b.className = dec === 'approve' ? 'btn btn-primary btn-xs' : 'btn btn-ghost btn-xs btn-danger-text';
                            b.textContent = dec === 'approve' ? '✓ Qabul' : '× Rad';
                            b.onclick = async () => {
                                const rr = await apiFetch('groups.php?action=review_join_request', {
                                    method: 'POST',
                                    body: JSON.stringify({ group_id: group.id, user_id: rq.user_id, decision: dec }),
                                });
                                showToast(rr.message);
                                await loadTab();
                                if (onRefresh) await onRefresh();
                            };
                            acts.appendChild(b);
                        });
                        row.append(left, acts);
                        body.appendChild(row);
                    });
                }
            } else if (activeTab === 'stats' && res.is_admin) {
                const stRes = await apiFetch(`groups.php?action=stats&group_id=${group.id}`);
                const s = stRes.stats || {};
                const grid = document.createElement('div');
                grid.className = 'group-admin-stats-grid';
                [
                    ['A\'zolar', s.members_count || 0],
                    ['Adminlar', s.admins_count || 0],
                    ['Jami xabarlar', s.messages_count || 0],
                    ['7 kunlik', s.messages_7d || 0],
                    ['Ko\'rishlar 👁', s.total_views || 0],
                    ['So\'rovnomalar', s.polls_count || 0],
                ].forEach(([lbl, val]) => {
                    const card = document.createElement('div');
                    card.className = 'admin-stat-box';
                    card.innerHTML = `<strong>${val}</strong><small class="muted">${lbl}</small>`;
                    grid.appendChild(card);
                });
                body.appendChild(grid);

                const tops = stRes.top_members || [];
                if (tops.length) {
                    const th = document.createElement('strong');
                    th.textContent = '🏆 Eng faol a\'zolar';
                    body.appendChild(th);
                    tops.forEach((tm) => {
                        const r = document.createElement('div');
                        r.className = 'admin-row';
                        r.innerHTML = `<span>@${tm.username}</span><strong>${tm.msg_count} xabar</strong>`;
                        body.appendChild(r);
                    });
                }
            } else if (activeTab === 'logs' && res.is_admin) {
                const stRes = await apiFetch(`groups.php?action=stats&group_id=${group.id}`);
                const logs = stRes.logs || [];
                if (!logs.length) {
                    body.appendChild(createEmptyState({
                        icon: 'shield',
                        title: 'Jurnal bo\'sh',
                        subtitle: 'Admin amallari jurnali hozircha bo\'sh.',
                        compact: true,
                    }));
                } else {
                    logs.forEach((lg) => {
                        const row = document.createElement('div');
                        row.className = 'group-log-row';
                        row.innerHTML = `<strong>@${lg.actor_username}</strong> → <code>${lg.action_type}</code>${lg.target_username ? ' @' + lg.target_username : ''}${lg.details ? ' • ' + lg.details : ''}<div class="muted" style="font-size:0.75rem">${formatDate(lg.created_at)}</div>`;
                        body.appendChild(row);
                    });
                }
            }
        } catch (err) {
            body.textContent = err.message;
        }
    };
    loadTab();
}

/* ---------------- Subtext / Context Notes ---------------- */

function renderContextNotesBlock(container, postId, notes) {
    container.textContent = '';
    const list = Array.isArray(notes) ? notes : [];
    if (list.length === 0) return;

    list.forEach((n) => {
        const box = document.createElement('div');
        box.className = 'context-notes-box';

        const head = document.createElement('div');
        head.className = 'context-note-head';
        const title = document.createElement('span');
        title.style.display = 'inline-flex';
        title.style.alignItems = 'center';
        title.style.gap = '5px';
        title.append(
            createUiIcon(n.is_promoted ? 'sparkles' : 'note', 'ui-icon-xs'),
            document.createTextNode(n.is_promoted ? 'Jamoa kontekst izohi' : 'Taklif qilingan kontekst')
        );
        const author = document.createElement('span');
        author.className = 'muted';
        author.textContent = `@${n.username}`;
        head.append(title, author);

        const body = document.createElement('div');
        body.style.fontSize = '0.88rem';
        body.textContent = n.note_text;

        const act = document.createElement('div');
        act.className = 'context-note-actions';

        const upBtn = document.createElement('button');
        upBtn.type = 'button';
        upBtn.className = `reaction-btn${n.my_vote === 'helpful' ? ' active' : ''}`;
        upBtn.append(createUiIcon('thumbs-up', 'ui-icon-xs'), document.createTextNode(` Foydali (${n.helpful_count || 0})`));
        upBtn.onclick = async () => {
            const r = await apiFetch('notes.php?action=vote', {
                method: 'POST',
                body: JSON.stringify({ note_id: n.id, is_helpful: true }),
            });
            renderContextNotesBlock(container, postId, r.context_notes || []);
        };

        const downBtn = document.createElement('button');
        downBtn.type = 'button';
        downBtn.className = `reaction-btn${n.my_vote === 'unhelpful' ? ' active' : ''}`;
        downBtn.append(createUiIcon('thumbs-down', 'ui-icon-xs'), document.createTextNode(` (${n.unhelpful_count || 0})`));
        downBtn.onclick = async () => {
            const r = await apiFetch('notes.php?action=vote', {
                method: 'POST',
                body: JSON.stringify({ note_id: n.id, is_helpful: false }),
            });
            renderContextNotesBlock(container, postId, r.context_notes || []);
        };

        act.append(upBtn, downBtn);
        if (n.is_owner) {
            const delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'btn btn-ghost btn-xs btn-danger-text';
            delBtn.textContent = 'O\'chirish';
            delBtn.onclick = async () => {
                const r = await apiFetch('notes.php?action=delete', {
                    method: 'POST',
                    body: JSON.stringify({ note_id: n.id }),
                });
                renderContextNotesBlock(container, postId, r.context_notes || []);
            };
            act.appendChild(delBtn);
        }

        box.append(head, body, act);
        container.appendChild(box);
    });
}

/* ---------------- Audio Spaces (spaces.html) ---------------- */

async function initSpacesPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('spaces_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Audio Xonalar o\'chirilgan', 'Administrator audio xonalar bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const lobby = document.getElementById('spacesLobbySection');
    const stage = document.getElementById('spaceStageSection');
    const listEl = document.getElementById('spacesList');
    const createForm = document.getElementById('createSpaceForm');
    const titleInput = document.getElementById('spaceTitleInput');
    const stageTitle = document.getElementById('spaceStageTitle');
    const stageHost = document.getElementById('spaceStageHost');
    const participantsEl = document.getElementById('spaceParticipantsList');
    const audioBox = document.getElementById('spaceAudioContainer');
    const muteBtn = document.getElementById('spaceMuteBtn');
    const handBtn = document.getElementById('raiseHandBtn');
    const leaveBtn = document.getElementById('leaveOrEndSpaceBtn');

    let activeSpaceId = 0;
    let isHost = false;
    let hostId = 0;
    let myRole = 'listener';
    let lastSigId = 0;
    let pollTimer = null;
    let localStream = null;
    let iceServers = [];
    const peers = new Map();

    const cleanupSpace = () => {
        clearInterval(pollTimer);
        pollTimer = null;
        peers.forEach((pc) => pc.close());
        peers.clear();
        audioBox.textContent = '';
        if (localStream) {
            localStream.getTracks().forEach((t) => t.stop());
            localStream = null;
        }
        activeSpaceId = 0;
        lastSigId = 0;
        stage.classList.add('hidden');
        lobby.classList.remove('hidden');
        loadSpaces();
    };

    const ensureMicForSpeaker = async () => {
        if (localStream || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) return;
        try {
            localStream = await navigator.mediaDevices.getUserMedia({ audio: true, video: false });
        } catch {
            showToast('Mikrofonga ruxsat berilmadi');
        }
    };

    const loadSpaces = async () => {
        listEl.replaceChildren(createSkeletonRows(2));
        try {
            const res = await apiFetch('spaces.php');
            listEl.textContent = '';
            const items = Array.isArray(res.spaces) ? res.spaces : [];
            if (items.length === 0) {
                listEl.appendChild(createEmptyState({
                    icon: 'mic',
                    title: 'Faol audio xonalar yo\'q',
                    subtitle: 'Yangi jonli ovozli suhbat xonasi oching va tinglovchilarni taklif qiling.',
                    compact: true,
                }));
                return;
            }
            items.forEach((s) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const t = document.createElement('strong');
                t.style.display = 'inline-flex';
                t.style.alignItems = 'center';
                t.style.gap = '6px';
                t.append(createUiIcon('mic', 'ui-icon-xs'), document.createTextNode(s.title));
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.textContent = `@${s.host_username} • ${s.participants_count} ishtirokchi (${s.speakers_count} spiker)`;
                info.append(t, sub);

                const joinBtn = document.createElement('button');
                joinBtn.type = 'button';
                joinBtn.className = 'btn btn-primary btn-sm';
                joinBtn.textContent = 'Kirish';
                joinBtn.onclick = () => enterSpace(s.id, false);
                row.append(info, joinBtn);
                listEl.appendChild(row);
            });
        } catch (err) {
            listEl.replaceChildren(createErrorState({
                title: 'Xonalarni yuklab bo\'lmadi',
                subtitle: err.message,
                onRetry: loadSpaces,
                compact: true,
            }));
            showToast(err.message);
        }
    };

    const enterSpace = async (spaceId, createdByMe) => {
        try {
            if (!createdByMe) {
                const jr = await apiFetch('spaces.php?action=join', {
                    method: 'POST',
                    body: JSON.stringify({ space_id: spaceId }),
                });
                myRole = jr.role || 'listener';
                iceServers = jr.ice_servers || [];
            } else {
                myRole = 'host';
            }
            activeSpaceId = spaceId;
            isHost = createdByMe || myRole === 'host';
            if (myRole === 'host' || myRole === 'speaker') {
                await ensureMicForSpeaker();
            }
            lobby.classList.add('hidden');
            stage.classList.remove('hidden');
            muteBtn.classList.toggle('hidden', myRole === 'listener');
            handBtn.classList.toggle('hidden', isHost);
            leaveBtn.textContent = isHost ? 'Xonani yakunlash' : 'Chiqish';

            clearInterval(pollTimer);
            await pollSpaceOnce();
            pollTimer = setInterval(pollSpaceOnce, 1500);
        } catch (err) {
            showToast(err.message);
        }
    };

    const pollSpaceOnce = async () => {
        if (!activeSpaceId) return;
        try {
            const res = await apiFetch(`spaces.php?space_id=${activeSpaceId}&after_id=${lastSigId}`);
            if (res.space.status !== 'live') {
                showToast('Audio xona yakunlandi');
                cleanupSpace();
                return;
            }
            hostId = res.space.host_id;
            stageTitle.replaceChildren(createUiIcon('mic', 'ui-icon-sm'), document.createTextNode(res.space.title));
            stageHost.textContent = `Egasi: @${res.space.host_username}`;

            participantsEl.textContent = '';
            (res.participants || []).forEach((p) => {
                if (p.user_id === me.id && p.role !== myRole) {
                    myRole = p.role;
                    muteBtn.classList.toggle('hidden', myRole === 'listener');
                    if (myRole === 'speaker') ensureMicForSpeaker();
                }
                const row = document.createElement('div');
                row.className = 'admin-row';
                const lbl = document.createElement('span');
                const badge = p.role === 'host' ? 'Host' : (p.role === 'speaker' ? 'Spiker' : 'Tinglovchi');
                const hand = p.hand_raised ? ' • Qo\'l ko\'tardi' : '';
                lbl.textContent = `@${p.username} — ${badge}${hand}`;
                row.appendChild(lbl);

                if (isHost && p.role !== 'host') {
                    const promBtn = document.createElement('button');
                    promBtn.type = 'button';
                    promBtn.className = 'btn btn-secondary btn-xs';
                    promBtn.textContent = p.role === 'speaker' ? 'Tinglovchiga' : 'Spiker qilish';
                    promBtn.onclick = async () => {
                        await apiFetch('spaces.php?action=promote', {
                            method: 'POST',
                            body: JSON.stringify({
                                space_id: activeSpaceId,
                                user_id: p.user_id,
                                role: p.role === 'speaker' ? 'listener' : 'speaker',
                            }),
                        });
                        pollSpaceOnce();
                    };
                    row.appendChild(promBtn);
                }
                participantsEl.appendChild(row);
            });

            for (const sig of res.signals || []) {
                lastSigId = Math.max(lastSigId, sig.id);
                await handleSpaceSignal(sig);
            }
        } catch {
            // Davom etish
        }
    };

    const handleSpaceSignal = async (sig) => {
        if (typeof RTCPeerConnection === 'undefined') return;
        let data = null;
        try { data = JSON.parse(sig.payload); } catch { data = null; }
        const peerUid = sig.sender_id;

        if (isHost && sig.signal_type === 'join') {
            if (peers.has(peerUid)) peers.get(peerUid).close();
            const pc = new RTCPeerConnection({ iceServers });
            peers.set(peerUid, pc);
            if (localStream) {
                localStream.getTracks().forEach((tr) => pc.addTrack(tr, localStream));
            }
            pc.ontrack = (ev) => {
                const stream = (ev.streams && ev.streams[0]) ? ev.streams[0] : (ev.track ? new MediaStream([ev.track]) : null);
                if (stream) {
                    const aud = document.createElement('audio');
                    aud.autoplay = true;
                    aud.srcObject = stream;
                    audioBox.appendChild(aud);
                    aud.play().catch(() => {});
                }
            };
            pc.onicecandidate = (ev) => {
                if (ev.candidate && activeSpaceId) {
                    apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'space',
                            channel_id: activeSpaceId,
                            target_id: peerUid,
                            signal_type: 'ice',
                            payload: ev.candidate,
                        }),
                    }).catch(() => {});
                }
            };
            const offer = await pc.createOffer({ offerToReceiveAudio: true });
            await pc.setLocalDescription(offer);
            await apiFetch('rtc.php?action=signal', {
                method: 'POST',
                body: JSON.stringify({
                    channel_type: 'space',
                    channel_id: activeSpaceId,
                    target_id: peerUid,
                    signal_type: 'offer',
                    payload: offer,
                }),
            });
        } else if (sig.signal_type === 'offer' && data) {
            if (peers.has(peerUid)) peers.get(peerUid).close();
            const pc = new RTCPeerConnection({ iceServers });
            peers.set(peerUid, pc);
            if (localStream) {
                localStream.getTracks().forEach((tr) => pc.addTrack(tr, localStream));
            }
            pc.ontrack = (ev) => {
                const stream = (ev.streams && ev.streams[0]) ? ev.streams[0] : (ev.track ? new MediaStream([ev.track]) : null);
                if (stream) {
                    const aud = document.createElement('audio');
                    aud.autoplay = true;
                    aud.srcObject = stream;
                    audioBox.appendChild(aud);
                    aud.play().catch(() => {});
                }
            };
            pc.onicecandidate = (ev) => {
                if (ev.candidate && activeSpaceId) {
                    apiFetch('rtc.php?action=signal', {
                        method: 'POST',
                        body: JSON.stringify({
                            channel_type: 'space',
                            channel_id: activeSpaceId,
                            target_id: peerUid,
                            signal_type: 'ice',
                            payload: ev.candidate,
                        }),
                    }).catch(() => {});
                }
            };
            await pc.setRemoteDescription(new RTCSessionDescription(data));
            const ans = await pc.createAnswer();
            await pc.setLocalDescription(ans);
            await apiFetch('rtc.php?action=signal', {
                method: 'POST',
                body: JSON.stringify({
                    channel_type: 'space',
                    channel_id: activeSpaceId,
                    target_id: peerUid,
                    signal_type: 'answer',
                    payload: ans,
                }),
            });
        } else if (sig.signal_type === 'answer' && data && peers.has(peerUid)) {
            await peers.get(peerUid).setRemoteDescription(new RTCSessionDescription(data));
        } else if (sig.signal_type === 'ice' && data && peers.has(peerUid)) {
            await peers.get(peerUid).addIceCandidate(new RTCIceCandidate(data)).catch(() => {});
        } else if (sig.signal_type === 'leave' && peers.has(peerUid)) {
            peers.get(peerUid).close();
            peers.delete(peerUid);
        }
    };

    createForm.onsubmit = async (e) => {
        e.preventDefault();
        const title = titleInput.value.trim();
        if (!title) return;
        try {
            const res = await apiFetch('spaces.php?action=create', {
                method: 'POST',
                body: JSON.stringify({ title }),
            });
            iceServers = res.ice_servers || [];
            titleInput.value = '';
            await enterSpace(res.space_id, true);
        } catch (err) {
            showToast(err.message);
        }
    };

    muteBtn.onclick = () => {
        if (!localStream) return;
        const tr = localStream.getAudioTracks()[0];
        if (!tr) return;
        tr.enabled = !tr.enabled;
        muteBtn.replaceChildren(
            createUiIcon(tr.enabled ? 'mic' : 'mic-off', 'ui-icon-xs'),
            document.createTextNode(tr.enabled ? 'Mikrofon' : 'O\'chiq')
        );
    };

    handBtn.onclick = async () => {
        if (!activeSpaceId) return;
        const r = await apiFetch('spaces.php?action=raise_hand', {
            method: 'POST',
            body: JSON.stringify({ space_id: activeSpaceId }),
        });
        handBtn.textContent = r.hand_raised ? 'Qo\'l ko\'tarilgan' : 'Qo\'l ko\'tarish';
    };

    leaveBtn.onclick = async () => {
        if (!activeSpaceId) return;
        await apiFetch(`spaces.php?action=${isHost ? 'end' : 'leave'}`, {
            method: 'POST',
            body: JSON.stringify({ space_id: activeSpaceId }),
        }).catch(() => {});
        cleanupSpace();
    };

    document.getElementById('refreshSpacesBtn').onclick = loadSpaces;
    await loadSpaces();
}

/* ---------------- Reels 9:16 Vertikal Video Lenta (reels.html) ---------------- */

async function initReelsPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('reels_enabled')) {
        const upBtn = document.getElementById('openReelUploadBtn');
        if (upBtn) upBtn.classList.add('hidden');
        renderDisabledFeaturePage('.shell-content', 'Reels o\'chirilgan', 'Administrator qisqa videolar (Reels) bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const stage = document.getElementById('reelsStage');
    const prevBtn = document.getElementById('reelPrevBtn');
    const nextBtn = document.getElementById('reelNextBtn');
    const muteBtn = document.getElementById('reelMuteGlobalBtn');
    const openUploadBtn = document.getElementById('openReelUploadBtn');
    const uploadModal = document.getElementById('reelUploadModal');
    const closeUploadBtn = document.getElementById('closeReelUploadBtn');
    const uploadForm = document.getElementById('reelUploadForm');
    const cmtModal = document.getElementById('reelCommentsModal');
    const closeCmtBtn = document.getElementById('closeReelCommentsBtn');
    const cmtList = document.getElementById('reelCommentsList');
    const cmtForm = document.getElementById('reelCommentForm');
    const cmtInput = document.getElementById('reelCommentInput');

    if (!stage) return;

    let reelsMuted = true;
    let activeCommentPostId = 0;

    const syncMuteUI = () => {
        if (muteBtn) muteBtn.textContent = reelsMuted ? 'Ovoz: Jim' : 'Ovoz: Yoqiq';
        stage.querySelectorAll('.reel-video').forEach((v) => { v.muted = reelsMuted; });
    };

    if (muteBtn) {
        muteBtn.onclick = () => {
            reelsMuted = !reelsMuted;
            syncMuteUI();
        };
    }

    if (prevBtn) prevBtn.onclick = () => stage.scrollBy({ top: -stage.clientHeight, behavior: 'smooth' });
    if (nextBtn) nextBtn.onclick = () => stage.scrollBy({ top: stage.clientHeight, behavior: 'smooth' });

    if (openUploadBtn && uploadModal && closeUploadBtn && uploadForm) {
        openUploadBtn.onclick = () => uploadModal.classList.remove('hidden');
        closeUploadBtn.onclick = () => uploadModal.classList.add('hidden');
        uploadModal.onclick = (e) => { if (e.target === uploadModal) uploadModal.classList.add('hidden'); };

        uploadForm.onsubmit = async (e) => {
            e.preventDefault();
            const vFile = document.getElementById('reelVideoInput')?.files[0] || null;
            const caption = document.getElementById('reelCaptionInput')?.value.trim() || '';
            const visibility = document.getElementById('reelVisibilitySelect')?.value || 'public';
            if (!vFile) {
                showToast('Video fayl tanlang');
                return;
            }
            if (!ALLOWED_VIDEO_TYPES.includes(vFile.type) || vFile.size > MAX_VIDEO_BYTES) {
                showToast('MP4 yoki WEBM video (max 25 MB) tanlang');
                return;
            }
            const fd = new FormData();
            fd.append('video', vFile);
            fd.append('content', caption);
            fd.append('visibility', visibility);
            try {
                await apiFetch('posts.php', { method: 'POST', body: fd });
                uploadForm.reset();
                uploadModal.classList.add('hidden');
                showToast('Reel muvaffaqiyatli yuklandi!');
                await loadReels();
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    const openReelComments = async (post, countEl) => {
        if (!cmtModal || !cmtList || !cmtForm) return;
        activeCommentPostId = post.id;
        cmtList.replaceChildren(createSkeletonRows(2));
        cmtModal.classList.remove('hidden');
        try {
            const res = await apiFetch(`comments.php?post_id=${post.id}`);
            const list = Array.isArray(res.comments) ? res.comments : [];
            cmtList.textContent = '';
            if (list.length === 0) {
                cmtList.appendChild(createEmptyState({ icon: 'comment', title: 'Hali izohlar yo\'q', compact: true }));
            } else {
                list.forEach((c) => {
                    const row = document.createElement('div');
                    row.className = 'comment-item';
                    const a = document.createElement('strong');
                    a.textContent = `@${c.username}: `;
                    const tx = document.createElement('span');
                    tx.textContent = c.content;
                    row.append(a, tx);
                    cmtList.appendChild(row);
                });
            }
        } catch (err) {
            cmtList.textContent = err.message;
        }
        cmtForm.onsubmit = async (ev) => {
            ev.preventDefault();
            const txt = cmtInput.value.trim();
            if (!txt || !activeCommentPostId) return;
            try {
                await apiFetch('comments.php', {
                    method: 'POST',
                    body: JSON.stringify({ post_id: activeCommentPostId, content: txt }),
                });
                cmtInput.value = '';
                post.comments_count = Number(post.comments_count || 0) + 1;
                if (countEl) countEl.textContent = String(post.comments_count);
                await openReelComments(post, countEl);
            } catch (err) {
                showToast(err.message);
            }
        };
    };

    if (closeCmtBtn && cmtModal) {
        closeCmtBtn.onclick = () => cmtModal.classList.add('hidden');
        cmtModal.onclick = (e) => { if (e.target === cmtModal) cmtModal.classList.add('hidden'); };
    }

    let reelObserver = null;

    const loadReels = async () => {
        stage.replaceChildren(createSkeletonFeed(1));
        try {
            const res = await apiFetch('posts.php?feed=reels&limit=15&offset=0');
            const list = Array.isArray(res.posts) ? res.posts : [];
            stage.textContent = '';
            if (list.length === 0) {
                stage.appendChild(createEmptyState({
                    icon: 'video',
                    title: 'Reels videolari hali yo\'q',
                    subtitle: 'Yuqoridagi "+ Reel yuklash" tugmasi orqali birinchi qisqa videoni joylang!',
                    actionLabel: '+ Reel yuklash',
                    onAction: () => openUploadBtn?.click(),
                }));
                return;
            }

            if (reelObserver) reelObserver.disconnect();
            reelObserver = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    const v = entry.target.querySelector('.reel-video');
                    if (!v) return;
                    if (entry.isIntersecting) {
                        v.muted = reelsMuted;
                        v.play().catch(() => {});
                    } else {
                        v.pause();
                    }
                });
            }, { root: stage, threshold: 0.65 });

            list.forEach((post) => {
                const slide = document.createElement('section');
                slide.className = 'reel-slide';

                const v = document.createElement('video');
                v.className = 'reel-video';
                v.src = post.video_path;
                v.loop = true;
                v.playsInline = true;
                v.muted = reelsMuted;
                v.onclick = () => {
                    if (v.paused) v.play().catch(() => {});
                    else v.pause();
                };
                slide.appendChild(v);

                const bottom = document.createElement('div');
                bottom.className = 'reel-overlay-bottom';
                const aRow = document.createElement('div');
                aRow.className = 'reel-author-row';
                aRow.appendChild(createAvatarNode(post.username, post.author_avatar));
                const aLink = document.createElement('a');
                aLink.href = `profile.html?username=${encodeURIComponent(post.username)}`;
                aLink.style.color = '#fff';
                aLink.style.fontWeight = '700';
                aLink.style.textDecoration = 'none';
                aLink.textContent = `@${post.username}`;
                aRow.appendChild(aLink);

                const cap = document.createElement('p');
                cap.className = 'reel-caption';
                cap.textContent = post.content || '';
                bottom.append(aRow, cap);
                slide.appendChild(bottom);

                const side = document.createElement('div');
                side.className = 'reel-side-actions';

                const wrapAct = (iconName, countVal, onClick, isLiked = false) => {
                    const box = document.createElement('div');
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = `reel-action-btn${isLiked ? ' liked' : ''}`;
                    btn.appendChild(createUiIcon(iconName, 'ui-icon-sm'));
                    const cnt = document.createElement('div');
                    cnt.className = 'reel-action-count';
                    cnt.textContent = String(countVal);
                    btn.onclick = () => onClick(btn, cnt);
                    box.append(btn, cnt);
                    return { box, btn, cnt };
                };

                const likeAct = wrapAct(post.is_liked ? 'heart-filled' : 'heart', post.likes_count || 0, async (btn, cnt) => {
                    try {
                        const r = await apiFetch('like.php', {
                            method: 'POST',
                            body: JSON.stringify({ post_id: post.id }),
                        });
                        post.is_liked = Boolean(r.liked);
                        btn.classList.toggle('liked', post.is_liked);
                        btn.replaceChildren(createUiIcon(post.is_liked ? 'heart-filled' : 'heart', 'ui-icon-sm'));
                        cnt.textContent = String(r.likes_count || 0);
                    } catch (err) {
                        showToast(err.message);
                    }
                }, post.is_liked);

                const cmtAct = wrapAct('comment', post.comments_count || 0, (_b, cnt) => openReelComments(post, cnt));
                const bmAct = wrapAct(post.is_bookmarked ? 'bookmark-filled' : 'bookmark', 'Saqlash', async (btn) => {
                    try {
                        const r = await apiFetch('bookmarks.php', {
                            method: 'POST',
                            body: JSON.stringify({ post_id: post.id }),
                        });
                        btn.replaceChildren(createUiIcon(r.bookmarked ? 'bookmark-filled' : 'bookmark', 'ui-icon-sm'));
                        showToast(r.bookmarked ? 'Saqlandi' : 'Saqlashdan olindi');
                    } catch (err) {
                        showToast(err.message);
                    }
                });

                side.append(likeAct.box, cmtAct.box, bmAct.box);
                if (isFeatureOn('posts_create_enabled')) {
                    const duetAct = wrapAct('video', 'Duet', () => openDuetStitchModal(post));
                    side.appendChild(duetAct.box);
                }
                if (!post.is_owner && typeof openDonateModal === 'function') {
                    const donAct = wrapAct('donate', 'Donat', () => openDonateModal(post, () => {}));
                    side.appendChild(donAct.box);
                }

                slide.appendChild(side);
                stage.appendChild(slide);
                reelObserver.observe(slide);
            });
        } catch (err) {
            stage.replaceChildren(createErrorState({
                title: 'Reels yuklanmadi',
                subtitle: err.message,
                onRetry: loadReels,
            }));
        }
    };

    await loadReels();
}

/* ---------------- Watch Party (watch.html — MP4 & YouTube) ---------------- */

function extractYouTubeVideoId(rawUrl) {
    const s = String(rawUrl || '').trim();
    if (!s) return null;
    try {
        const u = new URL(s);
        const host = u.hostname.replace(/^www\./i, '').toLowerCase();
        if (host === 'youtu.be') {
            const id = u.pathname.replace(/^\/+/, '').split('/')[0];
            return /^[a-zA-Z0-9_-]{11}$/.test(id) ? id : null;
        }
        if (host === 'youtube.com' || host === 'm.youtube.com' || host === 'music.youtube.com') {
            const vParam = u.searchParams.get('v');
            if (vParam && /^[a-zA-Z0-9_-]{11}$/.test(vParam)) return vParam;
            const parts = u.pathname.split('/').filter(Boolean);
            if (parts.length >= 2 && ['shorts', 'live', 'embed', 'v'].includes(parts[0])) {
                if (/^[a-zA-Z0-9_-]{11}$/.test(parts[1])) return parts[1];
            }
        }
    } catch {
        // Fallback regex
    }
    const m = s.match(/(?:youtube\.com\/(?:watch\?.*v=|shorts\/|live\/|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i);
    return m ? m[1] : null;
}

let miloYtApiPromise = null;
function loadYouTubeIframeApi() {
    if (window.YT && typeof window.YT.Player === 'function') {
        return Promise.resolve(window.YT);
    }
    if (miloYtApiPromise) return miloYtApiPromise;
    miloYtApiPromise = new Promise((resolve, reject) => {
        const prevReady = window.onYouTubeIframeAPIReady;
        window.onYouTubeIframeAPIReady = () => {
            if (typeof prevReady === 'function') {
                try { prevReady(); } catch {}
            }
            resolve(window.YT);
        };
        const existing = document.querySelector('script[src*="youtube.com/iframe_api"]');
        if (!existing) {
            const sc = document.createElement('script');
            sc.src = 'https://www.youtube.com/iframe_api';
            sc.async = true;
            sc.onerror = () => reject(new Error('YouTube IFrame API yuklanmadi'));
            document.head.appendChild(sc);
        }
        setTimeout(() => {
            if (window.YT && typeof window.YT.Player === 'function') resolve(window.YT);
        }, 4500);
    });
    return miloYtApiPromise;
}

async function initWatchPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('watch_party_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Watch Party o\'chirilgan', 'Administrator Watch Party bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const lobbySec = document.getElementById('watchLobbySection');
    const roomSec = document.getElementById('watchRoomSection');
    const toggleCreateBtn = document.getElementById('toggleCreateWatchBtn');
    const createForm = document.getElementById('createWatchForm');
    const listEl = document.getElementById('watchPartiesList');
    const backBtn = document.getElementById('backToWatchLobbyBtn');
    const roomTitleEl = document.getElementById('watchRoomTitle');
    const roomMetaEl = document.getElementById('watchRoomMeta');
    const ytWrap = document.getElementById('watchYoutubeWrap');
    const videoEl = document.getElementById('watchVideoEl');
    const syncStatusEl = document.getElementById('watchSyncStatus');
    const syncNowBtn = document.getElementById('watchSyncNowBtn');
    const endRoomBtn = document.getElementById('endWatchRoomBtn');
    const chatBox = document.getElementById('watchChatMessages');
    const chatForm = document.getElementById('watchChatForm');
    const chatInput = document.getElementById('watchChatInput');

    if (!lobbySec || !roomSec || !listEl) return;

    let activePartyId = 0;
    let isPartyHost = false;
    let hostInteractedLocally = false;
    let suppressSyncEvents = false;
    let lastPartyMsgId = 0;
    let partyPollTimer = null;
    let activeYtId = null;
    let ytPlayer = null;
    let ytReady = false;
    let viewerAudioUnlocked = false;
    let latestPartyState = null;

    let unmuteBtn = document.getElementById('watchUnmuteBtn');
    if (!unmuteBtn && syncNowBtn?.parentElement) {
        unmuteBtn = document.createElement('button');
        unmuteBtn.id = 'watchUnmuteBtn';
        unmuteBtn.type = 'button';
        unmuteBtn.className = 'btn btn-primary btn-sm hidden';
        unmuteBtn.textContent = '🔊 Ovozni yoqish';
        syncNowBtn.parentElement.insertBefore(unmuteBtn, syncNowBtn);
    }

    const setUnmuteVisible = (visible) => {
        if (!unmuteBtn) return;
        const actingHost = isPartyHost && hostInteractedLocally;
        unmuteBtn.classList.toggle('hidden', !visible || actingHost);
    };

    const unlockViewerAudio = () => {
        viewerAudioUnlocked = true;
        setUnmuteVisible(false);
        if (activeYtId && ytPlayer && ytReady) {
            try {
                if (typeof ytPlayer.unMute === 'function') ytPlayer.unMute();
                if (typeof ytPlayer.setVolume === 'function') ytPlayer.setVolume(100);
            } catch {}
        }
        if (!activeYtId && videoEl) {
            try {
                videoEl.muted = false;
                videoEl.volume = 1;
            } catch {}
        }
    };

    if (unmuteBtn) {
        unmuteBtn.onclick = unlockViewerAudio;
    }

    const playViewerVideo = async (el) => {
        if (!el) return;
        if (!viewerAudioUnlocked) {
            el.muted = true;
            setUnmuteVisible(true);
            await el.play().catch(() => {});
            return;
        }
        el.muted = false;
        try {
            await el.play();
        } catch {
            el.muted = true;
            viewerAudioUnlocked = false;
            setUnmuteVisible(true);
            await el.play().catch(() => {});
        }
    };

    if (toggleCreateBtn && createForm) {
        toggleCreateBtn.onclick = () => createForm.classList.toggle('hidden');
    }

    const loadParties = async () => {
        listEl.replaceChildren(createSkeletonRows(2));
        try {
            const res = await apiFetch('features.php?action=watch_parties');
            const parties = Array.isArray(res.parties) ? res.parties : [];
            listEl.textContent = '';
            if (parties.length === 0) {
                listEl.appendChild(createEmptyState({
                    icon: 'screen',
                    title: 'Faol Watch Party xonalari yo\'q',
                    subtitle: '"+ Xona ochish" tugmasi orqali do\'stlar bilan YouTube yoki video tomosha boshlang!',
                    compact: true,
                }));
                return;
            }
            parties.forEach((p) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                const info = document.createElement('div');
                const t = document.createElement('strong');
                const ytTag = extractYouTubeVideoId(p.media_url) ? '▶ YouTube • ' : '';
                t.textContent = `${ytTag}${p.title}`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.style.fontSize = '0.82rem';
                sub.textContent = `Boshlovchi: @${p.host_username} • ${p.is_playing ? 'Ijro etilmoqda' : 'Pauzada'}`;
                info.append(t, sub);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-primary btn-sm';
                btn.textContent = 'Qo\'shilish';
                btn.onclick = () => enterParty(p.id);
                row.append(info, btn);
                listEl.appendChild(row);
            });
        } catch (err) {
            listEl.replaceChildren(createErrorState({ title: 'Xonalar yuklanmadi', subtitle: err.message, onRetry: loadParties, compact: true }));
        }
    };

    const destroyYtPlayer = () => {
        ytReady = false;
        activeYtId = null;
        if (ytPlayer && typeof ytPlayer.destroy === 'function') {
            try { ytPlayer.destroy(); } catch {}
        }
        ytPlayer = null;
        if (ytWrap) {
            ytWrap.textContent = '';
            ytWrap.classList.add('hidden');
        }
    };

    const leavePartyRoom = () => {
        clearInterval(partyPollTimer);
        partyPollTimer = null;
        activePartyId = 0;
        isPartyHost = false;
        hostInteractedLocally = false;
        suppressSyncEvents = false;
        viewerAudioUnlocked = false;
        latestPartyState = null;
        setUnmuteVisible(false);
        destroyYtPlayer();
        if (videoEl) {
            videoEl.onplay = null;
            videoEl.onpause = null;
            videoEl.onseeked = null;
            videoEl.onloadedmetadata = null;
            videoEl.pause();
            videoEl.removeAttribute('src');
            videoEl.classList.remove('hidden');
        }
        roomSec.classList.add('hidden');
        lobbySec.classList.remove('hidden');
        loadParties();
    };

    const pushHostSync = async () => {
        if (!activePartyId || !isPartyHost) return;
        let playing = false;
        let curTime = 0;
        if (activeYtId) {
            if (!ytPlayer || !ytReady || typeof ytPlayer.getPlayerState !== 'function') return;
            playing = ytPlayer.getPlayerState() === window.YT?.PlayerState?.PLAYING;
            curTime = Number(ytPlayer.getCurrentTime ? ytPlayer.getCurrentTime() : 0);
        } else if (videoEl) {
            playing = !videoEl.paused;
            curTime = Number(videoEl.currentTime || 0);
        } else {
            return;
        }
        try {
            await apiFetch('features.php?action=watch_parties', {
                method: 'POST',
                body: JSON.stringify({
                    sub_action: 'sync',
                    party_id: activePartyId,
                    is_playing: playing,
                    playback_time: curTime,
                }),
            });
            if (syncStatusEl) {
                syncStatusEl.textContent = `${playing ? 'Ijro' : 'Pauza'} • ${Math.floor(curTime)}s sinxronlandi`;
            }
        } catch {}
    };

    const pollPartyState = async () => {
        if (!activePartyId) return;
        try {
            const res = await apiFetch(`features.php?action=watch_parties&party_id=${activePartyId}&after_id=${lastPartyMsgId}`);
            const p = res.party;
            if (!p || p.status !== 'active') {
                showToast('Watch Party xonasi yakunlandi');
                leavePartyRoom();
                return;
            }
            latestPartyState = p;
            const canFollowRemote = !isPartyHost || !hostInteractedLocally;
            if (canFollowRemote) {
                const targetSec = Number(p.playback_time || 0);
                if (activeYtId && ytPlayer && ytReady) {
                    const cur = Number(ytPlayer.getCurrentTime ? ytPlayer.getCurrentTime() : 0);
                    const state = typeof ytPlayer.getPlayerState === 'function' ? ytPlayer.getPlayerState() : -1;
                    const S = window.YT?.PlayerState;
                    const playingNow = state === S?.PLAYING;
                    const bufferingNow = state === S?.BUFFERING;
                    if (p.is_playing && !playingNow && !bufferingNow && typeof ytPlayer.playVideo === 'function') {
                        suppressSyncEvents = true;
                        try {
                            if (!viewerAudioUnlocked && typeof ytPlayer.mute === 'function') {
                                try { ytPlayer.mute(); } catch {}
                                setUnmuteVisible(true);
                            }
                            ytPlayer.playVideo();
                            if (targetSec > 1 && Math.abs(cur - targetSec) > 2.6 && typeof ytPlayer.seekTo === 'function') {
                                ytPlayer.seekTo(targetSec, true);
                            }
                        } finally {
                            setTimeout(() => { suppressSyncEvents = false; }, 500);
                        }
                    } else if (!p.is_playing && (playingNow || bufferingNow) && typeof ytPlayer.pauseVideo === 'function') {
                        suppressSyncEvents = true;
                        try { ytPlayer.pauseVideo(); } finally {
                            setTimeout(() => { suppressSyncEvents = false; }, 500);
                        }
                    } else if (playingNow && Math.abs(cur - targetSec) > 2.6 && typeof ytPlayer.seekTo === 'function') {
                        ytPlayer.seekTo(targetSec, true);
                    }
                } else if (!activeYtId && videoEl) {
                    suppressSyncEvents = true;
                    try {
                        if (videoEl.readyState >= 1) {
                            const diff = Math.abs(Number(videoEl.currentTime || 0) - targetSec);
                            if (diff > 2.0) videoEl.currentTime = targetSec;
                        }
                        if (p.is_playing && videoEl.paused) {
                            playViewerVideo(videoEl);
                        } else if (!p.is_playing && !videoEl.paused) {
                            videoEl.pause();
                        }
                    } finally {
                        setTimeout(() => { suppressSyncEvents = false; }, 350);
                    }
                }
                if (syncStatusEl) {
                    syncStatusEl.textContent = `Host: ${p.is_playing ? 'Ijro' : 'Pauza'} (${Math.floor(targetSec)}s)`;
                }
            } else if (activeYtId && ytPlayer && ytReady) {
                const cur = Number(ytPlayer.getCurrentTime ? ytPlayer.getCurrentTime() : 0);
                const state = typeof ytPlayer.getPlayerState === 'function' ? ytPlayer.getPlayerState() : -1;
                const playingNow = state === window.YT?.PlayerState?.PLAYING;
                if (playingNow !== Boolean(p.is_playing) || (playingNow && Math.abs(cur - Number(p.playback_time || 0)) > 3.0)) {
                    pushHostSync();
                }
            } else if (!activeYtId && videoEl) {
                const playingNow = !videoEl.paused;
                const cur = Number(videoEl.currentTime || 0);
                if (playingNow !== Boolean(p.is_playing) || (playingNow && Math.abs(cur - Number(p.playback_time || 0)) > 3.0)) {
                    pushHostSync();
                }
            }
            (res.messages || []).forEach((m) => {
                lastPartyMsgId = Math.max(lastPartyMsgId, m.id);
                if (chatBox) {
                    const div = document.createElement('div');
                    div.className = 'comment-item';
                    const st = document.createElement('strong');
                    st.textContent = `@${m.username}: `;
                    const tx = document.createElement('span');
                    tx.textContent = m.content;
                    div.append(st, tx);
                    chatBox.appendChild(div);
                    chatBox.scrollTop = chatBox.scrollHeight;
                }
            });
        } catch {}
    };

    const enterParty = async (partyId) => {
        activePartyId = partyId;
        lastPartyMsgId = 0;
        hostInteractedLocally = false;
        suppressSyncEvents = false;
        viewerAudioUnlocked = false;
        latestPartyState = null;
        setUnmuteVisible(false);
        destroyYtPlayer();
        if (chatBox) chatBox.textContent = '';
        try {
            const res = await apiFetch(`features.php?action=watch_parties&party_id=${partyId}&after_id=0`);
            const p = res.party;
            latestPartyState = p;
            isPartyHost = Boolean(p.is_host);
            if (roomTitleEl) roomTitleEl.textContent = p.title;
            if (roomMetaEl) roomMetaEl.textContent = `Boshlovchi: @${p.host_username}`;
            if (endRoomBtn) endRoomBtn.classList.toggle('hidden', !isPartyHost);

            const ytId = extractYouTubeVideoId(p.media_url);
            if (ytId && ytWrap) {
                activeYtId = ytId;
                if (videoEl) {
                    videoEl.onplay = null;
                    videoEl.onpause = null;
                    videoEl.onseeked = null;
                    videoEl.onloadedmetadata = null;
                    videoEl.pause();
                    videoEl.removeAttribute('src');
                    videoEl.classList.add('hidden');
                }
                ytWrap.classList.remove('hidden');
                const mount = document.createElement('div');
                mount.id = 'watchYtPlayerMount';
                ytWrap.replaceChildren(mount);

                try {
                    const YT = await loadYouTubeIframeApi();
                    ytPlayer = new YT.Player('watchYtPlayerMount', {
                        width: '100%',
                        height: '100%',
                        videoId: ytId,
                        playerVars: {
                            playsinline: 1,
                            rel: 0,
                            modestbranding: 1,
                            controls: 1,
                            origin: window.location.origin,
                        },
                        events: {
                            onReady: (ev) => {
                                ytReady = true;
                                const latest = latestPartyState || p;
                                const startSec = Number(latest.playback_time || 0);
                                if ((!isPartyHost || !hostInteractedLocally) && latest.is_playing) {
                                    suppressSyncEvents = true;
                                    try {
                                        if (!viewerAudioUnlocked) {
                                            try { ev.target.mute(); } catch {}
                                            setUnmuteVisible(true);
                                        }
                                        ev.target.playVideo();
                                        if (startSec > 1) ev.target.seekTo(startSec, true);
                                    } finally {
                                        setTimeout(() => { suppressSyncEvents = false; }, 600);
                                    }
                                } else if (startSec > 1) {
                                    ev.target.seekTo(startSec, true);
                                }
                            },
                            onError: (ev) => {
                                showToast(`YouTube pleer xatosi (kod: ${ev?.data || '?'})`);
                            },
                            onStateChange: (ev) => {
                                if (typeof ev.target?.isMuted === 'function' && !ev.target.isMuted()) {
                                    viewerAudioUnlocked = true;
                                    setUnmuteVisible(false);
                                }
                                if (suppressSyncEvents || !isPartyHost) return;
                                const S = YT.PlayerState;
                                if (ev.data === S.PLAYING || ev.data === S.PAUSED) {
                                    hostInteractedLocally = true;
                                    pushHostSync();
                                }
                            },
                        },
                    });
                } catch {
                    // Fallback plain YouTube iframe if IFrame JS API blocked
                    const ifr = document.createElement('iframe');
                    ifr.src = `https://www.youtube.com/embed/${ytId}?playsinline=1&rel=0`;
                    ifr.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen';
                    ifr.allowFullscreen = true;
                    ytWrap.replaceChildren(ifr);
                }
            } else {
                if (ytWrap) ytWrap.classList.add('hidden');
                if (videoEl) {
                    videoEl.classList.remove('hidden');
                    videoEl.preload = 'auto';
                    videoEl.muted = isPartyHost ? false : !viewerAudioUnlocked;
                    videoEl.onloadedmetadata = () => {
                        const latest = latestPartyState || p;
                        const t = Number(latest.playback_time || 0);
                        const shouldSeek = t > 0.5;
                        const shouldAutoPlay = (!isPartyHost || !hostInteractedLocally) && Boolean(latest.is_playing) && videoEl.paused;
                        if (!shouldSeek && !shouldAutoPlay) return;
                        suppressSyncEvents = true;
                        try {
                            if (shouldSeek) {
                                try { videoEl.currentTime = t; } catch {}
                            }
                            if (shouldAutoPlay) {
                                playViewerVideo(videoEl);
                            }
                        } finally {
                            setTimeout(() => { suppressSyncEvents = false; }, 350);
                        }
                    };
                    videoEl.src = p.media_url;
                    videoEl.load();
                    videoEl.onplay = () => { if (!suppressSyncEvents && isPartyHost) { hostInteractedLocally = true; pushHostSync(); } };
                    videoEl.onpause = () => { if (!suppressSyncEvents && isPartyHost) { hostInteractedLocally = true; pushHostSync(); } };
                    videoEl.onseeked = () => { if (!suppressSyncEvents && isPartyHost) { hostInteractedLocally = true; pushHostSync(); } };
                }
            }
            lobbySec.classList.add('hidden');
            roomSec.classList.remove('hidden');
            await pollPartyState();
            clearInterval(partyPollTimer);
            partyPollTimer = setInterval(pollPartyState, 1500);
        } catch (err) {
            showToast(err.message);
            activePartyId = 0;
        }
    };

    if (backBtn) backBtn.onclick = leavePartyRoom;
    if (syncNowBtn) syncNowBtn.onclick = () => { if (isPartyHost) { hostInteractedLocally = true; pushHostSync(); } else { pollPartyState(); } };
    if (endRoomBtn) {
        endRoomBtn.onclick = async () => {
            if (!activePartyId) return;
            await apiFetch('features.php?action=watch_parties', {
                method: 'POST',
                body: JSON.stringify({ sub_action: 'end', party_id: activePartyId }),
            }).catch(() => {});
            leavePartyRoom();
        };
    }

    if (createForm) {
        createForm.onsubmit = async (e) => {
            e.preventDefault();
            const title = document.getElementById('watchTitleInput')?.value.trim() || '';
            const url = document.getElementById('watchUrlInput')?.value.trim() || '';
            const vFile = document.getElementById('watchVideoFile')?.files[0] || null;
            if (!title) return;
            const fd = new FormData();
            fd.append('sub_action', 'create');
            fd.append('title', title);
            if (url) fd.append('media_url', url);
            if (vFile) fd.append('video', vFile);
            try {
                const r = await apiFetch('features.php?action=watch_parties', { method: 'POST', body: fd });
                createForm.reset();
                createForm.classList.add('hidden');
                showToast('Watch Party ochildi!');
                await enterParty(r.party_id);
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    if (chatForm && chatInput) {
        chatForm.onsubmit = async (e) => {
            e.preventDefault();
            const txt = chatInput.value.trim();
            if (!txt || !activePartyId) return;
            try {
                await apiFetch('features.php?action=watch_parties', {
                    method: 'POST',
                    body: JSON.stringify({ sub_action: 'comment', party_id: activePartyId, content: txt }),
                });
                chatInput.value = '';
                await pollPartyState();
            } catch (err) {
                showToast(err.message);
            }
        };
    }

    await loadParties();
}

/* ---------------- Haftalik TOP Reyting (leaderboard.html) ---------------- */

async function initLeaderboardPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('leaderboard_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'TOP Reyting o\'chirilgan', 'Administrator TOP reyting bo\'limini vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const tabsEl = document.getElementById('leaderboardTabs');
    const podiumEl = document.getElementById('leaderboardPodium');
    const listEl = document.getElementById('leaderboardList');
    const refreshBtn = document.getElementById('refreshLeaderboardBtn');
    if (!podiumEl || !listEl) return;

    let activeTab = 'karma';
    let cachedData = null;

    const renderTab = () => {
        podiumEl.textContent = '';
        listEl.textContent = '';
        if (!cachedData) return;

        const rows = activeTab === 'pvp'
            ? (cachedData.top_pvp || [])
            : (activeTab === 'creators' ? (cachedData.top_creators || []) : (cachedData.top_karma || []));

        const metricText = (r) => {
            if (activeTab === 'pvp') return `${r.pvp_wins} g'alaba • ${r.total_score} ball`;
            if (activeTab === 'creators') return `${Number(r.total_earned_uzs || 0).toLocaleString('uz-UZ')} so'm`;
            return `${r.karma_points} Karma • ${r.streak_days || 0} kun`;
        };

        if (rows.length === 0) {
            listEl.appendChild(createEmptyState({
                icon: 'trophy',
                title: 'Hozircha ma\'lumotlar to\'planmoqda',
                subtitle: 'Faollik oshishi bilan TOP reyting bu yerda shakllanadi.',
                compact: true,
            }));
            return;
        }

        rows.slice(0, 3).forEach((r, idx) => {
            const card = document.createElement('a');
            card.href = `profile.html?username=${encodeURIComponent(r.username)}`;
            card.className = `rank-podium-card pos-${idx + 1}`;
            card.style.textDecoration = 'none';
            card.style.color = 'inherit';
            const badge = document.createElement('span');
            badge.className = 'vis-pill vis-pill--vip';
            badge.textContent = `#${idx + 1}`;
            const av = createAvatarNode(r.username, r.avatar_path);
            const nm = document.createElement('strong');
            nm.textContent = `@${r.username}`;
            const sc = document.createElement('span');
            sc.className = 'muted';
            sc.style.fontSize = '0.82rem';
            sc.textContent = metricText(r);
            card.append(badge, av, nm, sc);
            podiumEl.appendChild(card);
        });

        rows.forEach((r, idx) => {
            const row = document.createElement('a');
            row.href = `profile.html?username=${encodeURIComponent(r.username)}`;
            row.className = 'rank-row';
            row.style.textDecoration = 'none';
            row.style.color = 'inherit';

            const left = document.createElement('div');
            left.style.display = 'flex';
            left.style.alignItems = 'center';
            left.style.gap = '10px';
            const num = document.createElement('span');
            num.className = 'rank-num';
            num.textContent = String(idx + 1);
            left.append(num, createAvatarNode(r.username, r.avatar_path));
            const meta = document.createElement('div');
            const nm = document.createElement('strong');
            nm.textContent = `@${r.username}`;
            const sub = document.createElement('div');
            sub.className = 'muted';
            sub.style.fontSize = '0.76rem';
            sub.textContent = activeTab === 'karma' ? `${r.level || 'Faol'} • ${r.posts_count || 0} post` : 'Milo yetakchisi';
            meta.append(nm, sub);
            left.appendChild(meta);

            const right = document.createElement('strong');
            right.style.fontSize = '0.86rem';
            right.textContent = metricText(r);
            row.append(left, right);
            listEl.appendChild(row);
        });
    };

    const loadLeaderboard = async () => {
        listEl.replaceChildren(createSkeletonRows(4));
        try {
            cachedData = await apiFetch('features.php?action=leaderboard');
            renderTab();
        } catch (err) {
            listEl.replaceChildren(createErrorState({
                title: 'Reyting yuklanmadi',
                subtitle: err.message,
                onRetry: loadLeaderboard,
                compact: true,
            }));
        }
    };

    if (tabsEl) {
        tabsEl.querySelectorAll('[data-lb-tab]').forEach((b) => {
            b.onclick = () => {
                activeTab = b.dataset.lbTab || 'karma';
                tabsEl.querySelectorAll('[data-lb-tab]').forEach((x) => x.classList.toggle('active', x === b));
                renderTab();
            };
        });
    }
    if (refreshBtn) refreshBtn.onclick = loadLeaderboard;

    await loadLeaderboard();
}

/* ---------------- Tanga Do'koni & Kunlik Omad Barabani (Web Modal) ---------------- */

async function openBookmarkCollectionPicker(post, bookmarkBtn = null, bmLabel = null) {
    const existingCol = post.collection_name && post.collection_name !== 'Umumiy' ? post.collection_name : '';
    const chosen = await window.miloModal.prompt({
        title: '📁 Saqlash to\'plami',
        message: 'Postni qaysi to\'plamga saqlamoqchisiz? (Masalan: IT, Retseptlar, Ilhom, Dizayn)',
        defaultValue: existingCol,
        placeholder: 'To\'plam nomi (bo\'sh = Umumiy)...',
        confirmLabel: 'Saqlash',
    });
    if (chosen === null) return;
    try {
        const r = await apiFetch('bookmarks.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'set_collection',
                post_id: post.id,
                collection_name: chosen.trim(),
            }),
        });
        post.is_bookmarked = true;
        post.collection_name = r.collection_name || 'Umumiy';
        if (bookmarkBtn) bookmarkBtn.classList.add('bookmarked');
        if (bmLabel) bmLabel.textContent = 'Saqlandi';
        showToast(r.message || 'To\'plamga saqlandi');
        if (document.body.dataset.page === 'profile' && state.profileTab === 'saved') {
            loadProfileData(true);
        }
    } catch (err) {
        showToast(err.message);
    }
}

async function openVerificationRequestModal(user) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '440px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '✓ "Ko\'k belgi" (Verifikatsiya) arizasi';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.className = 'verify-box';
    const fnInp = document.createElement('input');
    fnInp.type = 'text';
    fnInp.required = true;
    fnInp.maxLength = 120;
    fnInp.placeholder = 'To\'liq ism yoki brend nomi';

    const catSel = document.createElement('select');
    catSel.className = 'lang-select';
    ['Creator', 'Dasturchi / IT', 'Bloger', 'Biznes / Do\'kon', 'Jurnalist', 'San\'atkor'].forEach((c) => {
        catSel.appendChild(new Option(c, c));
    });

    const linkInp = document.createElement('input');
    linkInp.type = 'url';
    linkInp.maxLength = 255;
    linkInp.placeholder = 'Qo\'shimcha havola (sayt, YouTube, Telegram, ixtiyoriy)';

    const reasonInp = document.createElement('textarea');
    reasonInp.rows = 3;
    reasonInp.required = true;
    reasonInp.maxLength = 500;
    reasonInp.placeholder = 'Nima uchun profil tasdiqlanishi kerak? (kamida 10 belgi)';

    const subBtn = document.createElement('button');
    subBtn.type = 'submit';
    subBtn.className = 'btn btn-primary btn-sm';
    subBtn.textContent = 'Ariza yuborish';

    form.append(fnInp, catSel, linkInp, reasonInp, subBtn);
    form.onsubmit = async (e) => {
        e.preventDefault();
        subBtn.disabled = true;
        try {
            const r = await apiFetch('auth.php?action=verification_request', {
                method: 'POST',
                body: JSON.stringify({
                    full_name: fnInp.value.trim(),
                    category: catSel.value,
                    social_link: linkInp.value.trim(),
                    reason: reasonInp.value.trim(),
                }),
            });
            showToast(r.message || 'Ariza yuborildi!');
            backdrop.remove();
            if (typeof loadProfileData === 'function') loadProfileData(true);
        } catch (err) {
            showToast(err.message);
            subBtn.disabled = false;
        }
    };

    box.append(hd, form);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

async function openCoinShopModal(initialTab = 'shop') {
    let modal = document.getElementById('miloCoinShopModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.id = 'miloCoinShopModal';
        modal.className = 'modal-backdrop hidden';

        const box = document.createElement('div');
        box.className = 'card modal-box';
        box.style.width = 'min(680px, 100%)';

        const head = document.createElement('div');
        head.className = 'dropdown-header';
        const title = document.createElement('strong');
        title.textContent = '🪙 Tanga do\'koni & Omad Barabani';
        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'btn btn-ghost btn-xs';
        closeBtn.textContent = '×';
        closeBtn.onclick = () => modal.classList.add('hidden');
        head.append(title, closeBtn);

        const body = document.createElement('div');
        body.id = 'miloCoinShopBody';
        body.style.padding = '12px 16px 18px';
        body.style.maxHeight = '76vh';
        body.style.overflowY = 'auto';

        box.append(head, body);
        modal.appendChild(box);
        modal.addEventListener('click', (e) => {
            if (e.target === modal) modal.classList.add('hidden');
        });
        document.body.appendChild(modal);
    }

    const body = document.getElementById('miloCoinShopBody');
    body.replaceChildren(createSkeletonRows(4));
    modal.classList.remove('hidden');

    let sectionTab = ['shop', 'referral'].includes(initialTab) ? initialTab : 'shop';
    let activeFilter = 'all';
    let wheelAngle = 0;

    const loadAll = async () => {
        try {
            const [shopRes, wheelRes, refRes] = await Promise.all([
                apiFetch('features.php?action=coin_shop'),
                apiFetch('features.php?action=coin_wheel').catch(() => null),
                apiFetch('features.php?action=referral').catch(() => null),
            ]);

            if (typeof updateTopbarWalletDisplay === 'function' && window.paymentsState) {
                updateTopbarWalletDisplay(window.paymentsState.walletUzs || 0, shopRes.coins_balance || 0);
            }

            const renderContent = (curShop, curWheel, curRef = refRes) => {
                body.textContent = '';

                const mainTabs = document.createElement('div');
                mainTabs.className = 'tabs';
                mainTabs.style.gridTemplateColumns = '1fr 1fr';
                mainTabs.style.marginBottom = '12px';
                [
                    ['shop', '🛍 Do\'kon'],
                    ['referral', '🤝 Taklif (+30🪙)'],
                ].forEach(([code, lbl]) => {
                    const b = document.createElement('button');
                    b.type = 'button';
                    b.className = `tab-btn${sectionTab === code ? ' active' : ''}`;
                    b.textContent = lbl;
                    b.onclick = () => {
                        sectionTab = code;
                        renderContent(curShop, curWheel, curRef);
                    };
                    mainTabs.appendChild(b);
                });
                body.appendChild(mainTabs);

                if (sectionTab === 'referral') {
                    const ref = curRef?.referral || {};
                    const code = ref.code || (getSavedUser()?.username || '');
                    const link = `${window.location.origin}/login.html?ref=${encodeURIComponent(code)}`;
                    const card = document.createElement('div');
                    card.className = 'verify-box';
                    card.innerHTML = `
                        <strong>🤝 Do'stlaringizni taklif qiling!</strong>
                        <p class="muted" style="margin:0;font-size:0.84rem;">Har bir taklif qilingan do'st uchun sizga <strong>+${ref.inviter_bonus || 30} tanga</strong>, do'stingizga esa <strong>+${ref.friend_bonus || 20} tanga</strong> beriladi.</p>
                        <div class="stat-item" style="text-align:left;padding:10px 12px;">
                            <strong>Taklif qilingan do'stlar: ${ref.invited_count || 0} ta • Ishlab topildi: 🪙 ${ref.earned_coins_est || 0}</strong>
                            <div class="muted" style="font-size:0.8rem;">Shaxsiy kodingiz: <code>@${code}</code></div>
                        </div>`;
                    const row = document.createElement('div');
                    row.style.cssText = 'display:flex;gap:8px;margin-top:4px;';
                    const inp = document.createElement('input');
                    inp.type = 'text';
                    inp.readOnly = true;
                    inp.value = link;
                    inp.style.flex = '1';
                    const copyBtn = document.createElement('button');
                    copyBtn.type = 'button';
                    copyBtn.className = 'btn btn-primary btn-sm';
                    copyBtn.textContent = 'Nusxalash';
                    copyBtn.onclick = async () => {
                        try {
                            await navigator.clipboard.writeText(link);
                            showToast('Taklif havolasi nusxalandi!');
                        } catch {
                            inp.select();
                            showToast('Havolani belgilab nusxalang');
                        }
                    };
                    row.append(inp, copyBtn);
                    card.appendChild(row);
                    body.appendChild(card);
                    return;
                }

                // Omad Barabani Mini-O'yin banneri
                const banner = document.createElement('div');
                banner.className = 'coin-shop-banner';

                const wLeft = document.createElement('div');
                wLeft.style.display = 'flex';
                wLeft.style.alignItems = 'center';
                wLeft.style.gap = '12px';

                const disc = document.createElement('div');
                disc.className = 'wheel-disc-badge';
                disc.style.transform = `rotate(${wheelAngle}deg)`;
                disc.textContent = '🎡';

                const wInfo = document.createElement('div');
                const wTitle = document.createElement('strong');
                wTitle.textContent = `Omad Barabani • Balans: 🪙 ${curShop.coins_balance || 0}`;
                const wSub = document.createElement('div');
                wSub.className = 'muted';
                wSub.style.fontSize = '0.8rem';
                if (curWheel && curWheel.can_spin) {
                    wSub.textContent = 'Har 24 soatda 1 marta bepul aylantiring (5 — 50 tanga)';
                } else if (curWheel) {
                    const sec = Number(curWheel.seconds_until_next || 0);
                    const hrs = Math.floor(sec / 3600);
                    const min = Math.floor((sec % 3600) / 60);
                    wSub.textContent = `Keyingi bepul urinish: ${hrs}s ${min}d dan keyin`;
                } else {
                    wSub.textContent = 'Kunlik tanga o\'yini';
                }
                wInfo.append(wTitle, wSub);
                wLeft.append(disc, wInfo);

                const spinBtn = document.createElement('button');
                spinBtn.type = 'button';
                spinBtn.className = 'btn btn-primary btn-sm';
                spinBtn.textContent = curWheel && curWheel.can_spin ? '🎲 Aylantirish!' : '⏳ Kutishda';
                spinBtn.disabled = !(curWheel && curWheel.can_spin);
                spinBtn.onclick = async () => {
                    spinBtn.disabled = true;
                    spinBtn.textContent = 'Aylanmoqda...';
                    try {
                        const spun = await apiFetch('features.php?action=coin_wheel', {
                            method: 'POST',
                            body: JSON.stringify({ sub_action: 'spin' }),
                        });
                        wheelAngle += 1080 + (Number(spun.reward_index || 0) * 51);
                        disc.style.transform = `rotate(${wheelAngle}deg)`;
                        setTimeout(() => {
                            showToast(spun.message || `🎉 +${spun.reward_coins} tanga!`);
                            curShop.coins_balance = spun.coins_balance;
                            if (typeof updateTopbarWalletDisplay === 'function' && window.paymentsState) {
                                updateTopbarWalletDisplay(window.paymentsState.walletUzs || 0, spun.coins_balance);
                            }
                            renderContent(curShop, spun);
                        }, 1450);
                    } catch (err) {
                        showToast(err.message);
                        spinBtn.disabled = false;
                        spinBtn.textContent = '🎲 Aylantirish!';
                    }
                };
                banner.append(wLeft, spinBtn);
                body.appendChild(banner);

                // Kategoriya filtri
                const tabs = document.createElement('div');
                tabs.className = 'tabs';
                tabs.style.marginBottom = '12px';
                [
                    ['all', 'Barchasi'],
                    ['frame', 'Ramkalar'],
                    ['badge', 'Nishonlar'],
                ].forEach(([code, label]) => {
                    const tb = document.createElement('button');
                    tb.type = 'button';
                    tb.className = `tab-btn${activeFilter === code ? ' active' : ''}`;
                    tb.textContent = label;
                    tb.onclick = () => {
                        activeFilter = code;
                        renderContent(curShop, curWheel);
                    };
                    tabs.appendChild(tb);
                });
                body.appendChild(tabs);

                // Mahsulotlar ro'yxati
                const grid = document.createElement('div');
                grid.className = 'coin-shop-grid';
                const items = (Array.isArray(curShop.items) ? curShop.items : [])
                    .filter((it) => activeFilter === 'all' || it.category === activeFilter);

                items.forEach((it) => {
                    const card = document.createElement('div');
                    card.className = 'coin-shop-card';

                    const top = document.createElement('div');
                    top.style.display = 'flex';
                    top.style.alignItems = 'center';
                    top.style.gap = '10px';

                    const em = document.createElement('span');
                    em.style.fontSize = '1.65rem';
                    em.textContent = it.emoji || '✨';

                    const meta = document.createElement('div');
                    const nameEl = document.createElement('strong');
                    nameEl.style.display = 'block';
                    nameEl.textContent = it.title;
                    const catEl = document.createElement('small');
                    catEl.className = 'muted';
                    catEl.textContent = it.category === 'frame' ? 'Avatar ramkasi' : 'Profil nishoni';
                    meta.append(nameEl, catEl);
                    top.append(em, meta);

                    const descEl = document.createElement('p');
                    descEl.className = 'muted';
                    descEl.style.margin = '0';
                    descEl.style.fontSize = '0.82rem';
                    descEl.textContent = it.description;

                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = `btn btn-sm ${it.equipped ? 'btn-ghost' : (it.owned ? 'btn-secondary' : 'btn-primary')}`;
                    btn.textContent = it.equipped
                        ? '✓ Taqilgan (Yechish)'
                        : (it.owned ? 'Taqish' : `🪙 ${it.price_coins} tanga — Sotib olish`);
                    btn.onclick = async () => {
                        const subAction = it.equipped ? 'unequip' : (it.owned ? 'equip' : 'buy');
                        if (subAction === 'buy' && Number(curShop.coins_balance || 0) < Number(it.price_coins || 0)) {
                            showToast(`Tangalar yetarli emas (${it.price_coins} tanga kerak)`);
                            return;
                        }
                        btn.disabled = true;
                        try {
                            const updated = await apiFetch('features.php?action=coin_shop', {
                                method: 'POST',
                                body: JSON.stringify({ sub_action: subAction, item_code: it.code }),
                            });
                            showToast(updated.message || 'Bajarildi!');
                            if (typeof updateTopbarWalletDisplay === 'function' && window.paymentsState) {
                                updateTopbarWalletDisplay(window.paymentsState.walletUzs || 0, updated.coins_balance);
                            }
                            renderContent(updated, curWheel);
                            if (document.body.dataset.page === 'feed' && typeof loadPosts === 'function') loadPosts(true);
                            if (document.body.dataset.page === 'profile' && typeof loadProfileData === 'function') loadProfileData(true);
                        } catch (err) {
                            showToast(err.message);
                            btn.disabled = false;
                        }
                    };

                    card.append(top, descEl, btn);
                    grid.appendChild(card);
                });
                body.appendChild(grid);
            };

            renderContent(shopRes, wheelRes);
        } catch (err) {
            body.replaceChildren(createErrorState({
                title: 'Tanga do\'koni yuklanmadi',
                subtitle: err.message,
                onRetry: loadAll,
                compact: true,
            }));
        }
    };

    await loadAll();
}
window.openCoinShopModal = openCoinShopModal;

/* ---------------- Duet / Stitch Video Remiks Modali ---------------- */

function openDuetStitchModal(post) {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '440px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `🎬 Duet / Stitch • @${post.username}`;
    const closeB = document.createElement('button');
    closeB.type = 'button';
    closeB.className = 'btn btn-ghost btn-xs';
    closeB.textContent = '×';
    closeB.onclick = () => backdrop.remove();
    hd.append(ttl, closeB);

    const form = document.createElement('form');
    form.className = 'verify-box';
    const modeSel = document.createElement('select');
    modeSel.className = 'lang-select';
    const optD = new Option('Duet (Yonma-yon video)', 'duet');
    const optS = new Option('Stitch (Videodan so\'ng davom ettirish)', 'stitch');
    modeSel.append(optD, optS);

    const cap = document.createElement('textarea');
    cap.rows = 2;
    cap.maxLength = 2000;
    cap.placeholder = `@${post.username} videosiga javob izohingiz...`;

    const fileLbl = document.createElement('label');
    fileLbl.className = 'admin-field-label';
    fileLbl.textContent = 'Javob videosini tanlang (MP4/WEBM, max 25 MB):';
    const vInput = document.createElement('input');
    vInput.type = 'file';
    vInput.accept = 'video/mp4,video/webm';
    vInput.required = true;

    const sub = document.createElement('button');
    sub.type = 'submit';
    sub.className = 'btn btn-primary btn-sm';
    sub.textContent = 'Remiksni joylash';

    form.append(modeSel, cap, fileLbl, vInput, sub);
    box.append(hd, form);
    backdrop.appendChild(box);
    document.body.appendChild(backdrop);

    form.onsubmit = async (e) => {
        e.preventDefault();
        const vf = vInput.files[0];
        if (!vf) return;
        sub.disabled = true;
        const fd = new FormData();
        fd.append('content', cap.value.trim() || `${modeSel.value === 'duet' ? '🎬 Duet' : '✂ Stitch'} @${post.username} bilan`);
        fd.append('remix_of_id', String(post.id));
        fd.append('remix_mode', modeSel.value);
        fd.append('video', vf);
        try {
            const res = await apiFetch('posts.php', { method: 'POST', body: fd });
            backdrop.remove();
            showToast('Video remiks joylandi!');
            const feedList = document.getElementById('feedList');
            if (feedList && document.body.dataset.page === 'feed' && res.post) {
                feedList.prepend(createPostElement(res.post));
            }
        } catch (err) {
            showToast(err.message);
            sub.disabled = false;
        }
    };
}
window.openDuetStitchModal = openDuetStitchModal;

/* ---------------- Milo Market (market.html) ---------------- */

async function initMarketPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('market_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Milo Market o\'chirilgan', 'Administrator bo\'limni vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const listEl = document.getElementById('marketList');
    const ordersEl = document.getElementById('marketOrdersList');
    const balInfo = document.getElementById('marketBalanceInfo');
    const createBtn = document.getElementById('toggleCreateMarketBtn');
    const couponsBtn = document.getElementById('manageCouponsBtn');
    const createForm = document.getElementById('createMarketForm');
    const qInput = document.getElementById('marketSearchInput');
    const qBtn = document.getElementById('marketSearchBtn');
    const tabs = document.querySelectorAll('[data-mkt-tab]');

    let activeTab = 'all';
    if (createBtn && createForm) {
        createBtn.onclick = () => createForm.classList.toggle('hidden');
    }
    if (couponsBtn) {
        couponsBtn.onclick = () => openCouponsManagerModal();
    }

    const loadMarket = async () => {
        if (!listEl || !ordersEl) return;
        const isOrders = activeTab === 'orders';
        listEl.classList.toggle('hidden', isOrders);
        ordersEl.classList.toggle('hidden', !isOrders);
        const target = isOrders ? ordersEl : listEl;
        target.replaceChildren(createSkeletonRows(2));

        const q = encodeURIComponent(qInput?.value.trim() || '');
        const itype = ['digital', 'physical'].includes(activeTab) ? `&item_type=${activeTab}` : '';
        try {
            const res = await apiFetch(`market.php?filter=${activeTab}&q=${q}${itype}`);
            if (balInfo) {
                balInfo.textContent = `Hamyon: ${Number(res.wallet_balance_uzs || 0).toLocaleString('uz-UZ')} so'm • Tangalar: 🪙 ${res.coins_balance || 0}`;
            }

            if (isOrders) {
                const orders = Array.isArray(res.orders) ? res.orders : [];
                ordersEl.textContent = '';
                if (orders.length === 0) {
                    ordersEl.appendChild(createEmptyState({ icon: 'wallet', title: 'Buyurtmalar yo\'q', subtitle: 'Marketdan xarid qilsangiz Escrow himoyasi shu yerda ko\'rinadi.', compact: true }));
                    return;
                }
                orders.forEach((o) => {
                    const row = document.createElement('div');
                    row.className = 'admin-row';
                    const info = document.createElement('div');
                    const t = document.createElement('strong');
                    t.textContent = `${o.item_title} (#${o.id})`;
                    const sub = document.createElement('div');
                    sub.className = 'muted';
                    sub.style.fontSize = '0.82rem';
                    const amtTxt = o.currency === 'coins' ? `🪙 ${o.amount}` : `${Number(o.amount).toLocaleString('uz-UZ')} so'm`;
                    const statusMap = { escrow: '🛡 Escrowda', delivered: '📦 Yetkazildi', completed: '✅ Yakunlandi', cancelled: '❌ Bekor' };
                    sub.textContent = `${o.is_buyer ? `Sotuvchi: @${o.seller_username}` : `Xaridor: @${o.buyer_username}`} • ${amtTxt} • ${statusMap[o.status] || o.status}`;
                    info.append(t, sub);

                    const acts = document.createElement('div');
                    acts.className = 'admin-row-actions';
                    if (o.is_buyer && isSafeUploadPath(o.digital_file_path)) {
                        const dl = document.createElement('a');
                        dl.href = o.digital_file_path;
                        dl.target = '_blank';
                        dl.className = 'btn btn-secondary btn-xs';
                        dl.textContent = '📥 Faylni yuklash';
                        acts.appendChild(dl);
                    }
                    if (!o.is_buyer && o.status === 'escrow') {
                        const deliv = document.createElement('button');
                        deliv.type = 'button';
                        deliv.className = 'btn btn-primary btn-xs';
                        deliv.textContent = 'Yetkazildi';
                        deliv.onclick = async () => {
                            await apiFetch('market.php', { method: 'POST', body: JSON.stringify({ sub_action: 'deliver', order_id: o.id }) });
                            loadMarket();
                        };
                        acts.appendChild(deliv);
                    }
                    if (o.is_buyer && (o.status === 'escrow' || o.status === 'delivered')) {
                        const conf = document.createElement('button');
                        conf.type = 'button';
                        conf.className = 'btn btn-primary btn-xs';
                        conf.textContent = '✅ Qabul qildim';
                        conf.onclick = async () => {
                            try {
                                const r = await apiFetch('market.php', { method: 'POST', body: JSON.stringify({ sub_action: 'confirm', order_id: o.id }) });
                                showToast(r.message);
                                loadMarket();
                            } catch (err) { showToast(err.message); }
                        };
                        acts.appendChild(conf);
                    }
                    if (o.is_buyer && o.status === 'completed') {
                        const revBtn = document.createElement('button');
                        revBtn.type = 'button';
                        revBtn.className = 'btn btn-secondary btn-xs';
                        revBtn.textContent = o.my_rating ? `★ ${o.my_rating}/5 (Sharh)` : '★ Sharh qoldirish';
                        revBtn.onclick = () => openMarketReviewModal(o, loadMarket);
                        acts.appendChild(revBtn);
                    }
                    if (o.status === 'escrow') {
                        const cnl = document.createElement('button');
                        cnl.type = 'button';
                        cnl.className = 'btn btn-ghost btn-xs btn-danger-text';
                        cnl.textContent = 'Bekor qilish';
                        cnl.onclick = async () => {
                            try {
                                const r = await apiFetch('market.php', { method: 'POST', body: JSON.stringify({ sub_action: 'cancel', order_id: o.id }) });
                                showToast(r.message);
                                loadMarket();
                            } catch (err) { showToast(err.message); }
                        };
                        acts.appendChild(cnl);
                    }
                    row.append(info, acts);
                    ordersEl.appendChild(row);
                });
                return;
            }

            const items = Array.isArray(res.items) ? res.items : [];
            listEl.textContent = '';
            if (items.length === 0) {
                listEl.appendChild(createEmptyState({ icon: 'wallet', title: 'Hozircha e\'lonlar yo\'q', subtitle: '"+ E\'lon joylash" tugmasi orqali mahsulot yoki raqamli fayl qo\'shing!', compact: true }));
                return;
            }
            items.forEach((it) => {
                const card = document.createElement('div');
                card.className = 'market-card';
                if (isSafeUploadPath(it.image_path)) {
                    const img = document.createElement('img');
                    img.className = 'market-card-img';
                    img.src = it.image_path;
                    img.alt = it.title;
                    card.appendChild(img);
                }
                const pill = document.createElement('span');
                pill.className = 'verified-pill';
                pill.textContent = `${it.item_type === 'digital' ? '📦 Raqamli' : (it.item_type === 'service' ? '🛠 Xizmat' : '🏷 Tovar')} • ${it.category}`;
                const ttl = document.createElement('strong');
                ttl.textContent = it.title;
                const desc = document.createElement('div');
                desc.className = 'muted';
                desc.style.fontSize = '0.82rem';
                desc.textContent = it.description;
                const meta = document.createElement('div');
                meta.style.cssText = 'display:flex;align-items:center;gap:6px;flex-wrap:wrap;font-size:0.8rem;';
                meta.textContent = `Sotuvchi: @${it.seller_username} • Sotildi: ${it.sales_count}`;
                if (Number(it.rating_count || 0) > 0) {
                    const rPill = document.createElement('span');
                    rPill.className = 'market-rating-pill';
                    rPill.textContent = `★ ${it.rating_avg} (${it.rating_count})`;
                    meta.appendChild(rPill);
                }
                const btns = document.createElement('div');
                btns.style.cssText = 'display:flex;gap:6px;flex-wrap:wrap;margin-top:auto;';

                if (!it.is_mine) {
                    if (Number(it.price_uzs) > 0) {
                        const bu = document.createElement('button');
                        bu.type = 'button';
                        bu.className = 'btn btn-primary btn-xs';
                        bu.textContent = `${Number(it.price_uzs).toLocaleString('uz-UZ')} so'm`;
                        bu.onclick = () => openMarketCheckoutModal(it, 'uzs', () => {
                            activeTab = 'orders';
                            tabs.forEach((tb) => tb.classList.toggle('active', tb.dataset.mktTab === 'orders'));
                            loadMarket();
                        });
                        btns.appendChild(bu);
                    }
                    if (Number(it.price_coins) > 0) {
                        const bc = document.createElement('button');
                        bc.type = 'button';
                        bc.className = 'btn btn-secondary btn-xs';
                        bc.textContent = `🪙 ${it.price_coins}`;
                        bc.onclick = () => openMarketCheckoutModal(it, 'coins', () => {
                            activeTab = 'orders';
                            tabs.forEach((tb) => tb.classList.toggle('active', tb.dataset.mktTab === 'orders'));
                            loadMarket();
                        });
                        btns.appendChild(bc);
                    }
                    const chatA = document.createElement('a');
                    chatA.href = `messages.html?user_id=${it.seller_id}&username=${encodeURIComponent(it.seller_username)}`;
                    chatA.className = 'btn btn-ghost btn-xs';
                    chatA.textContent = '💬 Chat';
                    btns.appendChild(chatA);
                } else {
                    const archB = document.createElement('button');
                    archB.type = 'button';
                    archB.className = 'btn btn-ghost btn-xs btn-danger-text';
                    archB.textContent = 'Olib tashlash';
                    archB.onclick = async () => {
                        await apiFetch('market.php', { method: 'POST', body: JSON.stringify({ sub_action: 'archive', item_id: it.id }) });
                        loadMarket();
                    };
                    btns.appendChild(archB);
                }
                if (isSafeUploadPath(it.digital_file_path)) {
                    const dlA = document.createElement('a');
                    dlA.href = it.digital_file_path;
                    dlA.target = '_blank';
                    dlA.className = 'btn btn-secondary btn-xs';
                    dlA.textContent = `📥 ${it.digital_file_name || 'Fayl'}`;
                    btns.appendChild(dlA);
                }
                card.append(pill, ttl, desc, meta, btns);
                listEl.appendChild(card);
            });
        } catch (err) {
            target.replaceChildren(createErrorState({ title: 'Market yuklanmadi', subtitle: err.message, onRetry: loadMarket, compact: true }));
        }
    };

    tabs.forEach((t) => {
        t.onclick = () => {
            tabs.forEach((x) => x.classList.remove('active'));
            t.classList.add('active');
            activeTab = t.dataset.mktTab || 'all';
            loadMarket();
        };
    });
    if (qBtn) qBtn.onclick = loadMarket;
    if (createForm) {
        createForm.onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData();
            fd.append('sub_action', 'create');
            fd.append('title', document.getElementById('mktTitleInput').value.trim());
            fd.append('description', document.getElementById('mktDescInput').value.trim());
            fd.append('item_type', document.getElementById('mktTypeSelect').value);
            fd.append('category', document.getElementById('mktCategoryInput').value.trim() || 'Umumiy');
            fd.append('price_uzs', document.getElementById('mktPriceUzsInput').value || '0');
            fd.append('price_coins', document.getElementById('mktPriceCoinsInput').value || '0');
            const im = document.getElementById('mktImageFile').files[0];
            const df = document.getElementById('mktDigitalFile').files[0];
            if (im) fd.append('image', im);
            if (df) fd.append('digital_file', df);
            try {
                const r = await apiFetch('market.php', { method: 'POST', body: fd });
                createForm.reset();
                createForm.classList.add('hidden');
                showToast(r.message);
                loadMarket();
            } catch (err) { showToast(err.message); }
        };
    }
    await loadMarket();
}

/* ---------------- Milo Events & QR Chiptalar (events.html) ---------------- */

function createVisualQrSvg(code) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const size = 21;
    svg.setAttribute('viewBox', `0 0 ${size} ${size}`);
    svg.setAttribute('width', '180');
    svg.setAttribute('height', '180');
    svg.style.background = '#fff';
    svg.style.padding = '10px';
    svg.style.borderRadius = '12px';

    let h = 2166136261;
    for (let i = 0; i < code.length; i += 1) {
        h ^= code.charCodeAt(i);
        h = Math.imul(h, 16777619);
    }
    const drawCell = (x, y) => {
        const r = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
        r.setAttribute('x', String(x));
        r.setAttribute('y', String(y));
        r.setAttribute('width', '1');
        r.setAttribute('height', '1');
        r.setAttribute('fill', '#0B0E14');
        svg.appendChild(r);
    };
    const isFinder = (x, y) => (x < 7 && y < 7) || (x >= size - 7 && y < 7) || (x < 7 && y >= size - 7);
    const drawFinder = (ox, oy) => {
        for (let dy = 0; dy < 7; dy += 1) {
            for (let dx = 0; dx < 7; dx += 1) {
                const border = dx === 0 || dx === 6 || dy === 0 || dy === 6;
                const center = dx >= 2 && dx <= 4 && dy >= 2 && dy <= 4;
                if (border || center) drawCell(ox + dx, oy + dy);
            }
        }
    };
    drawFinder(0, 0);
    drawFinder(size - 7, 0);
    drawFinder(0, size - 7);
    for (let y = 0; y < size; y += 1) {
        for (let x = 0; x < size; x += 1) {
            if (isFinder(x, y)) continue;
            h ^= (x * 31 + y * 17);
            h = Math.imul(h, 16777619);
            if ((h >>> 0) % 2 === 0) drawCell(x, y);
        }
    }
    return svg;
}

async function initEventsPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('events_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Tadbirlar o\'chirilgan', 'Administrator bo\'limni vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const listEl = document.getElementById('eventsList');
    const toggleBtn = document.getElementById('toggleCreateEventBtn');
    const createForm = document.getElementById('createEventForm');
    const tabs = document.querySelectorAll('[data-evt-tab]');
    const qrModal = document.getElementById('eventQrModal');
    const qrTitle = document.getElementById('eventQrTitle');
    const qrBody = document.getElementById('eventQrBody');
    const closeQr = document.getElementById('closeEventQrBtn');
    if (closeQr && qrModal) closeQr.onclick = () => qrModal.classList.add('hidden');
    if (toggleBtn && createForm) toggleBtn.onclick = () => createForm.classList.toggle('hidden');

    let activeTab = 'upcoming';
    const openQrModal = (ev, ticket) => {
        if (!qrModal || !qrTitle || !qrBody) return;
        qrTitle.textContent = ev.title;
        const p1 = document.createElement('p');
        p1.className = 'muted';
        p1.style.fontSize = '0.84rem';
        p1.textContent = `${ev.starts_at} • ${ev.location_text || 'Onlayn'}`;
        const codeEl = document.createElement('div');
        codeEl.style.cssText = 'font-weight:800;font-size:1.05rem;margin-top:8px;letter-spacing:0.06em;';
        codeEl.textContent = ticket.ticket_code;
        const stEl = document.createElement('div');
        stEl.className = 'verified-pill';
        stEl.style.marginTop = '6px';
        stEl.textContent = ticket.rsvp_status === 'checked_in' ? '✅ Check-in qilingan' : '🎟 Faol chipta';
        qrBody.replaceChildren(createVisualQrSvg(ticket.ticket_code), codeEl, stEl, p1);
        qrModal.classList.remove('hidden');
    };

    const loadEvents = async () => {
        if (!listEl) return;
        listEl.replaceChildren(createSkeletonRows(2));
        try {
            const res = await apiFetch(`events.php?filter=${activeTab}`);
            const events = Array.isArray(res.events) ? res.events : [];
            listEl.textContent = '';
            if (events.length === 0) {
                listEl.appendChild(createEmptyState({ icon: 'calendar', title: 'Tadbirlar yo\'q', subtitle: '"+ Tadbir ochish" tugmasi orqali yangi uchrashuv yoki vebinar yarating.', compact: true }));
                return;
            }
            events.forEach((ev) => {
                const card = document.createElement('div');
                card.className = 'admin-row';
                card.style.flexDirection = 'column';
                card.style.alignItems = 'stretch';
                card.style.gap = '8px';

                if (isSafeUploadPath(ev.cover_path)) {
                    const cov = document.createElement('img');
                    cov.src = ev.cover_path;
                    cov.style.cssText = 'width:100%;max-height:170px;object-fit:cover;border-radius:12px;';
                    card.appendChild(cov);
                }

                const top = document.createElement('div');
                top.className = 'dropdown-header';
                const info = document.createElement('div');
                const t = document.createElement('strong');
                t.textContent = `${ev.event_type === 'online' ? '🌐 Online • ' : '📍 IRL • '}${ev.title}`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.style.fontSize = '0.82rem';
                const priceTxt = Number(ev.price_uzs) > 0 ? `${Number(ev.price_uzs).toLocaleString('uz-UZ')} so'm` : (Number(ev.price_coins) > 0 ? `🪙 ${ev.price_coins}` : 'Bepul');
                sub.textContent = `📅 ${ev.starts_at} • ${ev.location_text || 'Onlayn'} • ${priceTxt} • Boradi: ${ev.going_count}`;
                const desc = document.createElement('div');
                desc.style.fontSize = '0.86rem';
                desc.textContent = ev.description;
                info.append(t, sub, desc);
                top.appendChild(info);

                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                acts.style.flexWrap = 'wrap';
                if (ev.my_ticket && ev.my_ticket.ticket_code) {
                    const qrBtn = document.createElement('button');
                    qrBtn.type = 'button';
                    qrBtn.className = 'btn btn-primary btn-xs';
                    qrBtn.textContent = `🎟 QR Chipta (${ev.my_ticket.ticket_code})`;
                    qrBtn.onclick = () => openQrModal(ev, ev.my_ticket);
                    acts.appendChild(qrBtn);
                }
                if (!ev.my_ticket || ev.my_ticket.rsvp_status === 'interested') {
                    const isPaidEvt = (Number(ev.price_uzs) > 0 || Number(ev.price_coins) > 0) && !ev.is_organizer;
                    let evtPromoInp = null;
                    if (isPaidEvt) {
                        evtPromoInp = document.createElement('input');
                        evtPromoInp.type = 'text';
                        evtPromoInp.placeholder = 'Promo-kod';
                        evtPromoInp.style.cssText = 'width:110px;padding:4px 8px;font-size:0.78rem;';
                        acts.appendChild(evtPromoInp);
                    }
                    const goBtn = document.createElement('button');
                    goBtn.type = 'button';
                    goBtn.className = 'btn btn-primary btn-xs';
                    goBtn.textContent = Number(ev.price_uzs) > 0 ? `Chipta olish (${Number(ev.price_uzs).toLocaleString('uz-UZ')} so'm)` : (Number(ev.price_coins) > 0 ? `Chipta (🪙 ${ev.price_coins})` : '✓ Boraman (QR olish)');
                    goBtn.onclick = async () => {
                        try {
                            const r = await apiFetch('events.php', {
                                method: 'POST',
                                body: JSON.stringify({
                                    sub_action: 'rsvp',
                                    event_id: ev.id,
                                    rsvp_status: 'going',
                                    currency: Number(ev.price_coins) > 0 && Number(ev.price_uzs) === 0 ? 'coins' : 'uzs',
                                    promo_code: evtPromoInp ? evtPromoInp.value.trim() : '',
                                }),
                            });
                            showToast(r.message);
                            loadEvents();
                        } catch (err) { showToast(err.message); }
                    };
                    acts.appendChild(goBtn);
                }
                if (!ev.my_ticket) {
                    const intBtn = document.createElement('button');
                    intBtn.type = 'button';
                    intBtn.className = 'btn btn-secondary btn-xs';
                    intBtn.textContent = '⭐ Qiziqaman';
                    intBtn.onclick = async () => {
                        try {
                            const r = await apiFetch('events.php', { method: 'POST', body: JSON.stringify({ sub_action: 'rsvp', event_id: ev.id, rsvp_status: 'interested' }) });
                            showToast(r.message);
                            loadEvents();
                        } catch (err) { showToast(err.message); }
                    };
                    acts.appendChild(intBtn);
                }
                if (ev.is_organizer) {
                    const chkBtn = document.createElement('button');
                    chkBtn.type = 'button';
                    chkBtn.className = 'btn btn-secondary btn-xs';
                    chkBtn.textContent = '✅ Check-in';
                    chkBtn.onclick = async () => {
                        const code = await window.miloModal.prompt({
                            title: 'Chipta kodini tekshirish (Check-in)',
                            message: 'Mehmonning QR chipta kodini kiriting (masalan: MILO-EVT-...):',
                            placeholder: 'MILO-EVT-...',
                            required: true,
                            confirmLabel: 'Tasdiqlash',
                        });
                        if (!code) return;
                        try {
                            const r = await apiFetch('events.php', { method: 'POST', body: JSON.stringify({ sub_action: 'checkin', event_id: ev.id, ticket_code: code.trim() }) });
                            showToast(r.message);
                            loadEvents();
                        } catch (err) { showToast(err.message); }
                    };
                    acts.appendChild(chkBtn);
                }
                card.append(top, acts);
                listEl.appendChild(card);
            });
        } catch (err) {
            listEl.replaceChildren(createErrorState({ title: 'Tadbirlar yuklanmadi', subtitle: err.message, onRetry: loadEvents, compact: true }));
        }
    };

    tabs.forEach((t) => {
        t.onclick = () => {
            tabs.forEach((x) => x.classList.remove('active'));
            t.classList.add('active');
            activeTab = t.dataset.evtTab || 'upcoming';
            loadEvents();
        };
    });
    if (createForm) {
        createForm.onsubmit = async (e) => {
            e.preventDefault();
            const fd = new FormData();
            fd.append('sub_action', 'create');
            fd.append('title', document.getElementById('evtTitleInput').value.trim());
            fd.append('description', document.getElementById('evtDescInput').value.trim());
            fd.append('event_type', document.getElementById('evtTypeSelect').value);
            fd.append('starts_at', document.getElementById('evtStartsInput').value.replace('T', ' '));
            fd.append('location_text', document.getElementById('evtLocationInput').value.trim());
            fd.append('capacity', document.getElementById('evtCapInput').value || '0');
            fd.append('price_uzs', document.getElementById('evtPriceUzsInput').value || '0');
            fd.append('price_coins', document.getElementById('evtPriceCoinsInput').value || '0');
            const cov = document.getElementById('evtCoverFile').files[0];
            if (cov) fd.append('cover', cov);
            try {
                const r = await apiFetch('events.php', { method: 'POST', body: fd });
                createForm.reset();
                createForm.classList.add('hidden');
                showToast(r.message);
                loadEvents();
            } catch (err) { showToast(err.message); }
        };
    }
    await loadEvents();
}

/* ---------------- Milo Jobs (jobs.html) ---------------- */

async function initJobsPage() {
    const me = await initAuthenticatedShell();
    if (!me) return;
    if (!isFeatureOn('jobs_enabled')) {
        renderDisabledFeaturePage('.shell-content', 'Milo Jobs o\'chirilgan', 'Administrator bo\'limni vaqtincha o\'chirib qo\'ygan.');
        return;
    }

    const listEl = document.getElementById('jobsList');
    const toggleBtn = document.getElementById('toggleCreateJobBtn');
    const createForm = document.getElementById('createJobForm');
    const qInput = document.getElementById('jobsSearchInput');
    const qBtn = document.getElementById('jobsSearchBtn');
    const tabs = document.querySelectorAll('[data-job-tab]');
    const modal = document.getElementById('jobModal');
    const mTitle = document.getElementById('jobModalTitle');
    const mBody = document.getElementById('jobModalBody');
    const mClose = document.getElementById('closeJobModalBtn');
    if (mClose && modal) mClose.onclick = () => modal.classList.add('hidden');
    if (toggleBtn && createForm) toggleBtn.onclick = () => createForm.classList.toggle('hidden');

    let activeTab = 'all';

    const openApplyModal = (job) => {
        if (!modal || !mTitle || !mBody) return;
        mTitle.textContent = `Ariza: ${job.title}`;
        const f = document.createElement('form');
        f.className = 'verify-box';
        const note = document.createElement('textarea');
        note.rows = 3;
        note.required = true;
        note.placeholder = 'Tajribangiz va nega siz mos ekansiz...';
        const port = document.createElement('input');
        port.type = 'url';
        port.placeholder = 'Portfolio / GitHub havolasi (ixtiyoriy)';
        const lbl = document.createElement('label');
        lbl.className = 'admin-field-label';
        lbl.textContent = 'CV fayl (PDF/DOCX, ixtiyoriy):';
        const cv = document.createElement('input');
        cv.type = 'file';
        cv.accept = '.pdf,.doc,.docx,.txt';
        const sub = document.createElement('button');
        sub.type = 'submit';
        sub.className = 'btn btn-primary btn-sm';
        sub.textContent = 'Ariza yuborish';
        f.append(note, port, lbl, cv, sub);
        mBody.replaceChildren(f);
        modal.classList.remove('hidden');

        f.onsubmit = async (e) => {
            e.preventDefault();
            sub.disabled = true;
            const fd = new FormData();
            fd.append('sub_action', 'apply');
            fd.append('job_id', String(job.id));
            fd.append('cover_note', note.value.trim());
            if (port.value.trim()) fd.append('portfolio_url', port.value.trim());
            if (cv.files[0]) fd.append('cv', cv.files[0]);
            try {
                const r = await apiFetch('jobs.php', { method: 'POST', body: fd });
                modal.classList.add('hidden');
                showToast(r.message);
                loadJobs();
            } catch (err) {
                showToast(err.message);
                sub.disabled = false;
            }
        };
    };

    const openApplicationsModal = async (job) => {
        if (!modal || !mTitle || !mBody) return;
        mTitle.textContent = `Nomzodlar: ${job.title}`;
        mBody.replaceChildren(createSkeletonRows(2));
        modal.classList.remove('hidden');
        try {
            const res = await apiFetch(`jobs.php?job_id=${job.id}`);
            const apps = Array.isArray(res.applications) ? res.applications : [];
            mBody.textContent = '';
            if (apps.length === 0) {
                mBody.appendChild(createEmptyState({ icon: 'users', title: 'Hali arizalar yo\'q', compact: true }));
                return;
            }
            apps.forEach((a) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                row.style.flexDirection = 'column';
                row.style.alignItems = 'stretch';
                row.style.gap = '6px';
                const hd = document.createElement('strong');
                hd.textContent = `@${a.applicant_username} • ${a.status}`;
                const nt = document.createElement('div');
                nt.style.fontSize = '0.84rem';
                nt.textContent = a.cover_note;
                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                if (a.portfolio_url) {
                    const pa = document.createElement('a');
                    pa.href = a.portfolio_url;
                    pa.target = '_blank';
                    pa.className = 'btn btn-ghost btn-xs';
                    pa.textContent = '🔗 Portfolio';
                    acts.appendChild(pa);
                }
                if (isSafeUploadPath(a.cv_path)) {
                    const ca = document.createElement('a');
                    ca.href = a.cv_path;
                    ca.target = '_blank';
                    ca.className = 'btn btn-secondary btn-xs';
                    ca.textContent = `📄 ${a.cv_name || 'CV'}`;
                    acts.appendChild(ca);
                }
                const shB = document.createElement('button');
                shB.type = 'button';
                shB.className = 'btn btn-primary btn-xs';
                shB.textContent = '✓ Saralash';
                shB.onclick = async () => {
                    await apiFetch('jobs.php', { method: 'POST', body: JSON.stringify({ sub_action: 'update_application', application_id: a.id, status: 'shortlisted' }) });
                    openApplicationsModal(job);
                };
                const rjB = document.createElement('button');
                rjB.type = 'button';
                rjB.className = 'btn btn-ghost btn-xs btn-danger-text';
                rjB.textContent = 'Rad etish';
                rjB.onclick = async () => {
                    await apiFetch('jobs.php', { method: 'POST', body: JSON.stringify({ sub_action: 'update_application', application_id: a.id, status: 'rejected' }) });
                    openApplicationsModal(job);
                };
                acts.append(shB, rjB);
                row.append(hd, nt, acts);
                mBody.appendChild(row);
            });
        } catch (err) { showToast(err.message); }
    };

    const loadJobs = async () => {
        if (!listEl) return;
        listEl.replaceChildren(createSkeletonRows(2));
        const q = encodeURIComponent(qInput?.value.trim() || '');
        try {
            const res = await apiFetch(`jobs.php?type=${activeTab}&q=${q}`);
            const jobs = Array.isArray(res.jobs) ? res.jobs : [];
            listEl.textContent = '';
            if (jobs.length === 0) {
                listEl.appendChild(createEmptyState({ icon: 'note', title: 'E\'lonlar topilmadi', subtitle: '"+ E\'lon berish" orqali vakansiya yoki frilans buyurtma joylang.', compact: true }));
                return;
            }
            jobs.forEach((j) => {
                const row = document.createElement('div');
                row.className = 'admin-row';
                row.style.flexDirection = 'column';
                row.style.alignItems = 'stretch';
                row.style.gap = '6px';
                const t = document.createElement('strong');
                t.textContent = `${j.listing_type === 'freelance' ? '⚡ Frilans • ' : '💼 Vakansiya • '}${j.title}`;
                const sub = document.createElement('div');
                sub.className = 'muted';
                sub.style.fontSize = '0.82rem';
                sub.textContent = `${j.company_name || '@' + j.author_username} • ${j.budget_text || 'Kelishiladi'} • ${j.location_text || (j.remote_allowed ? 'Masofaviy' : '')}`;
                const desc = document.createElement('div');
                desc.style.fontSize = '0.86rem';
                desc.textContent = j.description;
                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                if (j.is_mine) {
                    const vb = document.createElement('button');
                    vb.type = 'button';
                    vb.className = 'btn btn-primary btn-xs';
                    vb.textContent = `Arizalar (${j.applications_count})`;
                    vb.onclick = () => openApplicationsModal(j);
                    acts.appendChild(vb);
                    if (j.status === 'open') {
                        const cb = document.createElement('button');
                        cb.type = 'button';
                        cb.className = 'btn btn-ghost btn-xs btn-danger-text';
                        cb.textContent = 'Yopish';
                        cb.onclick = async () => {
                            await apiFetch('jobs.php', { method: 'POST', body: JSON.stringify({ sub_action: 'close', job_id: j.id }) });
                            loadJobs();
                        };
                        acts.appendChild(cb);
                    }
                } else if (j.has_applied) {
                    const stPill = document.createElement('span');
                    stPill.className = 'verified-pill';
                    stPill.textContent = `✓ Ariza yuborilgan (${j.my_app_status || 'pending'})`;
                    acts.appendChild(stPill);
                } else {
                    const apB = document.createElement('button');
                    apB.type = 'button';
                    apB.className = 'btn btn-primary btn-xs';
                    apB.textContent = 'Ariza topshirish';
                    apB.onclick = () => openApplyModal(j);
                    acts.appendChild(apB);
                }
                row.append(t, sub, desc, acts);
                listEl.appendChild(row);
            });
        } catch (err) {
            listEl.replaceChildren(createErrorState({ title: 'Ishlar yuklanmadi', subtitle: err.message, onRetry: loadJobs, compact: true }));
        }
    };

    tabs.forEach((t) => {
        t.onclick = () => {
            tabs.forEach((x) => x.classList.remove('active'));
            t.classList.add('active');
            activeTab = t.dataset.jobTab || 'all';
            loadJobs();
        };
    });
    if (qBtn) qBtn.onclick = loadJobs;
    if (createForm) {
        createForm.onsubmit = async (e) => {
            e.preventDefault();
            try {
                const r = await apiFetch('jobs.php', {
                    method: 'POST',
                    body: JSON.stringify({
                        sub_action: 'create',
                        listing_type: document.getElementById('jobTypeSelect').value,
                        company_name: document.getElementById('jobCompanyInput').value.trim(),
                        title: document.getElementById('jobTitleInput').value.trim(),
                        description: document.getElementById('jobDescInput').value.trim(),
                        budget_text: document.getElementById('jobBudgetInput').value.trim(),
                        location_text: document.getElementById('jobLocationInput').value.trim(),
                        remote_allowed: document.getElementById('jobRemoteCheck').checked,
                    }),
                });
                createForm.reset();
                createForm.classList.add('hidden');
                showToast(r.message);
                loadJobs();
            } catch (err) { showToast(err.message); }
        };
    }
    await loadJobs();
}

async function openCouponsManagerModal() {
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '500px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = '🏷 Chegirma Promo-kodlarim';
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.className = 'verify-box';
    const row1 = document.createElement('div');
    row1.className = 'schedule-row';
    const cInp = document.createElement('input');
    cInp.type = 'text';
    cInp.required = true;
    cInp.maxLength = 24;
    cInp.placeholder = 'KOD (masalan: BAHOR20)';
    cInp.style.flex = '1';
    const pctInp = document.createElement('input');
    pctInp.type = 'number';
    pctInp.min = '5';
    pctInp.max = '80';
    pctInp.value = '15';
    pctInp.placeholder = 'Chegirma %';
    pctInp.style.width = '100px';
    row1.append(cInp, pctInp);

    const row2 = document.createElement('div');
    row2.className = 'schedule-row';
    const tgtSel = document.createElement('select');
    tgtSel.className = 'lang-select';
    tgtSel.style.flex = '1';
    tgtSel.append(new Option('Market + Tadbirlar', 'all'), new Option('Faqat Market', 'market'), new Option('Faqat Tadbirlar', 'event'));
    const maxInp = document.createElement('input');
    maxInp.type = 'number';
    maxInp.min = '0';
    maxInp.placeholder = 'Limit (0 = cheksiz)';
    maxInp.style.flex = '1';
    row2.append(tgtSel, maxInp);

    const subBtn = document.createElement('button');
    subBtn.type = 'submit';
    subBtn.className = 'btn btn-primary btn-sm';
    subBtn.textContent = '+ Kupon yaratish';
    form.append(row1, row2, subBtn);

    const listWrap = document.createElement('div');
    listWrap.className = 'admin-list';
    listWrap.style.marginTop = '12px';

    const loadCoupons = async () => {
        listWrap.replaceChildren(createSkeletonRows(2));
        try {
            const res = await apiFetch('features.php?action=coupons');
            const arr = Array.isArray(res.coupons) ? res.coupons : [];
            listWrap.textContent = '';
            if (!arr.length) {
                listWrap.appendChild(createEmptyState({ icon: 'sparkles', title: 'Kuponlar yo\'q', subtitle: 'Mijozlar uchun chegirma promo-kodi yarating.', compact: true }));
                return;
            }
            arr.forEach((c) => {
                const r = document.createElement('div');
                r.className = 'admin-row';
                const inf = document.createElement('div');
                const infTitle = document.createElement('strong');
                infTitle.textContent = `${c.code} — -${c.discount_percent}%`;
                const infSub = document.createElement('div');
                infSub.className = 'muted';
                infSub.style.fontSize = '0.78rem';
                infSub.textContent = `${c.target_type} • Ishlatildi: ${c.used_count}${c.max_uses > 0 ? '/' + c.max_uses : ''} • ${c.is_active ? '✅ Faol' : '⏸ Pauza'}`;
                inf.append(infTitle, infSub);
                const acts = document.createElement('div');
                acts.className = 'admin-row-actions';
                const tgl = document.createElement('button');
                tgl.type = 'button';
                tgl.className = 'btn btn-ghost btn-xs';
                tgl.textContent = c.is_active ? 'Pauza' : 'Yoqish';
                tgl.onclick = async () => {
                    await apiFetch('features.php?action=coupons', { method: 'POST', body: JSON.stringify({ sub_action: 'toggle', coupon_id: c.id }) });
                    loadCoupons();
                };
                const del = document.createElement('button');
                del.type = 'button';
                del.className = 'btn btn-ghost btn-xs btn-danger-text';
                del.textContent = 'O\'chirish';
                del.onclick = async () => {
                    await apiFetch('features.php?action=coupons', { method: 'POST', body: JSON.stringify({ sub_action: 'delete', coupon_id: c.id }) });
                    loadCoupons();
                };
                acts.append(tgl, del);
                r.append(inf, acts);
                listWrap.appendChild(r);
            });
        } catch (err) {
            listWrap.textContent = err.message;
        }
    };

    form.onsubmit = async (e) => {
        e.preventDefault();
        subBtn.disabled = true;
        try {
            const r = await apiFetch('features.php?action=coupons', {
                method: 'POST',
                body: JSON.stringify({
                    sub_action: 'create',
                    code: cInp.value.trim().toUpperCase(),
                    discount_percent: Number(pctInp.value || 10),
                    target_type: tgtSel.value,
                    max_uses: Number(maxInp.value || 0),
                }),
            });
            showToast(r.message);
            form.reset();
            pctInp.value = '15';
            loadCoupons();
        } catch (err) {
            showToast(err.message);
        } finally {
            subBtn.disabled = false;
        }
    };

    box.append(hd, form, listWrap);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
    loadCoupons();
}

function openMarketCheckoutModal(item, currency, onBought) {
    const basePrice = currency === 'coins' ? Number(item.price_coins) : Number(item.price_uzs);
    const fmt = (val) => currency === 'coins' ? `🪙 ${val}` : `${Number(val).toLocaleString('uz-UZ')} so'm`;

    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '420px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '8px';
    const ttl = document.createElement('strong');
    ttl.textContent = `🛒 Xarid — ${item.title}`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.className = 'verify-box';

    const sumEl = document.createElement('div');
    sumEl.className = 'stat-item';
    sumEl.style.textAlign = 'left';
    const sumTitle = document.createElement('strong');
    sumTitle.textContent = `To'lov: ${fmt(basePrice)}`;
    const sumSub = document.createElement('div');
    sumSub.className = 'muted';
    sumSub.style.fontSize = '0.78rem';
    sumSub.textContent = `Escrow xavfsiz bitim • Sotuvchi: @${item.seller_username}`;
    sumEl.append(sumTitle, sumSub);

    const promoRow = document.createElement('div');
    promoRow.style.cssText = 'display:flex;gap:6px;';
    const pInp = document.createElement('input');
    pInp.type = 'text';
    pInp.placeholder = 'Promo-kod (ixtiyoriy)';
    pInp.style.flex = '1';
    const pChkBtn = document.createElement('button');
    pChkBtn.type = 'button';
    pChkBtn.className = 'btn btn-secondary btn-sm';
    pChkBtn.textContent = 'Tekshirish';
    promoRow.append(pInp, pChkBtn);

    const pInfo = document.createElement('div');
    pInfo.className = 'muted hidden';
    pInfo.style.fontSize = '0.8rem';

    pChkBtn.onclick = async () => {
        const code = pInp.value.trim().toUpperCase();
        if (!code) return;
        pChkBtn.disabled = true;
        try {
            const v = await apiFetch(`features.php?action=coupons&validate=${encodeURIComponent(code)}&creator_id=${item.seller_id}&target_type=market&price=${basePrice}`);
            pInfo.textContent = `✓ ${v.code} (-${v.discount_percent}%): Yangi narx ${fmt(v.final_price)}`;
            pInfo.classList.remove('hidden');
        } catch (err) {
            pInfo.textContent = `⚠ ${err.message}`;
            pInfo.classList.remove('hidden');
        } finally {
            pChkBtn.disabled = false;
        }
    };

    const noteInp = document.createElement('input');
    noteInp.type = 'text';
    noteInp.maxLength = 240;
    noteInp.placeholder = 'Manzil yoki sotuvchiga izoh (ixtiyoriy)';

    const payBtn = document.createElement('button');
    payBtn.type = 'submit';
    payBtn.className = 'btn btn-primary btn-block';
    payBtn.textContent = `Escrow orqali to'lash (${fmt(basePrice)})`;

    form.append(sumEl, promoRow, pInfo, noteInp, payBtn);
    form.onsubmit = async (e) => {
        e.preventDefault();
        payBtn.disabled = true;
        try {
            const r = await apiFetch('market.php', {
                method: 'POST',
                body: JSON.stringify({
                    sub_action: 'buy',
                    item_id: item.id,
                    currency,
                    promo_code: pInp.value.trim(),
                    buyer_note: noteInp.value.trim(),
                }),
            });
            showToast(r.message);
            backdrop.remove();
            if (onBought) onBought();
        } catch (err) {
            showToast(err.message);
            payBtn.disabled = false;
        }
    };

    box.append(hd, form);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

function openMarketReviewModal(order, onSaved) {
    let rating = Number(order.my_rating || 5);
    const backdrop = document.createElement('div');
    backdrop.className = 'modal-backdrop';
    const box = document.createElement('div');
    box.className = 'card modal-box';
    box.style.maxWidth = '400px';

    const hd = document.createElement('div');
    hd.className = 'dropdown-header';
    hd.style.marginBottom = '10px';
    const ttl = document.createElement('strong');
    ttl.textContent = `★ Baholash — ${order.item_title}`;
    const cls = document.createElement('button');
    cls.type = 'button';
    cls.className = 'btn btn-ghost btn-xs';
    cls.textContent = '×';
    cls.onclick = () => backdrop.remove();
    hd.append(ttl, cls);

    const form = document.createElement('form');
    form.className = 'verify-box';
    const starRow = document.createElement('div');
    starRow.className = 'star-rate-row';
    const renderStars = () => {
        starRow.textContent = '';
        [1, 2, 3, 4, 5].forEach((n) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = `star-rate-btn${n <= rating ? ' active' : ''}`;
            b.textContent = `${n}★`;
            b.onclick = () => { rating = n; renderStars(); };
            starRow.appendChild(b);
        });
    };
    renderStars();

    const cInp = document.createElement('textarea');
    cInp.rows = 3;
    cInp.maxLength = 500;
    cInp.value = order.my_review || '';
    cInp.placeholder = 'Mahsulot sifati haqida sharh yozing (ixtiyoriy)...';

    const sub = document.createElement('button');
    sub.type = 'submit';
    sub.className = 'btn btn-primary btn-sm';
    sub.textContent = 'Sharhni saqlash';

    form.append(starRow, cInp, sub);
    form.onsubmit = async (e) => {
        e.preventDefault();
        sub.disabled = true;
        try {
            const r = await apiFetch('market.php', {
                method: 'POST',
                body: JSON.stringify({ sub_action: 'review', order_id: order.id, rating, comment: cInp.value.trim() }),
            });
            showToast(r.message);
            backdrop.remove();
            if (onSaved) onSaved();
        } catch (err) {
            showToast(err.message);
            sub.disabled = false;
        }
    };

    box.append(hd, form);
    backdrop.appendChild(box);
    backdrop.onclick = (e) => { if (e.target === backdrop) backdrop.remove(); };
    document.body.appendChild(backdrop);
}

/* ---------------- Davomiy Mini-Audio Pleyer (#7) ---------------- */
function setupPersistentMiniAudio() {
    if (window.__miloMiniAudioBound) return;
    window.__miloMiniAudioBound = true;

    const STORAGE_KEY = 'milo_audio_player_state';
    const bar = document.createElement('div');
    bar.id = 'miloMiniAudioBar';
    bar.className = 'card milo-mini-audio-bar hidden';

    const titleEl = document.createElement('div');
    titleEl.className = 'milo-mini-audio-title';
    titleEl.textContent = '🎙 Audio';

    const controlsRow = document.createElement('div');
    controlsRow.className = 'milo-mini-audio-controls';

    const back10Btn = document.createElement('button');
    back10Btn.type = 'button';
    back10Btn.className = 'btn btn-ghost btn-xs';
    back10Btn.textContent = '-10s';

    const playBtn = document.createElement('button');
    playBtn.type = 'button';
    playBtn.className = 'btn btn-primary btn-xs';
    playBtn.textContent = '▶';

    const fwd10Btn = document.createElement('button');
    fwd10Btn.type = 'button';
    fwd10Btn.className = 'btn btn-ghost btn-xs';
    fwd10Btn.textContent = '+10s';

    const seekEl = document.createElement('input');
    seekEl.type = 'range';
    seekEl.min = '0';
    seekEl.max = '100';
    seekEl.value = '0';
    seekEl.className = 'milo-mini-audio-seek';

    const timeEl = document.createElement('small');
    timeEl.className = 'muted';
    timeEl.style.fontVariantNumeric = 'tabular-nums';
    timeEl.textContent = '0:00';

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'btn btn-ghost btn-xs';
    closeBtn.textContent = '×';

    controlsRow.append(back10Btn, playBtn, fwd10Btn, seekEl, timeEl, closeBtn);
    bar.append(titleEl, controlsRow);
    document.body.appendChild(bar);

    const gAudio = new Audio();
    gAudio.preload = 'metadata';

    const fmtSec = (sec) => {
        const s = Math.max(0, Math.floor(sec || 0));
        return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
    };

    const saveState = (playingOverride = null) => {
        if (!gAudio.src) return;
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify({
                src: gAudio.src,
                title: titleEl.textContent,
                currentTime: Number(gAudio.currentTime || 0),
                playing: playingOverride !== null ? playingOverride : !gAudio.paused,
            }));
        } catch {
            // ignore quota errors
        }
    };

    const updateUI = () => {
        const dur = Number.isFinite(gAudio.duration) && gAudio.duration > 0 ? gAudio.duration : 0;
        const cur = Number(gAudio.currentTime || 0);
        playBtn.textContent = gAudio.paused ? '▶' : '⏸';
        seekEl.max = String(Math.max(1, Math.round(dur)));
        seekEl.value = String(Math.min(Math.round(cur), Math.max(1, Math.round(dur))));
        timeEl.textContent = dur > 0 ? `${fmtSec(cur)} / ${fmtSec(dur)}` : fmtSec(cur);
    };

    const loadIntoGlobal = (src, title, startAt = 0, autoPlay = true) => {
        if (!src) return;
        if (gAudio.src !== src) {
            gAudio.src = src;
        }
        titleEl.textContent = title || '🎙 Milo Audio';
        bar.classList.remove('hidden');
        if (startAt > 0) {
            const setSeek = () => {
                try { gAudio.currentTime = startAt; } catch {}
                updateUI();
            };
            if (gAudio.readyState >= 1) setSeek();
            else gAudio.addEventListener('loadedmetadata', setSeek, { once: true });
        }
        if (autoPlay) {
            gAudio.play().catch(() => {
                playBtn.textContent = '▶';
                saveState(false);
            });
        } else {
            updateUI();
        }
    };

    playBtn.onclick = () => {
        if (!gAudio.src) return;
        if (gAudio.paused) gAudio.play().catch(() => {});
        else gAudio.pause();
    };
    back10Btn.onclick = () => {
        if (!gAudio.src) return;
        gAudio.currentTime = Math.max(0, (gAudio.currentTime || 0) - 10);
        saveState();
        updateUI();
    };
    fwd10Btn.onclick = () => {
        if (!gAudio.src) return;
        const dur = Number.isFinite(gAudio.duration) ? gAudio.duration : 99999;
        gAudio.currentTime = Math.min(dur, (gAudio.currentTime || 0) + 10);
        saveState();
        updateUI();
    };
    seekEl.oninput = () => {
        gAudio.currentTime = Number(seekEl.value || 0);
        updateUI();
    };
    closeBtn.onclick = () => {
        gAudio.pause();
        gAudio.removeAttribute('src');
        bar.classList.add('hidden');
        try { localStorage.removeItem(STORAGE_KEY); } catch {}
    };

    gAudio.addEventListener('timeupdate', () => {
        updateUI();
        saveState();
    });
    gAudio.addEventListener('play', () => {
        document.querySelectorAll('audio').forEach((el) => {
            if (el !== gAudio && !el.paused) el.pause();
        });
        updateUI();
        saveState(true);
    });
    gAudio.addEventListener('pause', () => {
        updateUI();
        saveState(false);
    });
    gAudio.addEventListener('ended', () => {
        updateUI();
        saveState(false);
    });

    // Capture inline <audio> play events and route cleanly into persistent player
    document.addEventListener('play', (ev) => {
        const t = ev.target;
        if (!t || t.tagName !== 'AUDIO' || t === gAudio) return;
        if (t.srcObject || !t.currentSrc || t.classList.contains('no-mini-audio')) return;
        const src = t.currentSrc;
        const startAt = Number(t.currentTime || 0);
        const title = t.dataset.audioTitle || '🎙 Milo Audio';
        t.pause();
        loadIntoGlobal(src, title, startAt, true);
    }, true);

    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (raw) {
            const st = JSON.parse(raw);
            if (st && st.src && !st.src.startsWith('blob:')) {
                loadIntoGlobal(st.src, st.title || '🎙 Milo Audio', Number(st.currentTime || 0), Boolean(st.playing));
            }
        }
    } catch {
        // ignore storage parse failure
    }
}
