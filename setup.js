(() => {
  const form=document.getElementById("siteflixcc-start");
  if (!form) return;
  const de=document.documentElement.lang.startsWith("de");
  function render(){
    const data=new FormData(form);
    const parts=[
      data.get("region").toUpperCase(),data.get("locale_mode").toUpperCase(),
      data.get("days")+(de?" Tage":" days"),
      data.getAll("services[]").length+(de?" Dienste":" services"),
      data.getAll("categories[]").length+(de?" optionale Kategorien":" optional categories"),
      "Google "+(data.has("google")?"✓":"–"),
      data.has("enabled")?(de?"Aktiv nach Speichern":"Active after saving"):(de?"Aus nach Speichern":"Off after saving")
    ];
    document.getElementById("siteflixcc-review").textContent=parts.join(" · ");
  }
  form.addEventListener("input",render);
  form.addEventListener("change",render);
  render();
})();
