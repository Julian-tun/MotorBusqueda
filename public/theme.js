/* Aplica el tema guardado antes de pintar la página (evita el destello claro). Script síncrono, sin inline: respeta la CSP. */
(function () {
    try {
        var saved = localStorage.getItem('codiceIA_tema');
        var dark = saved === 'dark' || (saved !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
    } catch (e) {
        document.documentElement.dataset.theme = 'light';
    }
})();
