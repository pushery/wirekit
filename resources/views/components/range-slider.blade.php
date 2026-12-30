{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the range is sent when the gesture ends —
     pointerup for a drag, each keypress for the keyboard (the boundary is
     an event, never a timer). The method receives the pair `[min, max]`,
     because the pair is one value: a rollback restores both, and an untouched
     handle's restore is a no-op.

     The optimistic scope nests inside the slider and binds to the tuple
     `['minVal', 'maxVal']`. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade folded it
    // into the bag and it landed on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk. StrictnessGate did not
    // complain either, because `required` is in its HTML passthrough list — so it looked like
    // a legitimate attribute all the way down. The result was a required field that submits
    // empty, in the same form as a plain input that behaves correctly.
    'required' => false,
    // Livewire method to call optimistically. It receives the full range as
    // [min, max]. Absent -> the component renders without an optimistic layer.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer carries that: it spreads `args` into the call.
    'optimisticArgs' => [],
    'label' => null,
    // `error` is declared like `label`: undeclared, `:error` on this control would land in
    // the attribute bag and render as a stray HTML attribute — a validation message the
    // developer wrote, silently not shown, on a control that is part of forms.
    'error' => null,
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out —
    // an app that runs its own error summary would otherwise double-announce here.
    'announceError' => null,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'min' => config('wirekit.components.range-slider.min', 0),
    'max' => config('wirekit.components.range-slider.max', 100),
    'step' => config('wirekit.components.range-slider.step', 1),
    'minValue' => null,
    'maxValue' => null,
    'showValues' => null,
    // Spoken value per stop, e.g. [0 => 'Free', 100 => 'Enterprise']. Each thumb
    // announces its own value through it — the dual-handle equivalent of the same
    // prop on the single-value slider component. (Written without the tag syntax
    // on purpose: Blade compiles component tags even inside comments.) Without it
    // a screen reader reads the bare number, which is right for a price and wrong
    // for a tier.
    'valueTextMap' => null,
    // Disable the whole control: `aria-disabled` on both thumbs, native `disabled`
    // on the two hidden inputs (so a submitted form carries no range), no pointer
    // or keyboard handlers, and the group dims via --opacity-wk-disabled.
    // Undeclared, the flag would land in the attribute bag and render on the wrapper
    // `<div>`, where `disabled` means nothing: the control would look untouched and
    // stay fully operable by pointer and keyboard.
    'disabled' => false,
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    use Pushery\WireKit\WireKit;

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the slider takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'range-slider', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `disabled="false"` would mean the opposite of what the call site reads as.
    // Normalized against the prop's own default so a cast never turns the control off.
    $disabled = BooleanProp::from($disabled, false, 'range-slider', 'disabled');
    $required = BooleanProp::from($required, false, 'range-slider', 'required');

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('range-slider', $attributes->getAttributes());

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'range-slider-'); // page-unique DOM id; see Support\DomId
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes) ?? $name;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);
    /*
     * The Laravel validation bag, which this control never consulted. Every other form
     * control resolves `error` from `FieldError::message($errors, $name, $error)`, so after a failed
     * `$this->validate()` each of them showed its message and this one showed nothing — in
     * the same form, on the same submit. The explicit prop still wins; the bag is the
     * fallback, exactly as in input.blade.php.
     */
    // The two handles are validated one by one, as `{name}.min` and `{name}.max` (FieldError::first()).
    $error = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error, ['min', 'max']);

    // Numbers, whatever the attribute or the data carried: a text would throw in the
    // arithmetic below. A bound or a step that holds no number takes its configured default,
    // and a start value with none starts at its end of the range.
    $min = \Pushery\WireKit\Support\NumericProp::from($min, \Pushery\WireKit\Support\NumericProp::from(config('wirekit.components.range-slider.min', 0), 0), 'range-slider', 'min');
    $max = \Pushery\WireKit\Support\NumericProp::from($max, \Pushery\WireKit\Support\NumericProp::from(config('wirekit.components.range-slider.max', 100), 100), 'range-slider', 'max');
    // Bounds the wrong way round would leave the control no travel; read as written they say
    // "between these two", so they change places, as two days do in a calendar.
    [$min, $max] = \Pushery\WireKit\Support\NumericProp::ordered($min, $max);
    $step = \Pushery\WireKit\Support\NumericProp::positive($step, \Pushery\WireKit\Support\NumericProp::positive(config('wirekit.components.range-slider.step', 1), 1), 'range-slider', 'step');
    $minValue = \Pushery\WireKit\Support\NumericProp::orNull($minValue);
    $maxValue = \Pushery\WireKit\Support\NumericProp::orNull($maxValue);

    // The start values, held where the handles can stand: inside the track, in order, and one
    // step apart, the distance the handles keep while they move. A value from data below the
    // minimum, above the maximum or past the other handle would otherwise place a thumb off the
    // track and be sent with the form as it came. The factory holds its start the same way.
    $initialMin = max($min, min($max, $minValue ?? $min));
    $initialMax = max($min, min($max, $maxValue ?? $max));
    if ($initialMin > $initialMax) {
        [$initialMin, $initialMax] = [$initialMax, $initialMin];
    }
    if ($initialMax - $initialMin < $step - 1e-9) {
        $initialMax = min($max, $initialMin + $step);
        $initialMin = max($min, $initialMax - $step);
    }

    // Where the fill, the handles and their badges stand at the start, in percent of the track, as
    // the factory's style functions place them, so the slider shows its range before the script
    // starts and on a page that runs none; `:style` sets each property again as it starts. A track
    // without a span has no place on it, and both stand at its start.
    $startSpan = $max - $min;
    $startLow = $startSpan > 0 ? round((($initialMin - $min) / $startSpan) * 100, 4) : 0;
    $startHigh = $startSpan > 0 ? round((($initialMax - $min) / $startSpan) * 100, 4) : 0;

    // Spoken-value map, string-keyed so the JS lookup matches (Alpine compares the
    // numeric value against object keys, which are always strings).
    $rangeValueTextMap = [];
    $valueTextMap = \Pushery\WireKit\Support\ListProp::from($valueTextMap, 'range-slider', 'valueTextMap');
    if (is_array($valueTextMap)) {
        foreach ($valueTextMap as $mValue => $mLabel) {
            $rangeValueTextMap[(string) $mValue] = (string) $mLabel;
        }
    }
    $bindRangeValueText = $rangeValueTextMap !== [];

    // How a value reads where it is written for a reader, as the factory writes it with
    // `valueTextFor()`: a mapped stop's word, else the number with the locale's decimal mark and as
    // many places as the slider's own numbers carry (Support\LocalizedNumber::scale()).
    $placesOf = static function (int|float|string $number): int {
        $text = rtrim(rtrim(sprintf('%.10F', (float) $number), '0'), '.');

        return str_contains($text, '.') ? strlen($text) - strpos($text, '.') - 1 : 0;
    };
    $valuePlaces = max(array_map($placesOf, [$min, $max, $step, $initialMin, $initialMax]));
    $valueText = static fn (int|float|string $value): string => $rangeValueTextMap[(string) $value]
        ?? \Pushery\WireKit\Support\LocalizedNumber::scale((float) $value, maxPrecision: $valuePlaces);

    // Per-thumb value badge ("bubble") visibility.
    //
    // Prop default `null` defers to the config fallback so a site can
    // hide the badges globally with one line in config/wirekit.php:
    //
    //     'range-slider' => ['show_values' => false],
    //
    // The two visible bubbles above each thumb show the live numeric
    // value. The bounds-labels under the track and the sr-only
    // aria-live region are kept regardless — they carry the
    // accessible name for the slider and remain visible / audible
    // even when the bubbles are off.
    $resolvedShowValues = $showValues ?? config('wirekit.components.range-slider.show_values', true);

    $wrapperClasses = WireKit::resolveClasses('range-slider', 'base', implode(' ', [
        'space-y-[var(--space-wk-sm)]',
        'font-[family-name:var(--font-wk-sans)]',
        // Usability floor. The track is a full-width block with no intrinsic
        // width of its own, so in any shrink-to-fit context — a flex/grid auto
        // item, a table cell, or a `width: fit-content` wrapper — the slider
        // collapses to the width of its widest text row (the two bound labels,
        // e.g. "0 … 10"), i.e. ~60px: far too narrow to drag. A min-width keeps
        // it operable everywhere while still expanding to 100% in normal flow.
        // A dual-thumb track needs room for two handles plus their value bubbles without
        // the bubbles colliding on contact, which is what the floor below is sized for.
        // `min(16rem, 100%)`, not a bare `16rem`. The floor keeps a shrink-to-fit
        // context (a flex or grid auto item, a table cell, a fit-content wrapper) from
        // collapsing the track to a few unusable pixels, but `min-width` is a hard floor,
        // so a bare value does not shrink to a narrower parent: in a column roughly 280px
        // wide, 256px of track plus 32px of card padding would push past its own container.
        // `min()` gives 16rem where there is room, the parent's width where there is not.
        //
        // (The same comment also argued for a 20rem floor while shipping 16rem. Whichever
        // of the two was meant, one of them was wrong in the source of truth; 16rem is what
        // shipped and what every preview is drawn against, so that is what stays.)
        'min-w-[min(16rem,100%)]',
    ]), $scope);

    // wire:model integration (Strategy B — split-min/split-max):
    //
    // Livewire only watches wire:model on <input> / <select> /
    // <textarea> — not on a generic <div> attribute bag. We extract
    // any wire:model* directive from the component's outer attributes
    // and re-emit it on the two hidden inputs as
    // `wire:model{modifiers}="prop.min"` / `wire:model{modifiers}="prop.max"`.
    //
    // The developer side then declares:
    //
    //     public array $priceRange = ['min' => 20, 'max' => 80];
    //
    // And gets live two-way binding without any inline JS wiring.
    //
    // Modifiers (.live, .lazy, .debounce.500ms, .blur) flow through
    // verbatim — Livewire parses them on the input element the same
    // way it would on the component tag.
    $wireModel = null;
    $wireModelKey = null;
    foreach ($attributes->getAttributes() as $key => $val) {
        if (! is_string($key) || ! str_starts_with($key, 'wire:model')) {
            continue;
        }
        $wireModel = $key;          // e.g. 'wire:model' or 'wire:model.live'
        $wireModelKey = (string) $val; // e.g. 'priceRange'
        break;
    }
    // Strip wire:model* from the outer attribute bag so it doesn't
    // double-render on the wrapper <div>. Livewire would ignore it
    // there anyway, but the duplicate read costs perf + clutters the
    // DOM.
    $attributes = $wireModel !== null ? $attributes->except($wireModel) : $attributes;

    // Each end gives its value as text, and Livewire takes the server's echo of an `int` or `float`
    // property for a change and writes it over a newer value: an end bound to one gets `.number`
    // and sends a number (Support\NumericModel). An end in an array stays as written, since the
    // server keeps an array's text as it came.
    $wireModelMin = $wireModel !== null ? \Pushery\WireKit\Support\NumericModel::name($wireModel, $wireModelKey.'.min') : null;
    $wireModelMax = $wireModel !== null ? \Pushery\WireKit\Support\NumericModel::name($wireModel, $wireModelKey.'.max') : null;

    // Thumb classes — shared for both handles
    $thumbClasses = implode(' ', [
        'absolute top-1/2 -translate-y-1/2 -translate-x-1/2',
        // wk-range-thumb owns the thumb size (20px default, 28px on coarse
        // pointers) + touch-action:none, shipped in dist/wirekit.css. Sizing
        // there (not via Tailwind width/height utilities) keeps the
        // coarse-pointer override deterministic regardless of stylesheet
        // order, and works in apps whose Tailwind build never compiled the
        // larger fixed-size utility.
        'wk-range-thumb',
        'rounded-full',
        'bg-[var(--color-wk-accent)]',
        'border-2 border-[var(--color-wk-bg-elevated)]',
        'shadow-[var(--shadow-wk-sm)]',
        // The thumb sits inside the wrapper that carries the disabled cursor, and a
        // `cursor-pointer` here would win on the one element the pointer is actually
        // over — the handle would still invite a drag it can no longer start. A
        // disabled fieldset locks the thumb at runtime through `aria-disabled`, so the
        // cursor follows that attribute as well.
        $disabled ? 'cursor-not-allowed' : 'cursor-pointer aria-disabled:cursor-not-allowed',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        'transition-shadow duration-[var(--transition-wk-duration)]',
    ]);

    // Snap-to-step tick marks: only for discrete sliders (step > 1) where the
    // step count is small enough to read (< 20 ticks) — beyond that the ticks
    // become visual noise. Decorative; positions are step boundaries as
    // percentages along the track.
    $tickPercents = [];
    if ($step > 1 && ($max - $min) > 0) {
        $segments = ($max - $min) / $step;
        if ($segments >= 1 && $segments < 20) {
            for ($i = 0; $i <= $segments; $i++) {
                $tickPercents[] = round(($i / $segments) * 100, 4);
            }
        }
    }

    // Accessibility — a caller's aria-* must reach the focusable sliders /
    // the group, not the role-less outer wrapper. A dual-thumb slider is a
    // group of two `role="slider"` thumbs (WAI-ARIA range pattern): the
    // wrapper carries `role="group"` + an accessible name, and each thumb's
    // name embeds that context ("<label> minimum" / "<label> maximum").
    //
    // The group name comes from the visible $label (wired via
    // aria-labelledby) or, failing that, a caller-supplied aria-label.
    $callerAriaLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');

    // Inside a labeled field the field's label names the group by reference, as this
    // component's own label does, and its text goes into the names of both thumbs
    // (Support\FieldControl). It gets no `for`: a thumb is not an element a label can name.
    $fieldLabelId = blank($label)
        && ! filled($callerAriaLabel)
        && ! $attributes->has('aria-labelledby')
        && $wkField instanceof \Pushery\WireKit\Support\FieldControl
            ? $wkField->takeLabel(null)
            : null;
    $groupLabel = \Pushery\WireKit\Support\BlankName::first($label, $callerAriaLabel, $fieldLabelId !== null ? $wkField->labelText() : null);

    // The visible label a click on which focuses the first thumb, as a click on a label does
    // for a field. Neither this component's own label nor a field's can do it with `for`.
    $clickLabelId = filled($label) ? $id.'-label' : $fieldLabelId;
    // The two thumbs name themselves by gluing a direction word onto the caller's label.
    // Concatenating an English word onto a translated label produces a half-translated
    // name in every locale and fixes the word order to English — so the direction goes
    // through a placeholder key, which lets a locale put it wherever its grammar wants.
    $minThumbLabel = $groupLabel !== null
        ? __('wirekit:::label minimum', ['label' => trim((string) $groupLabel)])
        : __('wirekit::Minimum');
    $maxThumbLabel = $groupLabel !== null
        ? __('wirekit:::label maximum', ['label' => trim((string) $groupLabel)])
        : __('wirekit::Maximum');

    // Description targets the focusable thumbs (announced on focus): the
    // visible $hint plus any caller-supplied aria-describedby. Routing it to
    // the thumbs (and off the wrapper) lands it on the element the user
    // actually focuses.
    //
    // The hint id is named only while the hint is on the page. An error replaces
    // the hint in this catalog, and an idref pointing at nothing is not a partial
    // description — assistive technology drops it in silence, so a thumb naming
    // one id and rendering none is described by nothing at all. The error message
    // itself stays off the thumbs on purpose: it is about the range, and the group
    // below carries it once rather than both handles reading it out.
    $callerDescribedBy = $attributes->get('aria-describedby');
    $thumbDescribedBy = trim(($hint !== null && $error === null ? $id.'-hint' : '').' '.((string) ($callerDescribedBy ?? '')));
    $thumbDescribedBy = $thumbDescribedBy !== '' ? $thumbDescribedBy : null;
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // A `field` around this control renders its hint below it, and the thumbs are described by it
    // as by a hint of the slider's own (Support\FieldControl).
    $thumbDescribedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $thumbDescribedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);
    $thumbDescribedBy = trim(($thumbDescribedBy ?? '').' '.($helpId ?? ''));
    $thumbDescribedBy = $thumbDescribedBy !== '' ? $thumbDescribedBy : null;

    // aria-describedby has been routed to the thumbs — drop it from the
    // wrapper bag so it doesn't also render on the (now group) wrapper.
    // `name` is dropped for the same reason: the two hidden inputs render it
    // explicitly, each with its own bracketed key, and left in the bag it also lands
    // on the wrapper, where `name` is not a valid attribute on a grouping div.
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    $attributes = $attributes->except(['aria-describedby', 'name']);
    // A caller's `autofocus` goes to the lower handle, the first tab stop: on the wrapper it focuses nothing
    // (Support\FieldAttributes).
    $fieldAutofocus = \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);
    $attributes = $attributes->except('autofocus');
    // A caller's `x-model` would land on this wrapper, around the two hidden fields, and Alpine
    // would hand it the value of whichever sent `input` last: the upper end, never the range. It is
    // removed with the warning `UnboundModel` gives, and the range binds with `wire:model`.
    \Pushery\WireKit\Support\UnboundModel::drop('range-slider', $attributes);
@endphp

@php
    // The optimistic layer nests inside the slider's own scope, and the
    // direction is not interchangeable: a nested Alpine component's method
    // reads and writes its parent's properties through `this`, never the other
    // way around. So it has to be the child to reach `minVal`/`maxVal`, and the
    // thumbs have to be inside it to reach its `run()`.
    //
    // The bind is a tuple: a range is one value, not two — snapshot the
    // pair, restore the pair, and let an unchanged half be a no-op. A tuple of
    // plain property names rather than a getter pair on the component, because
    // that does not depend on how the two scopes get merged.
    // `$disabled`, not `$attributes->has('disabled')`: the flag is a declared prop
    // now, so it never reaches the attribute bag and the bag test would read false
    // for every disabled slider — arming an optimistic layer on a control that
    // cannot be operated.
    $optimisticConfig = ($optimistic === null || $disabled) ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => ['minVal', 'maxVal'],
        // The field's own error region. Without it the layer's generic "Could not save"
        // is the only thing a listener hears, and it beats the specific message the server
        // sent — the whole point of the arbitration is that a specific message wins, and it
        // cannot run against a region nobody pointed at.
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
        'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
        'debug' => (bool) config('app.debug'),
        // A second commit while one is in flight would resolve by whichever
        // answer arrives last — network timing, which is both wrong and
        // untestable.
        'mode' => 'reject',
        'messages' => [
            'pending' => __('wirekit::Saving'),
            'reverted' => __('wirekit::Could not save. Change undone.'),
        ],
    ]);

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($error) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

<div
    @if($inAlignedRow) data-wk-field @endif
    @unless($attributes->has('role')) role="group" @endunless
    @if($label) @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-labelledby="{{ $id }}-label" @endunless @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @endif
    {{-- On the group rather than on either thumb: the message is about the range, and a
         thumb-level describedby would read it out on both ends of it. --}}
    @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @elseif($hint) aria-describedby="{{ $id }}-hint" @endif
    {{-- On the group as well as on the thumbs: a reader who lands on the group before
         reaching either handle has to hear that the range is not editable. --}}
    @if($disabled) aria-disabled="true" @endif
    {{-- The dim is a wrapper class rather than a `disabled:` variant, because nothing
         here is a native form control the variant could hang off — the thumbs are
         `div[role="slider"]`, and the two inputs that do carry `disabled` are hidden. --}}
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses, $disabled ? 'opacity-[var(--opacity-wk-disabled)] cursor-not-allowed' : ''])) }}
    {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
         listener written on the tag hears one field (utils/focus-unit.js). --}}
    x-wk-focus-unit
>
    @if($label)
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" id="{{ $id }}-label" :required="$required">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && ! $label)
        {{-- An empty label track in a row that lines its fields up, held so that the slider stays
             on the middle one. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{-- The `wirekitRangeSlider` factory, registered by the WireKit bundle.
         Handles dual-thumb drag, keyboard stepping, and percent calculation. --}}
    {{-- The range travels on `data-wk-server-value`, not in `x-data`, so the expression is the
         same for every range: a Livewire morph that changed it would start the slider again, and
         the answer to a `wire:model.live` drag would put the handles back where the request left
         them. It is the range as the caller passed it, an end without a value empty: the factory
         holds it on the track the way the lines above do, and sends an end whose thumb does not
         show the stored value on the next move. --}}
    <div
        data-wk-server-value="{{ $minValue ?? '' }}/{{ $maxValue ?? '' }}"
        x-data="wirekitRangeSlider({ min: {{ $min }}, max: {{ $max }}, step: {{ $step }}, marksMap: {{ \Pushery\WireKit\Support\AlpinePayload::from((object) $rangeValueTextMap) }}, locale: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\IcuLocale::tag()) }}, separators: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\LocalizedNumber::separators()) }}, labelId: {{ \Pushery\WireKit\Support\AlpinePayload::from($clickLabelId) }} })"
        x-effect="remeasureOnValueChange()"
        class="relative"
        {{-- A disabled fieldset around the slider dims the track and thumbs, the dim the
             `disabled` prop gives the wrapper. Bound here because the wrapper sits outside this
             scope, and only while the prop leaves the slider enabled. --}}
        @unless($disabled)
            x-bind:class="fieldsetDisabled ? 'opacity-[var(--opacity-wk-disabled)] cursor-not-allowed' : ''"
        @endunless
        @if($resolvedShowValues)
            style="padding-top: 2rem;"
        @endif
    >
        @if($optimisticConfig)
            {{-- `display: contents` — this element's `relative` is the track's
                 containing block, and a real box here would move the thumbs. --}}
            <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
        @endif

        {{-- Hidden inputs for form submission. When the caller passed
             wire:model* on the component tag, also bind the matching
             nested-key directive to each input so Livewire picks up
             value updates as the user drags. --}}
        {{-- Static value as well as the bound one: the field is empty until Alpine
             boots, and a form submitted in that window sends nothing while the
             visible control already shows the value. Both come from the same PHP
             expression that feeds the factory, so they cannot drift. --}}
        <input
            type="hidden"
            @if($name !== '') name="{{ $name }}[min]" @endif
            value="{{ $initialMin }}"
            {{-- Native `disabled`, so a disabled range is omitted from the submitted
                 form the way every other disabled control is — the value the user
                 cannot change is not one the server should receive. --}}
            @disabled($disabled)
            :value="minVal"
            @if($wireModel) {{ $wireModelMin }}="{{ $wireModelKey }}.min" @endif
            x-ref="minInput"
            @if($formOwner) form="{{ $formOwner }}" @endif
        />
        <input
            type="hidden"
            @if($name !== '') name="{{ $name }}[max]" @endif
            value="{{ $initialMax }}"
            {{-- Same reason as the min input above. --}}
            @disabled($disabled)
            :value="maxVal"
            @if($wireModel) {{ $wireModelMax }}="{{ $wireModelKey }}.max" @endif
            x-ref="maxInput"
            @if($formOwner) form="{{ $formOwner }}" @endif
        />

        {{-- Track + thumbs.

             The thumbs must live inside the track div so their
             `top-1/2 -translate-y-1/2` resolves relative to the
             8px-tall track (centering the thumb vertically on the
             track line). As siblings of the track in the outer
             wrapper, their `top-1/2` would resolve to the middle of
             the full wrapper height (track + tooltip + edge labels +
             sr-only region) and they would drop below the track line
             instead of sitting centered on it.

             The inline `style="overflow: visible;"` on the track is
             load-bearing: the thumbs extend above + below the 8px
             track and the tooltip-style value-badge sits even further
             above the thumb, so any clipping here would hide them.
             --}}
        {{-- A click on the track brings the nearer handle to that point: the way to set a value
             with one pointer and no drag (WCAG 2.5.7). `wk-range-track` gives the 8px track a
             target of the minimum size a handle gets. The press is read as well, because the
             click that ends a handle's drag can land on the track too, and that one must not
             count. The track is light with an edge in the strong border color, as a progress
             bar's is: how far it reaches is part of what shows where the values stand, and the
             edge holds 3:1 against the page (WCAG 1.4.11). The edge is a shadow, which the
             chosen range covers where it runs, and the range takes the accent's text tone,
             which stands apart from the light track at 3:1 or more in every theme. With an error
             the edge takes the error color, as a field's border does: the group carries
             `aria-invalid="true"` for the slider's own error and for one the page sets. --}}
        <div
            class="wk-range-track relative h-2 rounded-full bg-[var(--color-wk-bg-muted)] inset-ring-[length:max(1px,var(--border-wk-width))] inset-ring-[var(--color-wk-border-strong)] [[aria-invalid=true]_&]:inset-ring-[var(--color-wk-border-error)]"
            style="overflow: visible;"
            x-ref="track"
            @unless($disabled)
                @pointerdown="pressTrack($event)"
                @click="clickTrack($event)"
            @endunless
        >
            {{-- Snap-to-step tick marks (decorative) — only for discrete
                 sliders with a readable number of steps. --}}
            @foreach($tickPercents as $tickPercent)
                <span aria-hidden="true" class="absolute top-1/2 -translate-y-1/2 h-2 w-px bg-[var(--color-wk-border-strong)]" style="left: {{ $tickPercent }}%;"></span>
            @endforeach

            {{-- Active range fill. `wk-range-fill` is the marker the stylesheet's forced-colors
                 rule selects, since this mode repaints the fill away. `w-0` holds it at nothing
                 where a `style-src` policy drops the style attribute, until the script sets it. --}}
            <div
                class="wk-range-fill absolute h-full w-0 rounded-full bg-[var(--color-wk-accent-text)]"
                style="left: {{ $startLow }}%; width: {{ $startHigh - $startLow }}%"
                :style="rangeFillStyle()"
            ></div>

            {{-- Min thumb. Static aria-valuenow / aria-valuemax mirror
                 the initial state so axe-core's pre-Alpine-init scan
                 sees a complete slider; Alpine then overrides
                 reactively. The current value bubbles above the thumb
                 as a tooltip-style badge that tracks the handle
                 horizontally (-translate-x-1/2 centers it on the thumb). --}}
            <div
                class="{{ $thumbClasses }} z-10"
                style="left: {{ $startLow }}%"
                :style="minThumbStyle()"
                {{-- A disabled thumb leaves the tab order and says so. `aria-disabled`
                     rather than removing `role="slider"`: the handle is still a slider,
                     it is a slider that cannot be moved, and that is what a reader has
                     to hear when they arrive on it from the group. --}}
                tabindex="{{ $disabled ? '-1' : '0' }}"
                @if($fieldAutofocus && ! $disabled) autofocus @endif
                @if($disabled) aria-disabled="true" @endif
                {{-- The same shape when a disabled fieldset around the slider locks it, which
                     the server cannot see: it disables native controls only. --}}
                @unless($disabled)
                    x-bind:tabindex="fieldsetDisabled ? '-1' : '0'"
                    x-bind:aria-disabled="fieldsetAriaDisabled"
                @endunless
                role="slider"
                aria-label="{{ $minThumbLabel }}"
                @if($thumbDescribedBy) aria-describedby="{{ $thumbDescribedBy }}" @endif
                {{-- On each thumb, the element a reader lands on: ARIA does not allow
                     `aria-required` on the group. --}}
                @if($required || $fieldRequired) aria-required="true" @endif
                aria-valuenow="{{ $initialMin }}"
                :aria-valuenow="minVal"
                {{-- The spoken value as the script starts it, so a mapped stop reads as its word
                     before the script runs too. A handle moves with the script alone, so the
                     text the server writes cannot go stale. --}}
                @if($bindRangeValueText) aria-valuetext="{{ $valueText($initialMin) }}" :aria-valuetext="valueTextFor(minVal)" @endif
                aria-valuemin="{{ $min }}"
                {{-- The ceiling this handle can actually hold, not the track's end.
                     Every path that moves the lower handle — `_setMin`, and through
                     it the arrows, the page keys, End and the pointer drag — stops
                     at `maxVal - step`, so announcing `maxVal` describes a value the
                     slider silently refuses. A reader hears "maximum 100", arrows to
                     90, and the handle stops while the announcement stays put: a
                     control that reads as hung when it is in fact obeying its own
                     rule. This is the one place the component says something untrue
                     about itself, and it is untrue in the direction a reader cannot
                     check.

                     `maxVal - step` is exactly reachable and not merely an upper
                     estimate — the clamp is `Math.min(value, maxVal - step)`, so
                     that number is the value the handle lands on, whether or not it
                     sits on the step grid. `max()` against the floor because nothing
                     clamps the initial values at mount: `:max-value` set nearer the
                     floor than one step would otherwise put valuemax below valuemin.

                     Static and bound, because they are two different moments. The
                     static one is what a scan sees before Alpine builds the scope;
                     leaving it uncorrected would make the rendered document and the
                     hydrated one disagree. --}}
                aria-valuemax="{{ max($min, $initialMax - $step) }}"
                :aria-valuemax="minThumbCeiling"
                {{-- Both thumbs report the same pending state, because
                     a range is one value and one value is one flight. Putting it
                     on the thumb that happened to move would make the state
                     depend on which end the user grabbed. The `role="group"`
                     wrapper cannot carry it either — that element sits outside
                     this layer's Alpine scope, so a binding placed there has
                     nothing to read. The scope is the whole obstacle: a role on
                     a `display: contents` element is exposed in the platform
                     accessibility tree together with its children, which is why
                     the segmented control puts its `radiogroup` on exactly that
                     shape. And a wrapper here would
                     carry no role of its own, so the pending state belongs on
                     the sliders a reader actually lands on. --}}
                @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                {{-- The APG slider keyboard model, in full. Up/Down, Home and End
                     are required keys of that pattern, not extras: a reader who
                     presses Home to reach the low end, or ArrowUp out of the
                     habit every vertical slider teaches, has to move the handle.
                     Page keys step ten at a time — `stepMin` takes a multiplier
                     on the step, so they share its clamp rather than repeating it.
                     Home/End land on the ends of this handle's travel, which for
                     the lower handle stops one step below the upper one. --}}
                @unless($disabled)
                    @keydown.arrow-right.prevent="stepMin(1)"
                    @keydown.arrow-left.prevent="stepMin(-1)"
                    @keydown.arrow-up.prevent="stepMin(1)"
                    @keydown.arrow-down.prevent="stepMin(-1)"
                    @keydown.page-up.prevent="stepMin(10)"
                    @keydown.page-down.prevent="stepMin(-10)"
                    @keydown.home.prevent="jumpMin(false)"
                    @keydown.end.prevent="jumpMin(true)"
                    @pointerdown="startDrag('min', $event)"
                @endunless
            >
                @wirekitLast($resolvedShowValues)
                    {{-- Edge-flush clamp. The bubble's containing block is the
                         thumb wrapper (a thumb-sized box centered on the
                         handle), so `left: ${minPercent}%` slides the bubble's
                         anchor across the THUMB's own width — 0% → the thumb's
                         outer-left edge, 100% → its outer-right edge, 50% → center
                         — and `translateX(-${minPercent}%)` aligns the bubble's own
                         box the same way. Net: at the far-left the bubble closes
                         flush with the circle's outer edge (not the track line a
                         half-thumb further in), at the far-right flush on the right,
                         centered in the middle. Anchoring on the thumb box auto-
                         scales with the coarse-pointer thumb size. The transform
                         carries no transition (only opacity does), so it snaps. --}}
                    <span
                        aria-hidden="true"
                        x-ref="minBubble"
                        :class="[_merged ? 'opacity-0' : 'opacity-100', _ready ? 'transition-opacity duration-[var(--transition-wk-duration)]' : '']"
                        style="left: {{ $startLow }}%; transform: translateX(-{{ $startLow }}%)"
                        :style="minBadgeStyle()"
                        class="absolute -top-8 rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] px-[var(--padding-wk-x-sm)] py-0.5 text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text)] tabular-nums whitespace-nowrap shadow-[var(--shadow-wk-sm)] pointer-events-none"
                        x-text="valueTextFor(minVal)"
                    >{{ $valueText($initialMin) }}</span>
                @endwirekitLast
            </div>

            {{-- Max thumb. Same static-fallback pattern as the min thumb. --}}
            <div
                class="{{ $thumbClasses }} z-20"
                style="left: {{ $startHigh }}%"
                :style="maxThumbStyle()"
                {{-- The same disabled shape as the min thumb — see the note there. --}}
                tabindex="{{ $disabled ? '-1' : '0' }}"
                @if($disabled) aria-disabled="true" @endif
                @unless($disabled)
                    x-bind:tabindex="fieldsetDisabled ? '-1' : '0'"
                    x-bind:aria-disabled="fieldsetAriaDisabled"
                @endunless
                role="slider"
                aria-label="{{ $maxThumbLabel }}"
                @if($thumbDescribedBy) aria-describedby="{{ $thumbDescribedBy }}" @endif
                {{-- On each thumb, the element a reader lands on: ARIA does not allow
                     `aria-required` on the group. --}}
                @if($required || $fieldRequired) aria-required="true" @endif
                aria-valuenow="{{ $initialMax }}"
                :aria-valuenow="maxVal"
                @if($bindRangeValueText) aria-valuetext="{{ $valueText($initialMax) }}" :aria-valuetext="valueTextFor(maxVal)" @endif
                {{-- The mirror of the lower handle's ceiling — see the note there.
                     `_setMax` clamps at `minVal + step`, so that, and not `minVal`,
                     is this handle's floor. --}}
                aria-valuemin="{{ min($max, $initialMin + $step) }}"
                :aria-valuemin="maxThumbFloor"
                aria-valuemax="{{ $max }}"
                {{-- The same pending state as the min thumb — see the note there. --}}
                @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                {{-- The same keyboard model as the min thumb — see the note there.
                     Mirrored at the ends: Home lands one step above the lower
                     handle, End on the track maximum. --}}
                @unless($disabled)
                    @keydown.arrow-right.prevent="stepMax(1)"
                    @keydown.arrow-left.prevent="stepMax(-1)"
                    @keydown.arrow-up.prevent="stepMax(1)"
                    @keydown.arrow-down.prevent="stepMax(-1)"
                    @keydown.page-up.prevent="stepMax(10)"
                    @keydown.page-down.prevent="stepMax(-10)"
                    @keydown.home.prevent="jumpMax(false)"
                    @keydown.end.prevent="jumpMax(true)"
                    @pointerdown="startDrag('max', $event)"
                @endunless
            >
                @wirekitLast($resolvedShowValues)
                    {{-- Edge-flush clamp — mirror of the min bubble, keyed to
                         maxPercent so the max thumb's bubble closes flush with the
                         circle's outer-right edge at 100% (and outer-left at 0%). --}}
                    <span
                        aria-hidden="true"
                        x-ref="maxBubble"
                        :class="[_merged ? 'opacity-0' : 'opacity-100', _ready ? 'transition-opacity duration-[var(--transition-wk-duration)]' : '']"
                        style="left: {{ $startHigh }}%; transform: translateX(-{{ $startHigh }}%)"
                        :style="maxBadgeStyle()"
                        class="absolute -top-8 rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] px-[var(--padding-wk-x-sm)] py-0.5 text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text)] tabular-nums whitespace-nowrap shadow-[var(--shadow-wk-sm)] pointer-events-none"
                        x-text="valueTextFor(maxVal)"
                    >{{ $valueText($initialMax) }}</span>
                @endwirekitLast
            </div>

            @wirekitLast($resolvedShowValues)
                {{-- Merged badge: when the thumbs sit close enough that the two
                     individual badges would overlap (_measureBubbles), show one
                     "min – max" badge centered between them instead.

                     Structure mirrors a thumb + its badge: an outer wrapper at
                     `top-1/2 -translate-y-1/2` (vertically centered on the track,
                     exactly like a thumb div) carries the horizontal `:style`
                     left, and the inner badge sits at `-top-8 left-1/2
                     -translate-x-1/2` (exactly like the per-thumb badges). Sharing
                     the identical positioning recipe guarantees the merged badge
                     sits at the same height as the individual badges — a bare
                     `-top-8` off the track sat ~4px lower, because the track top is
                     above the thumb-centered origin the individual badges use.

                     Visibility is an opacity toggle on the same `_merged` flag the
                     individual badges read (they use `!_merged`) — never `x-show`.
                     `x-show` writes `display:none` into the `style` attribute, but
                     this element also needs a `:style` left binding, and Alpine
                     re-renders `:style` on every thumb move — clobbering x-show's
                     `display:none` and making the merged badge reappear, so both
                     badge sets showed at once whenever a thumb moved. Keeping
                     opacity in `class` (via `:class`) leaves `:style` free for
                     `left`, so the two bindings never fight and the individual vs
                     merged badges stay strictly mutually exclusive. --}}
                {{-- "Phantom thumb": same positioning + size recipe as a real
                     thumb (top-1/2 -translate-y-1/2 -translate-x-1/2 wk-range-thumb)
                     but invisible and non-interactive. It carries the same
                     `border-2` as a real thumb (transparent here) so its
                     border-box height is pixel-identical: -translate-y-1/2 then
                     shifts this wrapper by the exact same amount as a real thumb,
                     landing the inner badge at the same Y as the per-thumb badges.
                     Without the matching border the real thumb's 2px border
                     nudged its badge ~2px off the merged badge's row. --}}
                <div
                    class="wk-range-phantom absolute top-1/2 -translate-y-1/2 -translate-x-1/2 wk-range-thumb border-2 border-transparent pointer-events-none"
                    style="left: {{ ($startLow + $startHigh) / 2 }}%"
                    :style="mergedBadgeStyle()"
                >
                    {{-- Empty and hidden as the script starts it, so it waits under `x-cloak` rather
                         than standing as an empty pill until then. --}}
                    <span
                        aria-hidden="true"
                        x-cloak
                        :class="[_merged ? 'opacity-100' : 'opacity-0', _ready ? 'transition-opacity duration-[var(--transition-wk-duration)]' : '']"
                        class="absolute -top-8 left-1/2 -translate-x-1/2 rounded-[var(--radius-wk-sm)] bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] px-[var(--padding-wk-x-sm)] py-0.5 text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text)] tabular-nums whitespace-nowrap shadow-[var(--shadow-wk-sm)] z-30"
                        x-text="mergedBadgeText()"
                    ></span>
                </div>
            @endwirekitLast
        </div>

        {{-- Edge labels show the slider bounds ($min and $max) — never
             the current values. The current values bubble above each
             thumb (see badges above) and follow the handles when dragged.
             aria-live region keeps screen-readers in sync with the
             current selection without duplicating the visible bound
             labels (which are constant). --}}
        <div class="mt-3 flex justify-between text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)] tabular-nums">
            <span>{{ $valueText($min) }}</span>
            <span>{{ $valueText($max) }}</span>
        </div>
        <div class="sr-only" aria-live="polite">
            {{-- The seed is the sentence the binding writes, from the same catalog entry and with
                 the same text for a marked value, so a reader before Alpine starts, or without
                 JavaScript, hears it in the page's language. --}}
            <span x-text="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Range: :from to :to')) }}.replace(':from', valueTextFor(minVal)).replace(':to', valueTextFor(maxVal))">{{ __('wirekit::Range: :from to :to', ['from' => $valueText($initialMin), 'to' => $valueText($initialMax)]) }}</span>
        </div>

        @if($optimisticConfig)
            {{-- Its own region, marked, and not the polite one above: that one
                 tracks the value while you drag, this one carries the promise
                 and its withdrawal. Rendered unconditionally and starting
                 empty — a region that arrives with its text is a new node, and
                 nothing is announced at all. --}}
            <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
            </div>
        @endif
    </div>

    {{-- Same shape as `input`: one region, error winning over hint, announced politely so
         it does not interrupt what the reader is doing.

         This block arrived to replace a standalone hint-only paragraph and the older one
         was left standing, so for as long as the slider could show an error it also
         printed its hint twice and minted `id="…-hint"` twice — an ambiguous idref for
         the very describedby composed above. One emitter, and only one. --}}
    @if($errorAwaited || $error)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. Empty, it takes no room and no track (`data-wk-field-error`,
             dist/wirekit.css). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $error ?: '' }}</p>
    @endif
    @wirekitLast(! $error && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @elseif(! $error && $inAlignedRow)
        {{-- Nothing below the slider, and the track still ends here, or the row's next field
             would be pulled up into it. --}}
        <span data-wk-field-part="message" aria-hidden="true"></span>
    @endwirekitLast
</div>
