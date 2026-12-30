{{-- optimistic-ui: candidate
     Same, with the group-rollback wrinkle: the snapshot is the sibling selected before the pick.

     The announcer wrapper is not in the way. The `display: contents` wrapper between
     `role="menu"` and its owned item leaves both items direct children of the menu:
     `ariaSnapshot()` in chromium, firefox and webkit shows it on checkbox-item, with the
     same wrapper, the same menu and the same role family.

     Nor is a missing group-level surface. That is true of `radio`, where the browser
     deselects the sibling before any handler runs. Here the item's group value is a
     single Alpine property named by `model` on an ancestor scope, and `wirekitOptimistic`
     already binds to exactly that shape — `bind: '<model>'`, no `value` of its own,
     nested inside the scope that owns it; segmented-control ships on that mechanism. The
     snapshot the rollback needs is the ancestor's previous value, which is one string,
     and putting it back moves every sibling's display with it because they all read the
     same property.

     What is in the way is arbitration, and it is a consequence of the component being
     one item of a group rather than the group. Each item would
     mount its own layer over the shared property, and `mode: 'reject'` guards a
     layer against itself, not against its siblings. Pick B, then pick C while B
     is still in flight: C snapshots B's optimistic value, and a refusal of B
     followed by a refusal of C restores a state the server never held.

     The window is narrow — a menu closes on selection, so a second pick costs a
     re-open — but narrow is not closed, and a group control that can land on a
     value nobody chose is the failure this contract exists to prevent.

     Closing it needs one layer over the whole group, which means a group
     component to host it. That is a new public surface rather than a wiring
     detail, so it stays a candidate here instead of shipping something that
     looks enabled and can land on a value nobody chose. --}}
@props([
    'model' => null, // name of the Alpine variable holding the group's selected value
    'value' => null, // this option's value
    'disabled' => false,
    'shortcut' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown.radio-item', $attributes->getAttributes());

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $disabled = BooleanProp::from($disabled, false, 'dropdown.radio-item', 'disabled');

    // A radio menu item (WAI-ARIA menuitemradio). Selection is coordinated by a shared
    // Alpine variable named by `model` on an ancestor x-data — e.g.
    //   <div x-data="{ sort: 'name' }">
    //     <x-wirekit::dropdown.radio-item model="sort" value="name">Name</x-wirekit::dropdown.radio-item>
    // Clicking sets `sort = value`; the dot + aria-checked reflect `sort === value`.
    $classes = WireKit::resolveClasses('dropdown.radio-item', 'base', implode(' ', [
        'flex items-center gap-x-[var(--gap-wk-sm)] w-full',
        // A long token breaks inside the row, as in dropdown/item.blade.php.
        '[overflow-wrap:anywhere]',
        'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-md)] font-[family-name:var(--font-wk-sans)]',
        'text-[color:var(--color-wk-text)]',
        'transition-colors duration-[var(--transition-wk-duration)] ease-[var(--transition-wk-easing)]',
        // `focus-visible` + a ring, per dropdown/item.blade.php. The background is
        // the hover's shade, one step from the panel this row sits on: enough to
        // follow the pointer, too faint to mark focus on its own, and
        // `focus:outline-hidden` takes the browser's own ring away.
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
    // `model` is written into the Alpine expressions below, so it has to be the name of an Alpine
    // property or a path to one: anything else would be code in an attribute. A value that is no
    // such name is reported and the item renders as one without a model; an empty one is none.
    $model = is_string($model) ? trim($model) : $model;
    if ($model === '') {
        $model = null;
    } elseif ($model !== null && (! is_string($model) || preg_match('/^[A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*$/', $model) !== 1)) {
        \Pushery\WireKit\Support\StrictnessGate::reject('dropdown.radio-item', 'model', \Pushery\WireKit\Support\NumericProp::text($model), 'the name of an Alpine property, such as "sort" or "filters.sort"', '');
        $model = null;
    }

    $isBound = $model !== null && $value !== null;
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

<button
    type="button"
    role="menuitemradio"
    tabindex="-1"
    @if($isBound)
        x-on:click="{{ $model }} = {{ \Pushery\WireKit\Support\AlpinePayload::from($value) }}"
        :aria-checked="{{ $model }} === {{ \Pushery\WireKit\Support\AlpinePayload::from($value) }} ? 'true' : 'false'"
    @else
        aria-checked="false"
    @endif
    @if($disabled) aria-disabled="true" @endif
    {{ $attributes->except(['role', 'tabindex', 'type'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-touch-row', $classes, $disabledClasses])) }}
>{{--
    Radio indicator — an ALWAYS-visible ring (so the whole group reads as a
    radio set, not just the selected row, and stays distinct from the
    checkbox-item's checkmark). Selected: the ring goes accent + a filled
    center dot appears. Reserves its slot so labels stay aligned.
    `wk-choice-frame` marks the ring: under a preset whose border width is 0px the ring is
    gone, and `.wk-choice-frame { --border-wk-width: 1px; }` in the application's stylesheet
    brings it back.
--}}<span class="shrink-0 w-4 h-4 flex items-center justify-center" aria-hidden="true">
        @wirekitLast($isBound)
            <span
                class="wk-choice-frame w-3.5 h-3.5 rounded-full border-[length:var(--border-wk-width)] flex items-center justify-center transition-colors duration-[var(--transition-wk-duration)]"
                :class="{{ $model }} === {{ \Pushery\WireKit\Support\AlpinePayload::from($value) }} ? 'border-[var(--color-wk-accent)]' : 'border-[var(--color-wk-border-strong)]'"
            >
                <span x-show="{{ $model }} === {{ \Pushery\WireKit\Support\AlpinePayload::from($value) }}" x-cloak class="w-1.5 h-1.5 rounded-full bg-[var(--color-wk-accent)]"></span>
            </span>
        @else
            {{-- Static (non-model) radio item: a plain outline ring as the affordance. --}}
            <span class="wk-choice-frame w-3.5 h-3.5 rounded-full border-[length:var(--border-wk-width)] border-[var(--color-wk-border-strong)]"></span>
        @endwirekitLast
    </span>{{--
    The parts of the item touch: no text of this template stands between them, so a `<button>`,
    which keeps a run of white space as a flex item, sets no gap beside an empty item before or
    after the label. Every echo is followed by the next directive or tag on its line.
--}}{{ $slot }}{{ $shortcutPart }}</button>
