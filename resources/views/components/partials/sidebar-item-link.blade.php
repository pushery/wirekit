{{-- optimistic-ui: n/a — passthrough
     It is the whole rendered body of `sidebar/item.blade.php` and carries that page's
     claim unchanged: the row spreads the attribute bag, so any server action on it is
     the developer's own `wire:*`, written at the call site and never seen here. --}}
{{-- The sidebar row itself — extracted so a tooltip can wrap it.

     A collapsed rail hides the label with `sr-only`: the accessible name survives, and
     a pointer gets nothing at all. Four rows of identical icons name nothing to anyone
     holding a mouse, and the rail one component over already solved this by wrapping
     its link in a tooltip. This partial is what makes the same wrapping possible here
     without duplicating eighty lines of link.

     Included from `sidebar/item.blade.php` and nowhere else; every variable it reads
     comes from that scope. --}}
@if($selectionMode)
    <div
        role="option"
        id="{{ $optionId }}"
        @if($value !== null) data-wk-option-value="{{ $value }}" @endif
        aria-selected="{{ $isSelected ? 'true' : 'false' }}"
        x-bind:aria-selected="isSelected({{ \Pushery\WireKit\Support\AlpinePayload::from($value === null ? null : (string) $value) }}) ? 'true' : 'false'"
        x-on:click="selectOption($el)"
        {{-- No `aria-current`, and that is the point of the mode rather than an omission.
             A page you are on and a value you have picked are two different claims; a row
             that made both would be wrong about one of them. --}}
        {{ $attributes->except(['rel', 'href'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-sidebar-item', 'wk-touch-row', $classes, $activeClasses => $isSelected])) }}
    >
@elseif($itemTag === 'button')
<button data-wk-prose-skip
    type="{{ $buttonType }}"
    @if($active) aria-current="{{ $ariaCurrent }}" @endif
    {{ $attributes->except(['rel', 'target', 'type'])->class($linkClasses) }}
>
@else
<a data-wk-prose-skip
    href="{{ $href }}"
    @if($active) aria-current="{{ $ariaCurrent }}" @endif
    @if($computedRel) rel="{{ $computedRel }}" @endif
    {{ $attributes->except('rel')->merge($trackAttributes)->class($linkClasses) }}
>
@endif
    @if($icon)
        {{-- Icon — decorative; the label is the accessible name. A bare name
             string ("cube") resolves via the WireKit icon system, consistent
             with dropdown.item / context-menu.item / command-palette.item. A
             <x-slot:icon> or inline markup (a non-string ComponentSlot, which
             is Htmlable) renders verbatim, preserving the documented slot
             contract — so both `icon="cube"` and `<x-slot:icon>` now work.
             `data-wk-icon-nudge` moves either of them up onto the label's letters while the
             label shows (the rule beside `wk-rail-hide` in the stylesheet). --}}
        {{-- Markup in the slot, an avatar or a glyph of the caller's, stands in a box as a block,
             centered and in its own size: beside a name and a line of preview an avatar is larger
             than a glyph by design. Folded, the stylesheet gives the box the rail's icon size and
             holds a larger child to it (`[data-wk-sidebar-slot-icon]` in dist/wirekit.css).
             `$iconIsName` comes from the including view, as every variable here does. --}}
        <span class="{{ $iconIsName ? 'shrink-0' : 'flex shrink-0 items-center justify-center' }}" @if(! $iconIsName) data-wk-sidebar-slot-icon @endif data-wk-icon-nudge aria-hidden="true">
            @wirekitLast($iconIsName)
                {{ \Pushery\WireKit\Support\IconSvg::html($icon, ['class' => $iconClasses], navigation: true) }}
            @else
                {{ $icon }}
            @endwirekitLast
        </span>
    @endif
    {{-- In a collapsed rail the label becomes sr-only — visually hidden but
         still the link's accessible name (the icon is decorative). --}}
    {{-- Wraps by default, and truncates only where the sidebar, a group or the row asks for it.
         A navigation entry whose name is clipped does not name anything — "Terminal set…" is
         not a destination, and the reader cannot tell it from its neighbor without hovering.
         `break-words` lets a single long word break inside itself, where it has no space to
         break at, and `min-w-0` gives that break room to happen: a flex item is never narrower
         than its min-content width, which `break-words` does not lower, so without it the word
         keeps its full width and runs past the column. With `truncate` the same `min-w-0`
         bounds the box the ellipsis needs, and the label is a `text` with `truncate="tooltip"`
         that inherits the row's type: the kit's tooltip shows the whole name while it is cut, on
         hover and on the focus of the link, and the text stays whole for a screen reader.
         `wk-cut-label` cuts it only under a pointer that can hover, and the tooltip steps aside
         while the column is folded, where the row's own tooltip names the entry. A row whose
         tooltip shares the page's panel names the label by its id, and the panel shows the
         label's words. --}}
    @if($truncate)
        <x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" :id="$labelId ?? null" class="min-w-0 flex-1 wk-cut-label wk-rail-hide" x-bind:data-wk-tooltip-disabled="$data.collapsed">{{ $slot }}</x-wirekit::text>
    @else
        <span class="min-w-0 flex-1 break-words wk-rail-hide"@if(isset($labelId)) id="{{ $labelId }}"@endif>{{ $slot }}</span>
    @endif
    {{-- Trailing counter (an unread badge). Rendered outside the label span so a long
         name wraps beside it rather than pushing it out, and pushed to the end with ms-auto.

         In the collapsed rail it becomes a dot. The digits have no room at rail
         width, but the counter must not simply vanish either — that is where an
         unread signal matters most. Going `absolute` is what makes this work:
         the dot leaves the flex row entirely, so the lone icon keeps the exact
         center the rail gives it. Sharing the row (the shipped behavior) pushed
         the icon visibly off-center, which is what the browser test measures.

         The digits move to sr-only rather than being hidden, so the count stays
         part of the link's accessible name in both states — a screen-reader user
         gets no icon cue at all and would otherwise lose the information
         outright. Note this differs from hiding the counter and announcing it
         separately; adopting `badge` over a hand-rolled counter changes what
         assistive technology reads out. Documented on the component page. --}}
    @php
        $badgeText = \Pushery\WireKit\Support\LocalizedNumber::countOrNull($badge);

        // The dot of the folded column, in a sidebar that can fold (`$folds`, sidebar.item).
        $badgeFold = ($folds ?? true) ? ' '.implode(' ', [
            'group-data-[collapsed]/wk-sidebar:absolute',
            'group-data-[collapsed]/wk-sidebar:top-[var(--padding-wk-y-sm)]',
            'group-data-[collapsed]/wk-sidebar:end-[var(--padding-wk-x-sm)]',
            'group-data-[collapsed]/wk-sidebar:ms-0',
            'group-data-[collapsed]/wk-sidebar:p-0',
            'group-data-[collapsed]/wk-sidebar:h-2',
            'group-data-[collapsed]/wk-sidebar:w-2',
        ]) : '';

        // The new-tab hint stands after the label, so it is an echo rather than a block and
        // Livewire writes no morph markers around it. Its class goes through CompactClasses, as
        // a class attribute in the markup does.
        $newTabHint = $opensNewTab
            ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e(__('wirekit::(opens in new tab)')).'</span>')
            : '';
    @endphp
    @if($badgeText !== null)
        <span class="shrink-0 ms-auto inline-flex items-center justify-center px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-full)] text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)]{{ $badgeFold }}"><span class="wk-rail-hide">{{ $badgeText }}</span></span>
    @endif
    {{ $newTabHint }}
    @if($submenu)
        {{-- Submenu indicator — signals a flyout or sub-navigation exists.
             Purely visual hint; only shown when the developer opts in via :submenu="true". --}}
        <svg data-wk-rail-gone class="w-3.5 h-3.5 shrink-0 text-[color:var(--color-wk-text-subtle)] wk-submenu-indicator rtl:-scale-x-100" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
        </svg>
    @endif
    {{-- On a touch surface a finger gets a square of the touch target around the row. An open
         row is wider than that and the square adds nothing; a folded one keeps the width the
         rail's derived width leaves it, which is what keeps its icon on the column's axis, and the
         square reaches past it into the scroller's inset instead. Drawn by the stylesheet under a
         coarse pointer and on `data-wk-touch` only; the span itself takes no pointer event. The
         span is a point at the middle of the row, with no box of its own: the square is centered
         on it either way, and a box over the whole row would lie over the label, where a contrast
         checker such as axe finds the label covered and leaves its contrast undecided. --}}
    <span class="wk-touch-target pointer-events-none absolute inset-0 m-auto h-0 w-0" aria-hidden="true"></span>
@if($selectionMode)
    </div>
@elseif($itemTag === 'button')
</button>
@else
</a>
@endif
