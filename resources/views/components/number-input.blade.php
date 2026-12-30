{{-- optimistic-ui: supported
     Half of this control is discrete and half is free text, and the two halves
     want opposite things from an undo. The steppers are the easy case: +1 is a
     discrete mutation and the previous number is the server's. The field is not
     — a number typed into it is the reader's work.

     Both take the `failure: 'keep'` exit, and that is a deliberate
     decision rather than a shortcut. Splitting them was the obvious idea and the
     wrong one: a value typed while a stepper's request is in flight would be
     overwritten by that request's rollback, so a per-trigger exit makes safety
     depend on timing. `keep` guarantees structurally that nothing typed is ever
     destroyed. The price is visible and announced — a refused stepper step stays
     on screen and says it was not saved, rather than springing back. --}}
@props([
    // The Livewire method to call when the value should be shown before the
    // server has agreed to it. A refusal keeps what is there — see the note
    // above for why that holds for the steppers too.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer carries that: it spreads `args` into the call.
    'optimisticArgs' => [],
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out.
    'announceError' => null,
    'label' => null,
    // Render the label sr-only (kept as the field's accessible name) — for a
    // compact stepper in a toolbar or a table cell, where the stacked visible
    // label costs a second line the layout does not have. The real <label for="…">
    // stays in the DOM, so the name survives. Mirrors input / select / textarea /
    // combobox.
    'hideLabel' => false,
    // The names of the − and + buttons, for a field around them that words them better than
    // "Decrease" and "Increase" with the label, as a cart line says "Decrease the quantity of …".
    // Without them the buttons are named from the label.
    'decreaseLabel' => null,
    'increaseLabel' => null,
    // What − does at `min`, where it is otherwise disabled: the name of an event it dispatches
    // instead of stepping, as a cart line asks there whether the line goes. With it, − keeps its
    // place at the bound, takes `minActionLabel` as its name and draws `minActionIcon`, an icon
    // alias. Null keeps − disabled at `min`.
    'minAction' => null,
    'minActionLabel' => null,
    'minActionIcon' => null,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    'size' => config('wirekit.components.number-input.size', 'md'),
    'min' => null,
    'max' => null,
    'step' => config('wirekit.components.number-input.step', 1),
    'prefix' => null,
    'suffix' => null,
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the field takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = \Pushery\WireKit\Support\BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'number-input', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'number-input');

    // The steppers change the field's value, so they are out of use while the field is:
    // disabled, or read-only, where the native spinner does not step either. Rendered for the
    // first paint; once Alpine runs, the bindings read the field itself (`locked`).
    $fieldLocked = $attributes->has('disabled') || $attributes->has('readonly');

    // Same trap one level in: an unbound `hideLabel="false"` reaches here as the
    // truthy string 'false' and would hide the label the call site asked to show.
    $hideLabel = BooleanProp::from($hideLabel, false, 'number-input', 'hideLabel');

    // The bounds, the step and the start value stand in the x-data object as bare numbers, so each
    // is read as a number first. A value from a request, such as `old('qty')`, is text, and text
    // written there unquoted would run as an expression; one that holds no number takes the
    // default, as on slider.
    $min = \Pushery\WireKit\Support\NumericProp::orNull($min, 'number-input', 'min');
    $max = \Pushery\WireKit\Support\NumericProp::orNull($max, 'number-input', 'max');
    // Bounds the wrong way round would leave the control no travel; read as written they say
    // "between these two", so they change places, as two days do in a calendar.
    [$min, $max] = \Pushery\WireKit\Support\NumericProp::ordered($min, $max);
    $step = \Pushery\WireKit\Support\NumericProp::positive($step, \Pushery\WireKit\Support\NumericProp::positive(config('wirekit.components.number-input.step', 1), 1), 'number-input', 'step');
    $startValue = \Pushery\WireKit\Support\NumericProp::from($attributes->get('value'), $min ?? 0);

    // The field is as wide as the longest number it takes (Support\NumberFieldWidth), and one
    // character more for its borders and the caret, counted in advances of the digit zero: the one
    // the font stylesheet declares, which Chromium needs since it gives the bundled Inter Regular a
    // `ch` of 0, and `ch` beside it, which grows where a text zoom draws the digits larger and leaves
    // em and rem. It is 4rem at least, the width it has at the type the kit ships for up to five
    // digits, and sixteen characters at most. Each width is a class of its own, written out, since
    // the stylesheet holds only the classes the views name.
    $fieldWidth = match (min(max(\Pushery\WireKit\Support\NumberFieldWidth::chars($min, $max, $step) + 1, 3), 16)) {
        3 => 'w-[max(4rem,calc(3*var(--ch-wk-sans,1ch)),3ch)]',
        4 => 'w-[max(4rem,calc(4*var(--ch-wk-sans,1ch)),4ch)]',
        5 => 'w-[max(4rem,calc(5*var(--ch-wk-sans,1ch)),5ch)]',
        6 => 'w-[max(4rem,calc(6*var(--ch-wk-sans,1ch)),6ch)]',
        7 => 'w-[max(4rem,calc(7*var(--ch-wk-sans,1ch)),7ch)]',
        8 => 'w-[max(4rem,calc(8*var(--ch-wk-sans,1ch)),8ch)]',
        9 => 'w-[max(4rem,calc(9*var(--ch-wk-sans,1ch)),9ch)]',
        10 => 'w-[max(4rem,calc(10*var(--ch-wk-sans,1ch)),10ch)]',
        11 => 'w-[max(4rem,calc(11*var(--ch-wk-sans,1ch)),11ch)]',
        12 => 'w-[max(4rem,calc(12*var(--ch-wk-sans,1ch)),12ch)]',
        13 => 'w-[max(4rem,calc(13*var(--ch-wk-sans,1ch)),13ch)]',
        14 => 'w-[max(4rem,calc(14*var(--ch-wk-sans,1ch)),14ch)]',
        15 => 'w-[max(4rem,calc(15*var(--ch-wk-sans,1ch)),15ch)]',
        default => 'w-[max(4rem,calc(16*var(--ch-wk-sans,1ch)),16ch)]',
    };

    // A value that is no finite number cannot be written as an attribute: PHP 8.5 warns when NAN or
    // INF is cast to text, and Laravel turns the warning into an exception. The field shows none, as
    // it does for any text a number field drops, and the steppers start from the default above.
    if (is_float($attributes->get('value')) && ! is_finite($attributes->get('value'))) {
        $attributes = $attributes->except('value');
    }


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('number-input', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('number-input', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A number field gives its value as text, and Livewire takes the server's echo of an `int` or
    // `float` property for a change and writes it over a newer value: a binding to one gets
    // `.number` and sends a number (Support\NumericModel).
    $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:input', 'x-on:blur', 'x-on:change']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // Auto-generate ID from name attribute
    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'number-input-'); // page-unique DOM id; see Support\DomId
    // Inside a field the label points at the id this control got: a second field with the same
    // name on the page gets `-2`, and pointed at the name its label named the first control.
    if ($wkField instanceof \Pushery\WireKit\Support\FieldControl) {
        $wkField->follow($id);
    }
    // An empty `name` renders none: the field is not meant to be submitted, as inline-edit's own
    // control is not. HTML does not allow an empty name, and a form skips a field without one.
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes) ?? $name;
    // Strip the caller's `id` and `name` from the bag: both are rendered explicitly
    // below, so leaving either in the bag emits a second, conflicting attribute on the
    // same element, which is invalid HTML the browser accepts silently by keeping the first.
    $attributes = $attributes->except(['id', 'name']);

    // A caller's `x-ref` belongs to the caller's component, and this one renders its own root
    // around the field, which would take it. The name moves to `x-wk-ref`, which registers
    // the field on the root above `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // Error detection: explicit prop or Laravel validation bag
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // Base input classes — same foundation as standard input
    $inputClasses = WireKit::resolveClasses('number-input', 'base', implode(' ', [
        // The field keeps its width in a narrow row; the prefix and suffix beside it give way.
        'block shrink-0 '.$fieldWidth,
        'font-[family-name:var(--font-wk-sans)]',
        'tracking-[var(--font-wk-letter-spacing)]',
        'bg-[var(--color-wk-bg-input)]',
        'text-[color:var(--color-wk-text)]',
        'text-center tabular-nums',
        'placeholder:text-[color:var(--color-wk-text-placeholder)]',
        // All four sides. The lines beside the field are the field's: a button at its bound is
        // disabled, and a disabled button fades with its opacity, which took the line between it
        // and the field along while the field stayed active. The buttons draw their outer sides only.
        'border-[length:var(--border-wk-width)]',
        'shadow-[var(--shadow-wk-sm)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        // The steppers sit flush on both sides, and the increase button comes after the field,
        // so it would be painted over the right side of the field's ring. A flex item takes a z-index
        // without a position: the focused field rises above both buttons, as a focused child of
        // `[data-wk-button-group]` does.
        'focus-visible:z-[1]',
        // A field marked `aria-invalid="true"` from outside, by a component that writes its
        // message elsewhere or by a check in the browser, draws the colors of `error` without a
        // message of its own; the steppers follow it below.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
        // Hide native spinner arrows
        '[appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none',
    ]), $scope);

    // Border color switches between normal and error state. The field draws all four sides,
    // and the stepper buttons sit flush against it with their outer three sides — see
    // $buttonBorderColor below for the matching error-aware color on those buttons.
    // The focus-ring color is chosen here as well: a second one in the base list would be
    // decided by the stylesheet's order, which put the resting ring over the error one.
    $stateClasses = $hasError
        ? 'border-[var(--color-wk-border-error)] focus-visible:ring-[var(--color-wk-danger-text)]'
        : 'border-[var(--color-wk-border-strong)] focus-visible:ring-[var(--color-wk-ring)]';

    // Size classes
    $sizeClasses = match ($size) {
        'sm' => 'h-[var(--size-wk-sm)] text-[length:var(--text-wk-sm)]',
        'lg' => 'h-[var(--size-wk-lg)] text-[length:var(--text-wk-lg)]',
        default => 'h-[var(--size-wk-md)] text-[length:var(--text-wk-md)]',
    };

    // Stepper button padding scales with size variant
    $buttonPadding = match ($size) {
        'sm' => 'px-[var(--padding-wk-x-xs)]',
        'lg' => 'px-[var(--padding-wk-x-md)]',
        default => 'px-[var(--padding-wk-x-sm)]',
    };

    // Stepper button border color — must match the input's state so the entire
    // stepper group looks like a single framed control. Without this, a
    // number-input in error state shows a red line only above and below the
    // middle <input> (because the buttons kept the neutral border), producing
    // a visually broken "gapped" frame.
    $buttonBorderColor = $hasError
        ? 'border-[var(--color-wk-border-error)]'
        : 'border-[var(--color-wk-border-strong)]';

    // Stepper button classes — shared for both decrease/increase
    $buttonClasses = implode(' ', [
        // A stepper keeps its size in a narrow row, so it never drops below its target size.
        'inline-flex shrink-0 items-center justify-center',
        'bg-[var(--color-wk-bg-subtle)]',
        'text-[color:var(--color-wk-text-muted)]',
        // Top and bottom here, the outer side on each button below: the side toward the field
        // is the field's own line.
        'border-y-[length:var(--border-wk-width)]',
        $buttonBorderColor,
        // And the color of `error` when the field carries `aria-invalid="true"` from outside, so the
        // frame stays one color all around.
        'group-has-[[aria-invalid=true]]/wk-number:border-[var(--color-wk-border-error)]',
        'hover:bg-[var(--color-wk-bg-active)]',
        'hover:text-[color:var(--color-wk-text)]',
        'cursor-pointer',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        'disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed',
    ]);

    /*
     * The stepper's weld, in logical corners.
     *
     * Flexbox lays this row out in reading order, so under `dir="rtl"` the decrease button
     * moves to the visual right. Written physically, its `rounded-l-` kept rounding the left
     * corners — which inverts the weld exactly: two square ends on the outside, two rounded
     * notches meeting at the seam in the middle.
     *
     * `button-group` answers the same question logically already, in `dist/wirekit.css` via
     * `border-start-start-radius` and friends, and its docs page promises "RTL mirrors for
     * free". Two components of one package were answering it two ways, and one of them was
     * making that promise.
     *
     * The names are start and end rather than left and right on purpose: a variable called
     * `$radiusLeft` teaches the physical reading back to whoever edits this next.
     */
    $radiusStart = match ($size) {
        'sm' => 'rounded-s-[var(--radius-wk-sm)]',
        'lg' => 'rounded-s-[var(--radius-wk-md)]',
        default => 'rounded-s-[var(--radius-wk-md)]',
    };
    $radiusEnd = match ($size) {
        'sm' => 'rounded-e-[var(--radius-wk-sm)]',
        'lg' => 'rounded-e-[var(--radius-wk-md)]',
        default => 'rounded-e-[var(--radius-wk-md)]',
    };

    // Whether the caller gave a prefix or a suffix. `0` is one, and a test of its truthiness would
    // drop it; an empty string or `false` is none.
    $hasPrefix = ! in_array($prefix, [null, false, ''], true);
    $hasSuffix = ! in_array($suffix, [null, false, ''], true);
    // The whole text of a prefix or suffix, for the title of the span that cuts it with an
    // ellipsis in a row too narrow for all of it, or under a reader's wider text spacing.
    $prefixWhole = $hasPrefix ? \Pushery\WireKit\Support\SlotContent::textOf($prefix) : '';
    $suffixWhole = $hasSuffix ? \Pushery\WireKit\Support\SlotContent::textOf($suffix) : '';

    // Build aria-describedby from hint + error
    $describedBy = trim(($hint && !$hasError ? $id . '-hint' : '') . ' ' . ($hasError ? $id . '-error' : ''));
    // What leaving the field did to a typed value, read again whenever the field is focused.
    // The region is always present and empty until something was changed, so the reference
    // always resolves. The text before and after the value belongs to it (a currency, a unit),
    // so it describes the field next, before the field's message.
    $describedBy = trim(implode(' ', array_filter([
        $id.'-adjusted',
        $hasPrefix ? $id.'-prefix' : '',
        $hasSuffix ? $id.'-suffix' : '',
        $describedBy,
    ], static fn (string $part): bool => $part !== '')));
    // A caller's aria-describedby joins this list, because the control is what it describes
    // and an attribute is written once: the parser keeps the first copy of a duplicate. Own
    // ids first, then the caller's.
    $describedBy = trim($describedBy.' '.((string) $attributes->get('aria-describedby', '')));
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, (bool) $attributes->get('required', false));
    $describedBy = trim($describedBy.' '.($helpId ?? ''));

    // ── A caller's model on the field ────────────────────────────────────
    //
    // The stepper keeps its own value, seeded from `value` and otherwise from `min`. With a
    // `wire:model` (or an Alpine `x-model`) on the field, that value and the bound one are two
    // models of one input, and they could disagree from the first render on: the field showing
    // the minimum while the component holds the bound value, so that an untouched submit applies
    // a number nobody saw. The bound model therefore owns the field, and the stepper's value
    // only mirrors it.
    //
    // The model stays on the input rather than moving to the wrapper: Livewire debounces
    // `.live` only on a real input, and a `.blur` bound to a wrapper never fires.
    $boundModel = $attributes->whereStartsWith(['wire:model', 'x-model'])->isNotEmpty();

    // Inside this root `.parent` would still find this component's names, so the caller's `x-model`
    // reaches the field as `x-wk-model`, read above the root, which marks the boundary
    // (CallerModel::onField()).
    $attributes = \Pushery\WireKit\Support\CallerModel::onField($attributes);
    $modelScope = \Pushery\WireKit\Support\CallerModel::binds($attributes);

    // Stepper accessible names — scoped to the field whenever it has a label.
    //
    // Taking the buttons out of the tab order (below) does not take them out of
    // the accessibility tree: a screen reader reading the page in browse mode
    // still meets every one of them. An order form with three quantity fields
    // therefore offered six controls called "Decrease" and "Increase", six names
    // that say nothing about which number they move. The label the caller already
    // passes is the only thing that tells them apart, so it becomes part of the
    // name. Voice control reads the same string, and "Decrease Quantity" is what
    // a person would say out loud.
    //
    // A parameterized key rather than concatenation, because the word order is
    // not the same in every language the catalog ships: German and Dutch put the
    // field first. Without a label there is nothing to scope to, and the bare
    // wording stands. A field named by the caller's `aria-label` instead of `label` is
    // named all the same, and its buttons take that name.
    // The text of the label, markup read as its text: it goes into the stepper buttons' names.
    $stepperField = is_string($label) || $label instanceof \Stringable ? \Pushery\WireKit\Support\SlotContent::textOf($label) : '';
    if ($stepperField === '') {
        $stepperField = trim((string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'));
    }
    $decreaseLabel = filled($decreaseLabel) ? \Pushery\WireKit\Support\SlotContent::textOf($decreaseLabel) : ($stepperField !== ''
        ? __('wirekit::Decrease :field', ['field' => $stepperField])
        : __('wirekit::Decrease'));
    // What − does at `min`: an event of the caller's, dispatched where − is otherwise disabled.
    $hasMinAction = is_string($minAction) && trim($minAction) !== '';

    $increaseLabel = filled($increaseLabel) ? \Pushery\WireKit\Support\SlotContent::textOf($increaseLabel) : ($stepperField !== ''
        ? __('wirekit::Increase :field', ['field' => $stepperField])
        : __('wirekit::Increase'));
    // `bind` rather than `value`: the property already exists on the component
    // this layer nests inside — number-input is the case the factory's own
    // comment names, where declaring `value` here would shadow the parent's.
    //
    // `failure: 'keep'` for both halves. See the note at the top: a split exit
    // makes safety depend on whether the reader happened to be typing.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'value',
        'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
        'failure' => 'keep',
        'debug' => (bool) config('app.debug'),
        'mode' => 'reject',
        'messages' => [
            'pending' => __('wirekit::Saving'),
            'kept' => __('wirekit::Could not save. Your entry is still here.'),
        ],
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
    ]);

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($hasError) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

{{-- The stepper's arithmetic — precision snapping plus step-grid alignment —
     lives in resources/js/components/number-input.js. It cannot live here: an
     inline object literal cannot declare getters or methods under Alpine's CSP
     build, so under a strict policy both buttons rendered, looked enabled, and
     did nothing.

     The root is positioned so that what is visually hidden, a hidden label and
     the live regions, stays inside the field. Those parts are positioned
     absolutely, and without a positioned ancestor they sit against the page:
     outside any scroll container the field is placed in, and past its edge they
     widen the page, which a phone then scrolls sideways.

     The start value travels on `data-wk-server-value`, not in `x-data`, so the expression is the
     same for every value. A Livewire morph that changed it would start the component again, and
     the answer to a `wire:model.live` change would take away the sentence about a corrected
     value as it appeared. --}}
<div {{ $outerAttributes }}
    @if($inAlignedRow) data-wk-field @endif
    @class(['relative min-w-0', 'space-y-1.5' => $optimisticConfig === null || $inAlignedRow, 'flex flex-col gap-1.5' => $optimisticConfig !== null && ! $inAlignedRow])
    @if($callerRef !== '' || $modelScope) data-wk-ref-scope @endif
    data-wk-server-value="{{ $startValue }}"
    x-data="wirekitNumberInput({ min: {{ $min !== null ? $min : 'null' }}, max: {{ $max !== null ? $max : 'null' }}, step: {{ $step }}, bound: {{ $boundModel ? 'true' : 'false' }}, minAction: {{ \Pushery\WireKit\Support\AlpinePayload::from(is_string($minAction) && trim($minAction) !== '' ? trim($minAction) : null) }}, minActionLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from(filled($minActionLabel) ? \Pushery\WireKit\Support\SlotContent::textOf($minActionLabel) : '') }}, decreaseLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from($decreaseLabel) }}, adjusted: {{ \Pushery\WireKit\Support\AlpinePayload::from(['highest' => __('wirekit::Set to :value, the highest value allowed.'), 'lowest' => __('wirekit::Set to :value, the lowest value allowed.'), 'changed' => __('wirekit::Set to :value.')]) }}, locale: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\IcuLocale::tag()) }}, separators: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\LocalizedNumber::separators()) }} })"
>
@if($optimisticConfig)
    {{-- The layer nests inside the component that owns the value: a nested Alpine
         component reads and writes its parent's properties through `this`, never
         the reverse, so `bind: 'value'` only resolves this way round.

         `display: contents` keeps label, field and messages parts of the field's own
         layout, where a real box would make them one. A `space-y` stack reaches only the
         children of the element it is on, here this wrapper alone, which has no box to
         take a margin, so with the layer the field spaces its parts with a flex gap. In a
         row that lines its fields up the row's tracks space them, as without the layer. --}}
    <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
@endif
    @if($label)
        {{-- The asterisk flag is read from the bag rather than declared as a prop, deliberately:
             declaring it would pull `required` out of the bag, and the bag is what carries the
             attribute to the native control below. A bare `required` lands in the bag as
             `true`, so this reads it without consuming it. --}}
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id" :required="(bool) $attributes->get('required', false)" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track in a row that lines its fields up, held so that the field stays on
             the middle one: a label hidden from the eye is out of the flow. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{-- The field row and, once leaving the field changed a typed value, the sentence saying so
         (WCAG 3.3.1, 3.3.3). One element in the stack either way: the stack spaces every child
         but the last, so a line that appeared as a child of its own, or a template standing in
         for it, would move the spacing of every number field, changed or not. --}}
    <div>
    <div class="group/wk-number flex items-center">
        {{-- What leaving the field did, for a screen reader: present from the first render and
             empty, because a live region that arrives with its text announces nothing. It is
             out of flow, so the row keeps its layout. --}}
        <span id="{{ $id }}-adjusted" class="sr-only" role="status" x-text="adjustment"></span>
        {{-- Prefix — inline before the stepper group. In a row too narrow for all of it, the
             prefix and suffix are cut with an ellipsis, and the steppers and the field keep
             their size. Each carries its whole text in its title. --}}
        @if($hasPrefix)
            <span id="{{ $id }}-prefix" class="min-w-0 truncate pe-[var(--padding-wk-x-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]"@if($prefixWhole !== '') title="{{ $prefixWhole }}"@endif>{{ $prefix }}</span>
        @endif

        {{-- Decrease button — disabled at min boundary.

             `tabindex="-1"` on both steppers is the native model, not an
             omission. The browser's own spinner arrows — which this component
             hides and replaces a few lines up — are not tab stops either, and
             ArrowUp / ArrowDown on the field step to the same grid points these
             buttons do. Leaving them focusable cost a form of N quantity fields
             2N extra stops that duplicate a key the field already handles, and
             a stepper click while focus sits on the button announces nothing:
             the value changes inside the spinbutton the reader has just left.
             The one exception is − at `min` with an action of its own
             (`minAction`): ArrowDown stops at `min` and duplicates nothing
             there, so − takes a stop while it carries the action
             (`decreaseTabIndex`), or the keyboard could not reach it. --}}
        <button
            type="button"
            tabindex="-1"
            class="wk-touch-row {{ $buttonClasses }} border-s-[length:var(--border-wk-width)] {{ $buttonPadding }} {{ $radiusStart }} {{ $sizeClasses }}"
            aria-label="{{ $decreaseLabel }}"
            aria-controls="{{ $id }}"
            @if($fieldLocked) disabled aria-disabled="true" @endif
            :disabled="decreaseOff"
            :aria-disabled="decreaseOff"
            @if($hasMinAction) :aria-label="decreaseName" :tabindex="decreaseTabIndex" @endif
            @click="pressDecrease()"
        >
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" @if($hasMinAction) x-show="showsMinus" @endif><path d="M3 8h10" stroke="currentColor" stroke-width="2" fill="none"/></svg>
            {{-- At `min` with an action of its own, − draws that action's glyph in place of the
                 minus, and takes its name; everywhere else it steps. --}}
            @wirekitLast($hasMinAction && filled($minActionIcon))
                <span x-show="minActs" x-cloak class="inline-flex">
                    <x-wirekit::icon :name="$minActionIcon" size="sm" aria-hidden="true" />
                </span>
            @endwirekitLast
        </button>

        {{-- Number input. Unbound, x-model keeps Alpine state and the native input in sync.
             Bound, the caller's model owns the input and the state follows it. --}}
        <input
            type="number"
            id="{{ $id }}"
            @if($name !== '') name="{{ $name }}" @endif
            @if($boundModel)
                x-on:input="onTyped($event)"
                x-on:blur="clampInput()"
            @else
                x-model.number="value"
                x-on:input="onTyped($event)"
                x-on:blur="leaveField($event.target.value)"
            @endif
            @if($optimisticConfig)
                x-bind:aria-busy="isPending"
                {{-- `change`, not `input`: typing fires input per keystroke, and
                     the event that ends the input is leaving the field. The
                     steppers commit on their own, from the factory — one click is
                     already a finished decision. --}}
                x-on:change="run($event.target.value)"
            @endif
            @if($min !== null) min="{{ $min }}" @endif
            @if($max !== null) max="{{ $max }}" @endif
            step="{{ $step }}"
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if($fieldRequired) aria-required="true" @endif
            @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
            {{-- wk-field: 16px iOS-zoom floor on phones (dist/wirekit.css) --}}
            {{ $attributes->except('type')->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-field', $inputClasses, $stateClasses, $sizeClasses])) }}
        />

        {{-- Increase button — disabled at max boundary --}}
        <button
            type="button"
            tabindex="-1"
            class="wk-touch-row {{ $buttonClasses }} border-e-[length:var(--border-wk-width)] {{ $buttonPadding }} {{ $radiusEnd }} {{ $sizeClasses }}"
            aria-label="{{ $increaseLabel }}"
            aria-controls="{{ $id }}"
            @if($fieldLocked) disabled aria-disabled="true" @endif
            :disabled="atMax || locked"
            :aria-disabled="atMax || locked"
            @click="increase()"
        >
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor"><path d="M8 3v10M3 8h10" stroke="currentColor" stroke-width="2" fill="none"/></svg>
        </button>

        {{-- Suffix — inline after the stepper group --}}
        @wirekitLast($hasSuffix)
            <span id="{{ $id }}-suffix" class="min-w-0 truncate ps-[var(--padding-wk-x-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]"@if($suffixWhole !== '') title="{{ $suffixWhole }}"@endif>{{ $suffix }}</span>
        @endwirekitLast
    </div>
    {{-- The same sentence for the eye, there only while it says something. Hidden from
         assistive technology, which hears it from the region in the row. --}}
    <template x-if="adjustment">
        <p data-wk-prose-skip data-wk-number-adjusted aria-hidden="true" class="mt-1.5 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]" x-text="adjustment"></p>
    </template>
    </div>

    @php
        $errorShown = $hasError && $errorMessage;
    @endphp
    @if($errorAwaited || $errorShown)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. It comes first among the messages, and empty it takes
             no room and no track (see input). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $errorShown ? $errorMessage : '' }}</p>
    @endif
    @if($inAlignedRow && ! $errorShown && ! $hint)
        {{-- Nothing below the field, and the track still ends here, or the row's next field would
             be pulled up into it. --}}
        <span data-wk-field-part="message" aria-hidden="true"></span>
    @endif
    @if(! $errorShown && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif
@if($optimisticConfig)
        {{-- Rendered unconditionally and starting empty: a live region that
             arrives together with its text is a new node, and nothing is
             announced at all. --}}
        <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
    </div>
@endif
</div>
