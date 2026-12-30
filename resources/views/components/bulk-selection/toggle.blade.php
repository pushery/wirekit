{{-- optimistic-ui: n/a — client-only
     It selects or clears the page's rows by clicking their boxes, which carry the application's
     binding; its own state is read from them. --}}
@props([
    // The checkbox's accessible name. "Select all rows on this page" in the reader's language
    // without one.
    'label' => null,
    // The size of the box, as a checkbox takes it: `sm`, `md` or `lg`. Without one it is the size
    // every checkbox of the application takes, `wirekit.components.checkbox.size`, so the header
    // matches rows drawn by `x-wirekit::checkbox` at theirs.
    'size' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('bulk-selection.toggle', $attributes->getAttributes());

    // The label is the checkbox's name, an attribute, so markup is read as its text.
    $label = filled($label) ? ($label instanceof \Illuminate\Contracts\Support\Htmlable ? \Pushery\WireKit\Support\SlotContent::textOf($label) : \Pushery\WireKit\Support\NumericProp::text($label)) : __('wirekit::Select all rows on this page');

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`, as on a checkbox.
    $size = \Pushery\WireKit\WireKit::validateProp('bulk-selection.toggle', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: config('wirekit.components.checkbox.size', 'md')), ['md', 'sm', 'lg']);

    // The bag lands on the checkbox, where `disabled="false"` would read as disabled: HTML reads a
    // flag's presence, not its value.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);

    // A caller's `x-on:change` runs beside the view's own, which selects the page, as `@change`.
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:change']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions belong on the label, the
    // outermost element, where Livewire matches a keyed entry and where showing it shows the whole
    // control (Support\OuterAttributes).
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // Disabled while the page has no row to choose, unless the caller decides it: a `disabled`
    // of the caller's, written or bound in Alpine, stays the only one.
    $bindsDisabled = ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'disabled')
        && ! $attributes->has('x-bind:disabled')
        && ! $attributes->has(':disabled');

    // The box of a checkbox, class for class, so the header looks like the rows it selects: the
    // same size, border and fill, the same check mark and, for a page partly selected, the same
    // dash. Its place beside the first line of a text is a checkbox's as well, so a header cell and
    // a row cell hold their boxes at the same height. The touch target is set in front of the
    // resolved block, so a personalization of the block keeps it.
    $sizing = match ($size) {
        'sm' => 'w-4 h-4',
        'lg' => 'w-6 h-6',
        default => 'w-5 h-5',
    };
    $alignment = match ($size) {
        'sm' => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1rem)_/_2))]',
        'lg' => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1.5rem)_/_2))]',
        default => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1.25rem)_/_2))]',
    };
    $classes = 'wk-touch-target '.\Pushery\WireKit\WireKit::resolveClasses('bulk-selection.toggle', 'base', implode(' ', [
        'relative inline-flex items-center justify-center shrink-0',
        $sizing,
        $alignment,
        'rounded-[var(--radius-wk-sm)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border-strong)] peer-hover:border-[var(--color-wk-border-strong-hover)]',
        'bg-[var(--color-wk-bg-input)]',
        'peer-checked:bg-[var(--color-wk-accent)]',
        'peer-checked:border-[var(--color-wk-accent)]',
        'peer-indeterminate:bg-[var(--color-wk-accent)]',
        'peer-indeterminate:border-[var(--color-wk-accent)]',
        // A checked or mixed box keeps its accent border under the pointer.
        'peer-checked:peer-hover:border-[var(--color-wk-accent)]',
        'peer-indeterminate:peer-hover:border-[var(--color-wk-accent)]',
        'peer-focus-visible:ring-[length:var(--ring-wk-width)]',
        'peer-focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'peer-focus-visible:ring-[var(--color-wk-ring)]',
        'peer-focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        'peer-disabled:opacity-[var(--opacity-wk-disabled)]',
        'peer-disabled:cursor-not-allowed',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
        'text-[color:var(--color-wk-accent-fg)]',
    ]), $scope);
@endphp

{{-- Checked when every row of the page is, mixed when some are. `indeterminate` is a property,
     so the block's state is bound to `data-wk-indeterminate` and `x-wk-indeterminate` sets the
     property from it: the CSP build's evaluator assigns no property of an element, so an
     expression that sets it throws there. Disabled while the page has no row to choose. Outside
     the Shift range, which covers the rows.

     Drawn as a checkbox draws itself: the native field is visually hidden and holds the state,
     and the box beside it shows that state through `peer-*`, its check mark and its dash through
     the field's state over the box (`.peer:checked ~ *`). The label turns a press on the box into a press on the field. A
     class of the caller's lands on the label, the element the page lays out, so a display, a
     position or a margin there places the whole control, and `hidden` takes the field out of the
     tab order with its box; a key and a show of the caller's land on the label as well, and every
     other attribute lands on the field. --}}
<label {{ $outerAttributes }} {{ $attributes->only('class')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['group relative inline-flex items-start align-top cursor-pointer'])) }}>
    <input
        type="checkbox"
        data-wk-bulk-toggle
        data-wk-range-skip
        x-bind:checked="pageAll"
        x-bind:data-wk-indeterminate="pageSome"
        x-wk-indeterminate
        @if($bindsDisabled) x-bind:disabled="pageEmpty" @endif
        x-on:change="toggle()"
        @unless(\Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-label') || \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-labelledby')) aria-label="{{ $label }}" @endunless
        {{ $attributes->except(['type', 'x-bind:checked', 'class'])->class(['peer', 'sr-only']) }}
    />
    {{-- `wk-choice-frame` marks the element whose edge is the control, as on a checkbox: under a
         preset whose border width is 0px the edge is gone, and
         `.wk-choice-frame { --border-wk-width: 1px; }` in the application's stylesheet brings it
         back. --}}
    <span class="wk-choice-frame {{ $classes }}" aria-hidden="true">
        {{ \Pushery\WireKit\Support\KitIcons::svg('check', 'hidden [.peer:checked~*_&]:block pointer-events-none w-full h-full p-0.5 text-[color:var(--color-wk-accent-fg)]') }}
        {{ \Pushery\WireKit\Support\KitIcons::svg('dash', 'hidden [.peer:indeterminate~*_&]:block pointer-events-none w-full h-full p-0.5 text-[color:var(--color-wk-accent-fg)]') }}
    </span>
</label>
