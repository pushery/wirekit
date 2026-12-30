{{-- optimistic-ui: supported
     This layer does not own the value it shows. The optimistic scope nests inside
     this component and binds to `rating`; the direction is not interchangeable,
     because a nested Alpine component reads and writes its parent's properties
     and never the reverse.

     Its labels are not in the way: the per-star label names the button's
     position, so building it on the server is correct and does not block the
     announcement the way a value-bearing label does. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade would fold
    // it into the bag and it would land on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk — and StrictnessGate would not
    // complain, because `required` is in its HTML passthrough list. The result would be a
    // required field that submits empty, in the same form as a plain input that behaves
    // correctly.
    'required' => false,
    // The Livewire method this rating should call, when it should show the new
    // score before the server has agreed to it. Null (the default) renders the plain
    // rating.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer spreads `args` into the call.
    'optimisticArgs' => [],
    'label' => null,
    // `error` is declared, as `label` is: undeclared, `:error` on a rating would land in the
    // attribute bag and render as a stray HTML attribute — a validation message the developer
    // wrote, silently not shown, on a control that is part of forms.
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
    'value' => 0,
    'max' => config('wirekit.components.rating.max', 5),
    'icon' => 'star',
    // Let the reader take the score back.
    //
    // This control implements the ARIA radiogroup model, and a radiogroup has
    // no way back to "nothing chosen" — a native radio cannot be deselected
    // from the keyboard either. By that measure the default is correct, which
    // is why this is a prop and not a new default: lowering the floor for
    // everybody would change a documented model for every caller.
    //
    // It is opt-in because the two places a rating is most often used are not
    // radiogroups in spirit. A filter facet and an optional form field both
    // need "no opinion" to survive a mis-click; without it the server receives
    // a score nobody meant to give, and the zero state this component renders
    // and documents is reachable only until the first interaction.
    //
    // The gesture is picking the chosen star again, plus stepping down past the
    // first one. Not a separate clear control: it would put a permanent extra
    // element and an extra tab stop on every rating on the page — including the
    // majority that never clear — and it needs a label and a position that only
    // the call site knows.
    'clearable' => false,
    'readonly' => false,
    // Takes the rating out of use and keeps it on the page, the way `segmented-control` does:
    // the group stays one tab stop and is announced as unavailable (`aria-disabled`), no click or
    // key changes the score, and the hidden field is left out of what a form submits. Declared
    // rather than left to the attribute bag, where it lands on the wrapper div and nothing reads
    // it. A readonly rating has no control to disable, so `readonly` wins.
    'disabled' => false,
    'size' => config('wirekit.components.rating.size', 'md'),
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'rating', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $readonly = BooleanProp::from($readonly, false, 'rating', 'readonly');
    $clearable = BooleanProp::from($clearable, false, 'rating', 'clearable');
    $required = BooleanProp::from($required, false, 'rating', 'required');
    $disabled = BooleanProp::from($disabled, false, 'rating', 'disabled') && ! $readonly;

    // A readonly rating records a score and puts no form field on the page, so a caller's
    // `wire:model` has nothing to bind.
    if ($readonly) {
        \Pushery\WireKit\Support\StrictnessGate::warnWireModelInAModeWithoutOne('rating', $attributes->getAttributes(), 'while `readonly`', 'A readonly rating shows the score given as `value`.');
    }

    // A whole number of stars, at least one and at most a hundred. A max that holds no positive
    // number takes the configured default: a text would compare as text in the star loop below,
    // which then never ends, and a count without a ceiling draws a star per unit until the request
    // runs out of memory.
    $max = max(1, \Pushery\WireKit\Support\NumericProp::capped(\Pushery\WireKit\Support\NumericProp::positive(
        $max,
        \Pushery\WireKit\Support\NumericProp::positive(config('wirekit.components.rating.max', 5), 5),
        'rating', 'max',
    ), 100, 'rating', 'max'));

    // The seed carries no key for the feature while it is off. It is an attribute
    // a Livewire morph rewrites, and Alpine re-initializes on the change — so a
    // key added unconditionally would be a key added to every render of every
    // rating, for a feature almost none of them ask for.
    $ratingSeed = '{ max: '.$max.($clearable ? ', clearable: true' : '').($disabled ? ', disabled: true' : '').' }';

    use Pushery\WireKit\WireKit;
    use Pushery\WireKit\Support\LocalizedNumber;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('rating', $attributes->getAttributes());

    // An unknown `icon` is reported (Support\StrictnessGate) and renders as `star`; a bound `null`
    // or empty string is `star` without a word.
    $icon = \Pushery\WireKit\WireKit::validateProp('rating', 'icon', \Pushery\WireKit\Support\NumericProp::text($icon ?: 'star'), ['star', 'heart', 'circle', 'square', 'diamond', 'thumb']);

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('rating', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // The hidden input gives the score as text, and Livewire takes the server's echo of an `int`
    // or `float` property for a change and writes it over a newer score: a binding to one gets
    // `.number` and sends a number (Support\NumericModel).
    $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);


    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'rating-'); // page-unique DOM id; see Support\DomId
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
     * The Laravel validation bag, read as every other form control reads it:
     * `FieldError::message($errors, $name, $error)`. Without it, after a failed
     * `$this->validate()` every other control would show its message and this one nothing —
     * in the same form, on the same submit. The explicit prop still wins; the bag is the
     * fallback, exactly as in input.blade.php.
     */
    $error = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    // Strip the caller's `id` and `name` from the bag: the deduped $id is rendered
    // explicitly as id="{{ $id }}", so leaving it in the bag would emit a second,
    // conflicting id attribute. `name` belongs on the hidden input below, which renders
    // it explicitly — left in the bag it also lands on the wrapper, where `name` is not
    // a valid attribute at all and does nothing but fail a validator.
    $attributes = $attributes->except(['id', 'name']);

    // One description list for the control: the component's own id first, then a caller's
    // aria-describedby. Written as separate attributes, the parser would keep only the first
    // copy, so a caller's description would be dropped or push the component's own out.
    // A readonly rating describes nothing of its own, so a caller's list goes on its image alone.
    $callerDescribedBy = trim((string) $attributes->get('aria-describedby', ''));
    // A caller's `aria-labelledby` names the control and wins over the component's own name, as
    // their `aria-label` does; on the wrapper it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    // Inside a labeled field the field's label names the radiogroup by reference, as this
    // component's own label does; a readonly rating is a picture named by its score, and takes
    // none (Support\FieldControl).
    $fieldLabelId = ! $readonly && ! filled($label) && blank(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label')) && $callerLabelledBy === null && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel(null)
        : null;
    $describedBy = trim(($error ? $id.'-error' : ($hint ? $id.'-hint' : '')).' '.$callerDescribedBy);
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // Markup a caller puts after the label and its help, in their row (partials/label-after).
    $hasLabelAfter = \Pushery\WireKit\Support\SlotContent::given($labelAfter ?? null);
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);
    $describedBy = trim($describedBy.' '.($helpId ?? ''));
    // A required rating that a submit found empty says so under the stars (partials/required-message),
    // unless the server's own message for the field already stands there.
    $requiredMessageId = $required && ! $readonly && ! $error ? $id.'-required' : null;
    // `aria-invalid` from the page goes to the group a reader lands in, with an `aria-errormessage`
    // of the page; on the wrapper they mark nothing. With an error of its own the group writes
    // the attribute itself, and the binding of a required message keeps the page's mark as its
    // answer where it has no message to give.
    $pageInvalid = $error ? null : \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-invalid');
    $pageInvalid = $pageInvalid === true ? 'true' : (is_string($pageInvalid) && $pageInvalid !== '' ? $pageInvalid : null);
    $pageErrorMessage = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-errormessage');
    $pageErrorMessage = is_string($pageErrorMessage) && trim($pageErrorMessage) !== '' ? $pageErrorMessage : null;
    $describedBy = trim($describedBy.' '.($requiredMessageId ?? ''));

    $wrapperClasses = WireKit::resolveClasses('rating', 'base', implode(' ', [
        'inline-flex flex-col gap-[var(--gap-wk-xs)]',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // A filled star is a graphic, so it takes the warning intent's text tone, which stands at 3:1
    // on the page where the warning fill stood at 2.13:1. A rating its developer recolored by
    // setting `--color-wk-warning` on it, inline or through a personalized class, keeps drawing
    // in that color: that is how this component has been recolored.
    $recolored = str_contains((string) $attributes->get('style', ''), '--color-wk-warning')
        || str_contains((string) $attributes->get('class', '').' '.$wrapperClasses, '--color-wk-warning:');

    if ($recolored) {
        $attributes = $attributes->merge(['style' => '--wk-rating-fill: var(--color-wk-warning);']);
    }

    // Icon size scales with the size prop
    $iconSize = match ($size) {
        'sm' => 'h-4 w-4',
        'lg' => 'h-8 w-8',
        default => 'h-6 w-6',
    };

    // A star a pointer aims at is at least the minimum target (WCAG 2.5.8). At `sm` the 16px icon
    // stands in the middle of a button that size, so the stars sit a little wider apart; a larger
    // icon is the target on its own. Overlapping hit areas would not do: the spacing exception asks
    // for areas that do not meet.
    $starTargetClass = match ($size) {
        'sm' => 'inline-grid place-items-center min-h-[var(--size-wk-target-min)] min-w-[var(--size-wk-target-min)]',
        default => '',
    };

    // Icon shapes — each entry defines a viewBox and SVG path.
    // All paths are designed for a 24x24 viewBox.
    $iconShapes = [
        'star' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z',
        ],
        'heart' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z',
        ],
        'circle' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20z',
        ],
        'square' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M5 3a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H5z',
        ],
        'diamond' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M12 2L2 12l10 10 10-10L12 2z',
        ],
        'thumb' => [
            'viewBox' => '0 0 24 24',
            'path' => 'M2 20h2V10H2v10zm20-9a2 2 0 0 0-2-2h-6.31l.95-4.57.03-.32c0-.41-.17-.79-.44-1.06L13.17 2 7.59 7.59C7.22 7.95 7 8.45 7 9v10a2 2 0 0 0 2 2h9c.83 0 1.54-.5 1.84-1.22l3.02-7.05c.09-.23.14-.47.14-.73V11z',
        ],
    ];

    // Fallback to star if icon name is unknown
    $shape = $iconShapes[$icon] ?? $iconShapes['star'];

    // A value is a number as PHP reads one: an int, a float, or a numeric string such as the "4.50" a
    // decimal cast stores. Read as a number, "4,5" would draw 4 stars and a word none, so anything
    // else is reported while you develop and, in production, counts as no rating rather than a wrong
    // one.
    $value = \Pushery\WireKit\Support\NumericProp::orNullReported($value, 'rating', 'value') ?? 0;

    // Support fractional values for readonly display (e.g. 3.78 average).
    // Interactive mode always clamps to integers.
    $numericValue = max(0, min((float) $value, (float) $max));
    $clamped = $readonly ? $numericValue : (int) $numericValue;

    // What a readonly rating announces. The component renders a partial star via
    // clip-path, so rounding here would make the picture and the words disagree —
    // it draws 4.2 and would say "4". maxPrecision keeps that precision while
    // dropping a trailing zero, so a clean 4 does not announce as "4.0" — or as
    // a localized "4,0".
    $announcedValue = $readonly ? LocalizedNumber::format((float) $numericValue, maxPrecision: 1) : $numericValue;
    $fullStars = (int) floor($numericValue);
    $fraction = $numericValue - $fullStars; // 0.0–0.99 for partial star
@endphp

@php
    // The optimistic layer nests inside this component rather than wrapping it,
    // and that direction is not interchangeable: a nested Alpine component's
    // method reads and writes its parent's properties through `this`, never the
    // other way around. So it has to be the child to reach `rating`, and the
    // star buttons have to be inside it to reach its `run()`.
    //
    // `after: '_notify'` is what keeps a plain HTML form honest — the hidden
    // input is synced there, and without the call a rollback would leave the
    // form submitting the score that was just taken back.
    $optimisticConfig = ($optimistic === null || $readonly || $disabled) ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'rating',
        'after' => '_notify',
        // The field's own error region. Without it the layer's generic "Could not save"
        // is the only thing a listener hears, and it beats the specific message the server
        // sent — the whole point of the arbitration is that a specific message wins, and it
        // cannot run against a region nobody pointed at.
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
        'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
        'debug' => (bool) config('app.debug'),
        // A second pick while one is in flight would resolve by whichever answer
        // arrives last — network timing, which is both wrong and untestable.
        'mode' => 'reject',
        'messages' => [
            'pending' => __('wirekit::Saving'),
            'reverted' => __('wirekit::Could not save. Change undone.'),
        ],
    ]);

    // A caller's `x-ref` belongs to the caller's component. The caller's attributes land on our
    // root, and a root registers a ref on itself, where the caller's `$refs` never reads it.
    // The name moves to `x-wk-ref`, which registers the root on the root above it: the root is
    // also the outermost element, so it carries `data-wk-ref-scope` itself
    // (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `autofocus` goes to the star that holds the tab stop: on the wrapper it focuses nothing
    // (Support\FieldAttributes).
    $fieldAutofocus = \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);
    $attributes = $attributes->except('autofocus');
@endphp

<div
    {{ $attributes->except(['aria-label', 'aria-labelledby', 'aria-describedby', 'aria-invalid', 'aria-errormessage'])->whereDoesntStartWith('wire:model')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses])) }} data-wk-sr-host
    {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
         listener written on the tag hears one field (utils/focus-unit.js). --}}
    x-wk-focus-unit
    @if($callerRef !== '') data-wk-ref-scope x-wk-ref="{{ $callerRef }}" @endif
    {{-- The server's own channel — see segmented-control for why this is a
         plain attribute rather than the hidden input this component binds. --}}
    data-wk-server-value="{{ $clamped }}"
        {{-- The observed value is not interpolated into the seed, and that is
             deliberate: a Livewire morph rewrites `x-data`, Alpine re-initializes
             on the change, and an effect queued against the pre-morph scope then
             writes the pre-morph value last. Keeping this attribute
             byte-identical across renders leaves the scope alone, so
             `data-wk-server-value` + observeServerValue is the one update path.
             The factory reads that same attribute at init. --}}
    x-data="wirekitRating({{ $ratingSeed }})"
>
    @if($label)
        @if($readonly)
            {{-- Plain text, not <label>. A readonly rating renders no form field
                 for a label to point at, so a <label for="…"> here would name an
                 element that does not exist — and a <label> with no control is
                 not a label at all, it is an orphan that assistive tech may drop
                 on the floor along with the text inside it. --}}
            @if(filled($help) || $hasLabelAfter)
                {{-- The help still explains the rating; with no control to describe, the
                     tooltip on the button is all of it. A mark follows them, as it does
                     after any field's label. --}}
                <div data-wk-label-row class="{{ $hasLabelAfter ? 'flex flex-wrap items-center gap-x-[var(--gap-wk-sm)] gap-y-[var(--gap-wk-xs)]' : 'flex items-center gap-[var(--gap-wk-xs)]' }}">@if($hasLabelAfter)<span class="inline-flex min-w-0 items-center gap-[var(--gap-wk-xs)]">@endif
                    <span data-wk-field-label class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]">{{ $label }}</span>
                    @if(filled($help))
                    @include('wirekit::components.partials.field-help', ['helpText' => $help, 'helpName' => (string) $label, 'helpId' => null, 'helpField' => (string) ($name !== '' ? $name : $id)])
                    @endif
                    @if($hasLabelAfter)</span>@include('wirekit::components.partials.label-after', ['labelAfter' => $labelAfter])@endif
                </div>
            @else
                <span data-wk-field-label class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]">{{ $label }}</span>
            @endif
        @else
            {{-- No `for`, deliberately. The only element carrying `$id` is the hidden
                 input below, and a hidden input is not a labelable element — a `for`
                 would resolve to nothing at all, and the visible text would be an orphan
                 while the group named itself separately. The control here is the group,
                 so the group is named by this label. --}}
            <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" id="{{ $id }}-label" :required="$required">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
        @endif
    @endif

    {{-- Hidden input for form submission / wire:model.

         Only when the rating is a control. A readonly rating is a record of what
         someone gave — displaying it must not put a form field on the page, or
         a product grid would ship one stray field per card, with a name
         regenerated on every render that the developer could not even exclude
         from a submit. --}}
    @if($optimisticConfig)
        {{-- The optimistic scope opens above the hidden input, not below it.
             `_notify()` finds that input with `closest('[x-data]')` — and once
             this layer is on the page, the nearest x-data from inside it is
             this element. An input left outside would simply not be found, so
             the after-hook would run and do nothing: no error, no event, and a
             wire:model that never hears about the rollback. --}}
        <div x-data="wirekitOptimistic({{ $optimisticConfig }})">
    @endif

    @unless($readonly)
        {{-- The static `value` is not redundant next to `:value`. Alpine only
             writes the bound value once it has booted, so between render and
             hydration — and permanently, if Alpine never evaluates at all — the
             field would carry an empty value while the stars show a score, and a
             form submitted in that window would silently send nothing. The static
             attribute makes the field agree with what is on screen from the
             first paint; `:value` takes over the moment Alpine runs. --}}
        {{-- A disabled field is left out of the form data, as a native one is. --}}
        <input type="hidden" id="{{ $id }}" @if($name !== '') name="{{ $name }}" @endif value="{{ $clamped }}" :value="rating" {{ $attributes->whereStartsWith('wire:model') }} @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif />
        {{-- The browser validates no hidden field, so a required rating stops an empty submit
             through a stand-in of its own. --}}
        @if($required)
            @include('wirekit::components.partials.required-check', ['requiredFormOwner' => $formOwner, 'requiredDisabled' => $disabled])
        @endif
    @endunless

    {{-- Two different things wear the same stars.

         A readonly rating is a picture of a score: role="img" with one name, and
         nothing inside it to operate. Not role="radiogroup" with every filled
         star aria-checked="true": a radiogroup is single-select by definition,
         so a 4-star rating would announce four simultaneously selected radios
         ("4 stars, selected, 3 stars, selected, …") and invite the reader to
         interact with something inert.

         An interactive rating really is a radiogroup: picking a score is choosing
         one of five. --}}
    <div
        @if($readonly)
            role="img"
            {{-- The score, not the label. A visible label is already read as text
                 right above these stars, so naming the image with it would say it
                 twice and lose the number — "Average rating, image" tells the
                 reader nothing about what was rated. Read together it comes out
                 as "Average rating — 4.2 out of 5 stars". The maximum chooses
                 the form of the noun it precedes.

                 An explicit aria-label still wins: the caller knows their page. --}}
            @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @else aria-label="{{ \Pushery\WireKit\Support\BlankName::first(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), \Pushery\WireKit\Support\Plural::choice('wirekit:::value out of :max stars', $max, ['value' => $announcedValue, 'max' => $max])) }}" @endif
            @if($callerDescribedBy !== '') aria-describedby="{{ $callerDescribedBy }}" @endif
        @else
            role="radiogroup"
            @if($required || $fieldRequired) aria-required="true" @endif
            {{-- On the group and on each star, as `segmented-control` does: the group says
                 it is unavailable, and so does the star a reader lands on. --}}
            @if($disabled) aria-disabled="true" @endif
            {{-- `aria-labelledby` points at the visible label, so the name a reader hears is
                 the text on the screen rather than a second copy of it. An explicit
                 `aria-label` from the caller still wins: they know their page, and
                 `aria-labelledby` would otherwise silently outrank what they wrote. --}}
            @if($callerLabelledBy)
                aria-labelledby="{{ $callerLabelledBy }}"
            @elseif(filled($label) && blank(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label')))
                aria-labelledby="{{ $id }}-label"
            @elseif($fieldLabelId)
                aria-labelledby="{{ $fieldLabelId }}"
            @else
                aria-label="{{ \Pushery\WireKit\Support\BlankName::first(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), $label, __('wirekit::Rating')) }}"
            @endif
            {{-- On the group, not on each star: the message is about the rating, and
                 repeating it on five buttons would read it out five times. --}}
            @if($error)
                aria-invalid="true"
            @elseif($requiredMessageId)
                @if($pageInvalid !== null) aria-invalid="{{ $pageInvalid }}" @endif
                x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
            @elseif($pageInvalid !== null)
                aria-invalid="{{ $pageInvalid }}"
            @endif
            @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @endif
        @class(['inline-flex gap-0.5', 'opacity-[var(--opacity-wk-disabled)]' => $disabled])
    >
        @for($i = 1; $i <= $max; $i++)
            @if($readonly)
                {{-- Readonly: use <span> instead of <button> — not interactive.
                     Supports fractional fill via clip-path on partial stars. --}}
                @php
                    $isFull = $i <= $fullStars;
                    $isPartial = !$isFull && $i === $fullStars + 1 && $fraction > 0;
                    $isEmpty = !$isFull && !$isPartial;
                @endphp
                {{-- Silent: the container above already said "4.2 out of 5
                     stars". Naming each star would repeat the score five times. --}}
                <span aria-hidden="true" class="cursor-default">
                    @wirekitLast($isPartial)
                        {{-- Partial icon: two overlapping SVGs — empty behind, filled clipped in front.

                             `block`, not `inline-block`: every full/empty star is a
                             bare <svg>, which Preflight renders display:block, so they
                             sit flush at the top of the flex item. An inline-block
                             wrapper instead baseline-aligns against the surrounding
                             line box, so whenever the strut's ascent (driven by the
                             inherited line-height) exceeds the icon height, the partial
                             star drops by the difference. Block-level makes its box
                             model identical to its siblings. --}}
                        <span class="relative block {{ $iconSize }}">
                            {{-- Empty icon background --}}
                            <svg aria-hidden="true" class="{{ $iconSize }} text-[color:var(--color-wk-text-subtle)] fill-none absolute inset-0" viewBox="{{ $shape['viewBox'] }}" stroke="currentColor" stroke-width="1.5">
                                <path d="{{ $shape['path'] }}"/>
                            </svg>
                            {{-- Filled icon foreground, clipped to the fractional width. The part left
                                 unfilled rides in a custom property, and the classes cut it from the end
                                 side, which is the left in a page written from right to left. Without the property, as
                                 where a policy drops the style, the star is cut whole and stays empty. --}}
                            <svg aria-hidden="true" class="{{ $iconSize }} text-[color:var(--wk-rating-fill,var(--color-wk-warning-text))] fill-[var(--wk-rating-fill,var(--color-wk-warning-text))] absolute inset-0 [clip-path:inset(0_var(--wk-rating-cut,100%)_0_0)] rtl:[clip-path:inset(0_0_0_var(--wk-rating-cut,100%))]" viewBox="{{ $shape['viewBox'] }}" stroke="currentColor" stroke-width="1.5" style="--wk-rating-cut: {{ (1 - $fraction) * 100 }}%">
                                <path d="{{ $shape['path'] }}"/>
                            </svg>
                        </span>
                    @else
                        <svg
                            aria-hidden="true"
                            class="{{ $iconSize }} {{ $isFull ? 'text-[color:var(--wk-rating-fill,var(--color-wk-warning-text))] fill-[var(--wk-rating-fill,var(--color-wk-warning-text))]' : 'text-[color:var(--color-wk-text-subtle)] fill-none' }}"
                            viewBox="{{ $shape['viewBox'] }}"
                            stroke="currentColor"
                            stroke-width="1.5"
                        >
                            <path d="{{ $shape['path'] }}"/>
                        </svg>
                    @endwirekitLast
                </span>
            @else
                {{-- Interactive: clickable buttons with hover/keyboard support.
                     Static aria-checked mirrors the initial value for axe-core's
                     pre-Alpine-init scan; Alpine overrides reactively. --}}
                <button
                    type="button"
                    role="radio"
                    data-wk-rating-star
                    {{-- Equality, not the fill threshold — and both attributes have
                         to agree on that.

                         The readonly branch above records why: a radiogroup is
                         single-select, so marking every star up to the score
                         announces "4 stars, selected, 3 stars, selected, …" and
                         leaves the reader unable to tell which score is chosen.
                         The reactive binding has to compare the way the static
                         markup does, or the defect would return the moment
                         Alpine booted, on the one path a pre-hydration scan
                         cannot see.

                         The fill is a different question and legitimately keeps
                         `>=`: three lit stars are how a score of three looks.
                         That threshold lives in the SVG `:class` below, where it
                         says something about paint rather than about state. The
                         roving `:tabindex` further down already compares for
                         equality, for the same single-select reason. --}}
                    {{-- Read through int(): `(int)` on a value beyond the integer range warns on PHP 8.5. The
                         value is a number here already, so naming it reports nothing twice. --}}
                    aria-checked="{{ \Pushery\WireKit\Support\NumericProp::int($value, 0, 'rating', 'value') === $i ? 'true' : 'false' }}"
                    :aria-checked="rating === {{ $i }} ? 'true' : 'false'"
                    {{-- Translated, like every other label on this component. And
                         built on the server on purpose: this names the button's
                         position, which never changes — unlike a label that
                         embeds the current value, where server-side
                         pluralization is exactly what blocks an optimistic
                         update from being announced correctly. --}}
                    aria-label="{{ \Pushery\WireKit\Support\Plural::choice('wirekit:::count star|:count stars', $i) }}"
                    {{-- `aria-disabled`, not the native attribute: a natively disabled star
                         leaves the tab order, and a group whose every star has left it
                         disappears from keyboard navigation. With no handler bound, a click
                         or a key does nothing, and the star a reader lands on says why. --}}
                    @if($disabled)
                        aria-disabled="true"
                    @elseif($optimisticConfig)
                        {{-- run() writes through the binding, announces, and
                             fires the Livewire method; select() would write the
                             value directly and skip the snapshot.

                             `clearTarget()` rather than a ternary spelled out
                             here: run() takes the value to show while the
                             request is in flight, and whether picking this star
                             means "set it" or "take it back" is the rating
                             factory's decision — the same one select() makes on
                             the non-optimistic path. A nested call parses under
                             Alpine's CSP grammar. --}}
                        @click="run(clearTarget({{ $i }}))"
                        x-bind:aria-busy="isPending"
                    @else
                        @click="select({{ $i }})"
                    @endif
                    @unless($disabled)
                        @mouseenter="hovered = {{ $i }}"
                        @mouseleave="hovered = 0"
                        {{-- Radiogroup keyboard model (APG): both axes move the
                             selection, Home/End jump to the ends. ArrowUp is more and
                             ArrowDown less; a side key moves toward its side, so Right
                             Arrow is more on a page that reads from the left and Left
                             Arrow on one that reads from the right, where the stars run
                             from the right. --}}
                        @keydown.arrow-right.prevent="$wkInlineStep($event) === 1 ? stepUp() : stepDown()"
                        @keydown.arrow-up.prevent="stepUp()"
                        @keydown.arrow-left.prevent="$wkInlineStep($event) === 1 ? stepUp() : stepDown()"
                        @keydown.arrow-down.prevent="stepDown()"
                        @keydown.home.prevent="selectFirst()"
                        @keydown.end.prevent="selectLast()"
                    @endunless
                    {{-- The roving tab stop, written twice on purpose — the same shape the
                         hidden input above uses for its value, and for the same reason.
                         `:tabindex` is an Alpine binding, so until Alpine runs there is no
                         tabindex at all and every star is a tab stop: a reader tabbing into
                         a five-star rating before boot passes through five controls where
                         the pattern promises one. The static attribute makes the first paint
                         agree with the roving model; the binding takes over the moment
                         Alpine runs.

                         `$clamped` is cast to int on this branch (a fractional value exists
                         only in the readonly rendering, which has no radiogroup), so the two
                         expressions compare the same way. --}}
                    tabindex="{{ ($clamped === $i) || ($clamped === 0 && $i === 1) ? '0' : '-1' }}"
                    @if($fieldAutofocus && (($clamped === $i) || ($clamped === 0 && $i === 1))) autofocus @endif
                    :tabindex="rating === {{ $i }} || (rating === 0 && {{ $i }} === 1) ? '0' : '-1'"
                    class="{{ $starTargetClass }} transition-colors duration-[var(--transition-wk-duration)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)] {{ $disabled ? 'cursor-not-allowed' : 'cursor-pointer' }}"
                >
                    <svg
                        aria-hidden="true"
                        class="{{ $iconSize }} transition-colors duration-[var(--transition-wk-duration)]"
                        :class="(hovered >= {{ $i }} || (!hovered && rating >= {{ $i }}))
                            ? 'text-[color:var(--wk-rating-fill,var(--color-wk-warning-text))] fill-[var(--wk-rating-fill,var(--color-wk-warning-text))]'
                            : 'text-[color:var(--color-wk-text-subtle)] fill-none'"
                        viewBox="{{ $shape['viewBox'] }}"
                        stroke="currentColor"
                        stroke-width="1.5"
                    >
                        <path d="{{ $shape['path'] }}"/>
                    </svg>
                </button>
            @endif
        @endfor
    </div>

    @if($optimisticConfig)
        {{-- Outside the radiogroup — a live region is not a radio — and inside
             the optimistic scope. Rendered unconditionally and starting empty: a
             region that arrives together with its text is a new node, and
             nothing is announced at all. --}}
        <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
        </div>
    @endif

    @if($requiredMessageId)
        @include('wirekit::components.partials.required-message', ['requiredMessageId' => $requiredMessageId])
    @endif

    {{-- Same shape as `input`: one region, error winning over hint, announced politely so
         it does not interrupt what the reader is doing. `aria-describedby` on the control
         points here — see the radiogroup below. --}}
    @if($errorAwaited || $error)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. Empty, it takes no room (`data-wk-field-error`,
             dist/wirekit.css). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $error ?: '' }}</p>
    @endif
    @wirekitLast(! $error && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endwirekitLast
</div>
