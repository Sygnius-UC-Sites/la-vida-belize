const websiteDataNode = document.getElementById("websiteData");
let websiteData = { listings: { all: "/properties" }, capacity: {}, gallery: {}, reviews: [] };
try { if (websiteDataNode) websiteData = JSON.parse(websiteDataNode.textContent); } catch (_) {}
const listings = websiteData.listings || { all: "/properties" };
const capacity = websiteData.capacity || {};
const gallery = websiteData.gallery || {};
const reviews = websiteData.reviews || [];
const bookingUi = websiteData.ui || {};
function uiCopy(key, fallback, values = {}) { let text = websiteData.copy?.[key] ?? fallback; for (const [token, value] of Object.entries({ brand: websiteData.brand || "", ...values })) text = text.split(`{${token}}`).join(String(value)); return text; }

const $ = (s, root = document) => root.querySelector(s);
const $$ = (s, root = document) => [...root.querySelectorAll(s)];

const year = $("#year");
if (year) year.textContent = String(new Date().getFullYear());

const header = $("#header");
const menu = $("#navLinks");
const menuBtn = $("#menuToggle");
function syncHeader() {
  if (header) header.classList.toggle("fixed", window.scrollY > 80);
}
window.addEventListener("scroll", syncHeader, { passive: true });
syncHeader();

if (menuBtn && menu) {
  menuBtn.addEventListener("click", () => {
    const open = menu.classList.toggle("show");
    menuBtn.setAttribute("aria-expanded", String(open));
    menuBtn.setAttribute("aria-label", open ? uiCopy("navigation_close_label", "Close menu") : uiCopy("navigation_open_label", "Open menu"));
    menuBtn.textContent = open ? "✕" : "☰";
    document.body.classList.toggle("menu-open", open);
  });
  $$("#navLinks a").forEach((a) =>
    a.addEventListener("click", () => {
      menu.classList.remove("show");
      document.body.classList.remove("menu-open");
      menuBtn.setAttribute("aria-expanded", "false");
      menuBtn.setAttribute("aria-label", uiCopy("navigation_open_label", "Open menu"));
      menuBtn.textContent = "☰";
    }),
  );
}

if ("IntersectionObserver" in window) {
  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          e.target.classList.add("in");
          observer.unobserve(e.target);
        }
      });
    },
    { threshold: 0.09, rootMargin: "0px 0px -25px 0px" },
  );
  $$(".reveal").forEach((el) => observer.observe(el));
} else {
  $$(".reveal").forEach((el) => el.classList.add("in"));
}

const reduced = window.matchMedia("(prefers-reduced-motion: reduce)");
const smallScreen = window.matchMedia("(max-width: 767px)");
const video = $(".hero-video");


function saveDataOn() {
  return Boolean(navigator.connection && navigator.connection.saveData);
}

function videoAllowed() {
  return !reduced.matches && !saveDataOn();
}

function stopVideo() {
  if (!video) return;
  video.pause();
  video.removeAttribute("src");
  const source = video.querySelector("source");
  if (source) source.removeAttribute("src");
  video.load();

}

function startVideo() {
  if (!video) return;
  if (!videoAllowed()) {
    stopVideo();
    return;
  }
  const source = video.querySelector("source");
  const src = video.dataset.src || (source && source.dataset.src);
  if (src) {
    if (source) source.src = src;
    else video.src = src;
  }
  video.muted = true;
  video.loop = true;
  video.playsInline = true;
  const pending = video.play();
  if (!pending) return;
  pending
    .then(() => {
      video.classList.add("is-playing");

    })
    .catch(stopVideo);
}

if (video) startVideo();
reduced.addEventListener("change", startVideo);
if (navigator.connection) navigator.connection.addEventListener("change", startVideo);

let liveGallery = null;
try {
  const liveNode = $("#propertyGalleryData");
  if (liveNode) liveGallery = JSON.parse(liveNode.textContent);
} catch (e) {
  liveGallery = null;
}

let galleryName = null;
let galleryIndex = 0;
let previousFocus;
function currentGallery() {
  if (liveGallery && galleryName === "property") return liveGallery;
  return gallery[galleryName];
}
function paintGallery() {
  const g = currentGallery();
  if (!g || !$("#galleryModal")) return;
  $("#modalPill").textContent = g.pill || websiteData.brand || "";
  $("#galleryTitle").textContent = g.name;
  $("#modalDesc").textContent = g.desc || "";
  $("#modalImage").src = g.photos[galleryIndex];
  $("#modalImage").alt = uiCopy("gallery_image_alt", "{name} photo {number}", { name:g.name, number:galleryIndex+1 });
  $("#galleryCount").textContent = `${galleryIndex + 1} / ${g.photos.length}`;
}
function openGallery(name, index = 0) {
  if (!$("#galleryModal")) return;
  const targetGallery = name === "property" ? liveGallery : gallery[name];
  if (!targetGallery || !targetGallery.photos?.length) return;
  previousFocus = document.activeElement;
  galleryName = name;
  galleryIndex = index;
  paintGallery();
  $("#galleryModal").classList.add("active");
  document.dispatchEvent(new CustomEvent("vida:gallery", { detail: { action: "open", index: galleryIndex + 1, total: targetGallery.photos.length } }));
  document.body.style.overflow = "hidden";
  $("#modalClose").focus();
}
function closeGallery() {
  const modal = $("#galleryModal");
  if (!modal) return;
  modal.classList.remove("active");
  document.body.style.overflow = "";
  previousFocus?.focus();
}
$$("[data-gallery]").forEach((b) => b.addEventListener("click", () => openGallery(b.dataset.gallery)));
$$("[data-property-gallery]").forEach((b) =>
  b.addEventListener("click", () => openGallery("property", Number(b.dataset.propertyGallery) || 0)),
);
$("#modalClose")?.addEventListener("click", closeGallery);
$("#galleryModal")?.addEventListener("click", (e) => {
  if (e.target.id === "galleryModal") closeGallery();
});
$("#galleryPrev")?.addEventListener("click", () => {
  const g = currentGallery();
  if (!g) return;
  galleryIndex = (galleryIndex - 1 + g.photos.length) % g.photos.length;
  paintGallery();
  document.dispatchEvent(new CustomEvent("vida:gallery", { detail: { action: "navigate", index: galleryIndex + 1, total: g.photos.length } }));
});
$("#galleryNext")?.addEventListener("click", () => {
  const g = currentGallery();
  if (!g) return;
  galleryIndex = (galleryIndex + 1) % g.photos.length;
  paintGallery();
  document.dispatchEvent(new CustomEvent("vida:gallery", { detail: { action: "navigate", index: galleryIndex + 1, total: g.photos.length } }));
});

let ri = 0;
function paintReview() {
  if (!$("#reviewText") || !reviews.length) return;
  $("#reviewText").textContent = reviews[ri].quote;
  $("#reviewName").textContent = reviews[ri].name;
  $("#reviewMeta").textContent = reviews[ri].meta;
  const portrait = $("#reviewImage");
  if (portrait) { portrait.hidden = !reviews[ri].image; if (reviews[ri].image) portrait.src = reviews[ri].image; else portrait.removeAttribute("src"); portrait.alt = reviews[ri].name; }
  const stars = $("#reviewStars");
  if (stars) { const score = reviews[ri].score; const count = Math.floor(Number(score)); stars.textContent = score == null ? "" : "★".repeat(count) + "☆".repeat(5-count) + (Number(score) % 1 ? ` (${score}/5)` : ""); if (score == null) stars.removeAttribute("aria-label"); else stars.setAttribute("aria-label", uiCopy("review_score_label", "{score} out of 5", { score })); }
}
$("#reviewPrev")?.addEventListener("click", () => {
  if (!reviews.length) return;
  ri = (ri - 1 + reviews.length) % reviews.length;
  paintReview();
});
$("#reviewNext")?.addEventListener("click", () => {
  if (!reviews.length) return;
  ri = (ri + 1) % reviews.length;
  paintReview();
});

document.addEventListener("keydown", (e) => {
  if (e.key === "Escape") closeGallery();
});

const mobileBook = $(".mobile-book");
const booking = $("#booking");
function setMobileBook(hidden) {
  if (!mobileBook) return;
  mobileBook.classList.toggle("is-hidden", hidden);
}
if (mobileBook && window.matchMedia("(max-width: 680px)").matches) {
  document.body.classList.add("has-mobile-book");
}
if (mobileBook && booking && "IntersectionObserver" in window) {
  const barWatch = new IntersectionObserver(
    (entries) => setMobileBook(entries.some((entry) => entry.isIntersecting)),
    { threshold: 0.2 },
  );
  barWatch.observe(booking);
}

const cal = $("#datePopover");
const gp = $("#guestPopover");
const form = $("#bookingForm");
const ci = $("#checkin") || $("#widget-check-in");
const co = $("#checkout") || $("#widget-check-out");
const gt = $("#guestTrigger");
const cl = $("#checkinTrigger") || $("#widget-check-in");
const out = $("#checkoutTrigger") || $("#widget-check-out");
const hasGuestBar = Boolean(gp && gt && $("#guests"));

if (cal && ci && co && cl && out) {
  const dateToday = new Date();
  dateToday.setHours(12, 0, 0, 0);
  const todayIso = `${dateToday.getFullYear()}-${String(dateToday.getMonth() + 1).padStart(2, "0")}-${String(dateToday.getDate()).padStart(2, "0")}`;
  const pad = (n) => String(n).padStart(2, "0");
  const iso = (y, m, d) => `${y}-${pad(m + 1)}-${pad(d)}`;
  const emptyCheckinText = cl.textContent;
  const emptyCheckoutText = out.textContent;
  const initialGuestMarkup = gt ? gt.innerHTML : "";
  const maxGuestCount = Math.max(1, Object.values(capacity).reduce((sum, value) => sum + (Number(value) || 0), 0));
  const pretty = (s) => {
    if (!s) return "";
    const [y, m, d] = s.split("-").map(Number);
    return new Date(y, m - 1, d, 12).toLocaleDateString("en-US", {
      month: "short",
      day: "numeric",
      year: "numeric",
    });
  };
  let month = new Date(dateToday.getFullYear(), dateToday.getMonth(), 1, 12);
  let mode = "checkin";
  let active = null;
  let hovered = null;
  const people = { adults: 1, children: 0 };
  const startOfMonth = (d) => new Date(d.getFullYear(), d.getMonth(), 1, 12);
  let availability = null;
  try { availability = JSON.parse(ci.getAttribute("data-availability") || "null"); } catch (_) {}
  const blockedDates = new Set();
  try {
    JSON.parse(ci.getAttribute("data-blocked") || "[]").forEach((d) => blockedDates.add(String(d).slice(0, 10)));
  } catch (_) {}

  function dateAllowed(s) {
    if (s < todayIso || blockedDates.has(s)) return false;
    // Home search and native calendars retain their existing rules.
    if (!availability) return true;
    if (s < availability.start_date || s > availability.end_date || (availability.max_date && s > availability.max_date)) return false;
    const checkout = mode === "checkout" && ci.value && s > ci.value;
    const restricted = checkout ? availability.no_checkout : availability.no_checkin;
    if ((restricted || []).includes(s)) return false;
    if (checkout) {
      const nights = Math.round((new Date(s + "T12:00:00") - new Date(ci.value + "T12:00:00")) / 86400000);
      const min = Math.max(availability.min_stay || 1, (availability.min_stay_by_date || {})[ci.value] || 1);
      const max = (availability.max_stay_by_date || {})[ci.value] || availability.max_stay;
      if (nights < min || (max && nights > max)) return false;
      if ((availability.occupied_nights || []).some((night) => night >= ci.value && night < s)) return false;
    }
    return true;
  }
  ci.addEventListener("pms:availability", (event) => {
    if (!event.detail || event.detail.ok !== true) return;
    availability = event.detail;
    blockedDates.clear();
    (availability.blocked || []).forEach((d) => blockedDates.add(d));
    renderCalendar();
  });
  ci.addEventListener("change", renderCalendar);
  co.addEventListener("change", renderCalendar);

  function setExpanded() {
    cl.setAttribute("aria-expanded", String(active === cal && mode === "checkin"));
    out.setAttribute("aria-expanded", String(active === cal && mode === "checkout"));
    if (gt) gt.setAttribute("aria-expanded", String(active === gp));
  }
  function closePopup() {
    if (active) active.hidden = true;
    active = null;
    setExpanded();
    setMobileBook(false);
  }
  function place(panel, trigger) {
    const r = trigger.getBoundingClientRect();
    const margin = 12;
    const w = panel.offsetWidth;
    const h = panel.offsetHeight;
    const bar = mobileBook && !mobileBook.classList.contains("is-hidden") && getComputedStyle(mobileBook).display !== "none" ? 60 : 0;
    const vw = innerWidth;
    const vh = innerHeight - bar;
    let left = Math.min(Math.max(margin, r.left), vw - w - margin);
    let top = r.bottom + 9 + h <= vh - margin ? r.bottom + 9 : r.top - h - 11;
    top = Math.min(vh - h - margin, Math.max(margin, top));
    panel.style.left = `${Math.max(margin, left)}px`;
    panel.style.top = `${top}px`;
  }
  function showPopup(panel, trigger) {
    if (active && active !== panel) active.hidden = true;
    active = panel;
    panel.hidden = false;
    setExpanded();
    setMobileBook(true);
    requestAnimationFrame(() => place(panel, trigger));
  }
  function syncDateText() {
    if (cl.tagName === "BUTTON") cl.textContent = ci.value ? pretty(ci.value) : emptyCheckinText;
    if (out.tagName === "BUTTON") out.textContent = co.value ? pretty(co.value) : emptyCheckoutText;
  }
  function emitDateChange() {
    syncDateText();
    ci.dispatchEvent(new Event("change", { bubbles: true }));
    co.dispatchEvent(new Event("change", { bubbles: true }));
  }
  function renderCalendar() {
    const container = $("#calendarMonths");
    container.textContent = "";
    const names = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
    const monthsToShow = innerWidth < 700 ? 1 : 2;
    for (let shift = 0; shift < monthsToShow; shift += 1) {
      const m = new Date(month.getFullYear(), month.getMonth() + shift, 1, 12);
      const y = m.getFullYear();
      const mon = m.getMonth();
      const block = document.createElement("div");
      block.className = "calendar-month";
      const title = document.createElement("div");
      title.className = "calendar-month-title";
      title.textContent = m.toLocaleDateString("en-US", { month: "long", year: "numeric" });
      block.appendChild(title);
      const weekdays = document.createElement("div");
      weekdays.className = "calendar-weekdays";
      names.forEach((name) => {
        const e = document.createElement("span");
        e.textContent = name;
        weekdays.appendChild(e);
      });
      block.appendChild(weekdays);
      const grid = document.createElement("div");
      grid.className = "calendar-days";
      const leading = (m.getDay() + 6) % 7;
      const days = new Date(y, mon + 1, 0).getDate();
      const cells = Math.ceil((leading + days) / 7) * 7;
      for (let i = 0; i < cells; i += 1) {
        if (i < leading || i >= leading + days) {
          const empty = document.createElement("span");
          empty.className = "calendar-blank";
          grid.appendChild(empty);
          continue;
        }
        const day = i - leading + 1;
        const s = iso(y, mon, day);
        const b = document.createElement("button");
        b.type = "button";
        b.className = "calendar-day";
        b.textContent = String(day);
        b.dataset.date = s;
        if (!dateAllowed(s)) b.disabled = true;
        const rate = availability && (availability.rates || {})[s];
        if (rate) {
          const price = document.createElement("small");
          price.style.display = "block";
          price.style.fontSize = "10px";
          price.textContent = new Intl.NumberFormat("en-US", { style: "currency", currency: availability.currency || "USD", maximumFractionDigits: 0 }).format(rate);
          b.appendChild(price);
        }
        if (blockedDates.has(s)) b.classList.add("is-blocked");
        if (s === todayIso) b.classList.add("today");
        if (s === ci.value || s === co.value) b.classList.add("selected");
        const hi = co.value || (mode === "checkout" ? hovered : null);
        if (ci.value && hi && s > ci.value && s < hi) b.classList.add("in-range");
        b.addEventListener("click", () => pickDate(s));
        b.addEventListener("pointerenter", () => {
          if (mode === "checkout") {
            hovered = s;
            updateRangeHighlight();
          }
        });
        grid.appendChild(b);
      }
      block.appendChild(grid);
      container.appendChild(block);
    }
    $("#calendarPrev").disabled = month.getFullYear() === dateToday.getFullYear() && month.getMonth() === dateToday.getMonth();
    $("#calendarPrompt").textContent = mode === "checkin" ? (bookingUi.checkinPrompt ?? "Choose your check-in date") : (bookingUi.checkoutPrompt ?? "Choose your check-out date");
  }
  function updateRangeHighlight() {
    $$(".calendar-day[data-date]").forEach((b) => {
      const s = b.dataset.date;
      const hi = co.value || (mode === "checkout" ? hovered : null);
      b.classList.toggle("in-range", Boolean(ci.value && hi && s > ci.value && s < hi));
    });
  }
  function pickDate(s) {
    if (!dateAllowed(s)) return;
    hovered = null;
    if (mode === "checkin" || !ci.value) {
      ci.value = s;
      co.value = "";
      mode = "checkout";
      emitDateChange();
      renderCalendar();
      setExpanded();
      return;
    }
    if (s <= ci.value) return;
    co.value = s;
    emitDateChange();
    renderCalendar();
    closePopup();
  }
  function openDate(which) {
    mode = which;
    hovered = null;
    const value = which === "checkin" ? ci.value : co.value || ci.value;
    if (value) {
      const [y, m] = value.split("-").map(Number);
      month = new Date(y, m - 1, 1, 12);
      if (month < startOfMonth(dateToday)) month = startOfMonth(dateToday);
    }
    renderCalendar();
    showPopup(cal, which === "checkin" ? cl : out);
  }
  cl.addEventListener("click", () => (active === cal && mode === "checkin" ? closePopup() : openDate("checkin")));
  out.addEventListener("click", () => (active === cal && mode === "checkout" ? closePopup() : openDate("checkout")));
  $("#calendarPrev").addEventListener("click", () => {
    month = new Date(month.getFullYear(), month.getMonth() - 1, 1, 12);
    renderCalendar();
    place(cal, mode === "checkin" ? cl : out);
  });
  $("#calendarNext").addEventListener("click", () => {
    month = new Date(month.getFullYear(), month.getMonth() + 1, 1, 12);
    renderCalendar();
    place(cal, mode === "checkin" ? cl : out);
  });
  $("#clearDates").addEventListener("click", () => {
    ci.value = "";
    co.value = "";
    mode = "checkin";
    hovered = null;
    emitDateChange();
    renderCalendar();
    setExpanded();
  });
  const total = () => people.adults + people.children;
  function guestsSummary() {
    const n = total();
    return `${n} ${n === 1 ? (bookingUi.guestSingular ?? "guest") : (bookingUi.guestPlural ?? "guests")}`;
  }
  function updateGuests() {
    if (!hasGuestBar) return;
    gt.innerHTML = total() === 1 ? initialGuestMarkup : `${guestsSummary()} <span class="booking-chevron" aria-hidden="true">⌄</span>`;
    $("#guests").value = String(total());
    $("#adultCount").textContent = people.adults;
    $("#childCount").textContent = people.children;
    $$("[data-counter]").forEach((b) => {
      const type = b.dataset.counter;
      const step = Number(b.dataset.step);
      b.disabled = step < 0 ? people[type] <= (type === "adults" ? 1 : 0) : total() >= maxGuestCount;
    });
  }
  if (hasGuestBar) {
    gt.addEventListener("click", () => {
      if (active === gp) {
        closePopup();
        return;
      }
      updateGuests();
      showPopup(gp, gt);
    });
    $$("[data-counter]").forEach((b) =>
      b.addEventListener("click", () => {
        const type = b.dataset.counter;
        const step = Number(b.dataset.step);
        const low = type === "adults" ? 1 : 0;
        if (people[type] + step < low) return;
        if (step > 0 && total() >= maxGuestCount) return;
        people[type] += step;
        updateGuests();
      }),
    );
    $("#guestClose")?.addEventListener("click", closePopup);
  }
  document.addEventListener("pointerdown", (e) => {
    if (active && !active.contains(e.target) && !cl.contains(e.target) && !out.contains(e.target) && !(gt && gt.contains(e.target))) {
      closePopup();
    }
  });
  window.addEventListener("resize", () => {
    if (active) place(active, active === gp ? gt : mode === "checkin" ? cl : out);
  }, { passive: true });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && active) closePopup();
  });

  if (form) {
    form.addEventListener("submit", (e) => {
      e.preventDefault();
      closePopup();
      if (!ci.value || !co.value) {
        openDate(ci.value ? "checkout" : "checkin");
        return;
      }
      if (co.value <= ci.value) {
        openDate("checkout");
        return;
      }
      const rental = $("#rental").value;
      if (capacity[rental] && total() > capacity[rental]) {
        alert(uiCopy("booking_capacity_message", "This accommodation is listed for up to {capacity} guests. Please adjust guest numbers or choose another stay.", { capacity:capacity[rental] }));
        return;
      }
      if (rental === "group") {
        const body = `${uiCopy("group_email_greeting", "Hello {brand},")}

${uiCopy("group_email_intro", "I would like to enquire about booking the full property.")}
${uiCopy("email_checkin_label", "Check-in")}: ${ci.value}
${uiCopy("email_checkout_label", "Check-out")}: ${co.value}
${uiCopy("email_guests_label", "Guests")}: ${people.adults} ${uiCopy("email_adults_unit", "adult(s)")}, ${people.children} ${uiCopy("email_children_unit", "child(ren)")}
`;
        window.location.assign(`mailto:${websiteData.email || ""}?subject=${encodeURIComponent(uiCopy("group_email_subject", "{brand} group stay inquiry"))}&body=${encodeURIComponent(body)}`);
        return;
      }
      const url = new URL(listings[rental] || listings.all, window.location.origin);
      url.searchParams.set("check_in", ci.value);
      url.searchParams.set("check_out", co.value);
      url.searchParams.set("adults", String(people.adults));
      if (people.children > 0) url.searchParams.set("children", String(people.children));
      if (rental !== "all") {
        url.searchParams.set("highlight", "widget");
        url.hash = "booking-widget";
      }
      window.location.assign(url.pathname + url.search + url.hash);
    });
  }

  renderCalendar();
  syncDateText();
  if (hasGuestBar) updateGuests();
}

document.documentElement.classList.add("motion-enhanced");
if (!reduced.matches && window.innerWidth > 900) {
  const layers = [
    { section: $(".hero"), element: $(".hero-bg"), max: 20, kind: "hero" },
    { section: $(".feature-banner"), element: $(".feature-banner .bg"), max: 12 },
    { section: $(".day-media"), element: $(".day-media img"), max: 8 },
    { section: $(".group-image"), element: $(".group-image img"), max: 8 },
  ].filter((layer) => layer.section && layer.element);
  let frame = 0;
  function renderParallax() {
    frame = 0;
    const h = window.innerHeight;
    layers.forEach(({ section, element, max, kind }) => {
      const box = section.getBoundingClientRect();
      const relative = (box.top + box.height / 2 - h / 2) / ((box.height + h) / 2);
      const y = Math.round(Math.max(-1, Math.min(1, relative)) * max * 10) / 10;
      element.style.setProperty(kind === "hero" ? "--vida-hero-parallax" : "--vida-parallax", `${y}px`);
    });
  }
  window.addEventListener(
    "scroll",
    () => {
      if (!frame) frame = requestAnimationFrame(renderParallax);
    },
    { passive: true },
  );
}
