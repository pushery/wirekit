{{-- optimistic-ui: supported
     Uses the `keep` failure exit — a refusal keeps what was typed and says so,
     because for a typed value the previous one belongs to the server and the
     new one is the user's work.

     The component's own question was whether the announcement can read anything
     back, since a password field is the one place where that would be a
     disclosure. Confirmed at the source rather than assumed: the layer's
     `_announce()` takes only the `messages` strings handed to it in this config,
     and no path builds a message from the value. The wording names no value
     either.

     Nor does the value reach the markup: this binds to the `password` property
     the component already declares, so the config carries a property name rather
     than a value. `value` in the config would have serialized a typed password
     into an x-data attribute — correct for every other field, disqualifying
     here. Binding also keeps one truth for the value instead of two, whether or
     not the strength meter is on. --}}
@props([
    // The Livewire method to call when the field should show the new value
    // before the server has agreed to it. A refusal keeps what was typed — see
    // the note above. Null leaves the component exactly as it has always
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
    // Render the label sr-only (kept as the field's accessible name) — for a
    // compact field in a toolbar or header, where the stacked visible label costs
    // a second line the layout does not have. The real <label for="…"> stays in
    // the DOM, so the name survives. Mirrors input / select / textarea / combobox.
    'hideLabel' => false,
    // Whether the label of a required field draws its asterisk. Off, the field stays required,
    // with the browser's check, and only the mark goes: a form in which every field is required
    // needs none. `required` itself stays in the bag, which carries it to the native control.
    'requiredMark' => true,
    'hint' => null,
    // Explained in a tooltip from a question mark beside the label, and read as the
    // field's description (partials/field-help).
    'help' => null,
    'error' => null,
    'size' => config('wirekit.components.password-input.size', 'md'),
    'toggle' => config('wirekit.components.password-input.toggle', true),
    'strengthMeter' => config('wirekit.components.password-input.strength-meter', false),
    'scope' => null,
    // WCAG 1.3.5 (Identify Input Purpose): a password field has to say which password it is,
    // or a password manager and an autofill heuristic have to guess — and they guess wrong on
    // a change-password form, where three fields look identical and only one is the new one.
    //
    // The default is the sign-in case, which is the overwhelming majority of uses. A
    // registration or change form passes `autocomplete="new-password"`, and `false` opts out
    // entirely for a field that is not a credential at all.
    'autocomplete' => 'current-password',

])

@aware(['announceErrors' => null, 'alignFields' => false, 'wkField' => null, 'wkFieldSet' => null])

@php
    use Pushery\WireKit\Support\BooleanProp;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $toggle = BooleanProp::from($toggle, true, 'password-input', 'toggle');
    $strengthMeter = BooleanProp::from($strengthMeter, false, 'password-input', 'strengthMeter');
    $hideLabel = BooleanProp::from($hideLabel, false, 'password-input', 'hideLabel');
    $requiredMark = BooleanProp::from($requiredMark, true, 'password-input', 'requiredMark');
    // Whether the asterisk is drawn: the field's own `requiredMark`, else the form's around
    // it (Support\AwareProp), else the prop's default. The label is told on its tag: it renders
    // from this view, where the field no longer stands above it, so its own read would find
    // only the form.
    $requiredMark = BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('requiredMark', ['form'], $requiredMark), true, 'password-input', 'requiredMark');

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
@endphp


@php
    // `announce-error` written on this control itself and true: the caller says a message will come,
    // so the error paragraph waits even where the bag files nothing under a key (FieldError::awaits()).
    $announceErrorAsked = $announceError !== null && BooleanProp::from($announceError, false, 'password-input', 'announceError');
    // announce-error precedence: explicit prop > form container (@aware announceErrors) > global config.
    $announceError = BooleanProp::from($announceError ?? $announceErrors ?? config('wirekit.a11y.announce_error', true), true);

    use Pushery\WireKit\WireKit;

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables the
    // control — the opposite of what the call site says, with no error either way.
    // Strip such flags when their value reads as false, before the bag reaches the control.
    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);
    // A list where the field takes one value, as `old()` gives one after a request that sent
    // `name[]`, is reported and left off the field (Support\FieldValue).
    $attributes = \Pushery\WireKit\Support\FieldValue::withoutLists($attributes, 'password-input');

    // The show-password button says which field it reveals, the way the clear button of an input
    // does, so a form with a password and its confirmation does not offer two buttons called
    // "Show password". A field named by the caller's `aria-label` is named all the same, and a
    // field with neither keeps the bare wording.
    $toggleField = \Pushery\WireKit\Support\SlotContent::textOf($label);
    if ($toggleField === '') {
        $toggleField = trim((string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label'));
    }
    $showPasswordLabel = $toggleField !== '' ? __('wirekit::Show :label', ['label' => $toggleField]) : __('wirekit::Show password');
    $hidePasswordLabel = $toggleField !== '' ? __('wirekit::Hide :label', ['label' => $toggleField]) : __('wirekit::Hide password');

    // The show-password button belongs to the field, so it takes the field's state, as the
    // clear and copy buttons of an input do. Read after the strip above, so `disabled="false"`
    // leaves it working.
    $fieldDisabled = $attributes->has('disabled');

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    WireKit::warnUnknownProps('password-input', $attributes->getAttributes());

    // An unknown `size` is reported (Support\StrictnessGate) and renders as `md`; a bound `null` or
    // empty string is `md` without a word.
    $size = \Pushery\WireKit\WireKit::validateProp('password-input', 'size', \Pushery\WireKit\Support\NumericProp::text($size ?: 'md'), ['md', 'sm', 'lg']);

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    $id = \Pushery\WireKit\Support\DomId::unique($attributes->get('id') ?? $attributes->get('name'), 'password-input-'); // page-unique DOM id; see Support\DomId
    // Inside a field the label points at the id this control got: a second field with the same
    // name on the page gets `-2`, and pointed at the name its label named the first control.
    if ($wkField instanceof \Pushery\WireKit\Support\FieldControl) {
        $wkField->follow($id);
    }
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

    // A caller's `x-ref` belongs to the caller's component, and this one renders its own root
    // around the field, which would take it. The name moves to `x-wk-ref`, which registers
    // the field on the root above `data-wk-ref-scope` (resources/js/utils/caller-ref.js).
    $callerRef = trim((string) $attributes->get('x-ref', ''));
    $attributes = $attributes->except('x-ref');

    // With the meter on, the field binds `password` for the meter, and a caller's `x-model` written
    // beside it would be a second one: the parser keeps the first, and the caller's binding is gone.
    // It moves to the root, which hands `password` to it through `x-modelable`, so the caller's
    // model, the meter and the field hold one value, and a form reset still reaches all three
    // through the field's own binding.
    $rootModel = $strengthMeter ? $attributes->whereStartsWith('x-model') : new \Illuminate\View\ComponentAttributeBag([]);
    $attributes = $attributes->except(array_keys($rootModel->getAttributes()));
    // On the root it is read in the scope around it, where the caller's names are (CallerModel).
    $rootModel = \Pushery\WireKit\Support\CallerModel::aroundRoot($rootModel);
    // Without the meter the caller's `x-model` stays on the field, inside this root, where `.parent`
    // would still find this component's names: as `x-wk-model` it is read above the root, which
    // marks the boundary (CallerModel::onField()).
    $attributes = \Pushery\WireKit\Support\CallerModel::onField($attributes);
    $modelScope = \Pushery\WireKit\Support\CallerModel::binds($attributes);

    // A field around this control with its error off turns it off here too (Support\FieldControl::errorOf()).
    $error = \Pushery\WireKit\Support\FieldControl::errorOf($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, $error);

    $errorMessage = \Pushery\WireKit\Support\FieldGroup::entryMessage($wkFieldSet, $errors ?? null, $errorName, $error);
    $hasError = $errorMessage !== null;
    // `announce-error` keeps the error paragraph waiting on the page, empty, only where a message
    // from the bag can still arrive: the field reads it under a key and its error is not off
    // (FieldError::awaits()). A message given directly shows in the paragraph with or without a key.
    $errorAwaited = $announceError && \Pushery\WireKit\Support\FieldError::awaits($errorName, $error, $announceErrorAsked);

    // Base input classes — same as standard input
    $inputClasses = WireKit::resolveClasses('password-input', 'base', implode(' ', [
        'block w-full',
        'font-[family-name:var(--font-wk-sans)]',
        'tracking-[var(--font-wk-letter-spacing)]',
        'bg-[var(--color-wk-bg-input)]',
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
        // A field marked `aria-invalid="true"` from outside, by a page that writes one message for
        // this field and its confirmation, draws the colors of `error` without a message of its
        // own. These come after the pointer's color in the stylesheet, so they hold under the
        // pointer too.
        '[&[aria-invalid=true]]:border-[var(--color-wk-border-error)]',
        '[&[aria-invalid=true]:focus-visible]:ring-[var(--color-wk-danger-text)]',
        'disabled:opacity-[var(--opacity-wk-disabled)]',
        'disabled:cursor-not-allowed',
        $toggle ? 'pe-[var(--size-wk-md)]' : '',
    ]), $scope);

    // Each state names its own focus-ring color and the base list names none: two ring colors on
    // one element are decided by the stylesheet's order, which put the resting ring over the error one.
    $stateClasses = $hasError
        ? 'border-[var(--color-wk-border-error)] focus-visible:ring-[var(--color-wk-danger-text)]'
        // Hover belongs to the resting state only, so an error border keeps its color under
        // the pointer.
        : 'border-[var(--color-wk-border-strong)] hover:border-[var(--color-wk-border-strong-hover)] focus-visible:ring-[var(--color-wk-ring)]';

    $sizeClasses = match ($size) {
        'sm' => implode(' ', [
            'h-[var(--size-wk-sm)]',
            'px-[var(--padding-wk-x-sm)]',
            'text-[length:var(--text-wk-sm)]',
            'rounded-[var(--radius-wk-sm)]',
        ]),
        'lg' => implode(' ', [
            'h-[var(--size-wk-lg)]',
            'px-[var(--padding-wk-x-lg)]',
            'text-[length:var(--text-wk-lg)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
        default => implode(' ', [
            'h-[var(--size-wk-md)]',
            'px-[var(--padding-wk-x-md)]',
            'text-[length:var(--text-wk-md)]',
            'rounded-[var(--radius-wk-md)]',
        ]),
    };

    $describedBy = trim(
        ($hint && !$hasError ? $id . '-hint' : '') . ' '
        . ($hasError ? $id . '-error' : '') . ' '
        . ($strengthMeter ? $id . '-strength' : '')
    );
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
    $fieldRequired = \Pushery\WireKit\Support\FieldControl::requiredBy($wkField instanceof \Pushery\WireKit\Support\FieldControl ? $wkField : null, (bool) $attributes->get('required', false));
    $describedBy = trim($describedBy.' '.($helpId ?? ''));

    // The four rungs of the meter, resolved server-side so they are translatable
    // and visible to every `__()` extractor — a literal inside the x-data would be
    // neither. Handed to the factory rather than read from it, for the same reason
    // the toggle's labels are: the package has no locale at the moment its
    // JavaScript is bundled.
    //
    // Each rung names the subject, not just the grade. A live region reads its text
    // with no surrounding context, so a lone "Good" tells a reader nothing about
    // what was good — and a one-word entry in a flat catalog is also the shape an
    // application most easily re-words underneath us.
    //
    // Only emitted when the meter is on: four strings in the x-data of every
    // password field that has no meter is markup nobody reads.
    $strengthLabels = $strengthMeter
        ? \Pushery\WireKit\Support\AlpinePayload::from([
            __('wirekit::Weak password'),
            __('wirekit::Fair password'),
            __('wirekit::Good password'),
            __('wirekit::Strong password'),
        ])
        : null;

    // `failure: 'keep'` is what makes this component eligible at all. A
    // rollback here would delete a typed password, and re-typing one is the most
    // expensive re-entry any field can ask for.
    //
    // `bind` rather than `value`: the property already exists on the component
    // this layer nests inside, so the config names it instead of carrying it.
    // That is the ordinary reason — and here it is also the safe one, because a
    // `value` would have written the typed password into an x-data attribute.
    $optimisticConfig = $optimistic === null ? null : \Pushery\WireKit\Support\AlpinePayload::from([
        'bind' => 'password',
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
            // Names no value, and that is load-bearing here rather than a
            // stylistic choice: this is the one field where quoting what was
            // typed would be a disclosure.
            'kept' => __('wirekit::Could not save. Your entry is still here.'),
        ],
        'errorRegion' => \Pushery\WireKit\Support\CssIdentifier::idSelector($id.'-error'),
    ]);

    // While it has an error, the component writes `aria-invalid="true"` itself, so a caller's copy
    // is left out of the attributes it spreads and the tag carries the attribute once.
    if ($hasError) {
        $attributes = $attributes->except('aria-invalid');
    }

    // A caller's `min-w-*` holds on a touch screen too, where the stylesheet's floor of 44px would
    // replace it: the mark hands the minimum width back to the classes (dist/wirekit.css).
    $ownMinWidth = \Pushery\WireKit\Support\UtilityClasses::callerSets($attributes, 'min-width', ['all']);

    // A width of the caller's own moves to a box around the field and its button, and the margins go
    // with it, so the button stands on the field whatever the width (UtilityClasses::fieldBox()). The
    // line around the box lets `w-auto` and `mx-auto` act on it as they did on the field.
    [$boxClasses, $fieldClasses] = \Pushery\WireKit\Support\UtilityClasses::fieldBox(\Illuminate\Support\Arr::toCssClasses($attributes->get('class')));
    $boxClass = \Pushery\WireKit\Support\CompactClasses::map('relative');
    $lineStart = $lineEnd = '';

    if ($boxClasses !== '') {
        $attributes = new \Illuminate\View\ComponentAttributeBag([...$attributes->getAttributes(), 'class' => $fieldClasses]);
        $boxKit = \Pushery\WireKit\Support\UtilityClasses::yieldToCaller(new \Illuminate\View\ComponentAttributeBag(['class' => $boxClasses]), 'relative shrink-0 w-full');
        // The caller's classes arrive escaped, so nothing is encoded twice.
        $boxClass = new \Illuminate\Support\HtmlString(e(trim(\Pushery\WireKit\Support\CompactClasses::map($boxKit).' '.$boxClasses), false));
        $lineStart = new \Illuminate\Support\HtmlString('<div class="'.e(\Pushery\WireKit\Support\CompactClasses::map('flex')).'">');
        $lineEnd = new \Illuminate\Support\HtmlString('</div>');
    }
@endphp

{{-- The toggle and the meter live in resources/js/components/password-input.js.
     They cannot live here: an inline object literal carrying a getter and a
     method is not an expression Alpine's CSP parser accepts, and under a strict
     policy the element would get an empty scope, leaving the show/hide button and
     the whole meter dead with no error to say why. --}}
<div {{ $outerAttributes }} @if($inAlignedRow) data-wk-field @endif @class(['relative min-w-0', 'space-y-1.5' => $optimisticConfig === null || $inAlignedRow, 'flex flex-col gap-1.5' => $optimisticConfig !== null && ! $inAlignedRow]) @if($callerRef !== '' || $modelScope) data-wk-ref-scope @endif @if($rootModel->getAttributes() !== []) x-modelable="password" {{ $rootModel }} @endif x-data="wirekitPasswordInput({ strengthMeter: {{ $strengthMeter ? 'true' : 'false' }}@if($strengthLabels !== null), strengthLabels: {{ $strengthLabels }}@endif })">
@if($optimisticConfig)
    {{-- The layer nests inside the component that owns the value, because a
         nested Alpine component reads and writes its parent's properties
         through `this` and never the reverse — so `bind: 'password'` only
         resolves in this direction.

         `display: contents` keeps label, field and meter parts of the field's own
         layout, where a real box would make them one. A `space-y` stack reaches only the
         children of the element it is on, here this wrapper alone, which has no box to
         take a margin, so with the layer the field spaces its parts with a flex gap. In a
         row that lines its fields up the row's tracks space them, as without the layer. --}}
    <div x-data="wirekitOptimistic({{ $optimisticConfig }})" style="display: contents">
@endif
    @if($label)
        {{-- The asterisk flag is read from the bag rather than declared as a prop, deliberately:
             declaring it would pull `required` out of the bag, and the bag is what carries the
             attribute to the native control below. A bare `required` lands in the bag as
             `true`, so this reads it without consuming it. --}}
        <x-wirekit::label :help="$help" :help-id="$helpId" :help-field="$name !== '' ? $name : $id" :for="$id" :required="(bool) $attributes->get('required', false)" :required-mark="$requiredMark" :class="$hideLabel ? 'sr-only' : ''">{{ $label }}<x-slot:after>{{ $labelAfter ?? '' }}</x-slot:after></x-wirekit::label>
    @endif
    @if($inAlignedRow && (! $label || $hideLabel))
        {{-- An empty label track in a row that lines its fields up, held so that the field stays on
             the middle one. --}}
        <span data-wk-field-part="label" aria-hidden="true"></span>
    @endif

    {{ $lineStart }}<div class="{{ $boxClass }}">
        <input
            {{-- The static type comes first and is not decoration. With only the binding,
                 an <input> has no type until Alpine builds the scope — and an input with
                 no type is `text` per HTML. So the field rendered the password in the
                 clear on first paint, under a CSP that blocks the expression, and with
                 JavaScript off entirely. Alpine's x-bind:type overwrites it the moment
                 the scope exists, so the hydrated DOM is unchanged; only the states
                 before and without hydration change, and they change to the one the
                 component documents. --}}
            type="password"
            :type="showPassword ? 'text' : 'password'"
            @if($autocomplete !== null && ! \Pushery\WireKit\Support\BooleanProp::isFalse($autocomplete))
                autocomplete="{{ $autocomplete }}"
            @endif
            id="{{ $id }}"
            @if($name !== '') name="{{ $name }}" @endif
            {{-- The factory reads the field after a form reset, which `x-model` never hears of. --}}
            x-ref="field"
            @if($strengthMeter) x-model="password" @endif
            @if($hasError) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
            @if($fieldRequired) aria-required="true" @endif
            @if($optimisticConfig)
                x-bind:aria-busy="isPending"
                {{-- `change`, not `input`: typing fires input per keystroke, and
                     the event that ends the input is leaving the field. --}}
                x-on:change="run($event.target.value)"
            @endif
            @if($callerRef !== '') x-wk-ref="{{ $callerRef }}" @endif
            @if($ownMinWidth) data-wk-own-min-width @endif
            {{-- wk-field: 16px iOS-zoom floor on phones (dist/wirekit.css) --}}
            {{ $attributes->except('type')->except('aria-describedby')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-field', $inputClasses, $stateClasses, $sizeClasses])) }}
        />

        {{-- Toggle visibility button --}}
        @wirekitLast($toggle)
            <button
                type="button"
                {{-- wk-touch-target: a centered, invisible 44x44 ::before under `pointer: coarse`.
                     The button is 36px wide at phone widths -- narrower than the bar this library
                     states for itself -- and the expander is exactly the mechanism for that: an
                     icon button whose painted box stays small. It is outside any class seam a
                     developer can replace, like `wk-field`, because a floor that an override can
                     remove is not a floor. --}}
                class="wk-touch-target absolute inset-y-0 end-0 flex items-center px-[var(--padding-wk-x-sm)] cursor-pointer rounded-[var(--radius-wk-sm)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)] transition-colors duration-[var(--transition-wk-duration)]"
                @if($fieldDisabled) disabled @endif
                @click="showPassword = !showPassword"
                {{-- The static aria-label guards the pre-Alpine render (axe scans the
                     DOM before hydration may complete); the bound one below overrides
                     it once the scope exists. "Show password" is the state the markup
                     actually represents: the factory seeds `showPassword: false`, so
                     the field ships masked.

                     No `aria-pressed`. The name already carries the state, since it
                     says what the button will do, "Show password" or "Hide password",
                     and a toggle that reports its state twice reports it ambiguously:
                     "Hide password, pressed" leaves a reader to work out whether
                     pressed means the password is shown or that they pressed hide.
                     The carousel's play/pause button dropped its pressed state for
                     the same reason. --}}
                aria-label="{{ $showPasswordLabel }}"
                :aria-label="showPassword ? {{ \Pushery\WireKit\Support\AlpinePayload::from($hidePasswordLabel) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from($showPasswordLabel) }}"
            >
                {{-- Eye icon (show) --}}
                <svg x-show="!showPassword" aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M1 8s2.5-5 7-5 7 5 7 5-2.5 5-7 5-7-5-7-5z"/>
                    <circle cx="8" cy="8" r="2"/>
                </svg>
                {{-- Eye-off icon (hide) --}}
                <svg x-show="showPassword" x-cloak aria-hidden="true" class="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5">
                    <path d="M1 8s2.5-5 7-5 7 5 7 5-2.5 5-7 5-7-5-7-5z"/>
                    <circle cx="8" cy="8" r="2"/>
                    <path d="M2 14L14 2" stroke-width="2"/>
                </svg>
            </button>
        @endwirekitLast
    </div>{{ $lineEnd }}

    {{-- In an aligned row the strength meter and the message stand in one element, the row's
         third track: a second element would have no track of its own. Empty, it holds the
         track. --}}
    @if($inAlignedRow)
        <div data-wk-field-messages class="space-y-1.5 min-w-0">
    @endif
    {{-- Strength meter — 4 bars that fill based on password complexity score.
         Score: +1 for length≥8, +1 mixed case, +1 digit, +1 symbol. --}}
    @if($strengthMeter)
        {{-- role="meter" carries the value: four bars whose only difference is a
             tint say nothing to a reader, and an empty live region here would
             leave the field's own `aria-describedby` pointing at an element that
             describes nothing.

             The static aria-valuenow is the same pre-hydration guard the toggle
             uses: a meter without a value is an incomplete role, and a scan that
             runs before Alpine has built the scope sees exactly that state.
             aria-valuetext because "2 of 4" is a number nobody can act on. --}}
        <div
            role="meter"
            aria-label="{{ __('wirekit::Password strength') }}"
            aria-valuemin="0"
            aria-valuemax="4"
            aria-valuenow="0"
            :aria-valuenow="strength"
            {{-- Its own getter, not `strengthLabel`: the label is '' on an untouched
                 field, and Alpine sets an empty string rather than removing the
                 attribute, so the label would ship `aria-valuetext=""`, which looks
                 in the DOM exactly like an attribute somebody thought about.
                 The getter returns false there, which is what Alpine removes on,
                 and the hydrated meter then matches the static one above. --}}
            :aria-valuetext="strengthValueText"
            class="flex gap-[var(--gap-wk-xs)]"
        >
            {{-- The bars the standalone strength-meter draws too, from one partial. --}}
            @include('wirekit::components.partials.strength-bars', ['count' => 4, 'colors' => []])
        </div>

        {{-- The described-by target, and the only thing a reader hears when the
             score changes while the field has focus. It renders empty and stays in
             the DOM: a live region that arrives together with its text is a new
             node, and a new node announces nothing.

             Separate from the meter above rather than merged into it, because a
             role="meter" is not a live region and an element cannot be both. --}}
        <span id="{{ $id }}-strength" class="sr-only" role="status" aria-live="polite" x-text="strengthLabel"></span>
    @endif

    @php
        $errorShown = $hasError && $errorMessage;
    @endphp
    @if($errorAwaited || $errorShown)
        {{-- With `announce-error` the error paragraph stands in the field from the first render, empty
             while there is no error, so a message a Livewire update brings changes a live region the
             page already has and is announced. It comes first among the messages, and empty it takes
             no room (see input). --}}
        <p data-wk-prose-skip data-wk-field-error id="{{ $id }}-error" @if($announceError) aria-live="polite" aria-atomic="true" @endif class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-danger-text)]">{{ $errorShown ? $errorMessage : '' }}</p>
    @endif
    @if(! $errorShown && $hint)
        <p data-wk-prose-skip id="{{ $id }}-hint" class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $hint }}</p>
    @endif
    @if($inAlignedRow)
        </div>
    @endif

@if($optimisticConfig)
        {{-- Rendered unconditionally and starting empty: a live region that
             arrives together with its text is a new node, and nothing is
             announced at all. --}}
        <div class="sr-only" data-wk-optimistic-announcer aria-live="assertive" aria-atomic="true" x-text="announcement"></div>
    </div>
@endif
</div>
