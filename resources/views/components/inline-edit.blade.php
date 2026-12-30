{{-- optimistic-ui: candidate
     It already has a save seam with its own error and morph handling — the closest thing in the catalog to an optimistic component, and the one whose enablement needs the most care not to duplicate what it does. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade would fold
    // it into the bag and it would land on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk.
    'required' => false,
    'name' => null,
    'label' => null,
    'value' => '',
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    // Names the record as well as the field. "Edit: Title" is useless in a list
    // of twenty rows — a screen reader then reads twenty identical entries and
    // the user cannot tell which one they are on.
    'context' => null,
    // What the reader sees. There is deliberately no `none`: plain text is not
    // focusable, so a value with no button is unreachable by keyboard entirely
    // (WCAG 2.1.1). `focus-only` gives the quiet look without that defect.
    'trigger' => 'always',
    // Whether clicking the value opens the editor. Separate axis from `trigger`
    // — one is what you see, the other is what acts.
    'openOnValueClick' => true,
    'exclusive' => true,
    // Which control the editor renders.
    'control' => 'text',
    // Options for control="select" — key => label.
    'options' => [],
    // What read mode shows when the stored value is not the readable one: a
    // select stores a key, an amount stores 1299, a date stores an ISO string.
    // Defaults to the value, and resolves itself for a select.
    'displayValue' => null,
    // Read-mode text when there is no value. Deliberately not called
    // `placeholder`: on input, textarea and select that name already means the
    // HTML attribute, and a second `placeholder` meaning something else would
    // damage the prop vocabulary rather than extend it.
    'emptyText' => null,
    // `explicit` — only the confirm control commits. `blur` additionally commits
    // when the control loses focus. Forced to explicit for a select, see below.
    'commitOn' => 'explicit',
    'actions' => true,
    // sm / md / lg only: `md-compact` exists on input and select but not on
    // textarea or number-input, so offering it here would throw for two of the four.
    'size' => 'md',
    // Cross-axis behavior. `auto` measures the content, so the width does jump
    // when the editor opens and that is the honest choice for a short value in
    // running text. `full` takes the container width, and then read and edit
    // boxes are the same width — which is the half of layout stability that can
    // actually be promised.
    'width' => 'full',
    'loading' => false,
    // Takes the field out of use: the value stays readable, dimmed, and neither the pencil nor
    // the value opens the editor; the pencil is disabled and the control inside is disabled,
    // so a surrounding form submits nothing of it. Declared rather than left to the attribute
    // bag, where it lands on the wrapper div and nothing reads it.
    'disabled' => false,
    // Read-only: the value stays readable and is not dimmed, and nothing opens the editor. There
    // is no pencil, since editing is no action here.
    // Undeclared, the attribute landed on the wrapper div, where it stops nothing.
    'readonly' => false,
    // Note: `loadingTarget`, not `target` — the same distinction the button
    // draws, so a page using both does not have to remember two spellings.
    'loadingTarget' => null,
    'announceError' => null,
    // Textarea height, forwarded to the textarea's own `rows`. `auto` is its
    // content-sizing mode: the editor opens as tall as the text it replaces and grows
    // while typing. A row count pins a fixed height instead, so a four-line value opens
    // into a three-row box the reader has to scroll to see their own text in. Ignored for
    // every control except `textarea`.
    'rows' => 'auto',
    // How long to wait for the developer's `wirekit:inline-edit-saved` /
    // `-failed` answer before giving up, in milliseconds. 0 disables the bound
    // and lets the editor stay busy indefinitely — only sensible when the
    // answer is genuinely guaranteed.
    'saveTimeout' => 10000,
    // What the reader is told when that bound is reached. Without it the live
    // region would fall back to the empty string and abandon the save in silence.
    // A field that announced itself busy and then says nothing at all is the worst of the
    // three possible outcomes — a screen-reader user is left with no way to know
    // whether the edit was kept, and sighted readers only see a spinner stop.
    'unknownMessage' => null,
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null, 'requiredMark' => true])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\DomId;
    use Pushery\WireKit\WireKit;

    // A list where the control takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and read as no value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'inline-edit');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('inline-edit', $attributes->getAttributes());

    // An unknown value of one of these props is reported (Support\StrictnessGate) and renders as
    // the default; a bound `null` or empty string is the default without a word.
    $trigger = \Pushery\WireKit\WireKit::validateProp('inline-edit', 'trigger', \Pushery\WireKit\Support\NumericProp::text($trigger ?: 'always'), ['always', 'hover', 'focus-only']);
    $control = \Pushery\WireKit\WireKit::validateProp('inline-edit', 'control', \Pushery\WireKit\Support\NumericProp::text($control ?: 'text'), ['text', 'textarea', 'number', 'select']);
    $commitOn = \Pushery\WireKit\WireKit::validateProp('inline-edit', 'commitOn', \Pushery\WireKit\Support\NumericProp::text($commitOn ?: 'explicit'), ['explicit', 'blur']);
    $size = \Pushery\WireKit\WireKit::validateProp('inline-edit', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);
    $width = \Pushery\WireKit\WireKit::validateProp('inline-edit', 'width', \Pushery\WireKit\Support\NumericProp::text($width ?: 'full'), ['full', 'auto']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@wirekit:inline-edit-saved.window', '@wirekit:inline-edit-failed.window']);

    $openOnValueClick = BooleanProp::from($openOnValueClick, true, 'inline-edit', 'openOnValueClick');
    $exclusive = BooleanProp::from($exclusive, true, 'inline-edit', 'exclusive');
    $actions = BooleanProp::from($actions, true, 'inline-edit', 'actions');
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'inline-edit', 'announceError');
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);
    $loading = BooleanProp::from($loading, false, 'inline-edit', 'loading');
    $disabled = BooleanProp::from($disabled, false, 'inline-edit', 'disabled');
    $readonly = BooleanProp::from($readonly, false, 'inline-edit', 'readonly');
    $required = BooleanProp::from($required, false, 'inline-edit', 'required');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // A validation failure returns as re-rendered HTML with a filled bag, not as
    // a transport error — so the bag is where the message actually is. Read the
    // same way the form controls read it, under this field's name.
    //
    // Both reads are guarded on the name, exactly as field.blade.php does.
    // `MessageBag::has(null)` falls through to `any()` and `first(null)` returns
    // the bag's first message — so without the guard an inline-edit with no `name`
    // would not merely turn red when an unrelated field failed, it would display
    // that other field's message as its own.
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf($name, $attributes);
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errorName ? ($errors ?? null) : null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `aria-invalid="true"` from the page marks the editor's field as an error of the edit's own
    // does, without a message: the field is what a screen reader reaches, and on the wrapper the
    // attribute marks nothing.
    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-invalid');
    $pageMarked = ! $hasError && ($pageInvalid === true || (is_string($pageInvalid) && strtolower(trim($pageInvalid)) === 'true'));
    $attributes = $attributes->except('aria-invalid');
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // The paragraph and the idref pointing at it move together. `$hasError` can
    // be true with nothing to say (`error=""` plus a bag hit), and a described-by
    // resolving to an empty element announces the control as invalid without
    // saying why — a WCAG 3.3.1 failure the markup looks fine in.
    $showsError = $hasError && $errorMessage;

    // A caller-supplied `aria-label` names the control, and `{{ $attributes }}` lands on
    // the roleless root wrapper — so `<x-wirekit::inline-edit aria-label="Notes" />` would
    // otherwise render a name on a div while the <input> kept none at all (WCAG 4.1.2). It is
    // not folded into `label`: that renders a visible label, and a caller reaching for
    // `aria-label` is asking for the opposite.
    $callerAriaLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    // A caller's `aria-labelledby` goes to the control the same way; on the wrapper it would
    // name nothing, and leave the control without a name.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    $attributes = $attributes->except(['aria-label', 'aria-labelledby']);
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set', 'requiredMark', 'required-mark']);
    // Whether the asterisk is drawn: the field's own `requiredMark`, else the form's around it.
    $requiredMark = \Pushery\WireKit\Support\BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], true), true);
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // What acts only on the field the reader types into goes to the built-in control: on the
    // wrapper the on-screen keyboard reads none of it, `maxlength` limits nothing and a
    // `placeholder` shows nowhere (Support\FieldAttributes); `min`, `max` and `step` bound and step
    // the number control. A control in the `editor` slot takes them from its own tag, and a select
    // takes none of them.
    [$fieldAttributes, $attributes] = \Pushery\WireKit\Support\FieldAttributes::split($attributes, [...\Pushery\WireKit\Support\FieldAttributes::KEYBOARD, 'maxlength', 'autocomplete', 'placeholder', 'list', 'min', 'max', 'step', 'aria-errormessage']);
    // `autofocus` goes to the edit button, the element the keyboard reaches while the value is shown.
    $fieldAutofocus = \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);
    $attributes = $attributes->except('autofocus');

    // Read mode carries the same padding, text size and border width as the
    // control it will be replaced by, with the border transparent at rest. The
    // box is therefore already reserved: opening the editor recolors a border
    // rather than adding two pixels, and the focus ring lands on a box that was
    // always that size.
    //
    // The measurements come from the same token ladder the controls use, so the
    // two cannot drift apart the way a hand-matched copy would.
    $mirrorMetrics = match ($size) {
        'sm' => 'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-sm)] min-h-[var(--size-wk-sm)]',
        'lg' => 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-y-lg)] text-[length:var(--text-wk-lg)] min-h-[var(--size-wk-lg)]',
        default => 'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-md)] text-[length:var(--text-wk-md)] min-h-[var(--size-wk-md)]',
    };
    $mirrorBox = $mirrorMetrics.' border-[length:var(--border-wk-width)] border-transparent rounded-[var(--radius-wk-md)]';

    // ── The three forced rules, one per control type ─────────────────────
    //
    // A textarea cannot have its action buttons switched off. Enter has to
    // insert a line there, so the only keyboard commit is Cmd/Ctrl+Enter — and
    // with the buttons gone and blur deliberately not committing, a reader who
    // does not know that shortcut has no way to save at all. The exits left are
    // Escape, which discards. That is a data-loss shape, so the library refuses
    // to render it rather than documenting around it.
    $actionsForced = false;
    if ($control === 'textarea' && ! $actions) {
        $actions = true;
        $actionsForced = true;
    }

    // A select commits explicitly, whatever was asked for. Keyboard users move
    // through a native select's options with the arrow keys, and each step fires
    // a change — so committing on change or blur would save every option they
    // passed over on the way. WCAG failure F36 describes exactly this.
    $commitOnForced = false;
    if ($control === 'select' && $commitOn !== 'explicit') {
        $commitOn = 'explicit';
        $commitOnForced = true;
    }

    if (($actionsForced || $commitOnForced) && config('app.debug')) {
        // Say it rather than silently correcting: a developer who wrote the prop
        // meant something by it and deserves to know it did not take effect.
        logger()->warning('[WireKit] inline-edit overrode a prop for control="'.$control.'": '
            .($actionsForced ? 'actions cannot be disabled on a textarea (no keyboard path to save). ' : '')
            .($commitOnForced ? 'commitOn is forced to explicit on a select (arrow-key navigation would commit each option passed over). ' : ''));
    }

    // The id is not derived from `name`. Twenty rows bound to `title` would
    // otherwise emit twenty identical ids, and `label[for]` resolves to the
    // first one — so every label in the list would point at row one.
    //
    // A caller's id loses its whitespace (DomId::valid()), as the control reads it: the label's
    // `for` has to name the id the control writes, and a list of ids splits on whitespace.
    $id = DomId::valid($attributes->get('id')) ?? DomId::unique('inline-edit', 'inline-edit-');

    // The label's `for` and the control's `id` have to be one string.
    //
    // `$id` is registered here, and the control component runs whatever id it is handed
    // through `DomId::unique()` again. Handed `$id`, it would find it taken and answer
    // `inline-edit-2`: the label would point at `inline-edit`, the <input> would be
    // `inline-edit-2`, and the control would have no accessible name (WCAG 4.1.2) with
    // nothing looking wrong.
    //
    // So the control gets its own id, derived from `$id` and deliberately not registered
    // here: a pre-registered value would come back from the control with `-2` appended,
    // and the label would miss again.
    // `$id` is already page-unique, so `$id-control` is too, and the single registration
    // that does happen is the control's own.
    //
    // A caller's `id` goes on the control itself, the element a `<label for>` elsewhere on
    // the page and a link to `#id` reach. It is not registered here either, so the control's
    // own registration hands it back unchanged and the label below still matches.
    $controlId = filled($attributes->get('id')) ? $id : $id.'-control';
    $attributes = $attributes->except(['id']);

    // With an `editor` slot the control is the caller's own, and Blade cannot put
    // `$controlId` on slot content: a `for` would point at an element that does not exist,
    // naming nothing and focusing nothing on a click. So that label carries an id instead,
    // and the factory hands it to the control when the editor opens, by reference, the way
    // it already hands over the description (`_placeFocus()`).
    $labelId = $label && \Pushery\WireKit\Support\SlotContent::given($editor ?? null) ? $id.'-label' : null;

    // Inside a labeled field the field's label names the control (Support\FieldControl): by
    // `for` on the built-in path, by reference on the slot path, as this component's own label
    // does. A WireKit control in the slot renders first and may have taken the label already,
    // and is named by it then. Either way the label sits outside this component's scope, so the
    // factory wires the press on it, and on the slot path the click.
    $fieldLabelId = blank($label) && ! filled($callerAriaLabel) && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel(\Pushery\WireKit\Support\SlotContent::given($editor ?? null) ? null : $controlId)
        : null;
    $fieldLabelPressed = $wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField->labelId() : null;

    $hintId = $hint ? $id.'-hint' : null;
    $errorId = $showsError ? $id.'-error' : null;
    // Composed, and never emitted empty: an empty aria-describedby is a
    // dangling reference, which some screen readers announce as a blank.
    // A caller's aria-describedby joins the list after the component's own ids: the list goes
    // to the control, while the attribute bag goes to the root, where it describes nothing.
    $describedBy = trim(implode(' ', array_filter([$hintId, $errorId, trim((string) $attributes->get('aria-describedby', ''))]))) ?: null;
    // The field's help, after its own messages: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered (partials/field-help).
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // Markup a caller puts after the label and its help, in their row (partials/label-after).
    $hasLabelAfter = \Pushery\WireKit\Support\SlotContent::given($labelAfter ?? null);
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hintId, $helpId ?? null);
    $describedBy = trim(($describedBy ?? '').' '.($helpId ?? '')) ?: null;

    // ── Read mode shows the readable value ───────────────────────────────
    //
    // Almost no real field stores what it should display: a select stores a
    // key, money stores 1299, a date stores an ISO string, a relation stores an
    // id. Rendering the raw value would be wrong more often than right — and
    // for a select it is wrong every single time, which is why that one
    // resolves itself instead of waiting for the caller to notice.
    $resolvedDisplay = $displayValue;
    $options = \Pushery\WireKit\Support\ListProp::from($options, 'inline-edit', 'options');
    if ($resolvedDisplay === null && $control === 'select' && $options !== []) {
        $resolvedDisplay = $options[$value] ?? null;
    }
    $resolvedDisplay ??= $value;

    // ── A display value that is markup ───────────────────────────────────
    //
    // Rich text reaches read mode as an Htmlable, `str($html)->toHtmlString()`. Rendered
    // into the span below, its paragraphs and lists would sit inside an inline element, which
    // is invalid markup, and read in the page's reset typography while the open editor shows
    // the same document with bullets and spacing, so the document would change its look the
    // moment it was opened. Markup renders in a block, in the editor's typography.
    $displayIsMarkup = $resolvedDisplay instanceof \Illuminate\Contracts\Support\Htmlable;

    if ($displayIsMarkup) {
        // An empty document is still markup: the editor serializes one as `<p></p>`, which
        // is not an empty string, and read mode would show a blank box where `emptyText`
        // belongs.
        // Empty means no text once the tags are gone, a no-break space counting as none, and
        // nothing embedded that stands on its own. Unreadable UTF-8 counts as a value rather
        // than hiding whatever it is behind `emptyText`.
        $displayMarkup = (string) $resolvedDisplay->toHtml();
        $displayText = preg_replace(
            '/[\s\x{00A0}\x{200B}]+/u',
            '',
            html_entity_decode(strip_tags($displayMarkup), ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );
        $hasValue = $displayText === null
            || $displayText !== ''
            || preg_match('/<(img|svg|video|audio|iframe|picture|canvas|object|embed)\b/i', $displayMarkup) === 1;
    } else {
        $hasValue = trim((string) $resolvedDisplay) !== '';
    }

    // The field the trigger names: this component's label, the field's label it took, or the name.
    $triggerField = \Pushery\WireKit\Support\BlankName::first($label, $fieldLabelId !== null ? $wkField->labelText() : null, $name);
    $triggerLabel = $context !== null && $context !== ''
        ? __('wirekit::Edit :field of :context', ['field' => $triggerField, 'context' => $context])
        : __('wirekit::Edit :field', ['field' => $triggerField]);

    $rootClasses = WireKit::resolveClasses('inline-edit', 'root', implode(' ', [
        'group/inline-edit',
        'flex flex-col gap-[var(--gap-wk-xs)]',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // The trigger's visibility. `hover` is forced visible on focus and on a
    // coarse pointer — there is no hover on a touch screen, so without that the
    // control would be invisible and unreachable on a phone. Inside a touch surface
    // (`data-wk-touch`) too, which is worked by finger whatever pointer it reports.
    $triggerVisibility = match ($trigger) {
        'hover' => 'opacity-0 group-hover/inline-edit:opacity-100 focus-visible:opacity-100 '
            .'[@media(pointer:coarse)]:opacity-100 [[data-wk-touch]_&]:opacity-100',
        'focus-only' => 'sr-only focus:not-sr-only',
        default => '',
    };

    $triggerClasses = 'wk-touch-target '.WireKit::resolveClasses('inline-edit', 'trigger', implode(' ', [
        'inline-flex shrink-0 items-center justify-center',
        'rounded-[var(--radius-wk-sm)]',
        'text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        $disabled ? 'cursor-not-allowed' : 'cursor-pointer',
        $triggerVisibility,
    ]), $scope);

    // Deliberately says the state is unknown rather than claiming a failure. A
    // timeout is not evidence that the save failed — the request may well have
    // landed and only the acknowledgment went missing, so telling the reader it
    // failed would invite a second edit over a value that was already stored.
    // "Not confirmed" is the honest report, and it names what to do about it.
    $resolvedUnknownMessage = $unknownMessage
        ?? __('wirekit::Still not confirmed. Your text is kept here — reload to see whether it was saved.');

    // `wk-touch-row`, not the `wk-touch-target` patch: Confirm and Cancel sit side by side after
    // the field, and a 44px patch around each would take the taps on the edge of its neighbor. On a
    // touch screen each is 44px by its size instead.
    $actionClasses = 'wk-touch-row inline-flex shrink-0 items-center justify-center rounded-[var(--radius-wk-sm)] '
        .'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer';
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
@endphp

<div
    data-wk-sr-host {{ $attributes->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$rootClasses])) }}
    {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
         listener written on the tag hears one field (utils/focus-unit.js). --}}
    x-wk-focus-unit
    x-data="wirekitInlineEdit({
        name: {{ \Pushery\WireKit\Support\AlpinePayload::from($name) }},
        value: {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $value) }},
        exclusive: {{ \Pushery\WireKit\Support\AlpinePayload::from($exclusive) }},
        control: {{ \Pushery\WireKit\Support\AlpinePayload::from($control) }},
        commitOn: {{ \Pushery\WireKit\Support\AlpinePayload::from($commitOn) }},
        loading: {{ \Pushery\WireKit\Support\AlpinePayload::from($loading) }},
        disabled: {{ \Pushery\WireKit\Support\AlpinePayload::from($disabled) }},
        readonly: {{ \Pushery\WireKit\Support\AlpinePayload::from($readonly) }},
        describedBy: {{ \Pushery\WireKit\Support\AlpinePayload::from($describedBy) }},
        hasSlotEditor: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\SlotContent::given($editor ?? null)) }},
        labelledBy: {{ \Pushery\WireKit\Support\AlpinePayload::from($labelId ?? (\Pushery\WireKit\Support\SlotContent::given($editor ?? null) ? $fieldLabelId : null)) }},
        fieldLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from($fieldLabelPressed) }},
        fieldLabelFocuses: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\SlotContent::given($editor ?? null) && $fieldLabelId !== null) }},
        {{-- The give-up bound and what it says, both read from `config` by the JS.
             Without them the bound would run on its hard-coded fallback and the
             message would resolve to the empty string. --}}
        saveTimeout: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\NumericProp::int($saveTimeout, 0, 'inline-edit', 'saveTimeout')) }},
        unknownMessage: {{ \Pushery\WireKit\Support\AlpinePayload::from($resolvedUnknownMessage) }},
        {{-- A server-rendered error re-opens the editor after a morph replaced it. --}}
        hasError: {{ \Pushery\WireKit\Support\AlpinePayload::from($hasError) }},
        debug: {{ \Pushery\WireKit\Support\AlpinePayload::from((bool) config('app.debug')) }},
    })"
    @if($loadingTarget) wire:target="{{ $loadingTarget }}" @endif
    @wirekit:inline-edit-saved.window="onSaved($event)"
    @wirekit:inline-edit-failed.window="onFailed($event)"
>
    {{-- The label renders in both modes and lives outside the part that toggles.
         Inside it, the field would be unlabeled while reading and the label
         would jump into place on open — a layout shift caused by a11y markup. --}}
    @if($label)
        {{-- A click on a label focuses its control. Without a `for` the slot path does that
             through the factory, and only while the editor is open, as a label does for a
             built-in control, which is hidden in read mode. --}}
        {{-- A press on the label of an open editor keeps the focus where it is: some engines move
             it to the page on the press, and the blur that follows would close the editor and
             drop the draft before the click could focus the field again. --}}
        {{-- With help, the label shares a row with its button, outside the label so it stays
             out of the field's name. --}}
        @if($helpId || $hasLabelAfter)
        <div data-wk-label-row class="{{ $hasLabelAfter ? 'flex flex-wrap items-center gap-x-[var(--gap-wk-sm)] gap-y-[var(--gap-wk-xs)]' : 'flex items-center gap-[var(--gap-wk-xs)]' }}">@if($hasLabelAfter)<span class="inline-flex min-w-0 items-center gap-[var(--gap-wk-xs)]">@endif
        @endif
        {{-- Its own label rather than the label component: it captions a value that is read
             before it is edited, in the smaller type and heading weight of a caption, and stays in
             place when the editor opens. --}}
        <label data-wk-field-label @if($labelId) id="{{ $labelId }}" x-on:click="focusFromLabel()" @else for="{{ $controlId }}" @endif x-on:mousedown="keepFocusOnLabel($event)" class="text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">
            {{ $label }}@wirekitLast($required && $requiredMark)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span>@endwirekitLast
        </label>
        @if($helpId || $hasLabelAfter)
            @if($helpId)
                @include('wirekit::components.partials.field-help', ['helpText' => $help, 'helpName' => (string) $label, 'helpId' => $helpId, 'helpField' => (string) ($name ?? $id)])
            @endif
            @if($hasLabelAfter)</span>@include('wirekit::components.partials.label-after', ['labelAfter' => $labelAfter])@endif
        </div>
        @endif
    @endif

    {{-- Read mode --}}
    <div
        x-show="!editing"
        class="flex items-center gap-[var(--gap-wk-sm)] {{ $width === 'full' ? 'w-full' : '' }}@if($disabled) opacity-[var(--opacity-wk-disabled)]@endif"
    >
        {{-- role="presentation" and not a button. Making the value itself the
             button would name it "Jane Doe" for a screen reader, which says
             nothing about the action, and would break voice control by giving
             the control a name that is not its visible text (WCAG 2.5.3). --}}
        <div
            role="presentation"
            {{-- A minimum width because an empty value is 0px wide: without it
                 the one state that most needs a click target has none. --}}
            class="{{ $mirrorBox }} {{ $width === 'full' ? 'w-full' : 'min-w-[6rem]' }} @if($openOnValueClick && ! $disabled && ! $readonly) cursor-text @endif"
            @if($openOnValueClick && ! $disabled && ! $readonly)
                x-on:pointerdown="onValuePointerDown($event)"
                x-on:click="onValueClick($event)"
            @endif
        >
            @wirekitLast($hasValue && $displayIsMarkup)
                {{-- `wk-editor-content` is the editor's own typography, so read mode and the
                     open editor show the same document the same way. --}}
                <div class="wk-editor-content text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]">{{ $resolvedDisplay }}</div>
            @elseif($hasValue)
                <span class="text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]">{{ $resolvedDisplay }}</span>
            @else
                <span class="text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text-muted)] italic">
                    {{ $emptyText ?? __('wirekit::Not set') }}
                </span>
            @endwirekitLast
        </div>

        {{-- No pencil on a read-only field: editing is no action there. --}}
        @unless($readonly)
        <button
            type="button"
            x-ref="trigger"
            {{-- The native attribute here, unlike the confirm and cancel buttons: nothing is
                 under way that a reader could lose their place in, and a disabled field leaves
                 the tab order as a disabled native field does. --}}
            @if($disabled) disabled @else x-on:click="open()" @endif
            @if($fieldAutofocus && ! $disabled) autofocus @endif
            class="{{ $triggerClasses }}"
            aria-label="{{ $triggerLabel }}"
        >
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z" />
            </svg>
        </button>
        @endunless

        @wirekitLast($width === 'full' && $actions)
            {{-- Reserves the second action slot that only edit mode fills.
                 `width="full"` promises that the read box and the edit box are the same
                 width, and read mode has one trailing button where edit mode has two
                 (confirm and cancel): without the reserve the field would come out
                 narrower than the text it replaced by exactly one button plus a gap,
                 obvious on a textarea, whose visible border makes the inset right edge
                 easy to compare against the unbordered text above it.

                 Reserved by rendering the same markup rather than by computing a width:
                 an arithmetic reservation would silently drift the day the icon size or
                 the action padding changes, and this one cannot — it is sized by the
                 thing it is standing in for.

                 `invisible` keeps it in flow while painting nothing; aria-hidden plus no
                 focusable content keeps it out of the accessibility tree and out of the
                 tab order, so nothing is announced and nothing is reachable. Skipped
                 entirely when actions are off, because then edit mode has no second
                 slot to match. --}}
            <span class="{{ $actionClasses }} invisible" aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true"></svg>
            </span>
        @endwirekitLast
    </div>

    {{-- Edit mode. x-show rather than x-if: Livewire stops patching attributes
         while a visibility state differs, so x-show survives a morph and x-if
         would tear the open editor down mid-edit. --}}
    {{-- `items-center` for a single-line control so the confirm/cancel buttons sit
         on the field's midline, matching read mode — pinned to the top edge they
         would read as misaligned, because nothing else in the row is.

         `items-start` stays for the MULTI-LINE controls, and there it is not a
         style choice: centering against a textarea that has grown to six rows
         floats the buttons somewhere in the middle of the box, far from both the
         first line and the last. Top-aligned keeps them next to where editing
         starts. A developer-supplied `editor` slot could be either, and takes the
         top-aligned treatment too: its height is unknown from here, and a control
         that turns out to be tall is the case centering gets wrong. `control` is
         one of text · textarea · number · select — there is no `editor` value in
         it, the slot is its own path. --}}
    <div x-show="editing" x-cloak class="flex {{ ($control === 'textarea' || \Pushery\WireKit\Support\SlotContent::given($editor ?? null)) ? 'items-start' : 'items-center' }} gap-[var(--gap-wk-sm)] {{ $width === 'full' ? 'w-full' : '' }}">
        {{-- One partial for the built-in types and the developer's own control.
             Two branches here would let the slot path lose a wiring
             detail the enum path sets, and nothing would look different enough
             to notice.

             The buttons stay in flow rather than overlaying the content below.
             Overlaying avoids the reflow but covers whatever is underneath —
             and it does that in exactly the dense lists this component is for,
             which is WCAG 2.4.11. So the block-axis growth is deliberate, and
             documented rather than defined away. --}}
        <x-wirekit::partials.inline-edit-editor
            :id="$controlId"
            :required="$required"
            :aria-label="$callerAriaLabel"
            :aria-labelledby="$callerLabelledBy"
            :control="$control"
            :size="$size"
            :described-by="$describedBy"
            :has-error="$hasError || $pageMarked"
            :actions="$actions"
            :options="$options"
            :action-classes="$actionClasses"
            :rows="$rows"
            :editor="\Pushery\WireKit\Support\SlotContent::given($editor ?? null) ? $editor : null"
            :disabled="$disabled"
            :field-attributes="$fieldAttributes"
        />
    </div>

    @if($hint)
        <p data-wk-prose-skip id="{{ $hintId }}" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif

    @if($errorAwaited || $showsError)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. Empty, it takes no room (`data-wk-field-error`,
             dist/wirekit.css). The field names it in its description only while it holds a message. --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $showsError ? $errorMessage : '' }}</p>
    @endif

    {{-- The save outcome is announced, never inferred from a round trip ending.
         role="status" is polite: it waits for the user to finish what they are
         doing rather than interrupting mid-word. --}}
    <p data-wk-prose-skip x-ref="status" role="status" aria-live="{{ $announceError ? 'polite' : 'off' }}" class="sr-only"></p>
</div>
