const root = document.querySelector('[data-sales-analytics]');
if (root) {
    let data = JSON.parse(root.querySelector('[data-analytics-initial]').textContent);
    let request;
    const node = name => root.querySelector(`[data-${name}]`);
    const money = value => value === null ? 'Not entered' : `MVR ${(value / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    const put = (name, text) => { node(name).textContent = text; };
    const percent = value => value === null ? '—' : `${value > 0 ? '+' : ''}${value}%`;
    function render() {
        put('latest-sales', money(data.latestValue)); put('latest-date', data.latestDate || 'No sales entries yet');
        put('prior-sales', money(data.priorDayValue)); put('prior-date', data.priorDayDate || '—'); put('day-change', percent(data.dailyChange));
        put('chart-current-month', data.currentLabel); put('current-legend', data.currentLabel); put('previous-legend', data.previousLabel);
        node('previous-legend-wrap').hidden = !node('show-previous').checked;
        put('chart-completeness', `${data.currentRecordedDays} recorded days this month · ${data.previousRecordedDays} in the comparable previous period. Change: ${percent(data.monthlyChange)}`);
        put('full-previous', `Full ${data.previousLabel}: ${money(data.previousFullTotal)}`);
        put('invalid-sales', `${data.invalidEntries} non-numeric sales entries excluded.`); node('invalid-sales').hidden = !data.invalidEntries;
        const comparison = node('month-comparison'); comparison.replaceChildren();
        const maximum = Math.max(data.currentTotal, data.previousComparableTotal, 1);
        [[data.currentPeriod, data.currentTotal, 'current'], [data.previousPeriod, data.previousComparableTotal, 'previous']].forEach(([label, value, kind]) => {
            const row = document.createElement('div'); row.className = 'month-sales-bar';
            const heading = document.createElement('div'); const caption = document.createElement('span'); caption.textContent = label;
            const amount = document.createElement('strong'); amount.textContent = money(value); heading.append(caption, amount);
            const track = document.createElement('div'); track.className = 'month-bar-track'; const bar = document.createElement('i'); bar.className = kind; bar.style.width = `${value / maximum * 100}%`; track.append(bar); row.append(heading, track); comparison.append(row);
        });
        const table = document.createElement('table'); table.className = 'sales-figures-table mobile-cards'; const head = table.createTHead().insertRow();
        ['Day', data.currentLabel, data.previousLabel].forEach(label => { const th = document.createElement('th'); th.textContent = label; head.append(th); });
        const body = table.createTBody(); data.current.forEach((value, index) => {
            const row = body.insertRow();
            [index + 1, value === null ? '—' : money(value), data.previous[index] === null ? '—' : money(data.previous[index])].forEach((text, column) => {
                const cell = row.insertCell(); cell.textContent = text; cell.dataset.label = ['Day', data.currentLabel, data.previousLabel][column];
                if (text === '—') { cell.className = 'cell-empty'; cell.setAttribute('aria-label', 'No sales entered'); }
            });
        });
        node('chart-data-table').replaceChildren(table);
        draw();
    }
    function draw() {
        const host = node('daily-chart'); const width = Math.max(host.clientWidth, 280); const height = 240; const left = 58, right = width - 16, top = 18, bottom = 204;
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', `0 0 ${width} ${height}`); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', `Daily sales in ${data.currentLabel}, compared with ${data.previousLabel}`);
        const add = (tag, attrs, text) => { const el = document.createElementNS(svg.namespaceURI, tag); Object.entries(attrs).forEach(([key, value]) => el.setAttribute(key, value)); if (text !== undefined) el.textContent = text; svg.append(el); return el; };
        const series = [[data.current, data.currentMonth, 'current']]; if (node('show-previous').checked) series.unshift([data.previous, data.previousMonth, 'previous']);
        const max = Math.max(100, ...series.flatMap(([values]) => values.filter(value => value !== null)));
        const x = index => left + index / (data.current.length - 1) * (right - left); const y = value => bottom - value / max * (bottom - top);
        for (let tick = 0; tick <= 3; tick++) { const value = max * tick / 3; add('line', { x1: left, x2: right, y1: y(value), y2: y(value), class: 'sales-grid-line' }); add('text', { x: left - 8, y: y(value) + 4, 'text-anchor': 'end', class: 'sales-axis' }, new Intl.NumberFormat(undefined, { notation: 'compact', maximumFractionDigits: 1 }).format(value / 100)); }
        [1, 5, 10, 15, 20, 25, data.current.length].forEach(day => add('text', { x: x(day - 1), y: bottom + 24, 'text-anchor': 'middle', class: 'sales-axis' }, day));
        let points = 0;
        series.forEach(([values, month, kind]) => {
            let path = '', connected = false;
            values.forEach((value, index) => { if (value === null) { connected = false; return; } path += `${connected ? 'L' : 'M'}${x(index)},${y(value)} `; connected = true; });
            add('path', { d: path, class: `sales-line ${kind}`, fill: 'none' });
            values.forEach((value, index) => { if (value === null) return; points++; const label = `${month}-${String(index + 1).padStart(2, '0')}: ${money(value)}`; const circle = add('circle', { cx: x(index), cy: y(value), r: 4, tabindex: 0, class: `sales-point ${kind}`, 'aria-label': label }); const title = document.createElementNS(svg.namespaceURI, 'title'); title.textContent = label; circle.append(title); ['focus', 'pointerenter', 'click'].forEach(event => circle.addEventListener(event, () => put('chart-point', label))); });
        });
        if (!points) add('text', { x: (left + right) / 2, y: 100, 'text-anchor': 'middle', class: 'sales-axis' }, 'No sales entries for these months');
        host.replaceChildren(svg);
    }
    async function refresh() {
        request?.abort(); request = new AbortController(); root.setAttribute('aria-busy', 'true');
        try { const url = new URL(root.dataset.analyticsUrl, location.origin); url.searchParams.set('date', root.dataset.entryDate); url.searchParams.set('sales_scope', node('sales-scope').value); url.searchParams.set('sales_basis', node('sales-basis').value); const response = await fetch(url, { signal: request.signal, headers: { Accept: 'application/json' }, credentials: 'same-origin' }); if (!response.ok) throw new Error(); data = await response.json(); node('chart-error').hidden = true; render(); }
        catch (error) { if (error.name !== 'AbortError') node('chart-error').hidden = false; }
        finally { root.removeAttribute('aria-busy'); }
    }
    node('sales-scope').addEventListener('change', refresh); node('show-previous').addEventListener('change', render); node('sales-basis').addEventListener('change', refresh); node('refresh-sales-charts').addEventListener('click', refresh);
    document.addEventListener('sales:updated', refresh); new ResizeObserver(draw).observe(node('daily-chart')); render();
}
