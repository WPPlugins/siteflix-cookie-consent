(() => {
  "use strict";
  if (window.siteflixccGuard) return;
  const custom = window.siteflixccRules || {};
  function customCategories(host) {
    return Object.keys(custom).filter(h=>host===h || host.endsWith("."+h)).map(h=>custom[h]);
  }
  const rules = {
    marketing:
      /(?:^|[\/.\s"\x27(=])www\.redditstatic\.com\.?(?::[0-9]{1,5})?\/ads\/|(?:^|[\/.\s"\x27(=])sc-static\.net\.?(?::[0-9]{1,5})?\/scevent\.min\.js|(?:^|[\/.\s"\x27(=])a\.quora\.com\.?(?::[0-9]{1,5})?\/qevents\.js|(?:^|[\/.\s"\x27(=])cdn\.taboola\.com\.?(?=[:\/?#\s"\x27]|$)|googletagmanager\.com\.?(?::[0-9]{1,5})?\/(gtm|ns\.html)|connect\.facebook\.net|facebook\.com\.?(?::[0-9]{1,5})?\/tr|doubleclick\.net|googleadservices\.com|analytics\.tiktok\.com|snap\.licdn\.com|px\.ads\.linkedin\.com|s\.pinimg\.com\.?(?::[0-9]{1,5})?\/ct|ct\.pinterest\.com|bat\.bing\.com|static\.ads-twitter\.com|analytics\.twitter\.com|AW-\d+/i,
    analytics:
      /(?:^|[\/.\s"\x27(=])plausible\.io\.?(?::[0-9]{1,5})?\/(?:js\/|api\/event)|(?:^|[\/.\s"\x27(=])cdn\.usefathom\.com\.?(?::[0-9]{1,5})?\/script\.js|(?:^|[\/.\s"\x27(=])api\.mixpanel\.com\.?(?=[:\/?#\s"\x27]|$)|(?:^|[\/.\s"\x27(=])api2\.amplitude\.com\.?(?=[:\/?#\s"\x27]|$)|analytics\.google\.com|google-analytics\.com|googletagmanager\.com\.?(?::[0-9]{1,5})?\/gtag|clarity\.ms|hotjar\.com|matomo\.js/i,
    external:
      /(?:^|[\/.\s"\x27(=])fast\.wistia\.net\.?(?=[:\/?#\s"\x27]|$)|(?:^|[\/.\s"\x27(=])www\.dailymotion\.com\.?(?::[0-9]{1,5})?\/embed\/|(?:^|[\/.\s"\x27(=])player\.twitch\.tv\.?(?=[:\/?#\s"\x27]|$)|(?:^|[\/.\s"\x27(=])www\.loom\.com\.?(?::[0-9]{1,5})?\/embed\/|youtube(?:-nocookie)?\.com|youtu\.be|open\.spotify\.com\.?(?::[0-9]{1,5})?\/embed|w\.soundcloud\.com\.?(?::[0-9]{1,5})?\/player|vimeo\.com|fonts\.(googleapis|gstatic)\.com|maps\.google|google\.com\.?(?::[0-9]{1,5})?\/maps/i,
  };
  const pending = new Map(),
    set = Element.prototype.setAttribute,
    remove = Element.prototype.removeAttribute;
  let state = {};
  // Never queue measurement payloads for later transmission.
  function blocked(input) {
    try {
      const raw = window.Request && input instanceof window.Request ? input.url : input;
      const u = new URL(raw, document.baseURI);
      if (!/^https?:$/.test(u.protocol) || u.origin === location.origin) return false;
      const host = u.hostname.replace(/\.$/, "").toLowerCase();
      if (customCategories(host).some(c=>state[c]!==true)) return true;
      const domain = (suffix) => host === suffix || host.endsWith("." + suffix);
      const marketing = (domain("www.redditstatic.com") && /^\/ads\//i.test(u.pathname)) ||
        (domain("sc-static.net") && /^\/scevent\.min\.js/i.test(u.pathname)) ||
        (domain("a.quora.com") && /^\/qevents\.js/i.test(u.pathname)) ||
        (domain("cdn.taboola.com")) ||
        ["doubleclick.net", "googleadservices.com", "connect.facebook.net",
        "analytics.tiktok.com", "snap.licdn.com", "px.ads.linkedin.com",
        "ct.pinterest.com", "bat.bing.com", "static.ads-twitter.com",
        "analytics.twitter.com"].some(domain) ||
        (domain("s.pinimg.com") && /^\/ct/i.test(u.pathname)) ||
        (domain("facebook.com") && /^\/tr(?:\/|$)/i.test(u.pathname)) ||
        (domain("googletagmanager.com") && (/^\/(gtm|ns\.html)/i.test(u.pathname) ||
          /^AW-/i.test(u.searchParams.get("id") || "")));
      const analytics = (domain("plausible.io") && /^\/(?:js\/|api\/event)/i.test(u.pathname)) ||
        (domain("cdn.usefathom.com") && /^\/script\.js/i.test(u.pathname)) ||
        (domain("api.mixpanel.com")) ||
        (domain("api2.amplitude.com")) ||
        ["google-analytics.com", "analytics.google.com", "clarity.ms",
        "hotjar.com"].some(domain) ||
        (domain("googletagmanager.com") && /^\/gtag/i.test(u.pathname));
      const external = (domain("fast.wistia.net")) ||
        (domain("www.dailymotion.com") && /^\/embed\//i.test(u.pathname)) ||
        (domain("player.twitch.tv")) ||
        (domain("www.loom.com") && /^\/embed\//i.test(u.pathname)) ||
        ["fonts.googleapis.com", "fonts.gstatic.com", "youtube.com",
        "youtube-nocookie.com", "vimeo.com", "youtu.be"].some(domain) ||
        (domain("open.spotify.com") && /^\/embed/i.test(u.pathname)) ||
        (domain("w.soundcloud.com") && /^\/player/i.test(u.pathname)) ||
        domain("maps.google.com") || (domain("google.com") && /^\/maps/i.test(u.pathname));
      return (marketing && state.marketing !== true) ||
        (analytics && state.analytics !== true) || (external && state.external !== true);
    } catch {
      return false;
    }
  }
  const send = window.fetch;
  if (typeof send === "function") {
    try {
      window.fetch = function (input, ...args) {
        if (blocked(input)) return Promise.reject(new TypeError("Siteflix: consent required"));
        return send.call(window, input, ...args);
      };
    } catch {}
  }
  // Bind the resolved URL at open, check current consent at send.
  // open() can synchronously dispatch readystatechange.
  const xhr = window.XMLHttpRequest?.prototype;
  if (xhr && typeof xhr.open === "function" && typeof xhr.send === "function") {
    const destinations = new WeakMap();
    const open = xhr.open, transmit = xhr.send;
    try {
      xhr.open = function (method, url, ...rest) {
        if (arguments.length < 2) return open.apply(this, arguments);
        const raw = String(url);
        let resolved = raw;
        try { resolved = new URL(raw, document.baseURI).href; } catch {}
        const previous = destinations.get(this);
        destinations.set(this, resolved);
        try {
          return open.call(this, method, resolved, ...rest);
        } catch (err) {
          if (previous === undefined) destinations.delete(this);
          else destinations.set(this, previous);
          throw err;
        }
      };
      xhr.send = function (...args) {
        const target = destinations.get(this);
        if (target && blocked(target)) throw new TypeError("Siteflix: consent required");
        return transmit.apply(this, args);
      };
    } catch {}
  }
  const nav = window.navigator;
  const beacon = nav?.sendBeacon;
  if (typeof beacon === "function") {
    try {
      nav.sendBeacon = function (url, ...args) {
        if (blocked(url)) return false;
        return beacon.call(nav, url, ...args);
      };
    } catch {}
  }
  function hold(node, key, value) {
    // Inspect browser-normalized hosts as well as mixed raw attribute values.
    let probe = String(value);
    try {
      const url = new URL(probe, document.baseURI);
      probe += " " + url.hostname.replace(/\.$/, "") + url.pathname + url.search;
    } catch {}
    const cats = Object.keys(rules).filter((c) => rules[c].test(probe));
    if (Object.keys(custom).length) {
      for (const entry of String(value).match(/(?:https?:)?\/\/[^\s"',<>]+/gi)||[]) {
        try { cats.push(...customCategories(new URL(entry,document.baseURI).hostname.replace(/\.$/,""))); } catch {}
      }
    }
    const queue = pending.get(node) || new Map();
    queue.delete(key);
    if (!queue.size) pending.delete(node);
    if (cats.every((c) => state[c] === true)) return false;
    queue.set(key, { value, cats });
    pending.set(node, queue);
    remove.call(node, key);
    return true;
  }
  const targets = [
    [HTMLScriptElement, "src"],
    [HTMLIFrameElement, "src"],
    [HTMLIFrameElement, "srcdoc"],
    [HTMLImageElement, "src"],
    [HTMLImageElement, "srcset"],
    [HTMLSourceElement, "srcset"],
    [HTMLSourceElement, "src"],
    [HTMLLinkElement, "imageSrcset"],
    ...(window.HTMLMediaElement ? [[HTMLMediaElement, "src"]] : []),
    ...(window.HTMLVideoElement ? [[HTMLVideoElement, "poster"]] : []),
    [HTMLLinkElement, "href"],
  ];
  const matches = (node, key) =>
    targets.some(([type, k]) => node instanceof type && k.toLowerCase() === key);
  for (const [type, key] of targets) {
    const d = Object.getOwnPropertyDescriptor(type.prototype, key);
    if (!d?.configurable || !d.set) continue;
    Object.defineProperty(type.prototype, key, {
      ...d,
      set(value) {
        if (!hold(this, key.toLowerCase(), value)) d.set.call(this, value);
      },
    });
  }
  Element.prototype.setAttribute = function (key, value) {
    const k = String(key).toLowerCase();
    if (matches(this, k) && hold(this, k, value)) return;
    return set.call(this, key, value);
  };
  const setNS = Element.prototype.setAttributeNS;
  if (setNS) Element.prototype.setAttributeNS = function (ns, key, value) {
    const k = String(key).toLowerCase();
    if (!ns && matches(this, k) && hold(this, k, value)) return;
    return setNS.call(this, ns, key, value);
  };
  const removeNS = Element.prototype.removeAttributeNS;
  if (removeNS) Element.prototype.removeAttributeNS = function (ns, key) {
    if (!ns && matches(this, key)) return this.removeAttribute(key);
    return removeNS.call(this, ns, key);
  };
  Element.prototype.removeAttribute = function (key) {
    const q = pending.get(this);
    if (q) {
      q.delete(String(key).toLowerCase());
      if (!q.size) pending.delete(this);
    }
    return remove.call(this, key);
  };
  window.siteflixccGuard = (next) => {
    state = { ...next };
    for (const [node, q] of pending) {
      for (const [key, { value, cats }] of q)
        if (cats.every((c) => state[c] === true)) {
          q.delete(key);
          try { set.call(node, key, value); } catch { /* isolated setter failure */ }
        }
      if (!q.size) pending.delete(node);
    }
  };
})();
