{{-- optimistic-ui: supported
     A value stream commits at an event, never a timer, and `_endDrag()` is one (it also
     ends on pointercancel, so no listener outlives a canceled drag).

     This control is mixed. The plane, the hue strip and the swatches are discrete picks
     whose previous value belongs to the server, so an undo there costs nothing. **The hex
     field is typed**, and a rollback may never delete what the user wrote: a value typed
     into the field while a drag's request is in flight would be overwritten by that
     request's rollback. `failure: 'keep'` never rolls back, so nothing typed can be
     destroyed. The price is that a refused color stays on screen and says it was not
     saved, which the reader can act on: the previous color is one click away in recents.

     The layer wraps this component instead of nesting inside it, because the value is
     derived. With `h`/`s`/`v`/`a` and `formattedValue` computed from them there is no
     single writable property to bind, so the layer holds the value and the component
     hands it up through `run()`. A child reaches its parent, never the reverse, which
     puts the layer on the outside.

     The commit boundary is `_commitRecent()`, not `_sync(true)`: two of the four settled
     paths (`pickColor`, `eyedropper`) call `_commitRecent()` directly and never pass
     through `_sync(true)`, so a hook there would leave a swatch click uncommitted with
     nothing failing. `_commitRecent()` is where a color is settled in all four cases,
     which is why a color lands in "recents" there and nowhere else. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade would fold
    // it into the bag and it would land on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk.
    'required' => false,
    // The Livewire method to call once a color is settled — a released drag, a
    // swatch, an arrow-key nudge. A refusal keeps the color and says it was not
    // saved: the hex field is typed, and a rollback may never delete what the
    // reader wrote. See the note at the top of this file.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer spreads `args` into the call.
    'optimisticArgs' => [],
    'name' => null,
    'id' => null,
    // `error` and `hint` are declared: undeclared, `:error="$errors->first('brand_color')"`
    // would land in the attribute bag and render as `error="…"` on the native
    // `<input type="color">` — invalid HTML carrying a validation message the reader is
    // never shown.
    //
    // No `label` prop comes with them, deliberately. The accessible name here is the
    // default slot (rendered `sr-only` beside the swatch, documented on the component
    // page and sanctioned in the accessibility rules), and a second naming path would
    // give the component two ways to be named with nothing deciding between them.
    'error' => null,
    'hint' => null,
    // Whether the error paragraph announces itself. Same precedence chain as every
    // sibling control: explicit prop > the enclosing form's @aware value > config.
    'announceError' => null,
    'value' => '#000000',
    'size' => config('wirekit.components.color-picker.size', 'md'),
    'showValue' => true,
    'disabled' => false,
    // Popover mode — a from-scratch HSV picker (SV plane + hue + alpha + format
    // input + swatches + eyedropper + copy + recents). Default false renders the
    // native <input type="color">. Boolean flag (not a `mode`
    // prop) per the prop-naming convention — same call the date-picker `range` made.
    'popover' => false,
    'format' => config('wirekit.components.color-picker.format', 'hex'), // hex | rgb | hsl | oklch
    // Popover mode only: on touch-primary devices (pointer: coarse) open the
    // platform's native color sheet instead of the custom panel — the same
    // dialog the default (non-popover) variant gets for free. Opt-in; desktop
    // pointers always get the popover.
    'nativeOnMobile' => config('wirekit.components.color-picker.native-on-mobile', false),
    'withAlpha' => true,
    'withEyedropper' => true,
    // Popover mode only: render a "clear" (no color) button that empties the
    // bound form value. The native <input type="color"> cannot represent an
    // empty value (HTML coerces it to #000000), so this is popover-only. Off by
    // default — "no color" is rarely a valid state on a color control.
    'withClear' => false,
    'withRecents' => true,
    'presets' => [],
    'recentsKey' => null,
    // Whether the panel waits out of the page until it is first needed: the pointer or the focus on
    // the picker, or the panel opening. The default comes from the configuration
    // (`components.color-picker.lazy`).
    'lazy' => config('wirekit.components.color-picker.lazy', false),
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // A list where the control takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and read as no value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'color-picker');

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $showValue = BooleanProp::from($showValue, true, 'color-picker', 'showValue');
    $disabled = BooleanProp::from($disabled, false, 'color-picker', 'disabled');
    $popover = BooleanProp::from($popover, false, 'color-picker', 'popover');
    $withAlpha = BooleanProp::from($withAlpha, true, 'color-picker', 'withAlpha');
    $withEyedropper = BooleanProp::from($withEyedropper, true, 'color-picker', 'withEyedropper');
    $withClear = BooleanProp::from($withClear, false, 'color-picker', 'withClear');
    $withRecents = BooleanProp::from($withRecents, true, 'color-picker', 'withRecents');
    // Same contract, different spelling of the default: a `config()` fallback is as much a
    // boolean declaration as a literal, and the switch decides whether a touch device gets
    // the native color panel or this one.
    $nativeOnMobile = BooleanProp::from($nativeOnMobile, false, 'color-picker', 'nativeOnMobile');
    $required = BooleanProp::from($required, false, 'color-picker', 'required');

    // In popover mode the caller's bag lands on the element around the trigger, which cannot take
    // the focus, so a caller's `autofocus` goes to the trigger instead.
    $triggerAutofocus = $popover && \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);

    // A required color has no "no color" state, so the popover offers no button that empties
    // it. The popover's own field is a trigger button, where `aria-required` does not apply,
    // and the form value is a hidden field, where `required` does not apply: taking the way to
    // an empty value out is what keeps the requirement.
    if ($required) {
        $withClear = false;
    }

    use Illuminate\Support\Str;
    use Pushery\WireKit\WireKit;

    // `@aware` reads a value from the parent component, but — unlike `@props` — it does
    // not remove that key from the attribute bag, so written on the tag it survives into
    // `{{ $attributes }}` and renders as a stray HTML attribute. Blade accepts both
    // spellings, so both are dropped. Before the unknown-prop warning below, as in every
    // sibling control: the key is understood here, and warning about it would be noise.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('color-picker', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('color-picker', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@input', '@keydown.escape.window']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);

    // A caller's `x-ref` belongs to the caller's component, and the native field sits in a
    // root of ours, which would take it. The name moves to `x-wk-ref`, which registers the
    // field on the root above `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `x-model` reaches the field in either mode inside a root of ours, where `.parent`
    // would still find our names: each field takes it as `x-wk-model`, read above the outer
    // element, which marks the boundary (CallerModel::onField()).
    $modelScope = \Pushery\WireKit\Support\CallerModel::binds($attributes);
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');

    // A caller's `aria-label` names the control a reader operates: the native field a phone
    // gets, a trigger in the slot, or the default trigger, which otherwise takes a name built
    // from `name`. Read once here, so no element below reads the bag for it.
    $callerLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    // A caller's `aria-labelledby` names the control and wins over the component's own name, as
    // their `aria-label` does; on the wrapper it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    $triggerLabel = filled($callerLabel)
        ? $callerLabel
        : ($name ? __('wirekit:::name color', ['name' => Str::headline((string) $name)]) : __('wirekit::Color picker'));

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'color-picker', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    // Page-unique. The name still shapes the id — `name="brand"` is still `wk-color-brand`,
    // which is what makes it readable — but it goes through the deduper, so a second picker
    // bound to the same field (which is what a repeater row is) becomes `wk-color-brand-2`
    // instead of colliding, where the second one's `<label for>` would point at the first
    // one's input and a click on it would focus the wrong control.
    //
    // A random id for the nameless case would have the opposite problem: it changes on every
    // render, so a Livewire morph would break the association it had just made.
    // `DomId::unique` counts instead of randomizing, which survives one.
    $pickerId = \Pushery\WireKit\Support\DomId::unique($id ?? ($name ? 'wk-color-'.$name : null), 'wk-color-');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // Explicit prop or the Laravel validation bag, keyed by `name`. The read is
    // guarded on the name being there: `MessageBag::has(null)` falls through to
    // `any()`, so an unnamed picker would paint itself invalid the moment any
    // unrelated field on the page failed validation.
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf($name, $attributes);
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errorName ? ($errors ?? null) : null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `aria-invalid="true"` from the page marks the picker as its own error does, without a
    // message: the control a screen reader reaches carries the attribute, once, and the swatch
    // draws the border of the error. Taken out of the attributes, so neither the root of the
    // popover nor the native field writes it a second time.
    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-invalid');
    $pageMarked = ! $hasError && ($pageInvalid === true || (is_string($pageInvalid) && strtolower(trim($pageInvalid)) === 'true'));
    $pageErrorMessage = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-errormessage');
    $pageErrorMessage = is_string($pageErrorMessage) && trim($pageErrorMessage) !== '' ? $pageErrorMessage : null;
    $attributes = $attributes->except(['aria-invalid', 'aria-errormessage']);
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // The error replaces the hint in the single paragraph below, so the description
    // names whichever id is actually on the page. An idref pointing at nothing is not
    // a partial description — assistive technology drops it in silence.
    //
    // Composed once because this component has four shapes that can be the control:
    // the native input, the nativeOnMobile input, the trigger-slot button and the
    // default swatch button. Spelling the wiring out four times is how three of them
    // end up out of step with the fourth.
    $controlDescribedBy = $hasError ? $pickerId.'-error' : ($hint ? $pickerId.'-hint' : null);
    // A caller's aria-describedby joins this list, because the control is what it describes
    // and an attribute is written once: the parser keeps the first copy of a duplicate. Own
    // ids first, then the caller's.
    $controlDescribedBy = trim(((string) $controlDescribedBy).' '.((string) $attributes->get('aria-describedby', ''))) ?: null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $controlDescribedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $controlDescribedBy, $pickerId, $hint ? $pickerId.'-hint' : null) ?: null;
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);

    $swatchSize = match ($size) {
        'sm' => 'w-[var(--size-wk-sm)] h-[var(--size-wk-sm)]',
        'lg' => 'w-[var(--size-wk-lg)] h-[var(--size-wk-lg)]',
        default => 'w-[var(--size-wk-md)] h-[var(--size-wk-md)]',
    };

    $popoverValue = (bool) $popover;

    // Inside a labeled field the field's label names the picker by `for` (Support\FieldControl):
    // the color input, or the trigger in popover mode, and a click on it opens either as a click
    // on the swatch does. The hidden name built from `name` is left out then. A trigger with text
    // of its own keeps that text in its name, after the field's label.
    $fieldLabelId = ! filled($callerLabel)
        && ($popoverValue || ! $slot->hasActualContent())
        && $wkField instanceof \Pushery\WireKit\Support\FieldControl
            ? $wkField->takeLabel($pickerId)
            : null;

    // The copy and clear buttons say which color they act on, by the name the picker's trigger
    // carries: the caller's `aria-label`, the field around it, or the name built from `name`.
    // A form with two pickers then does not offer two buttons called "Clear color"; a picker
    // with none of the three keeps the bare wording.
    $fieldLabelText = $wkField instanceof \Pushery\WireKit\Support\FieldControl ? trim($wkField->labelText()) : '';
    $pickerName = match (true) {
        filled($callerLabel) => trim((string) $callerLabel),
        $fieldLabelText !== '' => $fieldLabelText,
        filled($name) => __('wirekit:::name color', ['name' => Str::headline((string) $name)]),
        default => '',
    };
    $copyColorLabel = $pickerName !== '' ? __('wirekit::Copy :label', ['label' => $pickerName]) : __('wirekit::Copy color value');
    $clearColorLabel = $pickerName !== '' ? __('wirekit::Clear :label', ['label' => $pickerName]) : __('wirekit::Clear color');

    // The phone's native field and the trigger never share the live DOM (one `x-if` each), so
    // inside a labeled field the phone's field takes the id the field's label points at.
    $nativeId = $fieldLabelId !== null ? $pickerId : $pickerId.'-native';
    $formatValue = match ($format) {
        'hex', 'rgb', 'hsl', 'oklch' => $format,
        default => WireKit::validateProp('color-picker', 'format', $format, ['hex', 'rgb', 'hsl', 'oklch']),
    };

    // Each branch hands its own gap to resolveClasses() rather than appending a second one:
    // of two gap utilities on one element, the stylesheet's rule order decides, not their order
    // in `class`. The native branch sets its readout a little further from the swatch.
    $wrapperClasses = WireKit::resolveClasses('color-picker', 'wrapper', 'inline-flex items-center gap-[var(--padding-wk-x-sm)]', $scope);
    $nativeWrapperClasses = WireKit::resolveClasses('color-picker', 'wrapper', 'inline-flex items-center gap-[var(--gap-wk-md)]', $scope);
    // The color the native field holds as the page loads, as the browser keeps it: a hex color in
    // lowercase, or black for a value it does not take as one. The readout beside the field shows
    // it before the script runs and on a page that runs none; the script reads it from the field.
    $nativeStartValue = preg_match('/^#[0-9a-f]{6}$/i', (string) $value) === 1 ? strtolower((string) $value) : '#000000';

    // One stacking wrapper around both render branches, so the hint / error paragraph
    // has somewhere to go: the picker's own root is an inline-flex row, and a message
    // dropped into it would render beside the swatch instead of under it. Inline-level
    // for the same reason the root is — a picker sits inside a form row, not on a line
    // of its own — and `items-start` keeps the swatch at its intrinsic width.
    $fieldClasses = WireKit::resolveClasses('color-picker', 'field', 'inline-flex flex-col items-start gap-[var(--gap-wk-xs)]', $scope);

    $swatchClasses = WireKit::resolveClasses('color-picker', 'swatch', implode(' ', [
        'relative inline-block',
        'rounded-full',
        'border-[length:var(--border-wk-width)]',
        // The swatch ring is this control's boundary, so it carries the error state the
        // way every sibling control does. Outside the error state it stays on the
        // decorative token: a ring around an arbitrary user-chosen color cannot be held
        // to a contrast floor against what is inside it.
        $hasError || $pageMarked ? 'border-[var(--color-wk-border-error)]' : 'border-[var(--color-wk-border)]',
        'overflow-hidden',
        'cursor-pointer',
        'focus-within:ring-[length:var(--ring-wk-width)]',
        'focus-within:ring-[var(--color-wk-ring)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        $swatchSize,
    ]), $scope);

    // The input extends 12px below the visible swatch (height = label + 4px top
    // overhang + 12px bottom): the browser anchors its native color panel to the
    // input's element box, so the extra (overflow-clipped, invisible) zone pushes
    // the panel off the swatch instead of flush on the circle. The label's
    // overflow-hidden keeps the visual swatch unchanged.
    $inputClasses = WireKit::resolveClasses('color-picker', 'input', implode(' ', [
        // Replaced elements don't stretch between insets — height must be
        // explicit: label height + 4px top overhang + 12px bottom extension.
        'absolute -inset-x-1 -top-1',
        'w-[calc(100%+0.5rem)] h-[calc(100%+1rem)]',
        'cursor-pointer',
        'border-0 p-0 bg-transparent',
        'disabled:cursor-not-allowed',
    ]), $scope);

    $valueClasses = WireKit::resolveClasses('color-picker', 'value', implode(' ', [
        'font-[family-name:var(--font-wk-mono)]',
        'text-[length:var(--text-wk-sm)]',
        'text-[color:var(--color-wk-text)]',
        'uppercase tracking-wider',
    ]), $scope);

    // The presets as colors the picker reads: a hex color, rgb(), hsl() or oklch(). Each one is
    // written into its swatch's `style`, where escaping does not stop a `;`, so an entry that
    // carried more than a color would style the swatch itself. And a value the picker cannot
    // parse would be a swatch whose click picks nothing. Any other entry goes through the
    // strictness gate like every rejected prop value, and draws no swatch.
    $presetList = \Pushery\WireKit\Support\ListProp::from($presets, 'color-picker', 'presets');
    $presetColors = [];

    foreach (is_array($presetList) ? $presetList : [] as $preset) {
        $presetColor = is_string($preset) ? \Pushery\WireKit\Support\CssColor::value($preset) : '';

        if ($presetColor === '') {
            \Pushery\WireKit\Support\StrictnessGate::reject(
                'color-picker',
                'presets',
                is_scalar($preset) ? (string) $preset : get_debug_type($preset),
                'a color the picker reads: a hex color, rgb(), hsl() or oklch()',
                '',
            );

            continue;
        }

        $presetColors[] = $presetColor;
    }
@endphp

{{-- The field wrapper wraps both branches so the hint / error paragraph below is a
     sibling of whichever picker rendered, never a child of its inline-flex row. It is
     unconditional on purpose: a wrapper that only appears when a message does gives the
     component two DOM shapes, and the one a developer inspects is whichever they hit
     first. --}}
<div {{ $outerAttributes }} class="relative {{ $fieldClasses }}" @if($callerRef !== '' || $modelScope) data-wk-ref-scope @endif>
@if(! $popoverValue)
    {{-- ── Native mode (default). ── Slightly wider swatch↔readout gap than the
         shared wrapper default: the hex pill sits inline next to the swatch, and
         the base --padding-wk-x-sm (10px) read as crowding it. --gap-wk-md (12px)
         gives the readout clear separation, set in $nativeWrapperClasses as the
         only gap on this element; the popover branch keeps the base gap. --}}
    {{-- The readout follows a form reset from the field's own default, as the reset changes the
         field without an event. On this element, not the field: a caller's attributes land on the
         field, and a listener of theirs with the same name would replace this one.

         The readout reads the field's color (resources/js/components/native-color.js) rather than
         taking it from `x-data`, so the expression is the same for every color: a Livewire morph
         that changed it would start the scope again with the color of the request. --}}
    <div x-data="wirekitNativeColor()" class="{{ $nativeWrapperClasses }}" x-on:reset.window="current = $event.target === $refs.wkNativeColor.form && !$event.defaultPrevented ? $refs.wkNativeColor.defaultValue : current">
        <label for="{{ $pickerId }}" class="wk-touch-row {{ $swatchClasses }}">
            <input
                type="color"
                {{-- aria-required, not the native attribute: HTML's `required` does not apply
                     to a color input, which always carries a value. --}}
                @if($required || $fieldRequired) aria-required="true" @endif
                @if($name) name="{{ $name }}" @endif
                id="{{ $pickerId }}"
                {{-- The starting color as the field's own default, which a form reset returns
                     it to; without one, a reset sets a color field to black. `:value` writes
                     the property and leaves the attribute alone. --}}
                value="{{ $value }}"
                :value="current"
                @input="current = $event.target.value"
                x-ref="wkNativeColor"
                @if($disabled) disabled @endif
                @if($hasError || $pageMarked) aria-invalid="true" @endif @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
                @if($controlDescribedBy) aria-describedby="{{ $controlDescribedBy }}" @endif
                @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
                {{ \Pushery\WireKit\Support\CallerModel::onField($attributes->except('type')->except('aria-describedby'))->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$inputClasses])) }}
                @if($formOwner) form="{{ $formOwner }}" @endif
            />
            @wirekitLast($slot->hasActualContent())
                <span class="sr-only">{{ $slot }}</span>
            @elseif($fieldLabelId === null && ! filled($id))
                {{-- With no `id` of the caller's, whose label would name the field, this is the
                     only accessible name the native `<input type="color">` gets — there is no
                     visible label beside it. It goes through the catalog for the same reason the
                     popover branch below does: both keys already ship in every locale, so a
                     literal here would hand a translated application a fully localized picker
                     with one English name on it. --}}
                <span class="sr-only">{{ $name ? __('wirekit:::name color', ['name' => Str::headline((string) $name)]) : __('wirekit::Color picker') }}</span>
            @endwirekitLast
        </label>
        @wirekitLast($showValue)
            <span class="{{ $valueClasses }}" x-text="current" aria-live="polite">{{ $nativeStartValue }}</span>
        @endwirekitLast
    </div>
@else
    @php
        $jsConfig = [
            'format' => $formatValue,
            'withAlpha' => (bool) $withAlpha,
            'withClear' => (bool) $withClear,
            'recentsKey' => $recentsKey,
            // Without the strip a picker keeps no recent colors, in the page or in the browser.
            'withRecents' => $withRecents,
            'nativeOnMobile' => (bool) $nativeOnMobile,
            // The cleared readout is spoken through an aria-live region and this file is
            // the only place with a translator, so the word travels with the config.
            'noColorLabel' => __('wirekit::No color'),
            'copiedLabel' => __('wirekit::Copied :value'),
            'hexErrorLabel' => __('wirekit::Not a valid color value. Example: :example'),
        ];
        // With withClear on, the readout binds the displayValue getter (which
        // shows "No color" while cleared); otherwise the plain formattedValue.
        $readoutExpr = $withClear ? 'displayValue' : 'formattedValue';
        // What the readout says before the script runs and on a page that runs none: the value the
        // field sends then, or "No color" for an empty one the picker can clear. The script writes
        // the value in the picked format over it as it starts.
        $startReadout = $withClear && $value === '' ? __('wirekit::No color') : $value;
        // Checkerboard backdrop so alpha is legible — a structural transparency
        // grid (like the SV-plane white/black axes, it is not themeable).
        $checker = 'background-image: linear-gradient(45deg, var(--color-wk-border) 25%, transparent 25%), linear-gradient(-45deg, var(--color-wk-border) 25%, transparent 25%), linear-gradient(45deg, transparent 75%, var(--color-wk-border) 75%), linear-gradient(-45deg, transparent 75%, var(--color-wk-border) 75%); background-size: 8px 8px; background-position: 0 0, 0 4px, 4px -4px, -4px 0;';

        // `value` rather than `bind`: the color here is derived (h/s/v/a with
        // formattedValue computed from them), so there is no single writable
        // property for a layer to hold on the component's behalf. The layer keeps
        // it, and the component hands it up through `run()` — which also decides
        // the nesting: the component calls `this.run`, a child reaches its parent,
        // so the layer wraps this one instead of nesting inside it.
        //
        // `keep`, not `undo`, and the hex field being typed is why: a rollback
        // may never destroy what the reader wrote. The price is that a refused
        // color stays on screen and says it was not saved — actionable, because
        // the previous color is one click away in the recents strip.
        //
        // The JS calls `mark()` at pointerdown although `keep` never rolls back:
        // `keep` covers only the SERVER's refusal. A canceled request still
        // restores — and a second drag started during the first one's round trip
        // is exactly that. Without the mark, the restore would write back the value
        // the drag produced, so the marker would stay put and the cancellation
        // would be invisible. The rule
        // that a baseline belongs to the start of the gesture holds for every
        // streaming control, regardless of which failure exit it takes.
        $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
            'value' => $value,
            'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
            'failure' => 'keep',
            // The field's own error region, so the layer stays quiet when that
            // paragraph is already speaking — one announcement per deviation, not
            // two saying different things about the same refusal.
            'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($pickerId.'-error'),
            'debug' => (bool) config('app.debug'),
            // Two colors settled in quick succession would otherwise resolve by
            // whichever answer arrives last — network timing, which is both wrong
            // and untestable.
            'mode' => 'reject',
            'messages' => [
                'pending' => __('wirekit::Saving'),
                'kept' => __('wirekit::Could not save. Your color is still here.'),
            ],
        ]);
    // A lazy picker holds the teleport of its panel in a template of its own among the children of
    // its root, which the browser keeps out of the page until the factory builds it
    // (utils/lazy-panel.js). The wrapper is an echo, since a conditional around a tag's two ends
    // would leave Livewire's markers inside the template.
    $lazy = \Pushery\WireKit\Support\BooleanProp::from($lazy, \Pushery\WireKit\Support\BooleanProp::from(config('wirekit.components.color-picker.lazy', false)), 'color-picker', 'lazy');
    $lazyPanelOpen = $lazy ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazy ? new \Illuminate\Support\HtmlString('</template>') : '';
    @endphp

@if($optimisticConfig)
    {{-- `display: contents` so the picker keeps its own layout and its `relative`
         positioning context — the panel anchors through Floating UI and teleports
         to <body>, so the wrapper adds no containing block of its own. --}}
    <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
@endif
    <div
        {{-- The color travels on `data-wk-server-value`, not in the config, so the expression is the
             same for every color: a Livewire morph that changed it would start the picker again and
             close an open panel under a `wire:model.live` drag. --}}
        data-wk-server-value="{{ $value }}"
        x-data="wirekitColorPicker({{ \Pushery\WireKit\Support\AlpinePayload::from($jsConfig) }})"
        @if($lazy) data-wk-lazy-panel-host x-on:pointerenter="preparePanel()" x-on:focusin="preparePanel()" @endif
        {{-- The caller's attributes land here, on the element that holds everything the
             picker renders, as they land on the field in the native branch: a listener hears
             the input and change events the hidden field below sends, and a test hook finds
             the control inside it. The model bindings go to that field, and a caller's
             `aria-label` names the trigger. --}}
        {{ $attributes->except(['aria-describedby', 'aria-label', 'aria-labelledby', 'autofocus'])->whereDoesntStartWith(['wire:model', 'x-model'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['relative', $wrapperClasses])) }}
        {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
             listener written on the tag hears one field (utils/focus-unit.js). --}}
        x-wk-focus-unit
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
        {{-- Resolves because the layer wraps this element: `isPending` lives on
             the parent, and a child reads its parent through the scope chain. --}}
        @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
        {{-- escape is window-scoped: the panel teleports out of the document flow, so a keydown
             inside it bubbles to body (not this root) — a non-window escape here
             would never fire while focus is in the panel. The focus trap over the
             panel already handles Escape while focus is inside it; this stays as the
             path for an Escape pressed while focus sits elsewhere, and close() is a
             no-op on an already-closed picker. --}}
        @keydown.escape.window="isOpen && ! $event.defaultPrevented && close()"
    >
        @if($nativeOnMobile)
            {{-- nativeOnMobile trigger: on touch-primary devices (useNative, decided
                 once at init via `(pointer: coarse)`) the swatch is the native-mode
                 label + <input type="color"> — a direct tap opens the OS color sheet,
                 no programmatic click needed, so it works in every mobile browser.
                 x-if (not x-show) keeps exactly one interactive trigger in the live
                 DOM. The input's own color well fills the clipped circle, and its
                 input/change events feed the same HSV state + hidden form field the
                 popover path uses (change commits to recents). Native sheets pick
                 opaque sRGB hex — alpha keeps its current value. --}}
            <template x-if="useNative">
                <label for="{{ $nativeId }}" class="wk-touch-row {{ $swatchClasses }}">
                    <input
                        type="color"
                        @if($required || $fieldRequired) aria-required="true" @endif
                        id="{{ $nativeId }}"
                        @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif(filled($callerLabel)) aria-label="{{ $callerLabel }}" @endif
                        :value="hex"
                        @input="onInput($event.target.value)"
                        @change="pickColor($event.target.value)"
                        @if($disabled) disabled @endif
                        @if($hasError || $pageMarked) aria-invalid="true" @endif @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
                        @if($controlDescribedBy) aria-describedby="{{ $controlDescribedBy }}" @endif
                        class="{{ $inputClasses }} disabled:opacity-[var(--opacity-wk-disabled)]"
                    />
                    {{-- Same name, same catalog call as the native branch above and the popover
                         trigger below. This arm is the one a phone reaches, so an untranslated
                         literal here is invisible to every desktop check. --}}
                    @if($fieldLabelId === null)
                        <span class="sr-only">{{ $name ? __('wirekit:::name color', ['name' => Str::headline((string) $name)]) : __('wirekit::Color picker') }}</span>
                    @endif
                </label>
            </template>
        @endif

        {{-- Trigger. A custom `trigger` slot (popover mode) replaces the default
             swatch — WireKit still wires the open toggle, the x-ref Floating-UI
             anchor, and the aria-haspopup/aria-expanded dialog semantics; the
             slot supplies the visible content (its text / icon is the accessible
             name, like any icon-button). Without the slot, the default swatch
             shows the live color over a transparency checker. --}}
        @if($nativeOnMobile)<template x-if="!useNative">@endif
        @if(\Pushery\WireKit\Support\SlotContent::given($trigger ?? null))
            <button
                type="button"
                id="{{ $pickerId }}"
                x-ref="trigger"
                @if($triggerAutofocus) autofocus @endif
                @click="togglePanel()"
                aria-expanded="false"
                :aria-expanded="isOpen ? 'true' : 'false'"
                aria-haspopup="dialog"
                @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif(filled($callerLabel)) aria-label="{{ $callerLabel }}" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }} {{ $pickerId }}" @endif
                @if($disabled) disabled @endif
                @if($hasError || $pageMarked) aria-invalid="true" @endif @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
                @if($controlDescribedBy) aria-describedby="{{ $controlDescribedBy }}" @endif
                class="wk-touch-row inline-flex items-center cursor-pointer rounded-[var(--radius-wk-sm)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed"
            >
                {{ $trigger }}
            </button>
        @else
            <button
                type="button"
                id="{{ $pickerId }}"
                x-ref="trigger"
                @if($triggerAutofocus) autofocus @endif
                @click="togglePanel()"
                aria-expanded="false"
                :aria-expanded="isOpen ? 'true' : 'false'"
                aria-haspopup="dialog"
                {{-- The default slot names the trigger, as it names the native field: its text sits
                     in the button, visually hidden. A caller's `aria-label` still wins over it, and
                     without slot text the name is built from `name` unless an `id` lets a
                     `<label for>` name the button. --}}
                @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldLabelId === null && (filled($callerLabel) || (! filled($id) && ! $slot->hasActualContent()))) aria-label="{{ $triggerLabel }}" @endif
                @if($disabled) disabled @endif
                @if($hasError || $pageMarked) aria-invalid="true" @endif @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
                @if($controlDescribedBy) aria-describedby="{{ $controlDescribedBy }}" @endif
                class="wk-touch-row {{ $swatchClasses }} disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed"
                style="{{ $checker }}"
            >
                {{-- The chosen color is the content of this button, as a color is the content of
                     the swatch component, so a forced-colors theme keeps it while the button's
                     edge takes the theme's colors. --}}
                <span data-wk-picker-color="chosen" class="absolute inset-0 forced-color-adjust-none" :style="swatchStyle"@if($withClear) x-show="!cleared"@endif></span>
                @if($slot->hasActualContent() && ! filled($callerLabel) && $callerLabelledBy === null)
                    <span class="sr-only">{{ $slot }}</span>
                @endif
            </button>
        @endif
        @if($nativeOnMobile)</template>@endif

        @if($showValue)
            <span class="{{ $valueClasses }}" x-text="{{ $readoutExpr }}" aria-live="polite">{{ $startReadout }}</span>
        @endif

        {{-- Hidden form field — mirrors the picked value in the active format. --}}
        {{-- `wire:model` and `x-model` bind here: this field carries the value, and the picker
             sends `input` and `change` from it on every pick and clear. A disabled picker leaves
             it out of the form data, as a native field is left out. --}}
        <input type="hidden" x-ref="input" @if($name) name="{{ $name }}" @endif value="{{ $value }}" @if($disabled) disabled @endif {{ \Pushery\WireKit\Support\CallerModel::onField($attributes->except('type')->whereStartsWith(['wire:model', 'x-model'])->whereDoesntStartWith('x-modelable')) }} @if($formOwner) form="{{ $formOwner }}" @endif />

        {{-- Picker panel — teleported out of the document flow + Floating-UI positioned (see
             wirekitColorPicker._anchor) so it escapes any clipping/stacking
             ancestor and sits a clear gap below the swatch. click.outside lives
             here (on the panel),
             not the root, because teleporting moves the panel out of the subtree. --}}
        {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
        <div
            x-show="isOpen"
            x-cloak
            x-ref="panel"
            x-transition.opacity
            @click.outside="closeOutside($event)"
            role="dialog"
            aria-label="{{ __('wirekit::Color picker') }}"
            class="fixed z-[var(--z-wk-dropdown,50)] w-[18rem] space-y-3 overflow-y-auto overscroll-contain rounded-[var(--radius-wk-lg)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] bg-[var(--color-wk-bg-elevated)] p-[var(--padding-wk-x-md)] shadow-[var(--shadow-wk-lg)]"
        >
            {{-- Saturation / value plane. The hue tints the base; white→transparent
                 (left→right) is saturation, transparent→black (top→bottom) is value.
                 The #fff/#000 axes are intrinsic to an HSV plane, not themeable. --}}
            <div
                x-ref="plane"
                @pointerdown="startPlane($event)"
                role="slider"
                tabindex="0"
                aria-label="{{ __('wirekit::Saturation and brightness') }}"
                {{-- `aria-valuenow` is required on `slider` — a slider without it is
                     malformed to a conformance checker and announces no numeric
                     position at all. This one control moves on two axes, so the
                     number carries saturation (the inline axis, the one the
                     left/right keys drive) and `aria-valuetext` keeps saying both.
                     Text wins over the number wherever a reader supports it, so
                     nothing is lost by picking an axis for the numeric channel. --}}
                :aria-valuenow="s"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuetext="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::saturation :saturation%, brightness :brightness%')) }}.replace(':saturation', s).replace(':brightness', v)"
                @keydown.arrow-left.prevent="nudgePlane(-1, 0)"
                @keydown.arrow-right.prevent="nudgePlane(1, 0)"
                @keydown.arrow-up.prevent="nudgePlane(0, 1)"
                @keydown.arrow-down.prevent="nudgePlane(0, -1)"
                {{-- The plane announces `role="slider"`, so it takes Home/End as the hue and
                     opacity sliders do: without them a reader following the pattern the role
                     promises would get no response. --}}
                @keydown.home.prevent="planeHome()"
                @keydown.end.prevent="planeEnd()"
                class="relative h-40 w-full cursor-crosshair touch-none overflow-hidden rounded-[var(--radius-wk-md)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
            >
                {{-- The plane's colors are its content, so a forced-colors theme keeps them. They
                     sit in a layer of their own rather than on the plane: the plane takes focus,
                     and its focus outline is a transparent one that the mode paints in the
                     theme's color only on an element it still adjusts. --}}
                <div data-wk-picker-color="plane" class="pointer-events-none absolute inset-0 forced-color-adjust-none" :style="planeStyle">
                    <div class="pointer-events-none absolute inset-0" style="background: linear-gradient(to right, #fff, transparent);"></div>
                    <div class="pointer-events-none absolute inset-0" style="background: linear-gradient(to top, #000, transparent);"></div>
                </div>
                {{-- Thumb ring stays theme-independent white (+ shadow) on all three
                     sliders: it must contrast against arbitrary colors underneath, so a
                     themed border would vanish against same-toned regions. --}}
                <div class="pointer-events-none absolute h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white shadow-[var(--shadow-wk-sm)]" :style="planeMarkerStyle"></div>
            </div>

            {{-- Hue slider — the full spectrum (structural, not themeable). --}}
            <div
                x-ref="hue"
                @pointerdown="startHue($event)"
                role="slider"
                tabindex="0"
                aria-label="{{ __('wirekit::Hue') }}"
                :aria-valuenow="h"
                aria-valuemin="0"
                aria-valuemax="360"
                {{-- The full slider key model, not half of it. Up/Down mirror
                     Right/Left and Home/End go to the ends of the range: a hue
                     step of 2 over 0–360 means reaching pure red from the far
                     side of the strip costs 180 keypresses without them, and a
                     reader who follows the announced `slider` pattern gets no
                     response from keys the role promises. --}}
                @keydown.arrow-left.prevent="nudgeHue(-2)"
                @keydown.arrow-right.prevent="nudgeHue(2)"
                @keydown.arrow-down.prevent="nudgeHue(-2)"
                @keydown.arrow-up.prevent="nudgeHue(2)"
                @keydown.home.prevent="setHue(0)"
                @keydown.end.prevent="setHue(360)"
                class="relative h-3 w-full cursor-pointer touch-none rounded-full focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
            >
                {{-- The spectrum, in a layer that keeps it under forced colors, as on the plane. --}}
                <div data-wk-picker-color="hue" class="pointer-events-none absolute inset-0 rounded-full forced-color-adjust-none" style="background: linear-gradient(to right, #f00 0%, #ff0 17%, #0f0 33%, #0ff 50%, #00f 67%, #f0f 83%, #f00 100%);"></div>
                <div class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[var(--color-wk-bg-elevated)] shadow-[var(--shadow-wk-sm)]" :style="hueMarkerStyle"></div>
            </div>

            @if($withAlpha)
                {{-- Alpha slider over a transparency checker. --}}
                <div
                    x-ref="alpha"
                    @pointerdown="startAlpha($event)"
                    role="slider"
                    tabindex="0"
                    aria-label="{{ __('wirekit::Opacity') }}"
                    :aria-valuenow="alphaPercent()"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    {{-- Same full key model as the hue strip above: Up/Down mirror
                         Right/Left, Home is fully transparent and End fully opaque. --}}
                    @keydown.arrow-left.prevent="nudgeAlpha(-0.05)"
                    @keydown.arrow-right.prevent="nudgeAlpha(0.05)"
                    @keydown.arrow-down.prevent="nudgeAlpha(-0.05)"
                    @keydown.arrow-up.prevent="nudgeAlpha(0.05)"
                    @keydown.home.prevent="setAlpha(0)"
                    @keydown.end.prevent="setAlpha(1)"
                    class="relative h-3 w-full cursor-pointer touch-none rounded-full focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                    style="{{ $checker }}"
                >
                    {{-- The color's run to transparent, kept under forced colors, as on the plane. The
                         checker under it is a background of the slider and gives way in that mode. --}}
                    <div data-wk-picker-color="alpha" class="pointer-events-none absolute inset-0 rounded-full forced-color-adjust-none" :style="alphaTrackStyle"></div>
                    <div class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-[var(--color-wk-bg-elevated)] shadow-[var(--shadow-wk-sm)]" :style="alphaMarkerStyle"></div>
                </div>
            @endif

            {{-- Format toggle + editable value field.

                 Every control in the panel below spells out `cursor-pointer`.
                 Tailwind v4's preflight no longer sets `cursor: pointer` on
                 `button`, so the browser's default arrow applies, and
                 the panel's buttons are styled entirely by these literal utility
                 strings — only the trigger and the swatch get a pointer from
                 elsewhere ($swatchClasses). --}}
            {{-- The value row and, while the field holds a value it cannot read, the message
                 for the eye (WCAG 3.3.1): the error region inside the row speaks it and is
                 hidden from sight. One element in the panel's stack either way, so a panel
                 without the message keeps its spacing. --}}
            <div>
            <div class="flex items-center gap-[var(--gap-wk-sm)]">
                <button
                    type="button"
                    @click="cycleFormat()"
                    class="wk-touch-row shrink-0 cursor-pointer rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-bg-muted)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text-muted)] uppercase hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                    {{-- The name starts with the word the button shows. A static
                         `aria-label` would override the visible "hex"/"rgb" entirely,
                         so someone using voice control could not activate the control
                         by the word in front of them, and a reader would hear a
                         command with no trace of the one piece of state the button
                         displays. WCAG 2.5.3, Label in Name — a name may add
                         context, as long as it begins from what is written. --}}
                    :aria-label="format + {{ \Pushery\WireKit\Support\AlpinePayload::from(', '.__('wirekit::Cycle color format')) }}"
                    x-text="format"
                ></button>
                {{-- `x-wk-ime`: the panel closes on Escape at the window, and the Escape that
                     abandons an input method's conversion in this field is not one. --}}
                <input
                    type="text"
                    x-wk-ime
                    :value="{{ $withClear ? 'popoverValue' : 'formattedValue' }}"
                    @change="onInput($event.target.value)"
                    aria-label="{{ __('wirekit::Color value') }}"
                    :aria-invalid="invalidInput ? 'true' : 'false'"
                    {{-- Without the region below the field would say "invalid" and nothing
                         else: a reader would hear that their value was wrong with no way to
                         learn why or what a right one looks like, which is what WCAG 3.3.1
                         asks for in text. The region is always present and always
                         referenced, so the description resolves — a `describedby`
                         pointing at a `display: none` element is ignored by assistive
                         technology, which is why it is emptied rather than hidden. --}}
                    aria-describedby="{{ $pickerId }}-hex-error"
                    spellcheck="false"
                    class="wk-field w-full rounded-[var(--radius-wk-sm)] border-[length:var(--border-wk-width)] bg-[var(--color-wk-bg-input)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] font-[family-name:var(--font-wk-mono)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)] focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                    :class="invalidInput ? 'border-[var(--color-wk-border-error)]' : 'border-[var(--color-wk-border-strong)]'"
                />
                <span id="{{ $pickerId }}-hex-error" class="sr-only" role="alert" x-text="hexError"></span>
                @if($withEyedropper)
                    <button
                        type="button"
                        x-show="hasEyeDropper"
                        @click="eyedropper()"
                        class="shrink-0 cursor-pointer rounded-[var(--radius-wk-sm)] p-[var(--space-wk-xs)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                        aria-label="{{ __('wirekit::Pick a color from the screen') }}"
                    >
                        {{-- A recognizable pipette silhouette (angled dropper barrel + tip):
                             a pencil would read as "edit", never as "pick a color from the
                             screen". --}}
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m2 22 1-1h3l9-9"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 21v-3l9-9"/><path stroke-linecap="round" stroke-linejoin="round" d="m15 6 3.4-3.4a2.1 2.1 0 1 1 3 3L18 9l.4.4a2.1 2.1 0 1 1-3 3l-3.8-3.8a2.1 2.1 0 1 1 3-3l.4.4Z"/></svg>
                    </button>
                @endif
                <button
                    type="button"
                    @click="copy()"
                    class="shrink-0 cursor-pointer rounded-[var(--radius-wk-sm)] p-[var(--space-wk-xs)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                    :aria-label="copied ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copied')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($copyColorLabel) }}"
                >
                    {{-- Canonical clipboard glyph (matches <x-wirekit::clipboard-button>);
                         stroke-width 2 on a clean single shape renders crisp at 16px. --}}
                    <svg x-show="copyIdle" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0 0 13.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 0 1-.75.75H9.75a.75.75 0 0 1-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 0 1 1.927-.184" /></svg>
                    {{-- Copied confirmation — a success-colored checkmark. --}}
                    <svg x-show="copied" x-cloak class="h-4 w-4 text-[color:var(--color-wk-success-text)]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                    {{-- A refused copy: a warning of a different shape, not only a different color,
                         as on <x-wirekit::clipboard-button>, so it reads without telling red from
                         green, and an alert that says the clipboard is empty. --}}
                    <svg x-show="copyFailed" x-cloak class="h-4 w-4 text-[color:var(--color-wk-danger-text)]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true" data-wk-color-picker-copy-failed><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                    <span class="sr-only" aria-live="polite" x-text="copied ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copied to clipboard')) }} : ''"></span>
                    <span class="sr-only" role="alert" x-text="copyFailed ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copy failed')) }} : ''"></span>
                </button>
                @if($withClear)
                    {{-- Clear to "no color": empties the bound form value (popover
                         mode only — the native input cannot be empty). --}}
                    <button
                        type="button"
                        @click="clear()"
                        class="shrink-0 cursor-pointer rounded-[var(--radius-wk-sm)] p-[var(--space-wk-xs)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                        aria-label="{{ $clearColorLabel }}"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        <span class="sr-only" aria-live="polite" x-text="cleared ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Color cleared')) }} : ''"></span>
                    </button>
                @endif
            </div>
            <template x-if="hexError">
                <p data-wk-prose-skip aria-hidden="true" class="mt-[var(--space-wk-xs)] text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-danger-text)]" x-text="hexError"></p>
            </template>
            </div>

            @if($presetColors !== [])
                {{-- Developer preset swatches, each one checked above to be a color and nothing more. --}}
                <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('wirekit::Preset colors') }}">
                    @foreach($presetColors as $preset)
                        <button
                            type="button"
                            @click="pickColor({{ \Pushery\WireKit\Support\AlpinePayload::from($preset) }})"
                            class="relative overflow-hidden h-[var(--size-wk-target-min)] w-[var(--size-wk-target-min)] cursor-pointer rounded-[var(--radius-wk-sm)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                            aria-label="{{ __('wirekit::Use :color', ['color' => $preset]) }}"
                        >
                            {{-- The color inside the button's edge, in a layer a forced-colors theme
                                 keeps, while the button and its focus outline take the theme's
                                 colors. --}}
                            <span data-wk-picker-color="preset" class="pointer-events-none absolute inset-0 forced-color-adjust-none" style="background-color: {{ $preset }};"></span>
                        </button>
                    @endforeach
                </div>
            @endif

            @if($withRecents)
                {{-- Recent colors (localStorage, capped at 8). --}}
                <div x-show="recents.length" class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('wirekit::Recent colors') }}">
                    <template x-for="recent in recents" :key="recent">
                        <button
                            type="button"
                            @click="pickColor(recent)"
                            class="relative overflow-hidden h-[var(--size-wk-target-min)] w-[var(--size-wk-target-min)] cursor-pointer rounded-[var(--radius-wk-sm)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]"
                            :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Use :color')) }}.replace(':color', recent)"
                        >
                            {{-- As on a preset. --}}
                            <span data-wk-picker-color="recent" class="pointer-events-none absolute inset-0 forced-color-adjust-none" :style="recentStyle(recent)"></span>
                        </button>
                    </template>
                </div>
            @endif
        </div>
        </template>{{ $lazyPanelClose }}
    </div>
@if($optimisticConfig)
    {{-- Rendered unconditionally and starting empty: a live region that arrives
         together with its text is a new node, and nothing is announced at all.
         Outside the picker's own root because the layer wraps it — `announcement`
         does not resolve inside the child. --}}
    <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
</div>
@endif
@endif

{{-- One region, the error winning over the hint — the same shape every sibling
     control renders, and the reason `$controlDescribedBy` names only one id of its own. It sits
     outside the optimistic wrapper deliberately: the rejected-state outline in the
     stylesheet selects that wrapper's own children, and the field's error paragraph is
     not part of what the optimistic layer withdrew. --}}
@php
    // The message stands last, after the field and every part with a state of its own, so it
    // is an echo rather than a block and Livewire writes no morph markers around it. It is
    // built right before the echo, so it runs on the path and in the scope the echo does.
    $errorShown = $hasError && $errorMessage;
    // With `announce-error` the error paragraph stands from the first render, empty while there is
    // no error, so a message a Livewire update brings changes a live region the page already has
    // and is announced. Empty, it takes no room (`data-wk-field-error`, dist/wirekit.css).
    $messagePart = new \Illuminate\Support\HtmlString(
        ($errorAwaited || $errorShown ? '<p data-wk-prose-skip data-wk-field-error id="'.e($pickerId).'-error" '.($announceError ? ' aria-live="polite" aria-atomic="true" ' : '').' class="'.e(\Pushery\WireKit\Support\CompactClasses::map('text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]')).'">'.($errorShown ? e($errorMessage) : '').'</p>' : '')
        .($errorShown ? '' : ($hint ? new \Illuminate\Support\HtmlString('<p data-wk-prose-skip id="'.e($pickerId).'-hint" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]')).'">'.e($hint).'</p>') : ''))
    );
@endphp
{{ $messagePart }}
</div>
