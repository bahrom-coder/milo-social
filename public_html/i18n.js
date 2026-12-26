'use strict';

const LANG_KEY = 'social_mvp_lang';

const LANG_CATALOG = [
    { code: 'uz', flag: '🇺🇿', label: "O'zbek" },
    { code: 'ru', flag: '🇷🇺', label: 'Русский' },
    { code: 'en', flag: '🇬🇧', label: 'English' },
    { code: 'tr', flag: '🇹🇷', label: 'Türkçe' },
    { code: 'kk', flag: '🇰🇿', label: 'Қазақша' },
    { code: 'ky', flag: '🇰🇬', label: 'Кыргызча' },
    { code: 'tg', flag: '🇹🇯', label: 'Тоҷикӣ' },
    { code: 'az', flag: '🇦🇿', label: 'Azəri' },
    { code: 'de', flag: '🇩🇪', label: 'Deutsch' },
    { code: 'fr', flag: '🇫🇷', label: 'Français' },
    { code: 'es', flag: '🇪🇸', label: 'Español' },
    { code: 'ar', flag: '🇸🇦', label: 'العربية' },
    { code: 'ko', flag: '🇰🇷', label: '한국어' },
];

const I18N = {
    uz: {
        brand_subtitle: "Do'stlar bilan fikr va lahzalarni ulashing",
        tab_login: "Kirish",
        tab_register: "Ro'yxatdan o'tish",
        btn_login: "Kirish",
        btn_register: "Ro'yxatdan o'tish",
        btn_forgot: "Parolni unutdingizmi?",
        nav_feed: "Lenta",
        nav_live: "Live",
        nav_spaces: "Xonalar",
        nav_groups: "Guruhlar",
        nav_channels: "Kanallar",
        nav_clubs: "Klublar",
        nav_messages: "Xabarlar",
        nav_logout: "Chiqish",
        tab_all: "Barchasi",
        tab_for_you: "Siz uchun",
        tab_following: "Obunalar",
        tab_bookmarks: "Saqlanganlar",
        tab_drafts: "Qoralamalar",
        btn_publish: "Ulashish",
        btn_load_more: "Ko'proq yuklash",
        search_placeholder: "Qidirish (@user, #tag, post)...",
        post_placeholder: "Nimalar bilan bandsiz? (#hashtag va @mention)",
        discover_title: "Trendlar va Tavsiyalar",
        stories_add: "Story",
        groups_title: "Guruhlar va Kanallar",
        chat_select: "Suhbatni tanlang",
        btn_send: "Yuborish",
    },
    ru: {
        brand_subtitle: "Делитесь мыслями и моментами с друзьями",
        tab_login: "Вход",
        tab_register: "Регистрация",
        btn_login: "Войти",
        btn_register: "Зарегистрироваться",
        btn_forgot: "Забыли пароль?",
        nav_feed: "Лента",
        nav_live: "Эфир",
        nav_spaces: "Комнаты",
        nav_groups: "Группы",
        nav_channels: "Каналы",
        nav_clubs: "Клубы",
        nav_messages: "Сообщения",
        nav_logout: "Выход",
        tab_all: "Все",
        tab_for_you: "Для вас",
        tab_following: "Подписки",
        tab_bookmarks: "Сохранённые",
        tab_drafts: "Черновики",
        btn_publish: "Опубликовать",
        btn_load_more: "Загрузить ещё",
        search_placeholder: "Поиск (@user, #тег, пост)...",
        post_placeholder: "Что у вас нового? (#тег и @упоминание)",
        discover_title: "Тренды и рекомендации",
        stories_add: "История",
        groups_title: "Группы и каналы",
        chat_select: "Выберите чат",
        btn_send: "Отправить",
    },
    en: {
        brand_subtitle: "Share thoughts and moments with friends",
        tab_login: "Login",
        tab_register: "Register",
        btn_login: "Sign In",
        btn_register: "Create Account",
        btn_forgot: "Forgot password?",
        nav_feed: "Feed",
        nav_live: "Live",
        nav_spaces: "Spaces",
        nav_groups: "Groups",
        nav_channels: "Channels",
        nav_clubs: "Clubs",
        nav_messages: "Messages",
        nav_logout: "Logout",
        tab_all: "All",
        tab_for_you: "For You",
        tab_following: "Following",
        tab_bookmarks: "Bookmarks",
        tab_drafts: "Drafts",
        btn_publish: "Post",
        btn_load_more: "Load more",
        search_placeholder: "Search (@user, #tag, post)...",
        post_placeholder: "What's on your mind? (#hashtag & @mention)",
        discover_title: "Trending & Suggested",
        stories_add: "Story",
        groups_title: "Groups & Channels",
        chat_select: "Select a conversation",
        btn_send: "Send",
    },
    tr: {
        brand_subtitle: "Arkadaşlarınızla fikir ve anları paylaşın",
        tab_login: "Giriş",
        tab_register: "Kayıt ol",
        btn_login: "Giriş Yap",
        btn_register: "Hesap Oluştur",
        btn_forgot: "Şifremi unuttum?",
        nav_feed: "Akış",
        nav_live: "Canlı",
        nav_spaces: "Odalar",
        nav_groups: "Gruplar",
        nav_channels: "Kanallar",
        nav_clubs: "Kulüpler",
        nav_messages: "Mesajlar",
        nav_logout: "Çıkış",
        tab_all: "Tümü",
        tab_for_you: "Sizin için",
        tab_following: "Takip",
        tab_bookmarks: "Kaydedilenler",
        tab_drafts: "Taslaklar",
        btn_publish: "Paylaş",
        btn_load_more: "Daha fazla yükle",
        search_placeholder: "Ara (@user, #etiket, gönderi)...",
        post_placeholder: "Neler düşünüyorsunuz? (#etiket ve @bahsetme)",
        discover_title: "Trendler ve Öneriler",
        stories_add: "Hikaye",
        groups_title: "Gruplar ve Kanallar",
        chat_select: "Bir sohbet seçin",
        btn_send: "Gönder",
    },
    kk: {
        brand_subtitle: "Достарыңызбен ойлар мен сәттерді бөлісіңіз",
        tab_login: "Кіру",
        tab_register: "Тіркелу",
        btn_login: "Кіру",
        btn_register: "Тіркелу",
        btn_forgot: "Құпиясөзді ұмыттыңыз ба?",
        nav_feed: "Таспа",
        nav_live: "Тікелей",
        nav_spaces: "Бөлмелер",
        nav_groups: "Топтар",
        nav_channels: "Арналар",
        nav_clubs: "Клубтар",
        nav_messages: "Хабарламалар",
        nav_logout: "Шығу",
        tab_all: "Барлығы",
        tab_for_you: "Сіз үшін",
        tab_following: "Жазылымдар",
        tab_bookmarks: "Сақталғандар",
        tab_drafts: "Жобалар",
        btn_publish: "Бөлісу",
        btn_load_more: "Тағы жүктеу",
        search_placeholder: "Іздеу (@user, #тег, жазба)...",
        post_placeholder: "Не жаңалық бар? (#тег және @атау)",
        discover_title: "Трендтер мен ұсыныстар",
        stories_add: "Оқиға",
        groups_title: "Топтар мен Арналар",
        chat_select: "Чатты таңдаңыз",
        btn_send: "Жіберу",
    },
    ky: {
        brand_subtitle: "Досторуңуз менен ойлор жана көз ирмемдерди бөлүшүңүз",
        tab_login: "Кирүү",
        tab_register: "Катталуу",
        btn_login: "Кирүү",
        btn_register: "Катталуу",
        btn_forgot: "Сырсөздү унуттуңузбу?",
        nav_feed: "Лента",
        nav_live: "Түз эфир",
        nav_spaces: "Бөлмөлөр",
        nav_groups: "Топтор",
        nav_channels: "Каналдар",
        nav_clubs: "Клубдар",
        nav_messages: "Каттар",
        nav_logout: "Чыгуу",
        tab_all: "Баары",
        tab_for_you: "Сиз үчүн",
        tab_following: "Жазылуулар",
        tab_bookmarks: "Сакталгандар",
        tab_drafts: "Сомдомо",
        btn_publish: "Бөлүшүү",
        btn_load_more: "Дагы жүктөө",
        search_placeholder: "Издөө (@user, #тег, пост)...",
        post_placeholder: "Кандай жаңылык бар? (#тег жана @белгилөө)",
        discover_title: "Тренддер жана сунуштар",
        stories_add: "Окуя",
        groups_title: "Топтор жана Каналдар",
        chat_select: "Маек тандаңыз",
        btn_send: "Жөнөтүү",
    },
    tg: {
        brand_subtitle: "Фикру лаҳзаҳоро бо дӯстон мубодила кунед",
        tab_login: "Вуруд",
        tab_register: "Бақайдгирӣ",
        btn_login: "Ворид шудан",
        btn_register: "Сабти ном",
        btn_forgot: "Рамзро фаромӯш кардед?",
        nav_feed: "Навор",
        nav_live: "Пахши зинда",
        nav_spaces: "Ҳуҷраҳо",
        nav_groups: "Гурӯҳҳо",
        nav_channels: "Каналҳо",
        nav_clubs: "Клубҳо",
        nav_messages: "Паёмҳо",
        nav_logout: "Баромад",
        tab_all: "Ҳама",
        tab_for_you: "Барои шумо",
        tab_following: "Обунаҳо",
        tab_bookmarks: "Захирашуда",
        tab_drafts: "Сиёҳнавис",
        btn_publish: "Нашр кардан",
        btn_load_more: "Бештар бор кунед",
        search_placeholder: "Ҷустуҷӯ (@user, #тег, пост)...",
        post_placeholder: "Чӣ хабари нав ҳаст? (#тег ва @mention)",
        discover_title: "Трендҳо ва тавсияҳо",
        stories_add: "Стори",
        groups_title: "Гурӯҳҳо ва Каналҳо",
        chat_select: "Суҳбатро интихоб кунед",
        btn_send: "Фиристодан",
    },
    az: {
        brand_subtitle: "Dostlarınızla fikirləri və anları paylaşın",
        tab_login: "Giriş",
        tab_register: "Qeydiyyat",
        btn_login: "Daxil ol",
        btn_register: "Qeydiyyatdan keç",
        btn_forgot: "Şifrəni unutmusunuz?",
        nav_feed: "Lent",
        nav_live: "Canlı",
        nav_spaces: "Otaqlar",
        nav_groups: "Qruplar",
        nav_channels: "Kanallar",
        nav_clubs: "Klublar",
        nav_messages: "Mesajlar",
        nav_logout: "Çıxış",
        tab_all: "Hamısı",
        tab_for_you: "Sizin üçün",
        tab_following: "Abunələr",
        tab_bookmarks: "Saxlanılanlar",
        tab_drafts: "Qaralamalar",
        btn_publish: "Paylaş",
        btn_load_more: "Daha çox yüklə",
        search_placeholder: "Axtarış (@user, #teq, post)...",
        post_placeholder: "Nələr baş verir? (#heşteq və @mention)",
        discover_title: "Trendlər və Tövsiyələr",
        stories_add: "Hekayə",
        groups_title: "Qruplar və Kanallar",
        chat_select: "Söhbət seçin",
        btn_send: "Göndər",
    },
    de: {
        brand_subtitle: "Teile Gedanken und Momente mit Freunden",
        tab_login: "Anmelden",
        tab_register: "Registrieren",
        btn_login: "Einloggen",
        btn_register: "Konto erstellen",
        btn_forgot: "Passwort vergessen?",
        nav_feed: "Feed",
        nav_live: "Live",
        nav_spaces: "Räume",
        nav_groups: "Gruppen",
        nav_channels: "Kanäle",
        nav_clubs: "Clubs",
        nav_messages: "Nachrichten",
        nav_logout: "Abmelden",
        tab_all: "Alle",
        tab_for_you: "Für dich",
        tab_following: "Folge ich",
        tab_bookmarks: "Gespeichert",
        tab_drafts: "Entwürfe",
        btn_publish: "Teilen",
        btn_load_more: "Mehr laden",
        search_placeholder: "Suche (@user, #tag, Beitrag)...",
        post_placeholder: "Was beschäftigt dich? (#hashtag & @mention)",
        discover_title: "Trends & Empfehlungen",
        stories_add: "Story",
        groups_title: "Gruppen & Kanäle",
        chat_select: "Chat auswählen",
        btn_send: "Senden",
    },
    fr: {
        brand_subtitle: "Partagez vos pensées et moments avec vos amis",
        tab_login: "Connexion",
        tab_register: "Inscription",
        btn_login: "Se connecter",
        btn_register: "Créer un compte",
        btn_forgot: "Mot de passe oublié ?",
        nav_feed: "Fil",
        nav_live: "Direct",
        nav_spaces: "Salons",
        nav_groups: "Groupes",
        nav_channels: "Chaînes",
        nav_clubs: "Clubs",
        nav_messages: "Messages",
        nav_logout: "Déconnexion",
        tab_all: "Tout",
        tab_for_you: "Pour vous",
        tab_following: "Abonnements",
        tab_bookmarks: "Enregistrés",
        tab_drafts: "Brouillons",
        btn_publish: "Publier",
        btn_load_more: "Charger plus",
        search_placeholder: "Rechercher (@user, #tag, post)...",
        post_placeholder: "Quoi de neuf ? (#hashtag & @mention)",
        discover_title: "Tendances et suggestions",
        stories_add: "Story",
        groups_title: "Groupes & Chaînes",
        chat_select: "Choisir une discussion",
        btn_send: "Envoyer",
    },
    es: {
        brand_subtitle: "Comparte ideas y momentos con amigos",
        tab_login: "Iniciar sesión",
        tab_register: "Registrarse",
        btn_login: "Entrar",
        btn_register: "Crear cuenta",
        btn_forgot: "¿Olvidaste tu contraseña?",
        nav_feed: "Inicio",
        nav_live: "En vivo",
        nav_spaces: "Salas",
        nav_groups: "Grupos",
        nav_channels: "Canales",
        nav_clubs: "Clubes",
        nav_messages: "Mensajes",
        nav_logout: "Salir",
        tab_all: "Todo",
        tab_for_you: "Para ti",
        tab_following: "Siguiendo",
        tab_bookmarks: "Guardados",
        tab_drafts: "Borradores",
        btn_publish: "Publicar",
        btn_load_more: "Cargar más",
        search_placeholder: "Buscar (@user, #tag, publicación)...",
        post_placeholder: "¿Qué estás pensando? (#hashtag y @mención)",
        discover_title: "Tendencias y sugerencias",
        stories_add: "Historia",
        groups_title: "Grupos y Canales",
        chat_select: "Selecciona un chat",
        btn_send: "Enviar",
    },
    ar: {
        brand_subtitle: "شارك أفكارك ولحظاتك مع الأصدقاء",
        tab_login: "تسجيل الدخول",
        tab_register: "حساب جديد",
        btn_login: "دخول",
        btn_register: "إنشاء حساب",
        btn_forgot: "هل نسيت كلمة المرور؟",
        nav_feed: "الرئيسية",
        nav_live: "بث مباشر",
        nav_spaces: "الغرف",
        nav_groups: "المجموعات",
        nav_channels: "القنوات",
        nav_clubs: "النوادي",
        nav_messages: "الرسائل",
        nav_logout: "خروج",
        tab_all: "الكل",
        tab_for_you: "لك",
        tab_following: "المتابَعون",
        tab_bookmarks: "المحفوظات",
        tab_drafts: "المسودات",
        btn_publish: "نشر",
        btn_load_more: "تحميل المزيد",
        search_placeholder: "بحث (@user، #وسم، منشور)...",
        post_placeholder: "بماذا تفكر؟ (#وسم و @إشارة)",
        discover_title: "الرائج والمقترحات",
        stories_add: "قصة",
        groups_title: "المجموعات والقنوات",
        chat_select: "اختر محادثة",
        btn_send: "إرسال",
    },
    ko: {
        brand_subtitle: "친구들과 생각과 순간을 공유하세요",
        tab_login: "로그인",
        tab_register: "회원가입",
        btn_login: "로그인",
        btn_register: "계정 만들기",
        btn_forgot: "비밀번호를 잊으셨나요?",
        nav_feed: "피드",
        nav_live: "라이브",
        nav_spaces: "스페이스",
        nav_groups: "그룹",
        nav_channels: "채널",
        nav_clubs: "클럽",
        nav_messages: "메시지",
        nav_logout: "로그아웃",
        tab_all: "전체",
        tab_for_you: "추천",
        tab_following: "팔로잉",
        tab_bookmarks: "저장됨",
        tab_drafts: "임시저장",
        btn_publish: "게시하기",
        btn_load_more: "더 보기",
        search_placeholder: "검색 (@user, #해시태그, 게시물)...",
        post_placeholder: "무슨 생각을 하고 계신가요? (#해시태그 및 @멘션)",
        discover_title: "트렌드 및 추천",
        stories_add: "스토리",
        groups_title: "그룹 및 채널",
        chat_select: "대화를 선택하세요",
        btn_send: "보내기",
    },
};

function getCurrentLang() {
    const saved = localStorage.getItem(LANG_KEY);
    return I18N[saved] ? saved : 'uz';
}

function getLangMeta(code) {
    return LANG_CATALOG.find((item) => item.code === code) || LANG_CATALOG[0];
}

function t(key) {
    const lang = getCurrentLang();
    return (I18N[lang] && I18N[lang][key]) || I18N.uz[key] || key;
}

function applyTranslations() {
    const lang = getCurrentLang();
    if (document.documentElement) {
        document.documentElement.lang = lang;
    }
    document.querySelectorAll('[data-i18n]').forEach((el) => {
        const k = el.getAttribute('data-i18n');
        if (k) el.textContent = t(k);
    });
    document.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
        const k = el.getAttribute('data-i18n-placeholder');
        if (k) el.setAttribute('placeholder', t(k));
    });
}

function populateLanguageSelect(select) {
    if (!select) return;
    select.textContent = '';
    LANG_CATALOG.forEach((item) => {
        const opt = document.createElement('option');
        opt.value = item.code;
        opt.textContent = `${item.flag} ${item.label}`;
        select.appendChild(opt);
    });
}

function svgEl(tag, attrs = {}) {
    const el = document.createElementNS('http://www.w3.org/2000/svg', tag);
    Object.entries(attrs).forEach(([k, v]) => el.setAttribute(k, String(v)));
    return el;
}

function createFlagSvg(code) {
    const svg = svgEl('svg', {
        viewBox: '0 0 24 16',
        class: 'lang-flag-svg',
        'aria-hidden': 'true',
    });

    const addRect = (x, y, w, h, fill) => svg.appendChild(svgEl('rect', { x, y, width: w, height: h, fill }));

    switch (code) {
        case 'uz':
            addRect(0, 0, 24, 5.2, '#0099B5');
            addRect(0, 5.2, 24, 0.7, '#CE1126');
            addRect(0, 5.9, 24, 4.2, '#FFFFFF');
            addRect(0, 10.1, 24, 0.7, '#CE1126');
            addRect(0, 10.8, 24, 5.2, '#1EB53A');
            svg.appendChild(svgEl('circle', { cx: 4.2, cy: 2.6, r: 1.6, fill: '#FFFFFF' }));
            svg.appendChild(svgEl('circle', { cx: 4.8, cy: 2.6, r: 1.3, fill: '#0099B5' }));
            svg.appendChild(svgEl('circle', { cx: 7.5, cy: 2.0, r: 0.5, fill: '#FFFFFF' }));
            svg.appendChild(svgEl('circle', { cx: 9.2, cy: 2.6, r: 0.5, fill: '#FFFFFF' }));
            svg.appendChild(svgEl('circle', { cx: 7.5, cy: 3.3, r: 0.5, fill: '#FFFFFF' }));
            break;
        case 'ru':
            addRect(0, 0, 24, 5.34, '#FFFFFF');
            addRect(0, 5.34, 24, 5.33, '#0039A6');
            addRect(0, 10.67, 24, 5.33, '#D52B1E');
            break;
        case 'en':
            addRect(0, 0, 24, 16, '#012169');
            svg.appendChild(svgEl('path', { d: 'M0,0 L24,16 M24,0 L0,16', stroke: '#FFFFFF', 'stroke-width': 3 }));
            svg.appendChild(svgEl('path', { d: 'M0,0 L24,16 M24,0 L0,16', stroke: '#C8102E', 'stroke-width': 1.4 }));
            addRect(9.5, 0, 5, 16, '#FFFFFF');
            addRect(0, 5.5, 24, 5, '#FFFFFF');
            addRect(10.5, 0, 3, 16, '#C8102E');
            addRect(0, 6.5, 24, 3, '#C8102E');
            break;
        case 'tr':
            addRect(0, 0, 24, 16, '#E30A17');
            svg.appendChild(svgEl('circle', { cx: 9.5, cy: 8, r: 4, fill: '#FFFFFF' }));
            svg.appendChild(svgEl('circle', { cx: 10.7, cy: 8, r: 3.2, fill: '#E30A17' }));
            svg.appendChild(svgEl('polygon', { points: '14.5,6.2 15.1,7.5 16.5,7.5 15.4,8.4 15.8,9.8 14.5,8.9 13.2,9.8 13.6,8.4 12.5,7.5 13.9,7.5', fill: '#FFFFFF' }));
            break;
        case 'kk':
            addRect(0, 0, 24, 16, '#00AFCA');
            addRect(1.5, 1.5, 1.6, 13, '#FEC50C');
            svg.appendChild(svgEl('circle', { cx: 12.8, cy: 7.4, r: 3.3, fill: '#FEC50C' }));
            svg.appendChild(svgEl('path', { d: 'M8.5,12.2 Q12.8,10.2 17.1,12.2', stroke: '#FEC50C', 'stroke-width': 1.3, fill: 'none' }));
            break;
        case 'ky':
            addRect(0, 0, 24, 16, '#E8112D');
            svg.appendChild(svgEl('circle', { cx: 12, cy: 8, r: 4.1, fill: '#FFEF00' }));
            svg.appendChild(svgEl('circle', { cx: 12, cy: 8, r: 2.3, fill: '#E8112D' }));
            svg.appendChild(svgEl('path', { d: 'M10.2,6.8 Q12,9.2 13.8,6.8 M10.2,9.2 Q12,6.8 13.8,9.2', stroke: '#FFEF00', 'stroke-width': 0.8, fill: 'none' }));
            break;
        case 'tg':
            addRect(0, 0, 24, 4.8, '#CC0000');
            addRect(0, 4.8, 24, 6.4, '#FFFFFF');
            addRect(0, 11.2, 24, 4.8, '#006600');
            svg.appendChild(svgEl('path', { d: 'M9.5,9.5 L12,6.7 L14.5,9.5 Z', fill: '#F8C300' }));
            break;
        case 'az':
            addRect(0, 0, 24, 5.33, '#00B5E2');
            addRect(0, 5.33, 24, 5.34, '#EF3340');
            addRect(0, 10.67, 24, 5.33, '#509E2F');
            svg.appendChild(svgEl('circle', { cx: 11.4, cy: 8, r: 2.2, fill: '#FFFFFF' }));
            svg.appendChild(svgEl('circle', { cx: 12.1, cy: 8, r: 1.7, fill: '#EF3340' }));
            svg.appendChild(svgEl('circle', { cx: 14.2, cy: 8, r: 0.9, fill: '#FFFFFF' }));
            break;
        case 'de':
            addRect(0, 0, 24, 5.33, '#111827');
            addRect(0, 5.33, 24, 5.34, '#DD0000');
            addRect(0, 10.67, 24, 5.33, '#FFCE00');
            break;
        case 'fr':
            addRect(0, 0, 8, 16, '#0055A4');
            addRect(8, 0, 8, 16, '#FFFFFF');
            addRect(16, 0, 8, 16, '#EF4135');
            break;
        case 'es':
            addRect(0, 0, 24, 4, '#AA151B');
            addRect(0, 4, 24, 8, '#F1BF00');
            addRect(0, 12, 24, 4, '#AA151B');
            addRect(5.2, 6, 2.4, 4, '#AA151B');
            break;
        case 'ar':
            addRect(0, 0, 24, 16, '#006C35');
            addRect(6, 5.5, 12, 1.8, '#FFFFFF');
            addRect(8, 9.8, 8, 1.1, '#FFFFFF');
            break;
        case 'ko':
            addRect(0, 0, 24, 16, '#FFFFFF');
            svg.appendChild(svgEl('circle', { cx: 12, cy: 8, r: 4.1, fill: '#CD2E3A' }));
            svg.appendChild(svgEl('path', { d: 'M7.9,8 A4.1,4.1 0 0,0 16.1,8 Z', fill: '#0047A0' }));
            svg.appendChild(svgEl('path', { d: 'M3.5,3 L6.2,5.3 M17.8,10.7 L20.5,13 M17.8,5.3 L20.5,3 M3.5,13 L6.2,10.7', stroke: '#111827', 'stroke-width': 1.4 }));
            break;
        default:
            addRect(0, 0, 24, 16, '#2563EB');
            break;
    }

    svg.appendChild(svgEl('rect', {
        x: 0.35,
        y: 0.35,
        width: 23.3,
        height: 15.3,
        rx: 2.2,
        fill: 'none',
        stroke: 'rgba(15, 23, 42, 0.16)',
        'stroke-width': 0.7,
    }));

    return svg;
}

function createCheckSvg() {
    const svg = svgEl('svg', { viewBox: '0 0 24 24', class: 'lang-check-svg', 'aria-hidden': 'true' });
    svg.appendChild(svgEl('polyline', { points: '20 6 9 17 4 12' }));
    return svg;
}

function createChevronSvg() {
    const svg = svgEl('svg', { viewBox: '0 0 24 24', class: 'lang-chevron-svg', 'aria-hidden': 'true' });
    svg.appendChild(svgEl('polyline', { points: '6 9 12 15 18 9' }));
    return svg;
}

function initLanguageSelector() {
    const select = document.getElementById('langSelect');
    if (select) {
        populateLanguageSelect(select);
        const current = getCurrentLang();
        select.value = current;

        let wrap = document.getElementById('langPickerWrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'langPickerWrap';
            wrap.className = 'lang-picker-wrap';
            select.insertAdjacentElement('afterend', wrap);
        }
        select.classList.add('hidden');
        wrap.textContent = '';

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.id = 'langPickerBtn';
        trigger.className = 'lang-picker-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.title = 'Tilni tanlash / Language';

        const panel = document.createElement('div');
        panel.id = 'langPickerPanel';
        panel.className = 'card dropdown-panel lang-picker-panel hidden';
        panel.setAttribute('role', 'listbox');

        const renderTrigger = (code) => {
            const meta = getLangMeta(code);
            const lbl = document.createElement('span');
            lbl.className = 'lang-picker-label';
            lbl.textContent = meta.label;
            trigger.replaceChildren(createFlagSvg(meta.code), lbl, createChevronSvg());
        };

        const syncSelectedUI = (code) => {
            renderTrigger(code);
            panel.querySelectorAll('.lang-picker-item').forEach((btn) => {
                btn.classList.toggle('active', btn.dataset.lang === code);
            });
        };

        const closePicker = () => {
            panel.classList.add('hidden');
            trigger.setAttribute('aria-expanded', 'false');
            wrap.classList.remove('open');
        };

        LANG_CATALOG.forEach((item) => {
            const optBtn = document.createElement('button');
            optBtn.type = 'button';
            optBtn.className = 'lang-picker-item';
            optBtn.dataset.lang = item.code;
            optBtn.setAttribute('role', 'option');

            const nameSpan = document.createElement('span');
            nameSpan.className = 'lang-picker-name';
            nameSpan.textContent = item.label;

            const isoSpan = document.createElement('span');
            isoSpan.className = 'lang-iso-tag';
            isoSpan.textContent = item.code.toUpperCase();

            optBtn.append(createFlagSvg(item.code), nameSpan, isoSpan, createCheckSvg());
            optBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (I18N[item.code]) {
                    select.value = item.code;
                    localStorage.setItem(LANG_KEY, item.code);
                    applyTranslations();
                    syncSelectedUI(item.code);
                    closePicker();
                    if (typeof showToast === 'function') {
                        showToast(`${item.flag} ${item.label}`);
                    }
                }
            });
            panel.appendChild(optBtn);
        });

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            const willOpen = panel.classList.contains('hidden');
            panel.classList.toggle('hidden', !willOpen);
            trigger.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            wrap.classList.toggle('open', willOpen);
        });

        if (!select.dataset.bound) {
            select.dataset.bound = '1';
            select.addEventListener('change', () => {
                const val = select.value;
                if (I18N[val]) {
                    localStorage.setItem(LANG_KEY, val);
                    applyTranslations();
                    syncSelectedUI(val);
                }
            });
        }

        if (!document.body.dataset.langPickerGlobalBound) {
            document.body.dataset.langPickerGlobalBound = '1';
            document.addEventListener('click', (e) => {
                const w = document.getElementById('langPickerWrap');
                const p = document.getElementById('langPickerPanel');
                const b = document.getElementById('langPickerBtn');
                if (w && p && !w.contains(e.target)) {
                    p.classList.add('hidden');
                    w.classList.remove('open');
                    if (b) b.setAttribute('aria-expanded', 'false');
                }
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') {
                    const p = document.getElementById('langPickerPanel');
                    const w = document.getElementById('langPickerWrap');
                    const b = document.getElementById('langPickerBtn');
                    if (p) p.classList.add('hidden');
                    if (w) w.classList.remove('open');
                    if (b) b.setAttribute('aria-expanded', 'false');
                }
            });
        }

        syncSelectedUI(current);
        wrap.append(trigger, panel);
    }
    applyTranslations();
}
