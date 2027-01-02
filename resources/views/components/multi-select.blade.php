{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the pill appears (or disappears) the moment
     an option is clicked. A selection is a discrete set of server values, so an
     undo puts back what the server has and destroys nothing the user typed —
     the filter text is separate state and is never rolled back. The optimistic
     scope nests inside this component and binds to `selected`. --}}
@props([
    // `required` — declared rather than left to the attribute bag. Undeclared, Blade would fold
    // it into the bag and it would land on a wrapper div, where it is invalid HTML that nothing
    // reads: no native constraint, no aria-required, no asterisk — and StrictnessGate would not
    // complain, because `required` is in its HTML passthrough list. The result would be a
    // required field that submits empty, in the same form as a plain input that behaves
    // correctly.
    'required' => false,
    // `disabled` — declared for the reason `required` is: undeclared, it would land on the
    // wrapper div, where HTML gives it no meaning, and the field it names would stay in use.
    'disabled' => false,
    // Read-only as a native field is: the chosen values stay on the page and are sent with the
    // form, the list still opens to show the options, and nothing picks or removes one.
    // Undeclared, the attribute landed on the wrapper, where it stops nothing.
    'readonly' => false,
    // Livewire method to call optimistically. It receives the full new
    // selection as an array. The pill appears immediately and is removed again
    // if the call fails. Absent -> the plain multi-select.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer spreads `args` into the call.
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
    'options' => [],
    'value' => [],          // option keys to pre-select on load (array or comma-separated string)
    'placeholder' => config('wirekit.components.multi-select.placeholder') ?? __('wirekit::Select…'),
    // Where the options panel opens against the field: any placement `dropdown` takes. The
    // panel still flips to the other side when the chosen one has no room.
    'placement' => config('wirekit.components.multi-select.placement', 'bottom-start'),
    // How wide the panel is. `trigger` matches the field. `auto` takes the width of the widest
    // option, and a CSS length sets one. Those two are never narrower than the field and never
    // wider than the room the placement leaves.
    'panelWidth' => config('wirekit.components.multi-select.panel-width', 'trigger'),
    // Search on the server instead of in the browser, for a list too long to render into the
    // page. The typed text is sent as a `search-change` event with `{ value }` once it settles,
    // and `options` are the results the application renders for it. A chosen value keeps its
    // label after the results move on.
    'server' => false,
    // Characters before the text is sent. Shorter text sends an empty value, once.
    'searchMinLength' => config('wirekit.components.multi-select.search-min-length', 2),
    // Milliseconds of quiet before the text is sent: one request per settled search rather
    // than one per character. 0 sends at once, for an application that throttles on its side.
    'searchDebounce' => config('wirekit.components.multi-select.search-debounce', 300),
    // The application cut its results at a limit. The list then says there are more.
    'truncated' => false,
    // How the options are offered. `dropdown` opens them in a panel under the field and shows
    // the choice as pills inside it. `list` shows them open under a search field, each with a
    // checkbox, and the choice as a list below it with a button to take each one out.
    'layout' => 'dropdown',
    'scope' => null,
    'ariaLabel' => null,
    // Whether the list waits out of the page until it is first needed: the pointer or the focus on
    // the field, or the list opening. The list layout has no list to hold back. The default comes
    // from the configuration (`components.multi-select.lazy`).
    'lazy' => config('wirekit.components.multi-select.lazy', false),
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'multi-select', 'announceError');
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

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `required="false"` would read as TRUE and mark the field required anyway.
    $required = BooleanProp::from($required, false, 'multi-select', 'required');
    $disabled = BooleanProp::from($disabled, false, 'multi-select', 'disabled');
    $readonly = BooleanProp::from($readonly, false, 'multi-select', 'readonly');
    $server = BooleanProp::from($server, false, 'multi-select', 'server');
    $truncated = BooleanProp::from($truncated, false, 'multi-select', 'truncated');
    $searchMinLength = max(1, \Pushery\WireKit\Support\NumericProp::int($searchMinLength, 0, 'multi-select', 'searchMinLength'));
    $searchDebounce = max(0, \Pushery\WireKit\Support\NumericProp::int($searchDebounce, 0, 'multi-select', 'searchDebounce'));
    $listLayout = WireKit::validateProp('multi-select', 'layout', (string) $layout, ['dropdown', 'list']) === 'list';


    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('multi-select', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@click.away', '@keydown.escape']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'multi-select-'); // page-unique DOM id; see Support\DomId
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');
    // Without a `name`, the bag files this field's error under the property its `wire:model`
    // binds (FieldError::nameOf).
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes) ?? $name;

    // A caller's `id` goes on the text field, the element a `<label for>` elsewhere on the
    // page and a link to `#id` reach. Without one the field takes the component's id with
    // `-input` after it. The option and listbox ids keep `$id` as their stem.
    $callerId = filled($attributes->get('id'));
    $fieldId = $callerId ? $id : $id.'-input';

    // `id` and `name` are consumed above and re-emitted where they belong -- the
    // internal combobox input and the hidden inputs. Leaving them in the bag would
    // put a `name` on a <div>, which is not a form control and carries nothing.
    $attributes = $attributes->except(['id', 'name']);

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the field takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = \Pushery\WireKit\Support\BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);

    // When a parent <x-wirekit::field label="..."> wraps this component, the
    // field-emitted <label for="$id"> doesn't reach the internal combobox
    // <input id="$id-input">, so screen readers + axe's label rule report
    // an unlabeled form element. We synthesize an aria-label fallback —
    // explicit `ariaLabel` prop wins, then the field's `label` prop (passed
    // down via attributes scan), then the `placeholder` and the `name` as last resort. A blank
    // candidate names nothing and hands on to the next, down to the default placeholder.
    // A caller's `aria-labelledby` names the control and wins over the component's own name, as
    // their `aria-label` does; on the wrapper it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    $resolvedAriaLabel = \Pushery\WireKit\Support\BlankName::first($ariaLabel, \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), $label, $placeholder, $name, config('wirekit.components.multi-select.placeholder'), __('wirekit::Select…'));

    // On the text field the last two fallbacks step aside for a caller's `id`: the id is there
    // so a label of the caller's can reach the field, and an aria-label would win over that
    // label. The list and the result group keep the full chain; they are not the field.
    // Inside a labeled field the field's label names the text field by `for`, and the list and
    // the result group by reference, where the fallbacks above would name them after the
    // placeholder (Support\FieldControl). Not when this component is named by its own label or
    // an aria-label, which win as they do anywhere else.
    $fieldLabelId = \Pushery\WireKit\Support\BlankName::first($ariaLabel, \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), $label) === null && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel($fieldId)
        : null;

    $fieldAriaLabel = $callerLabelledBy !== null ? null : (\Pushery\WireKit\Support\BlankName::first($ariaLabel, \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'), $label) ?? ($callerId || $fieldLabelId !== null ? null : \Pushery\WireKit\Support\BlankName::first($placeholder, $name, config('wirekit.components.multi-select.placeholder'), __('wirekit::Select…'))));

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // One placement vocabulary for every overlay that opens against a trigger.
    $placement = WireKit::validateProp('multi-select', 'placement', (string) $placement, \Pushery\WireKit\Support\FloatingPlacement::ALL);

    // `trigger`, `auto`, or a CSS length. The length is interpolated into a style attribute,
    // so its shape is stated positively, as `grid` does for its track minimum: a denylist
    // certifies every spelling it has not thought of. A percentage is left out on purpose,
    // since a fixed panel would take it from the viewport rather than from the field.
    $panelWidth = trim((string) $panelWidth);
    $panelWidthStyle = '';
    if (! in_array($panelWidth, ['trigger', 'auto'], true)) {
        if (preg_match('/^\d+(?:\.\d+)?(?:rem|em|px|ch|vw)$/', $panelWidth) === 1) {
            $panelWidthStyle = 'width: '.$panelWidth.';';
        } else {
            WireKit::validateProp('multi-select', 'panelWidth', $panelWidth, ['trigger', 'auto', 'a CSS length such as 20rem']);
            $panelWidth = 'trigger';
        }
    }

    // Container classes — styled like an input field, wraps pills + filter input.
    // py-y-sm (0.375rem ≈ 6px) for visually balanced top/bottom padding around
    // the wrapped pills — py-1 (4px) reads as too tight against the
    // px-x-md (12px) horizontal padding on the sides. The sides take the same
    // inline token as select (md) and the combobox input, so a filter row of
    // the three starts its text on one line. A single `p-` with the vertical
    // token would put the placeholder half as far from the border as the text
    // in the fields beside it.
    $containerClasses = WireKit::resolveClasses('multi-select', 'base', implode(' ', [
        'flex flex-wrap items-center gap-[var(--gap-wk-xs)]',
        'min-h-[var(--size-wk-md)]',
        'py-[var(--padding-wk-y-sm)] px-[var(--padding-wk-x-md)]',
        'font-[family-name:var(--font-wk-sans)]',
        'bg-[var(--color-wk-bg-input)]',
        'rounded-[var(--radius-wk-md)]',
        'border-[length:var(--border-wk-width)]',
        'shadow-[var(--shadow-wk-sm)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'focus-within:ring-[length:var(--ring-wk-width)] focus-within:ring-[var(--color-wk-ring)]',
        $disabled ? 'cursor-not-allowed opacity-[var(--opacity-wk-disabled)]' : 'cursor-text',
    ]), $scope);

    // A field marked `aria-invalid="true"` by the page, or by the binding of a required message,
    // draws the border of `error`: the frame around the field asks the field inside it, and the
    // search field of the list draws its own border.
    $stateClasses = $hasError
        ? 'border-[var(--color-wk-border-error)]'
        : 'border-[var(--color-wk-border-strong)] has-[[aria-invalid=true]]:border-[var(--color-wk-border-error)] [&[aria-invalid=true]]:border-[var(--color-wk-border-error)]';

    // Pill classes for selected values — py-1 for balanced vertical padding
    $pillClasses = implode(' ', [
        'inline-flex items-center gap-[var(--gap-wk-xs)]',
        'ps-[var(--padding-wk-x-sm)] pe-1 py-[var(--padding-wk-y-xs)]',
        'text-[length:var(--text-wk-sm)]',
        'bg-[var(--color-wk-bg-muted)]',
        'text-[color:var(--color-wk-text)]',
        'rounded-[var(--radius-wk-sm)]',
    ]);

    // Dropdown option classes
    /*
     * The appearance of the row the arrow keys are on, resolved here rather than
     * written into the runtime binding below.
     *
     * A class string that only ever exists inside `:class="…"` is out of reach of
     * WireKit::scope(): resolveClasses runs at render time and can be overridden per
     * scope, an Alpine expression cannot. Same shape as segmented-control's selected /
     * unselected segments, for the same reason.
     *
     * The dropdown has no branch for a chosen option, because it has no chosen row: a
     * choice leaves the list and shows as a pill in the field, with its own remove
     * button. The list layout keeps every option and says which are chosen with a
     * checkbox.
     */
    $optionHighlightedClasses = WireKit::resolveClasses('multi-select', 'option-highlighted', implode(' ', [
        'bg-[var(--color-wk-bg-active)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // Every row lays its parts out in a line, so a row with a medium or a description keeps the
    // same layout as one with a label alone.
    $optionClasses = implode(' ', [
        'flex items-center gap-[var(--gap-wk-sm)]',
        'p-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
        'cursor-pointer',
        'hover:bg-[var(--color-wk-bg-active)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
    ]);

    // Empty-state row. Shares the option row's sizing so "No results" scales
    // with the control like the options do, and drops the pointer affordances —
    // the hover tint and the pointer cursor both say "choosable", which this row
    // is not. Built as its own string rather than appended to $optionClasses:
    // two conflicting `cursor-*` utilities in one attribute are resolved by the
    // order they sit in the stylesheet, not the order they are written here.
    $emptyRowClasses = implode(' ', [
        'p-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text-muted)]',
        'cursor-default',
    ]);

    // The list layout: a search field, the options open under it with a checkbox each, and the
    // choice below with a button to take each one out. The checkbox box is the one `checkbox`
    // draws, written out here because a row is stamped out by Alpine and cannot render the
    // component: its `label for` names one fixed id, which every row would share.
    $listSearchClasses = WireKit::resolveClasses('multi-select', 'list-search', implode(' ', [
        'block w-full min-h-[var(--size-wk-md)]',
        'py-[var(--padding-wk-y-sm)] px-[var(--padding-wk-x-md)]',
        'font-[family-name:var(--font-wk-sans)] text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]',
        'bg-[var(--color-wk-bg-input)] rounded-[var(--radius-wk-md)] border-[length:var(--border-wk-width)] shadow-[var(--shadow-wk-sm)]',
        'placeholder:text-[color:var(--color-wk-text-placeholder)]',
        'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
    ]), $scope);

    $listRowClasses = WireKit::resolveClasses('multi-select', 'list-row', implode(' ', [
        'group flex items-start gap-[var(--gap-wk-sm)] cursor-pointer',
        'py-[var(--padding-wk-y-xs)] px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-sm)]',
        'text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]',
        'hover:bg-[var(--color-wk-bg-active)]',
    ]), $scope);

    // The row is the target: a `<label>` that toggles its option and takes the 44px floor of every
    // option row under touch (`wk-touch-row`, with `wk-choice-row` keeping one line in its middle).
    // The box inside it keeps its drawn size and no hit area of its own, which would reach past
    // a shorter row into the search field above it.
    $listBoxClasses = WireKit::resolveClasses('multi-select', 'list-checkbox', implode(' ', [
        'relative inline-flex items-center justify-center shrink-0 w-5 h-5 mt-0.5',
        'rounded-[var(--radius-wk-sm)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border-strong)]',
        'peer-hover:border-[var(--color-wk-border-strong-hover)] bg-[var(--color-wk-bg-input)]',
        'peer-checked:bg-[var(--color-wk-accent)] peer-checked:border-[var(--color-wk-accent)]',
        'peer-checked:peer-hover:border-[var(--color-wk-accent)]',
        'peer-focus-visible:ring-[length:var(--ring-wk-width)] peer-focus-visible:ring-offset-[length:var(--ring-wk-offset)]',
        'peer-focus-visible:ring-[var(--color-wk-ring)] peer-focus-visible:ring-offset-[var(--color-wk-ring-offset)]',
        'transition-colors duration-[var(--transition-wk-duration)] text-[color:var(--color-wk-accent-fg)]',
    ]), $scope);

    $listChosenClasses = WireKit::resolveClasses('multi-select', 'list-chosen', implode(' ', [
        'flex items-center justify-between gap-[var(--gap-wk-sm)]',
        'py-[var(--padding-wk-y-xs)] ps-[var(--padding-wk-x-sm)] pe-1',
        'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]',
        'bg-[var(--color-wk-bg-muted)] rounded-[var(--radius-wk-sm)]',
    ]), $scope);

    // Both plural forms of the heading over the choice travel to the browser, which counts it.
    $selectedOne = \Pushery\WireKit\Support\Plural::choice('wirekit::{1} :count selected|[2,*] :count selected', 1, ['count' => '__COUNT__']);
    $selectedMany = \Pushery\WireKit\Support\Plural::choice('wirekit::{1} :count selected|[2,*] :count selected', 2, ['count' => '__COUNT__']);
    $listConfig = $listLayout
        ? ', selectedOne: '.\Pushery\WireKit\Support\AlpinePayload::string($selectedOne).', selectedMany: '.\Pushery\WireKit\Support\AlpinePayload::string($selectedMany)
        : '';

    $describedBy = trim(($hint && !$hasError ? $id . '-hint' : '') . ' ' . ($hasError ? $id . '-error' : ''));
    // A caller's aria-describedby joins this list, because the control is what it describes
    // and an attribute is written once: the parser keeps the first copy of a duplicate. Own
    // ids first, then the caller's.
    $describedBy = trim($describedBy.' '.((string) $attributes->get('aria-describedby', '')));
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
    // A required multi-select that a submit found empty says so under the field
    // (partials/required-message), unless the server's own message already stands there.
    $requiredMessageId = $required && ! $hasError ? $id.'-required' : null;
    $describedBy = trim($describedBy.' '.($requiredMessageId ?? ''));

    // Encode options for Alpine — convert to array of {value, label} objects.
    //
    // Three call shapes reach this and the docs page promises all three: an
    // associative `key => label` map, a list of plain strings, and a list of
    // `['value' => ..., 'label' => ...]` arrays. Reading the key as the value
    // unconditionally would submit array indexes (0, 1, 2) for a list of strings
    // under labels that look right, and the literal word "Array" for a list of
    // arrays, with nothing thrown and nothing empty on screen.
    // Mirrors the ungrouped half of combobox's own $normalizeOption; multi-select
    // has no grouped-option shape, so the group branch does not apply here.
    //
    // An array option may also carry a medium (`icon`, `image`, `avatar` or `flag`), a `description`,
    // `keywords` and a `selectedLabel`; OptionMedia validates them and adds only the keys an
    // option uses, so an option without them normalizes to its value and label alone.
    //
    // A list is decided by the array, never by one key: keys 0, 1, 2 … in order. PHP turns a
    // numeric string key into an integer, so deciding by the key's type would read `[31 => 'Rain
    // jacket']` and every `pluck('name', 'id')` as a list and submit the NAMES — the pills would
    // look right and `wire:model` would receive labels instead of ids.
    $options = \Pushery\WireKit\Support\ListProp::records($options, 'multi-select', 'options');
    $optionsAreAList = array_is_list(collect($options)->all());
    $encodedOptions = collect($options)->map(function ($option, $key) use ($optionsAreAList) {
        if (is_array($option)) {
            $value = (string) ($option['value'] ?? $key);
            $label = (string) ($option['label'] ?? $option['value'] ?? $key);

            return [
                'value' => $value,
                'label' => $label,
            ] + \Pushery\WireKit\Support\OptionMedia::fields('multi-select', $option, $value, $label);
        }

        // In a list the string is both value and label; in a map the key is the submitted
        // value and the string beside it its label, whatever type the key has.
        return $optionsAreAList
            ? ['value' => (string) $option, 'label' => (string) $option]
            : ['value' => (string) $key, 'label' => (string) $option];
    })->values()->all();

    // Icons in options are drawn once, as symbols, and each row and pill points at one; the
    // rows are stamped out by Alpine and cannot render a Blade icon. IconSprite has the reasons.
    [$encodedOptions, $iconSprite] = \Pushery\WireKit\Support\IconSprite::attach($encodedOptions, $id);
    // A flag is a code until here and a URL from here on, resolved against the optional flags
    // package the way the flag component resolves it.
    $encodedOptions = \Pushery\WireKit\Support\FlagPackage::attach($encodedOptions);
    $optionUses = \Pushery\WireKit\Support\OptionMedia::uses($encodedOptions);
    // A server search learns what its rows carry only from results that have not arrived yet,
    // so it draws every row the rich way: a medium and a description appear per row, and a row
    // without them looks exactly like a plain one.
    if ($server) {
        $optionUses = ['media' => true, 'descriptions' => true];
    }
    $richRows = $optionUses['media'] || $optionUses['descriptions'];
    // An option in another language than the page names it on its row, its pill and its entry
    // in the list of chosen values (WCAG 3.1.2). The bindings are only written when some option
    // has a `lang`, or the server sends the rows, so every other list carries none.
    $optionsCarryLang = $server || collect($encodedOptions)->contains(static fn (array $option): bool => isset($option['lang']));

    // Normalize the `value` prop to an array of string option keys for
    // pre-selection. Accepts an array (['php', 'js']) or a comma-separated
    // string ('php,js') — mirrors the seeding contract of tags-input. The
    // resulting keys seed the Alpine `selected` array so the matching pills
    // render on load. (Framework-agnostic: works in plain Blade forms and as
    // the initial display alongside a two-way binding.)
    //
    // A Collection is read as the list it holds; `is_array()` would take it for no
    // pre-selection and render the field empty.
    $value = \Pushery\WireKit\Support\ListProp::from($value);
    // An entry that is a list itself, as `old()` gives one after a request that sent `name[][]`,
    // is reported and left out (Support\FieldValue).
    $value = is_array($value) ? \Pushery\WireKit\Support\FieldValue::items($value, 'multi-select') : $value;
    $selectedValues = is_array($value)
        ? array_values(array_map(fn ($v) => (string) $v, $value))
        : (is_string($value) && $value !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $value)), fn ($v) => $v !== ''))
            : []);

    // The choice as the page loads, for the moment before the script starts and for a page that
    // runs none. Each chosen value shows the text the script gives it, looked up in the options
    // the script starts with: `selectedLabel`, else `label`, else the value itself. The first
    // option of a value names it, as the script's lookup takes the first.
    $optionByValue = [];
    foreach ($encodedOptions as $encodedOption) {
        $optionByValue[(string) $encodedOption['value']] ??= $encodedOption;
    }
    $startEntries = array_map(static function (string $chosenValue) use ($optionByValue): array {
        $option = $optionByValue[$chosenValue] ?? null;

        return [
            'text' => match (true) {
                $option === null => $chosenValue,
                filled($option['selectedLabel'] ?? null) => (string) $option['selectedLabel'],
                default => (string) $option['label'],
            },
            'lang' => $option['lang'] ?? null,
        ];
    }, $selectedValues);
    // The heading over the list layout's choice, counted as the script counts it. Nothing while
    // nothing is chosen, where the block that holds it is hidden.
    $startHeading = $selectedValues === []
        ? ''
        : str_replace('__COUNT__', (string) count($selectedValues), count($selectedValues) === 1 ? $selectedOne : $selectedMany);

    // Server search. The results travel on an attribute of their own rather than in `x-data`,
    // which Alpine reads once: Livewire patches the attribute on every render and the factory
    // follows it (utils/server-search.js). The sentences are translated here, since a sentence
    // put together in JavaScript cannot be.
    $serverConfig = '';
    $serverOptions = null;
    if ($server) {
        $serverConfig = ', server: true, searchMinLength: '.$searchMinLength.', searchDebounce: '.$searchDebounce
            .', searchTexts: '.\Pushery\WireKit\Support\AlpinePayload::from([
                'searching' => __('wirekit::Searching…'),
                'prompt' => __('wirekit::Type to search'),
                'tooShort' => \Pushery\WireKit\Support\Plural::choice('wirekit::{1} Type at least :count character|[2,*] Type at least :count characters', $searchMinLength, ['count' => $searchMinLength]),
                'truncated' => __('wirekit::More results. Keep typing to narrow them.'),
                'empty' => __('wirekit::No results'),
                'failed' => __('wirekit::Search failed. Try again.'),
            ]);
        $serverOptions = \Pushery\WireKit\Support\AlpinePayload::json(['options' => $encodedOptions, 'truncated' => $truncated]);
    }
@endphp

@php
    // The optimistic layer nests inside this component, and the direction is not
    // interchangeable: a nested Alpine component's method reads and writes its
    // parent's properties through `this`, never the other way around. So it has
    // to be the child to reach `selected`, and the options have to be inside it
    // to reach its `run()`.
    //
    // `after: '_afterToggle'` is the rest of what a pick does — clearing the
    // filter and restoring focus — and it runs on the rollback too, because
    // those are the same courtesy either way.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'selected',
        'after' => '_afterToggle',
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
    // The name moves to `x-wk-ref`, which registers the root on the root above
    // `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // What acts only on the field the reader types into goes to the search field: on the wrapper
    // `autofocus` focuses nothing, `tabindex` leaves the field's tab stop as it is and the
    // on-screen keyboard reads none of the rest (Support\FieldAttributes). `dusk` goes there too:
    // a browser test types into the field, and on the wrapper it reached nothing it could type into.
    // The search text is not the value, so neither `pattern` nor `maxlength` goes there.
    [$fieldAttributes, $attributes] = \Pushery\WireKit\Support\FieldAttributes::split($attributes, [...\Pushery\WireKit\Support\FieldAttributes::KEYBOARD, 'autofocus', 'tabindex', 'dusk', 'aria-invalid', 'aria-errormessage']);
    // `aria-invalid` and `aria-errormessage` from the page go to the field as well, the control a
    // screen reader reaches: on the wrapper they mark nothing. While the field has an error of its own
    // it writes `aria-invalid` itself, and the binding of a required message keeps the page's mark as
    // its answer where it has no message to give.
    if ($hasError) {
        $fieldAttributes = $fieldAttributes->except('aria-invalid');
    }

    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($fieldAttributes, 'aria-invalid');
    $pageInvalid = $pageInvalid === true ? 'true' : (is_string($pageInvalid) && $pageInvalid !== '' ? $pageInvalid : null);
    // A lazy multi-select holds the teleport of its list in a template of its own, which the browser
    // keeps out of the page until the factory builds it (utils/lazy-panel.js). The template stands
    // among the children of the element the list stood in: the root, or the optimistic layer inside
    // it, which names itself to the render hook. The field names the list with `aria-controls` once
    // it is built, through a binding a Livewire update keeps. The wrapper is an echo, since a
    // conditional around a tag's two ends would leave Livewire's markers inside the template.
    $lazy = \Pushery\WireKit\Support\BooleanProp::from($lazy, \Pushery\WireKit\Support\BooleanProp::from(config('wirekit.components.multi-select.lazy', false)), 'multi-select', 'lazy');
    $lazyList = $lazy && ! $listLayout;
    $lazyPanelOpen = $lazyList ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazyList ? new \Illuminate\Support\HtmlString('</template>') : '';
@endphp

<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif class="space-y-1.5 min-w-0" @if($callerRef !== '') data-wk-ref-scope @endif>
    @if($label)
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$fieldId" :required="$required">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && ! $label)
        {{-- An empty label track in a row that lines its fields up, held so that the field stays on
             the middle one. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{-- `x-modelable` is what makes `wire:model` work here, and without it the control
         would fail in the direction that looks like success: the pills would confirm the
         choice to the reader while the server never heard about it — a filter that looks
         set and filters nothing.

         The selection lives only in Alpine and reaches a classic form POST through hidden
         inputs, which is a different contract: `wire:model` on a non-input root listens for
         an `input` event from the subtree, and there is none to hear. `x-modelable` is the
         bridge Alpine provides for exactly this, so the array becomes bindable both to
         Livewire and to a plain `x-model` in an Alpine page.

         Both payloads go through AlpinePayload rather than json_encode, and that is not
         interchangeable here: an option label is developer text, and a plain encode escapes
         non-ASCII as `\u00fc`, which some of the CSP tokenizers Alpine and Livewire ship do
         not decode: `Grüße` would arrive in the listbox as `Gru00fce`, with nothing thrown.
         `Support/AlpinePayload.php` names the versions. --}}
    <div
        @if($errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif
        {{ \Pushery\WireKit\Support\CallerModel::aroundRoot($attributes->except(['aria-describedby', 'aria-labelledby', 'autocomplete']))->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['relative'])) }}
        {{-- `focus` fires here as the reader enters the control as a whole; the model events fire its
             `blur` on this root when they leave (utils/focus-unit.js). --}}
        x-wk-focus-unit.focus-only
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
        x-modelable="selected"
        {{-- The value and the options travel on attributes of their own, so `x-data` renders the
             same on every update: a morph that changed it would have Alpine reset the component
             to the new expression and initialize it again, emptying the selection. The factory
             reads both once and follows Livewire's later renders of them. In server mode the
             options are the search results on `data-wk-server-options`. --}}
        x-data="wirekitMultiSelect({ name: {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }}, readonly: {{ $readonly ? 'true' : 'false' }}, id: {{ \Pushery\WireKit\Support\AlpinePayload::string($id) }}, fieldId: {{ \Pushery\WireKit\Support\AlpinePayload::string($fieldId) }}, placement: {{ \Pushery\WireKit\Support\AlpinePayload::string($placement) }}, panelWidth: {{ \Pushery\WireKit\Support\AlpinePayload::string($panelWidth) }}{{ $serverConfig }}{{ $listConfig }} })"
        @if($listLayout) data-wk-multi-select-layout="list" @endif
        @if($lazyList && ! $optimisticConfig) data-wk-lazy-panel-host @endif
        @if($lazyList) x-on:pointerenter="preparePanel()" x-on:focusin="preparePanel()" @endif
        data-wk-server-value="{{ \Pushery\WireKit\Support\AlpinePayload::json($selectedValues) }}"
        {{-- A dialog compares the whole selection, in any order, when it asks before it closes
             (utils/discard-guard.js). A disabled one takes no part, as a disabled field takes none. --}}
        @unless($disabled) data-wk-discard-list="set" @endunless
        @if($serverOptions !== null) data-wk-server-options="{{ $serverOptions }}" @else data-wk-options="{{ \Pushery\WireKit\Support\AlpinePayload::json($encodedOptions) }}" @endif
        @click.away="closeOutside($event)"
        @keydown.escape="escapeDropdown($event)"
    >
        @if($optimisticConfig)
            {{-- `display: contents` so the panel keeps `relative` above it as its
                 containing block — an extra box here would move the dropdown. --}}
            <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents" @if($lazyList) data-wk-lazy-panel-host @endif>
        @endif

        {{-- The selection the page was loaded with, for a page without a script. The fields below
             come from a template, which renders nothing until Alpine starts, so a form sent
             without a script carried no selection at all, and a server stored it empty. A browser
             running scripts never reads `noscript`, so there only the template's fields go into
             the form. `hidden` keeps the element out of the layout without a script as well; a
             field is sent whatever it shows. --}}
        @if($selectedValues !== [])
            <noscript hidden>@foreach($selectedValues as $selectedValue)<input type="hidden" @if($name !== '') name="{{ \Illuminate\Support\Str::finish((string) $name, '[]') }}" @endif value="{{ $selectedValue }}" @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif />@endforeach</noscript>
        @endif

        {{-- Hidden inputs for form submission --}}
        <template x-for="(val, i) in selection" :key="i">
            {{-- A disabled field is left out of the form data, as a native one is. --}}
            {{-- The name ends in `[]` once, whether the caller wrote `skills` or `skills[]`, the way a
                 native multiple select is written. Twice, PHP reads a list of one-item lists. --}}
            <input type="hidden" @if($name !== '') :name="{{ \Pushery\WireKit\Support\AlpinePayload::string(\Illuminate\Support\Str::finish((string) $name, '[]')) }}" @endif :value="val" @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif />
        </template>
        {{-- The browser validates no hidden field, and an empty selection has none at all, so a
             required multi-select stops an empty submit through a stand-in of its own. --}}
        @if($required)
            @include('wirekit::components.partials.required-check', ['requiredFormOwner' => $formOwner, 'requiredDisabled' => $disabled || $readonly])
        @endif

        @if($listLayout)
            {{-- The search field. Its text is sent the way the dropdown's is; there is no panel to
                 open, so it is a search field rather than a combobox. --}}
            <input
                type="search"
                id="{{ $fieldId }}"
                x-ref="filterInput"
                {{-- The browser's own suggestions would open over the list, as `combobox` keeps them
                     off for. --}}
                autocomplete="off"
                @if($disabled) disabled @endif
                @if($readonly) readonly aria-readonly="true" @endif
                x-model="filter"
                {{ $fieldAttributes }}
                @input="onListInput()"
                aria-controls="{{ $id }}-results"
                @if($required || $fieldRequired) aria-required="true" @endif
                @if($hasError)
                    aria-invalid="true"
                @elseif($requiredMessageId)
                    x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
                @endif
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldAriaLabel !== null) aria-label="{{ $fieldAriaLabel }}" @endif
                placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}"
                {{-- `wk-field` is outside `resolveClasses()` so a personalization cannot take it off:
                     it holds the font-size floor that keeps iOS from zooming the page on focus. --}}
                class="wk-field {{ $listSearchClasses }} {{ $stateClasses }}"
            />

            {{-- The options, open, each with a checkbox. A checkbox is a control of its own, reached
                 with Tab and flipped with Space, and it says whether its option is chosen, so a
                 chosen option stays in the list rather than leaving it. --}}
            <div
                id="{{ $id }}-results"
                role="group"
                @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @else aria-label="{{ $resolvedAriaLabel }}" @endif
                @if($server) x-bind:aria-busy="searchAriaBusy()" @endif
                class="mt-[var(--space-wk-xs)] [overflow-wrap:anywhere]"
            >
                <ul data-wk-prose-skip role="list" class="m-0 p-0 list-none" style="list-style: none; margin: 0; padding: 0;">
                    <template x-for="(opt, idx) in listOptions" :key="opt.value">
                        <li data-wk-prose-skip>
                            <label class="wk-touch-row wk-choice-row {{ $listRowClasses }}"@if($optionsCarryLang) :lang="opt.lang"@endif>
                                <input
                                    type="checkbox"
                                    class="peer sr-only"
                                    data-wk-multi-select-option
                                    @if($disabled) disabled @endif
                                    {{-- A checkbox takes no `readonly`: the press is refused before the
                                         browser checks the box, on a click and on Space alike. --}}
                                    @if($readonly) x-on:click.prevent="" aria-readonly="true" @endif
                                    :value="opt.value"
                                    :checked="isChosen(opt.value)"
                                    @change="{{ $optimisticConfig ? 'run(nextWith(opt.value))' : 'toggleFromList(opt.value)' }}"
                                />
                                <span class="{{ $listBoxClasses }}" aria-hidden="true">
                                    <svg class="hidden [.peer:checked~*_&]:block pointer-events-none w-full h-full p-0.5" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                </span>
                                <span class="wk-choice-text flex min-w-0 flex-col">
                                    <span x-text="opt.label"></span>
                                    <span x-show="opt.description" x-text="opt.description" class="text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]"></span>
                                </span>
                            </label>
                        </li>
                    </template>
                </ul>
                {{-- The rows come from a template, which renders nothing until Alpine starts, so
                     the server writes this line in the state the script starts in: under `x-cloak`
                     when there are options (the search field starts empty and every option matches
                     it), and with the sentence a server search starts with, which asks for text
                     before any search has been sent. --}}
                <p data-wk-prose-skip
                    x-show="listOptions.length === 0"
                    @if($server) x-text="searchEmptyText(filter)" @endif
                    @if($encodedOptions !== []) x-cloak @endif
                    class="{{ $emptyRowClasses }}"
                >{{ $server ? __('wirekit::Type to search') : __('wirekit::No results') }}</p>
                @wirekitLast($server)
                    <p data-wk-prose-skip
                        x-show="listOptions.length > 0 && searchNote() !== ''"
                        x-text="searchNote()"
                        class="{{ $emptyRowClasses }} empty:hidden"
                    ></p>
                @endwirekitLast
            </div>

            {{-- The choice, under the options, with a button to take each one out. A chosen option
                 keeps its name here after the results move on to another search. Without a choice
                 it waits under `x-cloak`, as the script hides it, so its spacing does not stand
                 under the list until Alpine starts. --}}
            <div x-show="selection.length > 0" @if($selectedValues === []) x-cloak @endif class="mt-[var(--space-wk-sm)] space-y-[var(--space-wk-xs)]">
                <p data-wk-prose-skip class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]" x-text="selectionHeading">{{ $startHeading }}</p>
                <ul data-wk-prose-skip role="list" class="m-0 p-0 list-none flex flex-col gap-[var(--gap-wk-xs)]" style="list-style: none; margin: 0; padding: 0;">
                    {{-- The choice as the page loads, as the pills of the dropdown: hidden by the
                         script as it starts, text only. --}}
                    @foreach($startEntries as $startEntry)
                        <li data-wk-prose-skip data-wk-multi-select-start x-show="false" class="{{ $listChosenClasses }}"><span class="min-w-0" @if($startEntry['lang'] !== null) lang="{{ $startEntry['lang'] }}" @endif>{{ $startEntry['text'] }}</span></li>
                    @endforeach
                    <template x-for="(val, i) in selection" :key="'chosen-'+val">
                        <li data-wk-prose-skip class="{{ $listChosenClasses }}">
                            <span class="min-w-0" x-text="pillLabel(val)"@if($optionsCarryLang) :lang="getLang(val)"@endif></span>
                            {{-- runListRemoval() under the optimistic layer, for the same reason as
                                 the pills' runRemoval(): the removal is a server mutation like a pick,
                                 and focus still moves to the button that takes this one's place. --}}
                            @unless($readonly)
                            <button
                                type="button"
                                data-wk-multi-select-remove
                                @if($disabled) disabled @endif
                                @click="{{ $optimisticConfig ? 'runListRemoval(val)' : 'removeFromList(val)' }}"
                                :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Remove :name')) }}.replace(':name', getLabel(val))"
                                class="wk-touch-row relative p-[var(--space-wk-xs)] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors cursor-pointer"
                            >
                                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 12 12" fill="currentColor"><path d="M3.05 3.05a.5.5 0 01.7 0L6 5.29l2.25-2.24a.5.5 0 01.7.7L6.71 6l2.24 2.25a.5.5 0 01-.7.7L6 6.71 3.75 8.95a.5.5 0 01-.7-.7L5.29 6 3.05 3.75a.5.5 0 010-.7z"/></svg>
                            </button>
                            @endunless
                        </li>
                    </template>
                </ul>
            </div>
        @else
        {{-- Input container with pills. `wk-field-frame` is outside `resolveClasses()` on purpose:
             on a coarse pointer the frame takes the 44px touch floor and the text input inside gives
             its own up, and a developer who restyles the base classes must not lose that. --}}
        {{-- A press on a pill's remove button is left out by name rather than stopped at the
             button: it must not open the list, and it still has to reach the document, where
             a listener the page delegates and the `click.outside` of another open popup hear it. --}}
        <div
            x-ref="field"
            class="{{ $containerClasses }} {{ $stateClasses }} wk-field-frame"
            @click="$event.target.closest('[data-wk-pill-remove]') || focusAndOpen()"
        >
            {{-- The pills as the page loads, for the moment before the script starts and for a page
                 that runs none: the template below draws nothing until then. The script hides them
                 as it starts and draws its own in their place, and `x-show` keeps them hidden
                 through a Livewire render as well. Text only, since without the script a remove
                 button would remove nothing. The `div` gives up its box, so the pills stand in the
                 field's row, and the pills the script draws stay the field's only `span` children. --}}
            @if($startEntries !== [])
                <div data-wk-multi-select-start x-show="false" class="contents">
                    @foreach($startEntries as $startEntry)
                        <span class="{{ $pillClasses }}"><span @if($startEntry['lang'] !== null) lang="{{ $startEntry['lang'] }}" @endif>{{ $startEntry['text'] }}</span></span>
                    @endforeach
                </div>
            @endif
            {{-- Selected value pills --}}
            <template x-for="(val, i) in selection" :key="'pill-'+val">
                <span class="{{ $pillClasses }}">
                    {{-- The medium in a pill is smaller than in a row, since a pill is one short line. --}}
                    @if($optionUses['media'])
                        <template x-for="chosen in pillMedia(val)" :key="chosen.value">
                            @include('wirekit::components.partials.listbox-option-media', [
                                'option' => 'chosen',
                                'boxClasses' => 'size-5',
                                'iconClasses' => 'size-3.5',
                                'initialsClasses' => 'text-[length:var(--text-wk-2xs)]',
                            ])
                        </template>
                    @endif
                    <span x-text="pillLabel(val)"@if($optionsCarryLang) :lang="getLang(val)"@endif></span>
                    @unless($readonly)
                    <button
                        type="button"
                        {{-- runRemoval(), not deselect(), under the optimistic layer: removing
                             a pill is the same server mutation as picking one, so it goes through
                             run(nextWith(val)) and is undone the same way. Both put focus on the
                             pill that takes this one's place.

                             24px square, the WCAG 2.2 target size, with the glyph in its middle:
                             the pill stands among other pills and beside the field, so spacing
                             cannot make up for a smaller box. The negative block margin hands the
                             3px it gains on each side back, and the pill keeps its height. --}}
                        data-wk-pill-remove
                        @click="{{ $optimisticConfig ? 'runRemoval(val)' : 'deselect(val)' }}"
                        @if($disabled) disabled @endif
                        :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Remove :name')) }}.replace(':name', getLabel(val))"
                        class="-my-[3px] inline-flex size-[var(--size-wk-target-min)] shrink-0 items-center justify-center rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] disabled:cursor-not-allowed disabled:hover:text-[color:var(--color-wk-text-muted)] disabled:hover:bg-transparent transition-colors cursor-pointer"
                    >
                        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 12 12" fill="currentColor"><path d="M3.05 3.05a.5.5 0 01.7 0L6 5.29l2.25-2.24a.5.5 0 01.7.7L6.71 6l2.24 2.25a.5.5 0 01-.7.7L6 6.71 3.75 8.95a.5.5 0 01-.7-.7L5.29 6 3.05 3.75a.5.5 0 010-.7z"/></svg>
                    </button>
                    @endunless
                </span>
            </template>

            {{-- Filter text input --}}
            <input
                {{-- Key presses of an input method composing text stop here, before the keys below (utils/ime.js). --}}
                x-wk-ime
                type="text"
                id="{{ $fieldId }}"
                x-ref="filterInput"
                {{-- The browser's own suggestions would open over the list, as `combobox` keeps them
                     off for. --}}
                autocomplete="off"
                @if($disabled) disabled @endif
                @if($readonly) readonly aria-readonly="true" @endif
                x-model="filter"
                {{ $fieldAttributes }}
                {{-- Opens the list, except for the focus the component places after the last
                     value was removed. --}}
                @focus="onFilterFocus()"
                {{-- A fresh filter is a fresh list, so the old index means
                     nothing and the highlight restarts at the top. --}}
                @input="openAndReset()"
                @keydown.backspace="onBackspace($event)"
                {{-- Tab leaves the field, and an open list leaves with it. The key keeps its
                     meaning: the focus moves on by itself. --}}
                @keydown.tab="dropdownOpen = false"
                {{-- The combobox keyboard model. Focus never leaves this input —
                     the options are `role="option"` with no tab stop — so these
                     keys plus `aria-activedescendant` below are the only way a
                     keyboard reaches the list. Home/End move the highlight
                     rather than the caret, matching the sibling combobox; the
                     filter field holds a word or two, and jumping to the first
                     or last option is what the reader is here for.
                     Space is deliberately not bound: this is an editable
                     combobox, and a text field that swallows the space bar
                     cannot be typed into. --}}
                @keydown.arrow-down.prevent="openAndMove(1)"
                @keydown.arrow-up.prevent="openAndMove(-1)"
                @keydown.home.prevent="openAtFirst()"
                @keydown.end.prevent="openAtLast()"
                {{-- runIf, not run: Enter also fires with nothing highlighted
                     and on a list the user has closed, and `run(undefined)`
                     would ask the server for a selection nobody made. --}}
                @keydown.enter.prevent="{{ $optimisticConfig ? 'runIf(enterNext())' : 'onEnter()' }}"
                :aria-activedescendant="activeDescendantId"
                role="combobox"
                @if($required || $fieldRequired) aria-required="true" @endif
                aria-haspopup="listbox"
                aria-expanded="false"
                :aria-expanded="dropdownOpen ? 'true' : 'false'"
                @if($lazyList) :aria-controls="_listBuilt ? {{ \Pushery\WireKit\Support\AlpinePayload::string($id.'-listbox') }} : null" @else aria-controls="{{ $id }}-listbox" @endif
                aria-autocomplete="list"
                @if($hasError)
                    aria-invalid="true"
                @elseif($requiredMessageId)
                    x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
                @endif
                @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                {{-- Wire an aria-label so WCAG 2.1 AA + axe label-rule are     --}}
                {{-- satisfied even when the parent <x-wirekit::field label="..."> --}}
                {{-- doesn't reach this internal combobox input.                 --}}
                @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldAriaLabel !== null) aria-label="{{ $fieldAriaLabel }}" @endif
                {{-- Written by the server too while nothing is chosen, so the empty field asks for a
                     choice before the script starts and on a page that runs none. --}}
                @if($selectedValues === []) placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}" @endif
                :placeholder="selection.length === 0 ? {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\SlotContent::textOf($placeholder)) }} : ''"
                {{-- `w-0`: the input grows into the row through `flex-1`, and asks for no more than its
                     minimum. Without it WebKit takes a text input's default width as its minimum, and
                     a framed field 258px wide would stand 13px past its container.
                     `data-wk-affixed` keeps that minimum on a touch screen, where the stylesheet takes
                     the minimum width from a field in a frame (dist/wirekit.css). --}}
                data-wk-affixed
                class="wk-field flex-1 w-0 min-w-[80px] bg-transparent text-[color:var(--color-wk-text)] text-[length:var(--text-wk-md)] placeholder:text-[color:var(--color-wk-text-placeholder)] focus-visible:outline-hidden"
            />
        </div>

        {{-- Dropdown listbox --}}
        {{-- Teleported to the overlay root at the end of <body>. `position: fixed` escapes a clipping ancestor but not
             a stacking context, which is why the combobox and dropdown panels teleport too. --}}
        {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
        <div
            {{-- The morph key. Livewire identifies a node across an update as
                 `wire:id`, then `wire:key`, then `el.id` — so without this line the
                 id below is the identity, and an id that disagrees between the live
                 node and the incoming template makes the morph swap rather than
                 patch: the live node is replaced by a native `cloneNode(true)` with
                 no Alpine expandos, landing in the overlay root, which hangs off
                 <body> in no `x-data`. Alpine's parent walk then finds no scope and
                 `dropdownOpen` resolves against the global object, which does not
                 have it — a `ReferenceError` on every update, from a panel nobody
                 opened, with a stack that names nothing on the page.
                 `$id` falls back to a counted value when the call site supplies
                 neither an id nor a name, and a count can restart when only part
                 of the page re-renders (see `DomId`), so a key derived from it
                 would not agree across renders. Static on purpose: the morph patches a teleported node
                 against its own counterpart, one to one, never against a keyed
                 sibling, so several multi-selects on a page do not compete. --}}
            {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-multi-select-listbox') }}
            {{-- Open is open, whether or not anything matched. A panel that hid
                 itself on an empty list would make a filter that matched nothing
                 and a filter not typed yet look identical — no panel either way —
                 and leave the documented "No results" state nowhere to appear. --}}
            x-show="dropdownOpen"
            x-transition:enter="transition ease-out duration-[var(--transition-wk-duration)]"
            x-transition:enter-start="opacity-0 -translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-[var(--transition-wk-duration)]"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            x-ref="panel"
            id="{{ $id }}-listbox"
            role="listbox"
            {{-- Out of the tab order: the input keeps the focus and names the active option through
                 `aria-activedescendant`. In Chromium a list that scrolls and holds nothing focusable
                 is a tab stop of its own. --}}
            tabindex="-1"
            @if($callerLabelledBy) aria-labelledby="{{ $callerLabelledBy }}" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @else aria-label="{{ $resolvedAriaLabel }}" @endif
            aria-multiselectable="true"
            {{-- A press on the list with a mouse or a pen leaves the focus in the filter input: a
                 row cannot take it, so it would fall to the page, and the next Tab would start
                 from there. A finger is left alone (utils/option-press.js). --}}
            @pointerdown="notePress($event)"
            @mousedown="keepFocusOnPress($event)"
            {{-- The results on screen answer an older search while a newer one is out. --}}
            @if($server) x-bind:aria-busy="searchAriaBusy()" @endif
            {{-- `[overflow-wrap:anywhere]` lets an option name with no space or hyphen break inside the
                 word instead of widening its row past the panel, which would scroll the list sideways. The
                 combobox panel carries the same class, and its comment has the reasoning. --}}
            class="fixed z-[var(--z-wk-dropdown)] overflow-y-auto [overflow-wrap:anywhere] rounded-[var(--radius-wk-md)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] bg-[var(--color-wk-bg-elevated)] shadow-[var(--shadow-wk-lg)] wk-scrollbar{{ $panelWidth === 'auto' ? ' w-max' : '' }}"
            @if($panelWidthStyle !== '') style="{{ $panelWidthStyle }}" @endif
            x-cloak
        >
            <template x-for="(opt, idx) in filteredOptions" :key="opt.value">
                <div
                    role="option"
                    {{-- The id half of the pairing whose other half is
                         `aria-activedescendant` on the input above. Both read
                         `optionId()`, so they cannot drift apart. --}}
                    :id="optionId(idx)"
                    {{-- Every row is an option not chosen yet: a choice leaves the list and
                         shows as a pill in the field. --}}
                    aria-selected="false"
                    @if($optionsCarryLang) :lang="opt.lang" @endif
                    {{-- `data-active` on the row the arrow keys are on, for the forced-colors
                         mark the stylesheet draws through `wk-listbox-option`. --}}
                    :data-active="idx === highlight ? '' : null"
                    class="wk-listbox-option wk-touch-row {{ $optionClasses }}"
                    {{-- The string comes from the resolver above, so a scope can
                         restyle it the way it restyles every other class here. --}}
                    :class="idx === highlight ? {{ \Pushery\WireKit\Support\AlpinePayload::string($optionHighlightedClasses) }} : ''"
                    {{-- Pointing at a row makes it the active one, so a pointer
                         and the arrow keys leave the highlight in the same
                         place instead of each keeping their own idea of it.
                         pointermove, not mouseenter: a list that opens or scrolls
                         under a resting pointer fires mouseenter on the row beneath
                         it, and that row would take the highlight, and Enter, from
                         a reader who never moved the mouse. --}}
                    x-on:pointermove.passive="hoverOption(idx)"
                    {{-- nextWith() returns a new array. toggleValue() splices in place,
                         and an in-place mutation gives the layer nothing to
                         snapshot — the rollback would restore the array it had
                         just changed. `frozen` first: a read-only field changes nothing, and a
                         row is no native control, so a fieldset disabled while the list is open
                         does not stop the click. --}}
                    @click="{{ $optimisticConfig ? 'frozen || run(nextWith(opt.value))' : 'frozen || toggleValue(opt.value)' }}"
                    @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                    @if($optionUses['descriptions'])
                        :aria-labelledby="optionId(idx) + '-label'"
                        :aria-describedby="opt.description ? optionId(idx) + '-desc' : null"
                    @endif
                >
                    @if($richRows)
                        @include('wirekit::components.partials.listbox-option-content', [
                            'idExpression' => 'optionId(idx)',
                            'media' => $optionUses['media'],
                            'descriptions' => $optionUses['descriptions'],
                            'mediaPerRow' => $server,
                            'mediaBox' => 'size-6',
                            'mediaIcon' => 'size-5',
                            'mediaInitials' => 'text-[length:var(--text-wk-2xs)]',
                            'descriptionClasses' => 'text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]',
                        ])
                    @else
                        <span class="min-w-0 flex-1" x-text="opt.label"></span>
                    @endif
                </div>
            </template>

            {{-- Empty state. Inside the panel and wearing `role="option"`,
                 which is not decoration: `role="listbox"` may contain only
                 options and groups, so a bare paragraph here would be a list
                 with a stray child. `aria-disabled` says it is not a choice,
                 and it never becomes the active descendant because the
                 highlight indexes `filteredOptions`, which is empty exactly
                 when this row is showing.
                 The sibling combobox solves the same problem with a second
                 teleported panel; here that would be a second `fixed` box for
                 _place() to anchor, and an unanchored one sits at the viewport
                 origin. One panel, two contents, one anchor. --}}
            <p data-wk-prose-skip
                role="option"
                aria-disabled="true"
                x-show="filteredOptions.length === 0"
                {{-- A server search has more to say about an empty list than "No results": a
                     search still out, text too short to send, or no search at all yet. --}}
                @if($server) x-text="searchEmptyText(filter)" @endif
                class="{{ $emptyRowClasses }}"
            >{{ __('wirekit::No results') }}</p>

            @if($server)
                {{-- Under results: a newer search still out, or results the application cut at
                     its limit. The same kind of row as the empty state, for the same reason.
                     `empty:hidden` keeps an option without text out of sight and out of the tree
                     between the effects of `x-show` and `x-text`. --}}
                <p data-wk-prose-skip
                    role="option"
                    aria-disabled="true"
                    x-show="filteredOptions.length > 0 && searchNote() !== ''"
                    x-text="searchNote()"
                    class="{{ $emptyRowClasses }} empty:hidden"
                ></p>
            @endif
        </div>
        </template>{{ $lazyPanelClose }}
        @endif

        {{-- Selection announcer. Outside the listbox — a live region is not an
             option — and present from the first render, carrying whatever the
             `value` prop seeded: a region that arrives together with its text
             is a new node, and nothing is announced at all.
             It exists because the announcement a combobox normally gets for
             free cannot happen here. `filteredOptions` drops an option the
             moment it is chosen, so the `aria-selected` flip a reader would
             hear happens on a row that has stopped existing.
             Not rendered on the optimistic path, and that is the arbitration
             rather than an omission: there the pick is already announced,
             hedged, by the optimistic layer, and a second voice on the success
             path is what makes a rollback indistinguishable from a
             confirmation. One speaker per pick, whichever one is there. --}}
        {{-- The list layout needs none: its checkbox stays where it is and says its own state. --}}
        @unless($optimisticConfig || $listLayout)
            <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="selectionAnnouncement"></div>
        @endunless

        @if($server)
            {{-- The search status, spoken: the panel's rows are options a reader arrows through,
                 and a row that says "Searching" is only read when the keyboard lands on it.
                 Present from the first render for the reason the announcer above gives. --}}
            <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="searchAnnouncement({{ $listLayout ? 'listOptions' : 'filteredOptions' }}.length, filter)"></div>
        @else
            {{-- "No results", spoken when a filter matches nothing. The row that shows it is only
                 read when the keyboard lands on it, so without this a reader who typed hears
                 nothing at all. Present from the first render for the reason above. --}}
            @if($listLayout)
                <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="listOptions.length === 0 && filter !== '' ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::No results')) }} : ''"></div>
            @else
                <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="dropdownOpen && filteredOptions.length === 0 && filter !== '' ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::No results')) }} : ''"></div>
            @endif
        @endif

        {{-- The symbols the option icons point at, rendered with the component so a Livewire
             update keeps them; a `<use>` reference reaches them from the teleported panel. --}}
        {{ $iconSprite }}

        @if($optimisticConfig)
            {{-- Outside the listbox — a live region is not an option — and inside
                 the optimistic scope. Rendered unconditionally and starting
                 empty: a region that arrives together with its text is a new
                 node, and nothing is announced at all. --}}
            <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
            </div>
        @endif
        {{-- Inside the component's root, where its state is: the error and the hint below stand
             outside it. --}}
        @wirekitLast($requiredMessageId)
            @include('wirekit::components.partials.required-message', ['requiredMessageId' => $requiredMessageId])
        @endwirekitLast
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
