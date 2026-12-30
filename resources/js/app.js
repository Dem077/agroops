import './pwa';
import './appearance';
import './department-records';
import './sales-charts';
const forms = [...document.querySelectorAll('form[data-autosave]')];
const states = new Map(forms.map(form => [form, { dirty: false, revision: 0, timer: null, promise: null, error: '', blocked: false }]));
const banner = document.querySelector('[data-save-error]');
const globalStatus = document.querySelector('[data-global-status]');

function status() {
    const values = [...states.values()];
    const error = values.find(value => value.error)?.error;
    const busy = values.some(value => value.dirty || value.promise);
    if (globalStatus) {
        globalStatus.classList.toggle('error', Boolean(error));
        globalStatus.classList.toggle('saving', busy && !error);
        globalStatus.replaceChildren(Object.assign(document.createElement('i')), document.createTextNode(error ? 'Save issue' : busy ? 'Saving…' : 'All changes saved'));
    }
    if (banner) { banner.hidden = !error; banner.textContent = error || ''; }
    states.forEach((state, form) => {
        const saving = Boolean(state.promise);
        form.querySelectorAll('[data-save-button]').forEach(button => {
            button.disabled = saving || state.blocked;
            button.textContent = saving ? 'Saving…' : 'Save changes';
        });
        const feedback = form.querySelector('[data-form-save-status]');
        if (feedback) feedback.textContent = state.error ? 'Save failed — your changes are still on screen' : saving ? 'Saving…' : state.dirty ? 'Unsaved changes' : 'All changes saved';
    });
}

async function save(form) {
    const state = states.get(form);
    if (!state || form.dataset.editable === 'false' || state.blocked) return !state?.error;
    clearTimeout(state.timer);
    if (state.promise) {
        const ok = await state.promise;
        return ok && state.dirty ? save(form) : ok;
    }
    if (!state.dirty) return true;
    const revision = state.revision;
    const body = new FormData(form);
    state.promise = (async () => {
        try {
            if (!navigator.onLine) throw new Error('You are offline. Your entries are still on screen; reconnect and edit a field to retry.');
            const response = await fetch(form.action, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) {
                if (response.status === 409) state.blocked = true;
                const validation = Object.values(result.errors || {}).flat()[0];
                throw new Error(response.status === 419 || response.status === 401 ? 'Your session expired. Copy unsaved entries before refreshing and signing in again.' : validation || result.message || 'Could not save. Your entries are still on screen.');
            }
            form.elements.namedItem('version').value = result.version;
            if (form.closest('[data-department]')?.dataset.department === 'sales') document.dispatchEvent(new CustomEvent('sales:updated'));
            if (state.revision === revision) state.dirty = false;
            state.error = '';
            const updated = document.querySelector('[data-updated]');
            if (updated) updated.textContent = new Date(result.saved_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
            return true;
        } catch (error) {
            state.error = error.message;
            return false;
        }
    })();
    status();
    const result = await state.promise;
    state.promise = null;
    status();
    return result;
}

function changed(form) {
    const state = states.get(form);
    if (!state || form.dataset.editable === 'false') return;
    state.dirty = true;
    state.revision++;
    if (!state.blocked) state.error = '';
    clearTimeout(state.timer);
    state.timer = setTimeout(() => save(form), 700);
    updateAttendance(form.closest('[data-department]'));
    updateSalesForecast(form);
    updateOperationsForecast(form);
    status();
}

document.addEventListener('input', event => {
    if (event.target.name && event.target.form?.matches('[data-autosave]')) changed(event.target.form);
});
document.addEventListener('change', event => {
    if (event.target.name && event.target.form?.matches('[data-autosave]')) changed(event.target.form);
    const forecast = event.target.closest('[data-forecast]');
    if (forecast) {
        updateForecast(forecast);
        if (['3', '4'].includes(event.target.dataset.col)) {
            const date = (event.target.closest('tr')?.querySelector('[data-col="3"]')?.value || '').slice(0, 10);
            if ([...forecast.querySelectorAll('[data-forecast-select]')].some(button => button.dataset.forecastSelect === date)) selectForecastDay(forecast, date);
        }
    }
    if (event.target.matches('[data-board-date]')) event.target.form.requestSubmit();
});

async function flushAll() {
    return (await Promise.all(forms.map(form => save(form)))).every(Boolean);
}
document.addEventListener('submit', async event => {
    const form = event.target;
    if (form.dataset.readyToNavigate) return;
    if (form.matches('[data-navigate], #date-form')) {
        event.preventDefault();
        if (await flushAll()) { form.dataset.readyToNavigate = 'true'; form.requestSubmit(); }
    } else if (form.matches('[data-autosave]')) { event.preventDefault(); await save(form); }
});
document.addEventListener('agronat:before-update', event => {
    if (document.querySelector('[data-call-dialog][open]')) event.preventDefault();
    const drafts = [...document.querySelectorAll('form:not([data-autosave])')].some(form => form.method.toLowerCase() !== 'get' && [...form.elements].some(field => {
        if (!field.name || field.type === 'hidden' || field.disabled || field.readOnly) return false;
        if (field.type === 'file') return field.files.length > 0;
        if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
        if (field.tagName === 'SELECT') return [...field.options].some(option => option.selected !== option.defaultSelected && !(field.selectedIndex === 0 && ![...field.options].some(item => item.defaultSelected)));
        return typeof field.defaultValue === 'string' && field.value !== field.defaultValue;
    }));
    if (drafts) event.preventDefault();
    event.detail.waitUntil(flushAll());
});
window.addEventListener('beforeunload', event => {
    if ([...states.values()].some(state => state.dirty || state.promise)) { event.preventDefault(); event.returnValue = ''; }
});
window.addEventListener('online', () => forms.forEach(form => save(form)));

function updateAttendance(section) {
    if (!section) return;
    const counts = { total: 0, P: 0, L: 0, S: 0, O: 0, A: 0 };
    section.querySelectorAll('.roster-table tbody tr').forEach(row => {
        if (row.querySelector('[data-col="0"]')?.value.trim()) {
            counts.total++;
            const attendance = row.querySelector('[data-col="1"]')?.value;
            if (Object.hasOwn(counts, attendance)) counts[attendance]++;
        }
    });
    Object.entries(counts).forEach(([key, value]) => { const node = section.querySelector(`[data-count="${key}"]`); if (node) node.textContent = value; });
}

function updateOperationsForecast(form) {
    const calendar = form.querySelector('[data-operations-forecast]');
    if (!calendar) return;
    const module = form.querySelector('[data-sales-table="work"]');
    if (!module) return;
    calendar.querySelectorAll('[data-operations-day]').forEach(day => {
        const target = day.querySelector('[data-operations-events]');
        target.replaceChildren();
        salesRows(module).forEach(row => {
            const value = column => row.querySelector(`[data-col="${column}"]`)?.value || '';
            if (value(2).slice(0, 10) !== day.dataset.operationsDay) return;
            const card = document.createElement('article'); card.className = 'work-event';
            const type = document.createElement('span'); type.className = 'work-event-type'; type.textContent = `${value(1) || 'Operations'} ${value(2).slice(11, 16)}`;
            const title = document.createElement('strong'); title.textContent = value(0) || 'Task to confirm';
            const owner = document.createElement('span'); owner.textContent = `${value(3) || 'Unassigned'} · ${value(4) || 'To do'}`;
            card.append(type, title, owner);
            if (value(5)) { const notes = document.createElement('span'); notes.textContent = value(5); card.append(notes); }
            target.append(card);
        });
        if (!target.children.length) { const empty = document.createElement('p'); empty.className = 'work-day-empty'; empty.textContent = 'No operations work planned'; target.append(empty); }
    });
}
document.querySelector('[data-toggle-operations-records]')?.addEventListener('click', event => {
    const button = event.currentTarget;
    const expanded = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', String(expanded));
    button.closest('form').querySelectorAll('[data-operations-record]').forEach(section => { section.hidden = !expanded; });
});

function salesRows(module) {
    return [...module.querySelectorAll('.table-scroll tbody tr')].filter(row => row.querySelector('[data-col]'));
}
function updateSalesForecast(form) {
    const calendar = form.querySelector('[data-sales-forecast]');
    if (!calendar) return;
    const sources = [
        { key: 'orders', date: 2, detail: 1, owner: 3, state: 4, type: 'Dispatch' },
        { key: 'contacts', date: 5, detail: 3, owner: 4, state: 2, type: 'Follow-up' },
    ];
    calendar.querySelectorAll('[data-sales-day]').forEach(day => {
        const container = day.querySelector('[data-sales-events]');
        container.replaceChildren();
        sources.forEach(source => {
            const module = form.querySelector(`[data-sales-table="${source.key}"]`);
            salesRows(module).forEach(row => {
                const value = column => row.querySelector(`[data-col="${column}"]`)?.value || '';
                if (value(source.date).slice(0, 10) !== day.dataset.salesDay) return;
                const event = document.createElement('article'); event.className = 'work-event';
                const badge = document.createElement('span'); badge.className = 'work-event-type'; badge.textContent = `${source.type} ${value(source.date).slice(11, 16)}`;
                const customer = document.createElement('strong'); customer.textContent = value(0) || 'Customer to confirm';
                const detail = document.createElement('span'); detail.textContent = value(source.detail) || 'Details to confirm';
                const owner = document.createElement('span'); owner.textContent = `${value(source.owner) || 'Unassigned'} · ${value(source.state) || 'Planned'}`;
                event.append(badge, customer, detail, owner); container.append(event);
            });
        });
        if (!container.children.length) { const empty = document.createElement('p'); empty.className = 'work-day-empty'; empty.textContent = 'No sales activity planned'; container.append(empty); }
    });
}
function addSalesRow(form, key, date, trigger = null) {
    const module = form.querySelector(`[data-sales-table="${key}"]`);
    module.hidden = false;
    if (trigger && !module.contains(trigger)) module.returnFocus = trigger;
    const rows = salesRows(module);
    let row = rows.find(item => [...item.querySelectorAll('[data-col]')].every(input => !input.value.trim()));
    if (!row) {
        if (rows.length >= 200) { states.get(form).error = 'This plan is full. Remove an unused item before adding another.'; status(); return; }
        const index = Math.max(-1, ...rows.map(item => Number(item.querySelector('[name]')?.name.match(/\[rows\]\[(\d+)\]/)?.[1] || 0))) + 1;
        const fragment = module.querySelector('template').content.cloneNode(true);
        row = fragment.querySelector('tbody tr');
        row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(index)); });
        const body = module.querySelector('.table-scroll tbody');
        body.querySelectorAll('.table-empty-row').forEach(row => row.remove());
        body.append(row);
    }
    if (date) row.querySelector(`[data-col="${key === 'contacts' ? 5 : 2}"]`).value = `${date}T09:00`;
    module.querySelector('[data-sales-empty]').disabled = true;
    changed(form);
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    row.querySelector('[data-col="0"]').focus({ preventScroll: true });
}
document.addEventListener('click', event => {
    const operationsPlan = event.target.closest('[data-operations-plan-day]');
    if (operationsPlan) addSalesRow(operationsPlan.closest('form'), 'work', operationsPlan.dataset.operationsPlanDay, operationsPlan);
    const plan = event.target.closest('[data-sales-plan-day]');
    const add = event.target.closest('[data-add-sales-row]');
    const remove = event.target.closest('[data-remove-sales-row]');
    if (plan) addSalesRow(plan.closest('form'), plan.dataset.salesPlanKind || 'orders', plan.dataset.salesPlanDay, plan);
    if (add) addSalesRow(add.closest('form'), add.dataset.addSalesRow, add.dataset.planDate, add);
    const close = event.target.closest('[data-close-sales-editor]');
    if (close) { const editor = close.closest('[data-sales-table]'); editor.hidden = true; editor.returnFocus?.focus(); }
    if (remove) {
        const form = remove.closest('form');
        const module = remove.closest('[data-sales-table]');
        remove.closest('tr').remove();
        module.querySelector('[data-sales-empty]').disabled = salesRows(module).length > 0;
        changed(form);
    }
});

document.addEventListener('change', event => {
    if (!event.target.matches('.roster-table [data-col="0"]')) return;
    const table = event.target.closest('[data-staff-remark-accounts]');
    if (!table) return;
    const accounts = JSON.parse(table.dataset.staffRemarkAccounts);
    const button = event.target.closest('tr').querySelector('[data-staff-remark]');
    const id = accounts[event.target.value.trim().toLowerCase()] || '';
    button.dataset.staffRemark = String(id);
    button.disabled = !id;
    button.setAttribute('aria-label', `Send remark to ${event.target.value || 'selected staff'}`);
});
document.addEventListener('click', event => {
    const button = event.target.closest('[data-staff-remark]');
    if (!button || button.disabled || !button.dataset.staffRemark) return;
    const section = button.closest('[data-department]');
    const dialog = section.querySelector('[data-staff-remark-dialog]');
    const form = dialog.querySelector('form');
    form.reset();
    form.elements.recipient_id.value = button.dataset.staffRemark;
    form.elements.client_token.value = window.crypto?.randomUUID?.() || form.elements.client_token.defaultValue;
    dialog.querySelector('[data-staff-remark-name]').textContent = button.closest('tr').querySelector('[data-col="0"]').value;
    dialog.returnFocus = button;
    dialog.showModal();
    form.elements.body.focus();
});
document.querySelectorAll('[data-staff-remark-dialog]').forEach(dialog => {
    dialog.querySelectorAll('[data-close-staff-remark]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => dialog.returnFocus?.focus());
    if (dialog.hasAttribute('data-show-remark-errors')) dialog.showModal();
});

document.querySelectorAll('[data-plan-day]').forEach(button => button.addEventListener('click', () => {
    const form = button.closest('form');
    const editor = form.querySelector('.production-event-editor');
    editor.hidden = false;
    editor.returnFocus = button;
    const forecast = editor.querySelector('[data-forecast]');
    selectForecastDay(forecast, button.dataset.planDay);
    editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
    forecast.querySelector(`[data-add-arrival="${button.dataset.planDay}"]`)?.focus({ preventScroll: true });
}));

document.querySelectorAll('[data-close-event-editor]').forEach(button => button.addEventListener('click', () => {
    const editor = button.closest('.production-event-editor');
    editor.hidden = true;
    editor.returnFocus?.focus();
}));

function selectForecastDay(section, date) {
    section.querySelectorAll('[data-forecast-select]').forEach(button => {
        const selected = button.dataset.forecastSelect === date;
        button.setAttribute('aria-selected', String(selected));
        button.tabIndex = selected ? 0 : -1;
    });
    section.querySelectorAll('[data-forecast-day]').forEach(panel => {
        if (panel.dataset.forecastDay !== 'other') panel.hidden = panel.dataset.forecastDay !== date;
    });
}
document.addEventListener('click', event => {
    const button = event.target.closest('[data-forecast-select]');
    if (button) selectForecastDay(button.closest('[data-forecast]'), button.dataset.forecastSelect);
});
document.addEventListener('keydown', event => {
    const button = event.target.closest('[data-forecast-select]');
    if (!button || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    const section = button.closest('[data-forecast]');
    const buttons = [...section.querySelectorAll('[data-forecast-select]')];
    const index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1 : (buttons.indexOf(button) + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
    selectForecastDay(section, buttons[index].dataset.forecastSelect);
    buttons[index].focus();
});

function updateWorkForecast(section) {
    const agenda = section.closest('form')?.querySelector('[data-work-forecast]');
    if (!agenda) return;
    agenda.querySelectorAll('[data-work-day]').forEach(day => {
        const container = day.querySelector('[data-work-events]');
        container.replaceChildren();
        section.querySelectorAll('tr[data-forecast-row]').forEach(row => {
            const values = [...row.querySelectorAll('[data-col]')].map(input => input.value);
            [[3, 'Harvest']].forEach(([column, type]) => {
                if (values[column]?.slice(0, 10) !== day.dataset.workDay) return;
                const event = document.createElement('article'); event.className = 'work-event';
                const badge = document.createElement('span'); badge.className = 'work-event-type'; badge.textContent = `${type} ${column === 4 ? values[4].slice(11, 16) : ''}`;
                const crop = document.createElement('strong'); crop.textContent = values[1] || 'Crop to confirm';
                const detail = document.createElement('span'); detail.textContent = `${values[0] || 'Source to confirm'}${values[2] ? ` · ${values[2]} kg` : ''}`;
                event.append(badge, crop, detail); container.append(event);
            });
        });
        if (!container.children.length) { const empty = document.createElement('p'); empty.className = 'work-day-empty'; empty.textContent = 'No harvest scheduled'; container.append(empty); }
    });
}

function updateForecast(section) {
    const groups = [...section.querySelectorAll('[data-forecast-day]')];
    const rows = [...section.querySelectorAll('tr[data-forecast-row]')];
    const fallback = groups.find(group => group.dataset.forecastDay === 'other');
    rows.forEach(row => {
        const date = (row.querySelector('[data-col="3"]')?.value || '').slice(0, 10);
        const group = groups.find(group => group.dataset.forecastDay === date) || fallback;
        group.querySelector('tbody').append(row);
    });
    groups.forEach(group => {
        const items = [...group.querySelectorAll('tbody tr')];
        if (group === fallback) group.hidden = items.length === 0;
        else {
            const count = section.querySelector(`[data-forecast-tab-count="${group.dataset.forecastDay}"]`);
            if (count) count.textContent = items.length ? `${items.length} planned` : '—';
            const kg = items.reduce((sum, row) => sum + (Number(row.querySelector('[data-col="2"]')?.value) || 0), 0);
            group.querySelector('[data-forecast-total]').textContent = `${items.length} harvests · ${kg.toLocaleString()} kg`;
            group.querySelector('.forecast-empty').hidden = items.length > 0;
            group.querySelector('[data-forecast-table]').hidden = items.length === 0;
        }
    });
    section.querySelector('[data-empty-forecast]').disabled = rows.length > 0;
    updateWorkForecast(section);
}
document.addEventListener('click', event => {
    const link = event.target.closest('a[data-leave-board]');
    if (link && [...states.values()].some(state => state.dirty || state.promise)) { event.preventDefault(); flushAll().then(ok => { if (ok) location.assign(link.href); }); return; }
    const add = event.target.closest('[data-add-arrival]');
    const remove = event.target.closest('[data-remove-arrival]');
    if (add) {
        const section = add.closest('[data-forecast]');
        const template = section.querySelector('template');
        const nextIndex = Math.max(-1, ...[...section.querySelectorAll('tr[data-forecast-row]')].map(row => Number(row.dataset.rowKey))) + 1;
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('tbody tr');
        row.dataset.rowKey = String(nextIndex);
        row.querySelectorAll('[name]').forEach(input => { input.name = input.name.replace('__INDEX__', String(nextIndex)); });
        row.querySelector('[data-col="3"]').value = add.dataset.addArrival;
        add.closest('[data-forecast-day]').querySelector('tbody').append(row);
        updateForecast(section);
        changed(section.closest('form'));
        row.querySelector('input')?.focus();
    }
    if (remove) {
        const section = remove.closest('[data-forecast]');
        remove.closest('tr').remove();
        updateForecast(section);
        changed(section.closest('form'));
    }
});

document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.passwordToggle);
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('title', visible ? 'Hide password' : 'Show password');
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(visible));
    });
});

const stage = document.getElementById('board-stage');
const shell = document.getElementById('board-shell');
const tvButton = document.querySelector('[data-tv-toggle]');
const mobileLayout = window.matchMedia('(max-width: 700px)');
let tvMode = Boolean(tvButton) && !mobileLayout.matches && new URLSearchParams(location.search).get('tv') === '1';
function fitTv() {
    if (!shell || !tvMode) return;
    shell.style.zoom = String(Math.min(innerWidth / Math.max(1920, shell.scrollWidth), innerHeight / Math.max(1, shell.offsetHeight)));
}
function setTv() {
    if (!shell) return;
    stage.classList.toggle('tv-stage', tvMode);
    shell.classList.toggle('tv-board', tvMode);
    document.body.classList.toggle('is-tv', tvMode);
    if (tvButton) tvButton.textContent = tvMode ? 'Exit TV view' : 'TV view';
    tvButton?.setAttribute('aria-pressed', String(tvMode));
    if (!tvMode) shell.style.zoom = '';
    fitTv();
}
if (shell) {
    tvButton?.addEventListener('click', () => { tvMode = !tvMode; setTv(); });
    new ResizeObserver(fitTv).observe(shell);
    window.addEventListener('resize', fitTv);
    mobileLayout.addEventListener('change', () => { if (mobileLayout.matches) { tvMode = false; setTv(); } });
    setTv();
}

async function refreshNotifications() {
    if (document.hidden || !document.querySelector('[data-unread-count]')) return;
    try {
        const response = await fetch('/notifications/count', { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) return;
        const result = await response.json();
        document.querySelectorAll('[data-unread-count]').forEach(node => { node.textContent = result.unread; node.hidden = result.unread === 0; });
    } catch { /* The unread count refreshes after reconnection. */ }
}
if (document.querySelector('[data-unread-count]')) setInterval(refreshNotifications, 30000);

const chat = document.querySelector('[data-chat]');
if (chat) {
    const stream = chat.querySelector('[data-message-stream]');
    const composer = chat.querySelector('[data-message-form]');
    const earlier = chat.querySelector('[data-earlier]');
    let polling = false;
    let queuedUpdate = false;
    let sending = false;
    function renderMessage(message) {
        if (stream.querySelector(`[data-message-id="${message.id}"]`)) return null;
        const article = document.createElement('article');
        article.className = `message-bubble${message.own ? ' own' : ''}`;
        article.dataset.messageId = message.id;
        const heading = document.createElement('div'); heading.className = 'message-author';
        const author = document.createElement('strong'); author.textContent = message.own ? 'You' : message.author;
        const time = document.createElement('time'); time.textContent = message.time;
        heading.append(author, time); article.append(heading);
        if (message.body) { const body = document.createElement('p'); body.textContent = message.body; article.append(body); }
        message.attachments.forEach(file => {
            const link = document.createElement('a'); link.className = 'attachment-link'; link.href = file.url;
            if (file.image) { const img = document.createElement('img'); img.src = file.inline_url; img.alt = file.name; img.loading = 'lazy'; link.append(img); }
            const name = document.createElement('span'); name.textContent = `↓ ${file.name}`; link.append(name); article.append(link);
        });
        return article;
    }
    async function updates(before = null) {
        if (polling) { if (!before) queuedUpdate = true; return; }
        if (document.hidden && !before) return;
        polling = true;
        const items = [...stream.querySelectorAll('[data-message-id]')];
        const url = new URL(chat.dataset.updates, location.origin);
        if (before) url.searchParams.set('before', before);
        else { url.searchParams.set('after', items.at(-1)?.dataset.messageId || '0'); url.searchParams.set('mark_read', '1'); }
        const atBottom = stream.scrollHeight - stream.scrollTop - stream.clientHeight < 100;
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const result = await response.json();
            const fragment = document.createDocumentFragment();
            result.messages.forEach(message => { const node = renderMessage(message); if (node) fragment.append(node); });
            if (!before && result.messages.length === 50) queuedUpdate = true;
            if (before) { const previous = stream.scrollHeight; stream.prepend(fragment); stream.scrollTop += stream.scrollHeight - previous; earlier.hidden = result.messages.length < 50; }
            else { stream.append(fragment); if (atBottom) stream.scrollTop = stream.scrollHeight; }
            refreshNotifications();
        } catch { /* The next poll retries without losing the draft. */ }
        finally { polling = false; if (queuedUpdate) { queuedUpdate = false; queueMicrotask(() => updates()); } }
    }
    composer.addEventListener('submit', async event => {
        event.preventDefault();
        if (sending) return;
        const error = composer.querySelector('[data-message-error]'); error.hidden = true;
        const files = composer.querySelector('input[type="file"]').files;
        if (files.length > 5 || [...files].some(file => file.size > 10 * 1024 * 1024)) { error.textContent = 'Choose up to 5 files, each no larger than 10 MB.'; error.hidden = false; return; }
        if (!composer.elements.body.value.trim() && !files.length) { error.textContent = 'Write a message or choose a file.'; error.hidden = false; return; }
        sending = true; const submit = composer.querySelector('[type="submit"]'); submit.disabled = true;
        try {
            const response = await fetch(composer.action, { method: 'POST', body: new FormData(composer), headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Could not send. Your draft is still here.');
            composer.reset(); composer.elements.client_token.value = result.token;
            composer.querySelector('[data-selected-files]').hidden = true;
            composer.elements.body.style.height = '';
            await updates(); stream.scrollTop = stream.scrollHeight;
        } catch (failure) { error.textContent = failure.message; error.hidden = false; }
        finally { sending = false; submit.disabled = false; }
    });
    earlier.addEventListener('click', () => updates(stream.querySelector('[data-message-id]')?.dataset.messageId));
    window.addEventListener('beforeunload', event => { if (composer.elements.body.value.trim() || composer.querySelector('input[type="file"]').files.length) { event.preventDefault(); event.returnValue = ''; } });
    setInterval(() => { if (!window.staffRealtimeConnected) updates(); }, 5000);
    document.addEventListener('staff:realtime', event => { if (event.detail.kind === 'message' && chat.dataset.updates.includes(`/messages/${event.detail.data.conversation_id}/`)) updates(); });
    document.addEventListener('staff:reconnected', () => updates());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) updates(); });
    stream.scrollTop = stream.scrollHeight;
}

const peopleSearch = document.querySelector('[data-people-search]');
peopleSearch?.addEventListener('input', () => {
    const term = peopleSearch.value.trim().toLocaleLowerCase();
    document.querySelectorAll('.people-picker label').forEach(label => { label.hidden = !(label.dataset.personSearch || label.textContent.toLocaleLowerCase()).includes(term); });
});
const conversationForm = document.querySelector('.new-conversation form');
conversationForm?.addEventListener('change', event => {
    const direct = conversationForm.elements.type.value === 'direct';
    const members = [...conversationForm.querySelectorAll('input[name="participants[]"]')];
    if (direct && event.target.matches('input[name="participants[]"]') && event.target.checked) members.forEach(input => { if (input !== event.target) input.checked = false; });
    if (direct && event.target.name === 'type') { let kept = false; members.forEach(input => { if (input.checked) { input.checked = !kept; kept = true; } }); }
    conversationForm.elements.name.required = !direct;
    conversationForm.querySelector('[data-group-name]').hidden = direct;
    conversationForm.querySelector('[data-picker-hint]').textContent = direct ? 'Select one colleague for a direct message.' : 'Select colleagues to join your group. Everyone in the group can send messages.';
});


const liveClock = document.querySelector('[data-live-clock]');
if (liveClock) {
    const startedAt = Date.now();
    const serverTime = Date.parse(liveClock.dateTime);
    const dateFormatter = new Intl.DateTimeFormat('en-GB', { timeZone: liveClock.dataset.timezone, weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' });
    const clockFormatter = new Intl.DateTimeFormat('en-GB', {
        timeZone: liveClock.dataset.timezone,
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true,
    });
    const tick = () => {
        const current = new Date(serverTime + Date.now() - startedAt);
        liveClock.dateTime = current.toISOString();
        const dateNode = liveClock.querySelector('[data-live-date]');
        const timeNode = liveClock.querySelector('[data-live-time]');
        if (dateNode && timeNode) { dateNode.textContent = dateFormatter.format(current); timeNode.textContent = clockFormatter.format(current); }
        else liveClock.textContent = `${dateFormatter.format(current)} · ${clockFormatter.format(current)}`;
    };
    tick();
    setInterval(tick, 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) tick(); });
}


const newChatDialog = document.querySelector('[data-new-chat-dialog]');
document.querySelectorAll('[data-new-chat]').forEach(button => button.addEventListener('click', () => newChatDialog.showModal()));
document.querySelector('[data-close-chat]')?.addEventListener('click', () => newChatDialog.close());
newChatDialog?.addEventListener('click', event => { if (event.target === newChatDialog && (event.offsetX < 0 || event.offsetY < 0 || event.offsetX > newChatDialog.clientWidth || event.offsetY > newChatDialog.clientHeight)) newChatDialog.close(); });
if (newChatDialog?.hasAttribute('data-show-errors')) newChatDialog.showModal();
document.querySelector('[data-chat-search]')?.addEventListener('input', event => {
    const term = event.target.value.trim().toLocaleLowerCase();
    document.querySelectorAll('[data-chat-label]').forEach(item => { item.hidden = !item.dataset.chatLabel.includes(term); });
});
const messageComposer = document.querySelector('[data-message-form]');
messageComposer?.querySelector('textarea').addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && !mobileLayout.matches) { event.preventDefault(); messageComposer.requestSubmit(); }
});
messageComposer?.querySelector('textarea').addEventListener('input', event => { event.target.style.height = 'auto'; event.target.style.height = `${Math.min(140, event.target.scrollHeight)}px`; });
messageComposer?.querySelector('input[type="file"]').addEventListener('change', event => {
    const preview = messageComposer.querySelector('[data-selected-files]');
    preview.textContent = [...event.target.files].map(file => file.name).join(' · ');
    preview.hidden = !event.target.files.length;
});

import "./communication.js";

const messengerLayout = document.querySelector('.messenger');
if (messengerLayout) {
    const fitMessenger = () => { messengerLayout.style.height = `${Math.max(280, (window.visualViewport?.height || innerHeight) - document.querySelector('.app-nav').getBoundingClientRect().height - (document.querySelector('.app-bottom-nav')?.getBoundingClientRect().height || 0))}px`; };
    new ResizeObserver(fitMessenger).observe(document.querySelector('.app-nav'));
    window.visualViewport?.addEventListener('resize', fitMessenger);
    window.addEventListener('resize', fitMessenger);
    fitMessenger();
}

const inboxPanel = document.querySelector('[data-inbox-updates]');
if (inboxPanel) {
    let inboxPending = false;
    let inboxQueued = false;
    async function refreshInbox() {
        if (document.hidden) return;
        if (inboxPending) { inboxQueued = true; return; }
        inboxPending = true;
        try {
            const response = await fetch(inboxPanel.dataset.inboxUpdates, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const result = await response.json();
            if (!result.conversations.length) return;
            const fragment = document.createDocumentFragment();
            const term = inboxPanel.querySelector('[data-chat-search]').value.trim().toLocaleLowerCase();
            for (const item of result.conversations) {
                const link = document.createElement('a'); link.className = 'chat-list-item'; link.href = item.url; link.dataset.chatLabel = item.label.toLocaleLowerCase(); link.hidden = !link.dataset.chatLabel.includes(term);
                if (String(item.id) === inboxPanel.dataset.selectedConversation) { link.classList.add('selected'); link.setAttribute('aria-current', 'page'); }
                const avatar = document.createElement('span'); avatar.className = 'chat-avatar';
                if (item.avatar) { const photo = document.createElement('img'); photo.src = item.avatar; photo.alt = ''; avatar.append(photo); }
                else avatar.textContent = item.label.slice(0, 1);
                if (item.peer_id) { const dot = document.createElement('i'); dot.dataset.onlineDot = item.peer_id; dot.hidden = !document.querySelector(`[data-online-dot="${item.peer_id}"]:not([hidden])`); avatar.append(dot); }
                const copy = document.createElement('span'); copy.className = 'chat-list-copy';
                const top = document.createElement('span'); top.className = 'chat-list-top';
                const title = document.createElement('strong'); title.textContent = item.label;
                const time = document.createElement('time'); time.textContent = item.time || ''; top.append(title, time);
                const bottom = document.createElement('span'); bottom.className = 'chat-list-bottom';
                const preview = document.createElement('span'); preview.textContent = item.preview; bottom.append(preview);
                if (item.unread) { const badge = document.createElement('b'); badge.className = 'chat-unread'; badge.textContent = item.unread; bottom.append(badge); }
                copy.append(top, bottom); link.append(avatar, copy); fragment.append(link);
            }
            inboxPanel.querySelector('[data-chat-list]').replaceChildren(fragment);
        } catch { /* Retry on the next poll without interrupting the open chat. */ }
        finally { inboxPending = false; if (inboxQueued) { inboxQueued = false; queueMicrotask(refreshInbox); } }
    }
    setInterval(() => { if (!window.staffRealtimeConnected) refreshInbox(); }, 8000);
    document.addEventListener('staff:realtime', event => { if (['message', 'conversation'].includes(event.detail.kind)) { refreshInbox(); refreshNotifications(); } });
    document.addEventListener('staff:reconnected', () => refreshInbox());
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshInbox(); });
}

/**
 * Echo exposes an expressive API for subscribing to channels and listening
 * for events that are broadcast by Laravel. Echo and event broadcasting
 * allow your team to quickly build robust real-time web applications.
 */

import './echo.js';

const phonebook = document.querySelector('[data-phonebook]');
if (phonebook) {
    const form = phonebook.querySelector('[data-directory-search]');
    const results = phonebook.querySelector('[data-directory-results]');
    const query = form.elements.q;
    const department = form.elements.department;
    const error = phonebook.querySelector('[data-directory-error]');
    let searchTimer, controller, revision = 0;
    function searchUrl() {
        const url = new URL(form.action, location.origin);
        if (query.value.trim()) url.searchParams.set('q', query.value.trim());
        if (department.value) url.searchParams.set('department', department.value);
        if (form.elements.letter.value) url.searchParams.set('letter', form.elements.letter.value);
        return url;
    }
    async function loadContacts(url, push = false, syncHistory = true, scroll = false) {
        clearTimeout(searchTimer);
        if (results.querySelector('form[data-contact-dirty="true"]')) {
            error.textContent = 'Save your contact changes before searching or changing pages.'; error.hidden = false; return;
        }
        const current = ++revision;
        controller?.abort(); controller = new AbortController();
        results.setAttribute('aria-busy', 'true'); error.hidden = true;
        try {
            const response = await fetch(url, { signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html', 'X-Directory-Partial': '1' } });
            if (!response.ok) throw new Error('Could not load contacts. Please try again.');
            const html = await response.text();
            if (current !== revision) return;
            const documentFragment = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-directory-fragment]');
            if (!documentFragment) throw new Error('Your session may have expired. Refresh the page and sign in again.');
            results.replaceChildren(...documentFragment.childNodes);
            if (syncHistory) history[push ? 'pushState' : 'replaceState'](null, '', url.pathname + url.search);
            phonebook.querySelectorAll('[data-directory-scope]').forEach(link => {
                if (link.dataset.directoryScope === (url.searchParams.get('department') || '')) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            });
            phonebook.querySelectorAll('[data-directory-letter]').forEach(link => {
                const active = link.dataset.directoryLetter === url.searchParams.get('letter');
                if (active) link.setAttribute('aria-current', 'page'); else link.removeAttribute('aria-current');
                const letterUrl = new URL(link.href);
                if (url.searchParams.get('department')) letterUrl.searchParams.set('department', url.searchParams.get('department')); else letterUrl.searchParams.delete('department');
                link.href = letterUrl;
            });
            document.dispatchEvent(new CustomEvent('staff:refresh-presence'));
            if (scroll) phonebook.querySelector('.phonebook-tools').scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (failure) {
            if (failure.name !== 'AbortError' && current === revision) { error.textContent = failure.message; error.hidden = false; }
        } finally { if (current === revision) results.setAttribute('aria-busy', 'false'); }
    }
    query.addEventListener('input', event => {
        if (event.isComposing) return;
        form.elements.letter.value = '';
        clearTimeout(searchTimer); controller?.abort(); revision++;
        searchTimer = setTimeout(() => loadContacts(searchUrl()), 200);
    });
    query.addEventListener('compositionend', () => { form.elements.letter.value = ''; clearTimeout(searchTimer); searchTimer = setTimeout(() => loadContacts(searchUrl()), 200); });
    department.addEventListener('change', () => { form.elements.letter.value = ''; loadContacts(searchUrl()); });
    form.addEventListener('submit', event => { event.preventDefault(); loadContacts(searchUrl()); });
    phonebook.querySelector('[data-directory-clear]').addEventListener('click', () => { query.value = ''; form.elements.letter.value = ''; loadContacts(searchUrl()); query.focus(); });
    phonebook.addEventListener('click', event => {
        const link = event.target.closest('[data-directory-pagination] a, [data-directory-reset], [data-directory-scope], [data-directory-letter]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); const url = new URL(link.href);
        query.value = url.searchParams.get('q') || ''; department.value = url.searchParams.get('department') || ''; form.elements.letter.value = url.searchParams.get('letter') || '';
        loadContacts(url, true, true, Boolean(link.closest('[data-directory-pagination]')));
    });
    results.addEventListener('input', event => { const recordForm = event.target.closest('form.staff-record-form'); if (recordForm) recordForm.dataset.contactDirty = 'true'; });
    results.addEventListener('change', event => { const recordForm = event.target.closest('form.staff-record-form'); if (recordForm) recordForm.dataset.contactDirty = 'true'; });
    window.addEventListener('popstate', () => { const url = new URL(location.href); query.value = url.searchParams.get('q') || ''; department.value = url.searchParams.get('department') || ''; form.elements.letter.value = url.searchParams.get('letter') || ''; loadContacts(url, false, false); });
    const addPanel = phonebook.querySelector('[data-add-panel]');
    const addButton = phonebook.querySelector('[data-toggle-add]');
    addButton?.addEventListener('click', () => { addPanel.open = !addPanel.open; addButton.setAttribute('aria-expanded', String(addPanel.open)); if (addPanel.open) addPanel.querySelector('input[name="name"]').focus(); });
    phonebook.querySelector('[data-add-staff-department]')?.addEventListener('change', event => {
        const addForm = event.target.form; addForm.action = event.target.selectedOptions[0].dataset.action; addForm.elements._staff_form.value = `new-${event.target.value}`;
    });
}
