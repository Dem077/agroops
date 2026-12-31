export function setPasswordVisibility(button, input, visible) {
    if (!input) return;
    input.type = visible ? 'text' : 'password';
    button.setAttribute('title', visible ? 'Hide password' : 'Show password');
    button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    button.setAttribute('aria-pressed', String(visible));
}
if (typeof document !== 'undefined') {
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-password-toggle]');
        if (!button) return;
        const input = document.getElementById(button.dataset.passwordToggle);
        if (input) setPasswordVisibility(button, input, input.type === 'password');
    });
    document.addEventListener('submit', event => {
        event.target.querySelectorAll('[data-password-toggle]').forEach(button => setPasswordVisibility(button, document.getElementById(button.dataset.passwordToggle), false));
    }, true);
}
