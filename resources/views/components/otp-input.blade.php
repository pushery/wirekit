{{-- optimistic-ui: supported
     Uses the `keep` failure exit — a refusal keeps the code and says only that
     it was not accepted. That is not a preference here, it is the whole reason this
     component was blocked: clearing the boxes on a refusal would make the reader
     re-enter a one-time code that may well have expired in the meantime.

     The commit boundary is the code being complete, not any single keystroke.
     The field syncs on every character, so anything hung on that would
     fire once per box; `wirekit:otp-complete` fires once, when the last box is
     filled, and again after a correction — which is exactly the moment a
     one-time code is normally submitted. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade folded it
    // into the bag and it landed on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk. StrictnessGate did not
    // complain either, because `required` is in its HTML passthrough list — so it looked like
    // a legitimate attribute all the way down. The result was a required field that submits
    // empty, in the same form as a plain input that behaves correctly.
    'required' => false,
    // Whether the label of a required code draws its asterisk. Off, the code stays required,
    // with `aria-required` on every box and the check of an empty code, and only the mark goes:
    // a form in which every field is required needs none.
    'requiredMark' => true,
    // The Livewire method to call when the code is complete — not per keystroke.
    // A refusal keeps what was entered; see the note above. Null leaves the
    // component exactly as it has always rendered.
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
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    'length' => config('wirekit.components.otp-input.length', 6),
    'masked' => config('wirekit.components.otp-input.masked', false),
    'scope' => null,
    // Which characters a box accepts. Defaults to digits.
    //
    // "OTP" does not mean "numeric": an ambiguity-free alphabet like
    // ABCDEFGHJKMNPQRSTUVWXYZ23456789 (no I/1, no O/0) is chosen deliberately —
    // it carries far more entropy per character and survives being read aloud.
    // With digits only, such a code could not be entered at all: every keystroke
    // outside the set is discarded, and the boxes stay empty with no message.
    'alphabet' => '0123456789',
    // How many boxes form a group. Null gives one wrapping row, breaking wherever
    // the width runs out.
    //
    // Without it an eight-digit code can break 6+2 or 5+3 and a six-digit one 5+1,
    // wherever the width runs out: a break in the middle of a code, at no boundary
    // the code has, while somebody copying it from an email reads one line there.
    //
    // The prop does not force a break: the groups sit in a wrapping row and each
    // group itself does not wrap, so a row that fits stays a row and a row that does
    // not breaks at a group boundary. `group="4"` on eight digits is one row on a
    // desktop and 4+4 on a phone.
    'group' => null,
    // Where the row of boxes sits inside the control's own width.
    //
    // A one-time code almost always stands in a centered card — the heading, the sentence
    // and the button are all centered — and the row of boxes has to be able to follow. At
    // `start` the container carries `flex flex-wrap` and no `justify`, so it packs to the
    // start; and when the row wraps, the second line sits under the start of the first
    // rather than under its middle.
    //
    // A prop rather than a note, because the call site cannot reach the row: a class written
    // on the tag lands on the outer wrapper, so a centering utility there never touches it.
    // The only other way is a rule over this component's internal markup — `justify-content`
    // on a descendant `[role="group"]` — which breaks silently the day the markup moves.
    //
    // `start` by default, where a flex row packs when nothing tells it otherwise; `center`
    // and `end` move the row, and `stretch` fills the control's width instead; see the
    // alignment block below.
    'justify' => config('wirekit.components.otp-input.justify', 'start'),
    // The size of every box: `sm` 32px, `md` 40px (the default), `lg` 48px, `xl` 56px.
    //
    // A touch device already lifts the boxes to the touch target, through the
    // `pointer: coarse` floor in the stylesheet. What it cannot reach is a surface that is
    // worked by finger and reports a fine pointer — a till or a kiosk with a mouse plugged
    // in, where the boxes stayed 40px. `lg` clears 44px on any pointer, and the class list
    // below gives each size its own box so the square survives. `md` by default, so no
    // existing field changes size.
    'size' => config('wirekit.components.otp-input.size', 'md'),
    // Focus the first box on load.
    //
    // A one-time-code screen is single-purpose: the reader arrived from a
    // redirect whose status region has already said the code was sent, and the
    // boxes are the only thing on the page they came to operate. Every sibling
    // screen in that flow focuses its field, and an `autofocus` written at the
    // call site would land in the attribute bag and be dropped with it: one extra
    // Tab for a keyboard reader, and a pre-filled email field read out first for
    // a screen-reader reader.
    //
    // Default false, because an OTP field is not always alone on its page and
    // moving focus on a page somebody is already reading takes them somewhere
    // they did not ask to go. WCAG forbids neither; the call site knows which
    // of the two screens it is building.
    'autofocus' => false,
    // Disable the whole control: native `disabled` on every digit box and on the
    // hidden input that carries the combined value, plus `aria-disabled` on the
    // group so a reader who lands there before reaching a box hears it too.
    //
    // Declared here because the attribute bag never reaches the digit boxes: the only
    // reads are `->only('class')` on the wrapper, `->whereStartsWith('wire:model')` on
    // the hidden input and `->get('aria-label')`. Undeclared, a one-time-code field
    // written `disabled` would emit nothing anywhere and stay fully typeable, pasteable
    // and submittable, announced as editable, and the `disabled:` variants below could
    // never fire.
    'disabled' => false,
    // Read-only as a native field is: every box keeps its tab stop and the code is sent, and
    // nothing changes it, not a key, a paste or a code the platform fills in. Declared for the
    // reason `disabled` is: the attribute bag never reaches the boxes, and undeclared the
    // attribute landed on the wrapper, where it is no valid attribute and stops nothing.
    'readonly' => false,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $masked = BooleanProp::from($masked, false, 'otp-input', 'masked');
    $autofocus = BooleanProp::from($autofocus, false, 'otp-input', 'autofocus');
    $disabled = BooleanProp::from($disabled, false, 'otp-input', 'disabled');
    $readonly = BooleanProp::from($readonly, false, 'otp-input', 'readonly');
    $required = BooleanProp::from($required, false, 'otp-input', 'required');
    $requiredMark = BooleanProp::from($requiredMark, true, 'otp-input', 'requiredMark');
    // Whether the asterisk is drawn: the code's own `requiredMark`, else the form's around
    // it (Support\AwareProp), else the prop's default. The label is told on its tag: it renders
    // from this view, where the code no longer stands above it, so its own read would find
    // only the form.
    $requiredMark = BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], $requiredMark), true, 'otp-input', 'requiredMark');

    // The length stands in the x-data object as a bare number, so it is read as one first: text
    // written there unquoted would run as an expression. One that holds no number takes the
    // configured length, and the field always has at least one cell and at most a hundred: a cell
    // per unit of a length without a ceiling runs the request out of memory.
    $length = max(1, \Pushery\WireKit\Support\NumericProp::capped(\Pushery\WireKit\Support\NumericProp::positive($length, \Pushery\WireKit\Support\NumericProp::positive(config('wirekit.components.otp-input.length', 6), 6), 'otp-input', 'length'), 100, 'otp-input', 'length'));

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // ── Alphabet: one prop, every constraint derived from it ──────────────
    //
    // Deriving all four constraints here is the point. A prop that only relaxed
    // the `pattern` while the keystroke filter kept rejecting letters would be
    // worse than no prop at all: the field would look configurable and still
    // discard the code.
    $alphabet = (string) $alphabet;
    // Guard the empty case rather than emitting a control that rejects every
    // keystroke — an empty character class is also invalid HTML `pattern`.
    if ($alphabet === '') {
        $alphabet = '0123456789';
    }
    $alphabetChars = array_values(array_unique(mb_str_split($alphabet)));
    $alphabetIsNumeric = ctype_digit($alphabet);

    // ── Grouping ──────────────────────────────────────────────────────────
    //
    // Validated against the sizes this length can actually carry, so a typo says what
    // the values are instead of rendering one box per group or one group of all of
    // them. `2` upward: a group of one is every box on its own, which is what the
    // ungrouped row already does at a narrow width.
    $group = $group === null || $group === '' ? null : \Pushery\WireKit\Support\NumericProp::text($group);

    if ($group !== null) {
        // `StrictnessGate::enforce()` directly, not through `WireKit::validateProp()`, and the
        // reason is the catalog rather than the behavior: the two do the same thing here (the
        // same gate decision, fallback and message). `PropValidationParser` reads
        // every `validateProp()` allow-list to publish a prop's values in `/api-map.json`, and it
        // can only read a literal list. This one depends on another prop: the sizes a code of
        // `length` can carry. A list built at render time comes back unresolved, which publishes
        // the prop as taking anything — and the machine-readable surface would then promise a
        // developer that any value goes. So this check goes through `StrictnessGate::enforce()`,
        // which publishes nothing.
        $group = (int) \Pushery\WireKit\Support\StrictnessGate::enforce(
            'otp-input',
            'group',
            (string) $group,
            array_map(strval(...), range(2, max(2, (int) $length))),
            fallback: (string) max(2, (int) $length),
        );
    }

    // ── Alignment ─────────────────────────────────────────────────────────
    //
    // On the row itself, not on the wrapper: the wrapper is where the attribute bag lands,
    // and that is precisely the element a call site could already reach and that did not
    // help. A flex line is justified per line, so a wrapped code centers both of its rows
    // rather than hanging the second one off the first's left edge.
    $justify = filled($justify) ? (string) $justify : 'start';

    // Fully qualified: this view's `WireKit` import lives in a later `@php` block, and a
    // later block does not reach this one.
    if (! in_array($justify, ['start', 'center', 'end', 'stretch'], true)) {
        \Pushery\WireKit\WireKit::validateProp('otp-input', 'justify', $justify, ['start', 'center', 'end', 'stretch']);
        $justify = 'start';
    }

    // `stretch`: the boxes share the control's width, so the row ends flush with a sentence and
    // a button above and below it. Each box keeps its square and grows from the touch target (or
    // its size, when that is larger) up to twice its size. Where every box has reached that cap,
    // the width they leave goes into the gaps between them, so the first and the last box still
    // stand at the control's edges: the row and each group space their boxes apart rather than
    // center them. Groups grow by their number of boxes, so every box has the same width, and a
    // row too narrow for the next group still breaks at the group boundary, each group then
    // flush on its own line. Each box also carries the width of its size, which the flex basis
    // of 0 overrides in the row: it is what the row reports to a container that takes its width
    // from its content (`w-fit`, a popover). Without it an input would report its default width
    // of about twenty characters, and such a container would grow to boxes of twice their size.
    $stretch = $justify === 'stretch';

    // The default emits nothing rather than the leading-edge utility: the flex default
    // already packs to the leading edge, and naming it would add a class that says what is
    // already true.
    $justifyClass = match ($justify) {
        'center' => 'justify-center',
        'stretch' => 'justify-between',
        'end' => 'justify-end',
        default => '',
    };

    // The boxes, split into the rows the markup renders. One chunk when ungrouped, so
    // the loop below has a single shape and the wrapper decides the rest.
    $digitGroups = $group === null
        ? [range(0, (int) $length - 1)]
        : array_chunk(range(0, (int) $length - 1), $group);

    // Case folding, but only when it cannot lose information: an alphabet with
    // letters of a single case (the ambiguity-free kind) accepts either case and
    // normalizes. Without this, a reader who types the code in lowercase gets the
    // silent-empty-box failure this prop exists to remove — just via a different
    // route. An alphabet mixing cases is meaningful, so it stays case-sensitive.
    $hasUpper = preg_match('/\p{Lu}/u', $alphabet) === 1;
    $hasLower = preg_match('/\p{Ll}/u', $alphabet) === 1;
    // `!==` rather than `xor`: the latter binds looser than `=`, so
    // `$x = $a xor $b` assigns $a and discards the comparison, which would be
    // wrong for a mixed-case alphabet only while the two common ones come out
    // right.
    $alphabetCaseFold = $hasUpper !== $hasLower;

    // The on-screen keyboard follows the fold. `characters` starts every key in capitals, which is
    // right only where the script folds a lowercase key up into the alphabet. An alphabet of both
    // cases compares a code as typed, so a keyboard in capitals turns each of its lowercase letters
    // into another character; one of lowercase letters folds down, and capitals there are a case
    // the field undoes. Both, and an alphabet of digits and symbols, turn capitalization off. Digits
    // alone write no hint, as the numeric keypad has no case.
    $alphabetCapitalize = match (true) {
        $alphabetIsNumeric => null,
        $alphabetCaseFold && $hasUpper => 'characters',
        default => 'off',
    };

    // The HTML `pattern` mirrors the alphabet as a character class. Characters
    // that carry meaning inside one are escaped; everything else is literal.
    //
    // The full digit set keeps its range spelling, `[0-9]`. When the alphabet
    // folds case, the pattern has to say so.
    //
    // `$alphabetCaseFold` reached Alpine and nothing else, so the browser's own
    // constraint validation still held a single-case class. With the script
    // running, folding happens on the way in and the value always matches. With
    // it not running — a Content-Security-Policy without `unsafe-eval`, an error
    // earlier on the page, scripting off — the reader types the code in the case
    // the label shows, the pattern rejects it, and the browser refuses to submit
    // with a message about a format nobody was told about. Lacking a `name` does
    // not exempt these boxes: that keeps them out of the submitted data, not out
    // of constraint validation.
    //
    // So the class carries both cases exactly when the component promises to
    // accept both. A mixed-case alphabet is meaningful and folds nothing, and its
    // pattern is unchanged.
    $alphabetPatternChars = $alphabetCaseFold
        ? array_values(array_unique(array_merge(
            $alphabetChars,
            array_map(static fn (string $c): string => mb_strtolower($c), $alphabetChars),
            array_map(static fn (string $c): string => mb_strtoupper($c), $alphabetChars),
        )))
        : $alphabetChars;

    // Browsers compile `pattern` with the `v` flag, under which `(`, `)`, `[`, `{`, `}`, `/` and
    // `|` are syntax inside a class as well, so the class escapes them beside `\`, `]`, `^` and
    // `-`. Each is a valid escape under the `u` flag too, which older browsers use.
    $alphabetPattern = count($alphabetChars) === 10 && $alphabetIsNumeric
        ? '[0-9]'
        : '['.str_replace(
            ['\\', ']', '^', '-', '(', ')', '[', '{', '}', '/', '|'],
            ['\\\\', '\\]', '\\^', '\\-', '\\(', '\\)', '\\[', '\\{', '\\}', '\\/', '\\|'],
            implode('', $alphabetPatternChars)
        ).']';
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'otp-input', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'otp-input');


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('otp-input', $attributes->getAttributes());

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'otp-'); // page-unique DOM id; see Support\DomId
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes) ?? $name;
    // Strip the caller's `id` from the bag: the deduped $id is rendered explicitly as
    // id="{{ $id }}", so leaving it in the bag would emit a second, conflicting id attribute.
    $attributes = $attributes->except('id');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // One box per size: width, height, the digit's text size and the corner. `md` is the
    // default.
    //
    // `xl` is one more step of the same ladder rather than a number of its own. The component
    // heights step by the same amount from `sm` to `lg`, so the rung above `lg` is `lg` plus that
    // step: 3.5rem at the defaults, and a theme that makes its controls denser or roomier moves it
    // with the other three. `--size-wk-xl` is not that rung: it is 6rem, the progress circle.
    $sizeClasses = match (WireKit::validateProp('otp-input', 'size', $size, ['sm', 'md', 'lg', 'xl'])) {
        'sm' => $stretch
            ? 'flex-1 basis-0 w-[var(--size-wk-sm)] aspect-square min-w-[max(var(--size-wk-touch-target),var(--size-wk-sm))] max-w-[calc(var(--size-wk-sm)*2)] text-[length:var(--text-wk-md)] rounded-[var(--radius-wk-sm)]'
            : 'w-[var(--size-wk-sm)] h-[var(--size-wk-sm)] text-[length:var(--text-wk-md)] rounded-[var(--radius-wk-sm)]',
        'md' => $stretch
            ? 'flex-1 basis-0 w-[var(--size-wk-md)] aspect-square min-w-[max(var(--size-wk-touch-target),var(--size-wk-md))] max-w-[calc(var(--size-wk-md)*2)] text-[length:var(--text-wk-lg)] rounded-[var(--radius-wk-md)]'
            : 'w-[var(--size-wk-md)] h-[var(--size-wk-md)] text-[length:var(--text-wk-lg)] rounded-[var(--radius-wk-md)]',
        'lg' => $stretch
            ? 'flex-1 basis-0 w-[var(--size-wk-lg)] aspect-square min-w-[max(var(--size-wk-touch-target),var(--size-wk-lg))] max-w-[calc(var(--size-wk-lg)*2)] text-[length:var(--text-wk-xl)] rounded-[var(--radius-wk-md)]'
            : 'w-[var(--size-wk-lg)] h-[var(--size-wk-lg)] text-[length:var(--text-wk-xl)] rounded-[var(--radius-wk-md)]',
        'xl' => $stretch
            ? 'flex-1 basis-0 w-[calc(var(--size-wk-lg)*2_-_var(--size-wk-md))] aspect-square min-w-[max(var(--size-wk-touch-target),calc(var(--size-wk-lg)*2_-_var(--size-wk-md)))] max-w-[calc((var(--size-wk-lg)*2_-_var(--size-wk-md))*2)] text-[length:var(--text-wk-2xl)] rounded-[var(--radius-wk-lg)]'
            : 'w-[calc(var(--size-wk-lg)*2_-_var(--size-wk-md))] h-[calc(var(--size-wk-lg)*2_-_var(--size-wk-md))] text-[length:var(--text-wk-2xl)] rounded-[var(--radius-wk-lg)]',
    };

    // Individual digit input classes
    $digitClasses = WireKit::resolveClasses('otp-input', 'digit', implode(' ', [
        $sizeClasses,
        'text-center tabular-nums',
        'font-[family-name:var(--font-wk-sans)]',
        'font-[number:var(--font-wk-heading-weight)]',
        'bg-[var(--color-wk-bg-input)]',
        'text-[color:var(--color-wk-text)]',
        'border-[length:var(--border-wk-width)]',
        'shadow-[var(--shadow-wk-sm)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
    ]), $scope);

    // A box marked `aria-invalid="true"` by the page, or by the binding of a required message,
    // draws the border of `error`.
    $stateClasses = $hasError
        ? 'border-[var(--color-wk-border-error)]'
        : 'border-[var(--color-wk-border-strong)] [&[aria-invalid=true]]:border-[var(--color-wk-border-error)]';

    $wrapperClasses = WireKit::resolveClasses('otp-input', 'wrapper', implode(' ', [
        'space-y-1.5',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    $ownDescribedBy = trim(($hint && !$hasError ? $id . '-hint' : '') . ' ' . ($hasError ? $id . '-error' : ''));
    // A caller's aria-describedby joins this list, because the control is what it describes
    // and an attribute is written once: the parser keeps the first copy of a duplicate. Own
    // ids first, then the caller's. The group takes the component's own ids only.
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
    // A required code that a submit found empty says so under the boxes (partials/required-message),
    // unless the server's own message already stands there. The group and the first box name it.
    $requiredMessageId = $required && ! $hasError ? $id.'-required' : null;
    $describedBy = trim($describedBy.' '.($requiredMessageId ?? ''));
    $ownDescribedBy = trim($ownDescribedBy.' '.($requiredMessageId ?? ''));

    // The Livewire property the hidden field is bound to. The boxes read it back, so they
    // show what the property holds when something other than the boxes sets it, the
    // server emptying it after a submit included. Null when nothing is bound.
    $boundModel = $attributes->whereStartsWith('wire:model')->first();

    // `failure: 'keep'` — the keep-on-refusal exit, and where it matters most. A
    // rollback would clear the boxes, and a one-time code cannot simply be
    // retyped: it may have expired while the request was in flight.
    //
    // `value` is handed over as an empty string rather than omitted, because this
    // layer is the outermost x-data on the component and an undeclared property
    // is in no scope at all — the binding would name nothing, init() would
    // disarm, and the component would look supported while doing nothing. It
    // seeds the baseline only, which `keep` never writes back.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'value' => '',
        'action' => $optimistic,
        'args' => (array) \Pushery\WireKit\Support\ListProp::renumbered($optimisticArgs),
        'failure' => 'keep',
        'debug' => (bool) config('app.debug'),
        // A second commit while one is in flight would resolve by whichever
        // answer arrives last — network timing, which is both wrong and
        // untestable.
        'mode' => 'reject',
        'messages' => [
            'pending' => __('wirekit::Saving'),
            // Names no value. It never should for any field, and here the value
            // is a credential.
            'kept' => __('wirekit::Could not save. Your entry is still here.'),
        ],
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
    ]);

    // A caller's `x-ref` belongs to the caller's component, and on the group of boxes, the
    // element that is the control to a reader and to a test, where `dusk` and `data-*` land
    // too. The group is a root of ours, which would take it, so the name moves to `x-wk-ref`,
    // which registers the group on the root above `data-wk-ref-scope`
    // (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `aria-labelledby` names the control and wins over the component's own name, as
    // their `aria-label` does; on the wrapper it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    // Inside a labeled field the field's label stands where this component's own would: it points
    // at the first box, which carries its words in its name, and it names the group by reference
    // (Support\FieldControl).
    $fieldLabelId = blank($label) && blank(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label')) && $callerLabelledBy === null && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel($id.'-digit-0')
        : null;
    $boxLabel = $label ?: ($fieldLabelId !== null ? $wkField->labelText() : null);
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');

    // Whatever a caller writes on the tag that has no place of its own lands on the wrapper:
    // `x-show`, a listener, `wire:keydown`, `style`, `title`. The wrapper took `class` alone and
    // everything else was dropped, a listener for the completion among it; the event bubbles from
    // the group to the wrapper, where such a listener now hears it. What belongs elsewhere stays
    // out: the binding and the name on the hidden field, the test hooks and the name of the group,
    // the description on the boxes.
    //
    // In optimistic mode the wrapper listens for the completion itself, and a second attribute of
    // the same name on one element would be dropped by the parser. A caller's listener of exactly
    // that name moves to the group then, which is the element the event is dispatched on; one with
    // a modifier is another attribute and stays on the wrapper.
    $groupListeners = $optimisticConfig
        ? $attributes->only(['x-on:wirekit:otp-complete', '@wirekit:otp-complete'])
        : new \Illuminate\View\ComponentAttributeBag([]);
    // A caller's `autocomplete` belongs to the boxes the browser fills, where it replaces the default
    // `one-time-code`; on the group it would be an attribute a `div` does not take.
    $otpAutocomplete = \Pushery\WireKit\Support\AttributeText::get($attributes, 'autocomplete');
    $otpAutocomplete = is_string($otpAutocomplete) && trim($otpAutocomplete) !== '' ? trim($otpAutocomplete) : 'one-time-code';
    // A caller's `x-model` would land on this wrapper, around the boxes and the hidden field, and
    // Alpine would hand it the value of whichever of them sent `input` last: one character of the
    // code. It is removed with the warning `UnboundModel` gives, and the code binds with `wire:model`.
    \Pushery\WireKit\Support\UnboundModel::drop('otp-input', $attributes);
    // `enterkeyhint` belongs to the boxes as well: the on-screen keyboard reads it on the field it
    // types into (Support\FieldAttributes). What else the keyboard reads there follows the alphabet.
    // So does `tabindex`: the boxes are the tab stops, and on the wrapper it took none of them out.
    [$boxAttributes, $attributes] = \Pushery\WireKit\Support\FieldAttributes::split($attributes, ['enterkeyhint', 'tabindex', 'aria-invalid', 'aria-errormessage']);
    // `aria-invalid` and `aria-errormessage` from the page go to every box as well, as the component's
    // own `aria-invalid` does: a box is what a reader lands on, and on the wrapper they mark nothing.
    // While the code has an error of its own the boxes write `aria-invalid` themselves, and the
    // binding of a required message keeps the page's mark as its answer where it has no message to
    // give.
    if ($hasError) {
        $boxAttributes = $boxAttributes->except('aria-invalid');
    }

    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($boxAttributes, 'aria-invalid');
    $pageInvalid = $pageInvalid === true ? 'true' : (is_string($pageInvalid) && $pageInvalid !== '' ? $pageInvalid : null);
    $wrapperAttributes = $attributes
        ->except(['name', 'dusk', 'aria-label', 'aria-labelledby', 'aria-describedby', 'autocomplete', ...array_keys($groupListeners->getAttributes())])
        ->whereDoesntStartWith(['wire:model', 'data-']);
@endphp

<div {{ $outerAttributes }} data-wk-sr-host {{ $wrapperAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses])) }}
    {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
         listener written on the tag hears one field (utils/focus-unit.js). --}}
    x-wk-focus-unit
    @if($callerRef !== '') data-wk-ref-scope @endif
    @if($optimisticConfig)
        x-data="wirekitOptimistic({{ $optimisticConfig }})"
        {{-- The boundary: the code is whole. The field syncs on every character,
             so anything hung on that would fire once per box. --}}
        x-on:wirekit:otp-complete="run($event.detail.value)"
    @endif
>
    @if($label)
        {{-- `-digit-0`, not `-0`. See the digit id below for why the segment is
             there; this must move with it or every otp-input loses its label. --}}
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id . '-digit-0'" :required="$required" :required-mark="$requiredMark">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif

    {{-- Hidden input holds the combined OTP value for form submission / wire:model.
         Native `disabled`, so a disabled code is omitted from the submitted form the
         way every other disabled control is — the value the reader could not enter
         must not be posted on their behalf. It waits for the script as well: only the
         script joins the boxes into it, so until Alpine starts it stays out of the form
         and the boxes are sent instead. The field stands beside the boxes' root rather
         than in it, so its own `x-data` is what lets Alpine evaluate the binding on a
         page that is no Livewire component. --}}
    <input type="hidden" id="{{ $id }}" data-wk-otp-field @if($name !== '') name="{{ $name }}" @endif disabled x-data x-bind:disabled="{{ $disabled ? 'true' : 'false' }}" {{ $attributes->whereStartsWith('wire:model') }} @if($formOwner) form="{{ $formOwner }}" @endif />

    {{-- The `wirekitOtpInput` factory, registered by the WireKit bundle.
         Handles auto-advance on digit input, backspace to previous,
         arrow key navigation, and paste distribution across fields. --}}
    <div
        x-data="wirekitOtpInput({ length: {{ $length }}, name: {{ \Pushery\WireKit\Support\AlpinePayload::from($name) }}, alphabet: {{ \Pushery\WireKit\Support\AlpinePayload::from($alphabetChars) }}, caseFold: {{ \Pushery\WireKit\Support\AlpinePayload::from($alphabetCaseFold) }}, readonly: {{ $readonly ? 'true' : 'false' }}, model: {{ \Pushery\WireKit\Support\AlpinePayload::from($boundModel) }} })"
        {{-- flex-wrap because every digit box carries a hard width (`--size-wk-md`, 40px at the
             default size) and is an <input>, whose automatic minimum size resolves to that
             definite width —
             the row cannot shrink, so without wrapping it overflows its parent. An
             eight-digit code needs 8x40 + 7x8 = 376px, and the sign-in card an OTP
             field normally sits in offers about 320px of content width, so it runs
             past the edge. Wrapping is the only adjustment that keeps the boxes at
             their designed size; shrinking them would make the digits unreadable. --}}
        {{-- The gap between groups is wider than the gap between boxes, and that is the
             visible separator — without a glyph, which a screen reader would either read
             out or need hiding from. Ungrouped, the row keeps the boxes' own gap. --}}
        {{-- `trim()` so a field that asks for no alignment carries no trailing space in
             its class list. --}}
        class="{{ trim('flex flex-wrap '.($group === null ? 'gap-[var(--gap-wk-sm)]' : 'gap-[var(--gap-wk-lg)]').' '.$justifyClass) }}"
        role="group"
        {{-- Test hooks written at the call site land here, on the element that is the
             control to a reader and to a test. Only `dusk` and `data-*`: before this line
             everything but `class`, `wire:model` and `aria-label` was dropped, so a suite
             that finds its fields by `dusk` could not find this one at all. --}}
        {{ $attributes->only(['dusk']) }} {{ $attributes->whereStartsWith('data-') }} {{ $groupListeners }}
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
        @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @else aria-label="{{ \Pushery\WireKit\Support\BlankName::first($label, \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), __('wirekit::One-time code')) }}" @endif
        {{-- On the group as well as on every box: a reader who lands on the group
             before reaching a digit has to hear that the code is not enterable. --}}
        @if($disabled) aria-disabled="true" @endif
        {{-- The hint or the error on the group as well as on the first box, as the range
             slider's group carries them: a reader who enters at another box, by Shift+Tab or a
             click, hears them on the way in, and the automatic advance from box to box does
             not read them out again at every digit. A caller's own reference describes the
             control, so it stays on the box. --}}
        @if($ownDescribedBy !== '') aria-describedby="{{ $ownDescribedBy }}" @endif
    >
        @foreach($digitGroups as $digitGroup)
        {{-- `contents` when ungrouped, so the boxes stay flex items of the row above. A
             wrapper that took part in the layout would make an eight-digit code stop
             wrapping and run past the card.

             Grouped, it is a row that does not wrap: the groups wrap against each other
             in the row above, so a break can only happen at a group boundary. Eight
             digits with `group="4"` are one row where it fits and 4+4 where it does not. --}}
        <div class="{{ $group === null ? 'contents' : ($stretch ? 'flex gap-[var(--gap-wk-sm)] justify-between' : 'flex gap-[var(--gap-wk-sm)]') }}"@if($group !== null && $stretch) style="flex: {{ count($digitGroup) }} 1 0%"@endif>
        @foreach($digitGroup as $i)
            <input
                {{-- Key presses of an input method composing text stop here, before the keys below (utils/ime.js). --}}
                x-wk-ime
                type="{{ $masked ? 'password' : 'text' }}"
                {{-- A numeric keypad is right only for a numeric alphabet; offering
                     one for a code containing letters hides the keys the reader
                     needs. The autocapitalize/spellcheck pair is for the letter
                     case: the keyboard starts in the case the alphabet folds to
                     ($alphabetCapitalize), and browsers do not underline the
                     "misspelled" code. --}}
                inputmode="{{ $alphabetIsNumeric ? 'numeric' : 'text' }}"
                {{-- One character per box, except the first, which takes up to the whole code:
                     without a script nothing spreads a code an autofill puts there, and a
                     one-character pattern would stop the form from being sent. The script keeps
                     one character in it, so the wider pattern changes nothing while it runs. --}}
                pattern="{{ $i === 0 && $length > 1 ? $alphabetPattern.'{1,'.$length.'}' : $alphabetPattern }}"
                {{ $boxAttributes }}
                @unless($alphabetIsNumeric)
                    autocapitalize="{{ $alphabetCapitalize }}"
                    spellcheck="false"
                @endunless
                {{-- No `maxlength`: WebKit cuts a code inserted at once (the autofill of a
                     message, a password manager) to its first character before any handler
                     sees it. `onInput` keeps one key per box and spreads a whole code. --}}
                autocomplete="{{ $otpAutocomplete }}"
                {{-- `-digit-N`, and the segment is load-bearing. `DomId::unique`
                     dedupes a repeated name by appending `-2`, `-3`, … — so with a
                     bare `-N` the digit index and the dedupe counter shared one
                     namespace, and `code-2` meant both "digit 2 of the first
                     control" and "the second control called code". One otp-input
                     plus any second same-name control emitted that id twice, at
                     the default length, which is precisely the state `dedupe_ids`
                     exists to remove. A dedupe suffix is always numeric, so a word
                     segment cannot collide with one. --}}
                id="{{ $id }}-digit-{{ $i }}"
                {{-- Placeholders rather than concatenation: a language that orders
                     the words differently cannot be served by a fixed word order.
                     The first box is the one the visible label points at (`for`
                     above), and an `aria-label` outvotes a `<label>`, so that box
                     carries the label's words in its own name: a reader who says
                     what is on screen, "Verification code", reaches the field
                     (WCAG 2.5.3). The other boxes are named by their place alone,
                     under the group's name. --}}
                aria-label="{{ $i === 0 && $boxLabel
                    ? __('wirekit:::label, digit :position of :total', ['label' => \Pushery\WireKit\Support\SlotContent::textOf($boxLabel), 'position' => $i + 1, 'total' => $length])
                    : __('wirekit::Digit :position of :total', ['position' => $i + 1, 'total' => $length]) }}"
                {{-- On every box, as `aria-invalid` is: ARIA does not allow `aria-required`
                     on the group, and a box is what a reader lands on. --}}
                @if($required || $fieldRequired) aria-required="true" @endif
                @if($hasError)
                    aria-invalid="true"
                @elseif($requiredMessageId)
                    x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
                @endif
                {{-- Digit 0 only. `autofocus` is honored on the first element in
                     the document carrying it and silently ignored on the rest, so
                     emitting it per box would look like six requests and behave
                     like one — and the one it behaved like would be right only by
                     accident of source order. The plain HTML attribute rather
                     than a scripted focus: it works before Alpine boots and under
                     a Content-Security-Policy that stops it booting at all. --}}
                @if($i === 0 && $autofocus) autofocus @endif
                @if($i === 0 && $describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                {{-- Every box reports the pending state: the code is one value,
                     and which box happens to be focused when the answer arrives
                     is not something the reader chose. --}}
                @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                {{-- The native attribute alone, and the four handlers below stay
                     unguarded on purpose: a disabled <input> dispatches no focus,
                     input, keydown or paste event at all, so an `@unless($disabled)`
                     around them would be a branch no run can enter. It is on every
                     box rather than the group because `disabled` does not inherit —
                     the group carries `aria-disabled` for the same state instead.
                     (range-slider does guard its handlers: its thumbs are
                     `div[role="slider"]`, which the attribute cannot switch off.) --}}
                @disabled($disabled)
                @if($readonly) readonly @endif
                {{-- Without a script the boxes are what the form sends, one entry of `name[]` each
                     in the order they stand, because joining them into the code takes the script;
                     `implode('', (array) $request->input(…))` reads either shape. Alpine takes the
                     names away when it starts, so with a script the form sends the code under
                     `name` alone, from the hidden field above. --}}
                @if($name !== '') name="{{ $name }}[]" @endif
                x-bind:name="null"
                @if($formOwner) form="{{ $formOwner }}" @endif
                class="wk-field {{ $digitClasses }} {{ $stateClasses }}"
                x-ref="digit{{ $i }}"
                {{-- Selects the cell on focus, so a filled cell overwrites like an empty
                     one, and the replacement shows before it happens. The mouseup
                     handler keeps that selection when a click caused the focus, which
                     WebKit would otherwise collapse to a caret once the click finishes. --}}
                @focus="onFocus($event)"
                @mouseup="onMouseUp($event)"
                @input="onInput($event, {{ (int) $i }})"
                @compositionend="onCompositionEnd($event, {{ (int) $i }})"
                @keydown="onKeydown($event, {{ (int) $i }})"
                @paste="onPaste($event)"
            />
        @endforeach
        </div>
        @endforeach
        {{-- Inside the group, where the factory's state is: the hidden field the code is sent through
             sits before it, and the browser validates no hidden field, so a required code stops an
             empty submit through a stand-in of its own. Its message takes a line of its own. --}}
        @if($required)
            @include('wirekit::components.partials.required-check', ['requiredFormOwner' => $formOwner, 'requiredDisabled' => $disabled || $readonly])
        @endif
        @wirekitLast($requiredMessageId)
            @include('wirekit::components.partials.required-message', ['requiredMessageId' => $requiredMessageId, 'requiredMessageClass' => 'basis-full'])
        @endwirekitLast
    </div>

    @php
        $errorShown = $hasError && $errorMessage;
    @endphp
    @if($errorAwaited || $errorShown)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. It comes before the hint, and empty it takes no room
             (see input). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $errorShown ? $errorMessage : '' }}</p>
    @endif
    @if(! $errorShown && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif

    {{-- The live region of an optimistic field (partials/optimistic-announcer). It stands last, so
         it is included rather than written in a block, and Livewire writes no morph markers around it. --}}
    @includeWhen($optimisticConfig, 'wirekit::components.partials.optimistic-announcer')
</div>
