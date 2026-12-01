{{-- optimistic-ui: n/a — client-only
     Its state is the parent's open state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'scope' => null,
    // Optional fallback aria-label used when the trigger has no accessible
    // name (icon-only triggers, responsive layouts that hide the visible
    // label below sm). Defaults to "Open menu". Explicit aria-label /
    // aria-labelledby on the inner button or an sr-only span both win
    // over this fallback — see x-init below.
    'ariaLabelFallback' => null,
    // The name of a shared dropdown this trigger opens: the `name` of the dropdown with `shared`,
    // written once beside the list. The trigger then stands alone in its row, and the panel moves
    // to it when it opens.
    'for' => null,
    // The values this trigger hands the entries of the shared panel, as `['line' => $line->id]`.
    // The entries read them as names, as in a `wire:click` that calls `discount(line)`.
    'with' => [],
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown.trigger', $attributes->getAttributes());

    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.
    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    // The trigger of a shared dropdown stands outside it and answers its own keys as well.
    $sharedFor = is_string($for) ? trim($for) : '';

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, $sharedFor !== '' ? ['x-on:click', 'x-on:keydown'] : ['x-on:click']);

    // Values reach entries of a shared panel only, so on any other trigger they would be dropped
    // without a word: development refuses them.
    $sharedValues = $sharedFor !== '' ? \Pushery\WireKit\Support\DropdownValues::accepted($with, 'dropdown.trigger') : [];

    if ($sharedFor === '' && $with !== [] && $with !== null) {
        \Pushery\WireKit\Support\StrictnessGate::reject('dropdown.trigger', 'with', 'without for', 'values on the trigger of a shared dropdown, which names it in for="..."', '');
    }

    // Resolved here rather than in @props, because a literal there is frozen for every
    // locale: this string becomes the accessible name of every icon-only dropdown trigger
    // (it is written onto the inner control by trigger-aria.js), so a non-English
    // application would have had to pass the prop at every call site to avoid leaking an
    // English name to screen readers — and forgetting one instance is invisible.
    $ariaLabelFallback ??= __('wirekit::Open menu');

    use Pushery\WireKit\WireKit;

    $classes = WireKit::resolveClasses('dropdown.trigger', 'base', '', $scope);
@endphp

{{-- Dropdown trigger wrapper — positioning reference for Floating UI.

     ARIA attributes (aria-haspopup, aria-expanded, aria-controls) are applied
     to the inner interactive element (button/link) via x-init, not to this
     wrapper div. The ARIA spec requires these attributes to live on elements
     with interactive roles; placing them on a generic <div> fails axe-core's
     aria-allowed-attr rule.

     Auto-aria-label: when the inner button has no accessible name (no
     aria-label, no aria-labelledby, no visible or sr-only text content),
     we inject `ariaLabelFallback` (the translated "Open menu" by default). This catches
     icon-only triggers and responsive layouts where the visible label is
     hidden below the `sm` breakpoint. Explicit developer-side labels on
     the inner button always win — the auto-inject only fires on the
     empty-name path. --}}
@if($sharedFor !== '')
{{-- The trigger of a shared dropdown, in a row of a list. It stands outside the dropdown, so it
     answers its own click and its own keys and asks for the dropdown by the name in
     `data-wk-dropdown-for`, which also tells the panel's click outside that this trigger answers
     the click itself (components/dropdown-trigger.js). --}}
<div
    data-wk-dropdown-trigger
    data-wk-dropdown-for="{{ $sharedFor }}"
    x-on:click="toggle()"
    x-on:keydown="handleKeydown"
    x-data="wirekitDropdownTrigger({ labelFallback: {{ \Pushery\WireKit\Support\AlpinePayload::from($ariaLabelFallback) }}, shared: {{ \Pushery\WireKit\Support\AlpinePayload::string($sharedFor) }}, values: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\DropdownValues::data($sharedValues)) }} })"
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{ $slot }}
</div>
@else
<div
    {{-- A DOM marker, because `x-ref` alone does not reach the dropdown.

         This element declares its own `x-data`, which makes it a scope root, and an
         `x-ref` registers into the closest `x-data` scope, so `x-ref="trigger"` registers
         here rather than on the dropdown wrapper. `this.$refs.trigger` in the dropdown
         factory would resolve to `undefined`, `close()` would focus nothing, and every
         dismissal would drop the user on `<body>` (WCAG 2.4.3).

         The `x-ref` stays for anything already reading it from inside this scope. --}}
    data-wk-dropdown-trigger
    x-ref="trigger"
    x-on:click="toggle()"
    {{-- The ARIA wiring lives in resources/js/components/dropdown-trigger.js,
         over the same util popover and hover-card use. It was a third copy of
         that logic and had already drifted; it was also an IIFE with two
         declarations and an early return, which Alpine's CSP build parses none
         of — so under a strict policy the trigger got no ARIA at all. It still
         opened, and announced itself as a button that leads nowhere. --}}
    x-data="wirekitDropdownTrigger({ labelFallback: {{ \Pushery\WireKit\Support\AlpinePayload::from($ariaLabelFallback) }} })"
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{ $slot }}
</div>
@endif
