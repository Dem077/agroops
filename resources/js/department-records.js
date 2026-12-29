function refreshRecords(section) {
    const key = section.dataset.recordSection;
    const selected = section.querySelector('[data-record-filter]')?.value || '';
    const body = section.querySelector('[data-record-rows] tbody');
    let visible = 0, total = 0;
    section.querySelectorAll('[data-record-rows] tbody tr:not(.table-empty-row)').forEach(row => {
        const field = col => row.querySelector(`[data-col="${col}"]`);
        const value = col => field(col)?.value ?? row.querySelectorAll('td')[col]?.querySelector('.readonly-cell')?.textContent.trim() ?? '';
        const has = col => value(col) !== '' && value(col) !== '—';
        if (key === 'centreSales' && field(5)) field(5).value = has(3) && has(4) ? (Number(value(3)) * Number(value(4))).toFixed(2) : '';
        if (key === 'centreInventory' && field(8)) field(8).value = [3,4,5,6,7].some(has) ? (Number(value(3)) + Number(value(4)) - Number(value(5)) - Number(value(6)) + Number(value(7))).toFixed(2) : '';
        row.hidden = Boolean(selected && value(0) !== selected);
        if (!row.hidden) { visible++; if (key === 'centreSales' && has(5)) total += Number(value(5)); }
    });
    if (visible === 0 && !body.querySelector('.table-empty-row')) {
        const headers = [...section.querySelectorAll('[data-record-rows] thead th')];
        for (let index = 0; index < 3; index++) {
            const row = body.insertRow(); row.className = 'table-empty-row table-placeholder-row'; row.setAttribute('aria-label', section.dataset.recordEmptyLabel);
            headers.forEach(header => {
                const cell = row.insertCell(); cell.dataset.label = header.textContent.trim();
                const dash = document.createElement('span'); dash.className = 'readonly-cell cell-empty'; dash.textContent = '—'; dash.setAttribute('aria-label', 'Not entered'); cell.append(dash);
            });
        }
    } else if (visible > 0) {
        body.querySelectorAll('.table-empty-row').forEach(row => row.remove());
    }
    const display = section.querySelector('[data-record-total]');
    if (display) display.textContent = key === 'centreSales' ? `MVR ${total.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}` : String(visible);
    const empty = section.querySelector('[data-record-filter-empty]'); if (empty) empty.hidden = !selected || visible > 0;
}
// Each action retains the normal board autosave and version conflict protection.
document.querySelectorAll('[data-record-section]').forEach(section => {
    section.querySelector('[data-record-filter]')?.addEventListener('change', () => refreshRecords(section));
    section.addEventListener('input', event => { if (event.target.matches('[data-col]')) refreshRecords(section); });
    section.addEventListener('change', event => { if (event.target.matches('[data-col]')) refreshRecords(section); });
    section.querySelectorAll('[data-add-record]').forEach(button => button.addEventListener('click', () => {
        const body = section.querySelector('[data-record-rows] tbody');
        const rows = [...body.querySelectorAll('tr:not(.table-empty-row)')];
        if (rows.length >= 200) return;
        const index = Math.max(-1, ...rows.map(row => Number(row.querySelector('[name]')?.name.match(/\[rows\]\[(\d+)\]/)?.[1] || 0))) + 1;
        const fragment = section.querySelector('template').content.cloneNode(true); const row = fragment.querySelector('tbody tr');
        row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', index); });
        const key = section.dataset.recordSection;
        const set = (column, value) => { const field = row.querySelector(`[data-col="${column}"]`); if (field) field.value = value; };
        if (key === 'islandRequests') { set(0, 'L. Gaadhoo'); set(7, 'Requested'); }
        if (key === 'islandPrices') set(0, section.dataset.recordDate);
        if (key === 'coordinatorLog') { const now = new Date(); set(0, `${section.dataset.recordDate}T${String(now.getHours()).padStart(2,'0')}:${String(now.getMinutes()).padStart(2,'0')}`); }
        if (key === 'centreSales' || key === 'centreInventory') set(0, section.querySelector('[data-record-filter]').value);
        body.querySelectorAll('.table-empty-row').forEach(row => row.remove()); body.append(row); section.querySelector('[data-record-empty]').disabled = true;
        row.querySelector('[data-col]').dispatchEvent(new Event('input', {bubbles:true}));
        row.scrollIntoView({behavior:'smooth', block:'center'}); row.querySelector('[data-col]').focus({preventScroll:true});
    }));
    section.addEventListener('click', event => {
        const button = event.target.closest('[data-remove-record]'); if (!button) return;
        button.closest('tr').remove(); const empty = section.querySelector('[data-record-empty]');
        empty.disabled = section.querySelectorAll('[data-record-rows] tbody tr:not(.table-empty-row)').length > 0;
        refreshRecords(section); empty.dispatchEvent(new Event('input', {bubbles:true}));
    });
    refreshRecords(section);
});
