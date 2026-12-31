(() => {
  "use strict";
  const de = (document.documentElement.lang || navigator.language).startsWith("de");
  const tr = (a,b) => de ? a : b;
  const patterns = [
    ["_ga", /^_ga(?:_|$)/],
    ["_gid", /^_gid$/],
    ["_gat", /^_gat(?:_|$)/],
    ["_gcl", /^_gcl_/],
    ["_fbp", /^_fbp$/],
    ["_fbc", /^_fbc$/],
    ["_clck", /^_clck$/],
    ["_clsk", /^_clsk$/],
    ["_hj", /^_hj(?:Session|AbsoluteSession|FirstSeen)/],
    ["_pk", /^_pk_(?:id|ses|ref|cvar)\./],
    ["_pin_unauth", /^_pin_unauth$/],
    ["_uetsid", /^_uetsid$/],
    ["_uetvid", /^_uetvid$/],
    ["_ttp", /^_ttp$/],
    ["PHPSESSID", /^PHPSESSID$/],
    ["wordpress_test_cookie", /^wordpress_test_cookie$/],
    ["wp_woocommerce_session", /^wp_woocommerce_session_/],
    ["woocommerce_cart_hash", /^woocommerce_cart_hash$/],
    ["woocommerce_items_in_cart", /^woocommerce_items_in_cart$/],
  ];
  let end;
  function scan() {
    const families=new Set();
    let other=0;
    for(const entry of document.cookie.split(";")) {
      const name=entry.split("=",1)[0].trim();
      if(!name) continue;
      const match=patterns.find(([,re])=>re.test(name));
      if(match) families.add(match[0]);
      else other++;
    }
    return {families:[...families].sort(),other};
  }
  function start() {
    if(end) end();
    const host=document.createElement("div");
    host.id="siteflixcc-audit";
    host.style.cssText="position:fixed;z-index:2147483647;top:52px;left:8px;max-width:calc(100vw - 16px);width:345px";
    const root=host.attachShadow({mode:"open"});
    const node=(tag,text,parent=root)=>{
      const n=document.createElement(tag);
      n.textContent=text;
      parent.append(n);
      return n;
    };
    node("style",":host{all:initial}section{font:14px/1.45 system-ui;color:#183451;background:#fff;border-radius:14px;padding:16px;box-shadow:0 8px 40px #10234538;border:1px solid #abc0da;max-height:55vh;overflow:auto;overflow-wrap:anywhere}h2{font-size:18px;margin:0}p{margin:9px 0}button{background:#164894;color:white;border:0;border-radius:7px;padding:9px 12px;margin:3px;cursor:pointer}button:focus-visible{outline:3px solid #ce7d13}strong{color:#176453}");
    const panel=node("section","");
    const title=tr("Lokaler Cookie-Test","Local cookie test");
    panel.setAttribute("aria-label",title);
    node("h2",title,panel);
    node("p",tr("Nur hier sichtbare Cookies. Vorhandene Cookies können aus früheren Besuchen stammen.","Visible cookies only. Existing cookies may come from previous visits."),panel);
    const clock=node("strong","",panel);
    const current=node("p","",panel),added=node("p","",panel),gone=node("p","",panel);
    const retry=node("button",tr("Neu starten","Restart"),panel);
    const close=node("button",tr("Schliessen","Close"),panel);
    document.body.append(host);
    let timer,initial;
    const began=Date.now();
    const list=names=>names.join(", ")||"—";
    function stop(){
      clearInterval(timer);
      document.removeEventListener("siteflixcc:consent",tick);
      window.removeEventListener("pagehide",cleanup);
    }
    function cleanup(){
      stop();
      host.remove();
      end=null;
    }
    function tick(){
      const seconds=Math.max(0,30-Math.floor((Date.now()-began)/1000));
      try {
        const now=scan();
        if(!initial) initial=now;
        current.textContent=tr("Aktuell · ","Current · ")+list(now.families)+tr(" | Weitere · "," | Other · ")+now.other;
        added.textContent=tr("Neu seit Start · ","Added since start · ")+list(now.families.filter(x=>!initial.families.includes(x)));
        gone.textContent=tr("Entfallen · ","Removed · ")+list(initial.families.filter(x=>!now.families.includes(x)));
        clock.textContent=seconds?seconds+" s":tr("Abgeschlossen","Completed");
        if(!seconds) stop();
      } catch {
        stop();
        clock.textContent=tr("Zugriff nicht möglich","Access unavailable");
      }
    }
    end=cleanup;
    retry.onclick=start;
    close.onclick=cleanup;
    panel.addEventListener("keydown",e=>{if(e.key==="Escape")cleanup()});
    document.addEventListener("siteflixcc:consent",tick);
    window.addEventListener("pagehide",cleanup);
    timer=setInterval(tick,1000);
    tick();
    close.focus();
  }
  document.addEventListener("click",e=>{
    if(!e.target.closest?.("#wp-admin-bar-siteflixcc-audit a"))return;
    e.preventDefault();
    start();
  });
})();
