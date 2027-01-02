{{-- optimistic-ui: supported
     Pass `optimistic="method"` and the segment moves the moment it is clicked.
     Discrete choice, one value, and the previous one is the server's — so an
     undo destroys nothing the user typed. The optimistic scope nests inside
     this component and binds to `selected`. --}}
@props([
    'label' => null,
    // `error` is declared like `label`: undeclared, `:error` on this control would land in
    // the attribute bag and render as a stray HTML attribute — a validation message the
    // developer wrote, silently not shown, on a control that is part of forms.
    'error' => null,
    // A11y: render the error message in a polite live region by default so a
    // server-side validation error that appears after submit (when focus is
    // elsewhere) is announced. Mirrors the input component. Set false to opt out —
    // an app that runs its own error summary would otherwise double-announce here.
    'announceError' => null,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    // Livewire method to call optimistically. The segment moves immediately and
    // is put back if the call fails. Absent -> the component renders without an
    // optimistic layer.
    // Needs `wirekit-optimistic.js` on the page beside the bundle, as
    // docs.wirekit.app/extending/optimistic-ui shows; without it no `wirekitOptimistic` exists.
    'optimistic' => null,
    // Extra arguments appended to the optimistic action call, after the new value.
    // A list of identical controls — one per row — needs to tell the server which row,
    // and the optimistic layer carries that: it spreads `args` into the call.
    'optimisticArgs' => [],
    'options' => [],
    'value' => null,
    'size' => config('wirekit.components.segmented-control.size', 'md'),
    // Disable the whole control: aria-disabled on the radiogroup + each segment,
    // the buttons become non-interactive, and the group dims via
    // --opacity-wk-disabled.
    'disabled' => false,
    'scope' => null,
])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // A list where the control takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and read as no value (Support\FieldValue).
    $value = \Pushery\WireKit\Support\FieldValue::one($value, 'segmented-control');

    // `@aware` reads a value from the parent component, but — unlike `@props` —
    // it does not remove that key from the attribute bag. So when the key is also
    // written as an attribute on the tag, it survives into `{{ $attributes }}` and
    // renders as a stray HTML attribute on the element. Blade accepts both
    // spellings on a tag, so both are dropped here.
    $attributes = $attributes->except(['announceErrors', 'announce-errors', 'alignFields', 'align-fields', 'wkField', 'wk-field', 'wkFieldSet', 'wk-field-set']);

    // In a row that lines its fields up (`row align-fields`), the control takes the row's three
    // tracks itself, label, control and message, as `input` does. Not inside a `field`, which takes
    // the tracks for the control it wraps.
    $inAlignedRow = BooleanProp::from($alignFields, false)
        && ! ($wkField instanceof \Pushery\WireKit\Support\FieldControl);

    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'segmented-control', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);
    // A bottom margin the caller's classes set on the control stays beside the empty error
    // paragraph below it (`data-wk-field-own-margin`, dist/wirekit.css).
    $callerMarginBelow = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'margin', ['b', 'be']);

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('segmented-control', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('segmented-control', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // The hidden input gives the segment as text, and Livewire takes the server's echo of an `int`
    // or `float` property for a change and writes it over a newer choice: a binding to one gets
    // `.number` and sends a number (Support\NumericModel).
    $attributes = \Pushery\WireKit\Support\NumericModel::number($attributes);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `autofocus` goes to the selected option, which holds the tab stop: on the wrapper it focuses nothing
    // (Support\FieldAttributes).
    $fieldAutofocus = \Pushery\WireKit\Support\FieldAttributes::autofocus($attributes);
    $attributes = $attributes->except('autofocus');

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $disabled = BooleanProp::from($disabled, false, 'segmented-control', 'disabled');

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'segmented-'); // page-unique DOM id; see Support\DomId
    // The key the bag files the field's error under: its `name`, or the property its `wire:model`
    // binds.
    $errorName = \Pushery\WireKit\Support\FieldError::nameOf(\Pushery\WireKit\Support\AttributeText::get($attributes, 'name'), $attributes);
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);
    // The validation bag, read as every other form control reads it: the caller's own message wins,
    // and without one the bag answers under the field's name, or the property its `wire:model`
    // binds. `false` turns it off, and a list of messages shows its first (Support\FieldError).
    $error = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    // Inside a labeled field the field's label names the radiogroup by reference: a group is not
    // an element a label can name with `for` (Support\FieldControl).
    $fieldLabelId = ! $label && ! $attributes->has('aria-label') && ! $attributes->has('aria-labelledby') && $wkField instanceof \Pushery\WireKit\Support\FieldControl
        ? $wkField->takeLabel(null)
        : null;
    // One description list for the control: the component's own id first, then a caller's
    // aria-describedby. Written as separate attributes, the parser kept only the first copy,
    // so a caller's description was dropped or pushed the component's own out.
    $describedBy = trim(($error ? $id.'-error' : ($hint ? $id.'-hint' : '')).' '.((string) $attributes->get('aria-describedby', '')));
    // The field's help, after its own message: what the field is for. Only beside a label,
    // which is where its hidden copy is rendered.
    $helpId = filled($help) && filled($label) ? $id.'-help' : null;
    // A `field` around this control renders its hint below it, and the control is described by it
    // as by a hint of its own (Support\FieldControl).
    $describedBy = \Pushery\WireKit\Support\FieldControl::describe($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $describedBy, $id, $hint ? $id.'-hint' : null, $helpId ?? null);
    $describedBy = trim($describedBy.' '.($helpId ?? ''));
    // The bag holds a bound name escaped once; read as the text it stands for, so the field is
    // sent under the name the caller bound (Support\AttributeText).
    // Without a `name` the field is sent under the caller's `id`, and without either it is not
    // sent at all: an id DomId counted out names nothing a form should carry.
    $name = \Pushery\WireKit\Support\AttributeText::get($attributes, 'name', filled($attributes->get('id')) ? $id : '');

    // Container wrapping the pill-style segments
    //
    // `max-w-full overflow-x-auto overflow-y-hidden`: when the options are wider than the column,
    // the track scrolls. It had no rule for that case at all, so the nearest ancestor that could
    // scroll did it instead — a whole page's `main` sliding sideways with nothing on screen saying
    // so — and a layout with no such ancestor clipped the last segment. This is the shape `tabs`
    // already uses for the same problem, including the reason `overflow-y-hidden` is spelled out:
    // a bare `overflow-x-auto` computes `overflow-y` to `auto`, and a phantom vertical scrollbar
    // appears. Keyboard access needs nothing extra: the radiogroup owns its arrow-key model, and a
    // focused segment scrolls into view natively. `scroll-px-1` keeps that segment a little
    // inside the edge, so the track does not cut off its focus ring. Where the options fit,
    // nothing changes — `inline-flex` still sizes the bar to its content.
    $containerClasses = WireKit::resolveClasses('segmented-control', 'base', implode(' ', [
        'inline-flex',
        'relative max-w-full overflow-x-auto overflow-y-hidden scroll-px-1',
        'rounded-[var(--radius-wk-md)]',
        'bg-[var(--color-wk-bg-muted)]',
        'p-0.5',
        'font-[family-name:var(--font-wk-sans)]',
        // The reduced-motion clamp reaches an element carrying a `wk-` class and everything inside
        // it. The segments animate with `transition-all`, and without a token here they kept animating
        // for a reader who asked for less motion, on any page whose own ancestors carry no `wk-` class.
        'wk-transition',
    ]), $scope);

    // Selected / unselected segment appearance.
    //
    // Resolved here rather than written as string literals inside the Alpine `:class`
    // ternary below, where WireKit::scope() could not reach them: resolveClasses runs
    // at render time in PHP, while `:class` is a runtime reactive binding, so any
    // state-dependent styling written there silently opts out of personalization. A
    // brand that themes its active segment (gold on navy, say) would lose that styling
    // — the accent token does not help, because the selected pill is an elevated
    // surface rather than an accent fill.
    //
    // Both branches are resolved here and the results interpolated, so both are
    // reachable and the runtime behavior is the same.
    //
    // The class strings stay literals in this file, so Tailwind's content scanner
    // still finds them here, through the views glob and through this component's
    // own source list alike: the scanner reads the text of the file, not the
    // branch of PHP that uses it.
    //
    // The weight is `--font-wk-selected-weight`, which a theme may set to the body
    // weight. The raised surface marks the selected segment without it, and in forced
    // colors, where the surface and its shadow are not painted, the stylesheet frames
    // the segment through the `wk-segmented-control-segment` marker on the button.
    $segmentSelectedClasses = WireKit::resolveClasses('segmented-control', 'segment-selected', implode(' ', [
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'shadow-[var(--shadow-wk-sm)]',
        'font-[number:var(--font-wk-selected-weight)]',
    ]), $scope);

    $segmentUnselectedClasses = WireKit::resolveClasses('segmented-control', 'segment-unselected', implode(' ', [
        'text-[color:var(--color-wk-text-muted)]',
        'hover:text-[color:var(--color-wk-text)]',
    ]), $scope);

    // Individual segment button classes
    //
    // The height has a floor. Padding plus line height alone are both values a host
    // re-themes, so the target of a primary control would depend on the host's typography:
    // shrink `--text-wk-sm` and the `sm` segments would fall below 24px without a sound.
    // `--size-wk-target-min` is the WCAG 2.5.8 floor the kit holds itself to; at the default
    // tokens the segments measure above it.
    // `inline-flex` + centering keep the label in the middle once the floor is what sets
    // the height.
    $segmentClasses = implode(' ', [
        'relative',
        'inline-flex items-center justify-center',
        // Inside a track that scrolls, a segment allowed to shrink wraps its label instead, and
        // the bar loses its single height. `tabs` gives its triggers the same rule.
        'shrink-0 whitespace-nowrap',
        'min-h-[var(--size-wk-target-min)]',
        'cursor-pointer',
        'rounded-[var(--radius-wk-sm)]',
        'transition-all duration-[var(--transition-wk-duration)]',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
    ]);

    $sizeClasses = match ($size) {
        'sm' => 'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-sm)]',
        'lg' => 'px-[var(--padding-wk-x-lg)] py-[var(--padding-wk-y-md)] text-[length:var(--text-wk-lg)]',
        default => 'px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-md)]',
    };

    // The options usually come from `pluck('label', 'value')`, which is a Collection; the first
    // key below and the loop over them take an array. The keys are the values and stay. An option
    // that is a model, as from `keyBy('code')`, is read as the array it holds, so its `label`
    // names the segment: written as text, a model is its JSON.
    $options = \Pushery\WireKit\Support\ListProp::records($options, 'segmented-control', 'options');

    // An option is a label, or the shape `select` takes for one with more to say:
    // `'de' => ['label' => 'Deutsch', 'lang' => 'de']`. `lang` is the language the label is in,
    // which a segment written in another language than the page needs, so a screen reader says
    // it in that language's voice (WCAG 3.1.2). A flat option renders without a `lang`.
    $segments = [];
    foreach ($options as $optValue => $optLabel) {
        $segments[$optValue] = is_array($optLabel)
            ? ['label' => $optLabel['label'] ?? $optValue, 'lang' => \Pushery\WireKit\Support\LanguageTag::of($optLabel['lang'] ?? null)]
            : ['label' => $optLabel, 'lang' => null];
    }

    // A boolean value chooses the segment named `true` or `false`, or `1` or `0`, and `false` an
    // empty one where neither is there, as text, which is what the script compares. A `bool`
    // property shows its choice only in a segment named for it (Support\BooleanModel).
    $segmentValues = array_map(strval(...), array_keys($options));
    $segmentChoices = array_map(static fn (string $name): array => [$name, false], $segmentValues);

    // A binding to a `bool` property gets `.boolean` and sends a boolean: the text "false" reads
    // as `true` on the server. Only where a segment is named for it; segments keyed `1` and `0`
    // stay text.
    if (\Pushery\WireKit\Support\BooleanModel::reads($segmentChoices)) {
        $attributes = \Pushery\WireKit\Support\BooleanModel::boolean($attributes);
    }

    if (is_bool($value)) {
        $value = \Pushery\WireKit\Support\BooleanModel::option($value, $segmentValues);
    }

    // An empty segment beside words for "yes" stands for "no", and nothing is reported.
    if (! \Pushery\WireKit\Support\BooleanModel::emptyMeansNo($segmentChoices)) {
        \Pushery\WireKit\Support\BooleanModel::report(
            'segmented-control',
            'options',
            $attributes,
            $segmentValues,
            \Pushery\WireKit\Support\BooleanModel::CARRIED,
            'options with the keys "true" and "false" for a property of type bool, as in [\'true\' => \'Yes\', \'false\' => \'No\']',
        );
    }

    // Determine the default selected value
    $selected = $value ?? array_key_first($options);
@endphp

@php
    // The optimistic layer nests inside this component, and the direction is not
    // interchangeable: a nested Alpine component's method reads and writes its
    // parent's properties through `this`, never the other way around. So it has
    // to be the child to reach `selected`, and the segments have to be inside it
    // to reach its `run()`.
    //
    // `after: '_notify'` keeps a plain HTML form honest — the hidden input is
    // synced there, and without the call a rollback would leave the form
    // submitting the segment that was just taken back.
    $optimisticConfig = ($optimistic === null || $disabled) ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'selected',
        'after' => '_notify',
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
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($error && ! $optimisticConfig) {
        $attributes = $attributes->except('aria-invalid');
    }
@endphp

<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif class="relative space-y-1.5 min-w-0">
    @if($label)
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && ! $label)
        {{-- An empty label track in a row that lines its fields up, held so that the control stays
             on the middle one. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{-- `name` belongs to the hidden field below, which renders it. On this div it is not a
         valid attribute, and a `[name="…"]` lookup would find the group before the field. --}}
    <div
        @if($errorAwaited && $callerMarginBelow) data-wk-field-own-margin @endif
        {{ $attributes->except(['aria-describedby', 'name'])->whereDoesntStartWith('wire:model')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$containerClasses, $disabled ? 'opacity-[var(--opacity-wk-disabled)]' : ''])) }}
        {{-- `focus` and `blur` fire here as the reader enters and leaves the control as a whole, so a
             listener written on the tag hears one field (utils/focus-unit.js). --}}
        x-wk-focus-unit
        {{-- Selection, the hidden-input mirror and the whole keyboard model live
             in the factory (resources/js/components/segmented-control.js). The
             handlers cannot be inline: Alpine's CSP build parses neither the
             multi-statement click nor the optional chaining the arrows need, so
             under a strict Content-Security-Policy inline handlers would leave
             the segments dead.

             The factory's init() writes the initial value into the hidden
             input. --}}
        {{-- The server's own channel. Livewire rewrites this on every render and
             nothing binds it, so a value the server changed reaches the component
             even though Alpine read `x-data` once and will never read it again.
             A plain attribute rather than the hidden input on purpose: components
             that bind that input with `:value` have Alpine writing its own stale
             state back over the morph, so watching it would be racing a binding. --}}
        data-wk-server-value="{{ $selected }}"
        {{-- The seed is not interpolated here. A Livewire morph that rewrites the
             `x-data` attribute makes Alpine re-initialize the component, replacing
             the scope on every round trip, and a reactive effect from the old
             scope flushes afterwards and writes the old value last: a reader who
             returns to a value they already had would see the previous segment.
             Keeping the attribute byte-identical across renders leaves the scope
             alone, which makes `data-wk-server-value` + observeServerValue the one
             update path. The seed comes from that same attribute at init. --}}
        x-data="wirekitSegmentedControl({ disabled: {{ $disabled ? 'true' : 'false' }} })"
        {{-- Without the optimistic layer the radiogroup is this element. With it,
             the role moves one level in — because the layer
             carries a live region, and a live region is not a radio. A
             radiogroup may only own radios, so the announcer cannot sit in it. --}}
        @unless($optimisticConfig)
            @unless($attributes->has('role')) role="radiogroup" @endunless
            @if($disabled) aria-disabled="true" @endif
            @if($label) @unless($attributes->has('aria-label') || $attributes->has('aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endunless @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @endif
            {{-- On the group: the message is about the choice, and repeating it on every
                 segment would have it read out once per option. --}}
            @if($error) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        @endunless
    >
        {{-- The start edge: a one-pixel sentinel at the true start of the scroll content, and a
             shadow host that sticks to the visible edge. A sentinel outside the track means
             options continue past that edge, and `_observeEdgeHints()` shows the shadow — the
             machinery `table` and `data-table` use. Inside the track rather than around it,
             because this element is the scroller, the component root and the one a caller's
             `class` and `id` land on: a wrapper would move them. Zero width and aria-hidden, so
             the flex row, the radiogroup and the accessibility tree are unchanged, and outside
             the optimistic layer, which reads its own children. --}}
        <span x-ref="startSentinel" aria-hidden="true" class="w-px shrink-0 self-stretch -me-px"></span>
        <span aria-hidden="true" class="sticky start-0 z-[1] w-0 shrink-0 self-stretch pointer-events-none">
            <span x-cloak x-show="startHint" x-transition.opacity class="wk-scroll-shadow-start"></span>
        </span>

        {{-- Hidden input inside x-data scope so $refs.hiddenInput resolves correctly.
             Must be within the same Alpine component for x-ref to work.

             `value` is static because this field is what a form actually submits.
             Alpine writes it in init(), and without a static value the field would
             be empty until then: a submit inside that window would send nothing
             while the selected segment sat visibly highlighted next to it. Under a
             policy that blocks Alpine's evaluator the field never fills at all, so
             the window would be the whole session rather than a few milliseconds.

             It reads `$selected`, the same expression that feeds the Alpine seed
             on the wrapper and `data-wk-server-value`. Deriving it a second way
             would be the worse bug: a static value that disagrees with what Alpine
             writes a moment later trades an empty submission for a plausible
             wrong one.

             No `id`. The script reaches the field through its ref, a label cannot
             name a hidden field, and a caller's `id` already sits on the radio group
             through the bag: written here as well, it stood on two elements. --}}
        {{-- A disabled field is left out of the form data, as a native one is. --}}
        <input type="hidden" @if($name !== '') name="{{ $name }}" @endif {{ $attributes->whereStartsWith('wire:model') }} x-ref="hiddenInput" value="{{ $selected }}" @if($disabled) disabled @endif @if($formOwner) form="{{ $formOwner }}" @endif />

        @if($optimisticConfig)
            {{-- `display: contents` on both wrappers: the segments must keep
                 participating in the flex row on the element that carries the
                 padding and the muted background, and two extra boxes between
                 them and it would break that layout without changing a class. --}}
            <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
                <div
                    role="radiogroup"
                    style="display: contents"
                    @if($disabled) aria-disabled="true" @endif
                    @if($label) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @elseif($fieldLabelId) aria-labelledby="{{ $fieldLabelId }}" @endif
                    {{-- The error/hint wiring moves in with the role, and it has to be
                         listed here as well as on the container branch: the `@unless`
                         above drops the whole block when the layer is present, so an
                         optimistic control with an `error` set had a message rendered
                         beneath it that nothing pointed at, and no `aria-invalid` at all.
                         Same reasoning as the group above — one region for the choice,
                         not one per segment. --}}
                    @if($error) aria-invalid="true" @endif
                    @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
                >
        @endif

        @foreach($segments as $optValue => $segment)
            {{-- Static aria-checked + tabindex mirror the initial state so
                 axe-core's pre-Alpine-init scan sees a complete radiogroup;
                 Alpine overrides reactively once it boots. --}}
            <button
                type="button"
                role="radio"
                {{-- `aria-disabled`, and not the native attribute.

                     A natively disabled button is removed from the tab order, and a
                     radiogroup whose every item is removed disappears from keyboard
                     navigation completely — a reader tabbing through the form never meets
                     it and cannot discover that the setting exists, let alone that it is
                     unavailable. `aria-disabled` says "here, and not operable", which is
                     the thing worth telling them. This is the APG's guidance for a
                     composite widget, and the reason the whole group also carries the same
                     attribute rather than a `fieldset[disabled]`.

                     The tabindex line below keeps one stop for the group, and the click and
                     key handlers gate on `disabled` so nothing is selectable. --}}
                aria-disabled="{{ $disabled ? 'true' : 'false' }}"
                aria-checked="{{ (string) $selected === (string) $optValue ? 'true' : 'false' }}"
                {{-- AlpinePayload::from, not a hand-quoted '{{ … }}': an option value
                     carrying an apostrophe ("Rock 'n' Roll") would otherwise
                     close the JS string mid-expression and break every binding
                     on this button. Same defect class already fixed on calendar. --}}
                :aria-checked="selected === {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $optValue) }} ? 'true' : 'false'"
                {{-- One tab stop even when disabled: the group has to be reachable to be
                     announced as unavailable. It sits on the selected item, which is where
                     it sits when the group is live. --}}
                tabindex="{{ (string) $selected === (string) $optValue ? '0' : '-1' }}"
                @if($fieldAutofocus && (string) $selected === (string) $optValue) autofocus @endif
                @if(! $disabled)
                    :tabindex="selected === {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $optValue) }} ? '0' : '-1'"
                    {{-- run(), not select(): the layer snapshots, writes `selected`
                         through its bind, syncs the hidden input via `after`, and
                         puts everything back if the call fails. Arrow-key
                         navigation routes here too — _focusAt() moves selection
                         with a `.click()`, so there is one path, not two. --}}
                    {{-- aria-busy on the segment, not on the group: the group is
                         not what the user is waiting on, and a busy container
                         tells a screen reader its whole subtree is unreliable. --}}
                    @if($optimisticConfig) x-bind:aria-busy="isPending" @endif
                    @click="{{ $optimisticConfig ? 'run' : 'select' }}({{ \Pushery\WireKit\Support\AlpinePayload::from((string) $optValue) }})"
                    {{-- The full documented model: both axes move selection with
                         focus and wrap at the ends, Home/End jump. A side key moves
                         toward its side, so on a page that reads from the right,
                         where the options run from there, Left Arrow goes to the next. --}}
                    @keydown.arrow-right.prevent="$wkInlineStep($event) === 1 ? focusNext($el) : focusPrevious($el)"
                    @keydown.arrow-down.prevent="focusNext($el)"
                    @keydown.arrow-left.prevent="$wkInlineStep($event) === 1 ? focusNext($el) : focusPrevious($el)"
                    @keydown.arrow-up.prevent="focusPrevious($el)"
                    @keydown.home.prevent="focusFirst()"
                    @keydown.end.prevent="focusLast()"
                @endif
                {{-- `wk-segmented-control-segment` is the marker the stylesheet's forced-colors
                     rule selects to frame the selected segment. It sits outside the resolved
                     class lists, so a personalized block cannot take it away. --}}
                @if($segment['lang'] !== null) lang="{{ $segment['lang'] }}" @endif
                {{-- The server writes the classes of the state too, as it writes `aria-checked`, so
                     the selected segment shows before Alpine starts and on a page without it. The
                     binding names both sides as an object: Alpine then takes the classes of the
                     side that is false off, the server's included, where a string only takes off
                     what Alpine added itself. Two equal sides are one look, and need no binding.
                     Alpine takes a class off by its name, so the binding names them as the class
                     attribute writes them, under their short names while compact classes are on. --}}
                class="wk-segmented-control-segment wk-touch-row {{ $segmentClasses }} {{ $sizeClasses }} {{ (string) $selected === (string) $optValue ? $segmentSelectedClasses : $segmentUnselectedClasses }}"
                @if($segmentSelectedClasses !== $segmentUnselectedClasses)
                    :class="{ {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map($segmentSelectedClasses)) }}: selected === {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $optValue) }}, {{ \Pushery\WireKit\Support\AlpinePayload::string(\Pushery\WireKit\Support\CompactClasses::map($segmentUnselectedClasses)) }}: selected !== {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $optValue) }} }"
                @endif
            >
                {{ $segment['label'] }}
            </button>
        @endforeach

        @if($optimisticConfig)
                </div>
                {{-- Outside the radiogroup, inside the optimistic scope. Rendered
                     unconditionally and starting empty: a region that arrives
                     together with its text is a new node, and nothing is
                     announced at all. --}}
                <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
            </div>
        @endif

        {{-- The end edge, mirrored: the shadow host before the sentinel, so the sentinel is the true
             end of the scroll content while the host sticks to the visible end. --}}
        <span aria-hidden="true" class="sticky end-0 z-[1] w-0 shrink-0 self-stretch pointer-events-none">
            <span x-cloak x-show="endHint" x-transition.opacity class="wk-scroll-shadow-end"></span>
        </span>
        <span x-ref="endSentinel" aria-hidden="true" class="w-px shrink-0 self-stretch -ms-px"></span>
    </div>
    {{-- Same shape as `input`: one region, error winning over hint, announced politely so
         it does not interrupt what the reader is doing. --}}
    @if($errorAwaited || $error)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. Empty, it takes no room and no track (`data-wk-field-error`,
             dist/wirekit.css). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $error ?: '' }}</p>
    @endif
    @wirekitLast(! $error && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @elseif(! $error && $inAlignedRow)
        {{-- Nothing below the control, and the track still ends here, or the row's next field would
             be pulled up into it. --}}
        <span data-wk-field-part="message" aria-hidden="true"></span>
    @endwirekitLast
</div>
