(() => {
  const f = document.getElementById("siteflixcc-design");
  if (!f) return;
  const q = (k) => f.querySelector('[data-design="' + k + '"]'),
    v = (k) => q(k).value,
    stage = document.getElementById("siteflixcc-stage"),
    demo = document.getElementById("siteflixcc-demo"),
    logo = document.getElementById("siteflixcc-demo-logo");
  const texts = {
    de: {
      title: "Deine Privatsphäre",
      body: "Optionale Dienste werden erst nach deiner Auswahl geladen.",
      reject: "Nur notwendige",
      accept: "Alle akzeptieren",
      save: "Auswahl speichern",
      settings: "Cookie-Einstellungen",
    },
    en: {
      title: "Your privacy",
      body: "Optional services are loaded after your selection.",
      reject: "Necessary only",
      accept: "Accept all",
      save: "Save selection",
      settings: "Cookie settings",
    },
  };
  const byId = id => document.getElementById("siteflixcc-" + id);
  const de = document.documentElement.lang.startsWith("de");
  const presets = [
    ["Siteflix", "#ffffff", "#142543", "#2459d3", "right", 460, 16, 8, "system-ui"],
    ["Midnight", "#101c33", "#f3f7ff", "#66e4ce", "center", 520, 22, 14, "system-ui"],
    ["Alpine", "#f0fbf7", "#14372f", "#086554", "bottom", 780, 12, 24, "Arial"],
    ["Editorial", "#fff8ed", "#342418", "#904121", "left", 490, 4, 4, "Georgia"],
  ];
  function luminance(hex) {
    const rgb = hex.slice(1).match(/../g).map(x => parseInt(x,16)/255)
      .map(c => c <= 0.04045 ? c/12.92 : ((c+0.055)/1.055)**2.4);
    return rgb[0]*0.2126 + rgb[1]*0.7152 + rgb[2]*0.0722;
  }
  function ratio(a,b) {
    const x=luminance(a), y=luminance(b);
    return (Math.max(x,y)+0.05)/(Math.min(x,y)+0.05);
  }
  const limits = {text:4.5,accent:3};
  function check() {
    const values = Object.keys(limits).map(k => ratio(v(k),v("background")));
    const warn = values[0]<limits.text || values[1]<limits.accent;
    byId("ratios").textContent = "Text " + values[0].toFixed(2) + ":1 (≥ 4.5) · " +
      (de?"Schaltflächenrand ":"Button border ") + values[1].toFixed(2) + ":1 (≥ 3) · " +
      (warn ? (de?"Kontrast prüfen":"Review contrast") : "OK");
    byId("check").dataset.warning=String(warn);
    byId("repair").disabled=!warn;
  }
  let previous;
  function remember() {
    previous = [...f.querySelectorAll("[data-design]")].map(n=>[n,n.value,n.checked]);
    previous.image = [logo.src,logo.hidden];
    byId("undo").disabled=false;
  }
  byId("undo").onclick=()=>{
    if(!previous) return;
    for(const [n,value,checked] of previous) {
      n.value=value;
      if(n.type==="checkbox") n.checked=checked;
    }
    [logo.src,logo.hidden]=previous.image;
    previous=null;
    byId("undo").disabled=true;
    render();
  };
  byId("repair").onclick=()=>{
    remember();
    const bg=v("background");
    const best=ratio(bg,"#000000")>ratio(bg,"#ffffff")?"#000000":"#ffffff";
    for(const [key,min] of Object.entries(limits))
      if(ratio(bg,v(key))<min) q(key).value=best;
    render();
  };
  for(const [name,background,text,accent,position,width,radius,button,font] of presets) {
    const b=document.createElement("button");
    b.type="button";
    b.textContent=name;
    Object.assign(b.style,{background,color:text,borderColor:accent,fontFamily:font});
    b.onclick=()=>{
      remember();
      const design={background,text,accent,position,width,radius,button,font,size:16,padding:24,border:1};
      for(const [key,val] of Object.entries(design)) q(key).value=val;
      q("shadow").checked=true;
      render();
    };
    byId("presets").append(b);
  }
  function render() {
    check();
    const l = document.getElementById("siteflixcc-preview-lang").value,
      p = v("position");
    stage.style.maxWidth = ({mobile:"375px",tablet:"768px"})[byId("preview-device").value] || "100%";
    demo.lang=l;
    stage.style.alignItems =
      p === "top" ? "flex-start" : p === "center" ? "center" : "flex-end";
    stage.style.justifyContent =
      p === "right" ? "flex-end" : p === "left" ? "flex-start" : "center";
    Object.assign(demo.style, {
      fontFamily: v("font"),
      fontSize: v("size") + "px",
      padding: v("padding") + "px",
      borderWidth: v("border") + "px",
      background: v("background"),
      color: v("text"),
      width: v("width") + "px",
      borderRadius: v("radius") + "px",
      boxShadow: q("shadow").checked ? "0 12px 40px #0003" : "none",
    });
    demo.querySelectorAll("[data-preview]").forEach((n) => {
      const k = n.dataset.preview;
      n.textContent = v(l + "_" + k) || texts[l][k];
      if (n.tagName === "BUTTON") {
        n.style.borderRadius = v("button") + "px";
        n.style.background = v("background");
        n.style.color = v("text");
        n.style.borderColor = v("accent");
      }
    });
    document.getElementById("siteflixcc-demo-cats").textContent =
      l === "de"
        ? "☐ Statistik\n☐ Marketing\n☐ Externe Medien"
        : "☐ Analytics\n☐ Marketing\n☐ External media";
  }
  // Do not let an old snapshot overwrite later manual edits.
  function discardUndo() {
    previous = null;
    byId("undo").disabled = true;
  }
  f.addEventListener("input", e => {
    if (e.target.dataset.design) discardUndo();
    render();
  });
  f.addEventListener("change", render);
  document.getElementById("siteflixcc-logo-pick").onclick = () => {
    const m = wp.media({ multiple: false, library: { type: "image" } });
    m.on("select", () => {
      const a = m.state().get("selection").first().toJSON();
      remember();
      q("logo").value = a.id;
      logo.src = a.url;
      logo.hidden = false;
    });
    m.open();
  };
  document.getElementById("siteflixcc-logo-clear").onclick = () => {
    remember();
    q("logo").value = 0;
    logo.hidden = true;
  };
  document.getElementById("siteflixcc-design-reset").onclick = () => {
    remember();
    for (const [k, val] of Object.entries({
      accent: "#2459d3",
      background: "#ffffff",
      text: "#172033",
      position: "right",
      font: "system-ui",
      size: 16,
      padding: 24,
      border: 1,
      button: 8,
      width: 460,
      radius: 16,
    }))
      q(k).value = val;
    q("shadow").checked = true;
    f.querySelectorAll("input[type=text]").forEach((n) => (n.value = ""));
    q("logo").value = 0;
    logo.hidden = true;
    render();
  };
  render();
})();
