{{-- optimistic-ui: supported
     Its checked state is a server value even though the menu around it is not, so
     `undo` fits: a single boolean whose previous value belongs to the server,
     and putting it back costs the reader nothing — the same call toggle-button makes.

     This component is the button, so the announcer has nowhere to go inside it —
     a live region there becomes part of the accessible name. It sits in a
     `display: contents` wrapper instead, which lands between the panel's
     `role="menu"` and this `role="menuitemcheckbox"`, and a menu owns its
     menuitems directly. Break that and the item stops being part of the menu for
     a screen reader, silently — the DOM looks identical.

     A role-less `display: contents` element leaves the accessibility tree along
     with the box tree, so the ownership holds. In Chromium, Firefox and WebKit
     the tree is the same with and without the wrapper, both items direct
     children of the menu:

         - menu "Options":
           - menuitemcheckbox "Wrap lines" [checked]
           - text: announcer
           - menuitemcheckbox "Show gutter"
     --}}
@props([
    // The Livewire method to call when the item is toggled, showing the new
    // checked state before the server agrees. A refusal puts the old state back.
    // Adds a `display: contents` wrapper — see the note above for why that is
    // safe inside a menu.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer carries that: it spreads `args` into the call.
    'optimisticArgs' => [],
    'checked' => false,
    'disabled' => false,
    'shortcut' => null, // keyboard-shortcut hint at the inline-end
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown.checkbox-item', $attributes->getAttributes());

    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.
    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $checked = BooleanProp::from($checked, false, 'dropdown.checkbox-item', 'checked');
    $disabled = BooleanProp::from($disabled, false, 'dropdown.checkbox-item', 'disabled');

    // The layer holds the value: without `optimistic` this item keeps its own
    // `x-data="{ on }"`. With it, the
    // layer owns `value` and the local state would be a second writer of one
    // value, so the two are mutually exclusive by construction rather than by
    // documentation.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'value' => (bool) filter_var($checked, FILTER_VALIDATE_BOOLEAN),
        'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
        'debug' => (bool) config('app.debug'),
        // Twice-toggled would otherwise resolve by whichever answer arrives last
        // — network timing, which is both wrong and untestable.
        'mode' => 'reject',
        'messages' => [
            'pending' => __('wirekit::Saving'),
            'reverted' => __('wirekit::Could not save. Change undone.'),
        ],
    ]);

    // A self-toggling menu item with a checkmark (WAI-ARIA menuitemcheckbox). Alpine
    // owns the checked state (initialized from the `checked` prop) so it works in a
    // pure-Alpine context with no backend; add your own @click to also sync Livewire.
    $classes = WireKit::resolveClasses('dropdown.checkbox-item', 'base', implode(' ', [
        'flex items-center gap-x-[var(--gap-wk-sm)] w-full',
        // A long token breaks inside the row, as in dropdown/item.blade.php.
        '[overflow-wrap:anywhere]',
        'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-md)] font-[family-name:var(--font-wk-sans)]',
        'text-[color:var(--color-wk-text)]',
        'transition-colors duration-[var(--transition-wk-duration)] ease-[var(--transition-wk-easing)]',
        // `focus-visible` plus a ring, which is the shape dropdown/item.blade.php
        // carries with its full reasoning — read it there rather than here.
        //
        // A surface alone cannot mark focus in this menu. The background is
        // --color-wk-bg-hover, the text color mixed at 4% into the panel behind this
        // row: about 1.1:1, a shade that follows the pointer and is far too faint to
        // say where the keyboard is, while `focus:outline-hidden` takes the browser's
        // own ring away. The ring measures 17.2:1 in dark and 19.8:1 in light against
        // that panel.
        // The same shape as `dropdown.item`: the panel's inline padding makes room for it,
        // and a focused row that stayed square would be the reported defect on a sibling.
        'rounded-[var(--radius-wk-nav-item)]',
        'focus:outline-hidden',
        'focus-visible:bg-[var(--color-wk-bg-hover)]',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-inset',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'hover:bg-[var(--color-wk-bg-hover)]',
        'cursor-pointer',
    ]), $scope);

    $disabledClasses = $disabled ? 'opacity-[var(--opacity-wk-disabled)] pointer-events-none' : '';
    $checkedBool = (bool) $checked;

    // One name for the visual bindings, so the box and the checkmark follow the
    // value whichever scope owns it — the layer's `value` when optimistic, the
    // local `on` otherwise. Without this the bindings would keep reading a
    // property that does not exist in the optimistic render, and Alpine resolves
    // an unknown name to undefined rather than erroring: the checkmark would
    // simply never appear, on a control whose entire job is showing that state.
    $stateExpr = $optimisticConfig === null ? 'on' : 'value';
    // The keys of the shortcut hint, one text or a list (Support\KeyShortcuts::hintKeys()),
    // drawn as one line, a space between the keys.
    $shortcutText = implode(' ', \Pushery\WireKit\Support\KeyShortcuts::hintKeys($shortcut));

    // The shortcut hint after the label is an echo rather than a block, so Livewire writes no
    // morph markers around it: it comes or goes after the label and moves nothing before it. Its
    // class goes through CompactClasses, as a class attribute in the markup does.
    $shortcutPart = $shortcutText === '' ? '' : new \Illuminate\Support\HtmlString(
        '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('ms-auto shrink-0 ps-[var(--padding-wk-x-md)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)] tabular-nums')).'" aria-hidden="true" data-wk-shortcut-hint>'.e($shortcutText).'</span>'
    );
@endphp

@if($optimisticConfig)
{{-- `display: contents` so the announcer gets a sibling without the item leaving
     the menu's layout — and without it leaving the menu's accessibility tree
     either, in all three baseline engines. See the note at the top. --}}
<div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
@endif
<button
    type="button"
    role="menuitemcheckbox"
    tabindex="-1"
    @if($optimisticConfig)
        {{-- `value` and `toggle()` come from the layer wrapping this element; the
             local x-data is deliberately absent so there is one writer, not two. --}}
        x-on:click="toggle()"
        :aria-checked="value ? 'true' : 'false'"
        x-bind:aria-busy="isPending"
    @else
        x-data="{ on: {{ \Pushery\WireKit\Support\AlpinePayload::from($checkedBool) }} }"
        x-on:click="on = !on"
        :aria-checked="on ? 'true' : 'false'"
    @endif
    aria-checked="{{ $checkedBool ? 'true' : 'false' }}"
    @if($disabled) aria-disabled="true" @endif
    {{ $attributes->except(['role', 'tabindex', 'type'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-touch-row', $classes, $disabledClasses])) }}
>{{--
    Checkbox box — a bordered square that is always visible (mirrors the
    radio-item's always-visible circle), filled with the accent + a
    checkmark when on. With only the checkmark, an unchecked item would
    show no box at all, and the control would be invisible.
--}}<span class="shrink-0 w-4 h-4 flex items-center justify-center" aria-hidden="true">
        <span
            class="w-3.5 h-3.5 rounded-[var(--radius-wk-sm)] border-[length:var(--border-wk-width)] flex items-center justify-center transition-colors duration-[var(--transition-wk-duration)]"
            :class="{{ $stateExpr }} ? 'border-[var(--color-wk-accent)] bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)]' : 'border-[var(--color-wk-border-strong)]'"
        >
            <svg x-show="{{ $stateExpr }}" x-cloak class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
        </span>
    </span>{{--
    The parts of the item touch: no text of this template stands between them, so a `<button>`,
    which keeps a run of white space as a flex item, sets no gap beside an empty item before or
    after the label. Every echo is followed by the next directive or tag on its line.
--}}{{ $slot }}{{ $shortcutPart }}</button>
@if($optimisticConfig)
    {{-- Rendered unconditionally and starting empty: a live region that arrives
         together with its text is a new node, and nothing is announced at all. --}}
    <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
</div>
@endif
