{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- `legend` takes two shapes, and both render as the fieldset's first child:
     the string prop `legend="Permissions"` (escaped), or the named slot
     `x-slot:legend` for rich content (markup, a badge, a help icon). The slot is
     the supported route for a rich caption; `x-wirekit::field.legend` written into
     the default slot is not — see the comment above the <fieldset> below.

     Written as a Blade comment and with the tag names unbracketed on purpose.
     `compileString` strips Blade comments before it compiles component tags but
     leaves `@props` alone, so an `<x-…>` spelled inside the @props array — even in
     a `//` comment — is compiled as a real component tag and the view dies on an
     undefined `$component`. --}}
{{-- The group error, and why this view has a class behind it.

     A message can belong to the group rather than to one control: "choose at least one
     role", or a rejected entry of an array field, which Laravel files under `roles.1` while
     every checkbox is bound to `roles`. The set renders that message once, and the
     checkboxes, radios and toggles inside point at it.

     They cannot learn its id from this view, because a slot renders before the view of the
     component that holds it. `Pushery\WireKit\Components\FieldSet` takes `name`, `error` and
     `hint` in its constructor, which runs before the slot, and hands the controls a group
     object through `@aware`. Everything else stays here, and the props stay declared below,
     because that declaration is what every catalog and guard reads. --}}
@props([
    'legend' => null,
    'hint' => null,
    // The error-bag key the group answers for, and every entry below it: a rejected entry of
    // an array field is filed under its index. The fieldset keeps it as its name attribute.
    'name' => null,
    // A message for the group as a whole. Takes precedence over the error bag.
    'error' => null,
    // Render the group error as a polite live region. Precedence: this prop, then the
    // surrounding form's announce-errors, then config('wirekit.a11y.announce_error').
    'announceError' => null,
    // One explanation for the whole group: a question mark beside the legend, the same help a field
    // shows beside its label, and the text as the group's description. The controls inside then
    // need no help of their own. Read only where the set has a legend to stand beside.
    'help' => null,
    // The name of the field the help explains, which its `wirekit:field-help` event carries.
    // Without it the event names the group's `name`; a set that stands for one field and reads
    // no error-bag key of its own names that field here.
    'helpField' => null,
    // The set stands for one field whose parts are its controls, such as a value in every language:
    // the legend reads as a field's label, at a label's distance from the first control, and the
    // hint or the error follows the controls, as under a field. A field beside the set then stands
    // on the height of its first control.
    'asField' => false,
    // The group as a whole is required, such as a choice nobody may skip: an asterisk after the
    // legend, as a required field draws after its label, and the word in the legend, which a
    // screen reader reads on entering the group. No control in it takes the browser's own check.
    'required' => false,
    'scope' => null,
])

@aware(['announceErrors' => null, 'requiredMark' => true])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('field.set', $attributes->getAttributes());

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\FieldGroup;
    use Pushery\WireKit\WireKit;

    // Whether the asterisk is drawn: the set's own `requiredMark`, else the form's around it. A
    // class component keeps a key its constructor does not take in the attribute bag rather than
    // in its data, where Support\AwareProp looks for a tag's own value, so the set reads its own
    // from the bag before letting it go.
    $ownRequiredMark = $attributes->get('requiredMark', $attributes->get('required-mark'));

    // `@aware` does not take its key out of the attribute bag, so the spelling written on the
    // tag would render as a stray HTML attribute. Both spellings, as in field.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'requiredMark', 'required-mark']);
    $requiredMark = \Pushery\WireKit\Support\BooleanProp::from($ownRequiredMark ?? \Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], true), true);

    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);
    $asField = BooleanProp::from($asField, false, 'field.set', 'asField');
    $required = BooleanProp::from($required, false, 'field.set', 'required');

    // The group the controls in the slot already answered to. Through the class it arrives as
    // `$wkFieldSet`, and its ids are the ones they point at. A view compiled before the class
    // existed reaches this file anonymously until its cache is cleared: the props then arrive
    // as attributes, the group is built here, and the message still renders, only without the
    // controls pointing at it.
    $group = isset($wkFieldSet) && $wkFieldSet instanceof FieldGroup
        ? $wkFieldSet
        : FieldGroup::open($name, $error, $hint);
    $groupMessage = $group->message($errors ?? null);

    // The <fieldset> points at its own message, the way a control in the slot does.
    //
    // A group whose controls are not form controls has nothing else that can carry the
    // reference. A row of buttons choosing a template is such a group: a <button> cannot be
    // marked invalid and takes no error of its own, so without this the message would render
    // with nothing in the accessibility tree pointing at it.
    //
    // Through the same composer the controls use, so the order is the one they get and a
    // caller's own `aria-describedby` is appended rather than replaced: written twice, the
    // parser keeps the first and the other description is lost. The two null arguments are
    // the fieldset having no error and no hint of its own — only the group's.
    $fieldsetDescribedBy = FieldGroup::describedBy($group, $errors ?? null, null, null, $attributes->get('aria-describedby'));
    $attributes = $attributes->except(['aria-describedby']);

    // <fieldset> is the WCAG-recommended grouping container for related controls
    // (radio groups, checkbox groups, address blocks). The <legend> is its group
    // label, announced by screen readers before each control in the set.
    //
    // We reset the native fieldset chrome (border / padding / margin) and provide
    // our own spacing. `min-w-0` defeats the fieldset's intrinsic `min-width: min-content`
    // quirk that otherwise prevents it from shrinking inside flex/grid layouts.
    $classes = WireKit::resolveClasses('field.set', 'base', 'min-w-0 border-0 p-0 m-0', $scope);

    // The caption and the group hint resolve through the configuration seam like every
    // other surface in the library, so a project whose group captions are `sm` overrides a
    // block here instead of rebuilding the <fieldset>. The one other caption component
    // (`field.legend`) loses the caption role when it is written into this component's
    // default slot.
    $legendClasses = WireKit::resolveClasses('field.set', 'legend', 'mb-[var(--space-wk-xs)] text-[length:var(--text-wk-md)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]', $scope);
    $hintClasses = WireKit::resolveClasses('field.set', 'hint', 'mb-3 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]', $scope);

    // The group error takes the hint's place, the way a field's error replaces that field's
    // hint: one message under the caption, above the controls a reader is about to scan.
    $errorClasses = WireKit::resolveClasses('field.set', 'error', 'mb-3 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]', $scope);

    // A set that stands for one field draws its legend as `label` draws a field's label: with the
    // label's own classes in this scope, a personalization of `label.base` included, so the legend
    // keeps reading as the labels beside it, and 6px above the first control, as a field's wrapper
    // spaces them. Its message stands 6px under the controls, where a field's stands. Blocks of
    // their own, so a personalization of a group's caption leaves these alone. The default below is
    // the label's own, repeated, and the two change together. Its `block` stays behind: a legend is
    // a block of its own, and the row it becomes beside a question mark or a mark is a flex row,
    // which a second display utility on the same element would undo.
    if ($asField) {
        $labelClasses = preg_split('/\s+/', WireKit::resolveClasses('label', 'base', 'block font-[family-name:var(--font-wk-sans)] tracking-[var(--font-wk-letter-spacing)] text-[length:var(--text-wk-md)] font-medium text-[color:var(--color-wk-text)]', $scope), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $legendClasses = WireKit::resolveClasses('field.set', 'field-legend', implode(' ', ['mb-1.5', ...array_diff($labelClasses, ['block'])]), $scope);
        $hintClasses = WireKit::resolveClasses('field.set', 'field-hint', 'mt-1.5 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]', $scope);
        $errorClasses = WireKit::resolveClasses('field.set', 'field-error', 'mt-1.5 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]', $scope);
    }

    // How a slot is written decides its type (see Support\SlotAttributes): the block
    // form yields a ComponentSlot, the one-line form a plain string. Only the object
    // carries markup that is meant to render as markup, so only it is emitted raw —
    // a string caption stays escaped, whether it arrived as the prop or as an inline
    // slot. Widening that to "any legend is raw" would turn caller text into markup.
    $legendIsSlot = $legend instanceof \Illuminate\View\ComponentSlot;

    // `filled()` rather than a bare truthiness test: `legend="0"` is a caption a caller
    // asked for, and `@if($legend)` would drop it silently.
    $hasLegend = $legendIsSlot ? $legend->hasActualContent() : filled($legend);

    // The help of the group. Its question mark stands in the legend, beside the text, and a
    // button there would join the legend's text in the group's name ("Roles Help for Roles"),
    // so the fieldset takes its name from the text alone through `aria-labelledby`, unless the
    // caller names it. The hidden copy of the help describes the fieldset, after its message.
    $hasHelp = $hasLegend && filled($help);
    // A mark after the legend and its help, in their row: a badge that says the group's setting is
    // not decided yet, as a field takes one after its label. It stands in the legend as well, since
    // a wrapper around the legend would take the legend's first-child place, so the group takes its
    // name from the text alone here too. A slot of morph markers alone is no mark.
    $hasLabelAfter = $hasLegend && isset($labelAfter) && $labelAfter instanceof \Illuminate\View\ComponentSlot && $labelAfter->hasActualContent();
    $legendRow = $hasHelp || $hasLabelAfter;
    $legendText = $hasLegend ? trim(html_entity_decode(strip_tags((string) $legend), ENT_QUOTES | ENT_HTML5)) : '';
    $setId = $legendRow
        ? \Pushery\WireKit\Support\DomId::distinct(WireKit::stableId('wk-field-set', $group->name ?? ($legendText !== '' ? $legendText : null)))
        : null;
    $legendTextId = $setId !== null ? $setId.'-legend' : null;
    $helpId = $hasHelp && $setId !== null ? $setId.'-help' : null;
    $namedByCaller = $attributes->has('aria-labelledby') || $attributes->has('aria-label');
    $fieldsetDescribedBy = $helpId !== null ? trim(($fieldsetDescribedBy ?? '').' '.$helpId) : $fieldsetDescribedBy;
    // A visually hidden legend shows no question mark: a button nobody can see must not take a
    // tab stop, and the description still reaches a screen reader.
    $helpButton = ! ($legendIsSlot && in_array('sr-only', preg_split('/\s+/', (string) $legend->attributes->get('class', '')) ?: [], true));
    // Text, question mark and mark stand in one row, centered on each other, inside the legend.
    // With a mark the row wraps between the text with its help and the mark, as a label row does,
    // so the question mark never leaves the text it explains.
    $legendRowClasses = match (true) {
        $hasLabelAfter => 'flex flex-wrap items-center gap-x-[var(--gap-wk-sm)] gap-y-[var(--gap-wk-xs)]',
        $hasHelp => 'flex items-center gap-[var(--gap-wk-xs)]',
        default => '',
    };
    // The slot's own attributes stay on the legend; the prop form starts from an empty bag. The
    // legend's own classes join them in the tag itself, where they come out under their short names
    // while compact classes are on, as every other class list of an element's tag does.
    $legendAttributes = $legendIsSlot ? $legend->attributes : new \Illuminate\View\ComponentAttributeBag;
    $legendClassList = array_values(array_filter([$legendClasses, $legendRowClasses], filled(...)));
@endphp

<fieldset @if($group->name !== null) name="{{ $group->name }}" @endif @if($legendRow && ! $namedByCaller) aria-labelledby="{{ $legendTextId }}" @endif @if($fieldsetDescribedBy !== null) aria-describedby="{{ $fieldsetDescribedBy }}" @endif {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}>
    {{-- A <legend> is the group's caption only while it is the fieldset's first
         child. One level down it is an ordinary inline box: the <fieldset> then has no
         accessible name, and a screen reader announces nothing before the controls —
         which is the only reason to reach for a <fieldset> at all. Nothing about that
         is visible on screen, because the text still renders exactly where the author
         put it, so it survives every look and every axe pass that scans for contrast
         and labels rather than for ancestry.

         That is what a <x-wirekit::field.legend> written into the default slot below
         hits: the spacing <div> demotes it to a grandchild. Rich captions therefore go
         through <x-slot:legend> and land here, ahead of that <div>. --}}
    {{-- The legend is the label of the group, so on a touch surface it is as tall as a field's
         label: `data-wk-field-label` sits on the legend itself, or on its text where the legend is
         a row that also holds a question mark or a mark. --}}
    @if($hasLegend)
        @if($legendRow)
            <legend data-wk-label-row data-wk-sr-host {{ $legendAttributes->class($legendClassList) }}>@if($hasLabelAfter)<span class="inline-flex min-w-0 items-center gap-[var(--gap-wk-xs)]">@endif<span id="{{ $legendTextId }}" data-wk-field-label>{{ $legend }}@wirekitLast($required && $requiredMark)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span><span class="sr-only" data-wk-required-word> {{ __('wirekit::(required)') }}</span>@endwirekitLast</span>@if($hasHelp)@include('wirekit::components.partials.field-help', ['helpText' => $help, 'helpName' => $legendText, 'helpId' => $helpId, 'helpButton' => $helpButton, 'helpField' => (string) (filled($helpField) ? $helpField : ($group->name ?? ''))])@endif @if($hasLabelAfter)</span>@include('wirekit::components.partials.label-after', ['labelAfter' => $labelAfter])@endif</legend>
        @else
            {{-- A required group says so in its caption: the asterisk is drawn and hidden from a
                 screen reader, as on a field's label, and the word in the legend is read instead.
                 `data-wk-required-word` keeps the word out of a name the kit shows on screen,
                 such as the question before leaving. --}}
            <legend data-wk-field-label data-wk-sr-host {{ $legendAttributes->class($legendClassList) }}>{{ $legend }}@wirekitLast($required && $requiredMark)<span class="text-[color:var(--color-wk-danger-text)] ms-0.5" aria-hidden="true">*</span><span class="sr-only" data-wk-required-word> {{ __('wirekit::(required)') }}</span>@endwirekitLast</legend>
        @endif
    @endif
    @if(! $asField)
        @if(($announceError && $group->canShowMessage()) || $groupMessage !== null)
            {{-- With `announce-error` the group's error paragraph stands from the first render, empty
                 while there is no error, so a message a Livewire update brings changes a live region the
                 page already has and is announced. Empty, it takes no room (`data-wk-field-error`,
                 dist/wirekit.css). --}}
            <p data-wk-prose-skip data-wk-field-error id="{{ $group->errorId }}" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="{{ $errorClasses }}">{{ $groupMessage ?? '' }}</p>
        @endif
        @if($groupMessage === null && $group->hint !== null)
            <p data-wk-prose-skip id="{{ $group->hintId }}" class="{{ $hintClasses }}">{{ $group->hint }}</p>
        @endif
    @endif

    @if(config('app.debug') && \Pushery\WireKit\Support\FieldGroup::hasLooseLegend((string) $slot))
        @php
            // Gated on debug: a developer warning never reaches a production page. The
            // demoted caption looks right, so being told is the only way a developer
            // learns about it. A set
            // nested in the slot carries its own legend correctly and does not count.
            logger()->warning('[wirekit] field.set: a <legend> was found in the default slot, where it is a grandchild of the <fieldset> and therefore not the group caption. Move it into <x-slot:legend> (rich content is supported there) or pass the `legend` prop.');
        @endphp
    @endif

    {{-- Grouped controls. The space-y gap keeps the fields evenly spaced. Under a coarse pointer
         the hit areas of two checkboxes or radios in a row each reach half of this gap, so the
         stylesheet's reach for `data-wk-field-set-controls` changes with it. On a touch surface
         two such rows stand apart by the height of their own rows, and the stylesheet drops the
         gap between them. --}}
    <div data-wk-field-set-controls class="space-y-3">
        {{ $slot }}
    </div>

    {{-- The message of a set that stands for one field follows its controls, as a field's follows
         the field. --}}
    @wirekitLast($asField)
        @if(($announceError && $group->canShowMessage()) || $groupMessage !== null)
            <p data-wk-prose-skip data-wk-field-error id="{{ $group->errorId }}" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="{{ $errorClasses }}">{{ $groupMessage ?? '' }}</p>
        @endif
        @wirekitLast($groupMessage === null && $group->hint !== null)
            <p data-wk-prose-skip id="{{ $group->hintId }}" class="{{ $hintClasses }}">{{ $group->hint }}</p>
        @endwirekitLast
    @endwirekitLast
</fieldset>
