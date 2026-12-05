/* ---------- ORTAQ DATA QATI ----------
   Sayt (index.html) və Admin Panel (admin.html) eyni localStorage
   açarlarını oxuyub yazır ki, admin paneldəki dəyişikliklər saytda
   dərhal görünsün. Bu, YALNIZ bu brauzer üçün etibarlıdır (demo) —
   real layihədə bu funksiyalar backend API çağırışları ilə
   əvəzlənməlidir (məs. fetch("/api/seminars") və s.), strukturu isə
   olduğu kimi saxlana bilər. */

const STORAGE_KEYS = {
  about: "site_about",
  seminars: "site_seminars",
  blog: "site_blog",
  portfolio: "site_portfolio",
  categories: "site_categories",
  users: "site_users"
};

const DEFAULT_ABOUT = {
  photo: "assets/photo.svg",
  paragraphs: [
    "Salam! Mən Kamal Abdulla — dizayn, texnologiya və ictimai çıxışlar üzərində işləyirəm. Bu sayt mənim işlərimi, seminarlarımı və yeniliklərimi bir yerdə toplayır.",
    "Missiyam sadədir: mürəkkəb ideyaları başa düşülən və faydalı formaya çevirmək."
  ]
};

const DEFAULT_CATEGORIES = [
  { id: "cover-up", label: "Cover Up" },
  { id: "fine-art", label: "Fine Art" },
  { id: "realism", label: "Realism" },
  { id: "color-realism", label: "Color Realism" }
];

const DEFAULT_SEMINARS = [
  {
    id: "say-growth",
    title: "Say Growth",
    price: "$49",
    cover: "assets/seminar-1.svg",
    description: "Brendin auditoriya ilə əlaqəsini gücləndirmək, bazar payını artırmaq və davamlı böyümə strategiyaları qurmaq üçün praktiki alətlər təqdim olunur.",
    trailerVideo: "",
    fullVideo: ""
  },
  {
    id: "digital-mindset",
    title: "Digital Mindset",
    price: "$39",
    cover: "assets/seminar-2.svg",
    description: "Rəqəmsal dövrdə düşüncə tərzini formalaşdırmaq, yeni texnologiyalara uyğunlaşmaq və innovativ həllər tapmaq bacarıqları üzərində işlənilir.",
    trailerVideo: "",
    fullVideo: ""
  },
  {
    id: "public-speaking-lab",
    title: "Public Speaking Lab",
    price: "$59",
    cover: "assets/seminar-3.svg",
    description: "Səhnə qorxusunu aradan qaldırmaq, inamlı və aydın nitq qurmaq, auditoriyanı cəlb edən çıxış texnikalarını mənimsəmək üçün praktiki məşğələ.",
    trailerVideo: "",
    fullVideo: ""
  }
];

const DEFAULT_BLOG = [
  {
    id: "post-1",
    date: "12 Yan 2026",
    title: "Yeni seminar seriyası elan olundu",
    paragraphs: [
      "2026-cı il üçün yeni seminar seriyasını elan etməkdən məmnunuq. Bu seriya böyümə strategiyaları, rəqəmsal düşüncə tərzi və natiqlik bacarıqları üzərində qurulub.",
      "Hər seminar praktiki məşğələlərlə müşayiət olunur və iştirakçılara real nümunələr üzərində işləmək imkanı verir.",
      "Qeydiyyat və qiymətlər Seminar bölməsində yerləşdirilib. Yerlərin sayı məhdud olduğu üçün əvvəlcədən qeydiyyatdan keçməyiniz tövsiyə olunur."
    ]
  },
  {
    id: "post-2",
    date: "03 Noy 2025",
    title: "Portfolio yeni layihələrlə yeniləndi",
    paragraphs: [
      "Son aylarda tamamlanan layihələr Portfolio bölməsinə əlavə olundu. Hər layihə fərqli sənaye və format üzərində işlənilib.",
      "Məqsəd sadəcə vizual nümunə göstərmək deyil, hər layihənin arxasındakı fikri və prosesi də əks etdirməkdir.",
      "Yeni layihələr barədə ətraflı məlumatı Portfolio bölməsindən əldə edə bilərsiniz."
    ]
  },
  {
    id: "post-3",
    date: "21 Sen 2025",
    title: "Digital Mindset seminarının nəticələri",
    paragraphs: [
      "Digital Mindset seminarı iştirakçıların rəqəmsal düşüncə tərzini formalaşdırmasına kömək etmək məqsədilə keçirildi.",
      "İştirakçıların əksəriyyəti seminardan sonra öz işlərində texnologiyaya daha strateji yanaşdıqlarını qeyd etdi.",
      "Növbəti Digital Mindset seminarının tarixi tezliklə elan olunacaq."
    ]
  }
];

const DEFAULT_PORTFOLIO = [
  { id: "port-1", category: "cover-up", img: "assets/portfolio-1.svg", title: "Layihə 01" },
  { id: "port-2", category: "fine-art", img: "assets/portfolio-2.svg", title: "Layihə 02" },
  { id: "port-3", category: "realism", img: "assets/portfolio-3.svg", title: "Layihə 03" },
  { id: "port-4", category: "color-realism", img: "assets/portfolio-4.svg", title: "Layihə 04" },
  { id: "port-5", category: "fine-art", img: "assets/portfolio-5.svg", title: "Layihə 05" },
  { id: "port-6", category: "realism", img: "assets/portfolio-6.svg", title: "Layihə 06" }
];

const DEFAULT_USERS = [];

/* localStorage bəzi kontekstlərdə (private browsing, sandboxed iframe,
   data: URL və s.) tamamilə bağlı ola bilər. Belə olduqda yaddaşdaxili
   (in-memory) ehtiyat anbara keçirik ki, sayt sınmasın — sadəcə
   dəyişikliklər səhifə yenilənəndə itir. */
const memoryStore = {};
let storageAvailable = true;
try {
  const testKey = "__storage_test__";
  localStorage.setItem(testKey, "1");
  localStorage.removeItem(testKey);
} catch (e) {
  storageAvailable = false;
}

/* Bir açar üçün son yazma localStorage kvotasını aşıb yaddaşa (memoryStore)
   düşübsə, o açarı "degraded" (yalnız yaddaşda) kimi işarələyirik — əks
   halda sonrakı oxumalar localStorage-dakı KÖHNƏ dəyəri qaytarardı və
   admin panelində "saxlanıb" görünən son dəyişiklik səhifə yenilənməmiş
   belə itmiş kimi göstərilə bilərdi. */
const degradedKeys = new Set();

function loadData(key, defaults) {
  if (!storageAvailable || degradedKeys.has(key)) {
    if (!(key in memoryStore)) memoryStore[key] = JSON.parse(JSON.stringify(defaults));
    return memoryStore[key];
  }
  try {
    const raw = localStorage.getItem(key);
    if (!raw) {
      localStorage.setItem(key, JSON.stringify(defaults));
      return JSON.parse(JSON.stringify(defaults));
    }
    return JSON.parse(raw);
  } catch (e) {
    degradedKeys.add(key);
    if (!(key in memoryStore)) memoryStore[key] = JSON.parse(JSON.stringify(defaults));
    return memoryStore[key];
  }
}

/* true qaytarır = localStorage-a həqiqətən (daimi) yazıldı.
   false qaytarır = yalnız bu səhifə açıq qaldığı müddətdə yaddaşdadır,
   səhifə yenilənəndə İTƏCƏK (adətən video/şəkil çox böyük olduğu üçün
   kvota aşılanda baş verir). Çağıran tərəf bunu istifadəçiyə bildirməlidir. */
function saveData(key, data) {
  if (storageAvailable) {
    try {
      localStorage.setItem(key, JSON.stringify(data));
      degradedKeys.delete(key);
      return true;
    } catch (e) {
      /* kvota aşıldı və ya başqa xəta — aşağıda yaddaşa yazılır */
    }
  }
  degradedKeys.add(key);
  memoryStore[key] = data;
  return false;
}

function getFlag(key) {
  if (!storageAvailable) return memoryStore[key] || null;
  try {
    return localStorage.getItem(key);
  } catch (e) {
    return memoryStore[key] || null;
  }
}

function setFlag(key, value) {
  if (storageAvailable) {
    try {
      localStorage.setItem(key, value);
      return;
    } catch (e) {
      /* aşağıya davam et, yaddaşa yaz */
    }
  }
  memoryStore[key] = value;
}

function getAbout() { return loadData(STORAGE_KEYS.about, DEFAULT_ABOUT); }
function setAbout(data) { return saveData(STORAGE_KEYS.about, data); }

function getCategories() { return loadData(STORAGE_KEYS.categories, DEFAULT_CATEGORIES); }
function setCategories(data) { return saveData(STORAGE_KEYS.categories, data); }

function getSeminars() { return loadData(STORAGE_KEYS.seminars, DEFAULT_SEMINARS); }
function setSeminars(data) { return saveData(STORAGE_KEYS.seminars, data); }

function getBlogPosts() { return loadData(STORAGE_KEYS.blog, DEFAULT_BLOG); }
function setBlogPosts(data) { return saveData(STORAGE_KEYS.blog, data); }

function getPortfolio() { return loadData(STORAGE_KEYS.portfolio, DEFAULT_PORTFOLIO); }
function setPortfolio(data) { return saveData(STORAGE_KEYS.portfolio, data); }

function getUsers() { return loadData(STORAGE_KEYS.users, DEFAULT_USERS); }
function setUsers(data) { return saveData(STORAGE_KEYS.users, data); }

function makeId(prefix) {
  return prefix + "-" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
}

/* HTML-ə düz yazılan bütün istifadəçi/admin mətnləri bununla keçirilməlidir
   ki, kimsə başlıq/açıqlama sahəsinə "<script>" kimi məzmun yazanda
   saytda işə düşməsin (stored XSS-in qarşısını alır). */
function escapeHtml(str) {
  if (str === undefined || str === null) return "";
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

/* ---------- ƏLAQƏ (sayt və admin panel üçün ortaq) ----------
   Əlaqə kartları və xəritə serverdə saxlanılır (api/contact.php).
   Hər növün ikonu, adı və linki buradan qurulur — admin yalnız növü
   və dəyəri (email, nömrə, istifadəçi adı, ünvan) yazır. */
const CONTACT_ICONS = {
  email: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
  phone: '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
  whatsapp: '<path d="M4 20l1.4-4A8 8 0 1 1 9 19.5z"/><path d="M8.5 9.5c0 3.5 3 6.5 6.5 6.5.6 0 1-.4 1-1v-1.2c0-.4-.3-.7-.7-.8l-1.7-.4c-.3-.1-.6 0-.8.2l-.5.6c-1.2-.6-2.2-1.6-2.8-2.8l.6-.5c.2-.2.3-.5.2-.8L10 7.2c-.1-.4-.4-.7-.8-.7H8c-.6 0-1 .4-1 1 .1.1.1.1 1.5 2z"/>',
  instagram: '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/>',
  telegram: '<path d="M21 4L3 11l6 2 2 6 3-4 5 4z"/><path d="M9 13l12-9"/>',
  facebook: '<path d="M15 3h-2a4 4 0 0 0-4 4v3H7v4h2v7h4v-7h3l1-4h-4V7a1 1 0 0 1 1-1h2z"/>',
  tiktok: '<path d="M14 3v11a4 4 0 1 1-4-4"/><path d="M14 3c0 3 2 5 5 5"/>',
  youtube: '<rect x="2" y="5" width="20" height="14" rx="4"/><path d="M10 9l5 3-5 3z"/>',
  website: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
  location: '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>'
};

const CONTACT_TYPES = [
  { id: "email", name: "Email", i18n: "contact.email", placeholder: "info@kamalabdulla.com" },
  { id: "phone", name: "Telefon", i18n: "contact.phone", placeholder: "+994 50 123 45 67" },
  { id: "whatsapp", name: "WhatsApp", placeholder: "+994 50 123 45 67" },
  { id: "instagram", name: "Instagram", placeholder: "@kamalabdulla" },
  { id: "telegram", name: "Telegram", placeholder: "@kamalabdulla" },
  { id: "facebook", name: "Facebook", placeholder: "kamalabdulla və ya link" },
  { id: "tiktok", name: "TikTok", placeholder: "@kamalabdulla" },
  { id: "youtube", name: "YouTube", placeholder: "@kamalabdulla və ya link" },
  { id: "website", name: "Vebsayt", i18n: "contact.website", placeholder: "https://..." },
  { id: "location", name: "Məkan", i18n: "contact.location", placeholder: "Bakı, Azərbaycan" }
];

const DEFAULT_CONTACT = {
  contacts: [
    { id: "c-email", type: "email", value: "info@kamalabdulla.com", label: "" },
    { id: "c-instagram", type: "instagram", value: "@kamalabdulla", label: "" },
    { id: "c-whatsapp", type: "whatsapp", value: "+994 50 123 45 67", label: "" },
    { id: "c-location", type: "location", value: "Bakı, Azərbaycan", label: "" }
  ],
  map: { query: "Baku, Azerbaijan", show: true }
};

function contactType(id) {
  return CONTACT_TYPES.find(t => t.id === id) || CONTACT_TYPES[0];
}

function contactIconSvg(type) {
  return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' +
    (CONTACT_ICONS[type] || CONTACT_ICONS.website) + "</svg>";
}

/* Yalnız http(s) linki qəbul edir — "javascript:" və s. heç vaxt link olmur */
function safeHttpUrl(value) {
  try {
    const url = new URL(/^https?:\/\//i.test(value) ? value : "https://" + value);
    return /^https?:$/.test(url.protocol) ? url.href : "";
  } catch (e) {
    return "";
  }
}

function contactHref(type, raw) {
  const value = String(raw || "").trim();
  const handle = value.replace(/^@/, "");
  const digits = value.replace(/[^\d]/g, "");
  const isUrl = /^https?:\/\//i.test(value);
  switch (type) {
    case "email": return "mailto:" + value;
    case "phone": return "tel:+" + digits;
    case "whatsapp": return "https://wa.me/" + digits;
    case "instagram": return isUrl ? safeHttpUrl(value) : "https://instagram.com/" + encodeURIComponent(handle);
    case "telegram": return isUrl ? safeHttpUrl(value) : "https://t.me/" + encodeURIComponent(handle);
    case "facebook": return isUrl ? safeHttpUrl(value) : "https://facebook.com/" + encodeURIComponent(handle);
    case "tiktok": return isUrl ? safeHttpUrl(value) : "https://www.tiktok.com/@" + encodeURIComponent(handle);
    case "youtube": return isUrl ? safeHttpUrl(value) : "https://www.youtube.com/@" + encodeURIComponent(handle);
    case "website": return safeHttpUrl(value);
    case "location": return "https://maps.google.com/?q=" + encodeURIComponent(value);
  }
  return "";
}

/* Xəritə üçün: ünvan, "40.40, 49.86" kimi koordinat, Google Maps linki və ya
   Google-un "Xəritəni yerləşdir" (iframe) kodu — hamısı embed linkinə çevrilir.
   Qısa paylaşım linkləri (maps.app.goo.gl) əvvəlcə serverdə açılır. */
const SHORT_MAP_LINK_RE = /^https?:\/\/(maps\.app\.goo\.gl|goo\.gl\/maps|g\.co\/kgs)\//i;

function extractMapInput(query) {
  const text = String(query || "").trim();
  const iframe = text.match(/src=["']([^"']+)["']/i);
  if (iframe) return iframe[1].replace(/&amp;/g, "&");
  const url = text.match(/https?:\/\/[^\s"'<>]+/i);
  return url ? url[0] : text;
}

function isShortMapLink(query) {
  return SHORT_MAP_LINK_RE.test(extractMapInput(query));
}

function mapEmbedSrc(query) {
  let q = extractMapInput(query);
  if (!q) return "";
  if (/^https:\/\/www\.google\.com\/maps\/embed\?/i.test(q)) return q;
  if (/^https?:\/\//i.test(q)) {
    if (SHORT_MAP_LINK_RE.test(q)) return "";
    const pin = q.match(/!3d(-?\d+\.\d+)!4d(-?\d+\.\d+)/);
    const at = q.match(/@(-?\d+\.\d+),(-?\d+\.\d+)/);
    let fromParam = "";
    try {
      const url = new URL(q);
      const cid = url.searchParams.get("cid");
      if (cid && /^\d+$/.test(cid)) return "https://maps.google.com/maps?cid=" + cid + "&output=embed";
      fromParam = url.searchParams.get("q") || url.searchParams.get("query") || url.searchParams.get("ll") || url.searchParams.get("destination") || "";
    } catch (e) {}
    const place = q.match(/\/place\/([^/@?]+)/);
    q = pin ? pin[1] + "," + pin[2]
      : fromParam ? fromParam
      : at ? at[1] + "," + at[2]
      : place ? decodeURIComponent(place[1].replace(/\+/g, " ")) : "";
    if (!q) return "";
  }
  return "https://www.google.com/maps?q=" + encodeURIComponent(q) + "&output=embed";
}
