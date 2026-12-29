@auth
<aside class="pwa-install-banner" data-pwa-banner hidden aria-label="Install AgroNAT">
    <img src="/icons/icon-192.png" alt="" width="44" height="44"><div><strong>Keep AgroNAT on your home screen</strong><span>Open your staff app with one tap.</span></div>
    <button type="button" class="pwa-action" data-pwa-open>Install</button><button type="button" class="pwa-dismiss" data-pwa-dismiss aria-label="Remind me about installation later">×</button>
</aside>
@endauth
<dialog class="pwa-install-dialog" data-pwa-dialog aria-labelledby="pwa-install-title">
    <header><div class="pwa-app-identity"><img src="/icons/icon-192.png" alt="" width="52" height="52"><div><h2 id="pwa-install-title">Install AgroNAT</h2><p>Your staff workspace, one tap away.</p></div></div><button type="button" class="pwa-dismiss" data-pwa-close aria-label="Close installation instructions">×</button></header>
    <p class="pwa-status" data-pwa-status role="status" hidden></p>
    <div class="pwa-device-tabs" role="group" aria-label="Installation instructions"><button type="button" data-pwa-device="iphone" aria-pressed="false">iPhone / iPad</button><button type="button" data-pwa-device="android" aria-pressed="false">Android</button><button type="button" data-pwa-device="desktop" aria-pressed="false">Computer</button></div>
    <section data-pwa-instructions="iphone" hidden><h3>Add to your home screen</h3><ol><li>Open this website in <strong>Safari</strong>.</li><li>Tap <strong>Share</strong> <svg class="pwa-share-icon" aria-label="Share icon" role="img" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M8 8H5v13h14V8h-3M12 15V2m-4 4 4-4 4 4"/></svg> in the browser menu or toolbar.</li><li>Choose <strong>Add to Home Screen</strong>. Turn on <strong>Open as Web App</strong> if shown.</li><li>Tap <strong>Add</strong>, then open the AgroNAT icon on your home screen.</li></ol></section>
    <section data-pwa-instructions="android" hidden><h3>Install from your browser</h3><ol><li>Open this website in <strong>Chrome</strong>.</li><li>Tap <strong>Install AgroNAT</strong> below when available, or open Chrome’s <strong>⋮ menu</strong>.</li><li>Choose <strong>Install app</strong> or <strong>Add to Home screen</strong>, then confirm.</li><li>Open AgroNAT from your home screen or app list.</li></ol></section>
    <section data-pwa-instructions="desktop" hidden><h3>Install on your computer</h3><ol><li>Open AgroNAT in <strong>Chrome or Edge</strong>.</li><li>Tap <strong>Install AgroNAT</strong> below when available, or use the install icon in the address bar.</li><li>Confirm installation, then open AgroNAT from your apps.</li></ol></section>
    <button type="button" class="pwa-action pwa-native-install" data-pwa-install hidden>Install AgroNAT</button>
    <p class="pwa-footnote">No app store needed. Your existing staff login works here. An internet connection is needed for live records, messages and calls.</p>
</dialog>
<aside class="pwa-update-banner" data-pwa-update hidden aria-label="App update"><div><strong>AgroNAT update ready</strong><p data-pwa-update-message>Refresh when you’re ready to use the latest version.</p></div><button type="button" class="pwa-action" data-pwa-refresh>Refresh app</button><button type="button" class="pwa-dismiss" data-pwa-update-later aria-label="Update later">×</button></aside>
