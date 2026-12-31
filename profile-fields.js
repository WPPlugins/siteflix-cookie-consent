document.querySelectorAll('form.siteflixcc-profile').forEach((form) => {
    const status = form.querySelector('.siteflixcc-profile-status');
    const fields = Array.from(form.querySelectorAll('textarea[data-field]'));
    function refresh() {
        const missing = fields.filter((field) => !field.value.trim());
        fields.forEach((field) => {
            field.setCustomValidity(missing.includes(field) ? status.dataset.missing + ' · ' + field.dataset.field : '');
        });
        const text = missing.length ? status.dataset.missing + ' · ' + missing.map((field) => field.dataset.field).join(', ') : status.dataset.ready;
        if (status.textContent !== text) status.textContent = text;
    }
    form.addEventListener('input', refresh);
    form.addEventListener('click', refresh);
    refresh();
});
