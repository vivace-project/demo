/*
 * The print button of the delivery note; a script file instead of an inline handler, as the admin allows no inline
 * scripts.
 */
document.querySelectorAll('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});
