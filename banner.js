(() => {
  "use strict";
  const cats = ["analytics", "marketing", "external"],
    key = "siteflixcc_consent",
    t = SITEFLIXCC.text;
  const lifetime = Math.max(1,Math.min(365,Number(SITEFLIXCC.days)||180)) * 86400000;
  const available = cats.filter(c=>!(SITEFLIXCC.disabled||[]).includes(c));
  let timer, closing = false;
  function invalidate() {
    if (closing) return;
    closing = true;
    window.clearTimeout?.(timer);
    const previous = state;
    state = {analytics:false, marketing:false, external:false};
    synchronize(previous);
    location.reload();
  }
  function scheduleExpiry() {
    window.clearTimeout?.(timer);
    if (!state || closing) return;
    const age = Date.now() - state.savedAt;
    if (age < 0 || age >= lifetime) return invalidate();
    // Browser timeouts use signed 32-bit delays. Recheck after sleep too.
    timer = window.setTimeout?.(scheduleExpiry, Math.min(lifetime - age, 86400000));
  }
  let state = null,
    applying = false,
    pending = false;
  try {
    const raw = localStorage.getItem(key);
    const v = JSON.parse(raw);
    // A newer decision may have been saved by another tab during startup.
    if (v && v.scope === SITEFLIXCC.scope && v.revision === Number(SITEFLIXCC.revision) &&
        Number.isFinite(v.savedAt) && Date.now() - v.savedAt >= lifetime &&
        localStorage.getItem(key) === raw) {
      clearCookies({});
      localStorage.removeItem(key);
    }
    if (
      v &&
      v.scope === SITEFLIXCC.scope &&
      v.revision === Number(SITEFLIXCC.revision) &&
      Number.isFinite(v.savedAt) &&
      v.savedAt <= Date.now() &&
      Date.now() - v.savedAt < lifetime &&
      cats.every((c) => typeof v[c] === "boolean" && (!v[c] || available.includes(c)))
    )
      state = {scope:SITEFLIXCC.scope,revision:v.revision, savedAt:v.savedAt, analytics:v.analytics,
        marketing:v.marketing, external:v.external};
  } catch (e) {}
  const el = (tag, text) => {
    const n = document.createElement(tag);
    if (text) n.textContent = text;
    return n;
  };
  const panel = el("section");
  panel.className = "siteflixcc-panel";
  panel.setAttribute("aria-label", t.title);
  panel.lang = SITEFLIXCC.language || "";
  panel.style.setProperty("--siteflixcc-color", SITEFLIXCC.color);
  const d = SITEFLIXCC.design || {};
  panel.style.setProperty("--siteflixcc-font", d.font || "system-ui");
  panel.style.setProperty("--siteflixcc-button", (d.button ?? 8) + "px");
  Object.assign(panel.style, {
    padding: (d.padding ?? 24) + "px",
    borderWidth: (d.border ?? 1) + "px",
    fontSize: (d.size ?? 16) + "px",
  });
  panel.dataset.position = d.position || "right";
  for (const [k, v] of Object.entries({
    "--siteflixcc-bg": d.background,
    "--siteflixcc-text": d.text,
    "--siteflixcc-width": d.width ? d.width + "px" : null,
    "--siteflixcc-radius": d.radius !== undefined ? d.radius + "px" : null,
    "--siteflixcc-shadow": d.shadow ? "0 12px 50px #0003" : "none",
  }))
    if (v) panel.style.setProperty(k, v);
  if (d.logoUrl) {
    const img = el("img");
    img.src = d.logoUrl;
    img.alt = "";
    img.className = "siteflixcc-logo";
    panel.append(img);
  }
  panel.append(el("h2", t.title), el("p", t.body));
  panel.append(el("p",t.necessary||"Necessary · always active"));
  const checks = {};
  cats.forEach((c) => {
    const l = el("label"),
      i = el("input");
    i.type = "checkbox";
    checks[c] = i;
    if (!available.includes(c)) { i.disabled=true; return; }
    l.append(i, document.createTextNode(" " + t[c]));
    panel.append(l);
  });
  function synchronize(previous) {
    // Close revoked routes before a tag reacts, open new routes only after update.
    if (previous && cats.some(c => previous[c] && !state[c])) {
      window.siteflixccGuard?.(Object.fromEntries(cats.map(c => [c, previous[c] && state[c]])));
    }
    try {
      if (Number(SITEFLIXCC.google) && typeof window.gtag === "function")
        window.gtag("consent", "update", {
          analytics_storage: state.analytics ? "granted" : "denied",
          ad_storage: state.marketing ? "granted" : "denied",
          ad_user_data: state.marketing ? "granted" : "denied",
          ad_personalization: state.marketing ? "granted" : "denied",
        });
    } catch (error) {
      console.warn("Siteflix: Google consent update failed");
    }
    window.siteflixccGuard?.(state);
  }
  async function apply() {
    if (!state) return;
    if (applying) {
      pending = true;
      return;
    }
    applying = true;
    try {
      for (const n of document.querySelectorAll("[data-siteflixcc-category]")) {
        if (
          ![
            "STYLE",
            "IMG",
            "LINK",
            "SCRIPT",
            "SOURCE",
            "AUDIO",
            "VIDEO",
            "IFRAME",
          ].includes(n.tagName)
        )
          continue;
        if (!n.dataset.siteflixccCategory.split(" ").every((c) => state[c] === true))
          continue;
        const u = n.dataset.siteflixccHeldSrc;
        if (n.tagName === "SCRIPT") {
          const s = document.createElement("script");
          for (const at of n.attributes)
            if (!at.name.startsWith("data-siteflixcc-") && at.name !== "type")
              s.setAttribute(at.name, at.value);
          if (n.dataset.siteflixccType) s.type = n.dataset.siteflixccType;
          s.async = false;
          if (n.dataset.siteflixccInline) {
            s.textContent = n.textContent;
            n.replaceWith(s);
          } else if (u) {
            s.src = u;
            await new Promise((resolve) => {
              s.onload = resolve;
              s.onerror = resolve;
              n.replaceWith(s);
              setTimeout(resolve, 5000);
            });
          }
        } else {
          if (n.tagName === "STYLE") {
            n.type = n.dataset.siteflixccType || "text/css";
            n.textContent = n.textContent;
          }
          for (const key of [
            "srcdoc",
            "srcset",
            "imagesrcset",
            "poster",
            "src",
            "href",
          ]) {
            const value = n.getAttribute("data-siteflixcc-held-" + key);
            if (value !== null) n.setAttribute(key, value);
          }
          n.removeAttribute("data-siteflixcc-category");
        }
      }
    } finally {
      applying = false;
      if (pending) {
        pending = false;
        apply();
      }
    }
  }
  function clearCookies(choice) {
    let cookies = "";
    try { cookies = document.cookie; } catch {}
    for (const item of cookies.split(";")) {
      const name = item.split("=")[0].trim();
      if (
        (!choice.analytics && /^(_ga|_gid|_gat)(?:_|$)/.test(name)) ||
        (!choice.marketing && /^(_gcl|_fbp|_fbc)(?:_|$)/.test(name))
      ) {
        for (const domain of [
          "",
          location.hostname,
          "." + location.hostname,
          location.hostname.replace(/^www\./, ""),
        ])
          try { document.cookie =
            name +
            "=; Max-Age=0; path=/" +
            (domain ? "; domain=" + domain : ""); } catch {}
      }
    }
  }
  function save(values) {
    if (closing) return;
    for (const c of cats) if (!available.includes(c)) values[c]=false;
    const previous = state;
    state = { scope:SITEFLIXCC.scope, revision: Number(SITEFLIXCC.revision), savedAt: Date.now(), ...values };
    try {
      localStorage.setItem(key, JSON.stringify(state));
    } catch (e) {}
    scheduleExpiry();
    panel.hidden = true;
    toggle.setAttribute("aria-expanded", "false");
    toggle.focus();
    synchronize(previous);
    clearCookies(state);
    document.dispatchEvent(
      new CustomEvent("siteflixcc:consent", {
        detail: {
          analytics: state.analytics,
          marketing: state.marketing,
          external: state.external,
        },
      }),
    );
    if (previous && cats.some((c) => previous[c] && !state[c])) {
      try {
        if (localStorage.getItem(key) !== JSON.stringify(state))
          localStorage.removeItem(key);
      } catch (e) {}
      location.reload();
      return;
    }
    apply();
  }
  const buttons = el("div");
  buttons.className = "siteflixcc-actions";
  [
    [t.reject, () => save(Object.fromEntries(cats.map((c) => [c, false])))],
    [
      t.save,
      () => save(Object.fromEntries(cats.map((c) => [c, checks[c].checked]))),
    ],
    [t.accept, () => save(Object.fromEntries(cats.map((c) => [c, true])))],
  ].forEach(([label, fn]) => {
    const b = el("button", label);
    b.type = "button";
    b.onclick = fn;
    if (!available.length && buttons.children.length) return;
    buttons.append(b);
  });
  panel.append(buttons);
  if (SITEFLIXCC.policy) {
    const a = el("a", t.policy);
    a.href = SITEFLIXCC.policy;
    panel.append(a);
  }
  if (SITEFLIXCC.cookiePolicy) {
    const a = el(
      "a",
      (SITEFLIXCC.language || document.documentElement.lang).startsWith("de")
        ? "Cookie-Richtlinie"
        : "Cookie policy",
    );
    a.href = SITEFLIXCC.cookiePolicy;
    panel.append(document.createTextNode(" · "), a);
  }
  if (Number(SITEFLIXCC.credit)) panel.append(el("small","Siteflix"));
  const toggle = el("button", t.settings);
  toggle.style.borderRadius = (d.button ?? 8) + "px";
  toggle.style.borderColor = SITEFLIXCC.color;
  toggle.type = "button";
  toggle.className = "siteflixcc-toggle";
  toggle.onclick = () => {
    cats.forEach((c) => (checks[c].checked = !!state?.[c]));
    panel.hidden = !panel.hidden;
    toggle.setAttribute("aria-expanded", String(!panel.hidden));
    if (!panel.hidden) (checks[available[0]] || buttons.querySelector("button")).focus();
  };
  panel.id = "siteflixcc-preferences";
  toggle.setAttribute("aria-controls", panel.id);
  panel.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
      panel.hidden = true;
      toggle.setAttribute("aria-expanded", "false");
    toggle.focus();
    }
  });
  // A page restored from the back-forward cache can have a stale decision.
  window.addEventListener("pageshow", (event) => {
    if (!event.persisted) return;
    let changed = false;
    try {
      const current = JSON.parse(localStorage.getItem(key));
      changed = JSON.stringify(current) !== JSON.stringify(state);
    } catch { changed = !!state; }
    if (changed) invalidate();
    else scheduleExpiry();
  });
  document.addEventListener?.("visibilitychange", () => {
    if (!document.hidden) scheduleExpiry();
  });
  window.addEventListener("storage", (e) => {
    if (e.storageArea) {
      try { if (e.storageArea !== localStorage) return; } catch {}
    }
    if (e.key === key || e.key === null) invalidate();
  });
  scheduleExpiry();
  document.body.append(toggle, panel);
  panel.hidden = !!state;
  toggle.setAttribute("aria-expanded", String(!panel.hidden));
  cats.forEach((c) => (checks[c].checked = !!state?.[c]));
  if (state) synchronize();
  apply();
})();
