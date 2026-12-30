{{-- optimistic-ui: n/a — passthrough
     Same as alert. --}}
@props([
    // Where the bar lives. Sticky is opt-in — a bar that follows the reader is
    // a stronger claim on the viewport than most announcements deserve.
    'position' => 'top',
    'sticky' => false,
    // A strip above the page: pinned to the top of the viewport, one line tall, never
    // dismissible — for the line that says "this is staging", which has to be visible on every
    // screen and must not change the application underneath it.
    //
    // It sets `--wk-strip-inset` on :root, and every surface that pins itself to the top of the
    // viewport or takes the viewport's height folds that in — `app-shell viewport` gives the
    // strip its height back, sticky page bars stick below it. So the application moves down by
    // exactly the strip and changes nothing else, whichever shell it uses.
    //
    // One line on purpose, and it is what makes "changes nothing" true from the first frame.
    // A strip whose height a script had to measure would let the page jump once it ran. A fixed
    // height lets the stylesheet know it before anything paints. Text that does not fit is cut
    // on screen and stays whole in the accessible name; an announcement that needs several
    // lines belongs in an ordinary banner, which flows with the page.
    'strip' => false,
    // Semantic tint. `promo` is the marketing default (accent), the state
    // intents carry the usual meaning, and `neutral` paints the raised surface and the text of the
    // part it stands in, as a navbar and a footer do.
    'intent' => 'promo',
    // How strongly the intent is applied: `soft` tints the bar (what it has always done),
    // `solid` fills it with the intent's color and its own contrast-paired text. The same two
    // treatments `badge` has, with the same names — a strip saying "staging" wants `solid`.
    'surface' => 'soft',
    // A hue instead of an intent, 0-360: `250` is blue, `300` violet. For the environment line,
    // where the color identifies the instance rather than a state — `warning` on staging would
    // read as a warning about something that is not one. Independent of the theme's accent,
    // which is monochrome by default, so `intent="info"` is not blue out of the box.
    //
    // Lightness and chroma come from `--wk-banner-hue-l` / `--wk-banner-hue-c`, chosen to
    // keep AA against the text at every hue. The hue itself can also come from the stylesheet
    // — `.env-staging { --wk-banner-hue: 300 }` — which survives a Content-Security-Policy that
    // strips inline styles; without either, it follows `--theme-hue` where a preset sets one.
    'hue' => null,
    // A stable key makes the dismissal stick across page loads. Without one the
    // bar is not dismissible unless `persist` is explicitly turned off (below) —
    // a close button that silently forgets is worse than no close button, so
    // forgetfulness has to be a deliberate choice, never an accident.
    'dismissKey' => null,
    // Whether a dismissal is remembered across page loads (localStorage). On by
    // default. Turn it off for a session-scoped notice that should reappear next
    // visit — and it is what makes a live demo resettable, since a re-mount then
    // brings the bar back instead of reading a stored "dismissed" flag.
    'persist' => true,
    // Whether a close button exists at all, stated rather than derived. Left null, it is derived
    // as it always was — and that derivation has a trap: `persist="false"` without a key makes a
    // bar dismissible (session-only), so a developer turning persistence off to be safe gets a
    // close button they never asked for. `false` means never, whatever the other two props say.
    // A strip is never dismissible regardless.
    'dismissible' => null,
    // Accessible name for the region — and the landmark waits for it.
    //
    // No default name, because one would make every banner the same landmark. `position`
    // validates against top and bottom, so a page with a promo bar above and a notice below
    // is a first-class composition, and a shared default would give it two `role="region"`
    // landmarks both called "Announcement" that somebody paging through landmarks cannot tell
    // apart. A component may not invent the name that turns itself into a landmark, so the
    // role is gated on `filled()`, as in its siblings.
    //
    // Null, so the role is gated on the caller having supplied a name rather than on this file
    // being able to invent one. The dismiss button still gets a composed name below, because a
    // control needs one whether or not the banner is a landmark.
    'label' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('announcement-banner', $attributes->getAttributes());
    // A caller's `aria-labelledby` or `aria-label` names the element a reader meets, below; on this
    // wrapper, which has no role, ARIA prohibits a name (Support\CallerName).
    [$callerLabelledBy, $callerLabel, $attributes] = \Pushery\WireKit\Support\CallerName::split($attributes);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $sticky = BooleanProp::from($sticky, false, 'announcement-banner', 'sticky');
    $persist = BooleanProp::from($persist, true, 'announcement-banner', 'persist');
    $strip = BooleanProp::from($strip, false, 'announcement-banner', 'strip');

    // Null keeps the derivation below; anything else is a statement and is normalized like the
    // other booleans, so `dismissible="false"` means false rather than the truthy string.
    $dismissibleStated = $dismissible === null ? null : BooleanProp::from($dismissible, true, 'announcement-banner', 'dismissible');

    $surfaceValue = in_array($surface, ['soft', 'solid'], true)
        ? $surface
        : WireKit::validateProp('announcement-banner', 'surface', (string) $surface, ['soft', 'solid']);

    // A number of degrees and nothing else, because it is interpolated into a style attribute.
    // Stated positively rather than by stripping, the same way `grid` guards `min`.
    // `theme` switches the hue tone on without writing a value, so the hue comes from the
    // stylesheet (`--wk-banner-hue`) or the theme (`--theme-hue`) — the form that survives a
    // policy stripping inline styles, and the one a design system sets once for all banners.
    $hueMode = false;
    $hueValue = null;

    if ($hue !== null && $hue !== '') {
        if ($hue === 'theme') {
            $hueMode = true;
        } elseif (is_numeric($hue) && (float) $hue >= 0 && (float) $hue <= 360) {
            $hueMode = true;
            $hueValue = rtrim(rtrim(number_format((float) $hue, 2, '.', ''), '0'), '.');
        } else {
            WireKit::validateProp('announcement-banner', 'hue', \Pushery\WireKit\Support\NumericProp::text($hue), ['a number of degrees from 0 to 360 such as 250, or theme']);
        }
    }

    $positionValue = in_array($position, ['top', 'bottom'], true)
        ? $position
        : WireKit::validateProp('announcement-banner', 'position', $position, ['top', 'bottom']);

    $intentValue = in_array($intent, ['promo', 'info', 'success', 'warning', 'danger', 'neutral'], true)
        ? $intent
        : WireKit::validateProp('announcement-banner', 'intent', $intent, ['promo', 'info', 'success', 'warning', 'danger', 'neutral']);

    $hasKey = $dismissKey !== null && $dismissKey !== '';
    $persistValue = filter_var($persist, FILTER_VALIDATE_BOOLEAN);

    // The bar is dismissible when it can be dismissed: either it has a key (and
    // remembers) or persistence was deliberately turned off (session-only). It
    // only persists when there is a key and persist is on.
    //
    // A strip is never dismissible. A stated `dismissible` beats the derivation. Only when
    // neither applies is it derived, exactly as it always was.
    //
    // A boolean expression rather than a `match (true)`: this is a precedence between three
    // booleans, not a switch over an enum, and a match whose last arm returns a value reads as an
    // enum default that hands back the caller's raw value.
    $isDismissible = ! $strip && ($dismissibleStated ?? ($hasKey || ! $persistValue));
    $persistsDismissal = $isDismissible && $hasKey && $persistValue;

    // A strip lives at the top and follows the reader; those are what it is, not options on it.
    $isSticky = $strip || filter_var($sticky, FILTER_VALIDATE_BOOLEAN);

    if ($strip) {
        $positionValue = 'top';
    }

    // Full literal class strings via match so the drift auditor can harvest them.
    //
    // A hue beats an intent, because it is the more specific statement. The formula sits on the
    // element rather than in a :root token, and that is load-bearing: a custom property is
    // computed where it is declared, so a token holding `oklch(… var(--wk-banner-hue))` would be
    // resolved on :root, where no hue exists, and inherit as invalid. Only the constants are
    // tokens. The fallback chain ends at 264 (indigo) so a strip never paints transparent.
    // A filled surface sets the focus ring to its own foreground for everything on it, the way
    // `.wk-rail` does for its column: the page ring is the color the accent fill has in the default
    // preset, so a control on that fill would draw its ring in the fill's own color. The offset is
    // transparent there, so a ring that stands off its control shows the fill between them rather
    // than a band of the page's offset color.
    //
    // The same holds for the words on it. `heading`, `link`, `prose` and `text` write in the page's
    // text and link colors, which stand on the page and not on this fill: in the default preset a
    // link's color is the accent fill's own. `--wk-fill-ink` is what they read first, and `currentColor`
    // gives them the foreground of the nearest element that sets one. `--wk-fill-surface` takes the
    // page's muted background off the code in a prose, which would carry the fill's foreground onto
    // a light patch. A badge reads neither and keeps the colors of its own surface. A filled
    // primary or info button would be filled with this bar's color, or one too close to it, so the
    // bar names its foreground in `--wk-fill-control` and its own color in `--wk-fill-control-ink`,
    // and the button turns around on it, its fill in the one and its label in the other (see
    // VariantResolver::filled()). A card takes all of them back for what it holds.
    $intentClasses = match (true) {
        $hueMode && $surfaceValue === 'solid' => 'bg-[oklch(var(--wk-banner-hue-l)_var(--wk-banner-hue-c)_var(--wk-banner-hue,var(--theme-hue,264)))] text-[color:var(--color-wk-banner-hue-fg)] [--color-wk-ring:var(--color-wk-banner-hue-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-banner-hue-fg)] [--wk-fill-control-ink:oklch(var(--wk-banner-hue-l)_var(--wk-banner-hue-c)_var(--wk-banner-hue,var(--theme-hue,264)))]',
        $hueMode => 'bg-[color-mix(in_srgb,oklch(var(--wk-banner-hue-l)_var(--wk-banner-hue-c)_var(--wk-banner-hue,var(--theme-hue,264)))_12%,var(--color-wk-bg-elevated))] text-[color:var(--color-wk-text)]',
        // `neutral` has no color of its own to tint with or to fill with, so both surfaces paint the
        // raised surface and the text of the element the bar stands in.
        $intentValue === 'neutral' => 'bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)]',
        // `solid` is the badge's treatment, pair for pair: the intent's color as the fill and
        // its own contrast-paired foreground. `promo` was always a solid accent fill, so both
        // surfaces render it the same way and nothing about an existing promo bar changes.
        $surfaceValue === 'solid' => match ($intentValue) {
            'info' => 'bg-[var(--color-wk-info-tone)] text-[color:var(--color-wk-info-fg)] [--color-wk-ring:var(--color-wk-info-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-info-fg)] [--wk-fill-control-ink:var(--color-wk-info-tone)]',
            'success' => 'bg-[var(--color-wk-success)] text-[color:var(--color-wk-success-fg)] [--color-wk-ring:var(--color-wk-success-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-success-fg)] [--wk-fill-control-ink:var(--color-wk-success)]',
            'warning' => 'bg-[var(--color-wk-warning)] text-[color:var(--color-wk-warning-fg)] [--color-wk-ring:var(--color-wk-warning-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-warning-fg)] [--wk-fill-control-ink:var(--color-wk-warning)]',
            'danger' => 'bg-[var(--color-wk-danger)] text-[color:var(--color-wk-danger-fg)] [--color-wk-ring:var(--color-wk-danger-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-danger-fg)] [--wk-fill-control-ink:var(--color-wk-danger)]',
            default => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] [--color-wk-ring:var(--color-wk-accent-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-accent-fg)] [--wk-fill-control-ink:var(--color-wk-accent)]',
        },
        default => match ($intentValue) {
            'info' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_12%,var(--color-wk-bg-elevated))] text-[color:var(--color-wk-text)]',
            'success' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_12%,var(--color-wk-bg-elevated))] text-[color:var(--color-wk-text)]',
            'warning' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_12%,var(--color-wk-bg-elevated))] text-[color:var(--color-wk-text)]',
            'danger' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_12%,var(--color-wk-bg-elevated))] text-[color:var(--color-wk-text)]',
            default => 'bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)] [--color-wk-ring:var(--color-wk-accent-fg)] [--color-wk-ring-offset:transparent] [--wk-fill-ink:currentColor] [--wk-fill-surface:transparent] [--wk-fill-control:var(--color-wk-accent-fg)] [--wk-fill-control-ink:var(--color-wk-accent)]',
        },
    };

    $stickyClasses = match (true) {
        // The strip is browser chrome, so it takes chrome's stacking level: above sticky page
        // content, below every dialog. A strip that stayed clickable over a modal backdrop
        // would break the modality the backdrop exists to enforce.
        $strip => 'sticky top-0 z-[var(--z-wk-chrome)] h-[var(--wk-strip-height)] font-[number:var(--font-wk-heading-weight)]',
        $isSticky && $positionValue === 'bottom' => 'sticky bottom-0 z-30',
        // An ordinary sticky bar sits below a strip; only the strip itself owns the edge.
        $isSticky => 'sticky top-[var(--wk-strip-inset,0px)] z-30',
        default => '',
    };

    // `data-wk-fill` marks the bar as a filled surface wherever its classes hand the words their
    // foreground: inside it, a card or another surface of its own gives the page's focus ring
    // back to what it holds, and a surface around the bar leaves the bar's own ring alone.
    $handsItsForeground = str_contains($intentClasses, '[--wk-fill-ink:currentColor]');

    // Page-edge component: the inline padding is the content-edge spine
    // (--padding-wk-x-lg), so the banner's text edge lines up with every other
    // page-chrome component instead of floating on its own margin.
    $classes = WireKit::resolveClasses('announcement-banner', 'base', implode(' ', array_filter([
        // A typed token with no break point, an email address or a URL, breaks rather than running
        // out of the box. Inherited by everything inside; `break-word` leaves every min-content width
        // alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
        'wk-announcement-banner',
        'flex w-full items-center justify-center gap-[var(--gap-wk-sm)]',
        // A strip's height is a token and a vertical padding would only fight it, so a strip
        // gets none and its text is centered on the fixed line instead. Left out rather than
        // zeroed: a zero padding beside this one lost to it in the stylesheet's order.
        $strip ? 'px-[var(--padding-wk-x-lg)]' : 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-x-lg)]',
        'text-[length:var(--text-wk-sm)] font-[family-name:var(--font-wk-sans)]',
        $intentClasses,
        $stickyClasses,
    ])), $scope);
@endphp

{{-- Not role="alert": an announcement is ambient, and an alert interrupts a
     screen-reader user mid-sentence. A labeled region lets them find it when
     they want it and ignore it when they do not.

     No x-cloak: it would hide the bar from every reader until Alpine starts, and the page
     would move by the bar's height when it did. The bar stands from the first paint, and
     the seed inside a bar with `dismiss-key` hides it before then where the reader closed
     it (`partials.banner-dismissal-seed`). --}}
<div
    @if($isSticky && ! $strip) data-wk-scroll-inset="{{ $positionValue }}" @endif
    @if($isDismissible)
        x-data="wirekitDismissible({@if($persistsDismissal) persistKey: {{ \Pushery\WireKit\Support\AlpinePayload::string('wk-banner:'.$dismissKey) }} @endif })"
        x-show="shown"
        {{-- Opts the dismissed-then-empty preview into the docs preview frame's
             replay/reset affordance (same contract as alert / badge). Without it
             a dismissible demo stays gone with no way to bring it back. --}}
        data-replayable="true"
    @endif
    @if($callerLabelledBy !== null || $callerLabel !== null || filled($label)) @unless(\Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'role')) role="region" @endunless {{ \Pushery\WireKit\Support\CallerName::attribute($callerLabelledBy, $callerLabel, $label) }} @endif
    data-wk-announcement-banner
    @if($handsItsForeground) data-wk-fill @endif
    @if(str_contains($intentClasses, 'bg-[color-mix(')) data-wk-tint @endif
    @if($strip) data-wk-viewport-strip @endif
    data-position="{{ $positionValue }}"
    data-intent="{{ $intentValue }}"
    {{ $hueValue !== null ? $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes]))->merge(['style' => '--wk-banner-hue: '.$hueValue.';']) : $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    @if($persistsDismissal)
        @include('wirekit::components.partials.banner-dismissal-seed', ['seedKey' => 'wk-banner:'.$dismissKey])
    @endif
    {{-- In a strip the line is fixed, so text that does not fit is cut on screen — and only
         there: the characters stay in the DOM, so the accessible name is the whole sentence. --}}
    <span data-wk-announcement-content class="min-w-0 {{ $strip ? 'truncate' : '' }}">{{ $slot }}</span>

    @if(\Pushery\WireKit\Support\SlotContent::given($action ?? null))
        <span data-wk-announcement-action class="shrink-0">{{ $action }}</span>
    @endif

    @wirekitLast($isDismissible)
        {{-- A real button with a real name — never a bare glyph. The glyph is the banner's text
             color at full strength, so it keeps that text's contrast against the fill; under the
             pointer a tint of the same color stands behind it. --}}
        <button
            type="button"
            @click="dismiss()"
            data-wk-announcement-dismiss
            {{-- Composed from the caller's name where there is one, and from the generic word
                 where there is not: a control always needs a name, even when the banner
                 deliberately is not a landmark. --}}
            aria-label="{{ __('wirekit::Dismiss') }} {{ $callerLabel ?? (filled($label) ? \Pushery\WireKit\Support\SlotContent::textOf($label) : __('wirekit::Announcement')) }}"
            class="wk-touch-target ms-auto shrink-0 cursor-pointer rounded-[var(--radius-wk-sm)] p-[var(--padding-wk-x-xs)] transition-colors duration-[var(--transition-wk-duration)] hover:bg-[color-mix(in_srgb,currentColor_15%,transparent)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[color:var(--color-wk-ring)]"
        >
            <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    @endwirekitLast
</div>
