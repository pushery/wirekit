{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the choice lands the moment an option is
     picked. A discrete value from a fixed list, and the previous one is the
     server's — so an undo destroys nothing the user typed. The optimistic scope
     nests inside this component and binds to `selected`; the text field follows
     via `after`, which derives its label from the value rather than from the
     clicked option, so a rollback restores the previous selection's label. --}}
@props([
    // Livewire method to call optimistically. The choice appears immediately
    // and is put back if the call fails. Absent -> the plain combobox.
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
    'name' => null,
    'id' => null,
    'options' => [],
    'value' => null,
    'size' => config('wirekit.components.combobox.size', 'md'),
    // Where the options panel opens against the field: any placement `dropdown` takes. The
    // panel still flips to the other side when the chosen one has no room.
    'placement' => config('wirekit.components.combobox.placement', 'bottom-start'),
    // How wide the panel is. `trigger` matches the field. `auto` takes the width of the widest
    // option, and a CSS length sets one. Those two are never narrower than the field and never
    // wider than the room the placement leaves.
    'panelWidth' => config('wirekit.components.combobox.panel-width', 'trigger'),
    // `false` renders a select-only combobox: a focusable trigger instead of a text field, for a
    // short list nobody needs to search, with the keyboard of the WAI-ARIA select-only pattern.
    'searchable' => true,
    // `false` lets the chosen value of a select-only combobox (`searchable` off) wrap onto as many
    // lines as it takes, inside a word too where a word is wider than the field, and the field grows
    // with it. The placeholder wraps the same way. A text field holds one line, so with a search
    // field it has no effect, and a debug run says so.
    'truncate' => true,
    // Free input, after the WAI-ARIA editable combobox with list autocomplete: the text in the field
    // is the value. `wire:model` binds the text, `required` checks it, `name` submits it, and the
    // caller's `autocomplete` token stays on the field, so a browser can fill an address into it.
    // A suggestion fills the field and says which one it was with `wirekit:combobox-choose`. For an
    // address, a name or anything else a list cannot hold in full. Implies `searchable`.
    'freeInput' => false,
    // `false` hides the clear button. The default is true, because for most lists "none of
    // them" is a real answer a reader must be able to give back. It is not one everywhere: a
    // control whose value is a precondition for the field around it -- the country in a phone
    // number, which is what assembles the E.164 -- ends up in a state where the reader sees a
    // number on screen and the form submits nothing. That is the exact failure the surrounding
    // component is usually built to prevent, so it has to be able to say no.
    'clearable' => true,
    // `??` rather than a `config(…, 'Select…')` fallback, and the difference is the
    // whole point: a config default holds one string for every locale, so a literal in
    // that second argument would be unreachable to a translated app, whose only escape
    // would be publishing the config, which freezes the wording again. The seam survives
    // (an app may still pin its own word), and an untouched default resolves through the
    // catalog, as it does in multi-select.
    'placeholder' => config('wirekit.components.combobox.placeholder') ?? __('wirekit::Select…'),
    'disabled' => false,
    'error' => null,
    // `hint`, as every sibling control carries it. Undeclared, `hint="Start typing to search"`
    // would land on the wrapper div as a stray HTML attribute: never displayed, never announced,
    // and never reported, because Blade folds an undeclared prop into the attribute bag without
    // complaint.
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    // Accessible name for the combobox. Mirrors select / multi-select: a visible
    // `label` renders an associated x-wirekit::label (for={comboId}); `hideLabel`
    // keeps it in the DOM for assistive tech but visually hidden (compact
    // toolbar / header fields); `ariaLabel` sets aria-label directly on the
    // role="combobox" input for the label-less case. All default to no label at
    // all.
    'label' => null,
    'hideLabel' => false,
    'ariaLabel' => null,
    // Search on the server instead of in the browser, for a list too long to render into the
    // page. The typed text is sent as a `search-change` event with `{ value }` once it settles,
    // and `options` are the results the application renders for it. The choice keeps its label
    // after the results move on. Needs the search field, so it does nothing with `searchable`
    // off.
    'server' => false,
    // Characters before the text is sent. Shorter text sends an empty value, once.
    'searchMinLength' => config('wirekit.components.combobox.search-min-length', 2),
    // Milliseconds of quiet before the text is sent: one request per settled search rather
    // than one per character. 0 sends at once, for an application that throttles on its side.
    'searchDebounce' => config('wirekit.components.combobox.search-debounce', 300),
    // The application cut its results at a limit. The list then says there are more.
    'truncated' => false,
    // A line under the suggestions naming their source, as the license of their data may require:
    // "© OpenStreetMap contributors" for suggestions from OpenStreetMap.
    'attribution' => null,
    // What the field says when there is nothing to choose, as on `select`: the sentence, where the
    // missing record is created (a link after it; null for a reader who may not create one), the
    // link's text ("Create one" without it), and whether the link moves with `wire:navigate`. Set,
    // the combobox is disabled while there is nothing to choose and names the sentence in its
    // aria-describedby. The `empty` slot replaces the sentence and the link.
    'emptyText' => null,
    'emptyHref' => null,
    'emptyAction' => null,
    'emptyNavigate' => false,
    // That there is nothing to choose. A list from `options` says it by holding no option; a server
    // search starts every list empty, so there the application says it.
    'nothingToChoose' => false,
    // Whether the list waits out of the page until it is first needed: the pointer or the focus on
    // the field, or the list opening. The default comes from the configuration
    // (`components.combobox.lazy`).
    'lazy' => config('wirekit.components.combobox.lazy', false),
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // A list where the control takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and read as no value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'combobox');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('combobox', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('combobox', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['@focus', '@input', '@keydown.arrow-down.prevent', '@keydown.arrow-up.prevent', '@keydown.home.prevent', '@keydown.end.prevent', '@keydown.enter.prevent', '@keydown.escape', '@keydown.tab']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $disabled = BooleanProp::from($disabled, false, 'combobox', 'disabled');
    // `readonly` is the field's attribute, not a prop, and it reaches the text field as written. A
    // read-only field keeps its value and the focus, and nothing opens, chooses or clears it.
    $readonly = $attributes->has('readonly') && ! BooleanProp::isFalse($attributes->get('readonly'));
    $hideLabel = BooleanProp::from($hideLabel, false, 'combobox', 'hideLabel');
    $freeInput = BooleanProp::from($freeInput, false, 'combobox', 'freeInput');
    // Free text needs the text field; a select-only trigger takes no typing.
    $searchable = BooleanProp::from($searchable, true, 'combobox', 'searchable') || $freeInput;
    $clearable = BooleanProp::from($clearable, true, 'combobox', 'clearable');
    $truncate = BooleanProp::from($truncate, true, 'combobox', 'truncate');
    // Only a select-only trigger can wrap.
    $wraps = ! $truncate && ! $searchable;

    if (! $truncate && $searchable && config('app.debug')) {
        logger()->debug('WireKit combobox: `truncate` is read only with `searchable` off, so `:truncate="false"` does nothing on a text field, which holds one line.');
    }
    $server = BooleanProp::from($server, false, 'combobox', 'server') && $searchable;
    $truncated = BooleanProp::from($truncated, false, 'combobox', 'truncated');
    $emptyNavigate = BooleanProp::from($emptyNavigate, false, 'combobox', 'emptyNavigate');
    $nothingToChoose = BooleanProp::from($nothingToChoose, false, 'combobox', 'nothingToChoose');
    $searchMinLength = max(1, \Pushery\WireKit\Support\NumericProp::int($searchMinLength, 0, 'combobox', 'searchMinLength'));
    $searchDebounce = max(0, \Pushery\WireKit\Support\NumericProp::int($searchDebounce, 0, 'combobox', 'searchDebounce'));

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the combobox takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'combobox', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);


    // Combobox = searchable select. Follows WAI-ARIA 1.2 combobox pattern:
    //   https://www.w3.org/WAI/ARIA/apg/patterns/combobox/
    // Key behavior: user types to filter options, uses arrow keys to navigate
    // the filtered list, Enter to select, Escape to close.
    // Stable across re-renders. The listbox teleports to #wk-overlay-root, so it sits
    // outside the subtree Livewire morphs: a fresh id per render would update the input's
    // aria-controls while the panel still in the document carries the id from the render
    // before it, and combobox.js freezes _listId/_inputId at init and resolves them with
    // getElementById, so after one round trip _place() would resolve null and position
    // nothing. `dropdown` keys its panel the same way; its comment carries the full
    // reasoning.
    $comboId = \Pushery\WireKit\Support\DomId::unique(
        $id ?? ($name ? 'wk-combobox-'.$name : null),
        'wk-combobox-'
    );
    $listId = $comboId . '-list';
    $errorId = $comboId . '-error';

    // Normalize options: accept ['key' => 'label'] assoc or list of
    // ['value' => .., 'label' => .., 'disabled' => bool] or plain strings.
    // The `disabled` flag (default false) renders the option visually
    // dimmed + not-allowed cursor and prevents click + keyboard activation.
    // A group is an array value with neither a 'label' nor a 'value' key — i.e.
    // a nested map of sub-options (mirrors <x-wirekit::select>: `['Europe' =>
    // ['de' => 'Germany', ...]]`). The extra `value`-key guard keeps the legacy
    // single-option shape `['value' => 'x']` (no label) working as an option.
    // Grouped options carry a `group` key; ungrouped options omit it.
    //
    // An array option may also carry a medium (`icon`, `image`, `avatar` or `flag`), a `description`,
    // `keywords` and a `selectedLabel`. OptionMedia validates them and adds only the keys an
    // option uses, so an option without them normalizes to its value and label alone.
    //
    // A list is decided by the array, never by one key: keys 0, 1, 2 … in order, and within a
    // group by that group's own array. PHP turns a numeric string key into an integer, so
    // deciding by the key's type would read `[31 => 'Rain jacket']` and every
    // `pluck('name', 'id')` as a list and submit the names instead of the ids.
    $normalizeOption = function ($key, $opt, bool $inList) {
        if (is_array($opt)) {
            $value = (string) ($opt['value'] ?? $key);
            $label = (string) ($opt['label'] ?? $opt['value'] ?? $key);

            // `data` travels with the option to the page, for `wirekit:combobox-choose` to hand over:
            // the parts of an address a suggestion stands for, for instance.
            return [
                'value' => $value,
                'label' => $label,
                // A switch, read as a switch prop is: the text `false`, `no` and `off` leave it open.
                'disabled' => BooleanProp::from($opt['disabled'] ?? false),
            ] + \Pushery\WireKit\Support\OptionMedia::fields('combobox', $opt, $value, $label)
                + (isset($opt['data']) && is_array($opt['data']) ? ['data' => $opt['data']] : []);
        }

        return $inList
            ? ['value' => (string) $opt, 'label' => (string) $opt, 'disabled' => false]
            : ['value' => (string) $key, 'label' => (string) $opt, 'disabled' => false];
    };

    $normalized = [];
    $options = \Pushery\WireKit\Support\ListProp::records($options, 'combobox', 'options');
    $optionsAreAList = array_is_list(collect($options)->all());
    foreach ($options as $key => $opt) {
        $isGroup = is_array($opt) && ! array_key_exists('label', $opt) && ! array_key_exists('value', $opt);
        if ($isGroup) {
            $groupIsAList = array_is_list($opt);
            foreach ($opt as $subKey => $subOpt) {
                $entry = $normalizeOption($subKey, $subOpt, $groupIsAList);
                $entry['group'] = (string) $key;
                $normalized[] = $entry;
            }
        } else {
            $entry = $normalizeOption($key, $opt, $optionsAreAList);
            if (is_array($opt) && ! empty($opt['group'])) {
                $entry['group'] = (string) $opt['group'];
            }
            $normalized[] = $entry;
        }
    }

    // Nothing to choose: the sentence or the `empty` slot, and a list with no option or the
    // application's word. The combobox is then disabled, and the sentence takes the hint's place,
    // because a hint says how to choose. A link to a fragment of the page never takes
    // `wire:navigate`, which would fetch the page instead of scrolling to it.
    $emptyNavigates = $emptyNavigate && ! str_starts_with((string) $emptyHref, '#');
    $showEmpty = (filled($emptyText) || \Pushery\WireKit\Support\SlotContent::given($empty ?? null))
        && ($nothingToChoose || (! $server && $normalized === []));

    if ($showEmpty) {
        $disabled = true;
    }

    $hasGroups = false;
    foreach ($normalized as $o) {
        if (! empty($o['group'])) {
            $hasGroups = true;
            break;
        }
    }

    // A server search draws its list with the grouped template whatever this render carries. Its
    // options change with every render, and the template is chosen here: a render that brought a
    // group or took it away swapped one template for the other under a list Alpine had built from
    // the first, and the hits of the next search were not drawn. The grouped template draws an
    // ungrouped list as one group without a heading.
    $groupedList = $hasGroups || $server;

    // Icons in options are drawn once, as symbols, and each row points at one. The rows are
    // stamped out by Alpine and cannot render a Blade icon themselves; IconSprite has the
    // measurements behind choosing this over the alternatives.
    [$normalized, $iconSprite] = \Pushery\WireKit\Support\IconSprite::attach($normalized, $comboId);
    // A flag is a code until here and a URL from here on, resolved against the optional flags
    // package the way the flag component resolves it.
    $normalized = \Pushery\WireKit\Support\FlagPackage::attach($normalized);
    $optionUses = \Pushery\WireKit\Support\OptionMedia::uses($normalized);
    // A server search learns what its rows carry only from results that have not arrived yet,
    // so it draws every row the rich way: a medium and a description appear per row, and a row
    // without them looks exactly like a plain one.
    if ($server) {
        $optionUses = ['media' => true, 'descriptions' => true];
    }
    $richRows = $optionUses['media'] || $optionUses['descriptions'];
    // An option in another language than the page names it on its row (WCAG 3.1.2). The binding
    // is only written when some option has a `lang`, or the server sends the rows, so every
    // other list carries none.
    $optionsCarryLang = $server || collect($normalized)->contains(static fn (array $option): bool => isset($option['lang']));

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
        $serverOptions = \Pushery\WireKit\Support\AlpinePayload::json(['options' => $normalized, 'truncated' => $truncated]);
    }

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    // The bag read is guarded on the name, exactly as field.blade.php does.
    // `MessageBag::has(null)` falls through to `any()`, so an unguarded read
    // makes a combobox with no `name` report itself invalid the moment any
    // unrelated field on the page fails validation — a red border and an
    // `aria-invalid` on a control nobody validated.
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf($name, $attributes);
    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errorName ? ($errors ?? null) : null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // The paragraph and the idref pointing at it move together. `$hasError` can
    // be true with nothing to say (`error=""` plus a bag hit), and a described-by
    // resolving to an empty element announces the control as invalid without
    // saying why — a WCAG 3.3.1 failure the markup looks fine in.
    $showsError = $hasError && $errorMessage;

    // Accessible name resolution. A visible label associates via <label for>
    // (label wins, no aria-label needed). Otherwise fall back to the ariaLabel
    // prop, then a caller-passed aria-label attribute — applied to the visible
    // role="combobox" input (the labelable control), never the roleless wrapper.
    $callerAriaLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    $resolvedAriaLabel = $ariaLabel !== null ? \Pushery\WireKit\Support\SlotContent::textOf($ariaLabel) : $callerAriaLabel;

    // Inside a labeled field with no name of its own, the field's label names the control: by
    // `for` when it is the search input, by reference when it is the select-only trigger, a div
    // (Support\FieldControl). The returned id names the list as well.
    $fieldLabelId = ! $label && ! filled($resolvedAriaLabel) && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel($searchable ? $comboId : null)
        : null;

    // Merge a caller aria-describedby with our own error target into one attribute on
    // the input, so a caller description reaches the labelable control and
    // never collides with the error id as two attributes.
    // The hint describes the control only while no error does — an error supersedes it, the
    // same precedence input.blade.php uses, so the reader is never pointed at two messages.
    $hintId = $comboId.'-hint';
    $showsHint = $hint !== null && $hint !== '' && ! $showsError && ! $showEmpty;
    $emptyId = $comboId.'-empty';

    // The sentence about nothing to choose first, then the error or the hint.
    $ownDescribedBy = trim(($showEmpty ? $emptyId : '').' '.($showsError ? $errorId : ($showsHint ? $hintId : '')));
    $ownDescribedBy = $ownDescribedBy !== '' ? $ownDescribedBy : null;
    $callerDescribedBy = $attributes->get('aria-describedby');
    $describedBy = trim(((string) ($ownDescribedBy ?? '')).' '.((string) ($callerDescribedBy ?? '')));
    $describedBy = $describedBy !== '' ? $describedBy : null;
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $comboId.'-help' : null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $comboId, $hint !== null && $hint !== '' ? $hintId : null, $helpId ?? null);
    // A required `field` around this control hides its asterisk from assistive technology, so
    // the control says it, with `aria-required` and never the browser's own check
    // (Support\FieldControl::requiredBy()).
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, (bool) $attributes->get('required', false));
    $describedBy = trim(($describedBy ?? '').' '.($helpId ?? ''));
    // `required` stays in the bag, read rather than consumed (see the label below). It is checked
    // against the choice through a stand-in, not on the search field, where typed text that is no
    // option would satisfy it; a combobox found empty says so under the field (partials/required-message),
    // unless the server's own message already stands there.
    $required = (bool) $attributes->get('required', false);
    // With free input the text is the value, and the field itself is required: the browser checks
    // it and says so, as on any text field.
    $requiredMessageId = $required && ! $hasError && ! $freeInput ? $comboId.'-required' : null;
    $describedBy = trim(($describedBy ?? '').' '.($requiredMessageId ?? ''));
    $describedBy = $describedBy !== '' ? $describedBy : null;

    // Sizing.
    $heightClasses = match ($size) {
        'sm' => 'h-[var(--size-wk-sm)] text-[length:var(--text-wk-sm)]',
        'lg' => 'h-[var(--size-wk-lg)] text-[length:var(--text-wk-lg)]',
        default => 'h-[var(--size-wk-md)] text-[length:var(--text-wk-md)]',
    };

    // Where the parts drawn on the field stand: in its middle, and on a wrapping trigger in the
    // middle of its first line.
    $partsTop = 'top-1/2';

    // A wrapping trigger takes its size as the smallest height and grows with its lines. Its padding
    // puts one line in the middle of that height, so the first line stands where the only one does.
    // On a touch surface the height is the larger of the size and the floor the box around the field
    // names (`data-wk-combobox-wraps`, dist/wirekit.css).
    if ($wraps) {
        [$heightClasses, $partsTop] = match ($size) {
            'sm' => [
                'min-h-[var(--size-wk-sm)] py-[max(0px,calc((max(var(--size-wk-sm),var(--wk-combobox-floor,0px))-1lh)/2-var(--border-wk-width)))] text-[length:var(--text-wk-sm)]',
                'top-[calc(max(var(--size-wk-sm),var(--wk-combobox-floor,0px))/2)]',
            ],
            'lg' => [
                'min-h-[var(--size-wk-lg)] py-[max(0px,calc((max(var(--size-wk-lg),var(--wk-combobox-floor,0px))-1lh)/2-var(--border-wk-width)))] text-[length:var(--text-wk-lg)]',
                'top-[calc(max(var(--size-wk-lg),var(--wk-combobox-floor,0px))/2)]',
            ],
            default => [
                'min-h-[var(--size-wk-md)] py-[max(0px,calc((max(var(--size-wk-md),var(--wk-combobox-floor,0px))-1lh)/2-var(--border-wk-width)))] text-[length:var(--text-wk-md)]',
                'top-[calc(max(var(--size-wk-md),var(--wk-combobox-floor,0px))/2)]',
            ],
        };
    }

    // The text of a select-only trigger, its chosen value and its placeholder: one line cut with
    // an ellipsis, or with `truncate` off as many lines as it takes, a word wider than the field
    // broken too.
    $triggerTextClasses = $wraps ? 'block min-w-0 whitespace-normal [overflow-wrap:anywhere]' : 'block min-w-0 truncate';

    // What the script reads as a choice (`selected`, or the typed text with free input), so the room
    // for the clear button stands before the script starts exactly where the button will show. The
    // bound expression is the one that shows the button.
    $choiceExpression = $freeInput ? 'query' : 'selected';
    $hasChoice = $freeInput ? $value !== null && $value !== '' : ! in_array($value, [null, '', 0, 0.0, false], true);

    // Option-row sizing — scales the dropdown with `size` so the open panel
    // matches its trigger (a `lg` combobox with `sm`-sized options would read as
    // a mismatch). Text size mirrors the trigger; padding scales with it.
    $optionRowClasses = match ($size) {
        'sm' => 'p-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-sm)]',
        'lg' => 'p-[var(--padding-wk-y-md)] text-[length:var(--text-wk-lg)]',
        default => 'p-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-md)]',
    };

    // Every row lays its parts out in a line, so the check of the chosen option sits at the end
    // whatever the label holds, and a row with a medium or a description keeps the same layout.
    $optionRowClasses .= ' flex items-center gap-[var(--gap-wk-sm)]';

    // The chosen option shows what `aria-selected` says: a check at the end of its row. The row's
    // tint follows the highlight, which the keyboard and the pointer move, so without the check
    // the chosen option would look like every other one once the list is open. The check is ink,
    // so it holds in grayscale and in forced colors.
    $optionCheckClasses = WireKit::resolveClasses('combobox', 'option-check', 'h-4 w-4 shrink-0', $scope);

    // Media and description sizes follow `size` the way the row text does. In the field the
    // medium is one step smaller than in the list, because the field is a single line of text.
    [$rowMediaBox, $rowMediaIcon, $fieldMediaBox, $fieldMediaIcon, $mediaInitials, $descriptionText] = match ($size) {
        'sm' => ['size-5', 'size-4', 'size-4', 'size-3.5', 'text-[length:var(--text-wk-2xs)]', 'text-[length:var(--text-wk-2xs)]'],
        'lg' => ['size-7', 'size-5', 'size-6', 'size-5', 'text-[length:var(--text-wk-xs)]', 'text-[length:var(--text-wk-sm)]'],
        default => ['size-6', 'size-5', 'size-5', 'size-4', 'text-[length:var(--text-wk-2xs)]', 'text-[length:var(--text-wk-xs)]'],
    };

    // Room for the chosen option's medium at the start of the field: the field's own inline
    // padding, the medium, and the gap a row puts between its medium and its label.
    $fieldMediaPadding = match ($size) {
        'sm' => 'ps-[calc(var(--padding-wk-x-md)+--spacing(4)+var(--gap-wk-sm))]',
        'lg' => 'ps-[calc(var(--padding-wk-x-md)+--spacing(6)+var(--gap-wk-sm))]',
        default => 'ps-[calc(var(--padding-wk-x-md)+--spacing(5)+var(--gap-wk-sm))]',
    };

    // Text input styling — identical to other form controls for visual cohesion.
    $inputClasses = WireKit::resolveClasses('combobox', 'input', implode(' ', [
        'w-full',
        'px-[var(--padding-wk-x-md)]',
        // Logical, like the chevron and the clear button it makes room for: the chosen option's
        // medium sits at the start, and a physical side here would put the two on one side in a
        // document that reads from the right.
        'pe-[var(--size-wk-md)]',
        'bg-[var(--color-wk-bg-input)]',
        'text-[color:var(--color-wk-text)]',
        'placeholder:text-[color:var(--color-wk-text-placeholder)]',
        'border-[length:var(--border-wk-width)]',
        // The state decides the border and the ring's color together: a field with an error keeps
        // its error border while it has the focus and draws its ring in the danger text color, and
        // the border that marks a focused field, in the accent's text color, belongs to the field
        // at rest, as the hover border of an input does.
        $hasError
            ? 'border-[var(--color-wk-border-error)] focus-visible:ring-[var(--color-wk-danger-text)]'
            : 'border-[var(--color-wk-border-strong)] focus-visible:ring-[var(--color-wk-ring)] focus:border-[var(--color-wk-accent-text)]',
        'rounded-[var(--radius-wk-md)]',
        'focus:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        // A field marked `aria-invalid="true"` from outside, by a page that writes one message for
        // several fields, draws the colors of `error` without a message of its own, also while it
        // has the focus: these come after the focus colors in the stylesheet.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        // A label wider than the field is cut MID-CHARACTER without this, because an input
        // defaults to `text-overflow: clip`: a narrow country picker would read "Germany (+"
        // with the clear button hard against it, which looks like a bug in the component rather
        // than a field that is simply too narrow for its longest option.
        //
        // It costs nothing at any comfortable width, and the value is still fully readable: the
        // input scrolls to the caret as soon as it is focused.
        'text-ellipsis',
        $heightClasses,
    ]), $scope);

    // The select-only trigger is a `div`, so it takes the field's classes plus what a text field
    // gets for free: its contents laid out in a line, the pointer, and a disabled look that reads
    // `aria-disabled`, since a `div` has no `disabled` state for the `disabled:` variant to see.
    $triggerClasses = $inputClasses.' flex items-center text-start cursor-pointer select-none aria-disabled:cursor-not-allowed aria-disabled:opacity-[var(--opacity-wk-disabled)]';

    // What the field shows before Alpine starts, from the same option list the factory gets, so a
    // page that has not booted yet does not show the placeholder over a real choice: the chosen
    // option's text, on the select-only trigger and in the search field alike. With free input the
    // value is the text itself, and the field is what the form sends.
    $initialText = '';
    if ($value !== null) {
        if ($freeInput) {
            $initialText = (string) $value;
        } else {
            foreach ($normalized as $option) {
                if ($option['value'] === (string) $value) {
                    $initialText = $option['selectedLabel'] ?? $option['label'];
                    break;
                }
            }
        }
    }

    // A chosen option may show a shorter `selectedLabel` in the field, such as "+49" for
    // "Germany (+49)". The field's text is what a screen reader reads as its value, so while the
    // short text shows, the option's full label joins the field's accessible name through a hidden
    // element the factory keeps current (`chosenName`). The name is then built by reference: the
    // field's own name first, the full label after it. A caller's own `aria-labelledby` stays as
    // it is, and a field with no name of its own gets none from the choice alone.
    $shortLabels = ! $freeInput && ($server || collect($normalized)->contains(fn (array $option): bool => filled($option['selectedLabel'] ?? null)));
    $chosenNameId = $comboId.'-chosen';
    $initialChosenName = '';
    if ($shortLabels && $value !== null) {
        foreach ($normalized as $option) {
            if ($option['value'] === (string) $value) {
                if (filled($option['selectedLabel'] ?? null) && $option['selectedLabel'] !== $option['label']) {
                    $initialChosenName = $option['label'];
                }
                break;
            }
        }
    }
    $ownNameId = match (true) {
        (bool) $label => $comboId.'-label',
        filled($fieldLabelId) => $fieldLabelId,
        filled($resolvedAriaLabel) => $comboId.'-name',
        default => null,
    };
    $nameIds = $shortLabels && $ownNameId !== null && ! $attributes->has('aria-labelledby')
        ? $ownNameId.' '.$chosenNameId
        : null;

    // One placement vocabulary for every overlay that opens against a trigger.
    $placement = WireKit::validateProp('combobox', 'placement', (string) $placement, \Pushery\WireKit\Support\FloatingPlacement::ALL);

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
            WireKit::validateProp('combobox', 'panelWidth', $panelWidth, ['trigger', 'auto', 'a CSS length such as 20rem']);
            $panelWidth = 'trigger';
        }
    }

    // Options list — dropdown panel.
    // list-none removes browser-default bullet points from the <ul>.
    $listClasses = 'wk-scrollbar '.WireKit::resolveClasses('combobox', 'list', implode(' ', [
        'fixed z-[var(--z-wk-dropdown)]',  // fixed escapes a clipping card; width + height come from _place()
        'list-none',
        'max-h-60 overflow-auto',
        // `[overflow-wrap:anywhere]` lets an option name with no space or hyphen break inside the
        // word instead of widening its row past the panel. The panel takes its width from the field,
        // so a repository name with underscores would scroll the whole list sideways, and on a phone
        // the name could only be read by scrolling. It sits on the panel rather than the row so group
        // headings, descriptions and the empty state inherit it, and it is `anywhere` rather than
        // `break-word` because only `anywhere` lowers the min-content width. A space still wins
        // wherever there is one.
        '[overflow-wrap:anywhere]',
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border)]',
        'rounded-[var(--radius-wk-md)]',
        'shadow-[var(--shadow-wk-md)]',
        'py-[var(--padding-wk-y-xs)]',
        $panelWidth === 'auto' ? 'w-max' : '',
    ]), $scope);

    // Empty-state row shares the option-row sizing so "No results" scales with
    // the combobox like the options do.
    $emptyRowClasses = $optionRowClasses;
@endphp

{{-- Alpine state: `query` mirrors the text input, `open` controls visibility,
     `selected` holds the chosen option value, `highlight` tracks keyboard focus
     index within the *filtered* list. --}}
{{-- Single always-present root wrapper (mirrors <x-wirekit::select>). The label,
     when set, associates with the combobox input via `for={comboId}`; without a
     label the wrapper is a layout-neutral div (space-y-1.5 applies no margin to a
     single child, so no visual change). A single stable root keeps the anonymous
     component's $attributes / $component scope intact. --}}
@php
    // The clear button says which field it empties, so a form with several comboboxes does not
    // offer several buttons called "Clear selection". The field's name comes the way the field
    // itself is named: its label, its `aria-label`, then the label of the field around it.
    // Without any of them the bare wording stands.
    $clearLabelText = \Pushery\WireKit\Support\SlotContent::textOf($label);
    if ($clearLabelText === '' && filled($resolvedAriaLabel)) {
        $clearLabelText = trim((string) $resolvedAriaLabel);
    }
    if ($clearLabelText === '' && $wkField instanceof \Pushery\WireKit\Support\FieldControl) {
        $clearLabelText = trim($wkField->labelText());
    }
    $clearSelectionLabel = $clearLabelText !== ''
        ? __('wirekit::Clear :label', ['label' => $clearLabelText])
        : __('wirekit::Clear selection');

    // The optimistic layer nests inside this component, and the direction is not
    // interchangeable: a nested Alpine component's method reads and writes its
    // parent's properties through `this`, never the other way around. So it has
    // to be the child to reach `selected`, and the options have to be inside it
    // to reach its `run()`.
    //
    // `after: '_syncQuery'` is what makes the rollback readable. The field shows
    // the chosen option's label, and after an undo it must show the previous
    // one's — an option nobody clicked, so it can only come from the value.
    // Free input has no choice to send: the text is the value, and it travels with the form or the
    // model like any field's, so it takes no optimistic layer.
    $optimisticConfig = ($optimistic === null || $disabled || $freeInput) ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'selected',
        'after' => '_syncQuery',
        // The field's own error region. Without it the layer's generic "Could not save"
        // is the only thing a listener hears, and it beats the specific message the server
        // sent — the whole point of the arbitration is that a specific message wins, and it
        // cannot run against a region nobody pointed at.
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($errorId),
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

    // A caller's `x-ref` belongs to the caller's component. The field sits in a root of ours,
    // which would take it, and it already carries our own `x-ref`, which a parser keeps over a
    // second one. The name moves to `x-wk-ref`, which registers the field on the root above
    // `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');
    // A caller's `form` stays on the visible field, where Enter then submits the form it joined,
    // and goes to the hidden field this component submits as well (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);

    // The root fills its container. A width in the caller's `class` replaces its `w-full` through
    // `UtilityClasses::yieldToCaller()`, and the search field inside fills the root at whatever
    // width it takes.
    $rootClasses = 'relative w-full';

    // A lazy combobox holds the teleports of its list and of its empty state in one template of
    // its own, which the browser keeps out of the page until the factory builds them
    // (utils/lazy-panel.js). The template stands among the children of the element the panels
    // stood in: the root, or the optimistic layer inside it, which names itself to the render hook.
    // The field names the list with `aria-controls` once the list is built, through a binding a
    // Livewire update keeps. The wrapper is an echo, since a conditional around a tag's two ends
    // would leave Livewire's markers inside the template.
    $lazy = BooleanProp::from($lazy, BooleanProp::from(config('wirekit.components.combobox.lazy', false)), 'combobox', 'lazy');
    $lazyPanelOpen = $lazy ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazy ? new \Illuminate\Support\HtmlString('</template>') : '';

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($hasError) {
        $attributes = $attributes->except('aria-invalid');
    }

    // A field the page marks `aria-invalid` carries the mark with its attributes, and the binding of
    // a required message keeps it as its answer where it has no message to give, so Alpine does not
    // take it off as it starts.
    $pageInvalid = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-invalid');
    $pageInvalid = $pageInvalid === true ? 'true' : (is_string($pageInvalid) && $pageInvalid !== '' ? $pageInvalid : null);
@endphp

{{-- `wk-combobox` is a marker with no rules of its own. The reduced-motion clamp matches a `wk-` class
     token and its descendants, and this root is the first element above the chevrons to carry one:
     `wk-field` sits on the input, beside them, where the clamp never reaches them. --}}
<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif class="wk-combobox space-y-1.5 min-w-0" @if($callerRef !== '') data-wk-ref-scope @endif>
    @if($label)
        {{-- The asterisk flag is read from the bag rather than declared as a prop, deliberately:
             declaring it would pull `required` out of the bag, and the bag is what carries the
             attribute to the native control below. A bare `required` lands in the bag as
             `true`, so this reads it without consuming it. --}}
        @if($searchable)
            {{-- The id is for the list, which a label cannot name by `for`. --}}
            <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name ?? $comboId" :for="$comboId" :id="$comboId.'-label'" :required="(bool) $attributes->get('required', false)" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
        @else
            {{-- A `div` is not a labelable element, so `for` would point at nothing: the trigger
                 takes its name from this label through `aria-labelledby` instead. --}}
            <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name ?? $comboId" :id="$comboId.'-label'" :required="(bool) $attributes->get('required', false)" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
        @endif
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track in a row that lines its fields up, held so that the field stays on
             the middle one. A hidden label is out of the flow and holds nothing. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif
<div
    {{-- In a row that lines its fields up, this element spans the control track and the message
         track and hands one to each of its children, the field and the element of its messages, so
         both stay inside the script's scope. --}}
    @if($inAlignedRow) data-wk-field-body @endif
    @if($lazy && ! $optimisticConfig) data-wk-lazy-panel-host @endif
    {{-- The value and the options travel on attributes of their own, so `x-data` renders the
         same on every update: a morph that changed it would have Alpine reset the component to
         the new expression and initialize it again, dropping the open list and the reader's
         typing. The factory reads both once and follows Livewire's later renders of them. In
         server mode the options are the search results on `data-wk-server-options`. --}}
    x-data="wirekitCombobox({ listId: {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }}, emptyId: {{ \Pushery\WireKit\Support\AlpinePayload::string($listId.'-empty') }}, inputId: {{ \Pushery\WireKit\Support\AlpinePayload::string($comboId) }}, placement: {{ \Pushery\WireKit\Support\AlpinePayload::string($placement) }}, panelWidth: {{ \Pushery\WireKit\Support\AlpinePayload::string($panelWidth) }}{{ $searchable ? '' : ', searchable: false' }}{{ $freeInput ? ', freeInput: true' : '' }}{{ $serverConfig }} })"
    data-wk-server-value="{{ \Pushery\WireKit\Support\AlpinePayload::json($value) }}"
    @if($serverOptions !== null) data-wk-server-options="{{ $serverOptions }}" @else data-wk-options="{{ \Pushery\WireKit\Support\AlpinePayload::json($normalized) }}" @endif
    @click.outside="closeOutside($event)"
    {{-- The chosen option, exposed by name so a binding on the component tag reaches
         the selection rather than the search field: the bag below is routed to the
         role="combobox" input, which already carries `x-model="query"`, so without this
         `wire:model` would bind the typed text and the server would receive three letters
         rather than the option behind them. `wire:model` compiles to `x-model`, and
         `x-modelable` is what lets a non-input element answer it. --}}
    x-modelable="{{ $freeInput ? 'query' : 'selected' }}"
    {{-- `x-model` is routed here too, and for the same reason: `x-modelable` above is what
         answers it, and a hand-written one is how a parent component embeds this control. Left
         to the bag below it would land on the search input beside its built-in `x-model="query"` --
         two `x-model` attributes on one tag, where the browser keeps the first and the caller's
         is dropped without a word. `x-modelable` is excluded: a caller may not redirect the seam. --}}
    {{ \Pushery\WireKit\Support\CallerModel::aroundRoot($attributes->whereStartsWith(['wire:model', 'x-model'])->whereDoesntStartWith('x-modelable')) }}
    {{-- The roleless wrapper otherwise carries only layout — every caller attribute
         (aria-describedby, data-*, required, …) is routed to the role="combobox" input
         below, never left stranded on this <div>. `autocomplete` is the exception: the
         search field keeps it off. --}}
    {{-- `class` as well as `style`, as `slider` does. The input below excludes `class` from its
         own bag, so without it here `<x-wirekit::combobox class="max-w-[10rem]">` would reach the
         markup nowhere at all and size nothing. --}}
    {{ $attributes->only(['class', 'style'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$rootClasses])) }}
>
    @if($optimisticConfig)
        {{-- `display: contents` — this element's `relative` is the containing
             block the listbox is positioned against, and a real box here would
             move the panel. --}}
        <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents" @if($lazy) data-wk-lazy-panel-host @endif>
    @endif

    {{-- The field, the value it sends and what is drawn on it stand in a box of their own, so
         `top-1/2` on the medium, the clear button and the chevron measures the field alone. The root
         goes on to hold the hint, the error and the empty state, and centered on the root they would
         stand lower by half of whatever is written under the field. --}}
    {{-- In a row that lines its fields up, the field keeps below it the space `space-y-1.5` keeps
         below the field of an `input`, so a row of comboboxes sets its messages as far below the
         fields as a row of inputs does. --}}
    <div @class(['relative', 'mb-1.5' => $inAlignedRow]) @if($wraps) data-wk-combobox-wraps @endif @if($lazy) x-on:pointerenter="preparePanel()" x-on:focusin="preparePanel()" @endif>
    {{-- Hidden input holding the selected *value* for form submission. With free input the text field
         below carries the name itself, since its text is the value. --}}
    @if($name && ! $freeInput)
        {{-- Static value as well as the bound one: the field is empty until Alpine
             boots, and a form submitted in that window sends nothing while the
             visible control already shows the value. Both come from the same PHP
             expression that feeds the factory, so they cannot drift. --}}
        {{-- A disabled field is left out of the form data, as a native one is. --}}
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" :value="submittedValue" @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif />
    @endif
    {{-- The browser validates no hidden field, so a required combobox checks its choice through a
         stand-in of its own. --}}
    @if($required && ! $freeInput)
        @include('wirekit::components.partials.required-check', ['requiredFormOwner' => $formOwner, 'requiredDisabled' => $disabled || $readonly])
    @endif

    @if($searchable)
    {{-- Visible text input — role=combobox + aria-expanded + aria-controls
         satisfies the WAI-ARIA 1.2 combobox pattern. --}}
    <input
        {{-- Key presses of an input method composing text stop here, before the keys below (utils/ime.js). --}}
        x-wk-ime
        type="text"
        x-ref="cbxInput"
        id="{{ $comboId }}"
        @unless($attributes->has('role')) role="combobox" @endunless
        aria-expanded="false"
        :aria-expanded="isOpen"
        @if($lazy) :aria-controls="_listBuilt ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} : null" @else aria-controls="{{ $listId }}" @endif
        :aria-activedescendant="isOpen && filtered[highlight] ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + highlight : null"
        aria-autocomplete="list"
        placeholder="{{ \Pushery\WireKit\Support\SlotContent::textOf($placeholder) }}"
        {{-- The text the factory seeds `query` with, there before it starts. `x-model` takes the
             field over once it does. --}}
        @if($initialText !== '') value="{{ $initialText }}" @endif
        {{-- With free input the caller's token stays, so a browser can fill an address or a name in
             and the purpose of the field can be read (WCAG 1.3.5). The suggestions of this field
             open only while it has some for what was typed, never on focus, where a browser opens
             its own. --}}
        autocomplete="{{ $freeInput && filled($attributes->get('autocomplete')) ? $attributes->get('autocomplete') : 'off' }}"
        @if($freeInput && $name) name="{{ $name }}" @endif
        x-model="query"
        @unless($freeInput) @focus="openOnFocus()" @endunless
        @input="openAndReset()"
        @keydown.arrow-down.prevent="openAndMove(1)"
        @keydown.arrow-up.prevent="moveHighlight(-1)"
        {{-- With free input Home and End move the caret in the text, as in any text field. --}}
        @unless($freeInput)
            @keydown.home.prevent="openAtFirst()"
            @keydown.end.prevent="openAtLast()"
        @endunless
        {{-- runIf, not run: Enter can fire with nothing highlighted, and on a closed
             list it only opens it, and `run(undefined)` would send the server a value
             nobody chose and then roll back from it. --}}
        @if($freeInput)
            {{-- Enter takes the suggestion the arrow keys reached, and otherwise leaves the key to the
                 form, which a text field submits. --}}
            @keydown.enter="freeEnter($event)"
        @else
            @keydown.enter.prevent="{{ $optimisticConfig ? 'runIf(enterValue())' : 'enterKey()' }}"
        @endif
        @keydown.escape="escapeList($event)"
        {{-- Tab leaves the field, and an open list leaves with it. The key keeps its meaning:
             nothing is chosen, and the focus moves on by itself. --}}
        @keydown.tab="isOpen = false"
        @if($disabled) disabled @endif
        @if($hasError)
            aria-invalid="true"
        @elseif($requiredMessageId)
            x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
        @endif
        @if($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{-- Accessible name: a visible <label for> wins; otherwise aria-label
             from the ariaLabel prop / caller attribute lands on this input (the
             labelable role="combobox" control), never the roleless wrapper. --}}
        @if(! $label && $resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        {{-- While the field can show a chosen option's shorter text, its name is built by reference,
             the option's full label after the field's own name (`$nameIds` above). --}}
        @if($nameIds) aria-labelledby="{{ $nameIds }}" @endif
        {{-- Every other caller attribute (data-*, required, readonly …) reaches the actual
             control here, not the wrapper. A caller's `autocomplete` does not: the field keeps
             `autocomplete="off"` above, so the browser's own suggestions do not open over the
             list. --}}
        {{-- `wire:model*` is excluded here and rendered on the Alpine root above: on
             this element it would be a second model binding beside `x-model="query"`,
             pointed at the search text. --}}
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
        {{-- `required` is checked against the choice (the stand-in above), so the search field
             carries it as `aria-required` only: as a native attribute, typed text that is no option
             would satisfy it. --}}
        @if($required && $freeInput) required @elseif($required || $fieldRequired) aria-required="true" @endif
        {{ $attributes->except('autocomplete')->except('aria-controls')->except('aria-expanded')->except('type')->except(['aria-label', 'class', 'style', 'aria-describedby', 'required'])->whereDoesntStartWith(['wire:model', 'x-model']) }}
        class="wk-field {{ $inputClasses }}"
        {{-- The search field: on a touch surface its chevron and its clear button take the touch
             target, and the end padding holds whichever of them it has. --}}
        data-wk-combobox-search
        {{-- Room for the clear button, only while there is something to clear. --}}
        @if(! $disabled && ! $readonly && $clearable)
            x-bind:data-wk-combobox-clearable="{{ $choiceExpression }} ? '' : null"
            @if($hasChoice) data-wk-combobox-clearable @endif
        @endif
        @if($optionUses['media']) x-bind:class="fieldMedia.length ? {{ \Pushery\WireKit\Support\AlpinePayload::string($fieldMediaPadding) }} : ''" @endif
    />
    @else
    {{-- The SELECT-ONLY trigger, after the WAI-ARIA APG select-only combobox example: a focusable
         `div` with `role="combobox"`, not an input, because it takes no typed value. Its text is
         the choice, which is what a screen reader reads as the combobox's value, and its name
         comes from the label through `aria-labelledby`.

         Focus never leaves it. The active option is announced through `aria-activedescendant`,
         exactly as on the text field, and the keyboard is `selectOnlyKeydown()`: it hands back
         the value a key chooses, and this attribute decides how that choice is made, because
         with `optimistic` it has to go through the optimistic layer's `runIf()`.

         It does not open on focus, unlike the text field: tabbing through a form must not open
         every select-only field it passes. --}}
    <div
        x-ref="cbxInput"
        id="{{ $comboId }}"
        @unless($attributes->has('role')) role="combobox" @endunless
        tabindex="{{ $disabled ? '-1' : '0' }}"
        aria-haspopup="listbox"
        aria-expanded="false"
        :aria-expanded="isOpen"
        @if($lazy) :aria-controls="_listBuilt ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} : null" @else aria-controls="{{ $listId }}" @endif
        :aria-activedescendant="isOpen && filtered[highlight] ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + highlight : null"
        @if($nameIds) aria-labelledby="{{ $nameIds }}" @elseif($label) aria-labelledby="{{ $comboId }}-label" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @elseif($resolvedAriaLabel) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if($disabled)
            aria-disabled="true"
        @else
            {{-- A disabled fieldset disables no `div`, so the trigger follows it here: out of the
                 tab order, announced and styled as disabled, and its click and keys refuse. --}}
            x-bind:tabindex="fieldsetDisabled ? '-1' : '0'"
            x-bind:aria-disabled="fieldsetAriaDisabled"
            @click="toggleSelectOnly()"
            @keydown="{{ $optimisticConfig ? 'runIf(selectOnlyKeydown($event))' : 'chooseValue(selectOnlyKeydown($event))' }}"
        @endif
        {{-- A `div` takes no `readonly`, so the trigger says it, and the script reads it as locked. --}}
        @if($readonly) aria-readonly="true" @endif
        @if($hasError)
            aria-invalid="true"
        @elseif($requiredMessageId)
            x-bind:aria-invalid="requiredMessage !== '' && requiredValue === '' ? 'true' : {{ \Pushery\WireKit\Support\AlpinePayload::from($pageInvalid) }}"
        @endif
        @if($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{-- `required` is an input attribute, and a `div` has no validity to carry it. --}}
        @if($attributes->get('required') || $fieldRequired) aria-required="true" @endif
        @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
        {{ $attributes->except('aria-controls')->except('aria-expanded')->except(['aria-label', 'class', 'style', 'aria-describedby', 'required', 'autocomplete', 'placeholder', 'readonly'])->whereDoesntStartWith(['wire:model', 'x-model']) }}
        class="wk-field {{ $triggerClasses }}"
        {{-- Room for the clear button, only while there is something to clear. --}}
        @if(! $disabled && ! $readonly && $clearable)
            x-bind:data-wk-combobox-clearable="{{ $choiceExpression }} ? '' : null"
            @if($hasChoice) data-wk-combobox-clearable @endif
        @endif
        @if($optionUses['media']) x-bind:class="fieldMedia.length ? {{ \Pushery\WireKit\Support\AlpinePayload::string($fieldMediaPadding) }} : ''" @endif
    >
        {{-- Two spans rather than one binding that swaps the text and its color: the placeholder
             color would otherwise live in a runtime class string no scope can restyle. The text
             carries itself as its title from the server, so a value cut short reads whole before
             the script starts as after. --}}
        <span class="{{ $triggerTextClasses }}" @if(! $wraps) :title="selectedText" @if($initialText !== '') title="{{ $initialText }}" @endif @endif x-show="selectedText !== ''" x-text="selectedText" @if($initialText === '') x-cloak @endif>{{ $initialText }}</span>
        <span class="{{ $triggerTextClasses }} text-[color:var(--color-wk-text-placeholder)]" x-show="selectedText === ''" @if($initialText !== '') x-cloak @endif>{{ $placeholder }}</span>
    </div>
    @endif

    @if($nameIds)
        {{-- The parts of the field's name that have no element of their own: its `aria-label`, when
             that is where the name comes from, and the chosen option's full label, which the factory
             keeps current and empties while the field shows anything but the option's shorter text.
             `hidden` keeps both out of the page and out of the reading order, and a reference by
             `aria-labelledby` still reads them. --}}
        @if($ownNameId === $comboId.'-name')
            <span id="{{ $comboId }}-name" hidden>{{ $resolvedAriaLabel }}</span>
        @endif
        <span id="{{ $chosenNameId }}" hidden x-text="chosenName">{{ $initialChosenName }}</span>
    @endif

    @if($optionUses['media'])
        {{-- The chosen option's medium, at the start of the field, while the field shows that
             option. A list of at most one, so the medium has an option to bind to: `fieldMedia`
             is empty once the reader starts typing a new search, because the medium of the last
             choice beside a half-typed word names something the field no longer says. --}}
        <template x-for="chosen in fieldMedia" :key="chosen.value">
            <span class="pointer-events-none absolute start-[var(--padding-wk-x-md)] {{ $partsTop }} flex -translate-y-1/2 text-[color:var(--color-wk-text-muted)]">
                @include('wirekit::components.partials.listbox-option-media', [
                    'option' => 'chosen',
                    'boxClasses' => $fieldMediaBox,
                    'iconClasses' => $fieldMediaIcon,
                    'initialsClasses' => $mediaInitials,
                ])
            </span>
        </template>
    @endif

    {{-- Clear button — visible only when a value is selected. It stands before the chevron, from 2rem
         to 3.5rem before the end of the field, and after a searchable field's chevron on a touch
         surface, where both take the touch target. --}}
    @if(! $disabled && ! $readonly && $clearable)
        <button
            type="button"
            data-wk-combobox-clear
            x-show="{{ $choiceExpression }}"
            x-cloak
            {{-- run(null), not runIf: clearing is a choice — "none of them" — and it
                 is a mutation the server has to hear about. `undefined` would be
                 the absence of a choice; null is a choice. --}}
            @click="{{ $optimisticConfig ? 'run(null)' : 'clearSelection()' }}"
            class="wk-field-affordance absolute end-8 {{ $partsTop }} -translate-y-1/2 inline-flex items-center justify-center min-w-[24px] min-h-[24px] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors duration-[var(--transition-wk-duration)] cursor-pointer"
            aria-label="{{ $clearSelectionLabel }}"
        >
            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z"/>
            </svg>
        </button>
    @endif

    {{-- Chevron — clickable button that toggles the dropdown. Carries
         `cursor-pointer` so the user gets the right hover affordance, and
         delegates focus to the input on click so the input's keyboard
         contract continues to work. tabindex="-1" keeps the chevron out
         of the natural tab order — the input itself is the focusable
         control per the WAI-ARIA combobox pattern. --}}
    @wirekitLast($searchable)
    <button
        type="button"
        {{-- Always return focus to the input — on close too, not only on open.
             This button is aria-hidden + tabindex=-1 (decorative; the input is
             the focusable combobox control). If a click leaves focus on this
             button (which happens when it toggles the panel closed), the browser
             flags "aria-hidden on a focused element". Refocusing the input every
             time keeps focus on the real control and clears that warning. --}}
        @click="toggleAndFocus()"
        @if($disabled) disabled @endif
        tabindex="-1"
        aria-hidden="true"
        data-wk-combobox-arrow
        {{-- A pointer target like the clear button beside it, so it is one: 24px under a mouse,
             the touch target on a touch surface (wk-field-affordance), right up against the clear
             button and never under it. --}}
        class="wk-field-affordance absolute end-2 top-1/2 -translate-y-1/2 inline-flex items-center justify-center min-w-[24px] min-h-[24px] rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-transform duration-[var(--transition-wk-duration)] cursor-pointer disabled:cursor-not-allowed disabled:opacity-[var(--opacity-wk-disabled)]"
        :class="isOpen ? 'rotate-180' : ''"
    >
        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/>
        </svg>
    </button>
    @else
    {{-- Drawn, not a control: the whole trigger toggles the list, and a second focusable element
         inside a combobox is nested interaction that assistive technology cannot reach. It lets
         the click through to the trigger underneath. --}}
    <span
        aria-hidden="true"
        class="pointer-events-none absolute end-3 {{ $partsTop }} -translate-y-1/2 p-0.5 text-[color:var(--color-wk-text-muted)] transition-transform duration-[var(--transition-wk-duration)]"
        :class="isOpen ? 'rotate-180' : ''"
    >
        <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd"/>
        </svg>
    </span>
    @endwirekitLast
    </div>

    {{-- Listbox — filtered options rendered via x-for. Each option gets a
         unique id + role=option so AT can announce them as the user navigates. --}}
    {{-- Teleported to `#wk-overlay-root`, for the reason command-palette's overlay
         already states: `position: fixed` escapes a clipping ancestor but not a
         stacking context. Any ancestor with `contain: layout`, a transform or a
         filter scopes this panel's z-index inside itself, and anything painted
         after that ancestor then covers the list however high the z-index goes. A
         preview area with `contain: layout`, as on the documentation site, is one.
         `_place()` finds both panels by id, handed in through the factory config,
         rather than through `$refs`. A ref survives the teleport, but with
         `optimistic` set every ref of this component registers into the nested
         optimistic scope, which `_place()` cannot read. An id depends on
         neither. --}}
    {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
    <ul data-wk-prose-skip
        {{-- The morph key. Without it the id below is what Livewire uses to
             identify this node across an update — it resolves `wire:id`, then
             `wire:key`, then `el.id` — and a key that disagrees between the live
             node and the incoming template does not patch, it swaps the live node
             for a native `cloneNode(true)` that carries no Alpine expandos. The
             replacement lands in the overlay root, which hangs off <body> in no
             `x-data`, so Alpine's parent walk finds no scope and every expression
             on the list resolves against the global object instead. `filtered` is
             not a word the global object answers to, so this one raises a
             `ReferenceError` rather than the `Illegal invocation` a panel bound on
             `open` produces — the same defect, reported under a different name.
             `$listId` is derived from an explicit id or name when one is given and
             counted when neither is, and a count can restart when only part of the
             page re-renders, so the key does not follow it.
             Static on purpose: a teleported node is patched against its own
             counterpart, one to one, never against a keyed sibling, so several
             comboboxes on a page do not compete for this value. --}}
        {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-combobox-list') }}
        id="{{ $listId }}"
        x-ref="cbxList"
        role="listbox"
        {{-- Out of the tab order: the field keeps the focus and names the active option through
             `aria-activedescendant`. In Chromium a list that scrolls and holds nothing focusable is
             a tab stop of its own, so Tab from the field could land on a list that is closing. --}}
        tabindex="-1"
        {{-- Named from the same source as the field it belongs to. A list needs a name, and an
             empty `aria-label` gives it none, so with no source at all none is written. --}}
        @if($label) aria-labelledby="{{ $comboId }}-label" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @elseif(filled($resolvedAriaLabel)) aria-label="{{ $resolvedAriaLabel }}" @endif
        @if($searchable)
            {{-- A press on the list with a mouse or a pen leaves the focus in the text field: a
                 row cannot take it, so it would fall to the page, and the next Tab would start
                 from there. A finger is left alone (utils/option-press.js). Without a text field
                 the options keep the focus on the trigger themselves, for every pointer. --}}
            @pointerdown="notePress($event)"
            @mousedown="keepFocusOnPress($event)"
        @endif
        class="{{ $listClasses }}"
        style="list-style: none; margin: 0; padding: 0;{{ $panelWidthStyle !== '' ? ' '.$panelWidthStyle : '' }}"
        {{-- The results on screen answer an older search while a newer one is out. --}}
        @if($server) x-bind:aria-busy="searchAriaBusy()" @endif
        x-show="isOpen && filtered.length > 0"
        x-cloak
    >
        @if($groupedList)
        {{-- Grouped options: each group is the inner list, role="group" with an
             aria-label, inside a list item that is role="none". ARIA in HTML allows
             `group` on a `ul` and not on an `li`, so the role stands on the list and
             the item around it carries none. The visible heading is decorative
             (aria-hidden) since the group's aria-label supplies its name, and the
             options are the group's children.
             The flat keyboard model is untouched — selection + highlight key off
             opt._idx (each option's index into the flat `filtered` list). --}}
        <template x-for="grp in filteredGroups" :key="groupKey(grp)">
            <li data-wk-prose-skip role="none" style="list-style: none;">
                <template x-if="grp.label">
                    <div aria-hidden="true" class="px-[var(--padding-wk-x-md)] pt-[var(--padding-wk-y-sm)] pb-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] uppercase tracking-wider text-[color:var(--color-wk-text-muted)]" x-text="grp.label"></div>
                </template>
                <ul data-wk-prose-skip role="group" :aria-label="grp.label || {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Options')) }}" style="list-style: none; margin: 0; padding: 0;">
                    <template x-for="opt in grp.options" :key="opt.value">
                        <li data-wk-prose-skip
                            role="option"
                            :id="{{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + opt._idx"
                            :aria-selected="isChosen(opt.value)"
                            :aria-disabled="opt.disabled ? 'true' : null"
                            @if($optionsCarryLang) :lang="opt.lang" @endif
                            :class="opt.disabled
                                ? 'text-[color:var(--color-wk-text-muted)] opacity-[var(--opacity-wk-disabled)] cursor-not-allowed'
                                : (opt._idx === highlight
                                    ? 'bg-[var(--color-wk-bg-active)] text-[color:var(--color-wk-text)] cursor-pointer'
                                    : 'text-[color:var(--color-wk-text-muted)] hover:bg-[var(--color-wk-bg-active)] hover:text-[color:var(--color-wk-text)] cursor-pointer')"
                            {{-- `data-active` on the row the arrow keys are on, for the forced-colors
                                 mark the stylesheet draws through `wk-listbox-option`. --}}
                            :data-active="opt._idx === highlight ? '' : null"
                            class="wk-listbox-option wk-touch-row {{ $optionRowClasses }}"
                            @click="{{ $optimisticConfig ? 'runIf(pickValue(opt))' : 'selectOption(opt)' }}"
                            @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                            {{-- pointermove, not mouseenter: a list that opens or scrolls under a resting
                                 pointer fires mouseenter on the row beneath it, and that row would take the
                                 highlight, and Enter, from a reader who never moved the mouse. --}}
                            x-on:pointermove.passive="hoverOption(opt, opt._idx)"
                            {{-- A pressed option would otherwise take focus from a select-only trigger,
                                 which has no text to type into and must keep it. --}}
                            @if(! $searchable) @mousedown.prevent @endif
                            @if($richRows)
                                @if($optionUses['descriptions'])
                                    :aria-labelledby="{{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + opt._idx + '-label'"
                                    :aria-describedby="opt.description ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + opt._idx + '-desc' : null"
                                @endif
                            @endif
                        >@if($richRows)@include('wirekit::components.partials.listbox-option-content', [
                            'idExpression' => \Pushery\WireKit\Support\AlpinePayload::string($listId)." + '-opt-' + opt._idx",
                            'media' => $optionUses['media'],
                            'descriptions' => $optionUses['descriptions'],
                            'mediaPerRow' => $server,
                            'mediaBox' => $rowMediaBox,
                            'mediaIcon' => $rowMediaIcon,
                            'mediaInitials' => $mediaInitials,
                            'descriptionClasses' => $descriptionText.' text-[color:var(--color-wk-text-muted)]',
                        ])@else<span class="min-w-0 flex-1" x-text="opt.label"></span>@endif<svg aria-hidden="true" class="{{ $optionCheckClasses }}" :class="isChosen(opt.value) ? '' : 'invisible'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg></li>
                    </template>
                </ul>
            </li>
        </template>
        @else
        <template x-for="(opt, idx) in filtered" :key="opt.value">
            <li data-wk-prose-skip
                role="option"
                :id="{{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + idx"
                :aria-selected="isChosen(opt.value)"
                :aria-disabled="opt.disabled ? 'true' : null"
                @if($optionsCarryLang) :lang="opt.lang" @endif
                :class="opt.disabled
                    ? 'text-[color:var(--color-wk-text-muted)] opacity-[var(--opacity-wk-disabled)] cursor-not-allowed'
                    : (idx === highlight
                        ? 'bg-[var(--color-wk-bg-active)] text-[color:var(--color-wk-text)] cursor-pointer'
                        : 'text-[color:var(--color-wk-text-muted)] hover:bg-[var(--color-wk-bg-active)] hover:text-[color:var(--color-wk-text)] cursor-pointer')"
                :data-active="idx === highlight ? '' : null"
                class="wk-listbox-option wk-touch-row {{ $optionRowClasses }}"
                @click="{{ $optimisticConfig ? 'runIf(pickValue(opt))' : 'selectOption(opt)' }}"
                @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                {{-- pointermove, not mouseenter: see the grouped rows above. --}}
                x-on:pointermove.passive="hoverOption(opt, idx)"
                @if(! $searchable) @mousedown.prevent @endif
                @if($richRows)
                    @if($optionUses['descriptions'])
                        :aria-labelledby="{{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + idx + '-label'"
                        :aria-describedby="opt.description ? {{ \Pushery\WireKit\Support\AlpinePayload::string($listId) }} + '-opt-' + idx + '-desc' : null"
                    @endif
                @endif
            >@if($richRows)@include('wirekit::components.partials.listbox-option-content', [
                'idExpression' => \Pushery\WireKit\Support\AlpinePayload::string($listId)." + '-opt-' + idx",
                'media' => $optionUses['media'],
                'descriptions' => $optionUses['descriptions'],
                'mediaPerRow' => $server,
                'mediaBox' => $rowMediaBox,
                'mediaIcon' => $rowMediaIcon,
                'mediaInitials' => $mediaInitials,
                'descriptionClasses' => $descriptionText.' text-[color:var(--color-wk-text-muted)]',
            ])@else<span class="min-w-0 flex-1" x-text="opt.label"></span>@endif<svg aria-hidden="true" class="{{ $optionCheckClasses }}" :class="isChosen(opt.value) ? '' : 'invisible'" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg></li>
        </template>
        @endif
        @if($server)
            {{-- Under results: a newer search still out, or results the application cut at its
                 limit. An option that cannot be chosen, like the multi-select's empty row, since
                 a listbox may hold nothing else; the highlight indexes `filtered` and never
                 lands here. `empty:hidden` keeps the row out of sight and out of the tree while it
                 has no text: `x-show` and `x-text` are two effects, and between them the row stood
                 shown and empty, an option without a name. --}}
            <li data-wk-prose-skip
                role="option"
                aria-disabled="true"
                x-show="searchNote() !== ''"
                x-text="searchNote()"
                class="{{ $emptyRowClasses }} empty:hidden text-[color:var(--color-wk-text-muted)]"
                style="list-style: none;"
            ></li>
        @endif
        @if(filled($attribution))
            {{-- The source of the suggestions, under them, as the license of their data asks. An
                 option that cannot be chosen, like the note above, since a listbox may hold nothing
                 else, and the highlight never lands here. --}}
            <li data-wk-prose-skip
                role="option"
                aria-disabled="true"
                data-wk-combobox-attribution
                x-show="filtered.length > 0"
                class="{{ $emptyRowClasses }} text-[color:var(--color-wk-text-muted)]"
                style="list-style: none;"
            >{{ $attribution }}</li>
        @endif
    </ul>
    </template>

    {{-- Empty state when filter produces no matches. Teleported for the same
         reason as the list above — it is the same panel wearing different content,
         and left behind it would stay under the stacking context the list escapes. --}}
    <template x-teleport="#wk-overlay-root">
    <div
        {{-- Keyed for the same reason as the list above — it is the same panel
             wearing different content, and unkeyed it would be swapped by the
             morph the list's key prevents.
             Its own value rather than the list's: a key names a node, and these
             are two nodes. Naming them alike would be a claim that the morph may
             treat either as the other, which is not something this component has
             any reason to promise. --}}
        {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-combobox-empty') }}
        id="{{ $listId }}-empty"
        {{-- "No results" is the outcome of what the reader just typed, and an
             outcome that only appears on screen reaches nobody using a screen
             reader: the input goes on saying aria-expanded="true" with no active
             option, which reads as an open list that happens to have nothing
             highlighted. This panel is not the region that says it. It is toggled
             with `x-show`, and an element under `display: none` is not in the
             accessibility tree, so a live region here would arrive together with
             its text. The region below the panel is present from the first render
             and speaks it, in both modes. --}}
        class="{{ $listClasses }}"
        @if($panelWidthStyle !== '') style="{{ $panelWidthStyle }}" @endif
        x-ref="cbxEmpty"
        @if($searchable)
            {{-- A press here must not take the focus off the field either, as on the list above. --}}
            @pointerdown="notePress($event)"
            @mousedown="keepFocusOnPress($event)"
        @endif
        {{-- A server search shows this before anything is typed too: "Type to search" is the
             answer to an empty field there, where the list is empty until the reader asks. --}}
        {{-- With free input a text no suggestion matches is still the value, so nothing says "No
             results" under it. --}}
        @if($freeInput)
            x-show="false"
        @elseif($server)
            x-show="isOpen && filtered.length === 0"
        @else
            x-show="isOpen && filtered.length === 0 && query !== ''"
        @endif
        x-cloak
    >
        <p data-wk-prose-skip class="{{ $emptyRowClasses }} text-[color:var(--color-wk-text-muted)]" @if($server) x-text="searchEmptyText(typedQuery())" @endif>{{ __('wirekit::No results') }}</p>
    </div>
    </template>{{ $lazyPanelClose }}

    {{-- The symbols the option icons point at. Inside the component root rather than the
         teleported panel, so a Livewire update renders them with the component; a `<use>`
         reference resolves anywhere in the document, so the panel reaches them from <body>. --}}
    {{ $iconSprite }}

    @if($server)
        {{-- The search status, spoken: a search still out, what an empty list means, or that the
             results were cut. Present from the first render: a region that arrives together with
             its text is a new node, and nothing is announced at all. --}}
        <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="searchAnnouncement(filtered.length, typedQuery())"></div>
    @else
        {{-- "No results", spoken when the panel above shows it, from a region present since the
             first render for the same reason. --}}
        <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="isOpen && filtered.length === 0 && query !== '' ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::No results')) }} : ''"></div>
    @endif

    {{-- In an aligned row every message stands in one element, the track below the field: a second
         one would have no track of its own. Empty, it holds the track. There the messages take the
         spacing an `input` gives its own, so they drop the margin that sets them off the field
         outside such a row. --}}
    @if($inAlignedRow)
        <div data-wk-field-messages class="space-y-1.5 min-w-0">
    @endif
    @if($errorAwaited || $showsError)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. Empty, it takes no room (`data-wk-field-error`,
             dist/wirekit.css). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $errorId }}" @if($announceError) aria-live="polite" aria-atomic="true" @endif @class(['mt-1.5' => ! $inAlignedRow, 'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]'])>{{ $showsError ? $errorMessage : '' }}</p>
    @endif
    @if(! $showsError && $showsHint)
        <p data-wk-prose-skip id="{{ $hintId }}" @class(['mt-1.5' => ! $inAlignedRow, 'text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]'])>{{ $hint }}</p>
    @endif

    {{-- Nothing to choose: what is missing, and where it is created (partials/empty-choice). --}}
    @if($showEmpty)
        @include('wirekit::components.partials.empty-choice', [
            'emptyFor' => 'combobox',
            'emptyId' => $emptyId,
            'emptySlot' => $empty ?? null,
            'emptyClass' => $inAlignedRow ? null : 'mt-1.5',
        ])
    @endif
    {{-- The required message joins them there. It reads the combobox's state, and inside the
         optimistic scope it still does, since that scope defines neither name. It is included
         without a block and before the block that closes this element: inside a Livewire
         component that block leaves its opening marker in here, and the marker has to stay the
         last node, or a morph that brings the message back would have no end to insert it at. --}}
    @includeWhen($inAlignedRow && $requiredMessageId, 'wirekit::components.partials.required-message', ['requiredMessageId' => $requiredMessageId])
    @if($inAlignedRow)
        </div>
    @endif

    @if($optimisticConfig)
        {{-- Outside the listbox — a live region is not an option — and inside
             the optimistic scope. Rendered unconditionally and starting empty: a
             region that arrives together with its text is a new node, and
             nothing is announced at all.

             It sits after the error paragraph on purpose: where that paragraph
             is present and speaking, the layer's own rollback stays silent and
             leaves it the floor. --}}
        <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
        </div>
    @endif

    {{-- The required message stands last, in a block Livewire writes no morph markers around
         (`@wirekitLast`), as an include outside one has none. In an aligned row it stands with the
         other messages above. --}}
    @wirekitLast(! $inAlignedRow)
        @includeWhen($requiredMessageId, 'wirekit::components.partials.required-message', ['requiredMessageId' => $requiredMessageId])
    @endwirekitLast
</div>

{{-- Close the always-present root wrapper. --}}
</div>
