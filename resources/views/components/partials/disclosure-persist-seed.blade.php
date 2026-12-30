{{-- optimistic-ui: n/a — sub-component
     Not a component but an @include shared by `sidebar.group`, `sidebar.collapsible` and a
     collapsible `card`. It renders no UI and accepts nothing a server could refuse. --}}
{{-- The first paint of a remembered section.

     A folding section with `persist` keeps its open state in the reader's browser, and no server
     can read localStorage. So the markup carries the state the server chose, and Alpine applies
     the remembered one when it starts. Until then the section showed the server's state: a group
     the reader had opened stayed hidden and then appeared, and one they had folded appeared open
     and then collapsed, on every page load.

     This script runs while the parser is still working, before anything is painted. It sits
     immediately after the section's panel and reaches it through
     `document.currentScript.previousElementSibling`, so it needs no id. It changes
     whether the panel carries `x-cloak`, the attribute that keeps it hidden until Alpine starts,
     whether the section's arrow is turned, and the `aria-expanded` of the trigger that names the
     panel in `aria-controls`. A panel the server drew closed as `hidden="until-found"`, so that
     find in page reaches its text, loses that attribute where the reader left it open. Alpine
     removes `x-cloak` when it starts, and `x-show` and the
     bindings of the arrow and the trigger take over from the same stored value, so none of them
     disagrees with it for a frame. The arrow is the first `[data-wk-disclosure-arrow]` in the
     section, which is its own: the header comes before the panel, and a nested section's arrow is
     inside the panel.

     A section drawn closed with `lazy` holds its entries in a template, the panel's first element.
     When the reader opened it on an earlier visit, the script builds them here: a copy of the
     template's content after the template, and `_wkBuilt` on the template, which is what
     `utils/lazy-entries.js` does when the section first shows them. The section then shows its
     entries from the first paint, and Alpine finds them built. A template that names an address
     (`entries-src`) is empty until its answer arrives, so the script leaves it to the section,
     which asks for the entries as Alpine starts it.

     Every value arrives as a data attribute on this tag and the body is a constant, for the
     reason `nav-persist-seed` gives: a script body is not escaped the way an attribute is.

     It is a correction and never a requirement. Blocked by a policy, thrown by a browser with
     storage switched off, or never reached, the section keeps the behavior it has without it.

     The arrow's turn arrives as the classes the markup writes, with the mirror of a page read
     from the right and under their short names when compact classes are on, so the script turns
     what the markup and the arrow's binding turn.

     Params: $seedKey (the `persist` key), $seedOn (the state the server rendered) and, where the
     arrow turns otherwise than a section's, $seedTurn (the classes that turn it). --}}
@php
    $seedNonce = \Pushery\WireKit\WireKit::cspNonce();
@endphp
<script
    @if($seedNonce)nonce="{{ $seedNonce }}"@endif
    data-wk-disclosure-seed-key="{{ $seedKey }}"
    data-wk-disclosure-seed-on="{{ $seedOn ? '1' : '0' }}"
    data-wk-disclosure-seed-turn="{{ \Pushery\WireKit\Support\CompactClasses::map($seedTurn ?? 'rotate-90 rtl:-rotate-90') }}"
>
(function () {
    var self = document.currentScript;
    var panel = self && self.previousElementSibling;
    if (!panel) { return; }

    var cfg = self.dataset;
    var stored;
    try { stored = window.localStorage.getItem(cfg.wkDisclosureSeedKey); }
    catch (e) { return; }
    if (stored === null) { return; }

    var on = stored === '1';
    if (on === (cfg.wkDisclosureSeedOn === '1')) { return; }

    // A section the reader opened shows at once, like one the server rendered open; one they
    // folded stays hidden until Alpine starts, like one the server rendered closed.
    if (on) {
        panel.removeAttribute('x-cloak');
        if (panel.getAttribute('hidden') === 'until-found') { panel.removeAttribute('hidden'); }
    } else {
        panel.setAttribute('x-cloak', '');
    }

    var entries = on ? panel.firstElementChild : null;
    if (entries && entries.tagName === 'TEMPLATE' && entries.hasAttribute('data-wk-lazy-entries') && !entries.hasAttribute('data-wk-entries-src') && entries._wkBuilt !== true) {
        entries._wkBuilt = true;
        entries.after(entries.content.cloneNode(true));
    }

    var arrow = panel.parentElement && panel.parentElement.querySelector('[data-wk-disclosure-arrow]');
    if (arrow) { (cfg.wkDisclosureSeedTurn || 'rotate-90').split(' ').forEach(function (name) { if (name) { arrow.classList.toggle(name, on); } }); }

    var trigger = panel.id && panel.parentElement && window.CSS && window.CSS.escape
        ? panel.parentElement.querySelector('[aria-controls="' + window.CSS.escape(panel.id) + '"]')
        : null;
    if (trigger) { trigger.setAttribute('aria-expanded', on ? 'true' : 'false'); }
})();
</script>
