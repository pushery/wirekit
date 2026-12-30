{{-- optimistic-ui: n/a — passthrough
     A profile summary with a developer-supplied menu; it owns nothing that changes. --}}
@props([
    'avatar' => null,
    'name' => null,
    'scope' => null,
    // Interactive mode: when true, the profile becomes a focusable
    // button-like element with role="button" + tabindex="0" plus
    // Enter / Space keyboard handlers that synthesize a click event.
    // Used when a profile sits inside a dropdown trigger (or any other
    // parent that listens for click + needs a focusable child for
    // keyboard-reachability). Default false renders a presentational
    // div.
    'interactive' => false,
    // The element this renders. `button` is the better answer wherever the profile is
    // the thing being clicked: the browser gives a real button Space activation, Enter
    // activation and the button role for free, where `interactive` synthesizes the first
    // two from Alpine handlers that do not exist until Alpine boots. Same trade
    // as `app-rail.item`, in the same direction.
    // The default is `div`: a profile is often a passive summary inside something
    // else that is already the control, and nesting a button inside one would be
    // invalid.
    'as' => 'div',
    // Corner rounding, on the control branch — the branch that has a background
    // and a focus ring for a radius to describe.
    //
    // Baked as `sm` before this prop existed, and that is one row's worth of
    // difference in the place this component is most often used: the account
    // trigger at the foot of a sidebar, sitting directly under navigation
    // entries that round on `--radius-wk-nav-item`. One control rounded unlike
    // every neighbor is exactly the mismatch that stops a repository from
    // adopting the component and keeps its hand-built row instead.
    //
    // `nav-item` is on the list for that reason and is not a rung: the shell
    // redefines it per surface (it derives from the panel radius minus the
    // padding), so no fixed rung can stand in for it.
    'radius' => 'sm',
    // Space between the avatar and the name. Reads the `--gap-wk-*` ladder —
    // the tighter of the two, and the one this component already stood on.
    'gap' => 'sm',
    // How loud the name is. `default` is the color this component has always
    // emitted; `muted` is what a navigation column asks for.
    //
    // A sidebar's own entries stand muted at rest and go full on hover
    // (`sidebar/item.blade.php`). The account trigger sits directly under them, so a
    // name baked to the full color leaves exactly one row in the column permanently
    // brighter than every other, and the only way around it would be the slot instead of
    // the `name` prop, with the collapse handling rewritten by hand.
    //
    // A color on the wrapper does not reach it: the span sets its own and wins.
    'tone' => 'default',
    // Inline padding, on the page-edge spine ladder, and on a control with a name the same
    // rung of the control ladder above and below. `none` keeps the DOM this component has
    // always emitted.
    //
    // It exists for the same place `radius` does — the account trigger at the foot of a
    // sidebar. Without it the hover background hugs the name instead of drawing a row,
    // so the entry that closes a navigation list looks unlike every entry in it. That is
    // reachable from a call site as a class, and being reachable that way is exactly the
    // problem: a component whose most common use needs an incantation gets rebuilt by
    // hand instead of adopted.
    'padding' => 'none',
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('profile', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown.enter.prevent', 'x-on:keydown.space.prevent']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $interactive = BooleanProp::from($interactive, false, 'profile', 'interactive');

    // Closed list rather than an open tag name: the only two shapes this layout is
    // written for are a passive box and a control. Anything else would render, and
    // would be a shape nobody checked.
    $tag = WireKit::validateProp('profile', 'as', (string) $as, ['div', 'button']);

    // A real <button> is focusable and clickable on its own, so it needs the affordance
    // and the focus ring whether or not `interactive` was also asked for — that prop
    // synthesizes what the tag already provides.
    $control = $interactive || $tag === 'button';

    // Both maps emit nothing for `none`, which is what the layout primitives
    // already do — `gap-0` and an empty string render the same, and one spelling
    // across the kit is worth more than the shorter one here.
    $gapClasses = match (WireKit::validateProp('profile', 'gap', (string) $gap, ['none', 'xs', 'sm', 'md', 'lg', 'xl', '2xl'])) {
        'none' => '',
        'xs' => 'gap-[var(--gap-wk-xs)]',
        'sm' => 'gap-[var(--gap-wk-sm)]',
        'md' => 'gap-[var(--gap-wk-md)]',
        'lg' => 'gap-[var(--gap-wk-lg)]',
        'xl' => 'gap-[var(--gap-wk-xl)]',
        '2xl' => 'gap-[var(--gap-wk-2xl)]',
    };

    // Muted goes full on hover, which is the half that makes it match rather than
    // merely dim: an entry above it does exactly that. The pair sits on the span
    // because the span is what overrides an inherited color, and it is keyed to a
    // named group so a `group-hover:` a caller writes in the slot cannot capture it.
    $toneClasses = match (WireKit::validateProp('profile', 'tone', (string) $tone, ['default', 'muted'])) {
        'default' => 'text-[color:var(--color-wk-text)]',
        'muted' => 'text-[color:var(--color-wk-text-muted)] group-hover/wk-profile:text-[color:var(--color-wk-text)]',
    };

    $padding = WireKit::validateProp('profile', 'padding', (string) $padding, ['none', 'xs', 'sm', 'md', 'lg', 'xl']);

    $paddingClasses = match ($padding) {
        'none' => '',
        'xs' => 'px-[var(--padding-wk-x-xs)]',
        'sm' => 'px-[var(--padding-wk-x-sm)]',
        'md' => 'px-[var(--padding-wk-x-md)]',
        'lg' => 'px-[var(--padding-wk-x-lg)]',
        'xl' => 'px-[var(--padding-wk-x-xl)]',
    };

    $radiusClasses = match (WireKit::validateProp('profile', 'radius', (string) $radius, ['none', 'sm', 'md', 'lg', 'xl', 'full', 'nav-item'])) {
        'none' => '',
        'sm' => 'rounded-[var(--radius-wk-sm)]',
        'md' => 'rounded-[var(--radius-wk-md)]',
        'lg' => 'rounded-[var(--radius-wk-lg)]',
        'xl' => 'rounded-[var(--radius-wk-xl)]',
        'full' => 'rounded-[var(--radius-wk-full)]',
        'nav-item' => 'rounded-[var(--radius-wk-nav-item)]',
    };

    // ── An avatar-only control is the avatar ──────────────────────────────
    //
    // On an avatar-only trigger `radius="nav-item"` would draw a square ring around a
    // round avatar, doing exactly what it was asked.
    //
    // A radius describes a box, and with no name and no slot there is no box — the
    // control hugs the circle, so the only shape that can look deliberate is the
    // circle's own. The prop keeps its meaning everywhere it has a row to describe,
    // and this is not only about the focus ring: the hover surface is the same
    // rounded-rect around the same circle.
    // `hasActualContent()` rather than `trim((string) $slot)`: Livewire wraps a rendered slot
    // in morph markers, so the string form of an empty slot is not empty — an account trigger
    // inside a Livewire component would have kept its rounded-rect ring, and only there.
    $avatarOnly = $control && ! filled($name) && ! $slot->hasActualContent();

    if ($avatarOnly) {
        $radiusClasses = 'rounded-[var(--radius-wk-full)]';
    }

    // A navigation entry pads its icon above and below as well as at the sides, and its hover
    // background fills that room. A row that answers the pointer takes the same rung of the
    // control ladder above and below its avatar, so its background surrounds the avatar instead
    // of ending at its edge. A profile that is no control draws no background to surround, and an
    // avatar-only control hugs its circle.
    $blockPaddingClasses = $control && ! $avatarOnly ? match ($padding) {
        'xs' => 'py-[var(--padding-wk-y-xs)]',
        'sm' => 'py-[var(--padding-wk-y-sm)]',
        'md' => 'py-[var(--padding-wk-y-md)]',
        'lg' => 'py-[var(--padding-wk-y-lg)]',
        'xl' => 'py-[var(--padding-wk-y-xl)]',
        default => '',
    } : '';

    // Profile — avatar + name display for header areas.
    $classes = WireKit::resolveClasses('profile', 'base', implode(' ', [
        'flex items-center',
        // Only where it is read: the hover half of `muted` needs the group, and a
        // profile that is not a control has no hover to answer.
        $tone === 'muted' && $control ? 'group/wk-profile' : '',
        $gapClasses,
        $paddingClasses,
        $blockPaddingClasses,
        // Add focus-visible ring when this is a control — same shape as the
        // canonical button focus state (matches the button component).
        // `cursor-pointer` is not decoration on the button branch: Tailwind v4's
        // preflight no longer sets `cursor: pointer` on <button> (v3 did), which is where
        // the pointer would otherwise go missing. The rest of the UA chrome — the border, the
        // background, the button's own font — that same preflight already removes,
        // and Tailwind v4 is a hard requirement of this package.
        // An interactive row answers the pointer, not only the keyboard.
        //
        // This branch has always carried `cursor-pointer` and a focus ring, so a keyboard
        // reader saw the row react and a mouse reader saw nothing at all — while the
        // navigation entries directly above it in a sidebar footer light up on hover. The
        // same two tokens they use, so the footer row belongs to the same list it sits at
        // the bottom of.
        $control ? 'hover:bg-[var(--color-wk-bg-active)] hover:text-[color:var(--color-wk-text)] transition-colors duration-[var(--transition-wk-duration)] ' : '',
        $control ? 'cursor-pointer focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-offset-[length:var(--ring-wk-offset)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-offset-[var(--color-wk-ring-offset)] '.$radiusClasses : '',
    ]), $scope);

    // accept either a string URL
    // or an array shape `['src' => ..., 'initials' => ...]` (matching
    // `message.author` and the avatar-component convention). An array
    // echoed straight into `<img src="{{ $avatar }}">` would crash with
    // `htmlspecialchars(): Argument #1 must be of type string, array
    // given`, so it is normalized first.
    // The array shape may arrive as a Collection or as a model; both are read as the record.
    $avatar = \Pushery\WireKit\Support\ListProp::from($avatar);
    $avatarSrc = is_array($avatar) ? ($avatar['src'] ?? null) : (is_string($avatar) ? $avatar : null);
    // An empty address, or one of white space, is no picture, so the profile shows its initials
    // (Support\UrlProp::source()). An address of another kind is none as well.
    $avatarSrc = is_string($avatarSrc) || $avatarSrc instanceof \Stringable ? \Pushery\WireKit\Support\UrlProp::source($avatarSrc) : null;
    $avatarInitials = is_array($avatar) ? ($avatar['initials'] ?? null) : null;
    $avatarAlt = is_array($avatar) ? ($avatar['alt'] ?? '') : '';

    // A button's type is the caller's when it is one a button has, so a form can submit through it;
    // otherwise it stays a plain button. It leaves the attributes below, since a second `type`
    // would lose to the first.
    $wkButtonType = in_array($attributes->get('type'), ['submit', 'reset', 'button'], true) ? $attributes->get('type') : 'button';
@endphp

<{{ $tag }} data-wk-prose-skip
    {{-- Never a submit button. A profile inside a form is a menu trigger, and the
         default type would post the form instead of opening the menu. --}}
    @if($tag === 'button') type="{{ $wkButtonType }}" @endif
    {{-- The synthesized keyboard model is for the div branch only. On a real button it
         would be a second Enter/Space activation on top of the browser's own, firing the
         developer's click handler twice. --}}
    @if($interactive && $tag !== 'button')
        tabindex="0"
        @unless($attributes->has('role')) role="button" @endunless
        {{-- The bare `x-data` is what makes the two handlers below exist. Alpine walks
             only the trees rooted at an element carrying `x-data` or `x-init` — everything
             else in the document is never visited, so an `x-on:` on an unscoped element is
             inert markup: no handler, no error, no console line. The row takes focus and
             announces itself as a button, and Enter does nothing.

             That is not a hypothetical placement. `interactive` is documented for exactly
             the case where a real `<button>` is ruled out — an account row closing a
             sidebar footer — and neither `sidebar` nor `shell-bar` opens a scope around
             their footer slot. The dropdown-trigger usage worked only because the dropdown
             happens to own one, and a Livewire-morphed row worked only because Alpine's
             mutation observer initializes markup inserted after boot. The first server
             render outside both is the shape the docs recommend.

             Empty on purpose: an empty scope inherits from any ancestor scope, so nesting
             this inside a dropdown changes nothing. Gated on the caller not having supplied
             one, because HTML keeps the first of two identical attributes — emitting ours
             unconditionally would silently discard theirs, which is the class
             `StrictnessGate::discardedScopeDirectives` warns about at runtime. --}}
        @if(! $attributes->has('x-data')) x-data @endif
        x-on:keydown.enter.prevent="$el.click()"
        x-on:keydown.space.prevent="$el.click()"
    @endif
    {{-- The row's own tab stop is part of its keyboard model, so a caller's copy leaves the
         bag there; on a real button the component writes none and the caller's stays. --}}
    {{ ($interactive && $tag !== 'button' ? $attributes->except('tabindex') : ($tag === 'button' ? $attributes->except('type') : $attributes))->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-touch-row' => $control && ! $avatarOnly, 'wk-touch-target' => $avatarOnly, $classes])) }}
>
    @if($avatarSrc)
        <img data-wk-prose-skip src="{{ $avatarSrc }}" alt="{{ $avatarAlt }}" loading="lazy" class="h-[var(--size-wk-sm)] w-[var(--size-wk-sm)] rounded-full object-cover" />
    @elseif($avatarInitials)
        {{-- The primitive, not a copy of it: a copy drifts in color, border, text size and
             weight. The color is not cosmetic: the palette derives it from the initials, so
             two people are two colors, and in a list of people the color is what tells two
             rows apart. --}}
        <x-wirekit::avatar
            :initials="$avatarInitials"
            from-initials
            size="sm"
            :alt="$name ?? $avatarInitials"
        />
    @endif
    @if($name)
        {{-- In a collapsed sidebar rail the name becomes sr-only, exactly as a
             `sidebar.item` label does — visually gone, still the accessible name.
             Without this the name stays and wraps across lines inside a column built
             for an avatar, and the footer row ends up taller than the rail it sits in.

             `group-data-[settling]` as well as `group-data-[collapsed]`, because the
             collapse animates: hiding only at the end of it lets the name reflow once
             on the way there. --}}
        {{-- `min-w-0 flex-1 truncate` for the expanded state, which the comment above
             diagnosed and then only fixed for the collapsed one: the same long name that
             wraps at 43px also wraps in a narrow-but-open column, and the row grows the
             same way. `min-w-0` is not decoration — a flex child defaults to `min-width:
             auto`, so `truncate` has nothing to shrink against and silently does nothing.
             That pairing is the trap; the class on its own reads as done. A name the line cuts
             is whole in its `title`, so a reader with a pointer can still read it. --}}
        <span title="{{ \Pushery\WireKit\Support\SlotContent::textOf($name) }}" class="min-w-0 flex-1 truncate text-start text-[length:var(--text-wk-sm)] {{ $toneClasses }} font-[number:var(--font-wk-body-weight)] wk-rail-hide">{{ $name }}</span>
    @endif
    {{ $slot }}
</{{ $tag }}>
