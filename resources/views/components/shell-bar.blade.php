{{-- optimistic-ui: n/a — client-only
     Its own state is the scroll position of the leading cluster — where in a strip of
     tabs the reader has scrolled to. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. A scroll region is keyboard-operable,
     so with a `label` the bar renders a focusable element. --}}
{{-- wirekit:spine-participant — this component joins the page-edge content spine. See docs/extending/spine-contract.md --}}
@props([
    // The border. This is the horizontal line of a console shell: place one bar at
    // the head of each column and the segments meet, because they are the same
    // component reading the same height token rather than three hand-aligned
    // headers. Set false for a second, stacked bar that should not draw a rule of
    // its own (a tab strip directly under the title bar).
    //
    // `true` draws it below the bar, which is what a head wants. `'top'` draws it
    // above instead, for a bar sitting at the foot of a column — an account row at
    // the bottom of a sidebar is the case. Without it such a bar would draw its rule
    // along the column's bottom edge, and a symmetric column would need a bare foot
    // row, which does not match the head it faces.
    'rule' => true,
    // Inline padding, on the page-edge spine scale. `none` is for the rail head,
    // whose content is a centered mark rather than text on the spine.
    //
    // `xs` is the rung a bar needs to line its content up with the navigation rows of
    // the column it sits in. A sidebar pads itself on the extra-small step, a bleeding
    // foot band cancels that padding so its rule reaches the edge, and a bar inside it
    // therefore starts at zero — while the rows above start at the column's inset. The
    // next rung up overshoots by 4px, which reads as a footer row belonging to a
    // slightly different list than the one it closes.
    'padding' => 'lg',
    // Main-axis distribution. `between` (default) pushes the `end` slot to the far
    // edge, which is what a title-plus-actions bar wants; `start` and `center` are
    // for a bar whose content is one cluster.
    'align' => 'between',
    // Sticks the bar to the top of its scrolling ancestor.
    //
    // Read this before reaching for it: in the console layout the bar sits inside
    // the app-shell's content column, and that column carries `overflow-hidden` and
    // therefore never scrolls — so `sticky` there sticks to something that does not
    // move, which is to say it does nothing. It is not a bug to fix here; it is what
    // `position: sticky` means. The console layout does not need it either, because
    // the main region below is the scroller and the bar already stays put.
    // Where it does work: a bar placed in ordinary document flow on a page that
    // scrolls as a document.
    'sticky' => false,
    // Cancels the padding of a host that pads its children, so the bar — and therefore its
    // rule — spans the host's full width and meets its top edge.
    //
    // The case this exists for is a bar placed in a sidebar's `header` zone. A sidebar pads
    // itself uniformly, which is right for navigation items and wrong for a chrome band: the
    // rule ends up inset on three sides and sits 6px below the rule in the columns either
    // side of it, by the padding token's value.
    //
    // The bar does not escape: it marks itself `data-wk-bleed`, and the container stands aside.
    // A zone holding a bleeding bar drops its own inset and pulls back the column's, so the head
    // reaches the column's edge from the inside — see dist/wirekit.css. Outside such a container
    // the prop does nothing at all, which is the right no-op.
    'bleed' => false,
    // An accessible name for the leading cluster.
    //
    // The cluster scrolls rather than clipping (see below), and a scroll region has to be
    // keyboard-operable. Where its content is interactive — a tab strip, a breadcrumb of
    // links — Tab reaches each item and the browser scrolls it into view, so nothing more is
    // owed. Where it is not — a long title, a status line — the region needs a name and a
    // tab stop of its own, and that is what passing a label turns on.
    'label' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('shell-bar', $attributes->getAttributes());

    // `true`, `false` or `top`. Another word is reported (Support\StrictnessGate) and draws the
    // rule below, as `true` does; a word such as `yes` or `0` reads as the switch it names.
    if (is_string($rule) && trim($rule) !== '' && \Pushery\WireKit\Support\BooleanProp::orNull($rule) === null) {
        $rule = \Pushery\WireKit\WireKit::validateProp('shell-bar', 'rule', $rule, ['true', 'false', 'top']);
    }

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `rule="false"` would otherwise keep the rule. Normalize against each prop's
    // own default so a cast never engages a mode that was meant off.
    //
    // `rule` is TRI-STATE, modeled as two booleans rather than cast down to one: it accepts
    // `true` (below), `false` (none) and `'top'` (above). BooleanProp::from() collapses any
    // truthy value to `true`, and the string is truthy, so `'top'` would arrive as an
    // ordinary bottom rule and the foot bar would draw its line along the column's bottom
    // edge, silently, since it still draws A rule. So the edge is read first, and the cast
    // only answers whether there is a rule at all.
    $ruleOnTop = $rule === 'top';
    $hasRule = $ruleOnTop || BooleanProp::from($rule, true);
    $sticky = BooleanProp::from($sticky, false, 'shell-bar', 'sticky');
    $bleed = BooleanProp::from($bleed, false, 'shell-bar', 'bleed');

    $paddingClasses = match (WireKit::validateProp('shell-bar', 'padding', $padding, ['none', 'xs', 'sm', 'md', 'lg', 'xl'])) {
        'none' => '',
        'xs' => 'px-[var(--padding-wk-x-xs)]',
        'sm' => 'px-[var(--padding-wk-x-sm)]',
        'md' => 'px-[var(--padding-wk-x-md)]',
        'lg' => 'px-[var(--padding-wk-x-lg)]',
        'xl' => 'px-[var(--padding-wk-x-xl)]',
    };

    $alignClasses = match (WireKit::validateProp('shell-bar', 'align', $align, ['start', 'center', 'between'])) {
        'start' => 'justify-start',
        'center' => 'justify-center',
        'between' => 'justify-between',
    };

    // `h-`, not `min-h-`. An exact height is the entire contract: two bars whose
    // heights are allowed to differ under content pressure would break the line at
    // exactly the moment a column gets a longer title, on one breakpoint, silently.
    // Content that does not fit is the caller's to truncate — which is why the
    // default slot below is a `min-w-0` flex child.
    //
    // `shrink-0` for the same reason from the other direction: the bar is usually
    // the first child of a flex column, and a flex item's shrink would let a long
    // page steal pixels from the bar's height.
    // `w-full` belongs to the NON-bleeding branch only. Emitting both it and the bleed's
    // width leaves two width utilities of equal specificity on one element, and the winner is
    // then Tailwind's emission order rather than the prop: `w-auto` sorts before `w-full`, so
    // `w-full` would win and the bar would shift left by the host's padding without widening to
    // cover it, leaving its rule short of the column's edge.
    $classes = WireKit::resolveClasses('shell-bar', 'base', implode(' ', [
        'wk-shell-bar',
        'flex shrink-0 items-center',
        $bleed ? '' : 'w-full',
        'h-[var(--size-wk-shell-bar,3.5rem)]',
        'gap-[var(--gap-wk-md)]',
        // The bar inherits the surface it is placed on rather than painting one.
        // A rail head, a sidebar head and a content head sit on three different
        // backgrounds in a toned shell; a background here would flatten all three
        // into one and undo the tone the developer chose.
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // The rule reads the rail's border role rather than --color-wk-border, so the
    // segment crossing a toned column matches that column's own edge instead of
    // drawing a light hairline across a dark surface. On an untoned column the
    // role falls back to --color-wk-border, so nothing changes there.
    // Both variants are written out as whole literals rather than concatenated from an
    // edge and a suffix. Tailwind generates a utility only if it can see the class as
    // text in a source file; `$edge.'-[length:…]'` is assembled at runtime, so the
    // scanner never sees it and the border silently does not exist. `'top'` is matched
    // before the boolean because the two are not exclusive: a top rule is also A rule.
    $ruleClasses = match (true) {
        $ruleOnTop => 'border-t-[length:var(--border-wk-width)] border-[var(--color-wk-rail-border,var(--color-wk-border))]',
        $hasRule => 'border-b-[length:var(--border-wk-width)] border-[var(--color-wk-rail-border,var(--color-wk-border))]',
        default => '',
    };

    // Sticks below a strip above the page (`--wk-strip-inset`, 0px without one), not under it.
    $stickyClasses = $sticky ? 'sticky top-[var(--wk-strip-inset,0px)] z-[var(--z-wk-sticky)]' : '';

    // The block margin cancels the host's own padding; the inline margin cancels that plus
    // the zone's inset, because a zone that insets its content to line up with the navigation
    // is a second layer of the same thing. Logical properties throughout, so a column on a page
    // that reads from the right bleeds on the side its content actually starts from.
    //
    // The bottom is deliberately not canceled: the gap under the head is what separates the
    // rule from the first navigation item, and pulling it up would close it.
    // Nothing. The bar does not escape its container — the container stands aside.
    //
    // Bleeding with negative margins plus a width of `100% + 2 * the padding` would be
    // fragile: an element that relies on overflowing its parent is at the mercy of every
    // ancestor, and any one of them with `overflow: hidden`, `contain: layout`, a transform or
    // a filter clips it without warning.
    //
    // The `data-wk-bleed` marker lets the ancestors drop their own inset instead, in
    // dist/wirekit.css. Same result, no overflow, and nothing to clip.
    $bleedClasses = '';
@endphp

<div
    data-wk-shell-bar
    @if($sticky) data-wk-scroll-inset="top" @endif
    @if($bleed) data-wk-bleed @endif
    {{-- Marks which edge the zone must pull back. A head bleeds upward, a foot downward, and
         the stylesheet cannot tell them apart from position alone: in a collapsible column the
         foot zone is not the last child — the fold control is. --}}
    @if($ruleOnTop) data-wk-rule-top @endif
    {{-- Below `lg` a bar with a trailing cluster puts that cluster on a row of its own once the
         strip and the cluster do not fit side by side, and grows by that row (dist/wirekit.css).
         A centered bar keeps its single row: its cluster is narrower than the bar by design. --}}
    @if(\Pushery\WireKit\Support\SlotContent::given($end ?? null) && $align !== 'center') data-wk-shell-bar-wraps @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, $paddingClasses, $alignClasses, $ruleClasses, $stickyClasses, $bleedClasses])) }}
>
    {{-- min-w-0 is load-bearing: a flex item's automatic minimum size is its content, so a
         long title would push the `end` cluster off the bar instead of truncating. With it,
         `truncate` on the title actually engages.

         It scrolls rather than clipping. A console layout's top bar — three navigation items
         and two actions — is about 520px wide, and the content column of a 375px phone would
         clip about 146px of it under `overflow: hidden`. The clipped part would not merely be
         unseen but unreachable; nothing scrolls a box that has no scroller. A horizontally
         scrolling strip of tabs is what every phone-sized app bar does, and it costs desktop
         nothing because the overflow never engages there.

         `wk-shell-bar-strip` hides the scrollbar rather than thinning it, and that is a change
         of kind rather than of degree. A thin track still paints, and where it paints is the
         bottom edge of a bar whose bottom edge is the shell's rule, so on a phone the reader
         would see a short gray line under a clipped title and read it, correctly, as a rule
         that had come apart.

         Nothing is lost with it gone. The affordance is the clipped item itself — a name cut
         mid-word says there is more of it — and the region stays scrollable by touch, by
         wheel, and by Tab, which scrolls each item into view as it takes focus. That last one
         is why this is not a trade against the keyboard: where the strip holds links, they are
         the tab stops; where it holds text, `label` gives the region its own. --}}
    @if(\Pushery\WireKit\Support\SlotContent::given($start ?? null))
        {{-- The pinned leading cluster, and it exists because the cluster beside it scrolls.
             A hamburger, a back arrow or a workspace mark has to stay put — put one in the
             default slot and it scrolls away with the tabs the moment the bar overflows,
             which on a phone is immediately. `shrink-0` for the same reason the trailing
             cluster has it: the thing that gives way under pressure is the middle.

             The slot's own attributes land on this wrapper, and that is what lets a caller
             write `<x-slot:start class="lg:hidden">`. Without it the only place to hang a
             responsive class would be the control inside, and a control that is `display: none`
             leaves its wrapper behind as a zero-width flex item — which still takes the bar's
             `gap` on both sides of it. The heading beside it then carries a phantom indent
             that nothing in the markup accounts for: one gap's width to the right of the
             text beneath it. --}}
        <div {{ \Pushery\WireKit\Support\SlotAttributes::of($start)->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller(\Pushery\WireKit\Support\SlotAttributes::of($start), 'flex shrink-0 items-center gap-[var(--gap-wk-sm,0.5rem)]')) }}>
            {{ $start }}
        </div>
    @endif
    <div
        {{-- The keyboard half is unconditional. Behind a `label` check it would tie a
             WCAG 2.1.1 obligation to a cosmetic prop: the strip always carries
             `overflow-x-auto`, and most bars omit `label`, so the configuration that
             failed would be the default one. `tabindex` and the focus ring below stay on
             every bar.

             The role and the name are a different thing and wait for the caller. A role
             plus a name is a named container announced in its own right, and a built-in
             default makes every bar in an application the same one — a reader tabbing
             through a three-column shell would hear "Toolbar, group" three times before
             anything with content in it, which is the opposite of what a name is for. So
             the strip is a plain focusable scroller until the caller names it, matching
             every other scroll region in the catalog.

             `filled()`, never `?:` — an interpolated caller value can arrive empty, and a
             named container with an empty name is worth less than no role at all.

             Unconditional means unconditional on a cluster that holds something. An empty
             default slot has nothing to overflow and therefore nothing to scroll to, so a
             tab stop on it is a keypress that lands on a 0 x 0 box and announces nothing —
             the exact outcome `shell-bar.md` warns about under "Never pass `label` to a bar
             whose leading cluster is empty". The gate below enforces that rule rather than
             leaving it to the caller.

             The condition lives in the attribute's value, not around the attribute: a tab
             stop behind a Blade conditional is not a keyboard model the markup can show, and
             read without its conditional the wrapped form has no `tabindex` at all. `map`
             uses the same shape for the same reason.

             `hasActualContent()`, never `isEmpty()`. `ComponentSlot::isEmpty()` is a strict
             `=== ''`, and a default slot that holds nothing but HTML comments, Livewire's morph
             markers among them, is not empty by that test. `hasActualContent()` strips the
             comments before it looks, so it answers the question being asked. --}}
        @if(filled($label) && $slot->hasActualContent())
            role="group"
            aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}"
        @endif
        tabindex="{{ $slot->hasActualContent() ? '0' : '-1' }}"
        @class([
            'wk-shell-bar-strip relative flex min-w-0 items-center gap-[var(--gap-wk-sm,0.5rem)] overflow-x-auto',
            // `overflow-x: auto` clips the block axis too, and a link fills the height of the strip, so its
            // focus ring would lie outside the strip above and below it, and at the far edge of the first
            // and the last link. Padding as wide as the farthest a ring reaches (its width plus its
            // offset, which the ring of a button has), given back by the negative margin, keeps every
            // control where it was and shows its whole ring; the scroll padding stops a control the
            // focus scrolls into view that far short of the edge. Along the strip the room is also as
            // wide as the hover fill of a quiet control: the trigger of a tooltip around a text or an
            // icon reaches `--padding-wk-x-xs` past its words, so at either end of the strip it would
            // otherwise make the strip scroll and lose the edge of its fill. The smallest padding of
            // a bar, `xs`, is that width, so the bar takes the margin.
            '-my-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] py-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] scroll-py-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] -mx-[max(calc(var(--ring-wk-width)_+_var(--ring-wk-offset)),var(--padding-wk-x-xs))] px-[max(calc(var(--ring-wk-width)_+_var(--ring-wk-offset)),var(--padding-wk-x-xs))] scroll-px-[max(calc(var(--ring-wk-width)_+_var(--ring-wk-offset)),var(--padding-wk-x-xs))]' => $paddingClasses !== '',
            // The inline padding of the bar itself absorbs the margin at the two ends of the strip. A bar
            // without padding has none, so there the strip keeps the room above and below only and
            // ends where the bar ends, rather than reaching past both of its edges.
            '-my-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] py-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] scroll-py-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))]' => $paddingClasses === '',
            // The strip is a tab stop, so it must show that it has focus. Behind the
            // same gate as the `tabindex` above: a ring on something nothing can focus is
            // dead CSS, and keeping the two together means one condition to read.
            // The ring runs inside the strip, as on the kit's other scroll regions. The strip
            // reaches past the bar's content into its padding, at the smallest padding as far
            // as the bar's edge, so a ring outside it would lie beyond the bar, where a column
            // that clips its overflow cuts it. Inside, the strip's own padding holds it clear
            // of the controls.
            'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)]' => $slot->hasActualContent(),
            // Grows to fill, so a child that asks for the full width gets it — a workspace
            // brand in the head of a rail is the case. NOT applied under `align="center"`, where
            // the whole point is that the cluster is narrower than the bar and sits in the
            // middle of it. Under `start` and `between` it changes nothing visible: a cluster
            // already pinned to the leading edge looks the same whether or not it grows, and
            // the trailing cluster is `shrink-0` either way.
            'flex-1' => $align !== 'center',
            // One ring color, not a second one reaching for `--color-wk-rail-ring`: two
            // arbitrary-value ring utilities on one element are the same specificity, so
            // which one won would come down to the order in which the build of an application emits
            // them, and the focus ring would change color between projects. `.wk-rail`
            // re-points `--color-wk-ring` to `--color-wk-rail-ring` for its whole subtree,
            // so the single ring above resolves to the color of the rail inside a rail and to
            // the page ring everywhere else.
        ])
    >
        {{ $slot }}
    </div>
    @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($end ?? null))
        {{-- The trailing cluster. `shrink-0` so actions keep their size and the
             title gives way first — the opposite is a bar whose buttons squash
             into unreadable slivers while a heading nobody needs in full stays
             intact. Its attributes reach the wrapper for the same reason the leading
             cluster's do — the two halves of one bar should not answer differently.
             `data-wk-shell-bar-end` is what the stylesheet moves to a row of its own on a
             narrow screen, where keeping its size would cut the strip's first item. --}}
        <div data-wk-shell-bar-end {{ \Pushery\WireKit\Support\SlotAttributes::of($end)->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller(\Pushery\WireKit\Support\SlotAttributes::of($end), 'flex shrink-0 items-center gap-[var(--gap-wk-sm,0.5rem)]')) }}>
            {{ $end }}
        </div>
    @endwirekitLast
</div>
