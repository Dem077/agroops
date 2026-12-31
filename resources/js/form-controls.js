import { calendarDays, controlLabel, dateValue, localDate, matchingOptions, pickerValue, shiftMonth, withinRange } from './control-values';

const controls = new WeakMap();
let active = null, sequence = 0;
const create = (tag, className, text) => {
    const node = document.createElement(tag); if (className) node.className = className; if (text !== undefined) node.textContent = text; return node;
};
function icon(kind) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '1.6'); svg.setAttribute('aria-hidden', 'true');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    path.setAttribute('d', kind === 'select' ? 'm6 9 6 6 6-6' : 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z');
    svg.append(path); return svg;
}
function fieldLabel(native) {
    return native.getAttribute('aria-label') || Array.from(native.labels?.[0]?.childNodes || []).filter(node => node.nodeType === 3).map(node => node.textContent.trim()).join(' ').trim() || (native.tagName === 'SELECT' ? 'Choose an option' : 'Choose date');
}
function position() {
    if (!active) return;
    const { button, popup } = active, rect = button.getBoundingClientRect();
    const viewport = window.visualViewport;
    const viewportWidth = viewport?.width || window.innerWidth, viewportHeight = viewport?.height || window.innerHeight;
    const offsetTop = viewport?.offsetTop || 0, offsetLeft = viewport?.offsetLeft || 0;
    const width = Math.min(Math.max(rect.width, active.kind === 'select' ? 220 : 310), viewportWidth - 24);
    popup.style.width = `${width}px`;
    popup.style.left = `${Math.max(offsetLeft + 12, Math.min(rect.left, offsetLeft + viewportWidth - width - 12))}px`;
    const below = offsetTop + viewportHeight - rect.bottom - 12;
    const height = Math.min(popup.scrollHeight || 360, viewportHeight - 24);
    const top = below >= Math.min(height, 260) ? rect.bottom + 6 : Math.max(offsetTop + 12, rect.top - height - 6);
    popup.style.top = `${top}px`;
    popup.style.maxHeight = `${Math.max(96, offsetTop + viewportHeight - top - 12)}px`;
}
function close(restore = false) {
    if (!active) return;
    const previous = active; active = null;
    previous.button.setAttribute('aria-expanded', 'false'); previous.button.removeAttribute('aria-activedescendant');
    if (previous.popup.hidePopover) { try { previous.popup.hidePopover(); } catch {} }
    previous.popup.remove();
    if (restore && previous.button.isConnected) previous.button.focus();
}
function commit(control, value) {
    const changed = control.native.value !== value;
    control.native.value = value; control.update(); close(true);
    if (changed) { control.native.dispatchEvent(new Event('input', { bubbles: true })); control.native.dispatchEvent(new Event('change', { bubbles: true })); }
}
function action(text, label, callback, className = '') {
    const button = create('button', className, text); button.type = 'button'; if (label) button.setAttribute('aria-label', label); button.addEventListener('click', callback); return button;
}
function mount(control, role) {
    close();
    const popup = create('div', `control-popup ${control.kind === 'select' ? 'select-popup' : 'calendar-popup'}`);
    popup.id = control.popupId; popup.setAttribute('role', role); popup.setAttribute('aria-label', fieldLabel(control.native));
    popup.addEventListener('keydown', event => { if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); close(true); } });
    popup.addEventListener('focusout', () => queueMicrotask(() => { if (active?.popup === popup && !popup.contains(document.activeElement) && document.activeElement !== control.button) close(); }));
    (control.native.closest('dialog[open]') || document.body).append(popup);
    if (popup.showPopover) { popup.setAttribute('popover', 'manual'); popup.showPopover(); }
    control.button.setAttribute('aria-expanded', 'true'); active = { ...control, popup }; position();
    return popup;
}
function openSelect(control) {
    const popup = mount(control, 'dialog'), list = create('div', 'select-options');
    list.id = `${control.popupId}-options`; list.setAttribute('role', 'listbox'); list.setAttribute('aria-label', fieldLabel(control.native));
    let highlighted = 0, options = [], items = [];
    const search = control.native.options.length > 10 ? create('input', 'select-search') : null;
    const highlight = index => {
        if (!items.length) return;
        highlighted = (index + items.length) % items.length;
        items.forEach((item, position) => item.classList.toggle('highlighted', position === highlighted));
        const item = items[highlighted]; control.button.setAttribute('aria-activedescendant', item.id); item.scrollIntoView({ block: 'nearest' });
    };
    const render = () => {
        list.replaceChildren();
        options = matchingOptions(control.native.options, search?.value).filter(option => !option.disabled && !option.parentElement?.disabled);
        items = options.map((option, index) => {
            const item = action(option.textContent || 'None', null, () => commit(control, option.value), 'select-option');
            item.id = `${control.popupId}-option-${index}`; item.setAttribute('role', 'option'); item.setAttribute('aria-selected', String(option.selected)); item.tabIndex = -1;
            item.addEventListener('pointermove', () => highlight(index)); list.append(item); return item;
        });
        if (!items.length) list.append(create('p', 'control-empty', 'No matching options'));
        highlight(Math.max(0, options.findIndex(option => option.selected))); position();
    };
    const keyboard = event => {
        if (['ArrowDown', 'ArrowUp', 'Home', 'End', 'Enter'].includes(event.key)) {
            event.preventDefault();
            if (event.key === 'Enter') { if (options[highlighted]) commit(control, options[highlighted].value); }
            else highlight(event.key === 'Home' ? 0 : event.key === 'End' ? items.length - 1 : highlighted + (event.key === 'ArrowDown' ? 1 : -1));
        }
        if (event.key === 'Tab') close(true);
    };
    if (search) {
        search.type = 'search'; search.placeholder = 'Search options…'; search.setAttribute('aria-label', 'Search options'); search.setAttribute('aria-controls', list.id);
        search.addEventListener('input', render); search.addEventListener('keydown', keyboard); popup.append(search);
    }
    popup.append(list); render();
    active.keyboard = keyboard;
    if (search) search.focus();
}
function openCalendar(control) {
    const popup = mount(control, 'dialog'), kind = control.kind;
    const now = new Date(), currentValue = control.native.value;
    const parsed = /^\d{4}-\d{2}/.test(currentValue) ? currentValue.slice(0, 10).split('-').map(Number) : [now.getFullYear(), now.getMonth() + 1, now.getDate()];
    let year = parsed[0], month = parsed[1], selected = kind === 'time' ? dateValue(now) : currentValue.slice(0, 10), mode = kind === 'month' ? 'months' : 'days';
    const time = kind === 'time' ? currentValue : currentValue.slice(11);
    let hour = Number(time?.slice(0, 2) || 9), minute = Number(time?.slice(3, 5) || 0);
    const announce = create('p', 'sr-only'); announce.setAttribute('aria-live', 'polite');
    const heading = create('div', 'calendar-heading'), body = create('div', 'calendar-body'), footer = create('div', 'calendar-footer');
    const valid = value => withinRange(value, control.native.min, control.native.max);
    const selectedDate = () => selected.length === 10 ? localDate(...selected.split('-').map(Number)) : localDate(year, month);
    const choose = value => {
        if (kind === 'datetime-local') { selected = value; year = Number(value.slice(0, 4)); month = Number(value.slice(5, 7)); render(); }
        else commit(control, value);
    };
    const render = () => {
        const retainFocus = popup.contains(document.activeElement);
        heading.replaceChildren(); body.replaceChildren();
        const increment = offset => {
            if (mode === 'days') ({ year, month } = shiftMonth(year, month, offset)); else year += offset * (mode === 'years' ? 12 : 1);
            year = Math.max(1, Math.min(9999, year)); render();
        };
        const title = mode === 'days' ? new Intl.DateTimeFormat('en-GB', { month: 'long', year: 'numeric' }).format(localDate(year, month)) : mode === 'years' ? `${Math.floor(year / 12) * 12} – ${Math.min(9999, Math.floor(year / 12) * 12 + 11)}` : String(year);
        heading.append(action('‹', 'Previous '+(mode === 'days' ? 'month' : 'year'), () => increment(-1)), action(title, mode === 'days' ? 'Choose month and year' : 'Choose year', () => { mode = mode === 'days' ? 'months' : 'years'; render(); }, 'calendar-title'), action('›', 'Next '+(mode === 'days' ? 'month' : 'year'), () => increment(1)));
        announce.textContent = title;
        if (mode === 'days') {
            const weekdays = create('div', 'calendar-weekdays'); ['Su','Mo','Tu','We','Th','Fr','Sa'].forEach(day => weekdays.append(create('span', '', day))); body.append(weekdays);
            const grid = create('div', 'calendar-days'); grid.setAttribute('role', 'group'); grid.setAttribute('aria-label', title);
            calendarDays(year, month).forEach(day => {
                const button = action(String(day.day), controlLabel(day.value, 'date'), () => choose(day.value), 'calendar-day');
                button.dataset.date = day.value; button.tabIndex = -1; button.classList.toggle('outside-month', !day.current); button.classList.toggle('selected', day.value === selected);
                button.setAttribute('aria-pressed', String(day.value === selected)); if (day.value === dateValue(now)) button.setAttribute('aria-current', 'date');
                button.disabled = !/^\d{4}-\d{2}-\d{2}$/.test(day.value) || day.value.startsWith('0000') || (kind === 'datetime-local' ? !withinRange(day.value, control.native.min?.slice(0, 10), control.native.max?.slice(0, 10)) : !valid(day.value));
                button.addEventListener('keydown', event => {
                    const offsets = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 };
                    if (![...Object.keys(offsets), 'PageUp', 'PageDown', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    let next = localDate(...day.value.split('-').map(Number));
                    if (event.key === 'PageUp' || event.key === 'PageDown') {
                        const shifted = shiftMonth(next.getFullYear(), next.getMonth() + 1, (event.key === 'PageUp' ? -1 : 1) * (event.shiftKey ? 12 : 1));
                        next = localDate(shifted.year, shifted.month, Math.min(next.getDate(), localDate(shifted.year, shifted.month + 1, 0).getDate()));
                    } else next.setDate(next.getDate() + (event.key === 'Home' ? -next.getDay() : event.key === 'End' ? 6 - next.getDay() : offsets[event.key]));
                    const value = dateValue(next); year = next.getFullYear(); month = next.getMonth() + 1; render();
                    const target = body.querySelector(`[data-date="${value}"]`);
                    if (target && !target.disabled) { body.querySelectorAll('.calendar-day').forEach(item => { item.tabIndex = item === target ? 0 : -1; }); target.focus(); }
                });
                grid.append(button);
            });
            const focusDay = Array.from(grid.children).find(item => !item.disabled && item.classList.contains('selected')) || Array.from(grid.children).find(item => !item.disabled && item.getAttribute('aria-current') === 'date') || Array.from(grid.children).find(item => !item.disabled && !item.classList.contains('outside-month'));
            if (focusDay) focusDay.tabIndex = 0;
            body.append(grid);
        } else {
            const grid = create('div', 'calendar-months');
            const values = mode === 'years' ? Array.from({ length: 12 }, (_, index) => Math.floor(year / 12) * 12 + index).filter(value => value >= 1 && value <= 9999) : Array.from({ length: 12 }, (_, index) => index + 1);
            values.forEach(value => {
                const label = mode === 'years' ? String(value) : new Intl.DateTimeFormat('en-GB', { month: 'short' }).format(localDate(year, value));
                const button = action(label, null, () => {
                    if (mode === 'years') { year = value; mode = 'months'; render(); }
                    else if (kind === 'month') commit(control, pickerValue(localDate(year, value), 'month'));
                    else { month = value; mode = 'days'; render(); }
                });
                if (mode === 'months') { const selectedMonth = pickerValue(localDate(year, value), 'month') === currentValue.slice(0, 7); button.classList.toggle('selected', selectedMonth); button.setAttribute('aria-pressed', String(selectedMonth)); }
                if (mode === 'months' && kind === 'month') button.disabled = !valid(pickerValue(localDate(year, value), 'month'));
                grid.append(button);
            }); body.append(grid);
        }
        position();
        if (retainFocus) (body.querySelector('.selected') || heading.querySelector('.calendar-title'))?.focus();
    };
    if (kind !== 'time') popup.append(heading, announce, body);
    if (kind === 'time' || kind === 'datetime-local') {
        const clock = create('div', 'calendar-time');
        [['Hour', 23, hour], ['Minute', 59, minute]].forEach(([label, max, value], index) => {
            const wrapper = create('label', '', label), input = create('input'); input.type = 'number'; input.min = '0'; input.max = String(max); input.step = '1'; input.inputMode = 'numeric'; input.value = String(value).padStart(2, '0');
            input.addEventListener('input', () => { const value = Math.max(0, Math.min(max, Number(input.value) || 0)); if (index === 0) hour = value; else minute = value; }); input.addEventListener('blur', () => { input.value = String(index === 0 ? hour : minute).padStart(2, '0'); }); wrapper.append(input); clock.append(wrapper);
        }); popup.append(clock);
        footer.append(action('Apply', 'Apply date and time', () => { const value = pickerValue(selectedDate(), kind, hour, minute); if (valid(value)) commit(control, value); }, 'control-apply'));
    }
    if (!control.native.required) footer.append(action('Clear', 'Clear date', () => commit(control, '')));
    footer.append(action(kind === 'month' ? 'This month' : kind === 'time' ? 'Now' : 'Today', null, () => { const value = pickerValue(now, kind, now.getHours(), now.getMinutes()); if (valid(value)) commit(control, value); }));
    popup.append(footer);
    if (kind !== 'time') render();
    position();
    (body.querySelector('.selected') || body.querySelector('[aria-current="date"]') || popup.querySelector('button,input'))?.focus();
}
function enhance(native) {
    if (controls.has(native)) { controls.get(native).update(); return; }
    if (native.closest('template') || native.multiple || native.size > 1 || native.readOnly) return;
    const kind = native.tagName === 'SELECT' ? 'select' : native.type;
    const wrapper = create('span', 'themed-control'), button = create('button', 'control-trigger'), text = create('span', 'control-value');
    const id = ++sequence; button.type = 'button'; button.setAttribute('aria-haspopup', kind === 'select' ? 'listbox' : 'dialog'); button.setAttribute('aria-expanded', 'false');
    const control = { native, button, kind, popupId: `control-popup-${id}`, update: null };
    button.setAttribute('aria-controls', kind === 'select' ? `${control.popupId}-options` : control.popupId);
    if (kind === 'select') button.setAttribute('role', 'combobox');
    control.update = () => {
        text.textContent = kind === 'select' ? native.selectedOptions[0]?.textContent || 'Choose an option' : controlLabel(native.value, kind);
        button.disabled = native.disabled; button.setAttribute('aria-label', `${fieldLabel(native)}${native.required ? ' (required)' : ''}: ${text.textContent}`);
        if (kind === 'select') button.setAttribute('aria-required', String(native.required));
        if (native.validity?.valid) button.removeAttribute('aria-invalid'); button.classList.toggle('placeholder', !native.value);
    };
    controls.set(native, control); native.before(wrapper); wrapper.append(native, button); button.append(text, icon(kind));
    native.classList.add('control-native'); native.tabIndex = -1; native.setAttribute('aria-hidden', 'true');
    const open = () => { if (!native.disabled && !native.readOnly) { control.update(); if (kind === 'select') openSelect(control); else openCalendar(control); } };
    button.addEventListener('click', () => { if (active?.native === native) close(); else open(); });
    button.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(true); }
        else if (active?.native === native && active.keyboard) active.keyboard(event);
        else if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) { event.preventDefault(); open(); }
    });
    native.addEventListener('click', event => { event.preventDefault(); button.focus(); open(); });
    native.addEventListener('focus', () => button.focus());
    native.addEventListener('change', control.update); native.addEventListener('input', control.update);
    native.addEventListener('invalid', event => {
        event.preventDefault(); button.setAttribute('aria-invalid', 'true'); button.focus(); open();
        if (active?.native === native) { const message = create('p', 'control-validation', native.validationMessage || 'Choose a value for this field.'); message.setAttribute('role', 'alert'); active.popup.append(message); position(); }
    });
    new MutationObserver(control.update).observe(native, { attributes: true, childList: true, subtree: true, characterData: true });
    control.update();
}
export function enhanceControls(root = document) {
    const selector = 'select,input[type="date"],input[type="month"],input[type="datetime-local"],input[type="time"]';
    if (root.matches?.(selector)) enhance(root);
    root.querySelectorAll?.(selector).forEach(enhance);
}
enhanceControls();
new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => { if (node.nodeType === 1 && !node.closest?.('.control-popup')) enhanceControls(node); }))).observe(document.body, { childList: true, subtree: true });
document.addEventListener('pointerdown', event => { if (active && !active.popup.contains(event.target) && !active.button.contains(event.target)) close(); });
document.addEventListener('keydown', event => { if (active && event.key === 'Escape') { event.preventDefault(); close(true); } });
document.addEventListener('reset', () => { close(); setTimeout(() => enhanceControls(), 0); });
window.addEventListener('resize', position);
window.addEventListener('scroll', event => { if (active && !(event.target?.nodeType && active.popup.contains(event.target))) position(); }, true);

window.visualViewport?.addEventListener('resize', position);
window.visualViewport?.addEventListener('scroll', position);
