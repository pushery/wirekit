{{-- optimistic-ui: n/a — sub-component
     The root of a tooltip with a component of its own: the wrapper with its Alpine scope, the
     trigger, and its panel or, drawing into the page's shared panel, its words. The tooltip renders
     it unless its trigger is one element the page's host drives. Included with the tooltip's
     variables, its offset and delays read once there as numbers. --}}
@php
    // The options that differ from the factory's defaults, the only ones written, in one line: a
    // page can hold a few hundred tooltips, and every option in the markup is bytes in each of them.
    // An object always, `{}` with none, which the factory reads as its defaults.
    $tipOptions = (object) array_filter([
        'placement' => $placement !== 'top' ? (string) $placement : null,
        'offset' => $tipOffset !== 6 ? $tipOffset : null,
        'delayShow' => $tipDelayShow !== 300 ? $tipDelayShow : null,
        'delayHide' => $tipDelayHide !== 100 ? $tipDelayHide : null,
        'shared' => $sharedPanel ? true : null,
        'textFrom' => $sharedPanel ? (string) $describedById : null,
    ], static fn (string|int|bool|null $value): bool => $value !== null);
@endphp
{{-- Tooltip wrapper. Its component hears hover, focus and touch on it, Enter and Space on a
     trigger that is a button, and Escape through the page's one listener on the window; it adds
     those listeners itself (`_listen()` in resources/js/components/tooltip.js), so none of them is
     written here. --}}
<{{ $as }} data-wk-prose-skip
    @if($disabled) data-wk-tooltip-disabled="true" @endif
    @if($surface === 'elevated') data-wk-tooltip-surface="elevated" @endif
    {{-- The page's shared panel draws the default look without a class list, so the list is written
         only where it differs, as on a trigger the page's host drives. --}}
    @if($sharedPanel && $tooltipClasses !== $defaultPanelClasses) data-wk-tooltip-panel-class="{{ \Pushery\WireKit\Support\CompactClasses::map('wk-tooltip-panel '.$tooltipClasses) }}" @endif
    @if($tipWordsAttribute !== null) data-wk-tip-words="{{ $tipWordsAttribute }}" @endif
    @if($lazyPanel) data-wk-lazy-panel-host @endif
    x-data="wirekitTooltip({{ \Pushery\WireKit\Support\AlpinePayload::from($tipOptions) }})"
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['relative inline-block'])) }}
>
    {{-- Trigger element — linked to tooltip via aria-describedby. `data-wk-tooltip-trigger` is what
         the stylesheet stands a control in the slot at the top of the trigger's line by, so the
         trigger ends where the control ends. --}}
    {{-- The description sits on this wrapper, and a wrapper `<div>` is not what a reader
         lands on. With `focusable-trigger` the wrapper takes the tab stop and carries the
         name itself, which works. Without it — the documented shape for wrapping a caller's
         own `<button>` — the button is what gets focused, and it has no `aria-describedby`:
         the tooltip is announced to nobody.

         Alpine puts it on the first focusable descendant at init instead, which is where the
         reader actually arrives, and leaves it here when there is none so the wrapper case
         is unchanged. Done in JS rather than in Blade because the trigger is the CALLER's
         markup — this template never sees the element it needs to annotate. --}}
    {{-- Around words, the button the tooltip makes looks like one under the pointer: it takes the
         hover fill of the kit's quiet buttons, a little wider than its words, which keep their
         place (`$triggerFill`). A glyph alone takes none, a control of the caller's in the slot
         keeps its own, and a disabled one the tooltip explains takes no fill around it. --}}
    <{{ $as }} data-wk-prose-skip data-wk-tooltip-trigger x-ref="trigger" @if($triggerDescribes) data-wk-tooltip-describedby="{{ $describedById }}" aria-describedby="{{ $describedById }}" @endif @if($focusableTrigger) tabindex="0" @if($triggerIsButton) role="button" @if($triggerExplainsDisabled) aria-disabled="true" @endif {{ $triggerName }} @endif @class(['rounded-[var(--radius-wk-sm)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]', 'px-[var(--padding-wk-x-xs)] -mx-[var(--padding-wk-x-xs)] hover:bg-[var(--color-wk-bg-hover)]' => $triggerFill]) @endif>
        {{ $slot }}
    </{{ $as }}>

    {{-- The panel of its own, teleported to the overlay root, or, drawing into the page's shared
         panel, the words the trigger is described by, hidden, where none is named. A lazy panel
         waits in a template, and its words stand beside it. Includes and an echo rather than a
         conditional, which Livewire would mark at both ends. --}}
    @includeWhen(! $sharedPanel, 'wirekit::components.partials.tooltip-panel')
    @includeWhen($lazyPanel && $triggerDescribes, 'wirekit::components.partials.tooltip-words')
    {{ $ownWords }}
</{{ $as }}>