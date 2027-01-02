{{-- optimistic-ui: n/a — passthrough
     Livewire owns the upload itself, including its own progress and error reporting. An optimistic layer here would duplicate a protocol that already reports what it is doing — and a file cannot be shown as stored before it is stored. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade folded it
    // into the bag and it landed on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk. StrictnessGate did not
    // complain either, because `required` is in its HTML passthrough list — so it looked like
    // a legitimate attribute all the way down. The result was a required field that submits
    // empty, in the same form as a plain input that behaves correctly.
    'required' => false,
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out.
    'announceError' => null,
    'name' => null,
    'id' => null,
    'multiple' => config('wirekit.components.file-upload.multiple', false),
    // With `multiple` and `wire:model`, each file of a selection goes up in a request of its own,
    // so one over a server's or a proxy's limit fails alone. Off by default: the property then
    // updates once per file, and an `updated` hook runs once per file.
    'uploadSeparately' => config('wirekit.components.file-upload.upload-separately', false),
    'accept' => config('wirekit.components.file-upload.accept', null),
    // `capture` is its own attribute, not a token inside `accept`:
    // `accept="image/*;capture=camera"` is a legacy Android spelling that no current browser
    // reads and which sets a MIME filter no file matches. It cannot come from the caller's
    // side either: this input takes named attributes and `wire:model*` only, never the whole
    // bag, so a `capture` passed as a plain attribute would never reach the element.
    'capture' => config('wirekit.components.file-upload.capture', null),
    'size' => config('wirekit.components.file-upload.size', 'md'),
    // Shape, not chrome. `default` is the full drop area — a block-level dashed
    // rectangle that fills its container, which is right for a field in a form.
    // `compact` is the same control at button height, shrink-to-fit, for a dense
    // row beside badges and `size="sm"` buttons where a full-width area would
    // push every neighbor onto its own line. Both keep the native input, the
    // click-to-browse path and the drop handlers — only the shape differs.
    'variant' => 'default',
    'disabled' => false,
    // Null rather than the sentence itself, so the component can tell "the caller
    // said nothing" from "the caller chose this text". The shipped default is
    // written for a large area; in `compact` it would make the control wider than
    // the row it exists to fit, so there it names the control without painting.
    // Resolved below from the translation catalog: a literal default here would stay
    // English whatever the application's language.
    'label' => null,
    // Accessible name for each file's remove button. The `:name` placeholder is
    // replaced with the file name at runtime, so translators control word order
    // (some languages put the object before the verb). Overridable per call site.
    'removeLabel' => __('wirekit::Remove :name'),
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    'scope' => null,
])

@aware(['announceErrors' => null, 'wkField' => null, 'wkFieldSet' => null, 'requiredMark' => true])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('file-upload', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('file-upload', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $disabled = BooleanProp::from($disabled, false, 'file-upload', 'disabled');
    // Same contract, different spelling of the default: a `config()` fallback declares a
    // boolean as surely as a literal does. This one decides both the `multiple` attribute on
    // the input and whether the field posts as `name[]`, so an unbound `multiple="false"`
    // changed the shape of the submitted payload as well as the picker.
    $multiple = BooleanProp::from($multiple, false, 'file-upload', 'multiple');
    $required = BooleanProp::from($required, false, 'file-upload', 'required');

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set', 'requiredMark', 'required-mark']);
    // Whether the asterisk is drawn: the field's own `requiredMark`, else the form's around it.
    $requiredMark = \Pushery\WireKit\Support\BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], true), true);
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'file-upload', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);


    // File upload — dropzone UI with click-to-browse fallback. Alpine tracks
    // drag-over state and the list of selected files for live preview.
    //
    // The property the input is bound to, if any. The factory watches it so the list empties
    // when a save sets it back to empty, and it seeds the id below.
    $boundModel = $attributes->whereStartsWith('wire:model')->first();
    $boundModel = is_string($boundModel) && $boundModel !== '' ? $boundModel : null;
    // Only a bound selection of several files has anything to upload separately.
    $uploadSeparately = BooleanProp::from($uploadSeparately, false, 'file-upload', 'uploadSeparately') && $multiple && $boundModel !== null;

    // The id has to be the same on every render. Livewire's morph recognizes an element by it,
    // so an id drawn fresh per render made each round trip replace the input — and Livewire
    // fires its upload events on the element it bound to, which by then had left the page, so
    // no form ever heard `livewire-upload-finish`. Seeded from the bound property when there is
    // no name (`wk-upload-photos`), counted per render order when there is neither. A second
    // upload with the same name or property on the page gets `-2`, so its label and its hint do
    // not point at the first one's input (DomId::distinct keeps the first verbatim).
    $uploadId = \Pushery\WireKit\Support\DomId::valid(is_scalar($id) ? (string) $id : null) ?? \Pushery\WireKit\Support\DomId::distinct($name ? 'wk-upload-' . $name : WireKit::stableId('wk-upload', $boundModel));
    $errorId = $uploadId . '-error';
    $hintId = $uploadId . '-hint';

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // Laravel errors bag check, guarded on the name exactly as field.blade.php
    // does. `MessageBag::has(null)` falls through to `any()`, so an unguarded
    // read makes a file-upload with no `name` report itself invalid the moment
    // any unrelated field on the page fails validation — a red border and an
    // `aria-invalid` on a control nobody validated.
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf($name, $attributes);
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errorName ? ($errors ?? null) : null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `aria-invalid="true"` from the page marks the upload as its own error does, without a message:
    // the file field carries it, with an `aria-errormessage` of the page, and the drop area draws
    // the border of the error. Taken out of the attributes, so the wrapper writes neither.
    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-invalid');
    $pageMarked = ! $hasError && ($pageInvalid === true || (is_string($pageInvalid) && strtolower(trim($pageInvalid)) === 'true'));
    $pageErrorMessage = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-errormessage');
    $pageErrorMessage = is_string($pageErrorMessage) && trim($pageErrorMessage) !== '' ? $pageErrorMessage : null;
    $attributes = $attributes->except(['aria-invalid', 'aria-errormessage']);
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // The paragraph and the idref pointing at it move together. `$hasError` can
    // be true with nothing to say (`error=""` plus a bag hit), and a described-by
    // resolving to an empty element announces the control as invalid without
    // saying why — a WCAG 3.3.1 failure the markup looks fine in.
    $showsError = $hasError && $errorMessage;

    // The described-by list is computed here rather than inline on the input, because an
    // idrefs attribute is only valid when it names at least one element: with neither a
    // hint nor an error the inline form emitted `aria-describedby=""`, which is an invalid
    // attribute value (axe `aria-valid-attr-value`) rather than an absent description.
    // Same shape as date-picker, which carries the reference implementation.
    // The hint paragraph below renders only `@if($hint && ! $hasError)`, so an
    // error state must not keep naming it: an idref whose element is not in the
    // document is dropped silently by assistive technology, and the field is then
    // described by less than the markup claims — or, with only a hint set, by
    // nothing at all. Compose from what this render actually emits.
    $describedBy = trim(($hint && ! $hasError ? $hintId : '') . ' ' . ($showsError ? $errorId : ''));
    // A caller's aria-describedby joins this list, because the control is what it describes
    // and an attribute is written once: the parser keeps the first copy of a duplicate. Own
    // ids first, then the caller's.
    $describedBy = trim($describedBy.' '.((string) $attributes->get('aria-describedby', '')));
    // The field's help, after its own messages: what the field is for (partials/field-help).
    $helpId = filled($help) ? $uploadId.'-help' : null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $uploadId, $hint ? $hintId : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $required);
    $describedBy = trim($describedBy.' '.($helpId ?? ''));

    // The HTML spec's two values. `camera` and `camcorder` were an Android-era spelling
    // and are not in it; accepting them silently would put an attribute on the element that
    // the browser ignores, which is the failure the docs row already made once.
    $captureValue = match ($capture) {
        null, 'user', 'environment' => $capture,
        default => WireKit::validateProp('file-upload', 'capture', $capture, ['user', 'environment']),
    };

    $variantValue = match ($variant) {
        'default', 'compact' => $variant,
        default => WireKit::validateProp('file-upload', 'variant', $variant, ['default', 'compact']),
    };

    // The label sentence is the accessible name in both variants. In `compact` it
    // is painted only when the caller chose it: the shipped default reads
    // "Drop files here or click to browse", which describes an area, and a
    // compact control is not one. Hiding it visually keeps the name — `sr-only`
    // clips, it does not remove the node from the accessibility tree, so the
    // <label> still names the input.
    $labelText = filled($label) ? $label : __('wirekit::Drop files here or click to browse');
    $labelIsVisible = $variantValue !== 'compact' || filled($label);

    // Inside a labeled field the field's label names the file input by `for`, beside the
    // drop zone's own label (Support\FieldControl), and comes first in its name. A `label` here
    // is the drop zone's sentence rather than a name of the field, so it does not keep the
    // field's label off. The visible sentence stays, as the drop zone's instruction; the hidden
    // one a compact control names itself with is left out.
    $fieldLabelId = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label') === null
        && $wkField instanceof \Pushery\WireKit\Support\FieldControl
            ? $wkField->takeLabel($uploadId)
            : null;

    // Dropzone sizing per size token.
    $dropzonePadding = match ($size) {
        'sm' => 'p-[var(--padding-wk-y-sm)]',
        'lg' => 'p-[var(--padding-wk-y-lg)]',
        default => 'p-[var(--padding-wk-y-md)]',
    };

    // Compact sizing mirrors <x-wirekit::button> exactly — same height token, same
    // horizontal padding token, same radius token per size — so a compact upload
    // and a `size="sm"` button in the same row share one baseline instead of
    // missing it by a couple of pixels. Deliberately the button's numbers rather
    // than new ones: the whole point of the variant is to stand next to buttons.
    $compactSizing = match ($size) {
        'sm' => 'h-[max(var(--size-wk-sm),calc(1lh+2*var(--padding-wk-y-xs)))] px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-sm)]',
        'lg' => 'h-[max(var(--size-wk-lg),calc(1lh+2*var(--padding-wk-y-md)))] px-[var(--padding-wk-x-lg)] rounded-[var(--radius-wk-md)]',
        default => 'h-[max(var(--size-wk-md),calc(1lh+2*var(--padding-wk-y-sm)))] px-[var(--padding-wk-x-md)] rounded-[var(--radius-wk-md)]',
    };

    // Dropzone base: dashed border with drag-highlight state via x-bind:class.
    // w-full ensures the dropzone matches the container width so file list items
    // below never extend beyond the dropzone boundaries.
    //
    // The focus ring sits on the label, driven by `has-[:focus-visible]`, because
    // the only focusable element here is the native input and that input is
    // `sr-only` — a 1x1 clipped box. A ring on the input paints inside that clip
    // and is invisible, so a keyboard user tabbing into the form saw no change
    // whatsoever: same border color, same shadow, a pixel-identical dropzone,
    // and then Enter opened a system file dialog from a position nothing on
    // screen had pointed at. `has-[:focus-visible]` rather than `focus-within`
    // for the same reason the card variants of checkbox and radio use it — those
    // wrap an `sr-only` input in a bordered label exactly like this one, and
    // `focus-within` would also fire on the mouse click that the pointer user
    // can already see the result of.
    //
    // The two shapes share everything that makes this a drop target — the dashed
    // border, the pointer, the drag transition, the focus ring — and differ only
    // in flow: `default` is a block-level column that fills its container,
    // `compact` is an inline row at button height that shrinks to its content.
    $dropzoneShape = $variantValue === 'compact'
        ? implode(' ', [
            // `inline-flex` (not `flex`) is the whole variant in one word: the
            // control stops claiming the line and sits in the row it was placed in.
            'wk-touch-target inline-flex items-center justify-center shrink-0',
            'max-w-full',
            'gap-[var(--padding-wk-x-sm)]',
            // The token border width rather than `border-2`: at button height a
            // 2px dashed edge reads as a heavier control than the buttons beside it.
            'border-[length:var(--border-wk-width)] border-dashed',
            $compactSizing,
            // With help, the question mark stands in the end corner of this row, and a label that
            // runs to the end would run under it: the end keeps room for the button and its offset.
            $helpId ? 'pe-[calc(var(--size-wk-target-min)+var(--padding-wk-x-xs)*2)]' : '',
        ])
        : implode(' ', [
            'w-full',
            'flex flex-col items-center justify-center gap-[var(--padding-wk-y-sm)]',
            'text-center',
            'border-2 border-dashed',
            'rounded-[var(--radius-wk-lg)]',
            $dropzonePadding,
        ]);

    $dropzoneClasses = WireKit::resolveClasses('file-upload', 'dropzone', implode(' ', [
        $dropzoneShape,
        // A disabled upload takes no file, by click or by drop, so it neither points nor
        // lights up under the pointer; it dims the way a disabled field does.
        $disabled ? 'cursor-not-allowed opacity-[var(--opacity-wk-disabled)]' : 'cursor-pointer',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'has-[:focus-visible]:ring-[length:var(--ring-wk-width)]',
        'has-[:focus-visible]:ring-[var(--color-wk-ring)]',
    ]), $scope);

    // Icon + label text styling. The compact icon drops to the catalog's inline
    // glyph size so it sits on the text baseline of the row rather than setting
    // the control's height on its own.
    $iconClasses = ($variantValue === 'compact' ? 'h-4 w-4 shrink-0' : 'w-8 h-8').' text-[color:var(--color-wk-text-subtle)]';
    $labelClasses = 'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]'
        // A compact control lives in a row whose width it does not control, so a
        // long caller-supplied label truncates instead of stretching the row.
        .($variantValue === 'compact' ? ' truncate min-w-0' : '');

    // File list below the dropzone — w-full prevents long filenames from
    // growing beyond the dropzone width; gap-sm for comfortable vertical spacing.
    // list-none + m-0 + p-0 strip the browser-default <ul> disc markers and
    // marker indent; the file list renders icon + filename rows, bullets would clutter.
    $listClasses = WireKit::resolveClasses('file-upload', 'list', 'list-none m-0 p-0 w-full mt-[var(--padding-wk-y-sm)] flex flex-col gap-[var(--space-wk-sm)]', $scope);
    // min-w-0 prevents flex children from overflowing when filenames are long.
    // group class enables hover-reveal of the remove button.
    $fileItemClasses = implode(' ', [
        'group flex items-center gap-[var(--padding-wk-x-sm)] min-w-0',
        'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)]',
        // At least as tall as the remove button's touch area. The button draws a small chip and
        // takes taps across that area, centered on it; with rows shorter than the area, the lower
        // part of one button's area lay over the next row's button, and a tap just below a file's
        // own button removed the file under it. `items-center` keeps the button in the middle of
        // its row, so neighbors now stand at least one area apart, plus the list gap.
        'min-h-[var(--size-wk-touch-target)]',
        'text-[length:var(--text-wk-sm)]',
        'bg-[var(--color-wk-bg-muted)]',
        'rounded-[var(--radius-wk-md)]',
    ]);

    // What a screen reader is told once a file is gone. The visible list is the only
    // other feedback a removal gives, which is no feedback at all for a reader who
    // cannot see it.
    //
    // Internal and translated rather than a prop, which is the shape the tags input
    // already uses for the same gesture: the accessible name of the remove button is a
    // caller's business, the component's own narration is not, and a new public prop
    // would be API surface for a sentence nobody has asked to reword. Reusing that
    // control's catalog key keeps the two from drifting apart in wording, and adds
    // nothing to the eight catalogs.
    //
    // Assembled from a `:name` placeholder because a sentence concatenated in
    // JavaScript cannot be translated and word order is not the same in every language.
    $removedMessage = __('wirekit::Removed :name');
    $failedLabel = __('wirekit::Upload failed');
    $failedMessage = __('wirekit:::name failed to upload');

    // A caller's `x-ref` belongs to the caller's component. The caller's attributes land on our
    // root, and a root registers a ref on itself, where the caller's `$refs` never reads it.
    // The name moves to `x-wk-ref`, which registers the root on the root above it: the root is
    // also the outermost element, so it carries `data-wk-ref-scope` itself
    // (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `aria-labelledby` names the control and wins over the component's own name, as
    // their `aria-label` does; on the wrapper it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `autofocus` and `tabindex` go to the file field, the element the keyboard reaches:
    // on the wrapper the one focuses nothing and the other leaves the field's tab stop as it is
    // (Support\FieldAttributes). `dusk` goes there as well, since a browser test attaches a file
    // to the field and not to the wrapper.
    [$fieldAttributes, $attributes] = \Pushery\WireKit\Support\FieldAttributes::split($attributes, ['autofocus', 'tabindex', 'dusk']);
@endphp

{{-- Alpine: tracks drag-over state + an array of selected file metadata for preview.
     We read the files directly from the native input change event. --}}
<div data-wk-sr-host
    {{-- The file list, the byte formatting and the drop handling live in the
         factory (resources/js/components/file-upload.js). The drop handler was
         four statements and a `const`, which Alpine's CSP build does not parse —
         under a strict Content-Security-Policy dropping a file did nothing while
         clicking the label still worked. --}}
    x-data="wirekitFileUpload({ locale: {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\IcuLocale::tag()) }}, removeLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\SlotContent::textOf($removeLabel)) }}, removedMessage: {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $removedMessage) }}, sizeUnits: {{ \Pushery\WireKit\Support\AlpinePayload::from([__('wirekit::B'), __('wirekit::KB'), __('wirekit::MB'), __('wirekit::GB'), __('wirekit::TB')]) }}, separators: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\LocalizedNumber::separators()) }}, model: {{ \Pushery\WireKit\Support\AlpinePayload::from($boundModel) }}, uploadSeparately: {{ $uploadSeparately ? 'true' : 'false' }}, failedLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $failedLabel) }}, failedMessage: {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $failedMessage) }} })"
    {{-- `wire:model` is peeled off here and re-attached to the file input below.
         Livewire decides what a model binding means by reading the element's
         type: on a `<input type="file">` it takes the upload path, and on
         anything else it binds a plain value. On this `<div>` the type is
         undefined, so the binding silently became a value binding reading a
         `.value` that does not exist — the file list filled in, the server
         received nothing, and neither side reported an error. --}}
    {{-- The wrapper follows the variant's flow. `w-full` on a compact control
         would hand back exactly the line the variant exists to give up, so it
         becomes an inline column that hugs its content — the file list, hint and
         error still stack beneath the control, just no wider than they need. --}}
    {{ $attributes->except(['aria-label', 'aria-labelledby', 'aria-describedby'])->whereDoesntStartWith('wire:model')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [
        'w-full' => $variantValue !== 'compact',
        'inline-flex max-w-full flex-col items-start align-middle' => $variantValue === 'compact',
    ])) }}
    {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
         listener written on the tag hears one field (utils/focus-unit.js). --}}
    x-wk-focus-unit
    @if($callerRef !== '') data-wk-ref-scope x-wk-ref="{{ $callerRef }}" @endif
>
    {{-- The removal's own live region. Unconditional and starting empty, for the reason
         the pattern states everywhere it appears: a live region that arrives together
         with its text is a new node, and a new node announces nothing. The only other
         `aria-live` in this file belongs to the error paragraph, which renders only when
         there is an error — so before this, a removal was silent by construction. --}}
    <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="fileAnnouncement"></div>

    {{-- With help, the drop zone takes a question mark in its top end corner. It sits beside
         the label rather than in it, so it stays out of the field's name and a press on it
         does not open the file dialog. --}}
    @if($helpId)
    <div class="relative">
    @endif
    <label
        for="{{ $uploadId }}"
        :class="dragging
            ? 'border-[var(--color-wk-accent-text)] bg-[var(--color-wk-bg-active)]'
            : {{ \Pushery\WireKit\Support\AlpinePayload::string(($hasError || $pageMarked ? 'border-[var(--color-wk-border-error)]' : 'border-[var(--color-wk-border-strong)]').($disabled ? '' : ' hover:border-[var(--color-wk-accent-text)]')) }}"
        class="{{ $dropzoneClasses }}"
        @dragover.prevent="dragOver($event)"
        @dragleave.prevent="dragging = false"
        @drop.prevent="handleDrop($event)"
    >
        {{-- Upload icon — decorative; the label text describes the action. --}}
        <svg class="{{ $iconClasses }}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M10 3a.75.75 0 01.75.75v6.69l2.72-2.72a.75.75 0 111.06 1.06l-4 4a.75.75 0 01-1.06 0l-4-4a.75.75 0 111.06-1.06l2.72 2.72V3.75A.75.75 0 0110 3z" clip-rule="evenodd"/>
            <path d="M3.75 13a.75.75 0 01.75.75v2.5a.75.75 0 00.75.75h9.5a.75.75 0 00.75-.75v-2.5a.75.75 0 011.5 0v2.5a2.25 2.25 0 01-2.25 2.25h-9.5A2.25 2.25 0 013 16.25v-2.5a.75.75 0 01.75-.75z"/>
        </svg>
        {{-- `sr-only` rather than omitted when compact carries no caller label:
             the <label> must still name the input, and a control whose only
             content is an aria-hidden icon has no accessible name at all. Left
             out only when a field's label names the input already. --}}
        {{-- A compact label that the row cuts is whole in its title, as plain text. --}}
        @if($labelIsVisible || $fieldLabelId === null)
            <span class="{{ $labelIsVisible ? $labelClasses : 'sr-only' }}" @if($labelIsVisible && $variantValue === 'compact') title="{{ \Pushery\WireKit\Support\SlotContent::plain(is_scalar($labelText) ? (string) $labelText : $labelText) }}" @endif>{{ $labelText }}@wirekitLast($required && $requiredMark)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span>@endwirekitLast</span>
        @endif

        {{-- Hidden native input — click on label triggers it, drag-drop replaces files. --}}
        <input
            type="file"
            x-ref="input"
            {{-- With `multiple` the name ends in `[]` once, whether the caller wrote `files` or `files[]`. --}}
            @if($name) name="{{ $multiple ? \Illuminate\Support\Str::finish($name, '[]') : $name }}" @endif
            id="{{ $uploadId }}"
            @if($multiple) multiple @endif
            {{-- Native, on the file input itself: it is a real form control, so the browser's
                 own constraint validation is the strongest carrier available. --}}
            @if($required) required aria-required="true" @elseif($fieldRequired) aria-required="true" @endif
            @if($accept) accept="{{ $accept }}" @endif
            @if($captureValue) capture="{{ $captureValue }}" @endif
            @if($disabled) disabled @endif
            @if($formOwner) form="{{ $formOwner }}" @endif
            {{ $fieldAttributes }}
            @if($hasError || $pageMarked) aria-invalid="true" @endif @if($pageErrorMessage !== null) aria-errormessage="{{ $pageErrorMessage }}" @endif
            @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label')) aria-label="{{ \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label') }}" @endif
            {{-- The binding belongs on the control, not the wrapper — same shape
                 as segmented-control's hidden input. `whereStartsWith` keeps the
                 modifiers (`wire:model.live`, `.blur`) attached to it. --}}
            {{ $attributes->whereStartsWith('wire:model') }}
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @change="handleFiles($event.target.files)"
            class="sr-only"
        />
    </label>
    @if($helpId)
        <span class="absolute top-[var(--padding-wk-y-md)] end-[var(--padding-wk-x-xs)]">
            @include('wirekit::components.partials.field-help', ['helpText' => $help, 'helpName' => (string) ($label ?? ''), 'helpId' => $helpId, 'helpField' => (string) ($name ?? $uploadId)])
        </span>
    </div>
    @endif

    {{-- Selected files list — rendered only when files exist.
         Each item shows filename (truncated), size, and a remove button on hover.
         The inline style repeats `list-none` / `m-0` / `p-0`, so no UA disc
         bullets or UA margin show in a page whose stylesheet does not come from a Tailwind build that scanned this view.
         Margin-top carries the dropzone-gap token inline for the same reason;
         wirekit.css defines the variable either way. The class-based
         `mt-[var(--padding-wk-y-sm)]` in $listClasses says the same to a reader
         of the classes, so the class and the inline list-style both stay. --}}
    <ul data-wk-prose-skip role="list" class="{{ $listClasses }}" style="list-style: none; padding: 0; margin: var(--padding-wk-y-sm) 0 0 0;" x-show="files.length > 0" x-cloak>
        <template x-for="(file, index) in files" :key="file.name">
            <li data-wk-prose-skip class="{{ $fileItemClasses }}">
                {{-- Filename — flex-1 grows to fill available space so the size + X get
                     pushed to the right edge of the row (standard file-uploader UX). A long
                     name is cut in the middle: the start gives way with an ellipsis, the end
                     stays, the extension and the characters before it, where two versions of
                     one file differ. `whitespace-pre` keeps a space at the seam. The whole name
                     is the title. --}}
                <span class="flex min-w-0 flex-1" :title="file.name">
                    <span class="min-w-0 overflow-hidden text-ellipsis whitespace-pre" x-text="fileNameStart(file.name)"></span>
                    <span class="shrink-0 whitespace-pre" x-text="fileNameEnd(file.name)"></span>
                </span>
                {{-- File size — fixed width so it doesn't shift when remove button appears --}}
                <span class="text-[color:var(--color-wk-text-muted)] tabular-nums shrink-0" x-text="formatBytes(file.size)"></span>
                {{-- A file of a selection uploaded file by file (`upload-separately`) that failed
                     says so in its own row, so the reader knows which one to pick again. --}}
                <span class="shrink-0 text-[color:var(--color-wk-danger-text)]" x-show="file.state === 'failed'" x-cloak data-wk-file-failed x-text="failedLabel"></span>
                {{-- Remove button — chip-style X aligned with <x-wirekit::tags-input>:
                     always visible, subtle rounded background on hover, danger text on hover. --}}
                {{-- The visible chip stays small (p-0.5 + a 14px X), but a centered
                     44x44 ::before expands the clickable target to the WCAG 2.5.5 AAA
                     size — `relative` anchors it, `before:content-['']` renders it,
                     and it takes its size from --size-wk-touch-target rather than a
                     literal, so a project that moves the floor moves this with it.
                     The hover background + focus ring stay on the
                     small visual chip; only the pointer/touch target is enlarged. --}}
                <button
                    type="button"
                    {{-- What `_focusAfterRemoval` queries for. The removal destroys this
                         very button, so focus has to be handed to the one that took the
                         row's place — and a marker the template does not carry is the
                         quiet half of that bug: the query returns nothing, the move falls
                         through to its last resort, and focus lands somewhere plausible
                         enough that nobody notices it is the wrong somewhere. --}}
                    data-wk-file-remove
                    @click="removeFile(index)"
                    class="relative shrink-0 p-0.5 rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors duration-[var(--transition-wk-duration)] cursor-pointer before:absolute before:left-1/2 before:top-1/2 before:h-[var(--size-wk-touch-target)] before:w-[var(--size-wk-touch-target)] before:-translate-x-1/2 before:-translate-y-1/2 before:content-['']"
                    :aria-label="removeLabel.replace(':name', file.name)"
                >
                    {{-- X icon — decorative, label is on the button. Matches the
                         12x12 viewBox + 3.5 sizing used by tags-input for visual parity. --}}
                    <svg class="h-3.5 w-3.5" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true">
                        <path d="M3.05 3.05a.5.5 0 01.7 0L6 5.29l2.25-2.24a.5.5 0 01.7.7L6.71 6l2.24 2.25a.5.5 0 01-.7.7L6 6.71 3.75 8.95a.5.5 0 01-.7-.7L5.29 6 3.05 3.75a.5.5 0 010-.7z"/>
                    </svg>
                </button>
            </li>
        </template>
    </ul>

    @if($hint && !$hasError)
        <p data-wk-prose-skip id="{{ $hintId }}" class="mt-1.5 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif

    @wirekitLast($errorAwaited || $showsError)
        {{-- Error message — aria-describedby'd above, and visually distinguished. With
             `announce-error` it stands in the field from the first render, empty while there is no
             error, so a message a Livewire update brings changes a live region the page already has
             and is announced. Empty, it takes no room (`data-wk-field-error`, dist/wirekit.css). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $errorId }}" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="mt-1.5 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $showsError ? $errorMessage : '' }}</p>
    @endwirekitLast
</div>
