{{-- optimistic-ui: n/a — passthrough
     The only server action this field can take is the caller's own `wire:model`, handed
     over through the attribute bag and routed onto the hidden input. There is nothing
     here whose result this component could show early, because it never decides that a
     round trip happens. --}}
@props([
    // The country the field starts on, as an ISO 3166-1 alpha-2 code. Case does not matter.
    'country' => config('wirekit.components.phone.country', 'DE'),
    // Which countries the picker offers, as alpha-2 codes. Null offers every country the
    // dialing-code table carries. This narrows the picker and not what can be typed — a
    // reader pasting an international number is followed, not corrected.
    'countries' => null,
    // Codes pulled to the top of the list, in the order given. For a form that expects a
    // handful of countries without forbidding the rest. Where several countries share a dialing
    // code, the first of them in this order is the one a number with that code is shown as,
    // before the code's main country.
    'countryOrder' => [],
    'label' => null,
    'hideLabel' => false,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    // Takes the message, not a boolean — the house shape. Laravel's validation bag is read
    // as well, under the field's name.
    'error' => null,
    'announceError' => null,
    'size' => config('wirekit.components.phone.size', 'md'),
    'required' => false,
    'disabled' => false,
    'readonly' => false,
    'placeholder' => null,
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\AlpinePayload;
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\DialingCodes;
    use Pushery\WireKit\Support\DomId;
    use Pushery\WireKit\WireKit;

    // `@aware` does not take its key out of the attribute bag, so the spelling written on the
    // tag would render as a stray HTML attribute. Both spellings, as in field.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the field takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = \Pushery\WireKit\Support\BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'phone', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the control —
    // the opposite of what the call site says, with no error either way.
    $hideLabel = BooleanProp::from($hideLabel, false, 'phone', 'hideLabel');
    $required = BooleanProp::from($required, false, 'phone', 'required');
    $disabled = BooleanProp::from($disabled, false, 'phone', 'disabled');
    $readonly = BooleanProp::from($readonly, false, 'phone', 'readonly');

    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'phone');

    WireKit::warnUnknownProps('phone', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('phone', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:input']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    $id = DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'phone-');
    // Inside a field the label points at the id this control got: a second field with the same
    // name on the page gets `-2`, and pointed at the name its label named the first control.
    if ($wkField instanceof \Pushery\WireKit\Support\FieldControl) {
        $wkField->follow($id);
    }
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes) ?? $name;
    $attributes = $attributes->except(['id', 'name']);

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // The offered set. An unknown code in `countries` is dropped rather than rendered as an
    // empty row: a picker line with no dialing code behind it cannot do anything. A Collection
    // is read as the codes it holds; cast with `(array)`, an object becomes its properties.
    // A single code written as text, `countries="DE"`, is a list of one through the cast below,
    // so neither list reports a text.
    // A text with commas names several codes, `countries="DE,AT"`. An enum among the codes, as
    // `Country::cases()` gives them, is read as its value.
    $countries = \Pushery\WireKit\Support\ListProp::records(\Pushery\WireKit\Support\ListProp::splitAtCommas($countries));
    $countryOrder = \Pushery\WireKit\Support\ListProp::records(\Pushery\WireKit\Support\ListProp::splitAtCommas($countryOrder));
    $offered = $countries === null
        ? DialingCodes::countries()
        : array_values(array_filter(
            array_map(fn ($c): string => strtoupper(trim((string) $c)), (array) $countries),
            fn (string $c): bool => DialingCodes::has($c)
        ));

    // Names and sort order come from the reader's locale through intl, the same source and the
    // same reasoning as the country-picker recipe: a byte-wise sort puts every accented name
    // after Z, so Österreich would follow Zypern in German.
    $locale = \Pushery\WireKit\Support\IcuLocale::usable();
    $named = [];

    foreach ($offered as $code) {
        $named[$code] = class_exists(\Locale::class)
            ? (\Locale::getDisplayRegion('-'.$code, $locale) ?: $code)
            : $code;
    }

    if (class_exists(\Collator::class)) {
        $collator = new \Collator($locale);
        uasort($named, fn (string $a, string $b): int => (int) $collator->compare($a, $b));
    } else {
        asort($named);
    }

    // Hoisted codes keep the caller's order and leave the sorted remainder behind them.
    $hoisted = array_values(array_filter(
        array_map(fn ($c): string => strtoupper(trim((string) $c)), (array) $countryOrder),
        fn (string $c): bool => isset($named[$c])
    ));

    $ordered = [];

    foreach ($hoisted as $code) {
        $ordered[$code] = $named[$code];
    }

    foreach ($named as $code => $display) {
        if (! isset($ordered[$code])) {
            $ordered[$code] = $display;
        }
    }

    $start = DialingCodes::has($country) && isset($ordered[strtoupper(trim($country))])
        ? strtoupper(trim($country))
        : (array_key_first($ordered) ?? '');

    // The factory's view of the world: dialing code and trunk prefix per offered country. Handed
    // over once rather than read back out of the DOM — a factory that parses its own markup
    // cannot be constructed in a test, and this one is.
    //
    // The display name is deliberately not in here: the country combobox below carries every
    // name in its own options and announces the selected one itself, so a copy in this JSON
    // would only send each name twice.
    //
    // The trunk prefix is omitted where a region has none: `null` and "absent" mean the same
    // thing to the factory, and absent costs no bytes.
    $regions = [];

    foreach ($ordered as $code => $display) {
        $entry = ['dial' => DialingCodes::for($code)];
        $trunk = DialingCodes::trunkPrefix($code);

        if ($trunk !== null) {
            $entry['trunk'] = $trunk;
        }

        $regions[$code] = $entry;
    }

    // The rows the picker draws. The flag is a medium rather than a character: an emoji flag
    // renders as two letters on Windows, which is the one platform where a country picker most
    // needs to be unambiguous. `OptionMedia` resolves `flag` against the artwork this package
    // ships, and the row's label still carries the name and the dialing code, so the flag is
    // decorative and a reader who cannot see it loses nothing.
    //
    // Closed, the picker shows the flag and the dialing code alone. The full row does not fit the
    // picker's width, and a cut would take its end, the code. The code is the part of the
    // choice the number depends on. The country's name stays in the field's accessible name while
    // the code shows (the combobox's `chosenName`), so a screen reader still hears which country
    // a shared code such as +1 belongs to.
    //
    // A dialing code reads from the left on every page, as a number does. On a page that reads
    // from the right the plus, a separator with no number before it, would take the page's
    // direction and stand after the digits, "49+". The code stands in an isolate that runs from
    // the left (U+2066 to U+2069) in the row and in the closed picker. On a page that reads from
    // the left the isolate changes nothing, since the code runs from the left there anyway.
    $countryOptions = [];

    foreach ($ordered as $code => $display) {
        $dialingCode = "\u{2066}+".DialingCodes::for($code)."\u{2069}";

        $countryOptions[$code] = [
            'label' => $display.' ('.$dialingCode.')',
            'selectedLabel' => $dialingCode,
            'flag' => $code,
        ];
    }

    $value = (string) ($attributes->get('value') ?? '');
    $attributes = $attributes->except(['value']);

    // Where the field starts, worked out from the value the way the factory works it out when it
    // starts: a stored E.164 number splits into its country and the digits the box shows for it,
    // one no offered country dials stays as it is, so does text no number can be made of, and
    // anything else leaves the box empty. The box shows the same before the script runs, and a
    // page whose script never runs sends the number it shows.
    $split = DialingCodes::split($value, $start, array_keys($ordered), $hoisted);

    if ($split !== null) {
        $startNational = DialingCodes::shownNumber($split['country'], $split['national']);
    } else {
        // Text no number can be made of comes back into the box, as the field sent it. A number of
        // an offered country written in another form than E.164 leaves the box empty.
        $number = DialingCodes::toE164($start, $value);
        $startNational = str_starts_with($value, '+') || $number === null || DialingCodes::split($number, $start, array_keys($ordered)) === null ? $value : '';
    }

    $startCountry = $split['country'] ?? $start;

    // AlpinePayload rather than json_encode: a plain encode escapes non-ASCII as \uXXXX, and
    // Alpine's CSP tokenizer knows only a handful of escapes — it drops the backslash and keeps
    // the letters, so a country name would arrive mangled with nothing thrown and nothing logged.
    // This payload carries no names, and stays right if it ever does.
    // The number is not in the config. It travels on `data-wk-server-value`, so the expression is
    // the same for every number: a Livewire morph that changed it would start the field again, and
    // the answer to a `wire:model.live` change would put back the digits of the request.
    // `order`, `main` and `lengths` are what the factory reads a number by, as DialingCodes does:
    // which country a code several countries share goes to, and whether a first 8 belongs to the
    // number.
    $config = AlpinePayload::from([
        'country' => $start,
        'regions' => $regions,
        'order' => $hoisted,
        'main' => DialingCodes::mainRegions(),
        'lengths' => DialingCodes::nationalLengths(),
    ]);

    // The field shape, spelled out because `wk-field` is a marker rather than a style: it carries
    // an iOS zoom guard and a date-separator color and nothing that draws a box. `input` builds
    // its box from this same set of utilities in its own class list.
    //
    // The field shape, spelled out for both controls. Without it they render with
    // `border-width: 0`, no padding, no radius and a transparent background — a naked HTML input,
    // 24px tall — and the `:user-invalid` rule paints nothing, because a border color on an
    // element with no border width paints nothing.
    $fieldShape = implode(' ', array_filter([
        'bg-[var(--color-wk-bg-input)]',
        'text-[color:var(--color-wk-text)]',
        'placeholder:text-[color:var(--color-wk-text-placeholder)]',
        'border-[length:var(--border-wk-width)]',
        // --color-wk-border is decorative: 1.29:1 against a light input fill, below the WCAG
        // 1.4.11 floor for a control boundary. A field drawn with it has a border a reader can
        // barely see. Control boundaries take the -strong variants.
        //
        // A rejected number takes the error color on its border and its focus ring, as `input`
        // does, so the rejection shows where the reader corrects it and not only in the sentence
        // below. Only the number box takes it: the error describes the number the server refused,
        // its `aria-describedby` points at the message, and a red country picker would mark a
        // choice the reader has no reason to change.
        $hasError ? 'border-[var(--color-wk-border-error)]' : 'border-[var(--color-wk-border-strong)]',
        'rounded-[var(--radius-wk-md)]',
        'shadow-[var(--shadow-wk-sm)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        $hasError ? '' : 'hover:border-[var(--color-wk-border-strong-hover)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        $hasError ? 'focus-visible:ring-[var(--color-wk-danger-text)]' : 'focus-visible:ring-[var(--color-wk-ring)]',
        'focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        // A number box marked `aria-invalid="true"` from outside, by a page that writes one
        // message for several fields, draws the colors of `error` without a message of its own.
        // These come after the pointer's color in the stylesheet, so they hold under the pointer too.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:cursor-not-allowed',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        match ($size) {
            'sm' => 'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-sm)]',
            'lg' => 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-y-lg)] text-[length:var(--text-wk-lg)]',
            default => 'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)] text-[length:var(--text-wk-md)]',
        },
    ]));

    $groupClasses = WireKit::resolveClasses('phone', 'group', 'flex min-w-0 items-stretch gap-[var(--gap-wk-sm)]', $scope);
    // Layout only, unlike the number box: the combobox below draws its own field box from the
    // same tokens every other Form control uses. Handing it $fieldShape as well would paint a
    // second border around the first.
    $selectClasses = WireKit::resolveClasses('phone', 'country', 'shrink-0 max-w-[10rem]', $scope);
    $numberClasses = WireKit::resolveClasses('phone', 'number', $fieldShape.' min-w-0 grow', $scope);

    // The group takes the component's own id; the number box takes it and the caller's after it.
    $ownDescribedBy = $hasError ? $id.'-error' : ($hint ? $id.'-hint' : '');
    $describedBy = trim($ownDescribedBy.' '.((string) $attributes->get('aria-describedby', '')));
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);
    $describedBy = trim($describedBy.' '.($helpId ?? ''));

    // A caller's `x-ref` belongs to the caller's component. The field sits in a root of ours,
    // which would take it, and it already carries our own `x-ref`, which a parser keeps over a
    // second one. The name moves to `x-wk-ref`, which registers the field on the root above
    // `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `form` stays on the visible field, where Enter then submits the form it joined,
    // and goes to the hidden field this component submits as well (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);

    // A caller's `x-model` would land on the number box beside the box's own `x-model="national"`,
    // and the parser keeps the first, so the caller's binding would be gone without a word; on the
    // box it could only ever bind the digits typed, not the number this component sends. It is
    // removed with the warning `UnboundModel` gives, and the number binds with `wire:model`.
    \Pushery\WireKit\Support\UnboundModel::drop('phone', $attributes);

    // The country control's own name. With the field's label as its name a screen reader would
    // hear "Phone number" twice, with only the role and the value telling the two controls
    // apart, and without a label it would have no name at all.
    $countryName = filled($label)
        ? __('wirekit:::label, country', ['label' => \Pushery\WireKit\Support\SlotContent::textOf($label)])
        : __('wirekit::Country');

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($hasError) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif class="space-y-1.5 min-w-0" @if($callerRef !== '') data-wk-ref-scope @endif data-wk-server-value="{{ $value }}" x-data="wirekitPhone({{ $config }})">
    @if($label)
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id" :required="$required" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track in a row that lines its fields up, held so that the field stays on
             the middle one. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{-- Two controls, one value, and that is why this is a group rather than a field with an
         addon. The country control and the number box are separate tab stops; the group carries
         the field's name so a screen reader announces it once and then each part. It is
         deliberately not a combobox relationship: the number box is free text, and a listbox
         link would promise a keyboard model it does not have. --}}
    {{-- The group carries the hint or the error too, as the range slider's does: the country
         control is part of the value and has no description of its own, so a reader who tabs
         back to it hears the message on the way into the group. --}}
    <div role="group" @if($label) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif @if($ownDescribedBy !== '') aria-describedby="{{ $ownDescribedBy }}" @endif class="{{ $groupClasses }}">
        {{-- The country control is a combobox, which is what buys the flag: an <option> carries
             no image, so a native select could never show one. What it costs is named rather
             than glossed over — the phone's own country wheel, and with it the platform keyboard
             model. The search field is the trade: a list of every country is one nobody should
             scroll, and typing three letters beats spinning a wheel past Uruguay.

             The binding is `x-model`, answered by the combobox's `x-modelable="selected"`.

             The accessible name of each row carries the country and its dialing code. A bare
             `+49` beside the box is invisible to a reader who cannot see it, and the number then
             reads as a fragment with no country attached. --}}
        <x-wirekit::combobox
            :align-fields="false"
            :id="$id.'-country'"
            :options="$countryOptions"
            :value="$start"
            :size="$size"
            :aria-label="$countryName"
            :disabled="$disabled || $readonly"
            panel-width="auto"
            {{-- No clear button. A phone number cannot be assembled without a country -- the
                 dialing code is the prefix -- so clearing it would leave the reader looking at a
                 number while the form submits an empty string. --}}
            :clearable="false"
            {{-- The country is part of this control, not the control a surrounding field
                 labels: that is the number below, which carries the field's `name` as its id.
                 A combobox inside a field takes the field's label (Support\FieldControl), so
                 the field is cut off here, and its label keeps pointing at the number. --}}
            :wk-field="null"
            x-model="country"
            :class="$selectClasses"
        />

        {{-- Without a script the box is what the form sends, as `name[number]` beside the
             `name[country]` below, because the E.164 value takes the script to assemble.
             Alpine takes the name away when it starts, so with a script the form sends E.164
             alone. Support\DialingCodes::fromField() reads either shape. --}}
        {{-- `dir="ltr"`: a telephone number reads from the left on every page, which HTML specifies
             for a telephone field. Stated on the box, so a browser whose own stylesheet does not
             say so keeps the groups of a number typed with spaces in their order on a page that
             reads from the right. A `dir` of the caller's wins. --}}
        <input
            type="tel"
            @unless($attributes->has('dir')) dir="ltr" @endunless
            id="{{ $id }}"
            @if($name !== '') name="{{ $name }}[number]" @endif
            x-bind:name="null"
            value="{{ $startNational }}"
            x-ref="number"
            x-model="national"
            x-on:input="onInput($refs.bound)"
            @unless($attributes->has('autocomplete')) autocomplete="tel" @endunless
            @unless($attributes->has('inputmode')) inputmode="tel" @endunless
            @if($placeholder) placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}" @endif
            @if($required) required aria-required="true" @elseif($fieldRequired) aria-required="true" @endif
            @disabled($disabled)
            @readonly($readonly)
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
            {{ $attributes->except('type')->except('aria-describedby')->whereDoesntStartWith('wire:model')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-field', 'wk-touch-target', $numberClasses])) }}
        />

        {{-- What the server receives: E.164, assembled from the country and the digits. It is a
             separate element because the box shows a familiar local number and the bound value is
             a different string — writing one into the other is the defect this whole component is
             built around.

             A caller's `wire:model` belongs here and is stripped from the number box above. It
             compiles to `x-model`, and on the box it would bind what the reader typed — the local
             string — while the box already carries an `x-model` of its own. Two bindings fighting
             over one element, and the property would receive `0151 2345 6789` where the whole
             component exists to make it `+4915123456789`.

             It waits for the script. Until Alpine starts it is `disabled` and out of the form data,
             so a page whose script never runs sends the two parts a reader can edit rather than
             the number it was loaded with; the reader's edit would otherwise be lost under it, with
             nothing to report it. The static value is that loaded number, the same `$value` the
             factory starts from, for anything that reads the field before Alpine binds it. A
             disabled field stays disabled, as a native one does. --}}
        <input type="hidden" x-ref="bound" @if($name !== '') name="{{ $name }}" @endif value="{{ $value }}" x-bind:value="e164" disabled x-bind:disabled="{{ $disabled ? 'true' : 'false' }}" {{ $attributes->except('type')->whereStartsWith('wire:model') }} @if($formOwner) form="{{ $formOwner }}" @endif />

        {{-- The country the number box above belongs to, for a page without a script: the field
             stands on it and cannot leave it without one. A browser running scripts never reads
             what `noscript` holds, so there the country goes into the form inside E.164 alone.
             `hidden` keeps the element out of the row without a script as well, where it would
             otherwise take a gap beside the box; a field is sent whatever it shows. --}}
        <noscript hidden><input type="hidden" @if($name !== '') name="{{ $name }}[country]" @endif value="{{ $startCountry }}" @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif /></noscript>
    </div>

    @php
        // The message stands last, after the field and every part with a state of its own, so it
        // is an echo rather than a block and Livewire writes no morph markers around it. It is
        // built right before the echo, so it runs on the path and in the scope the echo does.
        $errorShown = $hasError && $errorMessage;
        // With `announce-error` the error paragraph stands from the first render, empty while there is
        // no error, so a message a Livewire update brings changes a live region the page already has
        // and is announced. Empty, it takes no room (`data-wk-field-error`, dist/wirekit.css).
        $messagePart = new \Illuminate\Support\HtmlString(
            ($errorAwaited || $errorShown ? '<p data-wk-prose-skip data-wk-field-error id="'.e($id).'-error" '.($announceError ? ' aria-live="polite" aria-atomic="true" ' : '').' class="'.e(\Pushery\WireKit\Support\CompactClasses::map('text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]')).'">'.($errorShown ? e($errorMessage) : '').'</p>' : '')
            .($errorShown ? '' : ($hint ? new \Illuminate\Support\HtmlString('<p data-wk-prose-skip id="'.e($id).'-hint" class="'.e(\Pushery\WireKit\Support\CompactClasses::map('text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]')).'">'.e($hint).'</p>') : ($inAlignedRow ? new \Illuminate\Support\HtmlString('<span data-wk-field-part="message" aria-hidden="true"></span>') : '')))
        );
    @endphp
    {{ $messagePart }}
</div>
