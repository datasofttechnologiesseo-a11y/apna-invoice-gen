{{--
    Makes every "Install app" link (x-install-link) open the browser's own
    install window. Where the browser has none (Safari, Firefox) or has not
    offered it yet, the link goes to /install, which has the steps.

    Inline and early: Chrome and Edge announce that the site can be installed
    once per page, often before the other scripts run.
--}}
@once
<style>@media (display-mode: standalone) { [data-install] { display: none !important } }</style>
<script>
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        window.__apnaInstallPrompt = e;
        window.dispatchEvent(new CustomEvent('apna-install-available'));
    });
    document.addEventListener('click', (e) => {
        const link = e.target.closest && e.target.closest('a[data-install]');
        const ask = window.__apnaInstallPrompt;
        if (! link || ! ask) { return; }
        e.preventDefault();
        // One window per offer; the browser makes a new offer on the next page.
        window.__apnaInstallPrompt = null;
        ask.prompt();
    });
</script>
@endonce
