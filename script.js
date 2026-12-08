import { animate, stagger } from "https://cdn.jsdelivr.net/npm/motion@13.2.0/+esm";

/* ---------- MOTION KÖMƏKÇİLƏRİ ----------
   Modallar üçün ortaq açılış/bağlanış keçidi (Motion.dev). "box" — modal
   daxilindəki mərkəzi kart (varsa); ötürülməzsə yalnız arxa fon sönür. */
const EASE_OUT = [0.22, 1, 0.36, 1];

function openModalAnimated(modal, box) {
  modal.classList.add("show");
  animate(modal, { opacity: [0, 1] }, { duration: 0.2 });
  if (box) animate(box, { opacity: [0, 1], scale: [0.95, 1] }, { duration: 0.3, easing: EASE_OUT });
}

function closeModalAnimated(modal, after) {
  animate(modal, { opacity: [1, 0] }, { duration: 0.18, easing: "ease-in" }).finished.then(() => {
    modal.classList.remove("show");
    if (after) after();
  });
}

/* ---------- DİL SEÇİMİ ---------- */
const langBtns = document.querySelectorAll(".lang-btn");

/* Mətnlər assets/i18n.js-dəndir. Statik mətnlər data-i18n atributları ilə,
   dinamik bölmələr isə yenidən çəkilməklə dəyişir. */
function setLang(lang) {
  if (!LANGS.includes(lang)) lang = "az";
  currentLang = lang;
  langBtns.forEach(btn => btn.classList.toggle("active", btn.dataset.lang === lang));
  document.documentElement.lang = lang;
  try { localStorage.setItem("lang", lang); } catch (e) {}
  applyStaticTranslations();
  rerenderForLang();
}

let savedLang = "az";
try { savedLang = localStorage.getItem("lang") || "az"; } catch (e) {}
langBtns.forEach(btn => btn.addEventListener("click", () => setLang(btn.dataset.lang)));

/* ---------- NAV / VIEW SWITCHING ---------- */
const navLinks = document.querySelectorAll(".nav-link");
const bookBtn = document.querySelector(".book-btn");
const views = document.querySelectorAll(".view");
const sidebar = document.getElementById("sidebar");
const burgerBtn = document.getElementById("burgerBtn");
const overlay = document.getElementById("overlay");

function showView(target) {
  views.forEach(view => {
    view.classList.toggle("active", view.dataset.view === target);
  });
  navLinks.forEach(link => {
    link.classList.toggle("active", link.dataset.target === target);
  });
  bookBtn.classList.toggle("active", bookBtn.dataset.target === target);

  const activeView = document.querySelector(`.view[data-view="${target}"]`);
  if (activeView) {
    animate(activeView, { opacity: [0, 1], y: [14, 0] }, { duration: 0.4, easing: EASE_OUT });
  }
}

navLinks.forEach(link => {
  link.addEventListener("click", () => {
    showView(link.dataset.target);
    closeSidebar();
  });
});

bookBtn.addEventListener("click", () => {
  showView(bookBtn.dataset.target);
  closeSidebar();
});

function openSidebar() {
  sidebar.classList.add("show");
  overlay.classList.add("show");
}
function closeSidebar() {
  sidebar.classList.remove("show");
  overlay.classList.remove("show");
}

burgerBtn.addEventListener("click", () => {
  sidebar.classList.contains("show") ? closeSidebar() : openSidebar();
});
overlay.addEventListener("click", closeSidebar);

/* ---------- RENDER: ABOUT ME ---------- */
const aboutPhoto = document.getElementById("aboutPhoto");
const aboutText = document.getElementById("aboutText");

function renderAbout() {
  const about = getAbout();
  aboutPhoto.src = about.photo;
  const paragraphs = tContent("about", null, "paragraphs", about.paragraphs);
  aboutText.innerHTML = paragraphs.map(p => `<p>${escapeHtml(p)}</p>`).join("");
}

/* ---------- RENDER: ƏLAQƏ ----------
   Kartlar və xəritə serverdən gəlir (api/contact.php) — admin paneldən idarə olunur */
const contactGrid = document.getElementById("contactGrid");
const contactMap = document.getElementById("contactMap");
let contactData = null;

function renderContact() {
  if (!contactData) return;
  contactGrid.innerHTML = contactData.contacts.map(c => {
    const type = contactType(c.type);
    const label = c.label || (type.i18n ? t(type.i18n) : type.name);
    const href = contactHref(c.type, c.value);
    const external = /^https?:/.test(href) ? ' target="_blank" rel="noopener"' : "";
    const tag = href ? "a" : "div";
    return `
      <${tag} class="contact-card"${href ? ` href="${escapeHtml(href)}"` : ""}${external}>
        <span class="contact-icon">${contactIconSvg(c.type)}</span>
        <span class="contact-label">${escapeHtml(label)}</span>
        <span class="contact-value">${escapeHtml(c.value)}</span>
      </${tag}>`;
  }).join("");

  const src = contactData.map && contactData.map.show ? mapEmbedSrc(contactData.map.query) : "";
  const iframe = contactMap.querySelector("iframe");
  if (src && iframe.getAttribute("src") !== src) iframe.setAttribute("src", src);
  contactMap.hidden = !src;
}

async function loadContact() {
  try {
    const res = await fetch("api/contact.php", { cache: "no-store" });
    if (!res.ok) throw new Error("contact");
    contactData = await res.json();
  } catch (e) {
    contactData = DEFAULT_CONTACT;
  }
  renderContact();
}

/* ---------- RENDER: PORTFOLIO ---------- */
const portfolioGrid = document.getElementById("portfolioGrid");

/* Portfolio serverdən gəlir (api/portfolio.php) — admin paneldə əlavə olunan
   şəkillər bütün ziyarətçilərə görünür. Server cavab verməsə standart siyahı. */
let portfolioData = { categories: [], items: [] };

async function loadPortfolio() {
  try {
    const res = await fetch("api/portfolio.php", { cache: "no-store" });
    if (!res.ok) throw new Error("portfolio");
    const data = await res.json();
    portfolioData = { categories: data.categories || [], items: data.items || [] };
  } catch (e) {
    portfolioData = { categories: DEFAULT_CATEGORIES, items: DEFAULT_PORTFOLIO };
  }
  renderPortfolioFilters();
  renderPortfolio();
  applyFilter(currentFilter);
}

function renderPortfolio() {
  const items = portfolioData.items;
  portfolioGrid.innerHTML = items.map(item => `
    <button class="portfolio-item" data-id="${escapeHtml(item.id)}" data-category="${escapeHtml(item.category)}" data-img="${escapeHtml(item.img)}" data-title="${escapeHtml(item.title)}">
      <img src="${escapeHtml(item.img)}" alt="${escapeHtml(item.title)}">
    </button>
  `).join("");
  animate(".portfolio-item", { opacity: [0, 1], scale: [0.92, 1] }, { duration: 0.35, delay: stagger(0.035), easing: EASE_OUT });
}

/* ---------- PORTFOLIO FILTERS ---------- */
const portfolioFilters = document.getElementById("portfolioFilters");
let currentFilter = "all";

function renderPortfolioFilters() {
  const categories = portfolioData.categories;
  const buttons = [{ id: "all", label: t("portfolio.all") }].concat(categories);
  portfolioFilters.innerHTML = buttons.map(cat => `
    <button class="filter-btn${cat.id === currentFilter ? " active" : ""}" data-filter="${escapeHtml(cat.id)}">${escapeHtml(cat.label)}</button>
  `).join("");
}

function applyFilter(filter) {
  currentFilter = filter;
  document.querySelectorAll(".portfolio-item").forEach(item => {
    item.hidden = filter !== "all" && item.dataset.category !== filter;
  });
  portfolioFilters.querySelectorAll(".filter-btn").forEach(btn => {
    btn.classList.toggle("active", btn.dataset.filter === filter);
  });
}

portfolioFilters.addEventListener("click", e => {
  const btn = e.target.closest(".filter-btn");
  if (btn) applyFilter(btn.dataset.filter);
});

/* ---------- PORTFOLIO LIGHTBOX ---------- */
const lightbox = document.getElementById("lightbox");
const lightboxImg = document.getElementById("lightboxImg");
const lightboxClose = document.getElementById("lightboxClose");
const lightboxPrev = document.getElementById("lightboxPrev");
const lightboxNext = document.getElementById("lightboxNext");

let currentIndex = 0;

function visiblePortfolioItems() {
  return Array.from(document.querySelectorAll(".portfolio-item")).filter(item => !item.hidden);
}

function renderLightbox() {
  const item = visiblePortfolioItems()[currentIndex];
  lightboxImg.src = item.dataset.img;
  lightboxImg.alt = item.dataset.title || "";
  animate(lightboxImg, { opacity: [0, 1] }, { duration: 0.25, easing: EASE_OUT });
}

function openLightbox(item) {
  currentIndex = visiblePortfolioItems().indexOf(item);
  renderLightbox();
  openModalAnimated(lightbox, lightboxImg);
}

function closeLightbox() {
  closeModalAnimated(lightbox, () => { lightboxImg.src = ""; });
}

function showPrev() {
  const list = visiblePortfolioItems();
  currentIndex = (currentIndex - 1 + list.length) % list.length;
  renderLightbox();
}

function showNext() {
  const list = visiblePortfolioItems();
  currentIndex = (currentIndex + 1) % list.length;
  renderLightbox();
}

portfolioGrid.addEventListener("click", e => {
  const item = e.target.closest(".portfolio-item");
  if (item) openLightbox(item);
});

lightboxClose.addEventListener("click", closeLightbox);
lightboxPrev.addEventListener("click", showPrev);
lightboxNext.addEventListener("click", showNext);
lightbox.addEventListener("click", e => {
  if (e.target === lightbox) closeLightbox();
});
document.addEventListener("keydown", e => {
  if (!lightbox.classList.contains("show")) return;
  if (e.key === "Escape") closeLightbox();
  if (e.key === "ArrowLeft") showPrev();
  if (e.key === "ArrowRight") showNext();
});

/* ---------- RENDER: SEMINARS ---------- */
const seminarGrid = document.getElementById("seminarGrid");

function renderSeminars() {
  const seminars = getSeminars();
  seminarGrid.innerHTML = seminars.map(s => `
    <article class="seminar-card">
      <div class="seminar-cover">
        <img src="${escapeHtml(s.cover)}" alt="${escapeHtml(s.title)}">
        <button class="play-btn" aria-label="${escapeHtml(t("seminar.play"))}" data-seminar-id="${escapeHtml(s.id)}" data-title="${escapeHtml(s.title)}" data-price="${escapeHtml(s.price)}"></button>
      </div>
      <div class="seminar-head">
        <h3 class="seminar-title">${escapeHtml(s.title)}</h3>
        <span class="seminar-price">${escapeHtml(s.price)}</span>
      </div>
      <p class="seminar-desc">${escapeHtml(tContent("seminars", s.id, "description", s.description))}</p>
    </article>
  `).join("");
}

/* ---------- SEMINAR PLAYER (DEMO) ----------
   Bu, yalnız interfeys axınını göstərir: trailer -> ödəniş ekranı -> "kilidi aç".
   Satın alma vəziyyəti burada localStorage-da saxlanılır ki, demo işləsin —
   bu, YALNIZ bu brauzer üçün etibarlıdır. Real layihədə satın alma real
   istifadəçi hesabına serverdə (backend + verilənlər bazası) bağlanmalıdır ki,
   istifadəçi başqa cihazdan/brauzerdən daxil olanda da seminarı yenidən
   almasın. Ödəniş inteqrasiyası (Stripe və s.) da yalnız serverdə edilməlidir. */
const seminarModal = document.getElementById("seminarModal");
const seminarModalBox = document.querySelector(".seminar-modal-box");
const seminarModalClose = document.getElementById("seminarModalClose");
const seminarModalTitle = document.getElementById("seminarModalTitle");
const seminarVideo = document.getElementById("seminarVideo");
const videoFallback = document.getElementById("videoFallback");
const videoBadge = document.getElementById("videoBadge");
const videoProgressBar = document.getElementById("videoProgressBar");
const paywall = document.getElementById("paywall");
const unlocked = document.getElementById("unlocked");
const unlockedText = document.getElementById("unlockedText");
const unlockBtn = document.getElementById("unlockBtn");
const unlockPrice = document.getElementById("unlockPrice");

let activeSeminar = null;
let trailerTimer = null;

function isPurchased(id) {
  return getFlag("purchased_" + id) === "1";
}

function markPurchased(id) {
  setFlag("purchased_" + id, "1");
}

function stopSeminarVideo() {
  seminarVideo.pause();
  seminarVideo.removeAttribute("src");
  seminarVideo.load();
  seminarVideo.hidden = true;
  videoFallback.hidden = false;
}

function playSeminarVideo(url) {
  videoFallback.hidden = true;
  seminarVideo.hidden = false;
  seminarVideo.src = url;
  seminarVideo.currentTime = 0;
}

function showUnlockedState() {
  paywall.hidden = true;
  unlocked.hidden = false;

  if (activeSeminar && activeSeminar.fullVideo) {
    unlockedText.hidden = true;
    playSeminarVideo(activeSeminar.fullVideo);
  } else {
    unlockedText.hidden = false;
    stopSeminarVideo();
    setVideoBadge("video.full");
    videoProgressBar.classList.remove("playing");
    videoProgressBar.style.width = "100%";
  }
}

/* Nişanın açarı data-i18n-də saxlanılır ki, dil dəyişəndə də düz qalsın */
function setVideoBadge(key) {
  videoBadge.dataset.i18n = key;
  videoBadge.textContent = t(key);
}

function showPaywallState() {
  paywall.hidden = false;
  unlocked.hidden = true;
}

function onTrailerEnded() {
  showPaywallState();
}

function openSeminarModal(btn) {
  /* Modal artıq açıq ola-ola başqa seminara keçilə bilər — köhnə
     trailer timer-i və video "ended" dinləyicisini əvvəlcə təmizləyirik
     ki, üst-üstə yığılıb səhv vaxtda paywall açmasın. */
  clearTimeout(trailerTimer);
  seminarVideo.removeEventListener("ended", onTrailerEnded);

  const seminar = getSeminars().find(s => s.id === btn.dataset.seminarId);
  activeSeminar = seminar || { id: btn.dataset.seminarId };
  seminarModalTitle.textContent = btn.dataset.title;
  unlockPrice.textContent = btn.dataset.price;
  openModalAnimated(seminarModal, seminarModalBox);

  if (isPurchased(activeSeminar.id)) {
    showUnlockedState();
    return;
  }

  showPaywallState();
  paywall.hidden = true;

  if (activeSeminar.trailerVideo) {
    playSeminarVideo(activeSeminar.trailerVideo);
    seminarVideo.addEventListener("ended", onTrailerEnded, { once: true });
    return;
  }

  stopSeminarVideo();
  setVideoBadge("video.trailer");
  videoProgressBar.classList.remove("playing");
  videoProgressBar.style.width = "0%";

  requestAnimationFrame(() => {
    videoProgressBar.classList.add("playing");
  });

  trailerTimer = setTimeout(() => {
    setVideoBadge("video.trailerEnded");
    paywall.hidden = false;
  }, 5000);
}

function closeSeminarModal() {
  clearTimeout(trailerTimer);
  seminarVideo.removeEventListener("ended", onTrailerEnded);
  stopSeminarVideo();
  videoProgressBar.classList.remove("playing");
  videoProgressBar.style.width = "0%";
  closeModalAnimated(seminarModal);
}

seminarGrid.addEventListener("click", e => {
  const btn = e.target.closest(".play-btn");
  if (btn) openSeminarModal(btn);
});

unlockBtn.addEventListener("click", () => {
  if (!activeSeminar) return;
  markPurchased(activeSeminar.id);
  showUnlockedState();
});

seminarModalClose.addEventListener("click", closeSeminarModal);
seminarModal.addEventListener("click", e => {
  if (e.target === seminarModal) closeSeminarModal();
});
document.addEventListener("keydown", e => {
  if (seminarModal.classList.contains("show") && e.key === "Escape") closeSeminarModal();
});

/* ---------- AUTH MODAL (DEMO) ----------
   Sign In / Sign Up interfeysi. "Qeydiyyatdan keç" formu doldurulanda
   istifadəçi həqiqətən data.js-in users siyahısına əlavə olunur (bu
   brauzerdə) və Admin Panel > Users bölməsində görünür. Real layihədə
   bu, backend-də login/qeydiyyat endpoint-lərinə bağlanmalıdır. */
const authModal = document.getElementById("authModal");
const authModalBox = document.querySelector(".auth-modal-box");
const authModalClose = document.getElementById("authModalClose");
const authTabs = document.querySelectorAll(".auth-tab");
const signinForm = document.getElementById("signinForm");
const signupForm = document.getElementById("signupForm");
const authPurchases = document.getElementById("authPurchases");
const purchasedList = document.getElementById("purchasedList");

function setAuthTab(target) {
  authTabs.forEach(tab => tab.classList.toggle("active", tab.dataset.tab === target));
  signinForm.hidden = target !== "signin";
  signupForm.hidden = target !== "signup";
  authPurchases.hidden = true;
}

function openAuthModal() {
  setAuthTab("signin");
  signinForm.reset();
  signupForm.reset();
  openModalAnimated(authModal, authModalBox);
}

function closeAuthModal() {
  closeModalAnimated(authModal);
}

function renderPurchasedList() {
  purchasedList.innerHTML = "";
  const seminars = getSeminars();
  const owned = seminars.filter(s => isPurchased(s.id));

  if (owned.length === 0) {
    const li = document.createElement("li");
    li.className = "purchased-empty";
    li.textContent = t("auth.noPurchases");
    purchasedList.appendChild(li);
    return;
  }

  owned.forEach(s => {
    const li = document.createElement("li");
    li.textContent = s.title;
    purchasedList.appendChild(li);
  });
}

authModalClose.addEventListener("click", closeAuthModal);
authModal.addEventListener("click", e => {
  if (e.target === authModal) closeAuthModal();
});

authTabs.forEach(tab => {
  tab.addEventListener("click", () => setAuthTab(tab.dataset.tab));
});

signinForm.addEventListener("submit", e => {
  e.preventDefault();
  signinForm.hidden = true;
  authPurchases.hidden = false;
  renderPurchasedList();
});

signupForm.addEventListener("submit", e => {
  e.preventDefault();

  const users = getUsers();
  users.push({
    id: makeId("user"),
    firstName: document.getElementById("signupFirstName").value.trim(),
    lastName: document.getElementById("signupLastName").value.trim(),
    instagram: document.getElementById("signupInstagram").value.trim(),
    email: document.getElementById("signupEmail").value.trim(),
    joined: new Date().toISOString().slice(0, 10)
  });
  setUsers(users);

  signupForm.hidden = true;
  authPurchases.hidden = false;
  renderPurchasedList();
});

document.addEventListener("keydown", e => {
  if (authModal.classList.contains("show") && e.key === "Escape") closeAuthModal();
});

/* ---------- TERMS MODAL ---------- */
const termsModal = document.getElementById("termsModal");
const termsModalBox = document.querySelector(".terms-modal-box");
const termsModalClose = document.getElementById("termsModalClose");

function closeTermsModal() {
  closeModalAnimated(termsModal);
}

/* Link dil dəyişəndə yenidən yaradılır (data-i18n-html) — ona görə
   dinləyici sənədə qoşulur */
document.addEventListener("click", e => {
  if (!e.target.closest("#termsLink")) return;
  e.preventDefault();
  openModalAnimated(termsModal, termsModalBox);
});

termsModalClose.addEventListener("click", closeTermsModal);

termsModal.addEventListener("click", e => {
  if (e.target === termsModal) closeTermsModal();
});

document.addEventListener("keydown", e => {
  if (termsModal.classList.contains("show") && e.key === "Escape") closeTermsModal();
});

/* ---------- BOOKING: KALENDAR ----------
   Sadə aylıq kalendar. Həftə bazar ertəsindən başlayır, keçmiş günlər
   seçilə bilmir. Seçilmiş tarix gizli #bookingDate input-unda
   "YYYY-MM-DD" formatında saxlanılır. */
const bookingForm = document.getElementById("bookingForm");
const bookingCalendar = document.getElementById("bookingCalendar");
const calendarPrev = document.getElementById("calendarPrev");
const calendarNext = document.getElementById("calendarNext");
const calendarMonth = document.getElementById("calendarMonth");
const calendarDays = document.getElementById("calendarDays");
const calendarSelected = document.getElementById("calendarSelected");
const bookingDate = document.getElementById("bookingDate");
const bookingNote = document.getElementById("bookingNote");

const calendarWeekdays = document.getElementById("calendarWeekdays");

const today = new Date();
today.setHours(0, 0, 0, 0);

/* Hazırda göstərilən ay (ayın 1-i) */
let calendarCursor = new Date(today.getFullYear(), today.getMonth(), 1);
let selectedDate = null;

function toISODate(d) {
  const m = String(d.getMonth() + 1).padStart(2, "0");
  const day = String(d.getDate()).padStart(2, "0");
  return `${d.getFullYear()}-${m}-${day}`;
}

function formatDate(d) {
  return `${d.getDate()} ${t("cal.monthsGen")[d.getMonth()]} ${d.getFullYear()}`;
}

function renderWeekdays() {
  calendarWeekdays.innerHTML = t("cal.weekdays").map(w => `<span>${escapeHtml(w)}</span>`).join("");
}

function renderCalendarSelected() {
  calendarSelected.textContent = selectedDate
    ? t("cal.selected", { date: formatDate(selectedDate) })
    : t("cal.pick");
}

function renderCalendar() {
  const year = calendarCursor.getFullYear();
  const month = calendarCursor.getMonth();
  calendarMonth.textContent = `${t("cal.months")[month]} ${year}`;

  /* Cari aydan geriyə getmək olmaz — keçmiş günlər onsuz da seçilmir */
  calendarPrev.disabled = year === today.getFullYear() && month === today.getMonth();

  const first = new Date(year, month, 1);
  /* getDay(): 0 = bazar. Bazar ertəsini 0 edirik ki, həftə B.e-dən başlasın */
  const offset = (first.getDay() + 6) % 7;
  const gridStart = new Date(year, month, 1 - offset);

  /* Həmişə 6 sıra (42 xana) — ay dəyişəndə blokun hündürlüyü tullanmır */
  calendarDays.innerHTML = "";
  for (let i = 0; i < 42; i++) {
    const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "calendar-day";
    btn.textContent = d.getDate();
    btn.dataset.date = toISODate(d);

    const inMonth = d.getMonth() === month;
    if (!inMonth) btn.classList.add("muted");
    if (d < today) btn.disabled = true;
    if (d.getTime() === today.getTime()) btn.classList.add("today");
    if (selectedDate && d.getTime() === selectedDate.getTime()) btn.classList.add("selected");

    calendarDays.appendChild(btn);
  }
}

function selectDate(iso) {
  const [y, m, d] = iso.split("-").map(Number);
  selectedDate = new Date(y, m - 1, d);
  bookingDate.value = iso;
  renderCalendarSelected();
  calendarSelected.classList.add("has-date");
  bookingCalendar.classList.remove("error");
  hideBookingNote();
  /* Tarix dəyişəndə əvvəlki saat artıq keçərli olmaya bilər — yenidən seçilir */
  clearSelectedTime();
  showStep(bookingTimes);
  loadBookedTimes();

  /* Başqa ayın gününə klikləyəndə həmin aya keçirik */
  if (selectedDate.getMonth() !== calendarCursor.getMonth() ||
      selectedDate.getFullYear() !== calendarCursor.getFullYear()) {
    calendarCursor = new Date(y, m - 1, 1);
  }
  renderCalendar();
}

function clearSelectedDate() {
  selectedDate = null;
  bookingDate.value = "";
  renderCalendarSelected();
  calendarSelected.classList.remove("has-date");
  clearSelectedTime();
  bookingTimes.hidden = true;
}

/* ---------- BOOKING: SAAT ARALIĞI ----------
   Tarix seçiləndən sonra saatlar görünür. Əvvəl başlanğıc, sonra bitmə saatı
   seçilir (məs. 12:00 → 14:00). Bu gün üçün keçmiş saatlar və admin
   tərəfindən təsdiqlənmiş (dolu) saatlar aralığa düşə bilməz. */
const bookingTimes = document.getElementById("bookingTimes");
const timeSlots = document.getElementById("timeSlots");
const bookingTime = document.getElementById("bookingTime");
const bookingEnd = document.getElementById("bookingEnd");
const timeStepTitle = document.getElementById("timeStepTitle");

/* Saat sərhədləri. Başlanğıc 10:00–20:00, bitmə 11:00–21:00 ola bilər —
   api/lib.php-dəki TIME_SLOTS və END_LIMIT ilə eyni olmalıdır */
const TIME_BOUNDS = ["10:00", "11:00", "12:00", "13:00", "14:00", "15:00", "16:00",
  "17:00", "18:00", "19:00", "20:00", "21:00"];
const LAST_BOUND = TIME_BOUNDS[TIME_BOUNDS.length - 1];
const BOOKINGS_API = "/api/bookings.php";
const PENDING_PAYMENT_KEY = "kamal_pending_payment";

/* Seçilmiş gün üçün serverdən gələn dolu (təsdiqlənmiş) saatlar —
   hər tutulmuş saatın başlanğıcı, məs. 12:00–14:00 → ["12:00", "13:00"] */
let bookedTimes = [];
let slotsRequest = 0;
/* Saat başı qiymət (AZN) — admin paneldən təyin olunur, serverdən gəlir */
let pricePerHour = null;

function showStep(el) {
  if (!el.hidden) return;
  el.hidden = false;
  animate(el, { opacity: [0, 1], y: [8, 0] }, { duration: 0.25 });
}

function hourOf(time) {
  return Number(time.slice(0, 2));
}

function isPastStart(time) {
  if (!selectedDate || selectedDate.getTime() !== today.getTime()) return false;
  return hourOf(time) <= new Date().getHours();
}

/* Bu saatdan başlamaq olarmı: son sərhəd deyil, keçmiş deyil, həmin saat boşdur */
function canStartAt(time) {
  return time !== LAST_BOUND && !isPastStart(time) && !bookedTimes.includes(time);
}

/* Seçilmiş başlanğıcdan bu saata qədər aralıq boşdurmu */
function canEndAt(time) {
  const start = bookingTime.value;
  if (!start || hourOf(time) <= hourOf(start)) return false;
  for (let h = hourOf(start); h < hourOf(time); h++) {
    if (bookedTimes.includes(String(h).padStart(2, "0") + ":00")) return false;
  }
  return true;
}

function timeRangeLabel() {
  return `${bookingTime.value}–${bookingEnd.value}`;
}

function selectedHours() {
  return hourOf(bookingEnd.value) - hourOf(bookingTime.value);
}

function renderTimeStepTitle() {
  if (bookingTime.value && bookingEnd.value) {
    timeStepTitle.textContent = pricePerHour === null
      ? t("time.selected", { range: timeRangeLabel() })
      : t("time.selectedPrice", { range: timeRangeLabel(), hours: selectedHours(), total: selectedHours() * pricePerHour });
  } else if (bookingTime.value) {
    timeStepTitle.textContent = t("time.pickEnd");
  } else {
    timeStepTitle.textContent = t("time.pickStart");
  }
}

function renderTimeSlots() {
  const start = bookingTime.value;
  const end = bookingEnd.value;
  const pickingEnd = start && !end;

  timeSlots.innerHTML = "";
  TIME_BOUNDS.forEach(bound => {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "time-slot";
    btn.textContent = bound;
    btn.dataset.time = bound;

    /* Seçilmiş bitmə saatı da aktiv qalır ki, solğun/"Dolu" görünməsin */
    const selectable = pickingEnd
      ? bound === start || canEndAt(bound) || canStartAt(bound)
      : bound === end || canStartAt(bound);
    if (!selectable) btn.disabled = true;

    /* Dolu saat — yalnız seçilə bilmirsə "Dolu" kimi göstərilir (dolu saatın
       başlanğıcı bitmə saatı kimi seçilə bilər: 12:00–14:00, 14:00 dolu olsa da) */
    if (!selectable && bookedTimes.includes(bound)) {
      btn.classList.add("booked");
      btn.title = t("time.bookedTitle");
      btn.innerHTML = `${bound}<small>${escapeHtml(t("time.booked"))}</small>`;
    }

    if (bound === start || bound === end) btn.classList.add("selected");
    if (start && end && hourOf(bound) > hourOf(start) && hourOf(bound) < hourOf(end)) {
      btn.classList.add("in-range");
    }
    timeSlots.appendChild(btn);
  });
  renderTimeStepTitle();
}

/* Seçilmiş gün üçün dolu saatları serverdən alır. Tez-tez tarix dəyişəndə
   köhnə cavab yenisinin üstünə yazılmasın deyə sorğuları nömrələyirik. */
async function loadBookedTimes() {
  const req = ++slotsRequest;
  bookedTimes = [];
  timeSlots.classList.add("loading");
  renderTimeSlots();
  try {
    const res = await fetch(`${BOOKINGS_API}?date=${bookingDate.value}`, { cache: "no-store" });
    const data = await res.json();
    if (req !== slotsRequest) return;
    bookedTimes = Array.isArray(data.booked) ? data.booked : [];
    if (typeof data.price_per_hour === "number") pricePerHour = data.price_per_hour;
  } catch {
    if (req !== slotsRequest) return;
    showBookingNote(t("note.slotsFail"));
  }
  timeSlots.classList.remove("loading");
  if (bookingTime.value && (!canStartAt(bookingTime.value) || (bookingEnd.value && !canEndAt(bookingEnd.value)))) {
    clearSelectedTime();
  }
  renderTimeSlots();
}

function clearSelectedTime() {
  bookingTime.value = "";
  bookingEnd.value = "";
  bookingTimes.classList.remove("error");
}

/* 1-ci klik — başlanğıc, 2-ci klik — bitmə. Aralıq seçiləndən sonra yeni klik
   yeni başlanğıc seçir; başlanğıca yenidən klikləmək seçimi ləğv edir. */
timeSlots.addEventListener("click", e => {
  const btn = e.target.closest(".time-slot");
  if (!btn || btn.disabled) return;
  const time = btn.dataset.time;

  if (bookingTime.value && !bookingEnd.value) {
    if (time === bookingTime.value) {
      bookingTime.value = "";
    } else if (canEndAt(time)) {
      bookingEnd.value = time;
    } else if (canStartAt(time)) {
      bookingTime.value = time;
    }
  } else if (canStartAt(time)) {
    bookingTime.value = time;
    bookingEnd.value = "";
  }

  bookingTimes.classList.remove("error");
  hideBookingNote();
  renderTimeSlots();
});

function shiftCalendarMonth(delta) {
  calendarCursor = new Date(calendarCursor.getFullYear(), calendarCursor.getMonth() + delta, 1);
  renderCalendar();
  animate(calendarDays, { opacity: [0, 1] }, { duration: 0.2 });
}

calendarPrev.addEventListener("click", () => shiftCalendarMonth(-1));
calendarNext.addEventListener("click", () => shiftCalendarMonth(1));

calendarDays.addEventListener("click", e => {
  const btn = e.target.closest(".calendar-day");
  if (btn && !btn.disabled) selectDate(btn.dataset.date);
});

function showBookingNote(text, isSuccess) {
  bookingNote.textContent = text;
  bookingNote.classList.toggle("success", !!isSuccess);
  bookingNote.hidden = false;
}

function hideBookingNote() {
  bookingNote.hidden = true;
}

/* ---------- TELEFON: ÖLKƏ KODU + YALNIZ RƏQƏM ----------
   Bütün ölkələr (assets/countries.js), standart Azərbaycan (+994).
   Ölkə adları seçilmiş dildə Intl.DisplayNames ilə göstərilir. Nömrə
   sahəsinə yalnız rəqəm yazmaq olur, uzunluğu ölkəyə görə yoxlanılır. */
const bookingCountry = document.getElementById("bookingCountry");
const bookingPhone = document.getElementById("bookingPhone");
const DEFAULT_COUNTRY = "AZ";

function flagEmoji(iso) {
  return String.fromCodePoint(...[...iso].map(c => 0x1F1E6 + c.charCodeAt(0) - 65));
}

function renderCountryOptions() {
  const selected = bookingCountry.value || DEFAULT_COUNTRY;
  let names = null;
  try { names = new Intl.DisplayNames([currentLang], { type: "region" }); } catch (e) {}
  const rows = COUNTRIES.map(([iso, code]) => ({ iso, code, name: (names && names.of(iso)) || iso }));
  rows.sort((a, b) => (a.iso === DEFAULT_COUNTRY ? -1 : b.iso === DEFAULT_COUNTRY ? 1 : a.name.localeCompare(b.name, currentLang)));
  bookingCountry.innerHTML = rows.map(r =>
    `<option value="${r.iso}">${flagEmoji(r.iso)} +${r.code} ${escapeHtml(r.name)}</option>`).join("");
  bookingCountry.value = selected;
}

function selectedCountry() {
  return COUNTRIES.find(c => c[0] === bookingCountry.value) || COUNTRIES.find(c => c[0] === DEFAULT_COUNTRY);
}

/* Yerli formatda yazılan başdakı 0-a (050...) bir rəqəm əlavə yer saxlanır */
function updatePhoneLimit() {
  const [, , , max] = selectedCountry();
  bookingPhone.maxLength = max + 1;
}

/* Hərf, boşluq, + və s. dərhal silinir — yalnız rəqəm qalır */
bookingPhone.addEventListener("input", () => {
  const digits = bookingPhone.value.replace(/\D+/g, "");
  if (digits !== bookingPhone.value) bookingPhone.value = digits;
});
bookingCountry.addEventListener("change", () => {
  updatePhoneLimit();
  bookingPhone.value = bookingPhone.value.slice(0, bookingPhone.maxLength);
});

/* Yoxlanmış yerli nömrə (başdakı 0 atılır) və ya null */
function normalizedPhone() {
  const [, , min, max, trunkZero] = selectedCountry();
  let digits = bookingPhone.value.replace(/\D+/g, "");
  if (trunkZero) digits = digits.replace(/^0+/, "");
  return digits.length >= min && digits.length <= max ? digits : null;
}

renderCountryOptions();
updatePhoneLimit();

/* Formada novalidate var — yoxlamanı özümüz edirik ki, mesajlar
   brauzer dilində yox, Azərbaycan dilində görünsün */
bookingForm.addEventListener("submit", async e => {
  e.preventDefault();

  const firstName = document.getElementById("bookingFirstName").value.trim();
  const lastName = document.getElementById("bookingLastName").value.trim();
  const email = document.getElementById("bookingEmail").value.trim();
  const message = document.getElementById("bookingMessage").value.trim();
  const phone = normalizedPhone();

  if (!firstName) { showBookingNote(t("note.firstName")); return; }
  if (!lastName) { showBookingNote(t("note.lastName")); return; }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email)) { showBookingNote(t("note.email")); return; }
  if (!bookingPhone.value.trim()) { showBookingNote(t("note.phone")); return; }
  if (!phone) {
    const [, , min, max] = selectedCountry();
    showBookingNote(t("note.phoneInvalid", { min, max }));
    return;
  }
  if (!bookingDate.value) {
    bookingCalendar.classList.add("error");
    showBookingNote(t("note.date"));
    return;
  }
  if (!bookingTime.value || !bookingEnd.value) {
    bookingTimes.classList.add("error");
    showBookingNote(t(bookingTime.value ? "note.end" : "note.time"));
    return;
  }
  /* Saat admin təsdiqləyəndə dolur — artıq təsdiqlənmiş saata sorğu 409 alır */
  const submitBtn = bookingForm.querySelector(".submit-btn");
  submitBtn.disabled = true;
  hideBookingNote();
  let res, data;
  try {
    res = await fetch(BOOKINGS_API, {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        first_name: firstName,
        last_name: lastName,
        email,
        country: bookingCountry.value,
        phone,
        message,
        date: bookingDate.value,
        time: bookingTime.value,
        end: bookingEnd.value,
        lang: currentLang,
      }),
    });
    data = await res.json();
  } catch {
    submitBtn.disabled = false;
    showBookingNote(t("note.sendFail"));
    return;
  }
  submitBtn.disabled = false;

  if (res.status === 409) {
    bookedTimes = Array.isArray(data.booked) ? data.booked : bookedTimes;
    clearSelectedTime();
    renderTimeSlots();
    bookingTimes.classList.add("error");
    showBookingNote(t("note.slotTaken"));
    return;
  }
  if (!res.ok) {
    /* Serverin xəta mətni azərbaycancadır — başqa dildə ümumi mesaj göstəririk */
    showBookingNote((currentLang === "az" && data.error) || t("note.error"));
    return;
  }

  /* Chewick qoşulubsa — ödəniş səhifəsinə keçid. Rezervasiya kodu yadda
     saxlanılır ki, qayıdanda ödənişin nəticəsini yoxlayaq */
  if (data.payment_url) {
    submitBtn.disabled = true;
    try { localStorage.setItem(PENDING_PAYMENT_KEY, JSON.stringify({ id: data.id, at: Date.now() })); } catch (e) {}
    showBookingNote(t("note.redirect", { total: data.total }), true);
    window.location.href = data.payment_url;
    return;
  }

  showBookingNote(t("note.success", {
    date: formatDate(selectedDate),
    time: timeRangeLabel(),
  }), true);
  bookingForm.reset();
  bookingCountry.value = DEFAULT_COUNTRY;
  updatePhoneLimit();
  clearSelectedDate();
  calendarCursor = new Date(today.getFullYear(), today.getMonth(), 1);
  renderCalendar();
});

/* ---------- BAŞQA TAB-DAN CANLI YENİLƏNMƏ ----------
   Admin Panel (/admin) başqa bir tab-da açıq olarkən məzmunu
   dəyişəndə, "storage" hadisəsi bu tab-a da çatır və uyğun bölməni
   yenidən çəkirik — səhifəni əl ilə yeniləmək lazım qalmır. (Bu hadisə
   yalnız DİGƏR tab-larda baş verən dəyişikliklər üçün işə düşür, öz
   tab-ının dəyişikliyi üçün yox — bu, brauzerlərin normal davranışıdır.) */
window.addEventListener("storage", e => {
  if (e.key === STORAGE_KEYS.about) renderAbout();
  if (e.key === STORAGE_KEYS.seminars) renderSeminars();
});

/* ---------- DİL DƏYİŞƏNDƏ YENİDƏN ÇƏKMƏ ---------- */
function rerenderForLang() {
  renderAbout();
  renderContact();
  renderPortfolioFilters();
  applyFilter(currentFilter);
  renderSeminars();
  renderWeekdays();
  renderCalendar();
  renderCalendarSelected();
  renderTimeStepTitle();
  renderCountryOptions();
  if (!bookingTimes.hidden) renderTimeSlots();
  if (!authPurchases.hidden) renderPurchasedList();
}

/* ---------- INIT ---------- */
setLang(savedLang);
loadPortfolio();
loadContact();

/* ---------- ÖDƏNİŞDƏN QAYITMA ----------
   Chewick ödənişdən sonra müştərini /?payment=return#booking-a qaytarır.
   Ödəniş yalnız Chewick-in callback-i ilə təsdiqlənir, ona görə rezervasiyanın
   statusunu bir müddət yoxlayırıq (api/bookings.php?status=ID). */
async function checkReturnedPayment() {
  let pending = null;
  try { pending = JSON.parse(localStorage.getItem(PENDING_PAYMENT_KEY) || "null"); } catch (e) {}
  history.replaceState(null, "", location.pathname + "#booking");
  showView("booking");
  if (!pending || !/^[a-f0-9]{16}$/.test(pending.id || "") || Date.now() - pending.at > 2 * 86400000) {
    showBookingNote(t("payment.pending"));
    return;
  }
  showBookingNote(t("payment.checking"));
  const deadline = Date.now() + 90000;
  while (Date.now() < deadline) {
    try {
      const res = await fetch(`${BOOKINGS_API}?status=${pending.id}`, { cache: "no-store" });
      if (res.status === 404) break;
      const data = await res.json();
      if (data.payment === "paid") {
        localStorage.removeItem(PENDING_PAYMENT_KEY);
        const d = new Date(data.date + "T00:00:00");
        showBookingNote(t("payment.success", { date: formatDate(d), time: `${data.time}–${data.end}` }), true);
        return;
      }
      if (data.payment === "failed") {
        localStorage.removeItem(PENDING_PAYMENT_KEY);
        showBookingNote(t("payment.fail"));
        return;
      }
    } catch (e) {}
    await new Promise(r => setTimeout(r, 3000));
  }
  showBookingNote(t("payment.pending"));
}

if (new URLSearchParams(location.search).get("payment") === "return") {
  checkReturnedPayment();
}
