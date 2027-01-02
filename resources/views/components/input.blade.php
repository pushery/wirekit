{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the value is sent when you leave the field,
     shown as saving while it goes.

     **It uses the `keep` failure exit**: a refusal does not put the old value
     back. For a typed value the previous one belongs to the server and the new
     one is your work, so an undo would delete what you just wrote because a
     save failed. The value stays, the state becomes `rejected`, and the
     announcement says both — that it did not save and that the value is still
     there. --}}
@props([
    // The Livewire method this component should call, when it should show the
    // new value before the server has agreed to it. A refusal keeps your value —
    // see the note above. Null leaves the component exactly as it has always
    // rendered.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer carries that: it spreads `args` into the call.
    'optimisticArgs' => [],
    'label' => null,
    'hideLabel' => false, // render the label sr-only (kept for assistive tech) — for compact toolbar / header fields
    'hint' => null,
    // For `type="date"` and `type="datetime-local"`: a sentence below the field when the browser
    // writes dates in a different order than the page, with a worked example, as date-picker's
    // prop of the same name. A native date field takes its order from the browser's language and
    // never from the page, so `03.04.2026` and `04/03/2026` are both accepted and one of them is
    // the wrong day. Nothing renders while the two orders agree. Other types ignore it.
    'formatHint' => config('wirekit.components.input.format-hint', false),
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    // Keep the message line's height whether or not there is a message.
    //
    // Wasted space in a stacked form, and the difference between a working
    // toolbar and one that jumps in a horizontal row: an appearing error grows
    // this element, and every sibling in the row re-anchors to the new bottom
    // edge. Aligning the row does not fix it — `items-end` follows the growth,
    // and `items-start` lines things up with the label rather than the control.
    'reserveMessage' => false,
    'error' => null,
    // When true (default), the error message renders as an ARIA live region
    // (aria-live="polite") so a validation error that appears dynamically — e.g.
    // after a Livewire round-trip — is announced by screen readers without the
    // focus having to return to the field. Set false when the surrounding page
    // runs its own live region for form errors (avoids a double announcement).
    // The aria-describedby link on the input is unaffected either way.
    'announceError' => null,
    // Success / valid state. Pass a string to show a green confirmation message
    // below the field (e.g. "Username available"), or `true` for just the green
    // border with no message. `error` always wins when both are set.
    'success' => null,
    'size' => config('wirekit.components.input.size', 'md'),
    // The width of the field in characters, for a field in the cell of a matrix or beside a short
    // value: the field is as wide as that many characters of its font, where it would otherwise
    // take the width of its line. It writes the HTML `size` attribute, which `size` above, the scale of the field,
    // leaves to this prop. The browser reads that attribute on a field of text, search, url, tel,
    // email or password only, so a field of any other type, a number or a date among them, keeps
    // its width.
    'chars' => null,
    'type' => 'text',
    // Monospace the field value — for SKUs, measurements, codes, hashes. Swaps the
    // input font to --font-wk-mono; off by default. The <x-slot:leading>
    // / <x-slot:trailing> named slots put an icon or addon inside the field frame (a
    // search glyph, a unit) — distinct from the text-only `prefix`/`suffix` props.
    'mono' => false,
    'prefix' => null,
    'suffix' => null,
    // Group the digits of an amount while it is typed, by the page's language: `1.500.000,5` in
    // German, `1,500,000.5` in English. The field's value stays the plain number, digits with a `.`
    // before the decimals, for `wire:model`, `x-model` and a plain form alike, and a number the
    // application writes comes back grouped. The field is a text field with a decimal keyboard.
    'groupDigits' => false,
    // Optional trailing affordances (opt-in; off by default). `clearable` shows an
    // X button that empties the field,
    // refocuses it, and dispatches input/change so wire:model / x-model sync.
    // `copyable` shows a copy-to-clipboard button with a brief "Copied" state.
    // Both route the field through the flex wrapper and add a tiny inline Alpine
    // island; when neither is set the input renders without them.
    'clearable' => false,
    // What the X says it clears, as its accessible name and its tooltip. A field whose X
    // lifts more than the text (a found receipt, a started return) says so here.
    'clearLabel' => null,
    'copyable' => false,
    // A count of the characters under the field, counted in the browser as they are typed, with no
    // request to the server: `true` shows the number, "12 / 60" when the field has a maxlength; a
    // string is the sentence that shows it, with :count, :max and :remaining.
    'counter' => false,
    // Tokens a button under the field puts into it, in the browser, without a request: at the
    // caret the reader left there, or at the end. A list of tokens, or a map of each token to
    // what it stands for, which a screen reader hears after it: `['{YYYY}' => 'the year']`.
    'tokens' => null,
    'scope' => null,
    // HTML5 form-state props — declared so the schema and AI / IDE tools
    // know about them, and passed through like the bare HTML attributes
    // (required, disabled, readonly) a plain form writes.
    'required' => false,
    // Whether the label of a required field draws its asterisk. Off, the field stays required,
    // with the browser's check, and only the mark goes: a form in which every field is required
    // needs none.
    'requiredMark' => true,
    'disabled' => false,
    'readonly' => false,
    'autocomplete' => null,
    'placeholder' => null,
    // A value derived from other fields, such as a code from a name, that a switch below the field
    // opens for a value of the reader's own. `false` follows the derived value, read-only; `true`
    // holds the reader's own. Unset, the field has no switch.
    'own' => null,
    // The switch's label, saying what turning it on does: "Set the code myself".
    'ownLabel' => null,
    // The Livewire property the switch writes, live, so the server derives the value again when
    // it is turned off, and the lock follows without saving.
    'ownModel' => null,
    // The switch's name in a form without Livewire.
    'ownName' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $hideLabel = BooleanProp::from($hideLabel, false, 'input', 'hideLabel');
    $reserveMessage = BooleanProp::from($reserveMessage, false, 'input', 'reserveMessage');
    $clearable = BooleanProp::from($clearable, false, 'input', 'clearable');
    $groupDigits = BooleanProp::from($groupDigits, false, 'input', 'groupDigits');
    // A clear or copy button says which field it acts on, the way a multi-select pill says
    // which choice it removes: a form with several such fields would otherwise offer several
    // buttons called "Clear input". The field's name is its label, the caller's `aria-label`,
    // or the label of the field around it; a field with none of them keeps the bare wording.
    $labelText = \Pushery\WireKit\Support\SlotContent::textOf($label);
    if ($labelText === '') {
        $labelText = trim((string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'));
    }
    if ($labelText === '' && $wkField instanceof \Pushery\WireKit\Support\FieldControl) {
        $labelText = trim($wkField->labelText());
    }
    $clearText = filled($clearLabel)
        ? \Pushery\WireKit\Support\SlotContent::textOf($clearLabel)
        : ($labelText !== '' ? __('wirekit::Clear :label', ['label' => $labelText]) : __('wirekit::Clear input'));
    $copyText = $labelText !== '' ? __('wirekit::Copy :label', ['label' => $labelText]) : __('wirekit::Copy to clipboard');
    $mono = BooleanProp::from($mono, false, 'input', 'mono');

    // The field-value font: mono for codes/measurements, otherwise the sans stack.
    // Used by both the bare input and the wrapped input so the two render alike.
    $fontFamilyClass = $mono
        ? 'font-[family-name:var(--font-wk-mono)]'
        : 'font-[family-name:var(--font-wk-sans)]';
    $copyable = BooleanProp::from($copyable, false, 'input', 'copyable');
    // `counter`: a string that is a sentence is the format; one that only says yes or no, in any
    // spelling BooleanProp reads (`off` and `no` as well), is that.
    $counterFormat = is_string($counter) && trim($counter) !== '' && BooleanProp::orNull($counter) === null ? $counter : null;
    $counter = $counterFormat !== null || BooleanProp::from($counter, false, 'input', 'counter');
    $required = BooleanProp::from($required, false, 'input', 'required');
    $requiredMark = BooleanProp::from($requiredMark, true, 'input', 'requiredMark');
    // Whether the asterisk is drawn: the input's own `requiredMark`, else the form's around
    // it (Support\AwareProp), else the prop's default. The label is told on its tag: it renders
    // from this view, where the input no longer stands above it, so its own read would find
    // only the form.
    $requiredMark = BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], $requiredMark), true, 'input', 'requiredMark');
    $disabled = BooleanProp::from($disabled, false, 'input', 'disabled');
    $readonly = BooleanProp::from($readonly, false, 'input', 'readonly');
    // Following a derived value, the field is read-only: a reader can still reach and read it, and
    // a form still sends it, where a disabled field would be skipped by both.
    $own = $own === null ? null : BooleanProp::from($own, false, 'input', 'own');
    if ($own === false) {
        $readonly = true;
    }

    // `tokens`, each token once, with what it stands for or null. A token that is empty inserts
    // nothing, so it gets no button.
    $insertTokens = [];
    $tokensValue = \Pushery\WireKit\Support\ListProp::from($tokens, 'input', 'tokens');
    if (is_array($tokensValue)) {
        foreach ($tokensValue as $tokenKey => $tokenValue) {
            [$tokenText, $tokenMeaning] = is_int($tokenKey) ? [(string) $tokenValue, null] : [(string) $tokenKey, filled($tokenValue) ? (string) $tokenValue : null];
            if ($tokenText !== '') {
                $insertTokens[$tokenText] = $tokenMeaning;
            }
        }
    }
    $insertName = $labelText !== '' ? __('wirekit::Insert into :field', ['field' => $labelText]) : __('wirekit::Insert');

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the field takes the row's three
    // tracks itself, label, control and message, as `field` does: a button beside it then
    // stands level with the control whatever is above or below it. Not inside a `field`,
    // which takes the tracks for the control it wraps.
    $inAlignedRow = \Pushery\WireKit\Support\BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'input', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);
    // A bottom margin the caller's classes set on the control stays beside the empty error
    // paragraph below it (`data-wk-field-own-margin`, dist/wirekit.css).
    $callerMarginBelow = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'margin', ['b', 'be']);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'input');


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('input', $attributes->getAttributes());

    // A field that groups its digits shows them with marks, which a number field cannot hold, so
    // it is a text field. It writes the page's language, and the marks of the application's own
    // number formatter where there is one, for the script that groups (utils/grouped-digits.js).
    if ($groupDigits) {
        $type = 'text';
    }
    $groupedLocale = $groupDigits ? (\Pushery\WireKit\Support\LanguageTag::of(app()->getLocale()) ?? '') : '';
    $groupedMarks = $groupDigits ? \Pushery\WireKit\Support\LocalizedNumber::separators() : null;

    // A number or range field gives its value as text, and Livewire takes the server's echo of
    // an `int` or `float` property for a change and writes it over a newer value: a binding to
    // one gets `.number` and sends a number (Support\NumericModel). A field that groups its
    // digits gives its plain number as text the same way.
    if ($groupDigits || in_array(strtolower((string) $type), ['number', 'range'], true)) {
        $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);
    }

    // A date or time field drops the full timestamp Livewire sends for a date object, so a binding
    // to one warns in debug mode (Support\DateModel). A date object or a date and time as text in
    // `value`, `min` or `max`, as a model's date cast or `old()` hands one over, is written in the
    // field's own form: the field would drop it, stay empty and send nothing.
    if (isset(\Pushery\WireKit\Support\DateModel::FORMATS[strtolower((string) $type)])) {
        \Pushery\WireKit\Support\DateModel::warn('input', strtolower((string) $type), $attributes);
        $attributes = \Pushery\WireKit\Support\DateModel::writtenIn($attributes, strtolower((string) $type));
    }

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // The id from the attribute or the name; with neither, DomId counts one per request.
    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'input-'); // page-unique DOM id; see Support\DomId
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

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // Error detection: explicit prop or Laravel validation bag
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // Success / valid state — only when there is no error (error wins). A string
    // value renders a green confirmation message below the field; `true` shows the
    // green border alone. Not an `aria-invalid` state (the field is valid).
    // Tri-state (null | true | string message): `!== false` alone let the unbound
    // string 'false' (truthy) paint the success state — isFalse recognizes the
    // stringly-false spellings without collapsing a real success message.
    $hasSuccess = ! $hasError && $success !== null && ! BooleanProp::isFalse($success);
    // A message as text or as markup, as `hint` takes it; `true` alone is the state without one.
    $successMessage = is_string($success) || $success instanceof \Illuminate\Contracts\Support\Htmlable ? $success : null;
    // Whether the caller gave a prefix or a suffix. `0` is one, the leading digit of an area code
    // before the number, and a test of its truthiness would drop it; an empty string or `false`
    // is none. Every part that depends on a prefix or a suffix reads these.
    $hasPrefix = ! in_array($prefix, [null, false, ''], true);
    $hasSuffix = ! in_array($suffix, [null, false, ''], true);
    // One description list for the control: the component's own id first, then a caller's
    // aria-describedby. Written as separate attributes, the parser kept only the first copy,
    // so a caller's description was dropped or pushed the component's own out.
    // The format hint is a description whenever it is on, not only when it has something to say:
    // its text is decided in the browser, after this markup is written, and an element with no
    // text adds nothing to a computed description.
    $formatHint = BooleanProp::from($formatHint, false, 'input', 'formatHint');
    $showsFormatHint = $formatHint && in_array($type, ['date', 'datetime-local'], true);
    $describedBy = trim(implode(' ', array_filter([
        // The text before and after the value belongs to it (`https://`, a unit), so it describes
        // the field before the field's message does.
        $hasPrefix ? $id.'-prefix' : '',
        $hasSuffix ? $id.'-suffix' : '',
        $hasError ? $id.'-error' : ($hasSuccess && $successMessage ? $id.'-success' : ($hint ? $id.'-hint' : '')),
        $showsFormatHint ? $id.'-format-hint' : '',
        (string) $attributes->get('aria-describedby', ''),
    ], static fn (string $part): bool => $part !== '')));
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

    // A native date, time or date-and-time field takes a grid with its content centered on the
    // block axis. WebKit centers the text only while the field lays its parts out in a row or a
    // grid: given a block box, the text sat against the top edge, 8px above the middle of a 40px
    // field. A grid rather than a flex row, because Blink's date field holds its text and its
    // calendar icon in an inner box that a flex row shrinks to their width, so the icon stood right
    // behind the date with empty field after it; a grid item stretches across the field and the
    // icon keeps the end edge. The other engines center the text either way.
    $isNativeTemporal = in_array($type, ['date', 'time', 'datetime-local'], true);
    // A whole number of characters above zero, on a field whose width the browser takes from `size`.
    // The HTML attribute applies to the six types of text below and to no other: Blink and WebKit
    // draw a number field twenty characters wide, or as wide as its `min` and `max`, whatever its
    // `size`. Anything else leaves the field the width of its line.
    $chars = filled($chars) ? \Pushery\WireKit\Support\NumericProp::int($chars, 0, 'input', 'chars') : 0;
    $takesSize = in_array(strtolower((string) $type), ['text', 'search', 'url', 'tel', 'email', 'password'], true);
    if ($chars > 0 && ! $takesSize && config('app.debug')) {
        logger()->debug(sprintf('WireKit input: `chars` is ignored on a field of type %s, whose width the browser does not take from `size`. A short number goes in a field of type text with `inputmode="numeric"`.', (string) $type));
    }
    $chars = $chars > 0 && $takesSize ? $chars : null;

    // Base classes: all values reference design tokens — no hardcoded colors or sizes
    //
    // Note on :user-invalid styling:
    // The [&:user-invalid]:* utilities below give every input automatic visual
    // feedback for native HTML5 constraint violations (type, pattern, min, max,
    // required, minlength, maxlength, step). :user-invalid — unlike :invalid —
    // only activates after the user has interacted with the field (touched it
    // and blurred, or tried to submit the form), which avoids the UX footgun
    // of showing red borders on every empty required field at page load.
    // This runs independently of the $error prop: $error handles server-side
    // Laravel validation errors, :user-invalid handles client-side HTML5
    // constraint violations. Both produce the same red border + red focus ring.
    $inputClasses = WireKit::resolveClasses('input', 'base', implode(' ', [
        $isNativeTemporal ? 'grid items-center w-full' : ($chars === null ? 'block w-full' : 'block w-auto max-w-full'),
        $fontFamilyClass,
        'tracking-[var(--font-wk-letter-spacing)]',
        'bg-[var(--color-wk-bg-input)]',
        // Read-only takes the muted surface, so a field that accepts no typing does not look
        // like one that does. Not the disabled treatment: the value stays fully legible,
        // selectable and focusable, and it is still sent with the form.
        '[&[readonly]]:bg-[var(--color-wk-bg-muted)]',
        'text-[color:var(--color-wk-text)]',
        'placeholder:text-[color:var(--color-wk-text-placeholder)]',
        'border-[length:var(--border-wk-width)]',
        'shadow-[var(--shadow-wk-sm)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        '[&:user-invalid:not([data-wk-cleared])]:border-[var(--color-wk-border-error)]',
        '[&:user-invalid:not([data-wk-cleared]):focus-visible]:ring-[var(--color-wk-danger-text)]',
        // A field marked `aria-invalid="true"` from outside, by a component that writes its
        // message elsewhere or by a check in the browser, draws the colors of `error` without a
        // message of its own. These come after the pointer's color in the stylesheet, so they
        // hold under the pointer too.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
    ]), $scope);

    // Border and focus-ring color switch between error, success, and normal state — all via
    // tokens. Each state names its own ring color and the base list names none: two ring colors
    // on one element are decided by the stylesheet's order, which put the resting ring over the
    // error one.
    $stateClasses = match (true) {
        (bool) $hasError => 'border-[var(--color-wk-border-error)] focus-visible:ring-[var(--color-wk-danger-text)]',
        $hasSuccess => 'border-[var(--color-wk-border-success)] focus-visible:ring-[var(--color-wk-success-text)]',
        // The hover border belongs to the resting state only: on an error or a success border
        // it would win under the pointer, and the state would turn gray exactly while the
        // reader reaches for the field.
        default => 'border-[var(--color-wk-border-strong)] hover:border-[var(--color-wk-border-strong-hover)] focus-visible:ring-[var(--color-wk-ring)]',
    };

    // Size classes: height, padding, font size, radius — all from sizing tokens
    // A minimum height rather than a height: at the default type the value is shorter than the
    // token, so the field keeps its size, and with a larger type (the font scale, or a browser
    // that grows the text and not the rem) the field grows with its value instead of cutting it.
    // The field and its frame stand at the start of their track (`self-start`): in an aligned row
    // they are grid items, and a minimum height would stretch them to the tallest control there.
    $sizeClasses = match ($size) {
        'sm' => implode(' ', [
            'min-h-[var(--size-wk-sm)]',
            'px-[var(--padding-wk-x-sm)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-sm)]',
        ]),
        'md-compact' => implode(' ', [
            'min-h-[var(--size-wk-md-compact)]',
            'px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'md' => implode(' ', [
            'min-h-[var(--size-wk-md)]',
            'px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-md)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'lg' => implode(' ', [
            'min-h-[var(--size-wk-lg)]',
            'px-[var(--padding-wk-x-lg)]',
            'text-[length:var(--text-wk-lg)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        default => WireKit::validateProp('input', 'size', $size, ['sm', 'md-compact', 'md', 'lg']),
    };

    // Prefix/suffix-wrapper sizing — computed here in the @php block (not
    // inline in the wrapper's @class directive) so the hyphenated size key
    // 'md-compact' stays in the context where the drift class-detector's
    // shape-marker pass correctly treats it as a dispatch key, not a class.
    $prefixWrapperSizeClass = match ($size) {
        'sm' => 'rounded-[var(--radius-wk-sm)] min-h-[var(--size-wk-sm)]',
        'md-compact' => 'rounded-[var(--radius-wk-md)] min-h-[var(--size-wk-md-compact)]',
        'lg' => 'rounded-[var(--radius-wk-md)] min-h-[var(--size-wk-lg)]',
        default => 'rounded-[var(--radius-wk-md)] min-h-[var(--size-wk-md)]',
    };
    $prefixInputPadClass = match ($size) {
        'sm' => 'px-[var(--padding-wk-x-sm)] text-[length:var(--text-wk-sm)]',
        'md-compact' => 'px-[var(--padding-wk-x-md)] text-[length:var(--text-wk-sm)]',
        'lg' => 'px-[var(--padding-wk-x-lg)] text-[length:var(--text-wk-lg)]',
        default => 'px-[var(--padding-wk-x-md)] text-[length:var(--text-wk-md)]',
    };
    // The whole text of a prefix or suffix, for the title of the span that cuts it with an
    // ellipsis: a narrow frame does, on a phone or in a narrow column, and so does a reader's
    // wider text spacing. A pointer reads it there, and a screen reader reads the span whole.
    $prefixWhole = $hasPrefix ? \Pushery\WireKit\Support\SlotContent::textOf($prefix) : '';
    $suffixWhole = $hasSuffix ? \Pushery\WireKit\Support\SlotContent::textOf($suffix) : '';

    // Trailing affordances (clearable / copyable) route the field through the
    // flex wrapper so the buttons sit as inline siblings. The Alpine island that
    // drives clear() / copy() holds the buttons only, beside the field and never
    // around it, so an `x-ref` the caller puts on the field registers on the
    // caller's component.
    $hasAffordances = $clearable || $copyable;

    // How large the clear and copy buttons are. 24px meets WCAG 2.2 AA and is fine under a
    // mouse, and too small for a finger. `lg` is the size a field worked by finger reaches for,
    // so there they take the touch target on any pointer; on a coarse pointer every size does,
    // through the `wk-field-affordance` rule in dist/wirekit.css.
    $affordanceSizeClasses = $size === 'lg'
        ? 'min-w-[var(--size-wk-touch-target)] min-h-[var(--size-wk-touch-target)]'
        : 'min-w-[24px] min-h-[24px]';
    // Each button keeps --padding-wk-x-md to its right, the inset of the leading and trailing
    // slots, so a field with an icon in front and a button behind is as deep on both sides.
    // The leading/trailing icon slots live inside the field frame, so — like
    // prefix/suffix and the affordance buttons — they route the field through the
    // flex wrapper.
    $hasLeading = \Pushery\WireKit\Support\SlotContent::given($leading ?? null);
    $hasTrailing = \Pushery\WireKit\Support\SlotContent::given($trailing ?? null);
    $useWrapper = $hasPrefix || $hasSuffix || $hasAffordances || $hasLeading || $hasTrailing;

    // A caller's `min-w-*` holds on a touch screen too, where the stylesheet's floor of 44px would
    // replace it: the mark hands the minimum width back to the classes (dist/wirekit.css).
    $ownMinWidth = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'min-width', ['all']);

    // In a frame, the field the eye sees is the frame, so a width of the caller's own goes to it, and
    // the input fills it. The margins go with it; a minimum width stays with the input, which keeps
    // its share of the frame (UtilityClasses::fieldBox()).
    $frameClasses = '';

    if ($useWrapper) {
        [$frameClasses, $fieldClasses] = \Pushery\WireKit\Support\UtilityClasses::fieldBox(\Illuminate\Support\Arr::toCssClasses($attributes->get('class')), frame: true);

        if ($frameClasses !== '') {
            $attributes = new \Illuminate\View\ComponentAttributeBag([...$attributes->getAttributes(), 'class' => $fieldClasses]);
        }
    }

    $frameAttributes = new \Illuminate\View\ComponentAttributeBag($frameClasses === '' ? [] : ['class' => $frameClasses]);
@endphp

@php
    // `failure: 'keep'` is what makes this component eligible at all.
    //
    // No `x-ref="control"`: the commit reads `$event.target.value`, which is
    // what the change event hands over anyway, and `keep` never writes on
    // failure — so the resync the ref would enable has nothing to do.
    //
    // `value` is handed over, and it is not the same decision. The two were
    // once treated as one, and the layer was dead in every render: this layer is
    // the outermost x-data here, so an undeclared `value` is not in scope for
    // the default binding either, `init()` sets `_bindMissing`, and `run()`
    // returns before it ever reaches Livewire. Nothing flipped, nothing was
    // announced, nothing was sent — and the component looked supported. What it
    // seeds is only the baseline; `keep` never writes it back.
    $optimisticConfig = ($optimistic === null || $disabled || $readonly) ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'value' => (string) ($attributes->get('value') ?? ''),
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

    // With the optimistic layer this component renders a root around the field, which would
    // take a caller's `x-ref`. The name then moves to `x-wk-ref`, which registers the field on
    // the root above `data-wk-ref-scope` (resources/js/utils/caller-ref.js). Without the layer
    // there is no root of ours, and the caller's `x-ref` stays as written.
    $callerRef = $optimisticConfig ? trim((string) $attributes->get('x-ref', '')) : '';
    if ($callerRef !== '') {
        $attributes = $attributes->except('x-ref');
    }
    // With the optimistic layer the field stands inside a root of ours, where `.parent` would still
    // find the layer's names: the caller's `x-model` reaches it as `x-wk-model`, read above the
    // layer's element, which marks the boundary (CallerModel::onField()).
    $modelScope = $optimisticConfig && \Pushery\WireKit\Support\CallerModel::binds($attributes);
    $attributes = $modelScope ? \Pushery\WireKit\Support\CallerModel::onField($attributes) : $attributes;

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($hasError) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif class="relative space-y-1.5 min-w-0" @if($callerRef !== '' || $modelScope) data-wk-ref-scope @endif @if($optimisticConfig) x-data="wirekitOptimistic({{ $optimisticConfig }})" @endif>
    @if($label)
        {{-- A visually hidden label draws no asterisk: the mark is for the eye, which does not see
             this label, and the field's own `required` says it to a screen reader. --}}
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id" :required="$required && ! $hideLabel" :required-mark="$requiredMark" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track, held so that the control stays on the middle one: a label
             hidden from the eye is out of the flow and holds no track. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    @if($useWrapper)
        {{-- Wrapper: flex row places prefix/suffix (and the clearable/copyable
             affordance buttons) as inline siblings so the input padding adjusts
             to the actual content width instead of a hardcoded value. --}}
        <div
            {{ $frameAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($frameAttributes, [
            // A field of a number of characters keeps its frame around its parts, as wide as they are.
            $chars === null ? 'flex items-center' : 'inline-flex items-center max-w-full',
            // At the start of its track in an aligned row, where the frame is a grid item: with a
            // minimum height it would stretch to the tallest control of the row, as the field below does.
            'self-start',
            // The frame is the field a finger aims at, so on a coarse pointer it takes the 44px
            // floor and the input inside gives its own up (dist/wirekit.css). Without the marker
            // a framed field stayed 40px tall on a phone while a plain one grew to 44.
            'wk-field-frame',
            'bg-[var(--color-wk-bg-input)]',
            // The frame paints the surface here, so read-only is read through it.
            'has-[input[readonly]]:bg-[var(--color-wk-bg-muted)]',
            'border-[length:var(--border-wk-width)]',
            'shadow-[var(--shadow-wk-sm)]',
            'overflow-hidden',
            'transition-colors',
            'duration-[var(--transition-wk-duration)]',
            'ease-[var(--transition-wk-easing)]',
            'has-[:focus-visible]:ring-[length:var(--ring-wk-width)]',
            'has-[:focus-visible]:ring-offset-[length:var(--ring-wk-offset)]',
            'has-[:focus-visible]:ring-offset-[var(--color-wk-ring-offset)]',
            // Mirror the inner input's :user-invalid state onto the wrapper
            // so the border and focus ring on the wrapper turn red too. Uses
            // :has() so we don't need any JS sync between input and wrapper.
            'has-[:user-invalid:not([data-wk-cleared])]:border-[var(--color-wk-border-error)]',
            'has-[:user-invalid:not([data-wk-cleared]):focus-visible]:ring-[var(--color-wk-danger-text)]',
            // And an `aria-invalid="true"` from outside, as on a field without a frame.
            'has-[[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
            'has-[[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
            // One border and one ring color per state, as on the field without a frame.
            $hasError
                ? 'border-[var(--color-wk-border-error)] has-[:focus-visible]:ring-[var(--color-wk-danger-text)]'
                : ($hasSuccess
                    ? 'border-[var(--color-wk-border-success)] has-[:focus-visible]:ring-[var(--color-wk-success-text)]'
                    : 'border-[var(--color-wk-border-strong)] hover:border-[var(--color-wk-border-strong-hover)] has-[:focus-visible]:ring-[var(--color-wk-ring)]'),
            $prefixWrapperSizeClass,
        ])) }}
            @if($frameClasses !== '' && $errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif>
            @if($hasLeading)
                {{-- Leading addon (an icon / unit glyph) inside the frame. The slot
                     owns its own a11y — a decorative <x-wirekit::icon> is aria-hidden
                     already; the field's label is its accessible name. --}}
                <span class="shrink-0 inline-flex items-center ps-[var(--padding-wk-x-md)] text-[color:var(--color-wk-text-subtle)]">{{ $leading }}</span>
            @endif

            @if($hasPrefix)
                {{-- The prefix keeps its width while it fits beside the field. A longer one, such as
                     the host before a path, is cut with an ellipsis, so the field keeps half of the
                     frame to type in, and its whole text stands in its title. Beside a field of a
                     number of characters it keeps its width while it fits in the frame at all,
                     since that field gives way first. --}}
                <span id="{{ $id }}-prefix" class="min-w-0 truncate select-none ps-[var(--padding-wk-x-md)] text-[color:var(--color-wk-text-subtle)] text-[length:var(--text-wk-md)] font-[family-name:var(--font-wk-sans)]"@if($prefixWhole !== '') title="{{ $prefixWhole }}"@endif>{{ $prefix }}</span>
            @endif

            <input
                id="{{ $id }}"
                @if($name !== '') name="{{ $name }}" @endif
                type="{{ $type }}"
                @if($chars !== null) size="{{ $chars }}" @endif
                @if($groupDigits)
                    x-wk-grouped-digits
                    data-wk-grouped-locale="{{ $groupedLocale }}"
                    @if($groupedMarks !== null) data-wk-grouped-marks="{{ \Pushery\WireKit\Support\AlpinePayload::json($groupedMarks) }}" @endif
                    @unless($attributes->has('inputmode')) inputmode="decimal" @endunless
                @endif
                {{-- The kit draws its own clear button, so on a field of type search the browser's
                     is hidden through this marker (dist/wirekit.css) and the field shows one. --}}
                @if($clearable) data-wk-clearable @endif
                {{-- Marks a field beside a prefix or a suffix. On a touch screen the stylesheet hands
                     its minimum width back to its classes through this marker (dist/wirekit.css), so
                     it keeps the half of the frame the classes below give it there too. --}}
                @if($hasPrefix || $hasSuffix) data-wk-affixed @endif
                @if($ownMinWidth) data-wk-own-min-width @endif
                @if($required) required @elseif($fieldRequired) aria-required="true" @endif
                @if($disabled) disabled @endif
                @if($readonly) readonly @endif
                @if($autocomplete !== null) autocomplete="{{ $autocomplete }}" @endif
                @if($placeholder !== null) placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}" @endif
                @if($hasError) aria-invalid="true" @endif
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
                @if($optimisticConfig)
                    x-bind:aria-busy="isPending"
                    {{-- `change`, not `input`: typing fires input per keystroke,
                         and the event that ends the input is leaving the
                         field. --}}
                    x-on:change="run($event.target.value)"
                @endif
                {{ $attributes->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [
                    'wk-field', // 16px iOS-zoom floor on phones (dist/wirekit.css)
                    // As tall as the frame, which may grow with a larger type, so the value stands in
                    // the middle of it. Only a field without a height of its own stretches: `h-full`
                    // here, in a frame whose height is a minimum, leaves it as tall as its line and
                    // at the top.
                    $chars === null ? 'w-full' : 'w-auto',
                    'self-stretch bg-transparent border-none shadow-none',
                    // The field grows from nothing into the room the frame leaves, so the parts
                    // beside it keep their own width while they fit. A field of a number of
                    // characters grows no wider than those characters, so the frame closes around
                    // it, and in a frame narrower than the field and its parts together the field
                    // gives way while a prefix or a suffix keeps its width.
                    'flex-1',
                    'max-w-fit' => $chars !== null,
                    // A flex item keeps the width of its content unless told otherwise, so in a
                    // frame narrower than that the field would reach past the edge of the frame.
                    // Beside a prefix or a suffix it keeps half of the frame, and the text gives way.
                    // A field of a number of characters keeps no half: beside a part wider than
                    // itself, half of the frame is more than its characters, and the part would be
                    // cut where its parent has room for both.
                    'min-w-0' => $chars !== null || (! $hasPrefix && ! $hasSuffix),
                    'min-w-1/2' => $chars === null && ($hasPrefix || $hasSuffix),
                    'block' => ! $isNativeTemporal,
                    'grid items-center' => $isNativeTemporal,
                    $fontFamilyClass,
                    'text-[color:var(--color-wk-text)]',
                    'placeholder:text-[color:var(--color-wk-text-placeholder)]',
                    'focus:outline-hidden focus:ring-0',
                    'disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed',
                    $prefixInputPadClass,
                    'ps-1' => $hasPrefix || $hasLeading,
                    'pe-1' => $hasSuffix || $hasAffordances || $hasTrailing,
                ])) }}
            />

            @if($hasSuffix)
                <span id="{{ $id }}-suffix" class="min-w-0 truncate select-none pe-[var(--padding-wk-x-md)] text-[color:var(--color-wk-text-subtle)] text-[length:var(--text-wk-md)] font-[family-name:var(--font-wk-sans)]"@if($suffixWhole !== '') title="{{ $suffixWhole }}"@endif>{{ $suffix }}</span>
            @endif

            @if($hasTrailing)
                {{-- Trailing addon (an icon / unit glyph) inside the frame, before any
                     clearable/copyable affordance buttons. The slot owns its a11y. --}}
                <span class="shrink-0 inline-flex items-center pe-[var(--padding-wk-x-md)] text-[color:var(--color-wk-text-subtle)]">{{ $trailing }}</span>
            @endif

            @wirekitLast($hasAffordances)
                {{-- The island that drives clear() / copy(). Its methods live in
                     resources/js/components/input.js, because an inline object literal
                     cannot declare methods under Alpine's CSP build. It holds the
                     buttons and the live region only: the field stays outside it, in
                     the caller's scope, so an `x-ref` on the field is the caller's.
                     The island reaches the field through the frame it sits in. --}}
                <span x-data="wirekitInput" class="shrink-0 inline-flex items-center">
                @if($copyable)
                    {{-- Copy-to-clipboard button. Swaps to a check icon and announces
                         "Copied" via the polite live region below for ~2s. Static
                         aria-label is the no-JS fallback; Alpine :aria-label swaps it
                         to reflect the copied state. ring-inset so the focus ring is
                         never clipped by the wrapper's overflow-hidden. --}}
                    <button
                        type="button"
                        @click="copy()"
                        @if($disabled) disabled @endif
                        aria-label="{{ $copyText }}"
                        :aria-label="copied ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copied to clipboard')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($copyText) }}"
                        class="wk-field-affordance shrink-0 inline-flex items-center justify-center {{ $affordanceSizeClasses }} me-[var(--padding-wk-x-md)] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed transition-colors duration-[var(--transition-wk-duration)] cursor-pointer"
                    >
                        <svg x-show="! copied" class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M7 3.5A1.5 1.5 0 018.5 2h3.879a1.5 1.5 0 011.06.44l3.122 3.12A1.5 1.5 0 0117 6.622V12.5a1.5 1.5 0 01-1.5 1.5h-1v-3.379a3 3 0 00-.879-2.121L10.5 5.379A3 3 0 008.379 4.5H7v-1z"/>
                            <path d="M4.5 6A1.5 1.5 0 003 7.5v9A1.5 1.5 0 004.5 18h7a1.5 1.5 0 001.5-1.5v-5.879a1.5 1.5 0 00-.44-1.06L9.44 6.439A1.5 1.5 0 008.378 6H4.5z"/>
                        </svg>
                        <svg x-show="copied" x-cloak class="w-4 h-4 text-[color:var(--color-wk-success-text)]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/>
                        </svg>
                    </button>
                @endif

                @if($clearable)
                    {{-- Clear button. Only visible when the field has content
                         (hasValue); empties + refocuses the field. An icon-only button, so its
                         name is also its tooltip; the tooltip does not describe the button a
                         second time, because the name already says the same words. --}}
                    <x-wirekit::tooltip :text="$clearText" :focusable-trigger="false" :describes="false" x-show="hasValue" x-cloak class="shrink-0">
                    <button
                        type="button"
                        @click="clear()"
                        {{-- A read-only field keeps its value, so the button that empties it is
                             out of use there too. The copy button above stays: copying changes
                             nothing, and `copyable readonly` is the documented token field. --}}
                        @if($disabled || $readonly) disabled @endif
                        aria-label="{{ $clearText }}"
                        class="wk-field-affordance shrink-0 inline-flex items-center justify-center {{ $affordanceSizeClasses }} me-[var(--padding-wk-x-md)] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed transition-colors duration-[var(--transition-wk-duration)] cursor-pointer"
                    >
                        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z"/>
                        </svg>
                    </button>
                    </x-wirekit::tooltip>
                @endif

                {{-- Polite live region announces the copy success to screen readers. --}}
                {{-- The only feedback a screen-reader user gets after copying — nothing changes visually. --}}
                <span aria-live="polite" aria-atomic="true" class="sr-only" x-text="copied ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Copied to clipboard')) }} : ''"></span>
                </span>
            @endwirekitLast
        </div>
    @else
        {{-- No prefix/suffix: render plain input with full styling --}}
        <input
            id="{{ $id }}"
            @if($name !== '') name="{{ $name }}" @endif
            type="{{ $type }}"
            @if($chars !== null) size="{{ $chars }}" @endif
            @if($groupDigits)
                x-wk-grouped-digits
                data-wk-grouped-locale="{{ $groupedLocale }}"
                @if($groupedMarks !== null) data-wk-grouped-marks="{{ \Pushery\WireKit\Support\AlpinePayload::json($groupedMarks) }}" @endif
                @unless($attributes->has('inputmode')) inputmode="decimal" @endunless
            @endif
            @if($required) required @elseif($fieldRequired) aria-required="true" @endif
            @if($disabled) disabled @endif
            @if($readonly) readonly @endif
            @if($autocomplete !== null) autocomplete="{{ $autocomplete }}" @endif
            @if($placeholder !== null) placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}" @endif
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
            @if($optimisticConfig)
                x-bind:aria-busy="isPending"
                x-on:change="run($event.target.value)"
            @endif
            @if($errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif
            @if($ownMinWidth) data-wk-own-min-width @endif
            {{-- wk-field: 16px iOS-zoom floor on phones (dist/wirekit.css) --}}
            {{ $attributes->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-field', 'self-start', $inputClasses, $stateClasses, $sizeClasses])) }}
        />
    @endif

    {{-- Error / success / hint text use design tokens for automatic dark mode (error wins, then success, then hint) --}}
    {{-- `reserve-message` keeps the line's height whether or not there is
         anything to say. In a stacked form that is wasted space; in a horizontal
         toolbar it is the difference between a working layout and one that
         jumps, because an appearing error grows this element and every sibling
         in the row re-anchors to the new bottom edge. Aligning the row does not
         help: `items-end` follows the growth and `items-start` lines things up
         with the label rather than the control.

         `select-none` is the mouse half of the same decision `aria-hidden` makes for a
         screen reader: the line holds space, not text, so there is nothing here to select
         either. Without it a drag-select across a form carries one stray no-break space per
         reserved field into whatever gets pasted. --}}
    @if($showsFormatHint)
        {{-- The message and the format hint below it are one part, for the same reason as the
             tokens below: an aligned row has three tracks, and a fourth part has none. --}}
        <div class="space-y-1.5 min-w-0">
    @endif
    @if($insertTokens !== [])
        {{-- The tokens and the message below them are one part, so an aligned row keeps its three
             tracks: a fourth part would have no track of its own in the row's subgrid. --}}
        <div class="space-y-1.5 min-w-0">
            @include('wirekit::components.partials.insert-tokens', [
                'insertFor' => $id,
                'insertTokens' => $insertTokens,
                'insertName' => $insertName,
                'insertDisabled' => $disabled || $readonly,
            ])
    @endif
    @if($counter)
        {{-- With a count, the message and the count share one line, and in an aligned row one track:
             a fourth part would have no track of its own in the row's subgrid. --}}
        <div class="flex items-start gap-[var(--gap-wk-sm)]">
            <div class="min-w-0 flex-1">
    @endif
    @php
        $errorShown = $hasError && $errorMessage;
    @endphp
    @if($errorAwaited || $errorShown)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error. A message that arrives with a Livewire update then changes a live
             region the page already has, and a screen reader announces it; a region that arrives
             together with its text is a new node, and nothing is said. It comes first among the
             messages, so an update finds it in the same place and changes its text.

             Empty, it takes no room and no track (`data-wk-field-error`, dist/wirekit.css): the part
             after it, a message or the spacer below, keeps both. --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $errorShown ? $errorMessage : '' }}</p>
    @endif
    @if($inAlignedRow && ! $counter && $insertTokens === [] && ! $showsFormatHint && ! ($reserveMessage || $errorShown || ($hasSuccess && $successMessage) || $hint))
        {{-- Nothing below the control, and the track still ends here, or the row's next field
             would be pulled up into it. --}}
        <span data-wk-field-part="message" aria-hidden="true"></span>
    @endif
    @if($reserveMessage && ! ($errorShown || ($hasSuccess && $successMessage) || $hint))
        <p data-wk-prose-skip aria-hidden="true" class="select-none text-[length:var(--text-wk-sm)]">&nbsp;</p>
    @endif
    @if(! $errorShown && $hasSuccess && $successMessage)
        <p data-wk-prose-skip id="{{ $id }}-success" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-success-text)]">{{ $successMessage }}</p>
    @elseif(! $errorShown && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif
    @if($counter)
            </div>
            @include('wirekit::components.partials.character-counter', [
                'counterFor' => $id,
                'counterFormat' => $counterFormat,
                'counterValue' => $attributes->get('value'),
                'counterMax' => $attributes->get('maxlength'),
            ])
        </div>
    @endif
    @if($insertTokens !== [])
        </div>
    @endif
    @if($showsFormatHint)
            {{-- Composed in the browser, which alone knows its own date order. The translated
                 sentence travels from here, so the wording is the page's language. While the two
                 orders agree the paragraph is empty, and its negative top margin cancels the space
                 above it: a field with the hint on stands as tall as one without it. Its sentence
                 takes no part in the field's width (`contain-inline-size`): it wraps at the width
                 the field has without it, so a field as wide as its content in a row keeps its
                 width once the sentence arrives. --}}
            <p
                data-wk-prose-skip
                data-wk-format-hint
                id="{{ $id }}-format-hint"
                x-data="wirekitDateFormatHint({
                    locale: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\IcuLocale::tag()) }},
                    template: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Your browser writes dates in a different order than this page: :appDate is entered as :fieldDate.')) }},
                })"
                x-text="message"
                class="contain-inline-size text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)] empty:-mt-1.5"
            ></p>
        </div>
    @endif

    @if($own !== null)
        {{-- The switch opens the field for a value of the reader's own and locks it to the derived
             value again. `wirekitOwnValue` sets the lock in the browser at once, so a plain form
             needs no round trip; with `own-model` the switch sends its state live as well, and the
             server derives the value anew and renders the same lock. Its id stays put, so the
             focus stays on it through the update. --}}
        @php
            $ownSwitchAttributes = new \Illuminate\View\ComponentAttributeBag(array_filter([
                'id' => $id.'-own',
                'name' => filled($ownName) ? (string) $ownName : null,
                'checked' => $own ?: null,
                'aria-controls' => $id,
                'data-wk-own-for' => $id,
                'wire:model.live' => filled($ownModel) ? (string) $ownModel : null,
            ], static fn (mixed $value): bool => $value !== null));
        @endphp
        <x-wirekit::toggle
            size="sm"
            :align-fields="false"
            :label="\Pushery\WireKit\Support\BlankName::first($ownLabel, __('wirekit::Set my own value'))"
            :disabled="$disabled"
            :scope="$scope"
            x-data="wirekitOwnValue()"
            x-on:change="follow()"
            :attributes="$ownSwitchAttributes"
        />
    @endif

    {{-- The live region of an optimistic field (partials/optimistic-announcer). It stands last, so
         it is included rather than written in a block, and Livewire writes no morph markers around it. --}}
    @includeWhen($optimisticConfig, 'wirekit::components.partials.optimistic-announcer')
</div>
