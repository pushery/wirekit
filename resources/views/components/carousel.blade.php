{{-- optimistic-ui: n/a — client-only
     Its state is the slide index. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'autoplay' => false,
    'interval' => 5000,
    'loop' => true,
    'orientation' => 'horizontal', // horizontal (default) | vertical
    // How many slides share the view. '1' is the classic one-up carousel; the
    // rest show neighbors, which is what a product row or a logo rail wants.
    // Only meaningful horizontally — a vertical carousel is one slide tall.
    'perView' => 1,
    // The `product-card`s on the slides share their lines: picture, text, `options`, price,
    // `priceNote` and `action` each as high as the highest on any slide, through CSS `subgrid`. Each
    // card has to be the only child of its slide; any other slide is laid out as without it.
    // A vertical carousel shows one slide at a time and ignores it, and a browser without `subgrid`
    // draws the carousel as without it.
    'alignCards' => false,
    // What this carousel is for. A carousel of testimonials is not an image
    // carousel, and the name is the first thing a screen reader reads.
    'label' => __('wirekit::Carousel'),
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('carousel', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:mouseenter', 'x-on:mouseleave', 'x-on:focusin', 'x-on:focusout']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $autoplay = BooleanProp::from($autoplay, false, 'carousel', 'autoplay');
    $loop = BooleanProp::from($loop, true, 'carousel', 'loop');

    $orientationValue = match ($orientation) {
        'horizontal', 'vertical' => $orientation,
        default => WireKit::validateProp('carousel', 'orientation', $orientation, ['horizontal', 'vertical']),
    };
    $isVertical = $orientationValue === 'vertical';

    $alignCards = BooleanProp::from($alignCards, false, 'carousel', 'alignCards');

    if ($alignCards && $isVertical && config('app.debug')) {
        logger()->debug('WireKit carousel: `alignCards` shares the lines of the cards on the slides of a horizontal carousel. A vertical one shows one slide at a time and ignores it.');
    }

    // Vertical stacks one slide per view by construction: the track is one
    // viewport tall, so there is no second slot to share.
    $perViewValue = $isVertical
        ? '1'
        : WireKit::validateProp('carousel', 'perView', \Pushery\WireKit\Support\NumericProp::text($perView), ['1', '2', '3', '4']);

    // How many slides share the view is the PARENT's business, but the width lands
    // on each slide. The bridge is the data attribute below plus a rule in
    // dist/wirekit.css — deliberately not @aware, which cannot see a parent's
    // @props default and would silently give every default carousel the wrong
    // basis. It also keeps the responsive ladder in CSS, where media queries live.

    $classes = WireKit::resolveClasses('carousel', 'base', implode(' ', array_filter([
        'relative',
        'rounded-[var(--radius-wk-lg)]',
        'font-[family-name:var(--font-wk-sans)]',
        // A vertical carousel needs a fixed height, and it lives on the root so an
        // inline `style="height: …"` override actually takes effect (inline beats
        // this class). The viewport then fills it with h-full, so overriding the
        // root's height resizes the viewport with it.
        $isVertical ? 'h-[20rem]' : '',
    ])), $scope);

    // The viewport is the scroller now. The browser owns snapping and momentum;
    // Alpine only watches where it landed.
    //
    // wk-carousel-viewport carries the scrollbar-hiding rules that have no Tailwind
    // utility — see dist/wirekit.css.
    $viewportClasses = implode(' ', [
        'wk-carousel-viewport',
        'relative flex',
        'overflow-hidden',
        'rounded-[var(--radius-wk-lg)]',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        $isVertical
            ? 'flex-col h-full overflow-y-auto snap-y snap-mandatory'
            : 'overflow-x-auto snap-x snap-mandatory',
    ]);

    $buttonClasses = implode(' ', [
        'absolute z-10',
        'flex items-center justify-center',
        'w-[var(--size-wk-md)] h-[var(--size-wk-md)] cursor-pointer rounded-full',
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'shadow-[var(--shadow-wk-md)]',
        'text-[color:var(--color-wk-text)]',
        'transition-opacity duration-[var(--transition-wk-duration)]',
        'hover:bg-[var(--color-wk-bg-hover)]',
        'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        'disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-default',
        'aria-disabled:opacity-[var(--opacity-wk-disabled)] aria-disabled:cursor-default',
        $isVertical ? 'left-1/2 -translate-x-1/2' : 'top-1/2 -translate-y-1/2',
    ]);
    // Horizontal arrows sit at the root's inline edges (start-0 / end-0), which
    // land in the reserved gutter outside the scroller (see --wk-carousel-gutter
    // in dist/wirekit.css) — never overlapping the slides. On a page that reads from
    // the right the slides run from there, so the arrow back stands on that side and
    // the arrow forward across from it, each with its chevron mirrored to point there.
    // Vertical arrows stay centered at the top / bottom edge of the fixed-height track.
    $prevPosClass = $isVertical ? 'top-[var(--padding-wk-y-sm)]' : 'start-0';
    $nextPosClass = $isVertical ? 'bottom-[var(--padding-wk-y-sm)]' : 'end-0';
    $arrowMirror = $isVertical ? '' : ' rtl:-scale-x-100';

    $prevPath = $isVertical ? 'm4.5 15.75 7.5-7.5 7.5 7.5' : 'M15.75 19.5 8.25 12l7.5-7.5';
    $nextPath = $isVertical ? 'm19.5 8.25-7.5 7.5-7.5-7.5' : 'm8.25 4.5 7.5 7.5-7.5 7.5';

    // items-center so the dots and the play/pause button (last child) share one
    // baseline — they are one control cluster. Horizontal: a centered row below the
    // slide stage, so the dots sit under the slides instead of overlapping them.
    // Vertical: the column at the end of the line, absolutely placed.
    //
    // The dots stand in a row of their own without a gap: each is a 24px button, so
    // their centers are 24px apart. The gap after that row is the small one, because
    // each button already reaches 8px past the dot it draws.
    //
    // The horizontal row holds the height of one button before the script draws the
    // dots: they come from a template, so until then the row is empty, and the content
    // below the carousel would move down by a button's height when the script starts.
    $indicatorClasses = $isVertical
        ? 'absolute end-[var(--padding-wk-x-sm)] top-1/2 -translate-y-1/2 flex flex-col items-center gap-[var(--gap-wk-sm)]'
        : 'mt-[var(--padding-wk-y-sm)] flex min-h-[var(--size-wk-target-min)] items-center justify-center gap-[var(--gap-wk-sm)]';
    $dotRowClasses = $isVertical ? 'flex flex-col' : 'flex';

    // The live-region sentence, resolved here for the same reason the play/pause label
    // below is: a literal inside the Alpine factory would be untranslatable and invisible
    // to every __() extractor. Every other name this component speaks already came from
    // the catalog; the slide position — the one string a screen reader hears on every
    // change — was the one that did not, so a German page announced English positions.
    //
    // It travels as a template rather than a finished sentence because the numbers are
    // only known in the browser, and a sentence assembled from fragments there cannot be
    // translated: ":current of :total" is not the word order every language uses.
    $announcementTemplate = __('wirekit::Slide :current of :total');
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
@endphp

{{-- The APG carousel shape, without the tabs.

     The slides are not tab panels and the dots are not tabs: a tablist means one
     selected panel, while perView shows three at once. So the slides are labeled
     groups inside a scroll region, which is APG's non-tabbed carousel and the
     only model that is honest about several slides being visible together. --}}
<div
    x-data="wirekitCarousel({
        autoplay: {{ $autoplay ? 'true' : 'false' }},
        interval: {{ \Pushery\WireKit\Support\NumericProp::int($interval, 0, 'carousel', 'interval') }},
        loop: {{ $loop ? 'true' : 'false' }},
        vertical: {{ $isVertical ? 'true' : 'false' }},
        announcement: {{ \Pushery\WireKit\Support\AlpinePayload::from($announcementTemplate) }}
    })"
    x-on:mouseenter="pauseOnHover('pointer')"
    x-on:mouseleave="resumeFromHover('pointer')"
    x-on:focusin="pauseOnHover('focus')"
    x-on:focusout="resumeFromHover('focus')"
    {{-- role="region" is APG's own shape for a carousel (a named <section>), and
         it makes the carousel a landmark a screen-reader user can jump to; a plain
         group would take that landmark away. The label is configurable, so two
         carousels on one page can carry names that tell them apart. --}}
    @unless($attributes->has('role')) role="region" @endunless
    aria-roledescription="{{ __('wirekit::carousel') }}"
    @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endunless
    data-wk-carousel
    data-wk-carousel-orientation="{{ $orientationValue }}"
    data-wk-carousel-per-view="{{ $perViewValue }}"
@if($alignCards && ! $isVertical)
    data-wk-carousel-align-cards
@endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{-- Slide stage: the scroll region plus the prev/next arrows. It is `relative`
         so the arrows center on the slides, not on the whole component — the dots
         now sit in a row below this stage (horizontal), so centering the arrows on
         the root would drop them below the slide midline. --}}
    <div class="relative {{ $isVertical ? 'h-full' : '' }}">
    {{-- Previous comes before the slides and Next after them, the order they stand in on
         screen, left to right or top to bottom; the arrows are placed absolutely, so the
         order here is the Tab order and nothing else. With both after the slides, Tab
         went to the slides and then back to the arrow on their left. --}}
    <button
        type="button"
        x-on:click="prev($el)"
        {{-- At an end the arrow says it is unavailable rather than going `disabled`: a
             disabled button cannot hold the focus, so pressing Next onto the last slide would
             drop the reader's place on the page. prev() and next() do nothing there already.
             Only a carousel with nothing to step through takes the arrows out of the order.
             The script starts on the first slide, so without `loop` this arrow starts
             unavailable, and says so before the script runs too; how many slides there are,
             which the other arrow and `disabled` wait on, only the script counts. --}}
        @unless($loop) aria-disabled="true" @endunless
        :aria-disabled="!loop && current === 0"
        :disabled="total <= 1"
        class="wk-touch-target {{ $buttonClasses }} {{ $prevPosClass }}"
        aria-label="{{ __('wirekit::Previous slide') }}"
        data-wk-carousel-prev
    >
        <svg class="w-5 h-5{{ $arrowMirror }}" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $prevPath }}" />
        </svg>
    </button>

    {{-- The scroll region. Like every scrollable container here it takes a
         tabindex, a role and a label: without them the slides are reachable by
         mouse and by nothing else. Arrow keys then scroll it natively and snap to the next
         slide; Home and End, which a horizontal scroller does not take, go to the
         first and the last slide through onViewportKey(). --}}
    <div
        x-ref="viewport"
        x-on:keydown="onViewportKey($event)"
        tabindex="0"
        role="group"
        aria-label="{{ __('wirekit:::label slides', ['label' => \Pushery\WireKit\Support\SlotContent::textOf($label)]) }}"
        data-wk-carousel-viewport
        data-wk-carousel-per-view="{{ $perViewValue }}"
        class="{{ $viewportClasses }}"
    >
        {{ $slot }}
    </div>

    <button
        type="button"
        x-on:click="next($el)"
        :aria-disabled="!loop && current === total - 1"
        :disabled="total <= 1"
        class="wk-touch-target {{ $buttonClasses }} {{ $nextPosClass }}"
        aria-label="{{ __('wirekit::Next slide') }}"
        data-wk-carousel-next
    >
        <svg class="w-5 h-5{{ $arrowMirror }}" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $nextPath }}" />
        </svg>
    </button>
    </div>{{-- /stage --}}

    {{-- Slide picker + play/pause, one control cluster. Not a tablist: the dots
         scroll the track, they do not select a panel — and with perView > 1 there
         is no single selected panel to point at. aria-current says which slide
         leads the view.
         `data-wk-carousel-indicators` is what the stylesheet hides when the carousel has
         fewer than two slides of its own: one dot picks nothing, and the play/pause button
         has nothing to rotate. --}}
    <div class="{{ $indicatorClasses }}" role="group" aria-label="{{ __('wirekit::Choose slide') }}" data-wk-carousel-indicators>
        <div class="{{ $dotRowClasses }}">
            <template x-for="(_, i) in total" :key="i">
                <button
                    type="button"
                    x-on:click="goTo(i, $el)"
                    :aria-current="current === i ? 'true' : 'false'"
                    :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Go to slide :number')) }}.replace(':number', i + 1)"
                    data-wk-carousel-dot
                    {{-- A 24px target that draws an 8px dot. WCAG 2.5.8 accepts a smaller target
                         only with a 24px circle around it that meets no other target, and the
                         slides are the developer's: a slide that is a link from edge to edge ends
                         where this row begins, within 12px of an 8px dot's center. At 24px the
                         button meets the criterion on its own, whatever the slides hold, and in
                         the vertical column, which stands over them, as well.
                         Not a 44px `wk-touch-target`: at a 24px pitch the expanders would overlap,
                         so a tap in the middle of one dot would land on its neighbor.
                         The focus ring goes around the whole target. --}}
                    class="wk-carousel-dot flex items-center justify-center w-[var(--size-wk-target-min)] h-[var(--size-wk-target-min)] cursor-pointer rounded-full focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                >
                    {{-- `wk-carousel-dot-mark` is the marker the stylesheet's forced-colors rule
                         selects: that mode takes the current dot's fill away, so there it gets a
                         fill of its own. A dot that is not current is a ring in the strong border
                         color: it is a control, and its ring is what reaches 3:1 against the page,
                         where a fill in the decorative border color reaches 1.29:1. The current
                         dot is filled, so the two differ in shape and not only in color, which a
                         colored accent next to that ring would not carry on its own. The width has
                         a floor because a theme may set the border width to 0px, and the ring
                         would vanish. --}}
                    <span
                        class="wk-carousel-dot-mark w-2 h-2 rounded-full border-[length:max(1px,var(--border-wk-width))] transition-colors duration-[var(--transition-wk-duration)]"
                        :class="current === i ? 'bg-[var(--color-wk-accent-text)] border-[var(--color-wk-accent-text)]' : 'bg-transparent border-[var(--color-wk-border-strong)]'"
                    ></span>
                </button>
            </template>
        </div>

        @wirekitLast($autoplay)
            {{-- WCAG 2.2.2: anything that moves on its own for more than five seconds
                 needs a way to stop it. Pausing on hover is not that way — a touch
                 user cannot hover, and neither can a keyboard user reading with a
                 screen reader. This button is the mechanism. It sits with the dots
                 (last child of the picker) rather than floating in a corner — one
                 coherent control cluster.

                 Its name follows `playing`, which hover deliberately does not touch:
                 a mouse passing over the carousel must not make the button claim the
                 reader paused it.

                 It is drawn at 24px, the floor of WCAG 2.5.8, for the reason the dots
                 are: `wk-touch-target` widens it only under a coarse pointer, and in the
                 vertical column it stands over the slides, where a link beneath leaves
                 no room around a smaller button. --}}
            <button
                type="button"
                x-on:click="toggle($el)"
                {{-- Static as well as bound. Before Alpine runs, both <svg> children are
                     decorative and the bindings have not evaluated, so the control is a
                     nameless, stateless "button" — and to a server-side accessibility
                     check it stays one.

                     The static pair says not playing, which is what the markup actually
                     represents: the factory seeds `playing: false` and only calls play()
                     from init(). It is also the state that survives for a reader who asked
                     for less motion — autoplay never starts for them, so "Play" is not a
                     transient value there but the final one. --}}
                {{-- No `aria-pressed`. The accessible name already carries the state — it
                     swaps between "Play carousel" and "Pause carousel" — and a toggle that
                     reports its state twice reports it ambiguously: "Pause carousel,
                     pressed" leaves a reader to work out whether pressed means it is
                     playing or that they have pressed pause. The two signals here also ran
                     in opposite directions (`playing` gave `aria-pressed="false"`), so the
                     name said one thing and the state said its inverse.

                     Naming the action rather than the state is the media-button convention,
                     and it is the one this button already followed. --}}
                aria-label="{{ __('wirekit::Play carousel') }}"
                {{-- Resolved server-side: a literal here would be untranslatable and invisible to every __() extractor. --}}
                :aria-label="playing ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Pause carousel')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Play carousel')) }}"
                data-wk-carousel-playpause
                class="wk-touch-target ms-[var(--space-wk-xs)] flex h-[var(--size-wk-target-min)] w-[var(--size-wk-target-min)] cursor-pointer items-center justify-center rounded-full bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-hover)] focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
            >
                <svg x-show="playing" class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M6 5h4v14H6zM14 5h4v14h-4z" />
                </svg>
                <svg x-show="!playing" x-cloak class="w-3 h-3" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M8 5v14l11-7z" />
                </svg>
            </button>
        @endwirekitLast
    </div>

    {{-- The slide position, announced politely on every change. It lives in its own
         always-present region rather than on the slides: a live region added to the page
         at the moment it has something to say is frequently never announced at all. --}}
    <div aria-live="polite" aria-atomic="true" class="sr-only">
        <span x-text="announcement"></span>
    </div>
</div>
