{{-- optimistic-ui: candidate
     This was classified as supported once, and a rendered browser test refuted it
     the same day — which is what that test is for.

     A radio is a group control and this component is one element of it. Each
     radio would carry its own optimistic layer holding its own `value`
     attribute — not the group's selection — so there is nothing for a layer to
     roll back to: by the time any handler runs the browser has already
     deselected the sibling, and no per-element undo can put that back.

     It needs a group-level surface to bind to, and WireKit has none: radios here
     are standalone elements sharing a `name`. That is a real design step, not
     wiring, so it stays a candidate rather than shipping something that looks
     enabled and cannot roll back. --}}
@props([
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out.
    'announceError' => null,
    'label' => null,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    'value' => null,
    'size' => config('wirekit.components.radio.size', 'md'),
    // 'default' (inline control + label) or 'card' (the whole bordered card is the
    // clickable target and highlights when selected — the pricing-tier pattern).
    'variant' => config('wirekit.components.radio.variant', 'default'),
    // Take the surrounding field.set's group error, or decline it. A control that belongs to
    // the group but neither causes the rejection nor can resolve it says `:group-error="false"`
    // and is then neither announced as invalid nor described by the group's message.
    'groupError' => true,
    // Hold the busy state of one Livewire action, as a button does: while the action named here
    // is in flight the control is disabled (`wire:loading.attr` with `wire:target`), so a second
    // press cannot overtake the first, and an unrelated request leaves it alone.
    // `disable-on-loading` set to false marks it `aria-busy` instead and keeps the focus on it,
    // which a disabled control loses the moment it is disabled.
    'loadingTarget' => null,
    'disableOnLoading' => true,
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkFieldSet' => null, 'wkField' => null, 'requiredMark' => true, 'alignFields' => false])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // A list where the control takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and read as no value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'radio');

    // A boolean is written as `1` or `0`, which a binding to a `bool` reads back as that boolean;
    // written as text, `false` is empty and matches no property (Support\BooleanModel).
    if (is_bool($value)) {
        $value = $value ? '1' : '0';
    }

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkFieldSet', 'wk-field-set', 'wkField', 'wk-field', 'requiredMark', 'required-mark', 'alignFields', 'align-fields']);

    // In a row that lines its fields up (`row align-fields`), this control takes no part in the
    // tracks: its label stands beside it, not above. It stands on the control track whole, and
    // the marker centers it there, on the midline of the fields beside it. Not inside a `field`,
    // which takes the tracks for the control it wraps.
    $inAlignedRow = \Pushery\WireKit\Support\BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'radio', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'radio', ['checked']);


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('radio', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('radio', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A radio gives its value as text, and Livewire takes the server's echo of an `int` or `float`
    // property for a change and writes it over a newer choice: a binding to one gets `.number`
    // and sends a number (Support\NumericModel).
    $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);

    // A binding to a `bool` property gets `.boolean` and sends a boolean: the text "0" or "false"
    // would reach the server as text (Support\BooleanModel).
    $attributes = \Pushery\WireKit\Support\BooleanModel::boolean($attributes);

    // A radio button reads `1`, `0`, `true`, `false`, `yes`, `no`, `on` and `off` as booleans; any
    // other value is none, and a choice of it would be read as `true`.
    if ($value !== null) {
        \Pushery\WireKit\Support\BooleanModel::report(
            'radio',
            'value',
            $attributes,
            [\Pushery\WireKit\Support\NumericProp::text($value)],
            \Pushery\WireKit\Support\BooleanModel::READINGS,
            ':value="true" or :value="false" for a property of type bool',
        );
    }

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // `lang` names the language of the label's words, a language picker's "Deutsch" or "Français",
    // so it goes on the <label>, which holds the text and the field alike. On the field alone the
    // text kept the page's language and a screen reader said it in the page's voice (WCAG 3.1.2).
    $labelLang = \Pushery\WireKit\Support\LanguageTag::of($attributes->get('lang'));
    $attributes = $attributes->except('lang');

    // Size scale (aligned with toggle/checkbox): the circle + its inner accent dot
    // scale together. The dot lives inside the circle and is flex-centered by the
    // circle (items-center/justify-center), so it only needs a size — no left/top
    // offsets. (Absolute offsets relative to the label mis-centered the dot in the
    // `card` variant, whose label padding insets the circle.)
    $sizing = match ($size) {
        'sm' => ['box' => 'w-4 h-4', 'dot' => 'w-1.5 h-1.5'],
        'lg' => ['box' => 'w-6 h-6', 'dot' => 'w-2.5 h-2.5'],
        default => ['box' => 'w-5 h-5', 'dot' => 'w-2 h-2'],
    };

    // Where the circle stands beside the first line of its text: their middles meet, whichever of the
    // two is taller. The line is `leading-tight` of `--text-wk-md`, the size of the text block
    // below, so the circle steps down by half of what that line exceeds it, and the text by half of
    // what the circle exceeds its own line (`1lh`). A longer text keeps its first line beside the circle,
    // and content in the slot that keeps to the line's height, a swatch in an inline row before a
    // name for one, stands centered with it.
    $alignment = match ($size) {
        'sm' => ['box' => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1rem)_/_2))]', 'text' => 'pt-[max(0px,calc((1rem_-_1lh)_/_2))]'],
        'lg' => ['box' => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1.5rem)_/_2))]', 'text' => 'pt-[max(0px,calc((1.5rem_-_1lh)_/_2))]'],
        default => ['box' => 'mt-[max(0px,calc((var(--text-wk-md)_*_1.25_-_1.25rem)_/_2))]', 'text' => 'pt-[max(0px,calc((1.25rem_-_1lh)_/_2))]'],
    };

    $variantValue = match ($variant) {
        'default', 'card' => $variant,
        default => WireKit::validateProp('radio', 'variant', $variant, ['default', 'card']),
    };
    // Card variant: the <label> becomes a bordered card reacting to its inner input
    // via :has() — accent border + tinted surface when selected, focus ring on focus.
    // The inner dot, nested in the circle rather than a sibling of .peer, toggles on the input's
    // own state through its sibling: `.peer:checked ~ *` reaches it, and no :has() over the label
    // is asked to look for a checked input inside it.
    //
    // align-top on the default (inline-flex) label kills a sub-pixel layout shift on
    // toggle — see the matching note in checkbox.blade.php. The inline-flex label is
    // placed by its baseline; the dot flipping display none↔block re-rounds that
    // baseline on a 2× display and nudges the next row. align-top pins the label by
    // its top edge instead. The card variant is block-level `flex` and is unaffected.
    //
    // Routed through the class seam, like the checkbox's label: a scope or a personalization
    // reaches the label's display mode, gap and padding under `radio.label`. A card rings for a
    // radio the arrow keys reached as well, which WebKit does not count as `:focus-visible`: the
    // stylesheet draws that ring once for the page, on a card that carries `data-wk-arrow-ring`
    // (utils/arrow-focus.js).
    $labelClasses = WireKit::resolveClasses('radio', 'label', $variantValue === 'card'
        ? 'group flex items-start gap-[var(--gap-wk-md)] cursor-pointer relative w-full rounded-[var(--radius-wk-lg)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] transition-colors duration-[var(--transition-wk-duration)] has-[:checked]:border-[var(--color-wk-accent-text)] has-[:checked]:bg-[var(--color-wk-bg-hover)] has-[:focus-visible]:ring-[length:var(--ring-wk-width)] has-[:focus-visible]:ring-[var(--color-wk-ring)]'
        : 'group inline-flex items-start gap-[var(--gap-wk-sm)] cursor-pointer relative align-top', $scope);

    // The visible label text, under `radio.text` as on the checkbox: the surface a row layout
    // needs, where `min-w-0 flex-1` gives a trailing element the edge to sit against.
    $textClasses = WireKit::resolveClasses(
        'radio',
        'text',
        'text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)] select-none leading-tight '.$alignment['text'],
        $scope,
    );

    // A card's description under its name, and what stands at the end of its row (see $nameId
    // below), each under a block of its own.
    $descriptionClasses = WireKit::resolveClasses('radio', 'description', 'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]', $scope);
    $trailingClasses = WireKit::resolveClasses('radio', 'trailing', 'ms-auto shrink-0 self-center', $scope);

    // Whether the caller gave the radio a label. `0` is one, the first option of a score from 0
    // to 10, and a test of its truthiness would drop it with the radio's name; `null`, `false`
    // and an empty string are none. The text and its row read this.
    $hasLabel = ! in_array($label, [null, false, ''], true);

    // The default label is a row: a tap on its text selects the radio. `wk-choice-row` gives it a hit
    // area above and below its text under a coarse pointer, which moves nothing, so a phone keeps the
    // spacing a desk has, and on a `data-wk-touch` surface it makes the label a row of the touch
    // target with one line in the middle. It sits outside the class seam, so a personalization of
    // `radio.label` keeps it. A radio without a visible text is its circle alone, which answers a
    // finger through the hit area of `wk-touch-target`.
    // The condition is the one the text below renders under.
    $rowMarkers = $variantValue !== 'card' && $hasLabel ? 'wk-choice-row ' : '';
    // The hint and the error under a box with its label begin where the label does, the box's
    // width and the gap beside it in, so text that belongs to the label does not run under the
    // box. A card holds its hint inside.
    $messageIndent = $rowMarkers === '' ? '' : ' '.match ($size) {
        'sm' => 'ps-[calc(1rem+var(--gap-wk-sm))]',
        'lg' => 'ps-[calc(1.5rem+var(--gap-wk-sm))]',
        default => 'ps-[calc(1.25rem+var(--gap-wk-sm))]',
    };

    // Auto-generate ID: a radio set shares one `name` by definition, so the default
    // folds the value in — that part was always right and is unchanged.
    //
    // What it did not do is go through the page-unique registry the other fourteen
    // name-derived controls use, so two identical sets on one page (a filter bar and
    // the same filter inside a modal) still emitted the same ids. Radio's hint and
    // error ids derive from $id too, so the second set's aria-describedby pointed at
    // the first set's help text — the reader hears the wrong hint, and nothing looks
    // broken. The 2.20.0 changelog already promised "input, textarea, select and the
    // other name-derived controls", so this was a shipped claim the component did
    // not honor.
    //
    // The fallback for a null preferred id is DomId::unique's own counter; a second
    // one here would register a value that is unique by construction and never
    // collides, filling the registry for nothing.
    $nameAttr = $attributes->get('name');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf($nameAttr, $attributes);
    $defaultId = $nameAttr && $value !== null
        ? $nameAttr . '-' . \Illuminate\Support\Str::slug((string) $value)
        : $nameAttr;
    // An empty `name` renders none: the radio is not meant to be submitted, and HTML does not allow
    // an empty name. The bag is spread on the input, so the empty value leaves it here.
    if ($nameAttr === '') {
        $attributes = $attributes->except('name');
    }
    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $defaultId, 'radio-');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // The field.set around this radio, when there is one. A radio set shares one name, so a
    // bag entry under it belongs to the set: rendered by every radio it repeats once per option.
    $fieldGroup = $wkFieldSet instanceof \Pushery\WireKit\Support\FieldGroup ? $wkFieldSet : null;
    $groupOwnsBagEntry = ! $error && ($fieldGroup?->covers($errorName) ?? false);

    // Error detection: explicit prop or Laravel validation bag (grouped by name)
    $errorMessage = \Pushery\WireKit\Support\FieldError::message($groupOwnsBagEntry ? null : ($errors ?? null), $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && ! $groupOwnsBagEntry && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);
    // Whether this radio answers for the group's message. A group error can be true of some of
    // its controls; announced on one that cannot resolve it, the reader hears "invalid" and a
    // sentence that selecting it will not satisfy. `covers()` is not gated on this, so a
    // declining control does not start printing the group's message under itself.
    $groupError = BooleanProp::from($groupError, true, 'radio', 'groupError');
    $disableOnLoading = BooleanProp::from($disableOnLoading, true, 'radio', 'disableOnLoading');
    $loadingTarget = is_string($loadingTarget) && trim($loadingTarget) !== '' ? trim($loadingTarget) : null;
    $isInvalid = $hasError || ($groupError && ($fieldGroup?->isInvalid($errors ?? null) ?? false));

    // One description list for the control: its own message, the group's, then a caller's
    // aria-describedby. Written as separate attributes, the parser kept only the first copy,
    // so a caller's description was dropped or pushed the component's own out.
    $describedBy = \Pushery\WireKit\Support\FieldGroup::describedBy(
        $fieldGroup,
        $errors ?? null,
        $hasError ? $id.'-error' : null,
        $hint ? $id.'-hint' : null,
        $attributes->get('aria-describedby'),
        $groupError,
    );
    // The field's help, after its own messages: what the field is for (partials/field-help).
    // Only with a label to stand beside, which is also where its hidden copy is rendered.
    $helpLabel = (string) ($label ?? '');
    $helpId = filled($help) && $helpLabel !== '' ? $id.'-help' : null;
    // Markup a caller puts after the label and its help, in their row (partials/label-after).
    $hasLabelAfter = \Pushery\WireKit\Support\SlotContent::given($labelAfter ?? null);
    // The control sits inside the label, so the row around it stands whenever the slot is passed,
    // filled or not: a mark that comes and goes between two renders then leaves the markup around
    // the control as it was.
    $labelAfterGiven = isset($labelAfter);
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, (bool) $attributes->get('required', false));
    $describedBy = trim(($describedBy ?? '').' '.($helpId ?? '')) ?: null;

    // A card holds what describes its option inside its frame: the hint under the name, and
    // `trailing` at the end of the row, for a logo, an image or a price. The frame is the <label>,
    // whose whole text would be the radio's name, so with either of them the radio takes its name
    // from the label's text alone, through `aria-labelledby`, unless the caller names it.
    $cardHint = $variantValue === 'card' && filled($hint);
    $hasTrailing = \Pushery\WireKit\Support\SlotContent::given($trailing ?? null);
    if ($hasTrailing && $variantValue !== 'card') {
        \Pushery\WireKit\Support\StrictnessGate::reject('radio', 'trailing', 'a slot outside a card', 'the slot on a radio with variant="card"', 'not rendered');
        $hasTrailing = false;
    }
    $nameId = ($cardHint || $hasTrailing) && filled($label) && ! $attributes->has('aria-label') && ! $attributes->has('aria-labelledby')
        ? $id.'-label'
        : null;
    // The description stands in the card in every state, so it describes the option beside an
    // error as well, after it.
    if ($cardHint && $hasError) {
        $describedBy = trim(($describedBy ?? '').' '.$id.'-hint');
    }

    // Visual circle — sibling of the peer input, reacts via peer-checked/focus/disabled
    // The hit-area reserve, on the box rather than the label: the label is the box plus
    // its text, so an area centered on it sits over the words instead of over the control.
    // Not in the `card` variant — there the label is the target, already bordered and
    // full-width, and a 2.75rem area hung off the 20px box inside it reaches past the
    // card's own edge, so a tap in the gap between two stacked cards lands on the upper
    // one. Same split, and the same reasoning, as `checkbox.blade.php`.
    // The marker is set in front of the resolved block rather than inside it, so a
    // personalization of the block keeps the hit area.
    $boxClasses = ($variantValue === 'card' ? '' : 'wk-touch-target ').WireKit::resolveClasses('radio', 'base', implode(' ', [
        'relative inline-flex items-center justify-center shrink-0',
        $sizing['box'],
        $alignment['box'],
        'rounded-full',
        'border-[length:var(--border-wk-width)]',
        // One border color for the state, chosen here rather than appended afterwards: an error
        // class added after the block lost to the resting one, because both are single classes
        // and the stylesheet sorts `-error` before `-strong`, so an invalid box stayed gray. The
        // hover border belongs to the resting state only, for the same reason the fields' does.
        $isInvalid
            ? 'border-[var(--color-wk-border-error)]'
            : 'border-[var(--color-wk-border-strong)] peer-hover:border-[var(--color-wk-border-strong-hover)]',
        'bg-[var(--color-wk-bg-input)]',
        'peer-checked:border-[var(--color-wk-accent-text)]',
        // A selected radio keeps its accent ring under the pointer. The hover border above is a
        // later rule of the same specificity, so on its own it turned the ring of a selected radio
        // gray, and the circle that marks "this one" did so only while the pointer was elsewhere.
        // The compound variant outranks it exactly when both states hold, as in checkbox.
        'peer-checked:peer-hover:border-[var(--color-wk-accent-text)]',
        'peer-focus-visible:ring-[length:var(--ring-wk-width)]',
        'peer-focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'peer-focus-visible:ring-[var(--color-wk-ring)]',
        'peer-focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        // A radio the arrow keys reached rings the same: WebKit does not count that focus as
        // `:focus-visible`, the scripts mark the page while it lasts, and the stylesheet draws the
        // ring on the `wk-choice-frame` of a focused radio under the mark (utils/arrow-focus.js).
        'peer-disabled:opacity-[var(--opacity-wk-disabled)]',
        'peer-disabled:cursor-not-allowed',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
    ]), $scope);

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($isInvalid) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

{{-- `data-wk-choice` marks a radio whose label is a row, which the stylesheet reads in a field
     set: under a coarse pointer the hit areas of two such rows meet halfway between them, and on a
     touch surface the two rows need no gap. --}}
<div {{ $outerAttributes }} @if($rowMarkers !== '') data-wk-choice @endif @if($inAlignedRow) data-wk-label-beside @endif class="space-y-1.5 min-w-0">
    {{-- With help, the label shares a row with its button, which may not sit inside the
         label: it would become part of the control's name. --}}
    @if($helpId || $labelAfterGiven)
    <div data-wk-label-row class="{{ $labelAfterGiven ? 'flex flex-wrap items-center gap-x-[var(--gap-wk-sm)] gap-y-[var(--gap-wk-xs)]' : 'flex items-center gap-[var(--gap-wk-xs)]' }}">@if($labelAfterGiven)<span class="{{ $variantValue === 'card' ? 'inline-flex min-w-0 flex-1 items-center gap-[var(--gap-wk-xs)]' : 'inline-flex min-w-0 items-center gap-[var(--gap-wk-xs)]' }}">@endif
    @endif
    <label for="{{ $id }}" @if($labelLang !== null && $labelLang !== '') lang="{{ $labelLang }}" @endif @if($variantValue === 'card') data-wk-arrow-ring @endif class="{{ $rowMarkers }}{{ $labelClasses }}">
        {{-- Native radio input — visually hidden but accessible + Livewire wire:model compatible --}}
        <input
            type="radio"
            id="{{ $id }}"
            @if($value !== null) value="{{ $value }}" @endif
            @if($isInvalid) aria-invalid="true" @endif
            @if($nameId !== null) aria-labelledby="{{ $nameId }}" @endif
            @if($describedBy !== null) aria-describedby="{{ $describedBy }}" @endif
            @if($fieldRequired) aria-required="true" @endif
            {{-- `peer sr-only` rides the bag rather than sitting beside it: hardcoded, a
                 caller's own class became a second class attribute and the browser kept only
                 this one. --}}
            {{-- The busy state of the one action `loading-target` names, as on a button. --}}
            @if($loadingTarget !== null) wire:loading.attr="{{ $disableOnLoading ? 'disabled' : 'aria-busy' }}" wire:target="{{ $loadingTarget }}" @endif
            {{ $attributes->except('type')->except(['id', 'aria-describedby'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['peer', 'sr-only'])) }}
        />

        {{-- Visual circle — sibling of .peer, consumes peer-checked border. The
             inner accent dot is nested here and flex-centered by the circle's
             items-center/justify-center, so it stays centered in both the default
             and card variants. It toggles on the input's state through the
             circle, its sibling (`.peer:checked ~ *`): peer-checked reaches only
             the circle itself, whose border uses it. --}}
        {{-- `wk-choice-frame` marks the element whose edge is the control, outside the resolved block so a
             personalization keeps it. Under a preset whose border width is 0px the edge is gone, and
             `.wk-choice-frame { --border-wk-width: 1px; }` in the application's stylesheet brings it back. --}}
        <span class="wk-choice-frame {{ $boxClasses }}" aria-hidden="true">
            {{-- `wk-radio-dot` is the marker the stylesheet's forced-colors rule selects: the
                 dot's fill is the selected state, and a background is the one paint that
                 mode takes away — so selected and empty render identically without it. --}}
            <span class="wk-radio-dot hidden [.peer:checked~*_&]:block pointer-events-none {{ $sizing['dot'] }} rounded-full bg-[var(--color-wk-accent-text)]"></span>
        </span>

@php
    // Read, not consumed: a declared `required` prop would take the attribute out of the bag,
    // and the bag is what delivers it to the native control. A bare `required` arrives as
    // `true`.
    // The asterisk goes where the control's own `requiredMark` or the form around it leaves it
    // out; the control stays required through the bag either way.
    $wkRequiredMarker = (bool) $attributes->get('required', false) && \Pushery\WireKit\Support\BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], true), true);
@endphp
        {{-- A card with a description holds the name above it in one column. Each branch holds its
             whole element: one that opened the column and left it to a later branch to close would
             leave Livewire's markers of the first block inside the column. --}}
        @if($cardHint)
        <span class="flex min-w-0 flex-1 flex-col gap-[var(--gap-wk-xs)]">
            @if($hasLabel)
                <span class="wk-choice-text [overflow-wrap:anywhere] {{ $textClasses }}"@if($nameId !== null) id="{{ $nameId }}"@endif>{{ $label }}@wirekitLast($wkRequiredMarker)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span>@endwirekitLast</span>
            @endif
            <span data-wk-choice-description id="{{ $id }}-hint" class="[overflow-wrap:anywhere] {{ $descriptionClasses }}">{{ $hint }}</span>
        </span>
        @elseif($hasLabel)
            <span class="wk-choice-text [overflow-wrap:anywhere] {{ $textClasses }}"@if($nameId !== null) id="{{ $nameId }}"@endif>{{ $label }}@wirekitLast($wkRequiredMarker)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span>@endwirekitLast</span>
        @endif
        @wirekitLast($hasTrailing)
            <span data-wk-choice-trailing class="{{ $trailingClasses }}">{{ $trailing }}</span>
        @endwirekitLast
    </label>
    @if($helpId || $labelAfterGiven)
        @if($helpId)
            @include('wirekit::components.partials.field-help', ['helpText' => $help, 'helpName' => $helpLabel, 'helpId' => $helpId, 'helpButton' => true, 'helpField' => (string) ($nameAttr ?? $id)])
        @endif
        @if($labelAfterGiven)</span>@if($hasLabelAfter)@include('wirekit::components.partials.label-after', ['labelAfter' => $labelAfter])@endif @endif
    </div>
    @endif

    {{-- Error message or hint text. A card's hint stands inside the card, as its description. --}}
    @php
        // The message stands last, after the field and every part with a state of its own, so it
        // is an echo rather than a block and Livewire writes no morph markers around it. It is
        // built right before the echo, so it runs on the path and in the scope the echo does.
        $errorShown = $hasError && $errorMessage;
        // With `announce-error` the error paragraph stands from the first render, empty while there is
        // no error, so a message a Livewire update brings changes a live region the page already has
        // and is announced. Empty, it takes no room (`data-wk-field-error`, dist/wirekit.css).
        $messagePart = new \Illuminate\Support\HtmlString(
            ($errorAwaited || $errorShown ? '<p data-wk-prose-skip data-wk-field-error id="'.e($id).'-error" '.($announceError ? ' aria-live="polite" aria-atomic="true" ' : '').' class="'.e(\Pushery\WireKit\Support\CompactClasses::map('[overflow-wrap:break-word] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]'.$messageIndent)).'">'.($errorShown ? e($errorMessage) : '').'</p>' : '')
            .($errorShown ? '' : ($hint && ! $cardHint ? new \Illuminate\Support\HtmlString('<p data-wk-prose-skip id="'.e($id).'-hint" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('[overflow-wrap:break-word] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]'.$messageIndent)).'">'.e($hint).'</p>') : ''))
        );
    @endphp
    {{ $messagePart }}
</div>
