const appearanceButtons = [...document.querySelectorAll('[data-theme-toggle]')];
function syncAppearance() {
    const dark = document.documentElement.dataset.theme === 'dark';
    appearanceButtons.forEach(button => { button.setAttribute('aria-pressed', String(dark)); button.setAttribute('aria-label', `Switch to ${dark ? 'light' : 'dark'} mode`); button.querySelector('[data-theme-label]').textContent = dark ? 'Light mode' : 'Dark mode'; });
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', dark ? '#141414' : '#ffffff');
}
appearanceButtons.forEach(button => button.addEventListener('click', () => {
    const theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme;
    try { localStorage.setItem('agronat-theme', theme); } catch {}
    syncAppearance();
}));
window.addEventListener('storage', event => { if (event.key === 'agronat-theme') { document.documentElement.dataset.theme = event.newValue === 'dark' ? 'dark' : 'light'; syncAppearance(); } });
syncAppearance();
