{{-- optimistic-ui: n/a — client-only
     Transient display. It announces things that already happened. --}}
@props([
    'position' => config('wirekit.components.toast-region.position', 'top-end'),
    'duration' => config('wirekit.components.toast-region.duration', 5000),
    'max' => config('wirekit.components.toast-region.max', 5),
    'name' => null, // scoped name — when set, listens on 'wirekit-toast-{name}' instead of global
    // Accessible name for the stack, and the switch that makes it a landmark.
    //
    // `role="region"` plus a name is a landmark, and this component is designed to be
    // mounted several times on one page — one per corner, or one per section through
    // `eventScope`. With a built-in name every one of them would be the same rotor entry
    // called "Notifications", which is what axe reports as `landmark-unique`: the name
    // meant to tell them apart would make them identical. So the role waits
    // for a name the caller chose, never one the component can invent. Nothing is lost
    // without it — the two live regions below are the announcement path, and they do
    // not depend on the landmark. Name it after the surface ("Form notifications").
    'label' => null,
    'filled' => false, // when true, toast uses full variant background color (like callout)
    'scope' => null, // class-personalization scope — passed to WireKit::resolveClasses
    'eventScope' => null, // CSS selector for DOM-containment event filtering
    // (e.g. '[data-wk-toast-scope]') — when set, only events whose
    // dispatching element is inside an ancestor matching the selector
    // are handled. Useful for "per-section toast surfaces" where multiple
    // toast regions on the same page must not cross-talk.
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('toast-region', $attributes->getAttributes());

    // An unknown `position` is reported (Support\StrictnessGate) and renders as `top-end`; a
    // bound `null` or empty string is `top-end` without a word. `start` and `end` name the corner
    // by the direction of the page, `left` and `right` by the screen; from left to right
    // `top-end` is `top-right`.
    $position = \Pushery\WireKit\WireKit::validateProp('toast-region', 'position', \Pushery\WireKit\Support\NumericProp::text($position ?: 'top-end'), ['top-end', 'top-start', 'top-center', 'bottom-start', 'bottom-center', 'bottom-end', 'top-right', 'top-left', 'bottom-left', 'bottom-right']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@focusin']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $filled = BooleanProp::from($filled, false, 'toast-region', 'filled');

    // Both stand in the x-data object as bare numbers, so each is read as a number first: text
    // written there unquoted would run as an expression. One that holds no number takes the
    // configured default.
    $max = \Pushery\WireKit\Support\NumericProp::positive($max, \Pushery\WireKit\Support\NumericProp::positive(config('wirekit.components.toast-region.max', 5), 5), 'toast-region', 'max');
    $duration = \Pushery\WireKit\Support\NumericProp::from($duration, \Pushery\WireKit\Support\NumericProp::from(config('wirekit.components.toast-region.duration', 5000), 5000), 'toast-region', 'duration');

    // Position classes — map human-friendly names to fixed positioning
    $positionClasses = match ($position) {
        'top-left' => 'top-[var(--wk-strip-inset,0px)] left-0 items-start',
        'top-center' => 'top-[var(--wk-strip-inset,0px)] left-1/2 -translate-x-1/2 items-center',
        'top-right' => 'top-[var(--wk-strip-inset,0px)] right-0 items-end',
        'bottom-left' => 'bottom-0 left-0 items-start',
        'bottom-center' => 'bottom-0 left-1/2 -translate-x-1/2 items-center',
        'bottom-right' => 'bottom-0 right-0 items-end',
        'top-start' => 'top-[var(--wk-strip-inset,0px)] start-0 items-start',
        'bottom-start' => 'bottom-0 start-0 items-start',
        'bottom-end' => 'bottom-0 end-0 items-end',
        default => 'top-[var(--wk-strip-inset,0px)] end-0 items-end',
    };

    // Edge offset — keeps the toast stack clear of a fixed app header / nav
    // (or a bottom bar) and of the device safe-area (notch / home indicator).
    // The region is pinned flush to its edge (top-0 / bottom-0); we add the
    // offset as padding on the active edge, on top of `--space-wk-md`, the base
    // padding of the other three sides, so the toasts sit inside it at the
    // same distance plus the offset. Developers set the nav
    // height once via `--space-wk-toast-offset` (default 0px) on their app
    // shell / :root; `env(safe-area-inset-*)` is folded in automatically so a
    // top toast clears the notch and a bottom toast clears the home indicator.
    // Inline style (not a Tailwind arbitrary class) to avoid escaping the
    // nested calc()/env() expression.
    $isTopEdge = str_starts_with($position, 'top');
    $offsetStyle = $isTopEdge
        ? 'padding-top: calc(var(--space-wk-md) + var(--space-wk-toast-offset, 0px) + env(safe-area-inset-top, 0px));'
        : 'padding-bottom: calc(var(--space-wk-md) + var(--space-wk-toast-offset, 0px) + env(safe-area-inset-bottom, 0px));';

    // The inline gap takes the scrollbar term too, and here the need hides one level deeper.
    //
    // The region is pinned flush to its edge and the gap of `--space-wk-md` comes from the base
    // padding inside the box. The document's own scrollbar is outside the viewport box a `position: fixed` box
    // is laid out against, but two gutters are not: the one the scroll lock takes away while an
    // overlay is open, and a scrollbar drawn by an inner scroll container. `--wk-scrollbar-inset`
    // carries either, and without the term the region would overlap that gutter and a toast would
    // end up against it — nothing in the markup would look wrong, because the padding is there and
    // is being honored.
    //
    // Every corner pads the end of its line by the gutter, since `--wk-scrollbar-inset` is a
    // gutter at the end of the line. A region at that edge keeps its toasts clear of it. A region
    // at the other edge grows by it on its side away from the screen's edge, where no toast
    // stands, and its toasts keep their place. So a corner named by the screen is right in either
    // reading direction without a word about it. The centered arms are off by half the gutter,
    // which is a different magnitude and a different fix. The position is validated above, so an
    // unknown one is already `top-end`.
    //
    // And the directional utilities are described here rather than spelled, for the same
    // reason the stacking comment below gives: Tailwind scans this file as text, comments
    // included, so naming one would emit it into the compiled stylesheet.
    // Each arm writes the whole declaration: a property name alone in a string reads as a class
    // to the scan that holds the compiled stylesheet to the views.
    $offsetStyle .= match ($position) {
        'top-center', 'bottom-center' => '',
        default => ' padding-inline-end: calc(var(--space-wk-md) + var(--wk-scrollbar-inset, 0px));',
    };

    // Container: fixed portal, stacks toasts vertically with gap
    $containerClasses = WireKit::resolveClasses('toast-region', 'base', implode(' ', [
        // The scale, not a hardcoded number: a literal arbitrary value could not be themed,
        // and an application layering its own chrome above WireKit's would have to out-bid a
        // value it cannot read. The token puts toasts in the stacking order the scale
        // documents.
        //
        // No arbitrary-value class is quoted in this comment: Tailwind scans this file as
        // text, so writing one here would emit it into the compiled stylesheet.
        'fixed z-[var(--z-wk-toast)]',
        'flex flex-col gap-[var(--gap-wk-md)]',
        'p-[var(--space-wk-md)]',
        'pointer-events-none',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // Individual toast card styling — elevated, bordered, shadowed
    $toastClasses = WireKit::resolveClasses('toast-region', 'toast', implode(' ', [
        'pointer-events-auto',
        'w-80 max-w-[calc(100vw-2rem)]',
        // The row wraps: where the message's longest word does not fit between the icon and the
        // button that dismisses the toast, as when the type grows on a phone, the message takes a
        // line of its own rather than breaking the word.
        'flex flex-wrap items-start gap-[var(--gap-wk-md)]',
        'p-[var(--padding-wk-y-md)]',
        'rounded-[var(--radius-wk-md)]',
        'border-[length:var(--border-wk-width)]',
        'shadow-[var(--shadow-wk-lg)]',
        'text-[length:var(--text-wk-sm)]',
    ]), $scope);

    // Variant color tokens — controls border, background, and icon color.
    // "default" style: light tinted background (10%) like Alert.
    // "filled" style: strong variant background color, in its own foreground.
    if ($filled) {
        // A filled toast writes in its fill's own foreground, the pair the theme holds at 4.5:1,
        // and at full strength: at 80% the description falls below that on the danger, success
        // and info fills. The surface hands the foreground to the toast's text color, which the
        // close button draws in, and points the focus ring at it, as a filled banner does.
        $variantMap = [
            'success' => [
                'border' => 'border-[var(--color-wk-success)]',
                'bg' => 'bg-[var(--color-wk-success)]',
                'surface' => 'text-[color:var(--color-wk-success-fg)] [--color-wk-ring:var(--color-wk-success-fg)] [--color-wk-ring-offset:transparent]',
                'icon' => 'text-[color:var(--color-wk-success-fg)]',
                'text' => 'text-[color:var(--color-wk-success-fg)]',
                'muted' => 'text-[color:var(--color-wk-success-fg)]',
            ],
            'warning' => [
                'border' => 'border-[var(--color-wk-warning)]',
                'bg' => 'bg-[var(--color-wk-warning)]',
                'surface' => 'text-[color:var(--color-wk-warning-fg)] [--color-wk-ring:var(--color-wk-warning-fg)] [--color-wk-ring-offset:transparent]',
                'icon' => 'text-[color:var(--color-wk-warning-fg)]',
                'text' => 'text-[color:var(--color-wk-warning-fg)]',
                'muted' => 'text-[color:var(--color-wk-warning-fg)]',
            ],
            'danger' => [
                'border' => 'border-[var(--color-wk-danger)]',
                'bg' => 'bg-[var(--color-wk-danger)]',
                'surface' => 'text-[color:var(--color-wk-danger-fg)] [--color-wk-ring:var(--color-wk-danger-fg)] [--color-wk-ring-offset:transparent]',
                'icon' => 'text-[color:var(--color-wk-danger-fg)]',
                'text' => 'text-[color:var(--color-wk-danger-fg)]',
                'muted' => 'text-[color:var(--color-wk-danger-fg)]',
            ],
            'info' => [
                'border' => 'border-[var(--color-wk-info-tone)]',
                'bg' => 'bg-[var(--color-wk-info-tone)]',
                'surface' => 'text-[color:var(--color-wk-info-fg)] [--color-wk-ring:var(--color-wk-info-fg)] [--color-wk-ring-offset:transparent]',
                'icon' => 'text-[color:var(--color-wk-info-fg)]',
                'text' => 'text-[color:var(--color-wk-info-fg)]',
                'muted' => 'text-[color:var(--color-wk-info-fg)]',
            ],
        ];
    } else {
        $variantMap = [
            'success' => [
                'border' => 'border-[color-mix(in_srgb,var(--color-wk-success)_35%,var(--color-wk-border))]',
                'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_10%,var(--color-wk-bg-elevated))]',
                'surface' => '',
                'icon' => 'text-[color:var(--color-wk-success-text)]',
                'text' => 'text-[color:var(--color-wk-text)]',
                'muted' => 'text-[color:var(--color-wk-text-muted)]',
            ],
            'warning' => [
                'border' => 'border-[color-mix(in_srgb,var(--color-wk-warning)_35%,var(--color-wk-border))]',
                'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_10%,var(--color-wk-bg-elevated))]',
                'surface' => '',
                'icon' => 'text-[color:var(--color-wk-warning-text)]',
                'text' => 'text-[color:var(--color-wk-text)]',
                'muted' => 'text-[color:var(--color-wk-text-muted)]',
            ],
            'danger' => [
                'border' => 'border-[color-mix(in_srgb,var(--color-wk-danger)_35%,var(--color-wk-border))]',
                'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_10%,var(--color-wk-bg-elevated))]',
                'surface' => '',
                'icon' => 'text-[color:var(--color-wk-danger-text)]',
                'text' => 'text-[color:var(--color-wk-text)]',
                'muted' => 'text-[color:var(--color-wk-text-muted)]',
            ],
            'info' => [
                'border' => 'border-[color-mix(in_srgb,var(--color-wk-info-tone)_35%,var(--color-wk-border))]',
                'bg' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_10%,var(--color-wk-bg-elevated))]',
                'surface' => '',
                'icon' => 'text-[color:var(--color-wk-info-text)]',
                'text' => 'text-[color:var(--color-wk-text)]',
                'muted' => 'text-[color:var(--color-wk-text-muted)]',
            ],
        ];
    }

    // Default inline SVG icons per variant (same as Alert for visual consistency)
    $iconMap = [
        'success' => '<path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />',
        'warning' => '<path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        'danger' => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />',
        'info' => '<path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />',
    ];

    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);

    // A caller's `aria-label` or `aria-labelledby` names the region as `label` does, and makes it a
    // landmark with it; on the role-less wrapper it would name nothing (Support\CallerName).
    [$callerLabelledBy, $callerLabel, $attributes] = \Pushery\WireKit\Support\CallerName::split($attributes);
    $regionName = \Pushery\WireKit\Support\CallerName::attribute($callerLabelledBy, $callerLabel, filled($label) ? $label : null);
@endphp

{{-- Toast region: fixed container that stacks toast notifications.
     Mount once per layout, typically in the app shell.
     Toasts are dispatched via: $dispatch('wirekit-toast', { title, message, variant })
     With name prop: $dispatch('wirekit-toast-{name}', { ... }) for scoped regions. --}}
<div
    x-data="wirekitToast({ max: {{ $max }}, duration: {{ $duration }}, name: {{ \Pushery\WireKit\Support\AlpinePayload::from($name) }}, scope: {{ \Pushery\WireKit\Support\AlpinePayload::from($eventScope) }}, edge: {{ \Pushery\WireKit\Support\AlpinePayload::from($isTopEdge ? 'top' : 'bottom') }} })"
    {{-- While a toast shows, the stack covers a band at its edge, and the page keeps an element
         that takes the focus out of that band (WCAG 2.4.11, resources/js/utils/scroll-inset.js). --}}
    x-bind:data-wk-scroll-inset="scrollInset"
    {{-- At the very top or bottom of the page no scroll brings an element out from under the
         stack, so the stack moves to the other edge while such an element has the focus. --}}
    x-bind:data-wk-toast-yield="yieldEdge"
    {{-- Kept reachable behind an open modal dialog, which makes the rest of the page inert:
         a toast raised while a dialog is open is still announced, and its controls still
         answer. --}}
    data-wk-toast-region
    {{ $attributes->merge(['style' => $offsetStyle])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$containerClasses, $positionClasses])) }}
    {{-- Only with a name: an interpolated caller value can arrive empty (`filled()` above,
         and `CallerName` drops a blank one), and `role="region"` with an empty accessible
         name is not exposed as a landmark at all — which would leave the worst of the
         three outcomes. (The helper and this component's `$filled` prop share a spelling
         and nothing else — PHP keeps function and variable names apart.) --}}
    @if((string) $regionName !== '') @unless(\Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'role')) role="region" @endunless {{ $regionName }} @endif
    {{-- Where the reader came from. Dismissing the last toast empties the stack,
         and without this focus would drop to <body> — the page's top, not the
         place the reader left. `focusin` bubbles, so one listener on the region
         covers every card in it. --}}
    @focusin="noteFocusOrigin($event)"
>
    {{-- The announcement, separated from the toast that caused it.

         A live region must exist before the text it announces — an element created
         together with its message is a new node, not a region that changed, and
         assistive technology says nothing. The per-toast binding this replaces had
         never announced a single toast.

         Two regions rather than one, because urgency belongs to the region: an
         aria-live value that flips on an existing region is not reliably re-read.
         They are visually hidden and carry no role, so they add nothing to the
         visible stack. --}}
    <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="politeMessage"></div>
    <div class="sr-only" aria-live="assertive" aria-atomic="true" x-text="assertiveMessage"></div>

    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:enter="transition ease-out duration-[var(--transition-wk-duration)]"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-[var(--transition-wk-duration)]"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0 translate-y-2"
            {{-- No live role and no aria-live on the toast itself.

                 Not just aria-live: `role="alert"` carries an implicit
                 `aria-live="assertive"`, so leaving the role here would put the
                 element back in the announcement path — created inside x-for
                 together with its text, which announces nothing, while the regions
                 above announce correctly. Best case that is dead markup; worst case
                 an assistive technology reads both and the user hears it twice.

                 The visible toast is content. It is reachable and readable like any
                 other content; the transient announcement is the region's job.

                 focusin/focusout alongside mouseenter/mouseleave — a keyboard user
                 who tabs to a toast's action watched it disappear mid-reach, because
                 only the pointer paused the auto-dismiss. Each binding names its
                 reason, so the pointer leaving does not restart a countdown the focus
                 still holds, nor the focus leaving one the pointer holds. --}}
            {{-- A stable hook for the toast element, which carries no live role of
                 its own and would otherwise have nothing to be selected by. --}}
            data-wk-toast
            {{-- The id as well as the flag: dismissing a toast removes the button
                 that was pressed, and `remove()` has to be able to tell which card
                 the focus it is about to strand was sitting in. The valueless
                 attribute above stays what everything selects on. --}}
            :data-wk-toast-id="toast.id"
            :data-intent="['success','warning','danger'].includes(toast.variant) ? toast.variant : 'info'"
            @mouseenter="pause(toast.id, 'pointer')"
            @mouseleave="resume(toast.id, 'pointer')"
            @focusin="pause(toast.id, 'focus')"
            @focusout="resume(toast.id, 'focus')"
            :class="[
                {{ \Pushery\WireKit\Support\AlpinePayload::string($toastClasses) }},
                toast.variant === 'success' ? {{ \Pushery\WireKit\Support\AlpinePayload::string(trim($variantMap['success']['border'].' '.$variantMap['success']['bg'].' '.$variantMap['success']['surface'])) }} : '',
                toast.variant === 'warning' ? {{ \Pushery\WireKit\Support\AlpinePayload::string(trim($variantMap['warning']['border'].' '.$variantMap['warning']['bg'].' '.$variantMap['warning']['surface'])) }} : '',
                toast.variant === 'danger' ? {{ \Pushery\WireKit\Support\AlpinePayload::string(trim($variantMap['danger']['border'].' '.$variantMap['danger']['bg'].' '.$variantMap['danger']['surface'])) }} : '',
                toast.variant === 'info' || !['success','warning','danger'].includes(toast.variant) ? {{ \Pushery\WireKit\Support\AlpinePayload::string(trim($variantMap['info']['border'].' '.$variantMap['info']['bg'].' '.$variantMap['info']['surface'])) }} : '',
            ]"
        >
            {{-- Variant icon. The icon, the title and the message bind their color as a list, as the
                 toast does above. An object holds each class once, and in the tinted style every
                 variant writes the title and the message in the same class, so an object would
                 keep only the last variant's condition and drop the class from the other three. A
                 list adds the classes whose condition holds, and takes away only those it added. --}}
            <div
                aria-hidden="true"
                class="shrink-0 mt-0.5"
                :class="[
                    toast.variant === 'success' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['success']['icon']) }} : '',
                    toast.variant === 'warning' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['warning']['icon']) }} : '',
                    toast.variant === 'danger' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['danger']['icon']) }} : '',
                    toast.variant === 'info' || !['success','warning','danger'].includes(toast.variant) ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['info']['icon']) }} : '',
                ]"
            >
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    {{-- SVG namespace gotcha: <template> elements inside <svg>
                         are not treated as HTML template elements (no .content
                         property). Alpine's x-if then fails with
                         "Cannot read properties of undefined (reading 'cloneNode')"
                         as soon as its condition holds, which here is the first
                         toast that matches, since this svg sits inside the toast
                         loop. A page with toasts:[] shows nothing wrong. <g x-show>
                         only toggles display: no template cloning, no
                         SVG-namespace pitfalls. --}}
                    <g x-show="toast.variant === 'success'">{!! $iconMap['success'] !!}</g>
                    <g x-show="toast.variant === 'warning'">{!! $iconMap['warning'] !!}</g>
                    <g x-show="toast.variant === 'danger'">{!! $iconMap['danger'] !!}</g>
                    <g x-show="toast.variant === 'info' || !['success','warning','danger'].includes(toast.variant)">{!! $iconMap['info'] !!}</g>
                </svg>
            </div>

            {{-- Content: title + message. `max-w-full` keeps the column's automatic minimum width, which
                 is its longest word, and caps it at the toast: a typed token with no break point, a file
                 name or an email address, breaks rather than widening the toast past the screen, and a
                 word does not break while a line of its own holds it. --}}
            <div class="flex-1 max-w-full [overflow-wrap:break-word]">
                <template x-if="toast.title">
                    <div
                        class="font-[number:var(--font-wk-heading-weight)]"
                        :class="[
                            toast.variant === 'success' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['success']['text']) }} : '',
                            toast.variant === 'warning' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['warning']['text']) }} : '',
                            toast.variant === 'danger' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['danger']['text']) }} : '',
                            toast.variant === 'info' || !['success','warning','danger'].includes(toast.variant) ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['info']['text']) }} : '',
                        ]"
                        x-text="toast.title"
                    ></div>
                </template>
                <div
                    :class="[
                        toast.variant === 'success' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['success']['muted']) }} : '',
                        toast.variant === 'warning' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['warning']['muted']) }} : '',
                        toast.variant === 'danger' ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['danger']['muted']) }} : '',
                        toast.variant === 'info' || !['success','warning','danger'].includes(toast.variant) ? {{ \Pushery\WireKit\Support\AlpinePayload::string($variantMap['info']['muted']) }} : '',
                    ]"
                    x-text="toast.message"
                ></div>
            </div>

            {{-- Dismiss button --}}
            <button
                type="button"
                @click="remove(toast.id)"
                aria-label="{{ __('wirekit::Dismiss notification') }}"
                class="wk-touch-target shrink-0 p-[var(--space-wk-xs)] -m-1 cursor-pointer rounded-[var(--radius-wk-sm)] {{ $filled ? 'text-current hover:bg-[color-mix(in_srgb,currentColor_15%,transparent)]' : 'text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)]' }} focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
    </template>
</div>
