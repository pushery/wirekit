{{-- optimistic-ui: n/a — sub-component
     Not a component but an @include of `announcement-banner`. It renders no UI and accepts
     nothing a server could refuse. --}}
{{-- The first paint of a banner the reader closed.

     A banner with `dismiss-key` keeps its dismissal in the reader's browser, and no server can
     read localStorage. So the server draws the banner, and a reader who never closed it sees it
     from the first paint, while Alpine, once it starts, hides it for a reader who did. Until then
     a closed banner would show on every page load, and the page would move when it went.

     This script is the banner's first child and runs when the parser reaches it, before any of
     the banner is painted. It reaches the banner through `document.currentScript.parentElement`,
     so it needs no id, and gives it `x-cloak` where the stored entry says the reader closed it.
     Alpine removes `x-cloak` when it starts, and `x-show` keeps the banner hidden from the same
     entry, so the two never disagree for a frame.

     The key arrives as a data attribute and the body is a constant, for the reason
     `nav-persist-seed` gives: a script body is not escaped the way an attribute is. Its hash is
     one of `WireKit::inlineScriptHashes()`.

     It is a correction and never a requirement. Blocked by a policy, thrown by a browser with
     storage switched off, or never reached, the banner shows until Alpine starts and hides it.

     Params: $seedKey (the storage key the banner's `wirekitDismissible` reads). --}}
@php
    $seedNonce = \Pushery\WireKit\WireKit::cspNonce();
@endphp
<script
    @if($seedNonce)nonce="{{ $seedNonce }}"@endif
    data-wk-banner-seed-key="{{ $seedKey }}"
>
(function () {
    var self = document.currentScript;
    var banner = self && self.parentElement;
    if (!banner) { return; }

    var stored;
    try { stored = window.localStorage.getItem(self.dataset.wkBannerSeedKey); }
    catch (e) { return; }

    if (stored === '1') { banner.setAttribute('x-cloak', ''); }
})();
</script>
