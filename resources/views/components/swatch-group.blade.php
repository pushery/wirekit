{{-- optimistic-ui: n/a — passthrough
     Each option is a native radio or checkbox, and the round trip is the caller's `wire:model` or
     `x-model` on them: the browser shows the choice the moment it is made, and what the choice
     changes elsewhere on the page is that page's to show. --}}
@props([
    'label' => null,
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out.
    'announceError' => null,
    'error' => null,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    // The options, each an array: `value`, `label` (the name, which a color alone cannot say),
    // and `color` or `image` as on a swatch. `available` false draws a line across the swatch
    // and reads "unavailable" with the name, and the option stays a choice; `'discontinued'` draws
    // the same line and reads "no longer available". `disabled` true takes it out of the choice.
    // `lang` names the language of the label where it differs from the page's.
    'options' => [],
    // The chosen value, or with `multiple` a list of them, for a form without `wire:model`.
    'value' => null,
    // Several values at once, as checkboxes, as a filter takes them. Without it one value, as
    // radios.
    'multiple' => false,
    // `hidden` keeps each name for assistive technology, `below` shows it under its swatch. A pill
    // shows each name as its text, so neither changes it.
    'labels' => config('wirekit.components.swatch-group.labels') ?? 'hidden',
    // The swatches' size and shape, as on a swatch: `pill` for values a name says best, such as
    // sizes.
    'size' => config('wirekit.components.swatch-group.size', 'md'),
    'shape' => config('wirekit.components.swatch-group.shape', 'circle'),
    // Disable every option.
    'disabled' => false,
    // One value has to be chosen: the radios carry the native constraint and the group says so.
    // With `multiple` the label carries the mark, and "at least one" is the application's rule.
    'required' => false,
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\StrictnessGate;
    use Pushery\WireKit\WireKit;

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'swatch-group', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);
    // A bottom margin the caller's classes set on the control stays beside the empty error
    // paragraph below it (`data-wk-field-own-margin`, dist/wirekit.css).
    $callerMarginBelow = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'margin', ['b', 'be']);

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('swatch-group', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $multiple = BooleanProp::from($multiple, false, 'swatch-group', 'multiple');
    $disabled = BooleanProp::from($disabled, false, 'swatch-group', 'disabled');
    $required = BooleanProp::from($required, false, 'swatch-group', 'required');

    $size = WireKit::validateProp('swatch-group', 'size', (string) $size, ['sm', 'md', 'lg']);
    $shape = WireKit::validateProp('swatch-group', 'shape', (string) $shape, ['circle', 'square', 'pill']);
    $labels = WireKit::validateProp('swatch-group', 'labels', (string) $labels, ['hidden', 'below']);

    // A binding to an `int` or `float` property sends its value as a number: Livewire takes the
    // server's echo of a number for a change and would write it over a newer choice
    // (Support\NumericModel).
    $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);

    // A binding to a `bool` property gets `.boolean` and reads a choice as a boolean
    // (Support\BooleanModel).
    $attributes = \Pushery\WireKit\Support\BooleanModel::boolean($attributes);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element (Support\OuterAttributes).
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // A caller's `form` goes to the fields this component submits, and only there: on the group
    // it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `autofocus` goes to the chosen option, or the first one, which holds the tab stop
    // (Support\FieldAttributes).
    $fieldAutofocus = \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);
    $attributes = $attributes->except('autofocus');

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'swatch-group-'); // page-unique DOM id; see Support\DomId
    // The bag holds a bound name escaped once; read as the text it stands for (Support\AttributeText).
    // Radios share it, which is what makes them one choice; checkboxes post it as a list.
    // Without a `name` the checkboxes are sent under the caller's `id`, and without either they are
    // not sent at all: an id DomId counted out names nothing a form should carry. Radios keep the id
    // as their name in any case, because without a shared name they are no longer one choice.
    $name = (string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', ! $multiple || filled($attributes->get('id')) ? $id : '');
    $inputName = $multiple && $name !== '' ? \Illuminate\Support\Str::finish($name, '[]') : $name;
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf). Without either, no validation files a message under a key of the
    // caller's, and the error paragraph waits for none: the id the radios share is the component's.
    $errorKey = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes);
    $errorName = $errorKey ?? $name;
    $errorName = $multiple ? \Illuminate\Support\Str::finish($errorName, '[]') : $errorName;

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorKey, $error, $announceErrorAsked);
    // The message a failed validation left in the shared bag, as every field reads it: a list of
    // checkboxes fails as its name or one of its values (Support\FieldError).
    $error = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);

    // The message, then the help, then a caller's own description, then the hint of a `field` around
    // the group (Support\FieldControl). One choice carries them on its radiogroup, as a segmented
    // control does: the message is about the choice, and on every radio it would be read once per
    // option. Several values carry them on every checkbox, each a control of its own in a group
    // that is not one.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    $describedBy = trim(implode(' ', array_filter([
        $error ? $id.'-error' : ($hint ? $id.'-hint' : null),
        $helpId,
        trim((string) $attributes->get('aria-describedby', '')),
    ])));
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);

    $records = \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::records($options, 'swatch-group', 'options'));
    $records = is_array($records) ? $records : [];

    // A boolean value of an option is written as `1` or `0`: as text, `false` is empty and would
    // read as no value (Support\BooleanModel).
    foreach ($records as $index => $option) {
        if (is_array($option) && is_bool($option['value'] ?? null)) {
            $records[$index]['value'] = $option['value'] ? '1' : '0';
        }
    }

    // What is chosen, as text, the way the browser compares an input's value. A list may arrive as a
    // Collection, which ListProp reads as the list it holds; a single value passes through. An enum
    // in the list, as a model attribute cast to a collection of enums hands one over, is read as its
    // value, and an entry that is a list itself is reported and left out (Support\FieldValue). A
    // boolean chooses the option named for it.
    $chosen = \Pushery\WireKit\Support\ListProp::renumbered($value);
    $chosen = is_array($chosen) ? \Pushery\WireKit\Support\FieldValue::items($chosen, 'swatch-group') : $chosen;
    $optionValues = array_map(
        static fn (mixed $option): string => \Pushery\WireKit\Support\NumericProp::text(is_array($option) ? ($option['value'] ?? '') : ''),
        array_values($records),
    );
    $chosen = array_map(
        static fn (mixed $item): string => is_bool($item) ? \Pushery\WireKit\Support\BooleanModel::option($item, $optionValues) : (string) $item,
        array_values(array_filter(is_array($chosen) ? $chosen : [$chosen], static fn (mixed $item): bool => is_bool($item) || (is_scalar($item) && (string) $item !== ''))),
    );

    // The options. One without a value has nothing to send, and one without a name leaves the
    // color to say what it is, which a reader who cannot see it never learns: both are reported.
    $swatches = [];

    foreach ($records as $index => $option) {
        $optionValue = is_array($option) ? ($option['value'] ?? null) : null;

        if (! is_scalar($optionValue) || (string) $optionValue === '') {
            StrictnessGate::reject('swatch-group', 'options', is_scalar($optionValue) ? (string) $optionValue : get_debug_type($option), 'an option with a value', '');

            continue;
        }

        $optionLabel = trim((string) ($option['label'] ?? ''));

        if ($optionLabel === '') {
            StrictnessGate::reject('swatch-group', 'options', (string) $optionValue, 'an option with a label, the name a color alone cannot say', '');
            $optionLabel = (string) $optionValue;
        }

        // `'discontinued'` is drawn as unavailable and named for a value that does not come back.
        $discontinued = is_string($option['available'] ?? null) && trim($option['available']) === 'discontinued';
        $available = ! $discontinued && BooleanProp::from($option['available'] ?? true, true);
        $optionLang = \Pushery\WireKit\Support\LanguageTag::of($option['lang'] ?? null);

        // The name of an unavailable option is a sentence of the page with the label in it, so the
        // label alone takes the option's language: the sentence is translated around a token, and
        // the token becomes the label in a span of its own.
        $unavailableName = static fn (string $label): string => $discontinued
            ? __('wirekit:::label, no longer available', ['label' => $label])
            : __('wirekit:::label, unavailable', ['label' => $label]);
        $optionName = $available ? $optionLabel : $unavailableName($optionLabel);

        if (! $available && $optionLang !== null) {
            $token = "\u{E000}";
            $optionName = new \Illuminate\Support\HtmlString(str_replace(
                $token,
                '<span lang="'.e($optionLang).'">'.e($optionLabel).'</span>',
                e($unavailableName($token)),
            ));
        }

        $swatches[] = [
            'id' => $id.'-'.$index,
            'value' => (string) $optionValue,
            'label' => $optionLabel,
            'lang' => $optionLang,
            'name' => $optionName,
            'color' => $option['color'] ?? null,
            'image' => $option['image'] ?? null,
            'available' => $available,
            'disabled' => $disabled || BooleanProp::from($option['disabled'] ?? false, false),
            'checked' => in_array((string) $optionValue, $multiple ? $chosen : array_slice($chosen, 0, 1), true),
        ];
    }

    // One choice bound to a `bool` needs an option a boolean can show; several values are a list.
    if (! $multiple) {
        \Pushery\WireKit\Support\BooleanModel::report(
            'swatch-group',
            'options',
            $attributes,
            array_column($swatches, 'value'),
            \Pushery\WireKit\Support\BooleanModel::READINGS,
            'options with the values "true" and "false" for a property of type bool',
        );
    }

    // The tab stop a caller's `autofocus` lands on: the chosen option, or the first.
    $focusIndex = 0;

    foreach ($swatches as $i => $swatch) {
        if ($swatch['checked']) {
            $focusIndex = $i;

            break;
        }
    }

    $groupClasses = WireKit::resolveClasses('swatch-group', 'base', implode(' ', [
        'flex flex-wrap items-start',
        'gap-[var(--gap-wk-md)]',
        $disabled ? 'opacity-[var(--opacity-wk-disabled)]' : '',
    ]), $scope);

    // The option is the target: a click anywhere on it chooses, and on a touch surface its hit area
    // reaches 44px. Relative, so the visually hidden input and name stay inside it.
    $optionClasses = 'wk-touch-target '.WireKit::resolveClasses('swatch-group', 'option', implode(' ', [
        'group/swatch relative inline-flex flex-col items-center gap-[var(--gap-wk-xs)]',
        'cursor-pointer has-[:disabled]:cursor-not-allowed',
    ]), $scope);

    // The state is drawn on the swatch, the input's next sibling: an outline in the accent's text color
    // for the chosen one, with a gap of the surface between, and the focus ring of every field.
    $swatchClasses = implode(' ', [
        'outline-offset-2',
        'peer-checked:outline-2 peer-checked:outline-solid peer-checked:outline-[color:var(--color-wk-accent-text)]',
        'group-hover/swatch:border-[var(--color-wk-border-strong-hover)]',
        'peer-focus-visible:ring-[length:var(--ring-wk-width)]',
        'peer-focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'peer-focus-visible:ring-[var(--color-wk-ring)]',
        'peer-focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        // A swatch the arrow keys reached rings the same: WebKit does not count that focus as
        // `:focus-visible`, the scripts mark the page while it lasts, and the stylesheet draws the
        // ring on the swatch, which carries `data-wk-arrow-ring` (utils/arrow-focus.js).
        'peer-disabled:opacity-[var(--opacity-wk-disabled)]',
    ]);

    $nameClasses = WireKit::resolveClasses('swatch-group', 'name', implode(' ', [
        // 8rem at the type the kit ships. Where the type is drawn larger and a rem stays, sixteen
        // advances of the digit zero in the name's own type: the advance the font stylesheet
        // declares, and `ch`, which follows a text zoom as well. A line of the name holds about as
        // many characters at any type, and a word breaks inside only where it is longer than that.
        'max-w-[max(8rem,calc(16*var(--ch-wk-sans,1ch)),16ch)] text-center [overflow-wrap:anywhere]',
        'text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]',
        'peer-checked:text-[color:var(--color-wk-text)]',
    ]), $scope);
    // The group is named by the label above, unless the caller names it. Inside a labeled field
    // without a label of its own, the field's label names it the same way (Support\FieldControl).
    $callerNamesGroup = $attributes->has('aria-label') || $attributes->has('aria-labelledby');
    $fieldLabelId = ! $label && ! $callerNamesGroup && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel(null)
        : null;

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if (! $multiple && $error) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

<div {{ $outerAttributes }} class="relative space-y-1.5 min-w-0" data-wk-swatch-group>
    @if($label)
        <x-wirekit::label id="{{ $id }}-label" :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :required="$required">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif

    {{-- The group is named by the label above. Radios in it are one choice through their shared
         name, and the browser moves that choice with the arrow keys; checkboxes are each their own. --}}
    <div
        @if($errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif
        {{ $attributes->except(['aria-describedby', 'name'])->whereDoesntStartWith(['wire:model', 'x-model'])->merge(['role' => $multiple ? 'group' : 'radiogroup'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$groupClasses])) }}
        {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
             listener written on the tag hears one field (utils/focus-unit.js). --}}
        x-wk-focus-unit
        @if($label && ! $callerNamesGroup) aria-labelledby="{{ $id }}-label" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @endif
        @if($disabled) aria-disabled="true" @endif
        @if(($required || $fieldRequired) && ! $multiple) aria-required="true" @endif
        @if(! $multiple && $error) aria-invalid="true" @endif
        @if(! $multiple && $describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
    >
        @foreach($swatches as $i => $swatch)
            <label data-wk-swatch-option class="{{ $optionClasses }}">
                <input
                    @if($multiple) type="checkbox" @else type="radio" @endif
                    id="{{ $swatch['id'] }}"
                    @if($inputName !== '') name="{{ $inputName }}" @endif
                    value="{{ $swatch['value'] }}"
                    {{ $attributes->whereStartsWith(['wire:model', 'x-model'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['peer sr-only'])) }}
                    @checked($swatch['checked'])
                    @disabled($swatch['disabled'])
                    @if($required && ! $multiple) required @endif
                    @if($multiple && $error) aria-invalid="true" @endif
                    @if($multiple && $describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                    @if($formOwner) form="{{ $formOwner }}" @endif
                    @if($fieldAutofocus && $i === $focusIndex) autofocus @endif
                >
                {{-- A pill draws the name it is given and is hidden from assistive technology: the
                     option's name follows it, visually hidden, with the language and the word of an
                     unavailable value in it. --}}
                <x-wirekit::swatch :color="$swatch['color']" :image="$swatch['image']" :unavailable="! $swatch['available']" :size="$size" :shape="$shape" :scope="$scope" :label="$shape === 'pill' ? $swatch['label'] : null" :aria-hidden="$shape === 'pill' ? 'true' : null" :lang="$shape === 'pill' ? $swatch['lang'] : null" data-wk-arrow-ring class="{{ $swatchClasses }}" />
                @wirekitLast($labels === 'below' && $shape !== 'pill')
                    @if($swatch['available'])
                        <span class="{{ $nameClasses }}"@if($swatch['lang'] !== null) lang="{{ $swatch['lang'] }}"@endif>{{ $swatch['label'] }}</span>
                    @else
                        {{-- Read as one name with the word the line says; shown as the name alone. --}}
                        <span class="sr-only">{{ $swatch['name'] }}</span>
                        <span aria-hidden="true" class="{{ $nameClasses }}"@if($swatch['lang'] !== null) lang="{{ $swatch['lang'] }}"@endif>{{ $swatch['label'] }}</span>
                    @endif
                @else
                    {{-- An unavailable option's name carries the language on its label inside. --}}
                    <span class="sr-only"@if($swatch['lang'] !== null && $swatch['available']) lang="{{ $swatch['lang'] }}"@endif>{{ $swatch['name'] }}</span>
                @endwirekitLast
            </label>
        @endforeach
    </div>

    {{-- Same shape as `input`: one region, error winning over hint, announced politely so
         it does not interrupt what the reader is doing. --}}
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
