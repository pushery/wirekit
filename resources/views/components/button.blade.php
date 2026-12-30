{{-- optimistic-ui: n/a — passthrough
     The canonical passthrough: the developer's wire:click arrives through the attribute bag and this component never sees it. And a button holds no state of its own — the optimism belongs to whatever the click changes, which is why the prop lives there and not here. --}}
@props([
    'intent' => config('wirekit.components.button.intent', 'primary'),
    'surface' => config('wirekit.components.button.surface', 'filled'),
    'size' => config('wirekit.components.button.size', 'md'),
    'type' => 'button',
    // Let a label that a user typed take a second line. Default false: a label the application
    // wrote belongs on one line, and a button that wraps mid-word is the defect there.
    'wrapLabel' => false,
    // On a touch screen, lift the label to the text floor the form fields lift to. Default false:
    // a button on its own is right at its designed size; this is for one that shares a row with a
    // field, where it would otherwise read a size below the field beside it.
    'touchTextFloor' => false,
    // On a touch screen, stand at the touch target's size rather than at the drawn size with a
    // hit area around it. Default false: in a dense toolbar an icon square grown to 44px runs
    // over its container, so it keeps its size there and answers the finger through the area.
    // This is for an icon button in a row with labeled buttons, which stand at 44px there.
    'touchFloor' => false,
    // Show the icon alone and keep the label as the accessible name.
    //
    // The icon itself goes into `<x-slot:iconLeft>` or `<x-slot:iconRight>`. What this adds: a
    // button carrying only an icon would otherwise take the horizontal padding of a text button
    // and render as a wide box with a small glyph floating in the middle, and nothing would hold
    // the label in the accessibility tree once it is hidden.
    //
    // The case is a row action that has to narrow on a phone, where a translated label can take
    // half of what the table leaves. Without the prop the icon and an `sr-only` label go into the
    // slot by hand and the padding is redone from outside; `clipboard-button` has the same shape.
    //
    // The label stays in the default slot. It is rendered visually-hidden rather than
    // dropped, so the button keeps a real accessible name that is translated by the same
    // `__()` the visible one went through and is reachable by voice control — which an
    // `aria-label` on a control with no visible text is not, reliably. A caller who prefers
    // `aria-label` can still use it; this only means they do not have to.
    'iconOnly' => false,
    // The same idea on an axis: show the label where there is room for it and the glyph
    // alone where there is not. Takes a breakpoint name and measures the viewport.
    //
    // Viewport names only, and the difference is not cosmetic. `table.th hideBelowContainer`
    // takes names from Tailwind's container scale, which runs from `3xs` to `7xl`; the viewport
    // scale stops at `2xl`, which is why `table.th hideBelow`, the viewport half, takes `sm` to
    // `2xl`. This prop takes those plus `xs`, written as the width it stands for (see the class
    // table below). A name past `2xl` would emit a `max-3xl:` class that Tailwind generates
    // nowhere, and nothing at runtime would notice: an unknown class is valid HTML and the
    // button simply keeps its label.
    //
    // The viewport, said out loud, because the sibling prop measures something else.
    // `table.th hideBelowContainer` measures a container the kit names (`@container/wk-table`)
    // precisely so an `@`-variant cannot be silently retargeted by whatever a caller nested it
    // in. A button has no container of its own and sits anywhere, so a container-relative
    // variant here would have to measure "the nearest one, whichever that is" — which is the
    // ambiguity that naming was introduced to remove. A call site that really wants the
    // container question writes the two `@`-variants itself and knows which container it set.
    //
    // `iconOnly` wins if both are given, and it says so rather than silently dropping one:
    // asking for "always the glyph" and "the glyph below lg" together is a contradiction, not
    // a refinement.
    'iconOnlyBelow' => null,
    'href' => null,
    'disabled' => false,
    'loading' => false,
    'forceLoading' => false,
    // Scope the loading spinner + disable to this button's own Livewire action,
    // e.g. loading-target="redeliver". The spinner is a child <svg wire:loading>
    // with no target of its own, so Livewire falls back to hasActionForComponent()
    // and flashes it on every commit — including wire:poll refreshes and unrelated
    // sibling actions. Setting loadingTarget emits wire:target so the spinner only
    // reacts to that action. Note: this is `loadingTarget`, not `target` — a
    // `target` prop would collide with the HTML target attribute (target="_blank"
    // + the rel tabnabbing auto-inject). Null = the untargeted behavior; scoping
    // is strictly opt-in.
    'loadingTarget' => null,
    // Whether the busy state disables the control, or only marks it busy.
    //
    // `disabled`, the default, costs the focus: the browser blurs a control the
    // moment it becomes disabled, so the element the reader
    // just activated stops being focused for the whole in-flight window and focus falls to
    // `<body>`. That is WCAG 2.4.3, on every request.
    //
    // `false` swaps the attribute for `aria-busy`, which tells assistive technology the
    // control is busy while it stays focusable and in the tab order. Neither attribute
    // announces the wait. Livewire's `.attr` sets the attribute to `true` (its
    // `toggleBooleanStateDirective` does), so this yields a valid `aria-busy="true"` rather
    // than the attribute's own name.
    //
    // The default is `true`, and the trade is the developer's to make: a control that
    // stays enabled while its action is in flight can be pressed twice.
    'disableOnLoading' => true,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BlazeRender;
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Under Blaze, which an application may let compile this view into a function, no composer
    // runs for it, and it does the composers' work on its bag and on the props it reads as words
    // or as text here (Support\BlazeRender).
    if (BlazeRender::active($attributes)) {
        BlazeRender::normalize($attributes);
        [$intent, $surface, $size, $type, $href, $iconOnlyBelow, $loadingTarget, $scope] = array_map(
            BlazeRender::prop(...),
            [$intent, $surface, $size, $type, $href, $iconOnlyBelow, $loadingTarget, $scope],
        );
    }

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $disabled = BooleanProp::from($disabled, false, 'button', 'disabled');
    $loading = BooleanProp::from($loading, false, 'button', 'loading');
    $disableOnLoading = BooleanProp::from($disableOnLoading, true, 'button', 'disableOnLoading');

    // Blade compiles an unbound attribute to a string, and the string 'false' is truthy — so
    // `wrap-label="false"` would mean the opposite of what the call site reads as, with the
    // page rendering either way and nothing to say so. Normalized against this prop's own
    // default, like every other boolean on this component.
    $wrapLabel = BooleanProp::from($wrapLabel, false, 'button', 'wrapLabel');
    $touchTextFloor = BooleanProp::from($touchTextFloor, false, 'button', 'touchTextFloor');
    $touchFloor = BooleanProp::from($touchFloor, false, 'button', 'touchFloor');
    $iconOnly = BooleanProp::from($iconOnly, false, 'button', 'iconOnly');

    /*
     * The breakpoint name, against the viewport names `table.th hideBelow` takes plus `xs`.
     * `filled()` rather than a null check: an unbound `icon-only-below=""` compiles to an empty
     * string, which is a caller saying nothing rather than naming a width.
     */
    $iconOnlyBelow = filled($iconOnlyBelow) ? (string) $iconOnlyBelow : null;
    if ($iconOnlyBelow !== null && ! in_array($iconOnlyBelow, ['xs', 'sm', 'md', 'lg', 'xl', '2xl'], true)) {
        \Pushery\WireKit\WireKit::validateProp('button', 'iconOnlyBelow', $iconOnlyBelow, ['xs', 'sm', 'md', 'lg', 'xl', '2xl']);
        $iconOnlyBelow = null;
    }

    /*
     * Both at once is a contradiction rather than a refinement, and it is reported the same way
     * the missing-accessible-name check below reports its own: loud where it can be fixed.
     * `iconOnly` wins, because it is the stricter of the two and the one whose padding table
     * has already run.
     */
    if ($iconOnly && $iconOnlyBelow !== null) {
        $message = 'icon-only and icon-only-below contradict each other: the first hides the '
            .'label at every width, the second only below '.$iconOnlyBelow.'. icon-only wins; drop one.';

        if (\Pushery\WireKit\Support\StrictnessGate::shouldThrowOnInvalid()) {
            throw new \InvalidArgumentException('wirekit::button: '.$message);
        }

        if (function_exists('logger')) {
            logger()->warning('[WireKit] button: '.$message);
        }

        $iconOnlyBelow = null;
    }

    // `loadingTarget` implies `loading`, because there is no other reason to set it.
    //
    // Both branches below hang on `$loading`; `loadingTarget` only scopes a spinner that
    // `loading` switches on. Without this, `loading-target="submit"` without `loading` would
    // render a button byte-identical to one without the attribute — no spinner, no disable,
    // nothing — while reading at the call site exactly like a working busy state.
    //
    // Nothing would go red over it: no error, no warning, no log. On a screen a person cannot
    // leave without submitting, a re-consent screen for one, a slow connection then gets no
    // feedback at all, neither visual nor assistive, until the answer comes back.
    $loading = $loading || $loadingTarget !== null;
    $forceLoading = BooleanProp::from($forceLoading, false, 'button', 'forceLoading');

    // warn when developers pass an
    // unknown prop (e.g. `variant="ghost"` when the prop is `surface`).
    // Dev-only — silent in prod. See WireKit::warnUnknownProps() docs.
    WireKit::warnUnknownProps('button', $attributes->getAttributes());

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);
    // Echoed into the tag or bound, the URL is written escaped once (Support\UrlProp).
    $href = \Pushery\WireKit\Support\UrlProp::text($href);

    // Base classes: layout, typography, transitions, focus ring, disabled state
    // All values reference design tokens — no hardcoded colors, sizes, or durations
    $baseClasses = WireKit::resolveClasses('button', 'base', implode(' ', [
        // `whitespace-nowrap` keeps the button's text on a single line
        // alongside the loading-spinner / icon slots. Without it, a
        // narrow button width (or a long label like "Saving…") flexes
        // the text into a second line below the spinner — visually the
        // spinner stacks above the text. `inline-flex` alone does not
        // prevent the inner text node from soft-wrapping at its own
        // whitespace; `whitespace-nowrap` clamps the text to one line.
        // `wrapLabel` flips only the clamp, and the default is one line. The reasoning above
        // is right for a label the application wrote — "Save", "Send test". It is the wrong
        // answer for a label a user typed: a template name, a channel label, an org login are as
        // long as somebody made them, and a row of those would run off the edge of a card rather
        // than take a second line.
        //
        // `flex-nowrap` comes with the wrap, and it is what keeps the reasoning above true:
        // the concern there is the spinner ending up above the text, which is the flex
        // line breaking rather than the text soft-wrapping. Holding the line together lets the
        // label take a second row while the spinner stays beside it.
        //
        // `whitespace-normal` is emitted explicitly rather than by omission: a developer's own
        // `class="whitespace-normal"` does not reliably win, because two Tailwind utilities for
        // one property are decided by their order in the generated stylesheet rather than in the
        // attribute.
        //
        // `[overflow-wrap:anywhere]` comes with the wrap as well. `whitespace-normal` only allows a
        // break at a space or a hyphen, and a typed name often has neither: a template name with
        // underscores, a channel, a repository. Without it the label would stay as wide as the whole
        // word, because that word is its min-content width and a flex row cannot shrink the button below
        // it. `break-word` would allow the break without lowering min-content; `anywhere` does both,
        // and a space still wins wherever there is one. Spelled as an arbitrary property, the same
        // spelling text and heading use for their break values.
        $wrapLabel
            ? 'inline-flex items-center justify-center gap-x-[var(--gap-wk-sm)] whitespace-normal flex-nowrap [overflow-wrap:anywhere]'
            : 'inline-flex items-center justify-center gap-x-[var(--gap-wk-sm)] whitespace-nowrap',
        // Marker for the coarse-pointer touch-target floor in dist/wirekit.css —
        // the same hook `wk-field` gives the form controls. It carries no styling
        // of its own; it exists so a stylesheet rule can reach this element with
        // enough specificity to beat the size utility.
        //
        // The touch text floor's marker rides in the same entry when the prop asks for it: a
        // button on its own is right at its designed size, and one that shares a row with a field
        // takes the size the field lifts to instead of reading smaller beside it.
        //
        // One string with a ternary, never a spread of a nested array: a bracket inside this
        // list ends the block early for every reader that matches it with a lazy `\[(.*?)\]`,
        // and such a reader would see a base block that stops before the focus ring below.
        $touchTextFloor ? 'wk-button wk-touch-text-floor' : 'wk-button',
        'cursor-pointer',
        'font-[family-name:var(--font-wk-sans)]',
        'font-[number:var(--font-wk-body-weight)]',
        'tracking-[var(--font-wk-letter-spacing)]',
        'leading-[var(--font-wk-line-height)]',
        'border-[length:var(--border-wk-width)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:pointer-events-none',
    ]), $scope);

    // accept `outlined` as alias for
    // the canonical `outline` so developers who copy from card (which
    // uses `variant="outlined"`) get the same visual on button.
    $surfaceAliases = ['outlined' => 'outline'];
    // A float beyond the integer range ends a request as an array key on PHP 8.5: read as text.
    $surface = \Pushery\WireKit\Support\NumericProp::key($surface);
    $surface = $surfaceAliases[$surface] ?? $surface;

    // Validate intent + surface (debug mode raises on unknown values).
    if (! in_array($intent, \Pushery\WireKit\VariantResolver::INTENTS, true)) {
        WireKit::validateProp('button', 'intent', $intent, \Pushery\WireKit\VariantResolver::INTENTS);
    }
    if (! in_array($surface, \Pushery\WireKit\VariantResolver::SURFACES, true)) {
        WireKit::validateProp('button', 'surface', $surface, \Pushery\WireKit\VariantResolver::SURFACES);
    }

    $variantClasses = \Pushery\WireKit\VariantResolver::resolve($intent, $surface);

    // Size classes: padding, font size, radius — all from sizing tokens. The height
    // is picked separately below, because it is not one value.
    $sizeClasses = match ($size) {
        'xs' => implode(' ', [
            'px-[var(--padding-wk-x-sm)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-sm)]',
        ]),
        'sm' => implode(' ', [
            'px-[var(--padding-wk-x-sm)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-sm)]',
        ]),
        'md-compact' => implode(' ', [
            'px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'md' => implode(' ', [
            'px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-md)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'lg' => implode(' ', [
            'px-[var(--padding-wk-x-lg)]',
            'text-[length:var(--text-wk-md)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'xl' => implode(' ', [
            'px-[calc(var(--padding-wk-x-lg)*1.25)]',
            'text-[length:var(--text-wk-lg)]',
            'rounded-[var(--radius-wk-lg)]',
        ]),
        default => WireKit::validateProp('button', 'size', $size, ['xs', 'sm', 'md-compact', 'md', 'lg', 'xl']),
    };

    /*
     * An icon-only button with nothing to be named by is a button a screen reader announces as
     * "button" and nothing else — and it is invisible to the person who built it, because the
     * glyph tells them everything.
     *
     * No fallback name is invented, and that is the difference from `clipboard-button`, which
     * can fall back to "Copy to clipboard" because it does exactly one thing. This button does
     * whatever its call site does; a generic name would be a name that passes an automated check
     * and tells a reader nothing, which is worse than the failure it hides.
     *
     * Loud where it can be fixed — throwing in console, a log line in a request — the split every
     * validator in this catalog makes.
     */
    if (($iconOnly || $iconOnlyBelow !== null) && trim(strip_tags((string) $slot)) === '' && ! $attributes->has('aria-label') && ! $attributes->has('aria-labelledby')) {
        $message = 'icon-only needs an accessible name: put the label in the default slot (it is '
            .'rendered visually hidden), or pass aria-label / aria-labelledby.';

        if (\Pushery\WireKit\Support\StrictnessGate::shouldThrowOnInvalid()) {
            throw new \InvalidArgumentException('wirekit::button: '.$message);
        }

        if (function_exists('logger')) {
            logger()->warning('[WireKit] button: '.$message);
        }
    }

    /*
     * The default slot of an icon-only button is its label, rendered visually hidden, and the glyph
     * comes from `iconLeft` or `iconRight`. An icon written into the default slot is hidden with the
     * label, so the button draws an empty box. The person who wrote it reads the icon in the source
     * and sees nothing wrong, so the mistake is named where it can be fixed, the same way as above.
     * An icon in a comment is no icon, so the markup is read without its comments.
     */
    if (($iconOnly || $iconOnlyBelow !== null) && preg_match('/<svg\b/i', (string) \Pushery\WireKit\Support\SlotContent::withoutComments($slot)) === 1) {
        $message = 'icon-only renders the default slot as the visually hidden label, so an icon '
            .'there is never seen: put the icon in <x-slot:iconLeft> or <x-slot:iconRight> and the '
            .'label in the default slot.';

        if (\Pushery\WireKit\Support\StrictnessGate::shouldThrowOnInvalid()) {
            throw new \InvalidArgumentException('wirekit::button: '.$message);
        }

        if (function_exists('logger')) {
            logger()->warning('[WireKit] button: '.$message);
        }
    }

    /*
     * Icon-only replaces that table rather than editing its string, and it runs after it rather
     * than instead of it — so the size is still validated on this path, by the one call that
     * publishes the allow-list.
     *
     * What changes is the horizontal padding, which is the whole point: a text button's `px`
     * around a single glyph is a wide box with something small in the middle. The font size and
     * the radius stay, because the glyph is sized in `em` by every icon this catalog ships and
     * the corner is a property of the size rather than of the content.
     *
     * Spelled out, like the height table below and for the same reason. A class assembled at
     * runtime is a class Tailwind never generates: it scans source text, so the utility would be
     * absent from the stylesheet and the button would silently keep the padding this is here to
     * remove.
     */
    if ($iconOnly) {
        $sizeClasses = match ($size) {
            'xs' => 'text-[length:var(--text-wk-sm)] rounded-[var(--radius-wk-sm)]',
            'sm' => 'text-[length:var(--text-wk-sm)] rounded-[var(--radius-wk-sm)]',
            'md-compact' => 'text-[length:var(--text-wk-sm)] rounded-[var(--radius-wk-md)]',
            'lg' => 'text-[length:var(--text-wk-md)] rounded-[var(--radius-wk-md)]',
            'xl' => 'text-[length:var(--text-wk-lg)] rounded-[var(--radius-wk-lg)]',
            default => 'text-[length:var(--text-wk-md)] rounded-[var(--radius-wk-md)]',
        };
    }

    // The height, and why it is two tables rather than one class.
    //
    // A clamped label is exactly one line tall, so a fixed height is the right
    // answer and it keeps a row of buttons aligned to the same baseline. A label
    // that may wrap is not: in a fixed-height box its extra lines would spill
    // above and below the button's edges. Letting the label wrap and then
    // clamping the box it wraps inside is half the prop, so the wrapping variant
    // turns the same token into a floor and adds the vertical padding a second
    // row needs.
    //
    // Neither spelling may be assembled at runtime. Tailwind scans source text
    // for class names, so `str_replace('h-[', 'min-h-[', $sizeClasses)` yields a
    // class nothing ever generates — the utility is absent from the stylesheet and
    // the button silently keeps its fixed height. Both tables are written out.
    //
    // `$size` is already validated by the match above, so `default` here only has
    // to be a sane value rather than a second error path.
    /*
     * A third table, and it is a square: the width is the same token as the height, so the
     * button is as wide as it is tall at every size instead of as wide as its padding.
     *
     * It ignores `wrapLabel`, and that is not an oversight. There is no visible label to
     * wrap — the label is in the accessibility tree and nowhere else — so the wrapping variant's
     * `min-h` plus vertical padding would describe a second line that cannot exist, and it would
     * make the box taller than it is wide.
     *
     * Every size clears the 24x24 CSS-pixel floor of WCAG 2.5.8 without a carve-out: the
     * smallest is `xs` at 0.875 x 2rem = 28px, and it is the one worth checking because it is
     * the size a dense table row reaches for.
     */
    $iconOnlyHeightClasses = match ($size) {
        'xs' => 'h-[calc(var(--size-wk-sm)*0.875)] w-[calc(var(--size-wk-sm)*0.875)]',
        'sm' => 'h-[var(--size-wk-sm)] w-[var(--size-wk-sm)]',
        'md-compact' => 'h-[var(--size-wk-md-compact)] w-[var(--size-wk-md-compact)]',
        'lg' => 'h-[var(--size-wk-lg)] w-[var(--size-wk-lg)]',
        'xl' => 'h-[calc(var(--size-wk-lg)*1.1)] w-[calc(var(--size-wk-lg)*1.1)]',
        default => 'h-[var(--size-wk-md)] w-[var(--size-wk-md)]',
    };

    /*
     * The responsive half. Below the named width the button becomes the same square the static
     * `iconOnly` path produces; at and above it, it is an ordinary labeled button.
     *
     * The square travels as a custom property rather than as a class, and that is not a
     * stylistic preference. Tailwind reads a literal class name, so an assembled one yields a
     * utility nothing generates — the rule the two tables above already state twice. Spelling
     * the width out per breakpoint and per size would multiply the breakpoints by the sizes in
     * literals for one prop. The prefix is the only part that has to be literal; the token
     * behind it is a value, so it travels inline and one class per breakpoint covers every size.
     *
     * No responsive padding reset sits beside the width. The static `iconOnly` path replaces
     * its padding table, but here `border-box` plus an explicit width fixes the outer box at the
     * square whatever the padding is, and the row's centering keeps the glyph in the middle of
     * it; the padding only shrinks a content box that nothing measures.
     *
     * And the utility is deliberately not spelled out anywhere above. Tailwind scans source
     * text, so a comment naming it would generate it, and the compiled stylesheet would carry a
     * rule no element uses. The reading bar's own anchor comment states the same rule about
     * itself.
     */
    $iconOnlySquareToken = match ($size) {
        'xs' => 'calc(var(--size-wk-sm)*0.875)',
        'sm' => 'var(--size-wk-sm)',
        'md-compact' => 'var(--size-wk-md-compact)',
        'lg' => 'var(--size-wk-lg)',
        'xl' => 'calc(var(--size-wk-lg)*1.1)',
        default => 'var(--size-wk-md)',
    };

    // `xs` is not a Tailwind breakpoint, so it is written as the width it stands for: 22.5rem, the
    // 360px of the smallest phones in common use. `sm` hides the label on every phone, including
    // the 390px ones where a short bar still fits; this is the step below it, for a bar that fits
    // a 393px phone and would scroll a 320px one sideways.
    $iconOnlyBelowClasses = match ($iconOnlyBelow) {
        'xs' => 'max-[22.5rem]:w-[var(--wk-button-square)]',
        'sm' => 'max-sm:w-[var(--wk-button-square)]',
        'md' => 'max-md:w-[var(--wk-button-square)]',
        'lg' => 'max-lg:w-[var(--wk-button-square)]',
        'xl' => 'max-xl:w-[var(--wk-button-square)]',
        '2xl' => 'max-2xl:w-[var(--wk-button-square)]',
        default => '',
    };

    /*
     * `sr-only` rather than `hidden`, at both ends, and that is the accessibility half of
     * this prop. The label stays in the accessibility tree on every width: the name a screen
     * reader announces and the phrase voice control matches on do not depend on how wide the
     * window happens to be. `hidden` would make the button's name change when the reader
     * rotates their phone.
     *
     * It leaves flex flow because `sr-only` positions absolutely, so the row's gap does not
     * reserve space for a label nobody can see.
     */
    /*
     * On a touch screen the square stays a square, and the finger gets its 44px as a patch.
     *
     * The stylesheet gives every `.wk-button` a 44px minimum height under `pointer: coarse`, and
     * that floor alone would turn a 32px icon-only square into a 32 x 44 pill whose hit area is
     * still 32px wide. An icon control is what `wk-touch-target` exists for: a centered 44x44
     * patch that paints nothing, so the finger gets the full target and the drawn square keeps
     * its size.
     *
     * The floor reads `--wk-touch-min` before its own 44px, and the button sets it to zero where
     * it is the square: always for `iconOnly`, below the breakpoint for `iconOnlyBelow`, through
     * the same `max-*` prefix as the square's width, so the two cannot disagree about where the
     * breakpoint is. A custom property rather than a height utility, because the floor is an
     * unlayered rule and no utility outranks it, while a property it merely reads is set here
     * and nowhere else. Welded into a button group the stylesheet takes both back: the buttons
     * touch there, and each patch would reach into its neighbor.
     *
     * `touchFloor` gives the other answer, for a square in a row of labeled buttons, which
     * stand at 44px on a touch screen: the button takes the floor as its size, 44 by 44 for the
     * square, and draws no patch. It does so through `wk-touch-row`, the marker the kit's own
     * small controls carry where they stand beside other controls. A labeled button stands at
     * the height floor already, and the marker adds a width floor only a very short label is
     * narrower than.
     */
    $touchClasses = match (true) {
        $touchFloor => 'wk-touch-row',
        $iconOnly => 'wk-touch-target [--wk-touch-min:0px]',
        default => match ($iconOnlyBelow) {
            'xs' => 'wk-touch-target max-[22.5rem]:[--wk-touch-min:0px]',
            'sm' => 'wk-touch-target max-sm:[--wk-touch-min:0px]',
            'md' => 'wk-touch-target max-md:[--wk-touch-min:0px]',
            'lg' => 'wk-touch-target max-lg:[--wk-touch-min:0px]',
            'xl' => 'wk-touch-target max-xl:[--wk-touch-min:0px]',
            '2xl' => 'wk-touch-target max-2xl:[--wk-touch-min:0px]',
            default => '',
        },
    };

    $iconOnlyBelowLabelClass = match ($iconOnlyBelow) {
        'xs' => 'max-[22.5rem]:sr-only',
        'sm' => 'max-sm:sr-only',
        'md' => 'max-md:sr-only',
        'lg' => 'max-lg:sr-only',
        'xl' => 'max-xl:sr-only',
        '2xl' => 'max-2xl:sr-only',
        default => '',
    };

    /*
     * The square keeps its width in a flex row that is short of space. A flex item shrinks down to
     * its min-content width, and the square of `iconOnly` gives its padding away, so that is the
     * glyph and the border: a crowded row would turn it into a narrow upright bar and narrow what
     * a finger can hit with it. `iconOnlyBelow` keeps its padding inside its fixed width, which holds
     * its min-content at the square, so it does not shrink in the first place. A `shrink` utility
     * of the caller's replaces this, as it does on `icon`.
     */
    $iconOnlyShrinkClasses = $iconOnly && ! \Pushery\WireKit\Support\UtilityClasses::has(\Illuminate\Support\Arr::toCssClasses($attributes->get('class', '')), '/^shrink(?:-|$)/')
        ? 'shrink-0'
        : '';

    $heightClasses = $iconOnly
        ? $iconOnlyHeightClasses
        : ($wrapLabel
        ? match ($size) {
            'xs' => 'min-h-[calc(var(--size-wk-sm)*0.875)] py-[var(--padding-wk-y-xs)]',
            'sm' => 'min-h-[var(--size-wk-sm)] py-[var(--padding-wk-y-xs)]',
            'md-compact' => 'min-h-[var(--size-wk-md-compact)] py-[var(--padding-wk-y-sm)]',
            'lg' => 'min-h-[var(--size-wk-lg)] py-[var(--padding-wk-y-md)]',
            'xl' => 'min-h-[calc(var(--size-wk-lg)*1.1)] py-[var(--padding-wk-y-md)]',
            default => 'min-h-[var(--size-wk-md)] py-[var(--padding-wk-y-sm)]',
        }
        // A height that is the size's token, or the line of the label with the padding the size
        // takes when its label wraps, where that is more. At the default type it is the token; with a
        // larger type, from the font scale or a browser's text zoom, the button grows with its label
        // instead of letting it run out. A height rather than a minimum height, so a button in a row
        // that stretches its items keeps its size there.
        : match ($size) {
            'xs' => 'h-[max(calc(var(--size-wk-sm)*0.875),calc(1lh+2*var(--padding-wk-y-xs)))]',
            'sm' => 'h-[max(var(--size-wk-sm),calc(1lh+2*var(--padding-wk-y-xs)))]',
            'md-compact' => 'h-[max(var(--size-wk-md-compact),calc(1lh+2*var(--padding-wk-y-sm)))]',
            'lg' => 'h-[max(var(--size-wk-lg),calc(1lh+2*var(--padding-wk-y-md)))]',
            'xl' => 'h-[max(calc(var(--size-wk-lg)*1.1),calc(1lh+2*var(--padding-wk-y-md)))]',
            default => 'h-[max(var(--size-wk-md),calc(1lh+2*var(--padding-wk-y-sm)))]',
        });

    // A link surface flows like the text around it: no padding and no fixed height, which its
    // own classes say (`p-0 h-auto`). Beside the size's padding and height the stylesheet's order
    // would decide instead: the auto height wins by sorting after the fixed one, while the inline
    // padding sets the more specific property and would keep a padding on both sides of a link
    // meant to sit flush with its sentence.
    // So the size's padding and height are left out here, and its text size and radius stay.
    if ($surface === 'link') {
        $sizeClasses = \Pushery\WireKit\Support\UtilityClasses::without($sizeClasses, \Pushery\WireKit\Support\UtilityClasses::PADDING);
        $heightClasses = \Pushery\WireKit\Support\UtilityClasses::without($heightClasses, '/^(?:min-h|h|w|p[xytrblse]?)-/');
    }

    // Render as <a> when href is provided, otherwise <button>
    $tag = $href !== null ? 'a' : 'button';

    // Auto-inject rel="noopener noreferrer" + SR hint when target="_blank".
    // See dropdown/item.blade.php for rationale on except('rel') + explicit
    // rel render (avoids $attributes->merge treating rel as a default).
    $targetAttr = $attributes->get('target', '');
    $opensNewTab = $href !== null && str_contains($targetAttr, '_blank');
    $relAttr = $attributes->get('rel', '');
    $finalRel = $opensNewTab && ! str_contains($relAttr, 'noopener')
        ? trim($relAttr.' noopener noreferrer')
        : $relAttr;
    $computedRel = $opensNewTab ? $finalRel : ($relAttr ?: null);

    // When `loading=true` is set without any `wire:*` action attribute
    // (wire:click / wire:submit / wire:click.prevent / wire:keydown / etc.),
    // the developer wants the declarative loading state — the button stays
    // in its loading look until they manually flip it. `wire:loading` on the
    // spinner and `wire:loading.attr` on the button are both no-ops outside a
    // Livewire request — the spinner would never show and the button would
    // never disable. So the two are told apart:
    //   - $loading + wire:*  → wire:loading.attr (implicit while a Livewire
    //                          request is in flight)
    //   - $loading + no wire:*  → unconditional spinner + native disabled
    //                            (declarative — developer toggles `loading`)
    $hasWireAction = false;
    foreach ($attributes->getAttributes() as $key => $_) {
        if (is_string($key) && str_starts_with($key, 'wire:')) {
            $hasWireAction = true;
            break;
        }
    }
    // `loadingTarget` names a Livewire action, so it is the Livewire path whatever the tag
    // carries: a button whose click runs through Alpine and calls `$wire.save()`, or the submit
    // button of a `<form wire:submit>`, has no `wire:` attribute of its own. Read as declarative,
    // it rendered disabled from the first paint, and a form with it as its default button could
    // not be sent at all.
    $declarativeLoading = $loading && ! $hasWireAction && $loadingTarget === null;

    // `forceLoading=true` renders the
    // spinner unconditionally — useful for static button demos and for
    // non-Livewire contexts where the implicit wire:loading gate would
    // hide the spinner. Bypasses the wire:loading + declarative paths
    // by promoting the button straight to a hard-disabled spinner state.
    if ($forceLoading) {
        $declarativeLoading = true;
    }

    // A wait that runs past a second is announced, through one status region for the page: the
    // spinner says it to a sighted reader only, `disabled` takes the focus away and `aria-busy`
    // announces nothing. utils/busy-announcer.js watches the spinner. Not under `forceLoading`,
    // whose spinner shows a state rather than a wait.
    $announceBusy = $loading && ! $forceLoading;

    // `disableOnLoading` is read on the declarative path too (`loading` set with no `wire:*`
    // attribute on the tag), not only in the `wire:loading.attr` branch at the bottom of this
    // file. Otherwise a call site that opted out would still get the native `disabled`, lose
    // focus to `<body>` for the whole in-flight window, and get no `aria-busy` in its place:
    // the WCAG 2.4.3 failure the prop exists to avoid.
    //
    // Two boundaries below are deliberate rather than oversights:
    //
    //   `forceLoading` keeps disabling. Its own contract is a preview of the disabled
    //   busy state for static demos and non-Livewire contexts — "disables the button
    //   regardless" — so honoring the opt-out there would break a different promise.
    //
    //   The swap is scoped to `<button>`, exactly like `wire:loading.attr` below.
    //   `disabled` is inert on an anchor, so the link branch withholds the `href`
    //   instead; that is a different mechanism with a different trade, and the
    //   wire:loading path does not apply this prop to it either.
    $declarativeBusyOnly = $tag === 'button'
        && $declarativeLoading
        && ! $forceLoading
        && ! $disableOnLoading;

    // A caller may set `aria-busy` through the attribute bag by hand rather than using
    // `loading` at all. Emitting ours beside theirs would put the attribute on the
    // element twice.
    $emitAriaBusy = $declarativeBusyOnly && ! $attributes->has('aria-busy');

    $isDisabled = $disabled || ($declarativeLoading && ! $declarativeBusyOnly);

    // `disabled` is not a valid attribute on <a>, and `:disabled` never matches
    // one — so on the link branch the `disabled:` variants in $baseClasses select
    // nothing and the native attribute is inert. A `href` button rendered with
    // `disabled` would therefore stay fully styled, Tab-reachable and navigable,
    // and announce to a screen reader as an ordinary link.
    //
    // A link cannot be disabled natively, so the href is withheld instead: without
    // it the element is neither focusable nor navigable, and `role="link"` +
    // `aria-disabled="true"` keep it announced as the disabled link it is rather
    // than as anonymous text. The muted look is applied as plain utilities here
    // because the `disabled:` variants cannot reach it — the same shape
    // dropdown.item uses for the <a> branch of its own tag switch.
    // Built here rather than inline so the custom property is emitted only when something
    // reads it. A style merge on every button would put a declaration nothing uses on all
    // of them.
    $buttonBag = $attributes->except('rel');
    if ($iconOnlyBelow !== null) {
        $buttonBag = $buttonBag->merge(['style' => '--wk-button-square: '.$iconOnlySquareToken.';']);
    }

    $linkDisabled = $tag === 'a' && $isDisabled;
    $linkDisabledClasses = $linkDisabled
        ? 'opacity-[var(--opacity-wk-disabled)] pointer-events-none'
        : '';

    /*
     * The parts from the label on are written as echoes rather than blocks, so Livewire writes no
     * morph markers around them. A part that comes or goes there moves only the parts after it,
     * the right icon and the new-tab hint, which hold neither focus nor state. The spinner and the
     * left icon stand before the label and keep their blocks: a part that came in there without
     * markers would pair the label with the node before it, and the morph would build the label
     * anew, with whatever an element in it holds. Each class goes through CompactClasses, as a
     * class attribute in the markup does.
     */
    $labelPart = $iconOnly
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e($slot).'</span>')
        : ($iconOnlyBelow !== null
            ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map($iconOnlyBelowLabelClass)).'">'.e($slot).'</span>')
            : $slot);
    $iconRightPart = \Pushery\WireKit\Support\SlotContent::given($iconRight ?? null)
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('shrink-0')).'">'.e($iconRight).'</span>')
        : '';
    $newTabHint = $opensNewTab
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'"> '.e(__('wirekit::(opens in new tab)')).'</span>')
        : '';

    // Under compact classes the base block and the classes of the intent on its surface each go
    // under one short name, a bundle the compact sheet declares with exactly their rules, so a button
    // in every row of a long table writes a few classes instead of some thirty. A class of the
    // caller's and one Livewire sets while it loads keep their names, and a utility of a bundle that
    // has to keep its name beside one of them keeps the list as it is (CompactClasses::bundled()).
    // Without compact classes the list comes back as it is.
    $rootClasses = \Pushery\WireKit\Support\CompactClasses::bundled(
        implode(' ', array_filter(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses, $variantClasses, $sizeClasses, $heightClasses, $iconOnlyBelowClasses, $iconOnlyShrinkClasses, $touchClasses, $linkDisabledClasses]))),
        [
            ...(preg_split('/\s+/', trim(\Illuminate\Support\Arr::toCssClasses($attributes->get('class', ''))), -1, PREG_SPLIT_NO_EMPTY) ?: []),
            ...($loading && ! $declarativeLoading && $tag !== 'button' ? ['opacity-[var(--opacity-wk-disabled)]', 'pointer-events-none'] : []),
        ],
    );
@endphp

{{-- The root tag stands on one line: a directive that writes nothing leaves the space before it
     and no indentation, which a button in every row of a long table would carry each time.

     `disabled` is inert on an anchor, so the link branch gets the treatment this component uses
     for a disabled link instead. `wire:loading.attr` adds a `disabled` attribute, which a browser
     honors on a button and ignores on an <a>, where the link would stay navigable for the whole
     request, the one moment a second click does the most damage. Same classes as
     $linkDisabledClasses above, so the two disabled states look identical and
     `pointer-events-none` is what actually stops the click.

     `data-wk-icon-only` marks a button that shows no label at any width, so a container can tell
     it from a labeled one: an `item` keeps an icon button at the end of a narrow row and moves a
     labeled button under its text. `icon-only-below` writes no marker, because its label is
     shown above its width. --}}
<{{ $tag }} data-wk-prose-skip data-wk-sr-host @if($iconOnly) data-wk-icon-only @endif @if($href !== null && ! $linkDisabled) href="{{ $href }}" @endif @if($tag === 'button') type="{{ $type }}" @endif @if($linkDisabled) role="link" aria-disabled="true" @endif @disabled($tag === 'button' && $isDisabled) @if($emitAriaBusy) aria-busy="true" @endif @if($announceBusy) x-wk-announce-busy @unless($attributes->has('data-wk-busy-text')) data-wk-busy-text="{{ __('wirekit::Loading') }}" @endunless @endif @if($computedRel) rel="{{ $computedRel }}" @endif {{ $buttonBag->class($rootClasses) }} @if($loading && ! $declarativeLoading) @if($tag === 'button') wire:loading.attr="{{ $disableOnLoading ? 'disabled' : 'aria-busy' }}" @else wire:loading.class="opacity-[var(--opacity-wk-disabled)] pointer-events-none" @endif @if($loadingTarget) wire:target="{{ $loadingTarget }}" @endif @endif>{{--
    The parts of the button touch: no text of this template stands between them. A `<button>`
    keeps a run of white space as a flex item in Blink and WebKit, where another flex container
    drops it, and the gap then stands beside an empty item: after a label that ends in a visually
    hidden addition, or before the spinner. PHP drops the line break after a directive; an echo
    keeps its own, so every echo here is followed by the next directive or tag on its line. The
    space between the label and the new-tab hint stands inside the hint, which is absolutely
    positioned and takes no place in the row, so the name still reads as separate words.

    Loading spinner: the declarative path renders always, the wire:loading path only while a
    Livewire request is in flight. Drawn whole, or a pointer into the page's glyphs while
    `wirekit.icons.sprite` is on; the Livewire attributes stay on the instance.
--}}@if($declarativeLoading)
{{ \Pushery\WireKit\Support\KitIcons::svg('spinner', 'animate-spin -ms-1 h-4 w-4', 'data-wk-busy-spinner aria-hidden="true"') }}@elseif($loading)
{{ \Pushery\WireKit\Support\KitIcons::svg('spinner', 'animate-spin -ms-1 h-4 w-4', 'wire:loading'.($loadingTarget ? ' wire:target="'.e($loadingTarget).'"' : '').' data-wk-busy-spinner aria-hidden="true"') }}@endif
{{-- Icon slots: use <x-slot:iconLeft> / <x-slot:iconRight> for HTML icons (SVG etc.) --}}@if(\Pushery\WireKit\Support\SlotContent::given($iconLeft ?? null))
<span class="shrink-0">{{ $iconLeft }}</span>@endif
{{-- Hidden, never dropped. An icon-only button whose label was simply not rendered is a
     control a screen reader announces as "button" and nothing else — and it looks finished,
     because the glyph says everything a sighted reader needs. Kept visually hidden, the same
     translated string is still the accessible name (WCAG 4.1.2) and still the phrase voice
     control matches on. The label, the right icon and the new-tab hint are echoes, built in the
     php block above. --}}{{ $labelPart }}{{ $iconRightPart }}{{ $newTabHint }}</{{ $tag }}>