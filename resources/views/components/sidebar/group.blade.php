{{-- optimistic-ui: n/a — client-only
     Its state is disclosure state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
{{-- Why this view has a class behind it.

     `collapsible` means two things in a sidebar. Here it folds the group's rows; on the sidebar
     it lets the column become an icon rail, and each row reads the sidebar's through `@aware`,
     which answers with the nearest ancestor that was called with the name.
     `Pushery\WireKit\Components\SidebarGroup` takes `collapsible` in its constructor, so this
     group is never that ancestor. The prop stays declared below, because that declaration is
     what every catalog and guard reads. A view compiled before the class existed reaches this
     file anonymously until its cache is cleared: the prop then arrives as an attribute, and the
     group still folds. --}}
@props([
    'label' => null,
    // When set, the group heading becomes a disclosure button that folds its items.
    // `open` is the initial state (default open — a section keeps showing its children
    // until the user folds it), `persist` is an optional localStorage key so the fold
    // state survives a reload (same semantics as the sidebar's own `persist`).
    'collapsible' => false,
    'open' => true,
    'persist' => null,
    // Open on every load whatever `persist` stored, for the section that holds the current page:
    // `:force-open="$entry->isActive()"`. A reader who folds it keeps it folded for this visit.
    // False leaves the stored state in charge, as without the prop.
    'forceOpen' => false,
    // Whether the group's heading and the names of its entries are cut with an ellipsis instead of
    // wrapping. Left out, the sidebar's value holds (the argument is at the sidebar's prop).
    'truncate' => null,
    // With `collapsible`: builds the entries of a group the server draws closed the first time they
    // are needed, as `sidebar.collapsible`'s `lazy` does. The default comes from the configuration
    // (`components.sidebar.group.lazy`).
    'lazy' => config('wirekit.components.sidebar.group.lazy', false),
    'scope' => null,
])

{{-- Read from the sidebar, a group or a section around this one: whether a name that does not
     fit is cut with an ellipsis (the argument is at the sidebar's `truncate`). --}}
@aware(['truncate' => false])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('sidebar.group', $attributes->getAttributes());
    $truncate = \Pushery\WireKit\Support\BooleanProp::from(
        \Pushery\WireKit\Support\AwareProp::read('truncate', ['sidebar'], false, ['sidebar.group', 'sidebar.collapsible']),
        false,
        'sidebar.group',
        'truncate',
    );
    // `@aware` leaves its key in the bag, where it would render as a stray attribute.
    $attributes = $attributes->except(['truncate']);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\DomId;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — normalize
    // against each prop's own default so a cast never flips a feature that was on.
    $collapsible = BooleanProp::from($collapsible, false, 'sidebar.group', 'collapsible');

    // In a sidebar with `mode="selection"` a group does not fold. The column is a listbox, which
    // holds options and groups: a disclosure button is neither, and its arrows would walk onto the
    // rows of a closed group, which nobody sees. The group stands open with its name. Both reads
    // skip this tag, whose own `collapsible` is the group's: the mode is the sidebar's, taken as
    // the sidebar takes it, so a `collapsible` sidebar, which falls back to navigation, keeps its
    // groups folding.
    $inListbox = \Pushery\WireKit\Support\AwareProp::read('mode', ['sidebar'], 'navigation', ownTag: false) === 'selection'
        && ! BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('collapsible', ['sidebar'], false, ownTag: false), false);

    if ($inListbox && $collapsible) {
        $collapsible = false;

        if (config('app.debug')) {
            $foldInListboxWarning = '[wirekit] sidebar.group: `collapsible` is ignored inside a '
                .'`mode="selection"` sidebar. The column is a listbox, which holds options and groups, '
                .'so the group stands open with its name.';
        }
    }

    $open = BooleanProp::from($open, true, 'sidebar.group', 'open');
    $forceOpen = BooleanProp::from($forceOpen, false, 'sidebar.group', 'forceOpen');
    $lazy = BooleanProp::from($lazy, BooleanProp::from(config('wirekit.components.sidebar.group.lazy', false)), 'sidebar.group', 'lazy');
    $open = $open || $forceOpen;

    // Only a group that folds and that the server draws closed holds its entries back.
    $lazyEntries = $lazy && $collapsible && ! $open;

    // A group clusters related items under an optional label. The label acts
    // as a section heading (via aria-label on a role="group" container) so
    // screen readers announce "group, <label>" when the user enters.
    $groupClasses = WireKit::resolveClasses('sidebar.group', 'base', 'flex flex-col gap-[2px]', $scope);

    // Label styling — small uppercase label, muted color.
    $labelClasses = WireKit::resolveClasses('sidebar.group', 'label', implode(' ', [
        'px-[var(--padding-wk-x-sm)] pt-[var(--padding-wk-y-sm)] pb-[2px]',
        'text-[length:var(--text-wk-xs)]',
        'font-[number:var(--font-wk-heading-weight)]',
        'uppercase tracking-wider',
        'text-[color:var(--color-wk-text-subtle)]',
    ]), $scope);

    // Collapsible trigger — the same heading look, but a full-width button with a
    // trailing chevron. Only rendered when `collapsible` is set.
    $triggerClasses = WireKit::resolveClasses('sidebar.group', 'trigger', implode(' ', [
        'flex items-center justify-between w-full min-w-0 gap-[var(--space-wk-nav-icon-gap)]',
        'px-[var(--padding-wk-x-sm)] pt-[var(--padding-wk-y-sm)] pb-[2px]',
        'text-[length:var(--text-wk-xs)]',
        'font-[number:var(--font-wk-heading-weight)]',
        'uppercase tracking-wider',
        'text-[color:var(--color-wk-text-subtle)]',
        'hover:text-[color:var(--color-wk-text-muted)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'rounded-[var(--radius-wk-md)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
    ]), $scope);

    // Read through the bag rather than written before it. A hardcoded attribute followed
    // by the bag's own emits the attribute twice and the first one wins, so a developer's
    // own name would be present in the markup and still never reach the reader.
    // sidebar.toggle reads it the same way.
    $groupLabel = $attributes->has('aria-labelledby')
        ? null
        : (\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label') ?: (\Pushery\WireKit\Support\SlotContent::textOf($label) !== '' ? \Pushery\WireKit\Support\SlotContent::textOf($label) : null));

    // The role is coupled to the name: a role that names a boundary and then cannot say
    // what the boundary is for is noise in the accessibility tree of every page that uses
    // one, and it is repeated once per group. bento-grid, accordion and
    // `sidebar.collapsible` couple it the same way, so the same markup announces the same
    // thing in each of them.
    //
    // A caller who wants a role anyway still gets it — the bag is read first, so an
    // explicit `role` on the tag wins over both branches.
    $groupRole = $attributes->get(
        'role',
        $groupLabel !== null || $attributes->has('aria-labelledby') ? 'group' : null
    );

    // The disclosed region's id, so the trigger's `aria-controls` can name it. Seeded:
    // a per-render id would make Livewire's morph replace the live region with a clone,
    // which replays the collapse transition.
    // Suffixed because the bag emits a caller-supplied `id` on the root, and two
    // elements sharing one id is a defect of its own.
    // Only the collapsible branch has a region to name, so a static group computes
    // nothing — the id would be a value nothing reads.
    //
    // The seed falls back past the label, because an unlabeled collapsible group is a
    // shipped shape here rather than an edge case: the trigger below carries a generic
    // name for exactly it. `persist` comes next because two unlabeled groups that both
    // persist their fold state must already carry distinct keys to keep distinct state.
    // With neither, `stableId` counts, which is page-unique and the same on the next
    // render.
    //
    // A seed can still repeat on one page: the same label in two sidebars, or in two
    // previews of one documentation page. The deduper keeps the first id as it is and
    // appends `-2` to a repeat, so each trigger names its own region. An id the caller
    // chose is used as given, its whitespace as a hyphen, since `aria-controls` splits on it.
    //
    // A label given as markup seeds with its text, or its tags would stand in the id.
    $labelSeed = $label instanceof \Illuminate\Contracts\Support\Htmlable ? \Pushery\WireKit\Support\SlotContent::textOf($label) : (string) $label;
    $panelId = $collapsible
        ? (DomId::valid($attributes->get('id')) ?? DomId::unique(WireKit::stableId(
            'wk-sidebar-group',
            $labelSeed !== ''
                ? $labelSeed
                : (is_string($persist) && $persist !== '' ? $persist : null)
        ), 'wk-sidebar-group-')).'-panel'
        : null;
@endphp

@if(isset($foldInListboxWarning))
    <div x-data="wirekitDevWarning({ message: {{ \Pushery\WireKit\Support\AlpinePayload::from($foldInListboxWarning) }} })" hidden></div>
@endif
@if($collapsible)
    {{-- Collapsible section: the heading is a disclosure button, the children fold via
         x-collapse, and the open state optionally persists to localStorage. The outer
         container keeps role="group" + aria-label so AT still announces the labeled
         group; the button carries the expand/collapse role. --}}
    <div
        @if($groupRole) role="{{ $groupRole }}" @endif
        @if($groupLabel !== null) aria-label="{{ $groupLabel }}" @endif
        x-data="wirekitSidebarDisclosure({ open: {{ $open ? 'true' : 'false' }}, forceOpen: {{ $forceOpen ? 'true' : 'false' }}, persist: {{ $persist === null ? 'null' : \Pushery\WireKit\Support\AlpinePayload::from($persist) }} })"
        {{ $attributes->except(['role', 'aria-label'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$groupClasses])) }}
    >
        {{-- The trigger and the section's own control sit side by side. The wrapper is
             only emitted when there is an action, so in a group without one the button
             stays a direct child. --}}
        @if(\Pushery\WireKit\Support\SlotContent::given($action ?? null))<div class="flex items-center gap-[var(--padding-wk-x-xs)]">@endif
        <button
            type="button"
            x-on:click="toggle()"
            aria-expanded="{{ $open ? 'true' : 'false' }}"
            :aria-expanded="isOpen ? 'true' : 'false'"
            aria-controls="{{ $panelId }}"
            {{-- No visible label to name the button? fall back to a generic name so the
                 disclosure control is never nameless (WCAG 4.1.2). --}}
            @unless($label) aria-label="{{ __('wirekit::Section') }}" @endunless
            {{-- A lazy group builds its entries as the pointer or the focus reaches its heading. --}}
            @if($lazyEntries) x-on:pointerenter="prepare()" x-on:focus="prepare()" @endif
            {{-- In the collapsed icon rail the button is `hidden` (not sr-only): the group
                 has no icon to show at rail width and its children are hidden too, so a
                 focusable-but-invisible sr-only control would be a keyboard focus trap with
                 no visible focus indicator (WCAG 2.4.7). --}}
            data-wk-rail-gone class="wk-touch-row {{ $triggerClasses }}"
        >
            {{-- Wraps unless `truncate` asks otherwise — see the sidebar's prop for the rule. --}}
            @if($truncate)<x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="min-w-0 wk-cut-label" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $label }}</x-wirekit::text>@else<span class="break-words">{{ $label }}</span>@endif
            {{-- Chevron rotates when open; hidden in the collapsed icon rail (no room). --}}
            <svg
                {{-- Turned in the markup when the server renders the section open, so the arrow of an open
                     section points down from the first paint rather than turning once Alpine starts. The
                     object form of the binding removes a class it did not add, so a section that closes
                     loses the rotation the markup gave it; its key is the class as the markup writes
                     it, short under `compact`. --}}
                data-wk-disclosure-arrow
                data-wk-rail-gone class="w-3.5 h-3.5 shrink-0 rtl:-scale-x-100 transition-transform duration-[var(--transition-wk-duration)]{{ $open ? ' rotate-90 rtl:-rotate-90' : '' }}"
                :class="{ {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map('rotate-90 rtl:-rotate-90')) }}: isOpen }"
                fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"
            >
                <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
            </svg>
        </button>
        @if(\Pushery\WireKit\Support\SlotContent::given($action ?? null))<div data-wk-rail-gone class="shrink-0">{{ $action }}</div></div>@endif
        {{-- Children — shown/hidden with Alpine when expanded; FORCE-SHOWN as a flat
             icon list in the collapsed rail (the item icons stay reachable), matching
             the static sidebar.group + sidebar.collapsible. The `typeof collapsed`
             guard avoids a ReferenceError when the group sits in a non-collapsible
             sidebar (no `collapsed` in Alpine scope). --}}
        {{-- `x-cloak` only on a section the server renders closed. An open one paints with the
             page instead of appearing once Alpine starts; a closed one stays hidden until then,
             so it never shows its entries for a frame. --}}
        {{-- A lazy group's entries wait in a template, the panel's first element, until the group
             first shows them (`utils/lazy-entries.js`). --}}
        <div id="{{ $panelId }}" x-show="childrenVisible()" x-collapse @unless($open) x-cloak @endunless class="flex flex-col gap-[2px]">
            @wirekitLast($lazyEntries)
                <template data-wk-lazy-entries>{{ $slot }}</template>
            @else
                {{ $slot }}
            @endwirekitLast
        </div>
        {{-- Directly after the panel, so the script's previous sibling is this panel. Only with
             `persist`, and not with `force-open`, which opens the section whatever was stored. --}}
        @wirekitLast(is_string($persist) && $persist !== '' && ! $forceOpen)
            @include('wirekit::components.partials.disclosure-persist-seed', ['seedKey' => $persist, 'seedOn' => $open])
        @endwirekitLast
    </div>
@else
    <div @if($groupRole) role="{{ $groupRole }}" @endif @if($groupLabel !== null) aria-label="{{ $groupLabel }}" @endif {{ $attributes->except(['role', 'aria-label'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$groupClasses])) }}>
        {{-- The `action` slot is the small control that belongs to the section — the
             "add a team" plus beside a Teams heading. It is a sibling of the label, and
             in the collapsible branch a sibling of the disclosure button, because an
             interactive control nested inside another one is invalid and unreachable by
             keyboard in practice.
             The row wrapper is emitted only when there is an action, so a group without
             one keeps its plain DOM — including the label's `sr-only` in the
             collapsed rail, which is deliberate: the heading stays the group's accessible
             name there rather than being removed. The action is `hidden` instead, because
             a control has nothing to say to a screen reader when the section it acts on
             is not shown, and a focusable-but-invisible button is a focus trap with no
             visible indicator. --}}
        @if(\Pushery\WireKit\Support\SlotContent::given($action ?? null))
            <div class="flex items-center justify-between gap-[var(--padding-wk-x-xs)]">
                @if($label)
                    @if($truncate)<x-wirekit::text as="div" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="{{ $labelClasses }} min-w-0 wk-cut-label wk-rail-hide" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $label }}</x-wirekit::text>@else<div class="{{ $labelClasses }} min-w-0 break-words wk-rail-hide">{{ $label }}</div>@endif
                @endif
                <div data-wk-rail-gone class="shrink-0">{{ $action }}</div>
            </div>
        @elseif($label)
            {{-- Visible label; also the accessible name via aria-label above.
                 We render it visually because sighted users benefit from the grouping too. --}}
            @if($truncate)<x-wirekit::text as="div" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="{{ $labelClasses }} wk-cut-label wk-rail-hide" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $label }}</x-wirekit::text>@else<div class="{{ $labelClasses }} wk-rail-hide">{{ $label }}</div>@endif
        @endif
        {{ $slot }}
    </div>
@endif
