{{-- optimistic-ui: n/a — client-only
     Its state is the divider position. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    'before',
    'after',
    'beforeAlt' => '',
    'afterAlt' => '',
    // The language of each text where it differs from the page's, written on that text's own
    // element: `lang` on the tag lands on the <figure> and would reach the slider's name as well.
    'beforeAltLang' => null,
    'afterAltLang' => null,
    'orientation' => 'horizontal',
    // Optional intrinsic aspect-ratio (e.g. "16/9", "4/3", "1/1"). The component
    // has absolutely-positioned images, so it needs a sized box. Set `ratio` and
    // the figure sizes itself (height derived from width) — no hand-rolled
    // `<div style="aspect-ratio: …">` wrapper needed. Leave it null to fill the
    // height of whatever box the developer provides (the original contract).
    'ratio' => null,
    'value' => 50,
    // Form field name for the hidden input below. Declared as a prop rather than
    // left to the attribute bag on purpose: the bag lands on the <figure>, where a
    // `name` submits nothing, so a caller writing `name="reveal"` got a figure with
    // a name attribute and a POST body without the field.
    'name' => null,
    // Locks the slider as `disabled` locks a native field: the handle and the track take no
    // press and no key and leave the tab order, and the hidden input is not submitted. A
    // disabled fieldset around the component locks it the same way.
    'disabled' => false,
    'beforeLabel' => __('wirekit::Before'),
    'afterLabel' => __('wirekit::After'),
    'beforeLabelLang' => null,
    'afterLabelLang' => null,
    'labels' => true,
    'decorative' => false,
    'ariaLabel' => __('wirekit::Image comparison slider'),
    'loading' => 'lazy',
    // `high` for a comparison at the top of the page: both images show at the start, each over
    // its part of the box, and the browser then fetches both first. Written on both images.
    'fetchpriority' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('image-compare', $attributes->getAttributes());

    // `before` and `after` take no default: a compare without them has nothing to compare. Given as
    // null, an image draws as none, which the view below handles.
    if (! array_key_exists('before', get_defined_vars()) || ! array_key_exists('after', get_defined_vars())) {
        throw new \InvalidArgumentException('<x-wirekit::image-compare> requires a `before` and an `after` image (e.g. before="/photos/kitchen-before.jpg" after="/photos/kitchen-after.jpg").');
    }

    // An unknown `orientation` is reported (Support\StrictnessGate) and renders as `horizontal`; a
    // bound `null` or empty string is `horizontal` without a word.
    $orientation = \Pushery\WireKit\WireKit::validateProp('image-compare', 'orientation', \Pushery\WireKit\Support\NumericProp::text($orientation ?: 'horizontal'), ['horizontal', 'vertical']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:slide']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $labels = BooleanProp::from($labels, true, 'image-compare', 'labels');
    $decorative = BooleanProp::from($decorative, false, 'image-compare', 'decorative');
    $disabled = BooleanProp::from($disabled, false, 'image-compare', 'disabled');

    // Unset is the browser's own choice; an unknown value is reported and renders `auto`, which is that choice.
    $fetchpriority = match (true) {
        $fetchpriority === null || $fetchpriority === '' => null,
        in_array($fetchpriority, ['auto', 'high', 'low'], true) => $fetchpriority,
        default => WireKit::validateProp('image-compare', 'fetchpriority', \Pushery\WireKit\Support\NumericProp::text($fetchpriority), ['auto', 'high', 'low']),
    };

    // A browser loads an image at once for a `loading` it does not know, empty included. No
    // value or an empty one is `lazy` without a word, and any other value outside the two is
    // reported and renders `lazy` on both images.
    $loading = $loading === null || $loading === ''
        ? 'lazy'
        : WireKit::validateProp('image-compare', 'loading', \Pushery\WireKit\Support\NumericProp::text($loading), ['lazy', 'eager']);

    $isVertical = $orientation === 'vertical';
    $clampedValue = max(0, min(100, \Pushery\WireKit\Support\NumericProp::int($value, 0)));

    // The cut of the after image, the divider and the handle at the start position, as the
    // factory's style functions place them, so the slider shows where it stands before the script
    // starts and on a page that runs none; `:style` sets each property again as it starts.
    $startInset = 100 - $clampedValue;
    $startClip = $isVertical ? "clip-path: inset({$startInset}% 0 0 0)" : "clip-path: inset(0 0 0 {$startInset}%)";
    $startDivider = $isVertical
        ? "top: {$clampedValue}%; left: 0; right: 0; height: var(--wk-image-compare-divider-size, 2px); transform: translateY(-50%)"
        : "left: {$clampedValue}%; top: 0; bottom: 0; width: var(--wk-image-compare-divider-size, 2px); transform: translateX(-50%)";
    $startHandle = $isVertical
        ? "top: {$clampedValue}%; left: 50%; transform: translate(-50%, -50%)"
        : "left: {$clampedValue}%; top: 50%; transform: translate(-50%, -50%)";

    // Accessibility: decorative images get forced-empty alts and role=presentation
    // on the outer figure. The interactive slider handle keeps role="slider".
    // The two alts and the slider's name are attribute values, so one given as markup gives them
    // its text: an Htmlable is written as it is, and the quote in its tags would end the attribute.
    // The labels over the images show on the page and keep their markup.
    $effectiveBeforeAlt = $decorative ? '' : \Pushery\WireKit\Support\SlotContent::textOf($beforeAlt);
    $effectiveAfterAlt = $decorative ? '' : \Pushery\WireKit\Support\SlotContent::textOf($afterAlt);

    // Each language as HTML reads it: `pt_BR`, the form a locale of the application takes, is the
    // tag `pt-BR`, and a blank one is none. An image without an alternative text has no text whose
    // language there is to name.
    $beforeAltLang = $effectiveBeforeAlt === '' ? null : \Pushery\WireKit\Support\LanguageTag::of($beforeAltLang);
    $afterAltLang = $effectiveAfterAlt === '' ? null : \Pushery\WireKit\Support\LanguageTag::of($afterAltLang);
    $beforeLabelLang = \Pushery\WireKit\Support\LanguageTag::of($beforeLabelLang);
    $afterLabelLang = \Pushery\WireKit\Support\LanguageTag::of($afterLabelLang);
    $ariaLabel = \Pushery\WireKit\Support\SlotContent::textOf($ariaLabel);

    // The two images are the component, so an address that is empty, `false` or white space is
    // reported (Support\StrictnessGate), and that image is drawn without an address rather than
    // with an empty `src`, which shows the sign of a broken image (Support\UrlProp::source()).
    $compareImage = static function ($given, string $prop): ?string {
        $address = is_string($given) || $given instanceof \Stringable || is_bool($given) ? \Pushery\WireKit\Support\UrlProp::source($given) : null;
        if ($address === null) {
            \Pushery\WireKit\Support\StrictnessGate::reject('image-compare', $prop, is_bool($given) ? ($given ? 'true' : 'false') : (is_scalar($given) || $given instanceof \Stringable ? (string) $given : get_debug_type($given)), 'the address of an image', '');
        }

        return $address;
    };
    $before = $compareImage($before, 'before');
    $after = $compareImage($after, 'after');

    // Detect wire:model directly from the attribute bag without requiring
    // Livewire's `wire()` macro to be registered. We walk all attributes and
    // pick the first key that starts with `wire:model`, then parse its
    // modifier suffix (e.g. `wire:model.live.debounce.200ms`).
    $wireModelKey = null;
    $wireModelValue = null;
    foreach ($attributes->getAttributes() as $attrKey => $attrValue) {
        if (is_string($attrKey) && str_starts_with($attrKey, 'wire:model')) {
            $wireModelKey = $attrKey;
            $wireModelValue = $attrValue;
            break;
        }
    }
    $wireModelModifiers = $wireModelKey
        ? array_slice(explode('.', $wireModelKey), 1)
        : [];
    $isLiveModel = in_array('live', $wireModelModifiers, true);

    // Strict whitelist for the wire:model value — only PHP property paths
    // (alphanumerics, underscores, dots, dashes). Anything else is dropped
    // to avoid injecting arbitrary JS into the x-data attribute.
    $wireModelSafe = null;
    if ($wireModelValue !== null && preg_match('/^[A-Za-z0-9_.\-]+$/', (string) $wireModelValue) === 1) {
        $wireModelSafe = (string) $wireModelValue;
    }

    // One value for the ratio, as on `image` and `aspect-ratio`: it goes into the figure's style,
    // where escaping does not stop a `;`, so a value that carries a declaration of its own is
    // reported and the figure fills its box as without a ratio (Support\CssValue).
    $ratio = \Pushery\WireKit\Support\CssValue::prop($ratio, 'image-compare', 'ratio');

    // Class blocks — all themable via WireKit::personalize() + scope.
    // `h-full` (fill the developer-provided box) applies only when no ratio is
    // given; with a ratio, the aspect-ratio style on the figure drives the height
    // from the width and h-full would fight it. Kept as a plain implode array (no
    // array_filter) so the drift scanner can statically extract every literal
    // class; the empty string for the ratio case collapses to a harmless space.
    $heightClass = $ratio ? '' : 'h-full';

    $wrapperClasses = WireKit::resolveClasses('image-compare', 'base', implode(' ', [
        'relative block w-full overflow-hidden select-none isolate',
        $heightClass,
        'rounded-[var(--radius-wk-lg)]',
        'bg-[var(--color-wk-bg-muted)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'shadow-[var(--shadow-wk-sm)]',
    ]), $scope);

    $imgClasses = 'absolute inset-0 w-full h-full object-cover pointer-events-none select-none';

    $handleClasses = WireKit::resolveClasses('image-compare', 'handle', implode(' ', [
        'absolute z-30',
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'shadow-[var(--shadow-wk-md)]',
        'rounded-full',
        'w-[var(--wk-image-compare-handle-size,2.5rem)] h-[var(--wk-image-compare-handle-size,2.5rem)]',
        'grid place-items-center',
        'cursor-grab active:cursor-grabbing',
        // `:disabled` holds for the `disabled` prop and for a disabled fieldset around the
        // component alike, so the handle looks locked in both.
        'disabled:cursor-not-allowed disabled:opacity-[var(--opacity-wk-disabled)]',
        'focus-visible:outline-hidden',
        // The handle sits on the photo, and a one-color ring vanishes wherever the photo has its
        // color. The offset puts a band of the page's own color between the handle and the ring,
        // so on any picture one of the two bands stands out.
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
    ]), $scope);

    $dividerClasses = WireKit::resolveClasses('image-compare', 'divider', implode(' ', [
        'absolute z-20 bg-[var(--color-wk-bg-elevated)] pointer-events-none',
        'shadow-[var(--shadow-wk-sm)]',
    ]), $scope);

    $labelClasses = WireKit::resolveClasses('image-compare', 'label', implode(' ', [
        'absolute z-40 pointer-events-none',
        'px-2 py-[var(--padding-wk-y-xs)] rounded-[var(--radius-wk-sm)]',
        'text-[length:var(--text-wk-xs)] font-medium',
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'shadow-[var(--shadow-wk-sm)]',
    ]), $scope);

    $trackClasses = 'absolute inset-0 z-10 bg-transparent disabled:cursor-default '.
        ($isVertical ? 'cursor-row-resize' : 'cursor-col-resize');

    // Built here rather than written as a second style= on the <figure>. Two style
    // attributes on one element means the browser keeps the first and drops the
    // rest, so a caller styling this figure would take the aspect ratio with it.
    // `touch-action` keeps the swipes along the slider's axis for the divider and leaves the
    // page every swipe across it, so a reader scrolls past the image on a touch screen.
    $figureStyle = 'touch-action: '.($isVertical ? 'pan-x' : 'pan-y').';'.($ratio ? ' aspect-ratio: '.$ratio.';' : '');
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `aria-labelledby` names the widget where a reader meets it, not the wrapper,
    // where it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
@endphp

<figure
    {{ $attributes->except('aria-labelledby')->merge(['style' => $figureStyle])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses])) }}
    @if($decorative) role="presentation" @endif
    {{-- The position travels on `data-wk-server-value`, not in `x-data`, so the expression is the
         same for every position: a Livewire morph that changed it would start the slider again,
         put the handle back where the request left it and end a `wire:model.live` drag. --}}
    data-wk-server-value="{{ $clampedValue }}"
    x-data="wirekitImageCompare({
        orientation: {{ \Pushery\WireKit\Support\AlpinePayload::string($isVertical ? 'vertical' : 'horizontal') }}@if($wireModelSafe !== null),
        wireModel: {{ \Pushery\WireKit\Support\AlpinePayload::string($wireModelSafe) }},
        wireLive: {{ $isLiveModel ? 'true' : 'false' }}
        @endif
    })"
    x-on:slide="$dispatch('wirekit:image-compare-slide', $event.detail)"
>
    {{-- Hidden input so plain-HTML form submission works without Livewire — which
         it does only once the field has a name, hence the `name` prop. An unnamed
         input is not a successful control and is left out of the POST body
         entirely, so the sentence above was true of the events and false of the
         submission for as long as no name was rendered. The Alpine factory
         dispatches `input` events on this element so wire:model-less developers
         still get form value updates. --}}
    {{-- Static value as well as the bound one: the field is empty until Alpine
         boots, and a form submitted in that window sends nothing while the
         visible control already shows the value. Both come from the same PHP
         expression that feeds the factory, so they cannot drift. --}}
    <input
        type="hidden"
        x-ref="hiddenInput"
        @if($name !== null) name="{{ $name }}" @endif
        @if($formOwner) form="{{ $formOwner }}" @endif
        @if($disabled) disabled @endif
        value="{{ $clampedValue }}"
        :value="value"
    />

    {{-- Before image (bottom layer, fully visible under the after image). --}}
    <img data-wk-prose-skip
        @if($before !== null) src="{{ $before }}" @endif
        alt="{{ $effectiveBeforeAlt }}"
        @if($beforeAltLang !== null) lang="{{ $beforeAltLang }}" @endif
        loading="{{ $loading }}"
        @if($fetchpriority !== null) fetchpriority="{{ $fetchpriority }}" @endif
        class="{{ $imgClasses }}"
        draggable="false"
    />

    {{--
        After image (top layer, clipped by clip-path driven by `value`).

        The clip insets from the left edge in horizontal mode (and the top
        edge in vertical mode), so as `value` grows from 0 → 100 the after
        image is "wiped in" from the trailing side toward the slider — the
        universal before/after-slider convention.

        At `value = 50` (default) the after image's right half is visible
        (horizontal) or bottom half is visible (vertical), matching the
        label-anchor positions on the before side: `before-label` sits at
        bottom-LEFT (horizontal) / top-LEFT (vertical) — directly over
        the before image — and `after-label` sits at top-RIGHT (horizontal)
        / bottom-RIGHT (vertical) — directly over the after image. Clipping
        from the other edge would swap the visible halves relative to the
        label anchors, and each label would float over the wrong image.
    --}}
    <img data-wk-prose-skip
        @if($after !== null) src="{{ $after }}" @endif
        alt="{{ $effectiveAfterAlt }}"
        @if($afterAltLang !== null) lang="{{ $afterAltLang }}" @endif
        loading="{{ $loading }}"
        @if($fetchpriority !== null) fetchpriority="{{ $fetchpriority }}" @endif
        class="{{ $imgClasses }}"
        draggable="false"
        style="{{ $startClip }}"
        :style="clipStyle()"
    />

    {{-- Labels — optional; controlled by `labels` master toggle + individual props. --}}
    @if($labels)
        @if($beforeLabel !== null)
            <span
                class="{{ $labelClasses }}"
                @if($beforeLabelLang !== null) lang="{{ $beforeLabelLang }}" @endif
                :class="orientation === 'vertical' ? 'top-2 left-2' : 'bottom-2 left-2'"
            >{{ $beforeLabel }}</span>
        @endif
        @if($afterLabel !== null)
            <span
                class="{{ $labelClasses }}"
                @if($afterLabelLang !== null) lang="{{ $afterLabelLang }}" @endif
                :class="orientation === 'vertical' ? 'bottom-2 right-2' : 'top-2 right-2'"
            >{{ $afterLabel }}</span>
        @endif
    @endif

    {{-- Click/drag track — sits above the images, below the handle, so clicks
         on empty space snap the handle to the click coordinates. Hidden from
         AT because the handle already exposes the slider role. --}}
    <button
        type="button"
        x-ref="track"
        @click="onTrackClick($event)"
        @pointerdown="startDrag($event)"
        class="{{ $trackClasses }}"
        tabindex="-1"
        aria-hidden="true"
        @if($disabled) disabled @endif
    ></button>

    {{-- Divider line — visual separator between before/after halves. --}}
    <span
        class="{{ $dividerClasses }}"
        style="{{ $startDivider }}"
        :style="dividerStyle()"
        aria-hidden="true"
    ></span>

    {{-- Handle — the interactive slider thumb. Implements WAI-ARIA Slider Pattern. --}}
    <button
        type="button"
        class="{{ $handleClasses }}"
        style="{{ $startHandle }}"
        :style="handleStyle()"
        role="slider"
        @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @else aria-label="{{ $ariaLabel }}" @endif
        aria-valuenow="{{ (int) $clampedValue }}"
        :aria-valuenow="value"
        aria-valuemin="0"
        aria-valuemax="100"
        aria-orientation="{{ $isVertical ? 'vertical' : 'horizontal' }}"
        @if($disabled) disabled @endif
        @pointerdown.stop="startDrag($event)"
        {{-- Left decreases and Right increases on both axes, which is what the APG slider
             pattern asks for and what a swallowed key cannot deliver: `.prevent` fires
             whatever the guard decides, so a vertical slider would suppress the browser
             default and then do nothing. The up/down inversion below is a different matter
             and stays — that one has a written reason under the docs table. --}}
        @keydown.left.prevent="stepBy(-1)"
        @keydown.right.prevent="stepBy(1)"
        @keydown.up.prevent="orientation === 'vertical' ? stepBy(-1) : stepBy(1)"
        @keydown.down.prevent="orientation === 'vertical' ? stepBy(1) : stepBy(-1)"
        @keydown.home.prevent="setValue(0)"
        @keydown.end.prevent="setValue(100)"
        @keydown.page-up.prevent="stepBy(10)"
        @keydown.page-down.prevent="stepBy(-10)"
    >
        {{-- Default handle icon: two chevrons pointing outward. Rotated 90° for vertical. --}}
        <svg
            aria-hidden="true"
            {{-- Turned in the markup for a vertical slider, as the binding turns it; the object form
                 and its key written as the markup writes the class, short under `compact`. --}}
            class="w-5 h-5 text-[color:var(--color-wk-text-muted)]{{ $isVertical ? ' rotate-90' : '' }}"
            :class="{ {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map('rotate-90')) }}: orientation === 'vertical' }"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
        >
            <path d="M9 6l-6 6 6 6M15 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </button>

    {{-- Announces the revealed percentage while the divider moves by drag or keyboard. --}}
    <span class="sr-only" aria-live="polite" aria-atomic="true">
        <span x-text="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit:::percent% revealed')) }}.replace(':percent', value)"></span>
    </span>
</figure>
