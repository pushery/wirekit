{{-- optimistic-ui: n/a — client-only
     Its state is copy state and line highlighting. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'language' => null,
    'filename' => null,
    'copy' => false,
    // The name of the scroll region, and the switch that makes it a landmark at all.
    //
    // `role="region"` plus a name is a landmark, and twenty landmarks called "PHP code" are
    // twenty indistinguishable entries in a screen reader's rotor — axe reports it as
    // `landmark-unique`. An audit log rendering one diff per table row is the plain case: the
    // language is identical on every row and so cannot tell them apart.
    //
    // A language-derived name filling this in would make the duplicate-landmark case the
    // default one and naming the escape. So it is the other way round: with no label the
    // block is `tabindex="0"` and nothing else — still keyboard-reachable (WCAG 2.1.1),
    // deliberately not a destination.
    //
    // Name it after the row, not after the language: "Change 4471" locates the block; "PHP
    // code" only says what everything on the page already is.
    'label' => null,
    // Break long lines instead of scrolling them. Nothing overflows then, so the block is no
    // longer a tab stop of its own: a stop that scrolls nothing is one more press for every
    // keyboard reader on the way through a page of examples.
    'wrap' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('code-block', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $copy = BooleanProp::from($copy, false, 'code-block', 'copy');
    $wrap = BooleanProp::from($wrap, false, 'code-block', 'wrap');

    $wrapperClasses = WireKit::resolveClasses('code-block', 'base', implode(' ', [
        'relative',
        'rounded-[var(--radius-wk-md)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
        'bg-[var(--color-wk-bg-muted)]',
        'overflow-hidden',
    ]), $scope);

    // The wrapper supplies bg / border / radius. The inner <pre> + <code>
    // explicitly null those properties to neutralize generic prose
    // stylesheets that target raw markdown code blocks (e.g. a host
    // prose.css that adds a white background, a radius and padding to every <pre>) —
    // without this defense the developer sees a white box nested inside
    // our muted container.
    $preClasses = implode(' ', [
        'm-0 p-0',
        'bg-transparent border-0 rounded-none',
    ]);

    // What the two branches below share. Each puts its own layout in front, and only the one that
    // scrolls names `overflow-x-auto`: a block that wraps scrolls nowhere and is no tab stop.
    $codeSharedClasses = implode(' ', [
        // A tab stop must show that it has focus. The ring is drawn inside the box: the region
        // fills the wrapper edge to edge, and the wrapper clips to its border, so a ring drawn
        // outside would be cut on every side the two share.
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)]',
        'p-[var(--space-wk-md,1rem)]',
        'bg-transparent border-0 rounded-none',
        'font-[family-name:var(--font-wk-mono,ui-monospace,monospace)]',
        'text-[length:var(--text-wk-sm)]',
        'leading-relaxed',
        'text-[color:var(--color-wk-text)]',
    ]);

    // Without a file name the copy button stands in the top corner of the code, on the code's own
    // background, instead of in a row of its own over it: a row that holds nothing but the button is
    // a second header above the code. The button stands on the code's background, so a line that
    // scrolls passes under it rather than through it, and the code keeps the button's width free at
    // its end, so a line that wraps ends before it.
    //
    // The background the button stands on runs the whole height of the block, along its end edge,
    // and fades in toward the code. A line that scrolls fades out before the button instead of
    // ending at a hard edge with its descenders below it, and the scroll shadow at the end edge
    // stands under that strip, where a part of it below a button-high patch would read as a stray
    // gray mark. The fade and the button fit inside the space the code keeps free at its end, so the
    // last characters of a line scrolled to its end stay clear of both.
    $copyInCorner = $copy && ! $filename;
    $codeCornerClasses = $copyInCorner ? ' pe-[calc(var(--padding-wk-x-md)_+_var(--size-wk-touch-target,2.75rem))]' : '';

    $codeWrapClasses = 'block whitespace-pre-wrap [overflow-wrap:anywhere] '.$codeSharedClasses.$codeCornerClasses;

    $codeScrollClasses = 'wk-scrollbar relative block overflow-x-auto '.$codeSharedClasses.$codeCornerClasses;
@endphp

@php
    // A caller's `aria-labelledby` or `aria-label` names the element a reader meets, below; on this
    // wrapper, which has no role, ARIA prohibits a name (Support\CallerName).
    [$callerLabelledBy, $callerLabel, $attributes] = \Pushery\WireKit\Support\CallerName::split($attributes);
@endphp
<div {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses])) }} data-wk-code-block>
    @if($filename || $copy)
        {{-- x-data lifted to toolbar so the live-region span can read state (WCAG 2.2 SC 4.1.3).
             srMessage is the SR-only announcement; copied drives the icon swap.
             Symmetric success/failure announcements: success path sets both; error path sets only srMessage. --}}
        <div
            @class([
                'flex items-center justify-between gap-[var(--gap-wk-sm)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)] px-[var(--space-wk-md,1rem)] py-[var(--space-wk-xs,0.25rem)]' => ! $copyInCorner,
                // Along the code's end edge, the whole height of the block, above its scroll shadows,
                // on the code's background with a fade in front of it; the button stands at the top.
                'absolute top-0 end-0 z-[1] bottom-0 flex items-start p-[var(--padding-wk-y-xs)] bg-[var(--color-wk-bg-muted)] before:pointer-events-none before:absolute before:inset-y-0 before:end-full before:w-[var(--space-wk-md,1rem)] before:bg-linear-to-r before:from-transparent before:to-[var(--color-wk-bg-muted)] rtl:before:bg-linear-to-l' => $copyInCorner,
            ])
            @if($copyInCorner) data-wk-code-copy-corner @endif
            {{-- The copy lives in resources/js/components/code-block.js: a promise
                 chain with two arrow-function callbacks, which Alpine's CSP build
                 parses none of. Unlike clipboard-button this one waits for the
                 promise, because the outcome is announced in a live region and
                 announcing a success that did not happen is worse than a moment's
                 delay. --}}
            @if($copy) x-data="wirekitCodeBlock({ copiedMessage: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Code copied to clipboard')) }}, failedMessage: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copy failed')) }} })" @endif
        >
            @if($filename)
                {{-- Filename header truncates from the start (leading ellipsis) on narrow
                     viewports so the actual file name stays visible while the parent path
                     collapses — `app/Providers/AppServiceProvider.php` becomes
                     `…rs/AppServiceProvider.php` instead of `app/Providers/Ap…`. The CSS
                     trick is `direction: rtl` on the outer span (clips at the left) with
                     `unicode-bidi: plaintext` on the inner span so the path itself still
                     renders LTR. `min-w-0` is the standard flex-overflow unlock so the
                     span actually shrinks instead of pushing the copy button off-screen.
                     `title` surfaces the full path on hover (desktop) and on long-press
                     (iOS Safari); the unclipped text remains in the DOM so screen readers
                     always announce the full name. --}}
                <span
                    class="min-w-0 flex-1 overflow-hidden whitespace-nowrap text-[length:var(--text-wk-xs,0.75rem)] text-[color:var(--color-wk-text-muted)] font-[family-name:var(--font-wk-mono,ui-monospace,monospace)]"
                    style="direction: rtl; text-overflow: ellipsis;"
                    data-wk-code-filename
                    title="{{ \Pushery\WireKit\Support\SlotContent::textOf($filename) }}"
                ><span style="unicode-bidi: plaintext;">{{ $filename }}</span></span>
            @elseif(! $copyInCorner)
                <span class="flex-1"></span>
            @endif

            @wirekitLast($copy)
                <button
                    type="button"
                    x-on:click="copy()"
                    class="wk-touch-target shrink-0 cursor-pointer text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] transition-colors p-[var(--space-wk-xs)] rounded-[var(--radius-wk-sm)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                    aria-label="{{ __('wirekit::Copy to clipboard') }}"
                    :aria-label="copied ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copied to clipboard')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copy to clipboard')) }}"
                >
                    {{-- The resting icon is in the markup from the first paint, so the button has its size before
                         Alpine starts and the header does not jump when it does. The check stays in its template,
                         which renders nothing until Alpine starts. --}}
                    <svg x-show="!copied" class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9.75a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" />
                    </svg>
                    <template x-if="copied">
                        <svg class="h-4 w-4 text-[color:var(--color-wk-success-text)]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                    </template>
                </button>
                {{-- Live region must be in DOM at first paint; x-text toggles content so SR announces on copy success / failure.
                     Polite (not assertive) so the announcement does not interrupt other speech. --}}
                <span class="sr-only" role="status" aria-live="polite" x-text="srMessage"></span>
            @endwirekitLast
        </div>
    @endif

    {{-- The <code> is the scroller: the wrapper above is overflow-hidden, and a line
         longer than the container scrolls here. Without this wiring that scroll happens
         by pointer only, so a keyboard-only or switch user cannot reach the hidden text
         at all (WCAG 2.1.1, Level A). The annotation is the generic-scroll-region shape
         this library prescribes for itself, the same one scroll-area uses.

         The two halves are split, and the split is the point. `tabindex` is what WCAG 2.1.1
         and axe's `scrollable-region-focusable` ask for, and it is unconditional. The role is
         what makes the element a landmark, and a landmark is only worth having when its name
         tells it apart from its neighbors. A language-derived name cannot: in a table with a
         diff per row every row's language is the same, so such a name would make the regions
         identical — twenty rotor entries called "PHP code", which axe reports as
         `landmark-unique`.

         So a block the caller has not named renders `tabindex="0"` and no role. Nothing is lost
         that a reader could use: an unnamed landmark in a list of twenty was never a way to
         find anything.

         `filled()` rather than `??`, and the difference is the whole point of the attribute.
         `??` only steps in for null, so `label=""` would reach the element as `aria-label=""` —
         and a `role="region"` with an empty name is not exposed as a landmark at all, leaving a
         focusable region a screen-reader user cannot identify or jump to. Not a hypothetical
         spelling: the documented use is an interpolated caller value
         (`:label="__('Change :id', ['id' => $change->id])"`), and the same shape over a record
         with no title produces exactly it. A blank name is no name.

         `wrap` breaks the lines, so nothing scrolls and the stop has nothing to reach: the
         block then takes no tabindex. A name still makes it a landmark. `data-wk-wrap` is the
         hook the stylesheet indents a wrapped line's continuation by, where the browser can. In
         that mode a run of hyphens inside a token stands with the character after it
         (Support\CodeWrapJoins), so an operator such as `->` never ends one line and starts the
         next; the text a copy reads stays the same.

         Code runs from the left whatever the page does: on a page that reads from the right an
         inherited direction sets each line against the right edge, and the bidi algorithm carries
         the punctuation that closes a line to its other end. The header above follows the page.

         A line that scrolls shows a shadow at each edge it continues past, the shadows of a table
         that scrolls sideways (wirekitStickyPanelShadows): on a phone there is no scrollbar until
         the reader is already dragging, and a line cut off at the edge reads as the whole line.
         They are read from the scroll position, not from sentinels in the code: a highlighter
         that runs in the browser writes the code anew from its text and would take a sentinel
         with it, and highlight.js warns about a block that holds an element. The frame reads left
         to right as the code does, also in a page that reads from the right, so the shadows stand
         on the sides the line continues toward.

         A block that wraps has nothing out of view, draws neither shadow and renders no frame: its
         `<pre>` is a child of the block itself, and a rule that reaches it with `>` from the block
         still does. In a block that scrolls the `<pre>` stands in the frame, so a rule of the page
         reaches it with the descendant combinator, `[data-wk-code-block] pre`. --}}
    @wirekitLast($wrap)
        <pre data-wk-prose-skip dir="ltr" @class([$preClasses])><code data-wk-prose-skip
            @class([$codeWrapClasses])
            data-wk-wrap
            @if($callerLabelledBy !== null || $callerLabel !== null || filled($label)) role="region" {{ \Pushery\WireKit\Support\CallerName::attribute($callerLabelledBy, $callerLabel, $label) }} @endif
            @if($language) data-language="{{ $language }}" @endif
        >{{ new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\CodeWrapJoins::html((string) $slot)) }}</code></pre>
    @else
        <div class="relative" dir="ltr" x-data="wirekitStickyPanelShadows({ inline: 'position' })">
            <pre data-wk-prose-skip dir="ltr" @class([$preClasses])><code data-wk-prose-skip
                @class([$codeScrollClasses])
                tabindex="0" x-ref="scroller"
                @if($callerLabelledBy !== null || $callerLabel !== null || filled($label)) role="region" {{ \Pushery\WireKit\Support\CallerName::attribute($callerLabelledBy, $callerLabel, $label) }} @endif
                @if($language) data-language="{{ $language }}" @endif
            >{{ $slot }}</code></pre>
            {{-- aria-hidden: a shadow is a cue for the eye. A screen reader learns of the scroll region
                 from its tab stop, and from its role and name where the block has a name. --}}
            <div aria-hidden="true" x-cloak x-show="startShadow" x-transition.opacity class="wk-scroll-shadow-start"></div>
            <div aria-hidden="true" x-cloak x-show="endShadow" x-transition.opacity class="wk-scroll-shadow-end"></div>
        </div>
    @endwirekitLast
</div>
