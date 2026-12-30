{{-- optimistic-ui: n/a — client-only
     Its state is disclosure state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'label' => '',
    'icon' => null,
    // Whether the section starts expanded. Open unless the call or the configuration
    // (`components.sidebar.collapsible.open`) says otherwise. A fold `persist` stored for the reader
    // wins over either.
    'open' => config('wirekit.components.sidebar.collapsible.open', true),
    // Optional localStorage key. When set, the open/closed state survives a reload —
    // same semantics as the sidebar component's own `persist`. Null keeps it ephemeral.
    'persist' => null,
    // Open on every load whatever `persist` stored, for the section that holds the current page:
    // `:force-open="$entry->isActive()"`. A reader who folds it keeps it folded for this visit.
    // False leaves the stored state in charge, as without the prop.
    'forceOpen' => false,
    // Trigger styling. 'default' looks like a sidebar.item (nav row). 'heading' makes
    // it a small uppercase tracked section label (matching a collapsible sidebar.group)
    // for designs that treat the group title as a section heading rather than a nav row.
    'variant' => 'default',
    // False draws the same section without the disclosure: its head is a row to read, its
    // entries stand indented below it, and nothing folds. `open`, `persist` and `force-open`
    // have nothing to act on then.
    'foldable' => true,
    // Builds the entries of a section the server draws closed the first time they are needed:
    // when it opens, when the pointer or the focus reaches its head, when `persist` opens it, and
    // when the sidebar folds to its icon rail. Until then the page holds them in a template, which
    // the browser neither lays out nor hands to Alpine. Once built, they stay. The default comes
    // from the configuration (`components.sidebar.collapsible.lazy`).
    'lazy' => config('wirekit.components.sidebar.collapsible.lazy', false),
    // Fetches the entries of a section the server draws closed from this address the first time
    // they are needed, instead of holding them in the page. The address answers with the entries in
    // a sidebar that carries the props of the page's sidebar, or with the entries alone. Only an
    // address on the page's own origin is asked, and it answers itself: a redirect, to another origin
    // or to a login page, counts as an answer that fails. A section the server draws open renders its
    // slot, and asks the address only when the slot is empty.
    'entriesSrc' => null,
    // The address of a page that lists the section's entries. The head is then a link to it: where
    // JavaScript runs it folds the section, and where it does not it leads there.
    'entriesHref' => null,
    'scope' => null,
])

{{-- Read from the sidebar, a group or a section around this one: whether a name that does not
     fit is cut with an ellipsis (the argument is at the sidebar's `truncate`). --}}
@aware(['truncate' => false])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('sidebar.collapsible', $attributes->getAttributes());
    $truncate = \Pushery\WireKit\Support\BooleanProp::from(
        \Pushery\WireKit\Support\AwareProp::read('truncate', ['sidebar'], false, ['sidebar.group', 'sidebar.collapsible']),
        false,
        'sidebar.collapsible',
        'truncate',
    );
    // `@aware` leaves its key in the bag, where it would render as a stray attribute.
    $attributes = $attributes->except(['truncate']);

    // The folded column's layout is written only where the sidebar can fold, as sidebar.item
    // decides it: a sidebar that is not `collapsible` never carries `data-collapsed`, and a section
    // that renders without its sidebar on the stack writes it.
    $folds = \Pushery\WireKit\Support\AwareProp::within(['sidebar']) !== true
        || \Pushery\WireKit\Support\BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('collapsible', ['sidebar'], false), false);
    $foldFlat = $folds ? ' group-data-[collapsed]/wk-sidebar:ms-0 group-data-[collapsed]/wk-sidebar:ps-0 group-data-[collapsed]/wk-sidebar:border-s-0' : '';

    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.
    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\DomId;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $open = BooleanProp::from($open, BooleanProp::from(config('wirekit.components.sidebar.collapsible.open', true)), 'sidebar.collapsible', 'open');
    $forceOpen = BooleanProp::from($forceOpen, false, 'sidebar.collapsible', 'forceOpen');
    $foldable = BooleanProp::from($foldable, true, 'sidebar.collapsible', 'foldable');

    // In a sidebar with `mode="selection"` a section does not fold. The column is a listbox, which
    // holds options and groups: a disclosure button is neither, and its arrows would walk onto the
    // rows of a closed section, which nobody sees. The section stands as with `:foldable="false"`,
    // its group and its name kept. The mode is read as the sidebar takes it, so a `collapsible`
    // sidebar, which falls back to navigation, keeps its sections folding.
    $inListbox = \Pushery\WireKit\Support\AwareProp::read('mode', ['sidebar'], 'navigation', ownTag: false) === 'selection'
        && ! BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('collapsible', ['sidebar'], false, ownTag: false), false);

    if ($inListbox && $foldable) {
        $foldable = false;

        if (config('app.debug')) {
            $foldInListboxWarning = '[wirekit] sidebar.collapsible: a section does not fold inside a '
                .'`mode="selection"` sidebar. The column is a listbox, which holds options and groups, '
                .'so the section stands open with its name, as with `:foldable="false"`.';
        }
    }

    $lazy = BooleanProp::from($lazy, BooleanProp::from(config('wirekit.components.sidebar.collapsible.lazy', false)), 'sidebar.collapsible', 'lazy');
    $open = $open || $forceOpen;

    $entriesSrc = is_string($entriesSrc) && trim($entriesSrc) !== '' ? trim($entriesSrc) : null;
    $entriesHref = is_string($entriesHref) && trim($entriesHref) !== '' ? trim($entriesHref) : null;

    // A section with an address holds no entries while the server draws it closed, and asks for
    // them when it is drawn open with an empty slot. One that does not fold shows its entries with
    // the page, so it has nothing to wait for.
    $fetchesEntries = $entriesSrc !== null && $foldable && (! $open || ! \Pushery\WireKit\Support\SlotContent::given($slot));

    // Only a section the server draws closed holds its entries back: an open one shows them with
    // the page, and one that does not fold has no closed state.
    $lazyEntries = ! $fetchesEntries && $lazy && $foldable && ! $open;

    // The head leads to the page of the section's entries wherever no script folds the section.
    $headLink = $entriesHref !== null && $foldable;
    $headTag = $headLink ? 'a' : 'button';

    if (config('app.debug')) {
        if (! $foldable && ($entriesSrc !== null || $entriesHref !== null)) {
            $entriesWarning = '[wirekit] sidebar.collapsible: `entries-src` and `entries-href` act on a section that folds. '
                .'This one does not fold, so it shows the entries of its slot with the page, and its head is a row to read.';
        } elseif ($entriesSrc !== null && ! \Pushery\WireKit\Support\SameOrigin::holds($entriesSrc)) {
            $entriesWarning = '[wirekit] sidebar.collapsible: `entries-src` names an address on another origin, "'.$entriesSrc.'". '
                .'A section asks only an address on the page\'s own origin, since the entries it puts in the page start as its '
                .'components, so this one stays empty.';
        }
    }

    $variant = WireKit::validateProp('sidebar.collapsible', 'variant', $variant, ['default', 'heading']);

    // The `label` names the trigger button — it is that button's accessible name and
    // nothing else. Without these two values a section of four links would reach
    // assistive tech as a button followed by four links, with nothing binding them
    // together.
    //
    // Read through the bag rather than written before it. A hardcoded attribute followed
    // by the bag's own emits the attribute twice and the first one wins, so a developer's
    // own name would be present in the markup and still never reach the reader, which is
    // why sidebar.toggle reads it the same way. A caller supplying
    // aria-labelledby gets no aria-label from us, so the two never compete for one name.
    $groupLabel = $attributes->has('aria-labelledby')
        ? null
        : (\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label') ?: (\Pushery\WireKit\Support\SlotContent::textOf($label) !== '' ? \Pushery\WireKit\Support\SlotContent::textOf($label) : null));

    // The role is coupled to the name instead of being emitted unconditionally. A
    // role="group" nothing can name announces a boundary and then cannot say what the
    // boundary is for — noise in the accessibility tree of every page that uses one.
    // bento-grid and accordion couple it the same way.
    $groupRole = $attributes->get(
        'role',
        $groupLabel !== null || $attributes->has('aria-labelledby') ? 'group' : null
    );

    // The disclosed region needs an id so the trigger's `aria-controls` can name it —
    // the wiring the standalone <x-wirekit::collapsible> already carries.
    //
    // Seeded from the label, falling back to a bare icon name, because a per-render id
    // makes Livewire's morph treat the region as a new node on every round trip: it
    // replaces the live node with a clone, and x-collapse replays its height transition
    // instead of holding the open height. With neither a label nor an icon, `stableId`
    // counts instead, which is page-unique and the same on the next render.
    //
    // Suffixed rather than reused: the bag emits a caller-supplied `id` on the root, and
    // two elements sharing one id is a defect of its own.
    //
    // A seed can still repeat on one page: the same label in two sidebars, or in two
    // previews of one documentation page. The deduper keeps the first id as it is and
    // appends `-2` to a repeat, so each trigger names its own region. An id the caller
    // chose is used as given, its whitespace as a hyphen, since `aria-controls` splits on it.
    //
    // A label given as markup seeds with its text, or its tags would stand in the id.
    //
    // A section that does not fold has no trigger to name the region, so it takes no id.
    $labelSeed = $label instanceof \Illuminate\Contracts\Support\Htmlable ? \Pushery\WireKit\Support\SlotContent::textOf($label) : (string) $label;
    $panelId = $foldable
        ? (DomId::valid($attributes->get('id')) ?? DomId::unique(WireKit::stableId(
            'wk-sidebar-collapsible',
            $labelSeed !== ''
                ? $labelSeed
                : (is_string($icon) && ! str_contains($icon, '<') ? $icon : null)
        ), 'wk-sidebar-collapsible-')).'-panel'
        : null;

    // The layout every row of this section shares, the trigger in both variants and the head of a
    // section that does not fold: an icon and a label one sidebar item's gap apart, as sidebar.item
    // draws them. One string, so the four rows cannot drift apart.
    $rowLayout = 'flex items-center gap-[var(--space-wk-nav-icon-gap)] w-full';

    // Collapsible sidebar group — a disclosure widget that toggles child items.
    // The default trigger looks like a sidebar item but acts as an expand/collapse
    // toggle. Uses aria-expanded for AT, and indents child content by one level.
    $triggerClasses = WireKit::resolveClasses('sidebar.collapsible', 'trigger', implode(' ', [
        $rowLayout,
        ...($folds ? ['group-data-[collapsed]/wk-sidebar:justify-center'] : []),
        'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]',
        // Same row-height floor as sidebar.item, and for the same reason: the label carries
        // `sr-only` in the collapsed rail, so without a floor this row is sized by its
        // label while expanded and by its icon while collapsed — 2.75px per row on the
        // shipped type ramp, which moves everything below the rail when it collapses.
        'min-h-[calc(1lh_+_var(--padding-wk-y-sm)_*_2)]',
        'rounded-[var(--radius-wk-nav-item)]',
        'text-[color:var(--color-wk-text-muted)]',
        'hover:bg-[var(--color-wk-bg-active)]',
        'hover:text-[color:var(--color-wk-text)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
    ]), $scope);

    // The 'heading' variant lives in its own resolvable block so a theme can restyle
    // just the heading typography without copying the ~12 default-trigger classes and
    // drifting on the next release. Mirrors sidebar.group's collapsible-trigger tokens
    // (small uppercase tracked label) while keeping the icon + label + chevron layout.
    $headingTriggerClasses = WireKit::resolveClasses('sidebar.collapsible', 'trigger-heading', implode(' ', [
        $rowLayout,
        ...($folds ? ['group-data-[collapsed]/wk-sidebar:justify-center'] : []),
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

    $triggerClasses = $variant === 'heading' ? $headingTriggerClasses : $triggerClasses;

    // The head of a section that does not fold: the trigger's layout and type with nothing to
    // press, so no hover, no focus ring and no pointer. Its own blocks, one per variant, so a
    // theme that restyles the trigger does not hand a reading row the look of a control.
    $headClasses = $variant === 'heading'
        ? WireKit::resolveClasses('sidebar.collapsible', 'head-heading', implode(' ', [
            $rowLayout,
            'px-[var(--padding-wk-x-sm)] pt-[var(--padding-wk-y-sm)] pb-[2px]',
            'text-[length:var(--text-wk-xs)]',
            'font-[number:var(--font-wk-heading-weight)]',
            'uppercase tracking-wider',
            'text-[color:var(--color-wk-text-subtle)]',
        ]), $scope)
        : WireKit::resolveClasses('sidebar.collapsible', 'head', implode(' ', [
            $rowLayout,
            'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]',
            'min-h-[calc(1lh_+_var(--padding-wk-y-sm)_*_2)]',
            'text-[color:var(--color-wk-text-muted)]',
        ]), $scope);

    // Child container — indented to show hierarchy, with a guide line down the indent.
    //
    // The line is what makes a nested list read as nested at a glance. Indentation alone
    // is ambiguous once a label wraps: a second line of text starts at the same x as a
    // child item, and the eye cannot tell a wrapped parent from a child. Every reference
    // console draws this line for exactly that reason.
    //
    // It uses the logical inline-start edge (`border-s`, `ms-`, `ps-`) so a page that reads from the right
    // document gets the guide on the side its hierarchy actually grows from. Purely
    // decorative: the structure is already carried by aria-expanded on the trigger and by
    // the items being inside the disclosed region, so nothing is lost when it is not seen.
    $childClasses = WireKit::resolveClasses('sidebar.collapsible', 'children', implode(' ', [
        'flex flex-col gap-[2px]',
        // A section with an icon stands its line in the middle of that icon, one without where its
        // name begins.
        $icon ? 'ms-[var(--space-wk-nav-icon-indent)]' : 'ms-[var(--space-wk-nav-indent)]',
        'ps-[var(--padding-wk-x-md)]',
        'border-s-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
    ]), $scope);

    // The size of the head's icon, the one the line's indent is reckoned from.
    $iconClasses = 'size-[var(--size-wk-nav-icon)]';

    // A bare name draws a glyph of the icon set; markup in the slot is drawn as it came, in a box.
    $iconIsName = is_string($icon) && ! str_contains($icon, '<');
@endphp

@if(isset($foldInListboxWarning))
    <div x-data="wirekitDevWarning({ message: {{ \Pushery\WireKit\Support\AlpinePayload::from($foldInListboxWarning) }} })" hidden></div>
@endif
@if(isset($entriesWarning))
    <div x-data="wirekitDevWarning({ message: {{ \Pushery\WireKit\Support\AlpinePayload::from($entriesWarning) }} })" hidden></div>
@endif
@if($foldable)
<div
    x-data="wirekitSidebarDisclosure({ open: {{ $open ? 'true' : 'false' }}, forceOpen: {{ $forceOpen ? 'true' : 'false' }}, persist: {{ $persist === null ? 'null' : \Pushery\WireKit\Support\AlpinePayload::from($persist) }} })"
    @if($groupRole) role="{{ $groupRole }}" @endif
    @if($groupLabel !== null) aria-label="{{ $groupLabel }}" @endif
    {{ $attributes->except(['role', 'aria-label']) }}
>
    {{-- Trigger button — toggles the child items. aria-expanded announces
         the current state to screen readers. --}}
    {{-- In the collapsed icon rail the disclosure trigger is `hidden`: the heading
         (icon + label + chevron) is unreadable at 3.5rem and there is nothing to
         disclose there — the children are force-shown as a flat icon list below,
         matching the static sidebar.group's rail behavior. --}}
    {{-- With `entries-href` the head is a link to the page of the section's entries, so a reader
         without JavaScript reaches them there. Alpine gives it the role and the state of a button,
         and its click and the Enter and Space keys fold the section instead of leaving the page.
         `data-wk-prose-skip` stands first in both forms: inside prose the link would otherwise take
         prose's link rules, and on the button it changes nothing. --}}
    <{{ $headTag }} data-wk-prose-skip
        @if($headLink)
        href="{{ $entriesHref }}"
        x-bind:role="'button'"
        x-bind:aria-expanded="isOpen ? 'true' : 'false'"
        x-on:click.prevent="toggle()"
        x-on:keydown.space="pressHead($event)"
        @else
        type="button"
        x-on:click="toggle()"
        aria-expanded="{{ $open ? 'true' : 'false' }}"
        :aria-expanded="isOpen ? 'true' : 'false'"
        @endif
        aria-controls="{{ $panelId }}"
        {{-- With no label the trigger's only contents are the aria-hidden icon and the
             aria-hidden chevron, so it reaches a screen reader as a bare "button"
             (WCAG 4.1.2) — the same class as the sidebar's own collapse toggle. Fall
             back to a generic name, exactly as sidebar.group does for its twin.
             A caller's `aria-label` cannot serve here: it is read through the bag above
             and names the root, not this button. --}}
        @if((string) $label === '') aria-label="{{ __('wirekit::Section') }}" @endif
        {{-- A lazy section builds its entries as the pointer or the focus reaches its head, so the
             components in them have started by the time the head is pressed, and a section with an
             address asks for them then. --}}
        @if($lazyEntries || $fetchesEntries) x-on:pointerenter="prepare()" x-on:focus="prepare()" @endif
        data-wk-rail-gone class="wk-touch-row {{ $triggerClasses }}"
    >
        @if($icon)
            {{-- Icon — decorative, hidden from AT. A bare name string resolves
                 via the WireKit icon system (consistent with sidebar.item /
                 dropdown.item); a <x-slot:icon> or inline markup (non-string
                 ComponentSlot, Htmlable) renders verbatim. `data-wk-icon-nudge`
                 lifts it onto the label's letters, level with the item icons
                 in the same column. --}}
            {{-- Markup in the slot stands in a box as a block, centered and in its own size, as in a
                 sidebar entry. The head is gone from a folded column, so no size of the rail applies. --}}
            <span class="{{ $iconIsName ? 'shrink-0' : 'flex shrink-0 items-center justify-center' }}" data-wk-icon-nudge aria-hidden="true">
                @wirekitLast($iconIsName)
                    {{ \Pushery\WireKit\Support\IconSvg::html($icon, ['class' => $iconClasses], navigation: true) }}
                @else
                    {{ $icon }}
                @endwirekitLast
            </span>
        @endif
        {{-- Wraps unless `truncate` asks otherwise — see the sidebar's prop for the rule. --}}
        @if($truncate)<x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="min-w-0 flex-1 wk-cut-label text-start wk-rail-hide" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $label }}</x-wirekit::text>@else<span class="min-w-0 flex-1 break-words text-start wk-rail-hide">{{ $label }}</span>@endif
        @if(\Pushery\WireKit\Support\SlotContent::given($trailing ?? null))
            {{-- Anything the caller wants at the end of the trigger.
                 A group is collapsed to keep the list short — and if it contains items with
                 counters, those counters vanish with it. `persist` makes that permanent:
                 collapse once and the numbers are never seen again without going to look.
                 Collapsing stops being a decision about space and becomes one that destroys
                 information.
                 A slot rather than a `badge` prop, and the difference is not academic: a
                 section often wants a silent dot, not a sum — a total across three work
                 queues would assert an urgency the number cannot know. A prop
                 that takes a count cannot express "something is there" without saying how
                 much.
                 Alpine's `isOpen` is in scope here, so the caller decides when it shows —
                 `x-show="! isOpen"` gives the common case, where the individual counters are
                 already visible once the group is expanded and a second summary of the same
                 quantity is one too many. Deliberately not decided for them: a dot that
                 means "unread" reads differently from one that means "attention", and only
                 one of those is redundant when expanded. --}}
            <span data-wk-rail-gone class="shrink-0">{{ $trailing }}</span>
        @endif
        {{-- Chevron indicator — rotates when open; hidden in the collapsed rail. --}}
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
    </{{ $headTag }}>

    {{-- Collapsible children — shown/hidden with Alpine when the sidebar is expanded.
         In the collapsed rail they are FORCE-SHOWN as a flat, centered icon list
         (the indent is dropped via ps-0) instead of being hidden: the section icons
         stay reachable, matching the static sidebar.group. `childrenVisible()` checks
         that `collapsed` is in scope: a sidebar that does not collapse has none, and a
         bare `open || collapsed` would throw a ReferenceError there. --}}
    {{-- `x-cloak` only on a section the server renders closed, as in sidebar.group. --}}
    {{-- A lazy section's entries wait in a template, the panel's first element, until the section
         first shows them (`utils/lazy-entries.js`). A section with an address holds an empty one
         that names it, and its entries arrive from there. --}}
    <div id="{{ $panelId }}" x-show="childrenVisible()" x-collapse @unless($open) x-cloak @endunless class="{{ $childClasses }}{{ $foldFlat }}">
        @wirekitLast($fetchesEntries)
            <template data-wk-lazy-entries data-wk-entries-src="{{ $entriesSrc }}"></template>
        @elseif($lazyEntries)
            <template data-wk-lazy-entries>{{ $slot }}</template>
        @else
            {{ $slot }}
        @endwirekitLast
    </div>
    @wirekitLast(is_string($persist) && $persist !== '' && ! $forceOpen)
        @include('wirekit::components.partials.disclosure-persist-seed', ['seedKey' => $persist, 'seedOn' => $open])
    @endwirekitLast
</div>
@else
{{-- A section that does not fold: the trigger's row to read and the entries indented below it,
     with no disclosure, no Alpine state and no seed script. The root keeps the group and its name.
     In the collapsed icon rail the head hides as the trigger does, and the entries form a
     flat column of icons. --}}
<div
    @if($groupRole) role="{{ $groupRole }}" @endif
    @if($groupLabel !== null) aria-label="{{ $groupLabel }}" @endif
    {{ $attributes->except(['role', 'aria-label']) }}
>
    <div data-wk-rail-gone class="{{ $headClasses }}">
        @if($icon)
            {{-- Markup in the slot stands in a box as a block, centered and in its own size, as in a
                 sidebar entry. The head is gone from a folded column, so no size of the rail applies. --}}
            <span class="{{ $iconIsName ? 'shrink-0' : 'flex shrink-0 items-center justify-center' }}" data-wk-icon-nudge aria-hidden="true">
                @wirekitLast($iconIsName)
                    {{ \Pushery\WireKit\Support\IconSvg::html($icon, ['class' => $iconClasses], navigation: true) }}
                @else
                    {{ $icon }}
                @endwirekitLast
            </span>
        @endif
        {{-- Wraps unless `truncate` asks otherwise — see the sidebar's prop for the rule. --}}
        @if($truncate)<x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="min-w-0 flex-1 wk-cut-label text-start" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $label }}</x-wirekit::text>@else<span class="min-w-0 flex-1 break-words text-start">{{ $label }}</span>@endif
        @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($trailing ?? null))
            {{-- Always shown: a section that does not fold never hides the entries it would sum. --}}
            <span class="shrink-0">{{ $trailing }}</span>
        @endwirekitLast
    </div>
    <div class="{{ $childClasses }}{{ $foldFlat }}">
        {{ $slot }}
    </div>
</div>
@endif
