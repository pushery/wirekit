{{-- optimistic-ui: n/a — client-only
     Its state is open state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'placement' => config('wirekit.components.dropdown.placement', 'bottom-start'),
    'offset' => config('wirekit.components.dropdown.offset', 8),
    // Pin the panel id across renders, as `alert-dialog`, `drawer` and `lightbox`
    // allow too: it is what makes a Livewire round trip survivable from the call site.
    'name' => null,
    // Fills the row it sits in instead of shrinking to its trigger.
    //
    // The wrapper is shrink-to-fit by default, which is right for a menu button in a
    // toolbar and wrong for the one place a dropdown is the whole row: the account
    // trigger at the foot of a sidebar column. There the trigger's highlight has to
    // span the row like the navigation entries above it, and no width set on the
    // trigger can reach past a wrapper sized to that same trigger.
    //
    // A class from the call site cannot do this either — the wrapper's own `display`
    // would have to be overridden, and two conflicting utilities resolve by stylesheet
    // order rather than by which one the caller wrote.
    'block' => false,
    // The menu's accessible name, handed to the panel the quick form composes. That panel
    // is written by this file, not by the caller, so nothing on the call site can reach it
    // except a prop of the parent — without this one, a quick-form menu could not be named
    // at all. In the explicit form the caller writes the panel and gives it `label` there;
    // the note above the panel's @props says why there is no generic fallback.
    'label' => null,
    // Whether the panel waits out of the page until the pointer or the focus reaches the trigger,
    // or the menu opens. The panel reads it through @aware, in both forms. The default comes from
    // the configuration (`components.dropdown.lazy`).
    'lazy' => config('wirekit.components.dropdown.lazy', false),
    // Draw the panel once, without a trigger, for the triggers of a list's rows to open by `name`
    // (`dropdown.trigger` with `for`). Each row then carries its trigger alone, and the panel moves
    // to the trigger that opens it. A shared dropdown needs a `name`.
    'shared' => false,
    // The names the entries of a shared panel read, each with the value it holds until a trigger
    // opens the panel and hands over its own, as `['line' => null]`. An entry reads them as names,
    // as in a `wire:click` that calls `discount(line)`.
    'with' => [],
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown', $attributes->getAttributes());

    // One of the twelve placements Floating UI takes (Support\FloatingPlacement). A word it does not
    // know would put the panel on the top-left corner of its trigger: debug refuses it, production logs it and uses the default.
    // No placement at all, `null` or empty, is the default, as the script reads it.
    $placement = \Pushery\WireKit\Support\StrictnessGate::enforce('dropdown', 'placement', (string) ($placement ?: 'bottom-start'), \Pushery\WireKit\Support\FloatingPlacement::ALL, 'bottom-start');

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown', 'x-on:keydown.escape.window', 'x-on:click.outside', 'x-on:click']);

    // Stable across re-renders, which a random id per render would not be — and the
    // panel is the one place where that costs everything.
    //
    // The panel teleports out of the document flow and carries no id in its markup: the script
    // writes it from this value and puts it back when a morph's patch takes it off. A fresh id
    // per render would update the trigger's aria-controls and the x-data scope while the panel
    // in the document still carried the id from the render before it. The two halves stop
    // pointing at each other, and nothing in the markup looks wrong: both sides are
    // well-formed, they simply name different things. `progress` derives its id the same way, for the same
    // reason: inside a wire:poll region every poll would mint a new id.
    //
    // Not uniqid(): microsecond resolution, so two dropdowns rendered in the same
    // microsecond, like the two halves of a split button, would share one id, and
    // a single click would open both panels. `DomId::unique` keeps the stability
    // while deriving from the caller's `name` when there is one.
    $panelId = \Pushery\WireKit\Support\DomId::unique(
        $name ? $name.'-panel' : null,
        'wk-dropdown-panel-'
    );

    // Blade compiles an unbound attribute to a string, and 'false' is truthy.
    $block = BooleanProp::from($block, false, 'dropdown', 'block');
    // A lazy dropdown builds its panel the first time it is needed (utils/lazy-panel.js). The root
    // names itself to the render hook and builds on the pointer or the focus: the panel is
    // teleported out, so the root's area is the trigger's.
    $lazy = BooleanProp::from($lazy, BooleanProp::from(config('wirekit.components.dropdown.lazy', false)), 'dropdown', 'lazy');

    // A shared dropdown answers to its name, which its triggers point at. Without one it answers to
    // nothing: development refuses it, and production draws the panel nobody can open.
    $shared = BooleanProp::from($shared, false, 'dropdown', 'shared');
    $sharedName = $shared && is_string($name) ? trim($name) : '';

    if ($shared && $sharedName === '') {
        \Pushery\WireKit\Support\StrictnessGate::reject('dropdown', 'name', '', 'a name for a shared dropdown, which the triggers of its rows open it by (dropdown.trigger for="...")', '');
    }

    // The names its entries read, with the values they hold before a trigger opens the panel.
    $sharedValues = $shared ? \Pushery\WireKit\Support\DropdownValues::accepted($with, 'dropdown') : [];

    // Base wrapper classes — relative positioning context for floating panel
    $classes = WireKit::resolveClasses(
        'dropdown',
        'base',
        $block ? 'relative block w-full' : 'relative inline-block',
        $scope
    );
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes, holdsParts: true);
@endphp

{{-- Alpine dropdown component with Floating UI positioning.
     Auto-close on item click: event delegation catches bubbled clicks on any
     `[role="menuitem"]` descendant and closes the dropdown. This matches the
     standard WAI-ARIA menu pattern, which every OS menu follows — activating
     a menu item dismisses the menu. User @click handlers on items run first
     (event target phase), then this wrapper handler runs (bubble phase), so the
     user's action is already applied when close() fires. Disabled items are
     filtered out via :not([aria-disabled="true"]).

     ESC is handled at window level (not on the wrapper) so it works regardless
     of where focus currently sits: a keydown fired while focus has fallen back
     to `document.body` never bubbles up to a wrapper-level listener. `window`
     also gives users the conventional "ESC closes menu from anywhere" UX.

     Two composition forms supported (use one, not both):
       1. Named-slot quick form — provide <x-slot:trigger>...</x-slot:trigger>
          and the default slot becomes the panel content. The parent
          auto-wraps trigger + panel sub-components with their ARIA wiring.
       2. Explicit form — nest <x-wirekit::dropdown.trigger> +
          <x-wirekit::dropdown.panel> children directly. Full control over
          sub-component props (width, scope, etc.). --}}
@php
    // A caller's `aria-labelledby` or `aria-label` names the menu the quick form composes, below; on
    // this wrapper, which has no role, ARIA prohibits a name (Support\CallerName). A panel of the
    // caller's own is named by its own `label`, so the explicit form leaves the bag as it is.
    [$callerLabelledBy, $callerLabel] = [null, null];
    if ($shared || \Pushery\WireKit\Support\SlotContent::given($trigger ?? null)) {
        [$callerLabelledBy, $callerLabel, $attributes] = \Pushery\WireKit\Support\CallerName::split($attributes);
    }
@endphp
@if($shared)
{{-- A shared dropdown: the panel alone, once beside a list, which the triggers of its rows open by
     name. The root draws nothing, so it listens for nothing that needs a place on the page: Escape
     on the window, as every dropdown does, and the panel hears its own click outside and its own
     entries (closeOutside(), closeOnEntry()). Inside the panel, a wrapper that draws nothing holds
     the values of the trigger that opened it in a scope of its own, where Livewire's `wire:click`
     finds them across the teleport (components/dropdown-values.js). --}}
@php
    $sharedSlotHtml = (string) $slot;

    if (\Pushery\WireKit\Support\SlotContent::given($trigger ?? null) && config('app.debug')) {
        logger()->warning('[wirekit] dropdown: a shared dropdown draws no trigger of its own, so its <x-slot:trigger> is left out. Its triggers stand in the rows: <x-wirekit::dropdown.trigger for="'.$sharedName.'">.');
    }
@endphp
<div
    hidden
    x-data="wirekitDropdown({ placement: {{ \Pushery\WireKit\Support\AlpinePayload::string($placement) }}, offset: {{ \Pushery\WireKit\Support\NumericProp::int($offset, 0, 'dropdown', 'offset') }}, panelId: {{ \Pushery\WireKit\Support\AlpinePayload::string($panelId) }}, shared: {{ \Pushery\WireKit\Support\AlpinePayload::string($sharedName) }} })"
    x-on:keydown.escape.window="isOpen && ! $event.defaultPrevented && close()"
    data-wk-panel-id="{{ $panelId }}"
    data-wk-dropdown-shared="{{ $sharedName }}"
    @if($lazy) data-wk-lazy-panel-host @endif
    {{ $attributes }}
>
    @wirekitLast(str_contains($sharedSlotHtml, 'data-wk-dropdown-panel'))
        @php
            if (config('app.debug')) {
                logger()->warning('[wirekit] dropdown: a shared dropdown composes its panel itself, with the scope its entries read the values of a trigger from. Put the entries in its slot, without <x-wirekit::dropdown.panel>.');
            }
        @endphp
        {!! \Pushery\WireKit\Support\LazyPanel::resolve($sharedSlotHtml, $lazy) !!}
    @else
        @php ob_start(); @endphp
        <x-wirekit::dropdown.panel :label="$callerLabelledBy === null ? ($callerLabel ?? $label) : null" :aria-labelledby="$callerLabelledBy" x-on:click.outside="closeOutside($event)" x-on:click="closeOnEntry($event)"><div role="none" class="contents" data-wk-dropdown-values x-data="wirekitDropdownValues({{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\DropdownValues::data($sharedValues)) }})">{!! $sharedSlotHtml !!}</div></x-wirekit::dropdown.panel>
        {!! \Pushery\WireKit\Support\LazyPanel::resolve((string) ob_get_clean(), $lazy) !!}
    @endwirekitLast
</div>
@else
<div
    {{-- panelId travels through the Alpine scope, not the DOM. The panel is
         teleported out of the document flow to escape a host stacking context, and Alpine keeps
         the scope across that move while `closest()` does not — reading this id off
         `data-wk-panel-id` with an ancestor walk would return null the moment the
         element leaves the component. --}}
    x-data="wirekitDropdown({ placement: {{ \Pushery\WireKit\Support\AlpinePayload::string($placement) }}, offset: {{ \Pushery\WireKit\Support\NumericProp::int($offset, 0, 'dropdown', 'offset') }}, panelId: {{ \Pushery\WireKit\Support\AlpinePayload::string($panelId) }} })"
    x-on:keydown="handleKeydown"
    x-on:keydown.escape.window="isOpen && ! $event.defaultPrevented && close()"
    x-on:click.outside="close()"
    {{-- The same exact-match trap as `_getItems()`: `[role=menuitem]` does not match a
         `menuitemradio` or `menuitemcheckbox` row. A radio menu would still close without the
         other two, but only by accident, because the panel is teleported outside this wrapper
         and a click inside it therefore counts as `click.outside`. A documented behavior
         resting on a side effect of the teleport is one refactor away from a silent
         regression, so all three roles are named. --}}
    x-on:click="$event.target.closest('[role=menuitem]:not([aria-disabled=true]), [role=menuitemradio]:not([aria-disabled=true]), [role=menuitemcheckbox]:not([aria-disabled=true])') && close()"
    data-wk-panel-id="{{ $panelId }}"
    @if($lazy) data-wk-lazy-panel-host x-on:pointerenter="preparePanel()" x-on:focusin="preparePanel()" @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($trigger ?? null))
        {{-- Quick form: <x-slot:trigger> provided. Auto-wrap trigger +
             default slot in the canonical sub-component shells so the
             developer doesn't repeat the trigger/panel composition.

             The wrap is conditional. A call site naming both `<x-slot:trigger>`
             and an explicit `<x-wirekit::dropdown.panel>` would otherwise get two
             nested shells, two teleports and — because the id travels through
             the Alpine scope — the same id on both, and the only signal would be
             a duplicate-id accessibility violation two layers from the cause. So
             the mistake says so out loud in development. --}}
        @php
            // The rendered slot, once, because touching a ComponentSlot twice
            // re-renders it. `data-wk-dropdown-panel` is the panel's own marker.
            $slotHtml = (string) $slot;
            $slotCarriesPanel = str_contains($slotHtml, 'data-wk-dropdown-panel');
        @endphp
        @if($slotCarriesPanel && config('app.debug'))
            @php
                // Gated on debug: a developer warning never reaches a production
                // page.
                logger()->warning('[wirekit] dropdown: this call site uses <x-slot:trigger> AND an explicit <x-wirekit::dropdown.panel>. Pick one — the quick form composes the trigger and the panel for you, so the explicit panel is repeating work the component already does. It is passed through untouched, so nothing is wrapped twice; removing it renders the same markup with one shell less to reason about.');
            @endphp
        @endif
        <x-wirekit::dropdown.trigger>{{ $trigger }}</x-wirekit::dropdown.trigger>
        {{-- The panel marks where a lazy dropdown's template opens and closes, and this dropdown
             writes it there or nothing, from its own `lazy` (Support\LazyPanel). The composed
             panel is captured for that, as the slot is read as a string. --}}
        @if($slotCarriesPanel)
            {{-- Already a panel. Wrapping it again is the defect. --}}
            {!! \Pushery\WireKit\Support\LazyPanel::resolve($slotHtml, $lazy) !!}
        @else
            @php ob_start(); @endphp
            <x-wirekit::dropdown.panel :label="$callerLabelledBy === null ? ($callerLabel ?? $label) : null" :aria-labelledby="$callerLabelledBy">{!! $slotHtml !!}</x-wirekit::dropdown.panel>
            {!! \Pushery\WireKit\Support\LazyPanel::resolve((string) ob_get_clean(), $lazy) !!}
        @endif
    @else
        {{-- Explicit form: developer nests <x-wirekit::dropdown.trigger>
             and <x-wirekit::dropdown.panel> children directly. The default
             slot passes through unchanged — the explicit sub-components
             carry their own ARIA wiring. --}}
        @if(filled($label) && config('app.debug'))
            @php
                // `label` reaches only a panel this file composes, and here the caller composed
                // it. Dropped in silence, the menu stays unnamed while the call site reads as
                // named — the one outcome worse than a warning in the development log.
                logger()->warning('[wirekit] dropdown: `label` names the menu only in the quick form. This call site nests its own <x-wirekit::dropdown.panel>, which the dropdown cannot reach — put `label` on that panel instead.');
            @endphp
        @endif
        {{-- The caller's panel marks where a lazy dropdown's template opens and closes, as above. --}}
        {!! \Pushery\WireKit\Support\LazyPanel::resolve($slot->toHtml(), $lazy) !!}
    @endwirekitLast
</div>
@endif
