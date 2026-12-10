for (const section of document.querySelectorAll('[data-report-pagination]')) {
    const rows = [...section.querySelectorAll('tbody tr')];
    const size = Number(section.dataset.reportPagination);
    if (rows.length <= size) continue;

    const controls = section.querySelector('.report-pagination');
    const previous = controls.querySelector('[data-page-prev]');
    const next = controls.querySelector('[data-page-next]');
    const status = controls.querySelector('[data-page-status]');
    const pageCount = Math.ceil(rows.length / size);
    let page = 1;

    function render() {
        const start = (page - 1) * size;
        const end = Math.min(start + size, rows.length);
        rows.forEach((row, index) => { row.hidden = index < start || index >= end; });
        previous.setAttribute('aria-disabled', String(page === 1));
        next.setAttribute('aria-disabled', String(page === pageCount));
        status.textContent = 'Page ' + page + ' of ' + pageCount;
    }

    previous.addEventListener('click', () => { if (page > 1) { page--; render(); } });
    next.addEventListener('click', () => { if (page < pageCount) { page++; render(); } });
    controls.hidden = false;
    render();
}
