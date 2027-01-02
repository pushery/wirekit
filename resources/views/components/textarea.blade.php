{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the text is sent when you leave the field,
     shown as saving while it goes.

     **It uses the `keep` failure exit**: a refusal does not put the old text back.
     For a free-text field the previous value is the server's and the new one is
     your work, so an undo would delete what you just wrote because a save
     failed. Instead the text stays, the state becomes `rejected`, and the
     announcement says both — that it did not save and that the text is still
     there, which is the question a user actually has.

     This component is where that exit came from: it was enabled, then taken
     back once the rollback was looked at, and it is enabled again now that the
     exit it needed exists. --}}
@props([
    // The Livewire method this component should call, when it should show the
    // new value before the server has agreed to it. A refusal keeps your text —
    // see the note above. Null leaves the component exactly as it has always
    // rendered.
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
    'hideLabel' => false, // render the label sr-only (kept for assistive tech) — for compact toolbar / header fields
    'hint' => null,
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
    // Success / valid state — string shows a green confirmation below, `true`
    // shows just the green border. `error` always wins when both are set.
    'success' => null,
    'size' => config('wirekit.components.textarea.size', 'md'),
    // Number of rows, or 'auto' to grow with content via CSS field-sizing: content
    // — a property above the browser baseline, which this line called safe to
    // assume for thirteen releases. Auto mode falls back to a 2-row minimum where
    // the property is unsupported; the degradation is spelled out at $autosize.
    'rows' => config('wirekit.components.textarea.rows', 3),
    'resize' => true,
    // A count of the characters under the field, counted in the browser as they are typed, with no
    // request to the server: `true` shows the number, "12 / 60" when the field has a maxlength; a
    // string is the sentence that shows it, with :count, :max and :remaining.
    'counter' => false,
    // The field's text when the slot is empty, as `value` fills an input: a form without Livewire
    // fills it from `old()` after a failed request. A slot wins, being the text written in the tag.
    'value' => null,
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $hideLabel = BooleanProp::from($hideLabel, false, 'textarea', 'hideLabel');
    $reserveMessage = BooleanProp::from($reserveMessage, false, 'textarea', 'reserveMessage');
    $resize = BooleanProp::from($resize, true, 'textarea', 'resize');
    // `counter`: a string that is a sentence is the format; one that only says yes or no, in any
    // spelling BooleanProp reads (`off` and `no` as well), is that.
    $counterFormat = is_string($counter) && trim($counter) !== '' && BooleanProp::orNull($counter) === null ? $counter : null;
    $counter = $counterFormat !== null || BooleanProp::from($counter, false, 'textarea', 'counter');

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
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'textarea', 'announceError');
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


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('textarea', $attributes->getAttributes());

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // The id from the attribute or the name; with neither, DomId counts one per request.
    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'textarea-'); // page-unique DOM id; see Support\DomId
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

    // Success / valid state — only when there is no error (error wins).
    // Tri-state (null | true | string message): `!== false` alone let the unbound
    // string 'false' (truthy) paint the success state — isFalse recognizes the
    // stringly-false spellings without collapsing a real success message.
    $hasSuccess = ! $hasError && $success !== null && ! BooleanProp::isFalse($success);
    // A message as text or as markup, as `hint` takes it; `true` alone is the state without one.
    $successMessage = is_string($success) || $success instanceof \Illuminate\Contracts\Support\Htmlable ? $success : null;
    // One description list for the control: the component's own id first, then a caller's
    // aria-describedby. Written as separate attributes, the parser kept only the first copy,
    // so a caller's description was dropped or pushed the component's own out.
    $describedBy = trim(
        ($hasError ? $id.'-error' : ($hasSuccess && $successMessage ? $id.'-success' : ($hint ? $id.'-hint' : '')))
        .' '.((string) $attributes->get('aria-describedby', ''))
    );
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

    // Auto-size: `rows="auto"` grows the textarea with its content via CSS
    // `field-sizing: content`, which is above the WireKit browser baseline —
    // Chrome 123 and Safari 26.2, against a floor of 111 and 16.4.
    //
    // The field is complete without it: the numeric `rows` is the minimum height,
    // the control scrolls and stays resizable, and we never emit `rows="auto"`
    // (invalid HTML) — auto falls back to a 2-row minimum. What a reader on a
    // baseline browser does not get is the growing, which is the thing the prop is
    // named after. The declaration sits behind the `@supports (field-sizing: content)`
    // rule in dist/wirekit.css that the `wk-autosize` class below opts into — so it is
    // feature-detected, where it lives. This template ships no arbitrary variant for
    // it.
    $autosize = $rows === 'auto' || $rows === true;
    $minRows = $autosize ? 2 : \Pushery\WireKit\Support\NumericProp::int($rows, 0, 'textarea', 'rows');

    // Base classes: all values reference design tokens — no hardcoded colors or sizes
    //
    // :user-invalid styling mirrors the input component — see input.blade.php
    // for the rationale. Textarea inherits HTML5 constraints via required,
    // minlength, and maxlength, so the same visual feedback applies.
    $textareaClasses = WireKit::resolveClasses('textarea', 'base', implode(' ', [
        'block w-full',
        'font-[family-name:var(--font-wk-sans)]',
        'tracking-[var(--font-wk-letter-spacing)]',
        'bg-[var(--color-wk-bg-input)]',
        // Read-only takes the muted surface, the same answer `input` gives: a field that accepts
        // no typing must not look like one that does, and unlike disabled it stays legible,
        // selectable and part of the submitted form.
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
        // `aria-invalid="true"` from outside draws the colors of `error`, as on the input.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
    ]), $scope);

    // Border and focus-ring color switch between error, success, and normal state — all via
    // tokens. Each state names its own ring color: a second one in the base list would be
    // decided by the stylesheet's order, which put the resting ring over the error one.
    $stateClasses = match (true) {
        (bool) $hasError => 'border-[var(--color-wk-border-error)] focus-visible:ring-[var(--color-wk-danger-text)]',
        $hasSuccess => 'border-[var(--color-wk-border-success)] focus-visible:ring-[var(--color-wk-success-text)]',
        // Hover belongs to the resting state only, so an error or a success border keeps its
        // color under the pointer.
        default => 'border-[var(--color-wk-border-strong)] hover:border-[var(--color-wk-border-strong-hover)] focus-visible:ring-[var(--color-wk-ring)]',
    };

    // Size classes: padding (horizontal + vertical), font size, radius — all from sizing tokens
    // Textarea uses padding-y instead of fixed height (unlike input/select)
    $sizeClasses = match ($size) {
        'sm' => implode(' ', [
            'px-[var(--padding-wk-x-sm)]',
            'py-[var(--padding-wk-y-sm)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-sm)]',
        ]),
        'md' => implode(' ', [
            'px-[var(--padding-wk-x-md)]',
            'py-[var(--padding-wk-y-md)]',
            'text-[length:var(--text-wk-md)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        'lg' => implode(' ', [
            'px-[var(--padding-wk-x-lg)]',
            'py-[var(--padding-wk-y-lg)]',
            'text-[length:var(--text-wk-lg)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        default => WireKit::validateProp('textarea', 'size', $size, ['sm', 'md', 'lg']),
    };
@endphp

@php
    // The field's text as markup: the slot, else `value`, escaped once as `{{ }}` escapes it in a
    // slot, so both reach the field, the counter and the optimistic baseline the same way. An
    // Htmlable value is markup already. The slot is read without its HTML comments: inside a
    // <textarea> a comment is text, so Livewire's morph markers around a caller's @if would be the
    // field's value and the optimistic baseline.
    $fieldText = \Pushery\WireKit\Support\SlotContent::text($slot);
    // A list, as `old()` gives one after a request that sent `name[]`, is reported and read as no
    // value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'textarea');
    if ($fieldText === '' && (is_string($value) || is_int($value) || is_float($value) || $value instanceof \Stringable)) {
        $fieldText = $value instanceof \Illuminate\Contracts\Support\Htmlable ? $value->toHtml() : e((string) $value);
    }
    // The parser drops one line break right after `<textarea>`, so a text that starts with one
    // keeps it behind a second.
    $fieldContent = new \Illuminate\Support\HtmlString((str_starts_with($fieldText, "\n") || str_starts_with($fieldText, "\r\n") ? "\n" : '').$fieldText);
    // The value the field holds, which the counter counts and the optimistic baseline starts from:
    // the parser resolves the entities in a <textarea> and keeps a tag as text, so this does too.
    $fieldValue = html_entity_decode($fieldText, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // `failure: 'keep'` is the whole reason this component can be here. Every
    // other setting matches the discrete controls; that one is what makes an
    // undo stop being hostile.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'value' => $fieldValue,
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
            // Not the `reverted` string, because nothing was reverted. The
            // reassurance is the point: the first thing a person needs to know
            // is whether their text survived.
            'kept' => __('wirekit::Could not save. Your text is still here.'),
        ],
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
    ]);
    // With the optimistic layer a caller's `x-ref` would meet the field's own `x-ref="control"` in
    // one tag, where the first is kept, and inside the layer's root besides. It moves to `x-wk-ref`,
    // which registers the field above the boundary the outer element marks
    // (resources/js/utils/caller-ref.js).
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

    // A caller's `min-w-*` holds on a touch screen too, where the stylesheet's floor of 44px would
    // replace it: the mark hands the minimum width back to the classes (dist/wirekit.css).
    $ownMinWidth = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'min-width', ['all']);
@endphp

<div {{ $outerAttributes }} @if($callerRef !== '' || $modelScope) data-wk-ref-scope @endif @if($inAlignedRow) data-wk-field @endif class="relative space-y-1.5 min-w-0" @if($optimisticConfig) x-data="wirekitOptimistic({{ $optimisticConfig }})" @endif>
    @if($label)
        {{-- The asterisk flag is read from the bag rather than declared as a prop, deliberately:
             declaring it would pull `required` out of the bag, and the bag is what carries the
             attribute to the native control below. A bare `required` lands in the bag as
             `true`, so this reads it without consuming it. A visually hidden label draws no
             asterisk: the mark is for the eye, and the field's `required` says it to a screen
             reader. --}}
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id" :required="(bool) $attributes->get('required', false) && ! $hideLabel" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track, held so that the control stays on the middle one: a label
             hidden from the eye is out of the flow and holds no track. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    <textarea
        id="{{ $id }}"
        @if($name !== '') name="{{ $name }}" @endif
        rows="{{ $minRows }}"
        @if($hasError) aria-invalid="true" @endif
        @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @if($fieldRequired) aria-required="true" @endif
        @if($optimisticConfig)
            x-ref="control"
            @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
            x-bind:aria-busy="isPending"
            {{-- `change`, not `input`: the field fires input on every keystroke,
                 and the commit boundary for typing is leaving the field — the
                 event that ends the input, never a timer. --}}
            x-on:change="commitFromControl()"
        @endif
        @if($errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif
        @if($ownMinWidth) data-wk-own-min-width @endif
        {{-- wk-field: 16px iOS-zoom floor on phones (dist/wirekit.css) --}}
        {{ $attributes->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-field', $textareaClasses, $stateClasses, $sizeClasses, $resize ? 'resize-y' : 'resize-none', 'wk-autosize' => $autosize])) }}
    >{{ $fieldContent }}</textarea>

    {{-- Error / success / hint text use design tokens for automatic dark mode (error wins, then success, then hint) --}}
    {{-- See the `reserve-message` prop: an appearing message grows this element
         and pushes every sibling in a horizontal row. It is `select-none` for the same
         reason it is `aria-hidden` — it holds space, not text, and a drag-select across the
         form should not carry its no-break space into the clipboard. --}}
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
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. It comes first among the messages, and empty it takes
             no room and no track (see input). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $errorShown ? $errorMessage : '' }}</p>
    @endif
    @if($inAlignedRow && ! $counter && ! ($reserveMessage || $errorShown || ($hasSuccess && $successMessage) || $hint))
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
                'counterValue' => $fieldValue,
                'counterMax' => $attributes->get('maxlength'),
            ])
        </div>
    @endif

    {{-- The live region of an optimistic field (partials/optimistic-announcer). It comes after the
         error paragraph, which is the one the layer yields to when both would speak, and it stands
         last, so it is included rather than written in a block, and Livewire writes no morph markers
         around it. --}}
    @includeWhen($optimisticConfig, 'wirekit::components.partials.optimistic-announcer')
</div>
