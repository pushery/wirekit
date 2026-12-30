{{-- optimistic-ui: n/a — sub-component
     Not a component at all but an @include shared by the two branches of
     app-rail/item.blade.php. It renders a navigation link; nothing here has a value a
     server could accept or refuse. --}}
{{-- The rail module's link, factored out because the item renders it either inside a
     tooltip or bare, and the two branches must not become two copies of the same anchor.
     Every variable it reads ($linkAttributes, $linkDescribedBy, $icon, $iconClasses, $labelClasses,
     $labelText, $labelFitted, $truncate, $labelsTooltip, $badge, $badgeSentence, $liveBadge, $opensNewTab) is resolved in the
     including view —
     @include shares the including scope, so nothing has to be passed.

     `$linkAttributes` in particular is resolved there so both branches take the same
     `except('rel')` and the same class merge from one expression. --}}
{{-- href / aria-current / rel are written here rather than folded into $linkAttributes,
     and they are plain locals from the including view — @include shares that scope, and
     unlike `$attributes` these are not rebound by the surrounding component.
     They belong on the element explicitly for the same reason sidebar.item writes them
     explicitly: `$attributes->merge` treats a value as a default, so a caller's own `rel`
     (even `rel="prev"`) would win and silently defeat the tabnabbing injection, and a
     caller's own `aria-current` would beat the component's own notion of "current". --}}
{{-- The element is chosen by the including view's `as` prop and defaults to `a`. A rail
     module is a destination, so a link is right for nearly all of them; a `button` is for
     the entry that opens something — our own console-shell blueprint builds a dropdown
     trigger out of one, and as a link that trigger does not activate on Space.
     `href` and `rel` are written only in the link branch: they mean nothing on a button,
     and an `href` there is invalid rather than merely useless. `aria-current` is written
     in both, because it is defined for any element and an "active" module is active
     whichever tag draws it. --}}
<{{ $railTag }} data-wk-prose-skip
    {{-- The marker the square-app-icon rule addresses. --}}
    data-wk-rail-item
    @if($railTag === 'button') type="button" @endif
    @if($railTag === 'a') href="{{ $href }}" @endif
    @if($active) aria-current="{{ $ariaCurrent }}" @endif
    @if($railTag === 'a' && $computedRel) rel="{{ $computedRel }}" @endif
    {{-- A caller's description and the counter's sentence, joined in the including view. --}}
    @if($linkDescribedBy !== '') aria-describedby="{{ $linkDescribedBy }}" @endif
    {{ $railTag === 'button' ? $linkAttributes->except('type') : $linkAttributes }}
>
    @if($icon)
        {{-- Decorative: the label below is the accessible name. Markup in the slot, an avatar or a
             glyph of the caller's, stands in a box of the icon's size, centered and as a block, so
             its row is as tall as a row with a named icon. A child larger than the box is held to
             it, a smaller one keeps its size. The box takes the icon's classes, so a theme that
             sizes the icon sizes it too. --}}
        @php($iconIsName = is_string($icon) && ! str_contains($icon, '<'))
        <span class="{{ $iconIsName ? 'shrink-0' : 'flex shrink-0 items-center justify-center [&>*]:max-h-full [&>*]:max-w-full [&>[data-wk-avatar]]:text-[length:calc(var(--size-wk-rail-icon)*0.4)] '.$iconClasses }}" aria-hidden="true">
            @wirekitLast($iconIsName)
                {{ \Pushery\WireKit\Support\IconSvg::html($icon, ['class' => $iconClasses], navigation: true) }}
            @else
                {{ $icon }}
            @endwirekitLast
        </span>
    @endif
    {{-- With `truncate` the name is a `text` with `truncate="tooltip"` that inherits the entry's type: the
         kit's tooltip shows it whole while it is cut, on hover and on the focus of the entry. It stays
         quiet while a rail that names its entries in a tooltip is narrow, where the entry's own tooltip
         names it.

         Beside a counter's sentence the entry's own tooltip never goes quiet, so a tooltip of the name
         would open a second panel beside it. There the cut name leads that tooltip's panel instead
         (`data-wk-tooltip-cut`, tooltip.js). In a rail that names its entries in a tooltip the mark
         holds only while the rail is expanded: while it is narrow, the panel's first line is the name. --}}
    @if($truncate && $badgeSentence !== null)
        <span data-wk-rail-label data-wk-tooltip-cut @if($labelsTooltip) x-bind:data-wk-tooltip-cut="expanded ? '' : null" @endif class="{{ $labelClasses }}">{{ $labelText }}</span>
    @elseif($truncate)
        <x-wirekit::text as="span" truncate="tooltip" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" data-wk-rail-label class="{{ $labelClasses }}" x-bind:data-wk-tooltip-disabled="{{ $labelsTooltip ? '! $data.expanded' : 'false' }}">{{ $labelText }}</x-wirekit::text>
    @else
        {{-- Under the icon a name shrinks down to the fit floor before a word of it breaks. Blink and
             Gecko hyphenate no capitalized English word, so without the fitting a name such as "Push
             Notifications" would break inside its second word, without a hyphen, at the edge of the
             column. The name keeps the lines it takes at its own size: one of several words still
             breaks between them, and shrinks only as far as its widest word needs. A word wider than
             the column even at the floor breaks, at the largest size that breaks it into no more
             lines than the floor does: with a hyphen at a syllable where the page's `lang` allows one
             that fits the line, and inside the word otherwise. --}}
        <span data-wk-rail-label class="{{ $labelClasses }}">@wirekitLast($labelFitted){{ \Pushery\WireKit\Support\FitText::box($labelText, new \Illuminate\View\ComponentAttributeBag(), fewestLines: false) }}@else{{ $labelText }}@endwirekitLast</span>
    @endif
    @php($badgeText = \Pushery\WireKit\Support\LocalizedNumber::countOrNull($badge))
    @if($badgeText !== null || $liveBadge !== null)
        {{-- Going `absolute` in the icon-only rail is what keeps the lone glyph centered —
             sharing the flex row pushes it visibly off-center, which is what the browser
             test measures. In the wide rail it rejoins the row as a pill. The digits move
             to sr-only rather than being removed, so the count stays part of the link's
             accessible name in both states. With a `badge-label` the sentence carries the
             count as the link's description instead, and the bare digits leave the name.
             `data-wk-rail-badge` is what the stylesheet reads to give a counter on a filled
             item, the current module or one under the pointer, the role for a fill.
             With a `live-badge` the counter follows that expression: it is in the markup at any
             count, shown while the expression is above zero, and hidden until the script runs when
             the server knew of nothing to count. --}}
        <span data-wk-rail-badge @if($badgeSentence !== null) aria-hidden="true" @endif class="pointer-events-none absolute end-[calc(var(--padding-wk-x-sm)/2)] top-[calc(var(--padding-wk-y-sm)/2)] h-2 w-2 rounded-[var(--radius-wk-full)] bg-[var(--color-wk-rail-badge)]
            group-data-[labels=inline]/wk-rail:pointer-events-auto
            group-data-[labels=inline]/wk-rail:static
            group-data-[labels=inline]/wk-rail:ms-auto
            group-data-[labels=inline]/wk-rail:inline-flex
            group-data-[labels=inline]/wk-rail:h-auto
            group-data-[labels=inline]/wk-rail:w-auto
            group-data-[labels=inline]/wk-rail:items-center
            group-data-[labels=inline]/wk-rail:px-[var(--padding-wk-x-sm)]
            group-data-[labels=inline]/wk-rail:text-[length:var(--text-wk-xs)]
            group-data-[labels=inline]/wk-rail:font-[number:var(--font-wk-heading-weight)]
            group-data-[labels=inline]/wk-rail:text-[color:var(--color-wk-rail-badge-fg)]" @if($liveBadge !== null) x-show="{{ $liveBadge }} > 0" @if($badgeText === null) x-cloak @endif @endif><span class="sr-only group-data-[labels=inline]/wk-rail:not-sr-only" @if($liveBadge !== null) x-text="{{ $liveBadge }} > 99 ? '99+' : {{ $liveBadge }}" @endif>{{ $badgeText }}</span></span>
    @endif
    {{-- Link branch only. `$opensNewTab` is derived from a `target` attribute, and a
         `<button>` has no target — so on a button this promised a new tab that never
         opens, which is worse than saying nothing: it is a claim made only to the
         people who cannot check it. --}}
    @if($railTag === 'a' && $opensNewTab)
        <span class="sr-only">{{ __('wirekit::(opens in new tab)') }}</span>
    @endif
    {{-- On a touch surface a finger gets a square of the touch target around the module. The
         item keeps the width the rail's derived width leaves it, because that width is what puts
         the glyph on the column's axis, so the square is a hit area rather than a size: centered,
         out of flow and transparent, it reaches past the item into the scroller's inset. The
         stylesheet draws it under a coarse pointer and on `data-wk-touch` only, and the span
         itself takes no pointer event. The span is a point at the middle of the item, with no
         box of its own: the square is centered on it either way, and a box over the whole item
         would lie over the name, where a contrast checker such as axe finds the name covered and
         leaves its contrast undecided. --}}
    <span class="wk-touch-target pointer-events-none absolute inset-0 m-auto h-0 w-0" aria-hidden="true"></span>
</{{ $railTag }}>
