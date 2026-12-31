(() => {
  const form = document.getElementById("siteflixcc-assistant");
  if (!form) return;
  const button = form.querySelector("button");
  const message = form.querySelector("[role=status]");
  function busy(value) {
    button.disabled = value;
    message.hidden = !value;
    form.setAttribute("aria-busy", String(value));
  }
  form.addEventListener("submit", event => {
    if (button.disabled) return event.preventDefault();
    busy(true);
  });
  window.addEventListener("pageshow", () => busy(false));
})();
