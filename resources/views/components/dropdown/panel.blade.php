{{-- optimistic-ui: n/a — client-only
     Its own state is which row currently holds focus, and that is not a value a server
     owns — there is nothing to anticipate and nothing to roll back. The rows themselves
     may each carry an optimistic action; that belongs to the row, not to the container.
     Not "presentational": the panel owns the menu's keyboard model, and an element
     carrying a keydown handler is interactive. --}}
{{-- Why the panel's name is a prop, and why there is no generic fallback.

     A `role="menu"` without a name is announced as a bare "menu": a reader is told a menu
     opened and nothing about which one. Five of this catalog's six menu panels carry a name;
     this was the sixth.

     Not derived from the trigger, which would be better and is not reachable. The three
     submenus point `aria-labelledby` at their own trigger because trigger and panel live in
     one file. Here the caller composes `<x-wirekit::dropdown.trigger>` and
     `<x-wirekit::dropdown.panel>` as separate siblings, and this repository's parent-to-child
     channel reads the parent's props rather than a value its view computed — so the panel
     cannot see the trigger's id at render time. Binding one at runtime is what the note
     further down warns about.

     No generic fallback, and the sibling `context-menu` has one on purpose. "Context menu"
     says what kind of menu opened, so it earns its place. A dropdown falling back to "Menu" is
     announced as "Menu, menu" — the name repeats the role, and the reader is left exactly
     where they were, one word later. --}}
@props([
    'width' => config('wirekit.components.dropdown.panel.width', 'auto'),
    // The menu's accessible name. See the note above @props for why it is a prop, and why
    // an absent one stays absent.
    'label' => null,
    'scope' => null,
])
@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown.panel', $attributes->getAttributes());

    // A lazy dropdown holds this teleport in a template of its own, which the browser keeps out
    // of the page until the dropdown builds it (utils/lazy-panel.js). The dropdown decides, from
    // its own `lazy`, in both forms: this view marks where the template opens and closes, and the
    // dropdown writes it there or nothing (Support\LazyPanel). The marks are echoes rather than a
    // block: Livewire writes no morph markers around an echo, and a marker inside the template's
    // content would be built with the panel.
    $lazyPanelOpen = new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\LazyPanel::OPEN);
    $lazyPanelClose = new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\LazyPanel::CLOSE);

    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.
    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown']);

    use Pushery\WireKit\WireKit;

    // Panel classes — elevated surface with shadow and border
    // Uses `fixed` positioning so the panel escapes ancestor `overflow: hidden` containers
    // (cards, scroll panels, docs preview boxes). Floating UI uses strategy: 'fixed' to match.
    $classes = WireKit::resolveClasses('dropdown.panel', 'base', implode(' ', [
        'fixed',
        'z-[var(--z-wk-dropdown)]',
        'min-w-[12rem]',
        'py-[var(--padding-wk-y-xs)]',
        // Inline padding as well, and it is what gives the items a shape to have.
        //
        // Items flush to the walls would draw a focused entry's square ring into the
        // panel's rounded inner edge, leaving a rounded panel with a square row inside it.
        //
        // Set to the same token as the block padding, so the inset reads as one frame
        // rather than as two decisions. `--radius-wk-nav-item` on the item is then
        // "panel radius minus this padding": the stylesheet sets it on this panel, with the
        // arithmetic it applies to every rounded navigation container.
        'px-[var(--padding-wk-y-xs)]',
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
        'rounded-[var(--radius-wk-md)]',
        'shadow-[var(--shadow-wk-md)]',
        'overflow-y-auto',  // fitViewport caps the height; the panel scrolls its excess instead of clipping
        // Capped at the screen, as a popover is, so the positioning can keep the panel inside it;
        // a token with no break point, an email address or a URL, then breaks at the cap rather
        // than widening the panel past it. `break-word` leaves every min-content width alone, so
        // the rows inside keep their layout.
        'max-w-[calc(100vw-1rem)]',
        '[overflow-wrap:break-word]',
    ]), $scope);

    // Width handling — 'auto' uses min-width only, 'trigger' matches trigger width
    // Any other width as one value, so a `;` in it carries no declaration of its own (Support\CssValue).
    $width = in_array($width, ['auto', 'trigger'], true) ? $width : \Pushery\WireKit\Support\CssValue::prop($width, 'dropdown.panel', 'width', 'auto');
    $widthStyle = match ($width) {
        'auto' => '',
        'trigger' => 'min-width: 100%;',
        default => "width: {$width};",
    };
@endphp

{{-- Dropdown panel — positioned by Floating UI, shown/hidden via Alpine.
     The id is bound dynamically from the parent's data-wk-panel-id for aria-controls.
     Only the enter transition is animated — the panel disappears instantly on close.
     That is the prevailing convention — a menu opens with a little motion and dismisses
     the instant it is asked to — and it avoids a race where Alpine's ~150ms leave
     transition leaves the panel visible long enough to break synchronous browser test
     assertions like `assertDontSee`. --}}
{{-- Teleported to the overlay root at the end of <body>: `position: fixed` escapes a clipping ancestor but not a
     stacking context. A host with `contain: layout`, a transform or a filter scopes
     this panel's z-index inside itself, and anything painted after it covers the
     menu however high the z-index goes: a menu open inside a preview renders under
     the code block below it. --}}
{{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
<div
    {{-- Theme marker. A theme dresses surfaces by querying for these, and this
         panel had none — so a Cupertino-style glass map listing it reached
         nothing, silently, for as long as the map existed. A selector that
         matches zero elements throws nothing and looks identical to one that
         works. See docs/theming.md "Theme markers". --}}
    data-wk-dropdown-panel
    {{-- The morph key, and it is what makes writing the id safe again.
         Livewire resolves a node's morph identity as `wire:id`, then `wire:key`,
         then `el.id`. With none of the first two present the id was the key — so
         the moment JavaScript wrote one, the live node's key stopped matching the
         incoming template's empty one, and a key mismatch does not patch, it
         swaps: `swapElements` inserts a native `cloneNode(true)`, which copies
         attributes and children and no Alpine expandos. The replacement arrived
         with no `_x_dataStack`, so `x-show="open"` resolved `open` on the global
         object — where it is `window.open`, a function, and therefore truthy.
         The panel showed itself, and applying a native function with the scope
         proxy as `this` raised `Illegal invocation`.
         A static value on purpose. The key only has to be the same on both sides
         of one comparison — the morph patches a teleported node against its own
         counterpart, one to one — so it must not carry the per-render id, which
         is exactly the value that cannot agree across two renders. --}}
    {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-dropdown-panel') }}
    x-ref="panel"
    {{-- The menu keyboard model is bound here, on the panel, and not only on the wrapper.

         `x-teleport` moves this element to `#wk-overlay-root`; it does not re-route the
         events it fires. So once focus is on a menu item, a keydown bubbles from here to
         the overlay root and on to the document, and never passes through the dropdown
         wrapper at all — where `x-on:keydown="handleKeydown"` was the only binding. Arrow
         keys, Home and End did nothing, in every dropdown, for as long as the panel has
         teleported. The wrapper binding is kept because it is what serves a keypress made
         while focus is still on the trigger.

         The Escape handler two files over already documents this exact mechanism from a
         different angle — it is bound `.window` and works. This is the same fix applied to
         the keys that stayed broken.

         It cannot double-fire: a node outside the wrapper cannot bubble through it. --}}
    x-on:keydown="handleKeydown"
    x-show="isOpen"
    {{-- The id is set from the factory (`_applyPanelId`), not bound here.
         `x-bind:id="panelId"` would read the value out of the Alpine scope, which is
         right across the teleport and wrong across a Livewire morph: on every morph the
         binding would be re-evaluated in a scope that no longer has `panelId`, and
         throw. And a JavaScript error during a morph ends the pass, so whatever comes
         after it silently does not run. --}}
    x-transition:enter="transition ease-out"
    x-transition:enter-start="opacity-0 scale-95"
    x-transition:enter-end="opacity-100 scale-100"
    x-cloak
    role="menu"
    {{-- A static attribute, not an `x-bind`. The note above about `panelId` applies to any
         binding on this element: a Livewire morph re-evaluates it in a scope that no longer
         holds the value, and a JavaScript error during a morph ends the pass silently. --}}
    @if(filled($label) && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-label') && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif
    {{ $attributes->except('role')->merge($widthStyle ? ['style' => $widthStyle] : [])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{ $slot }}
</div>
</template>{{ $lazyPanelClose }}
