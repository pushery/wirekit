{{-- optimistic-ui: n/a — query
     It builds a query. The result is unknowable until the server answers. --}}
@props([
    'fields' => [],                 // [{key,label,type,operators?,options?}]; type: text|number|select|date|bool
    'value' => [],                  // active filters [{field,op,value}] (two-way via wire:model bridge)
    'name' => null,                 // hidden-input name for plain-form submission
    'searchable' => config('wirekit.components.filter-builder.searchable', false), // free-text search box
    // Milliseconds to wait after the last keystroke before announcing `search-change`.
    //
    // Same reasoning, same default and same escape as data-table's `searchDebounce`:
    // this input dispatches straight to whatever the host wired the event to, and the
    // documented wiring is a Livewire round trip. Without the wait that is one request
    // per character, and every answer but the last is discarded. 0 disables it.
    'searchDebounce' => config('wirekit.components.filter-builder.search-debounce', 300),
    'searchPlaceholder' => config('wirekit.components.filter-builder.search-placeholder') ?? __('wirekit::Search…'),
    'addLabel' => config('wirekit.components.filter-builder.add-label') ?? __('wirekit::Add filter'),
    'scope' => null,
    // Whether the panel that adds and edits a filter waits out of the page until it first opens. The
    // default comes from the configuration (`components.filter-builder.lazy`).
    'lazy' => config('wirekit.components.filter-builder.lazy', false),
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('filter-builder', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown.escape.window', 'x-on:keydown.escape']);

    // Operator and boolean words for the Alpine factory. `resources/js` has no translator
    // and these strings are not decoration: every one of them ends up in `chipText()`,
    // which is the accessible name of a filter chip. Same server-translates-then-hands-down
    // shape status-matrix uses for its state labels. The chips the page loads with are written
    // with the same words below.
    $filterWordList = [
        'contains' => __('wirekit::contains'),
        'is' => __('wirekit::is'),
        'isNot' => __('wirekit::is not'),
        'startsWith' => __('wirekit::starts with'),
        'endsWith' => __('wirekit::ends with'),
        'on' => __('wirekit::on'),
        'before' => __('wirekit::before'),
        'after' => __('wirekit::after'),
        'yes' => __('wirekit::Yes'),
        'no' => __('wirekit::No'),
    ];
    $filterWords = \Pushery\WireKit\Support\AlpinePayload::from($filterWordList);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `searchable="false"` would otherwise mean the opposite of what the call site reads as. The
    // prop's default is spelled as a `config()` fallback rather than a literal, which is
    // the only reason the coverage guard did not see it. The single read is a truth test
    // around the free-text search box, so the box the call site removed was still drawn.
    $searchable = BooleanProp::from($searchable, false, 'filter-builder', 'searchable');

    // Seeded from `name`: Livewire's morph matches on the id, so a fresh one each render
    // would mean destroy-and-rebuild, and the Alpine-only state — the open popover and
    // what it holds — would go with it on the next round trip.
    // A second builder with the same name on the page gets `-2`, so its popover's
    // `aria-labelledby` names its own title and not the first one's (DomId::distinct keeps
    // the first verbatim).
    $id = $attributes->has('id')
        ? $attributes->get('id')
        : \Pushery\WireKit\Support\DomId::distinct(\Pushery\WireKit\WireKit::stableId('filter-builder', $name ?? $attributes->get('name')));
    $name = $name ?? $attributes->get('name');

    // Plain lists for the directive payload, whatever the caller passed and whatever keys it had.
    // A field's own lists as well: the factory takes `options` and `operators` only as arrays of
    // records, and a filtered Collection of them would reach it as an object and offer nothing.
    // Only such a list is renumbered. A map of values to labels is another shape, which the
    // factory does not read, and it is handed on as it was. A query's models in any of these
    // lists are read as the arrays they hold, so the chips the server writes find their field,
    // their operator and the label of their option as the script does.
    $recordList = static function ($list) {
        $list = \Pushery\WireKit\Support\ListProp::records($list);

        if (! is_array($list)) {
            return $list;
        }

        foreach ($list as $key => $record) {
            if (! is_int($key) || $record === null || is_scalar($record)) {
                return $list;
            }
        }

        return array_values($list);
    };
    $fieldsArr = array_map(static function ($field) use ($recordList) {
        if (is_array($field)) {
            foreach (['options', 'operators'] as $list) {
                if (array_key_exists($list, $field)) {
                    $field[$list] = $recordList($field[$list]);
                }
            }
        }

        return $field;
    }, (array) \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::records($fields, 'filter-builder', 'fields')));
    $valueArr = (array) \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::records($value));

    // The value of a rule on a `date` field is written as the day it names (Support\DateModel). A
    // date object would reach the script as `json_encode()` writes it, a Carbon date as its instant
    // in UTC and a plain `DateTime` as an object; the chip would show that text, and the date field
    // of the popover reads neither. A rule with two ends has each written.
    $dateFields = [];

    foreach ($fieldsArr as $field) {
        if (is_array($field) && ($field['type'] ?? null) === 'date' && is_scalar($field['key'] ?? null)) {
            $dateFields[(string) $field['key']] = true;
        }
    }

    foreach ($valueArr as $index => $rule) {
        if (is_array($rule) && is_scalar($rule['field'] ?? null) && isset($dateFields[(string) $rule['field']]) && array_key_exists('value', $rule)) {
            $valueArr[$index]['value'] = is_array($rule['value'])
                ? array_map(static fn ($end) => \Pushery\WireKit\Support\DateModel::written('date', $end), $rule['value'])
                : \Pushery\WireKit\Support\DateModel::written('date', $rule['value']);
        }
    }

    // The chips as the page loads, for the moment before the script starts and for a page that
    // runs none, each with the text the script writes on it (Support\FilterChipText).
    $startChips = [];
    foreach ($valueArr as $rule) {
        if (is_array($rule)) {
            $startChips[] = \Pushery\WireKit\Support\FilterChipText::of($rule, $fieldsArr, $filterWordList);
        }
    }

    // Built from the id without whitespace (Support\DomId::valid()): a caller's `filters for orders`
    // keeps its place on the root, and the popover's `aria-labelledby` names one id.
    $popoverTitleId = \Pushery\WireKit\Support\DomId::valid((string) $id).'-popover-title';
    $valueLabelId = \Pushery\WireKit\Support\DomId::valid((string) $id).'-popover-value';

    // Whether a field offers an operator that takes a range (`range: true`). Only then does the
    // popover hold the two fields of one, and stand wide enough for them side by side.
    $offersRange = false;

    foreach ($fieldsArr as $field) {
        if (is_array($field) && is_array($field['operators'] ?? null)) {
            foreach ($field['operators'] as $operator) {
                $offersRange = $offersRange || (is_array($operator) && \Pushery\WireKit\Support\FilterChipText::takesRange($field, $operator));
            }
        }
    }

    $panelWidth = $offersRange ? 'w-[18rem] sm:w-[22rem]' : 'w-[18rem]';

    $base = WireKit::resolveClasses('filter-builder', 'base',
        'w-full font-[family-name:var(--font-wk-sans)]',
        $scope
    );

    // Active-filter chip — a pill carrying "field op value", click to edit.
    // Height matches the toolbar controls (search input + Add-filter button):
    // py-[var(--padding-wk-y-sm)] for the same vertical padding, plus a transparent
    // 1px border so the chip's border-box equals the bordered controls' box
    // exactly (otherwise the chip reads visibly shorter than the Add-filter
    // button beside it).
    $chipClasses = implode(' ', [
        'inline-flex items-center gap-[var(--gap-wk-xs)]',
        'ps-[var(--padding-wk-x-sm)] pe-1 py-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-sm)]',
        'border-[length:var(--border-wk-width)] border-transparent',
        'bg-[var(--color-wk-bg-muted)] text-[color:var(--color-wk-text)]',
        'rounded-[var(--radius-wk-full)]',
    ]);

    // Shared styling for the popover's typed operator / value controls so they
    // match <x-wirekit::input> / <x-wirekit::select> without re-rendering those
    // components inside an x-for/x-model context.
    $control = implode(' ', [
        'w-full',
        'bg-[var(--color-wk-bg-input)]',
        'text-[color:var(--color-wk-text)] text-[length:var(--text-wk-sm)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border-strong)]',
        'rounded-[var(--radius-wk-md)]',
        'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]',
        'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
    ]);

    // Select variant of $control: hide the native dropdown arrow
    // (appearance-none) and reserve space at the end (pe-8) so the custom
    // chevron overlay sits where <x-wirekit::select> puts it — otherwise the
    // raw native arrow renders flush at the far-right edge, inconsistent with
    // the rest of WireKit. Each <select> using this must sit in a `relative`
    // wrapper alongside the chevron overlay below.
    $selectControl = $control.' appearance-none pe-8';

    $controlLabel = 'block text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text-muted)] mb-[var(--space-wk-xs)]';

    /*
     * What the reader is told when the set shrinks.
     *
     * Both subtractive gestures are invisible without this: a chip disappears from a
     * bar the reader is not looking at, and Clear-all empties the whole set at once.
     * Neither reloads anything, and without an announcement a screen reader would be
     * handed nothing to notice — on the one piece of state a filter bar exists to hold.
     *
     * Assembled from placeholders here because a sentence concatenated in JavaScript
     * cannot be translated and word order is not the same in every language — the shape
     * `tags-input` and `wizard` both use.
     *
     * The optional `$status` slot below is not this: it is the developer's result count,
     * it is empty unless they fill it, and the docs say so.
     */
    $filterAnnouncements = \Pushery\WireKit\Support\AlpinePayload::from([
        'removed' => __('wirekit::Filter removed: :name'),
        'cleared' => __('wirekit::All filters cleared'),
    ]);
    // A caller's `x-ref` belongs to the caller's component, and this bag lands on our root,
    // which would keep it: CallerRef::onRoot() hands it to the root above.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes);
    // A caller's `form` goes to the field this component submits, and only there: on the
    // wrapper it is not a valid attribute and joins nothing to the form (Support\FormOwner).
    $formOwner = \Pushery\WireKit\Support\FormOwner::of($attributes);
    $attributes = $attributes->except('form');
    // A caller's `aria-labelledby` names the widget where a reader meets it, not the wrapper,
    // where it would name nothing a reader lands on.
    $callerLabelledBy = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-labelledby');
    $callerLabelledBy = is_string($callerLabelledBy) && filled($callerLabelledBy) ? $callerLabelledBy : null;
    // A caller's `aria-label` goes to the same element: on the wrapper, which has no role, ARIA
    // prohibits a name, and a reader never hears it.
    $callerLabel = \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label');
    $callerLabel = is_string($callerLabel) && filled($callerLabel) ? $callerLabel : null;

    // The wait reaches the search field's modifier as PHP casts it, so `300ms` keeps its 300,
    // and a text that holds no number is reported. A number no integer holds is no wait, and a
    // wait is at most 2147483647 ms: Alpine hands the modifier to `setTimeout`, which reads a
    // longer one as none.
    \Pushery\WireKit\Support\NumericProp::check($searchDebounce, 'filter-builder', 'searchDebounce', whole: true);
    $searchDebounceMs = min(\Pushery\WireKit\Support\NumericProp::cast($searchDebounce) ?? 0, 2147483647);
    // A lazy filter builder holds the teleport of its panel in a template of its own beside the add
    // button, whose wrapper names itself to the render hook; the browser keeps the template's
    // content out of the page until the factory builds it as the panel first opens
    // (utils/lazy-panel.js). The wrapper is an echo, since a conditional around a tag's two ends
    // would leave Livewire's markers inside the template.
    $lazy = \Pushery\WireKit\Support\BooleanProp::from($lazy, \Pushery\WireKit\Support\BooleanProp::from(config('wirekit.components.filter-builder.lazy', false)), 'filter-builder', 'lazy');
    $lazyPanelOpen = $lazy ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazy ? new \Illuminate\Support\HtmlString('</template>') : '';
@endphp

<div
    {{ $attributes->except(['id', 'name', 'class'])->whereDoesntStartWith('wire:model') }}
    {{-- Named by the caller, the builder is a group of its search, its filters and its controls. --}}
    @if(($callerLabelledBy || $callerLabel) && ! $attributes->has('role')) role="group" @endif
    id="{{ $id }}"
    {{-- The filters travel on an attribute of their own, so `x-data` renders the same on every
         update: a morph that changed it would have Alpine reset the component to the new
         expression and initialize it again, closing an open panel. The factory reads them once
         and follows Livewire's later renders of them. --}}
    x-data="wirekitFilterBuilder({ fields: {{ \Pushery\WireKit\Support\AlpinePayload::from($fieldsArr) }}, announcements: {{ $filterAnnouncements }}, words: {{ $filterWords }} })"
    data-wk-server-value="{{ \Pushery\WireKit\Support\AlpinePayload::json(array_values((array) $valueArr)) }}"
    {{-- click.outside lives on the teleported panel (it's no longer in this subtree);
         escape stays here (window-scoped, teleport-agnostic). --}}
    x-on:keydown.escape.window="isOpen && ! $event.defaultPrevented && close(true)"
    {{-- The same key on the trigger, heard on the way to the window, and on the
         panel below. An open popover closes there and the press is marked as
         handled, so a modal or a drawer around the builder stays open; the focus
         trap of that overlay reads the key before the window does. --}}
    x-on:keydown.escape="escapePanel($event)"
    data-wk-sr-host {{ $attributes->only('class')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$base])) }}
>
    {{-- The set's own live region.
         Unconditional and starting empty, both deliberately: a live region that
         arrives together with its text is a new node and announces nothing, and one
         gated on a condition is absent for exactly the readers who need it. It is not
         the `$status` slot below — that is the developer's result count, and it is
         empty until they fill it. --}}
    <div class="sr-only" aria-live="polite" aria-atomic="true" x-text="filterAnnouncement"></div>

    {{-- JSON bridge: forwards wire:model + serves plain-form submission. The
         normalized filter array is mirrored here as JSON on every change. --}}
    <input
        type="hidden"
        x-ref="model"
        @if($name) name="{{ $name }}" @endif
        {{ $attributes->whereStartsWith('wire:model') }}
        value="{{ \Pushery\WireKit\Support\AlpinePayload::json(array_values((array) $valueArr)) }}"
        :value="filtersJson()"
        @if($formOwner) form="{{ $formOwner }}" @endif
    />

    <div class="flex flex-wrap items-center gap-[var(--gap-wk-sm)]">
        @if($searchable)
            {{-- Free-text search — dispatches a bubbling `search-change` event
                 with the current term so the host can bind it independently of
                 the structured filters (keyword search vs. field filters). --}}
            <input
                type="search"
                {{-- What is typed into a search box is no input to lose: a dialog asks nothing
                     about it (utils/discard-guard.js). --}}
                data-wk-discard-ignore
                x-wk-ime
                x-ref="search"
                placeholder="{{ $searchPlaceholder }}"
                aria-label="{{ $searchPlaceholder }}"
                @input{{ $searchDebounceMs > 0 ? '.debounce.'.$searchDebounceMs.'ms' : '' }}="$dispatch('search-change', { value: $event.target.value })"
                class="wk-field {{ $control }} max-w-[16rem]"
            />
        @endif

        {{-- The chips as the page loads; the template below draws nothing until the script
             starts. The script hides them as it starts and draws its own in their place, and
             `x-show` keeps them hidden through a Livewire render as well. Text only: without the
             script a chip opens no editor and its remove button removes nothing. The wrapper gives
             up its box, so the chips stand in the toolbar's row. --}}
        @if($startChips !== [])
            <span data-wk-filter-builder-start x-show="false" class="contents">
                @foreach($startChips as $startChip)
                    <span class="{{ $chipClasses }}"><span>{{ $startChip }}</span></span>
                @endforeach
            </span>
        @endif

        {{-- Active-filter chips --}}
        <template x-for="(filter, i) in filters" :key="i">
            <span class="{{ $chipClasses }}">
                {{-- The chip body opens the edit popover. --}}
                <button
                    type="button"
                    @click="openEdit(i)"
                    {{-- :name is substituted client-side because chipText() is only known there. --}}
                    :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Edit filter: :name')) }}.replace(':name', chipText(filter))"
                    class="wk-touch-row cursor-pointer focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)]"
                >
                    <span x-text="chipText(filter)"></span>
                </button>
                {{-- Remove (×) — keyboard reachable, named per WCAG. --}}
                <button
                    type="button"
                    @click="remove(i)"
                    {{-- The marker `remove()` re-finds the surviving chips by, once the
                         splice has run. The loop is INDEX-keyed, so Alpine drops the
                         element holding the highest key and rewrites the rest in place:
                         removing the last chip destroys this button while it holds focus,
                         which is why the focus move cannot be left to the browser.

                         24px square, the WCAG 2.2 target size, as on the pills of
                         multi-select; the negative block margin keeps the chip's height. --}}
                    data-wk-filter-remove
                    :aria-label="{{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Remove filter: :name')) }}.replace(':name', chipText(filter))"
                    class="-my-[3px] inline-flex size-[var(--size-wk-target-min)] shrink-0 items-center justify-center rounded-[var(--radius-wk-full)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors cursor-pointer"
                >
                    <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 12 12" fill="currentColor"><path d="M3.05 3.05a.5.5 0 01.7 0L6 5.29l2.25-2.24a.5.5 0 01.7.7L6.71 6l2.24 2.25a.5.5 0 01-.7.7L6 6.71 3.75 8.95a.5.5 0 01-.7-.7L5.29 6 3.05 3.75a.5.5 0 010-.7z"/></svg>
                </button>
            </span>
        </template>

        {{-- Add-filter popover trigger + panel (anchored to the trigger). --}}
        <div class="relative inline-block" @if($lazy) data-wk-lazy-panel-host @endif>
            <button
                type="button"
                x-ref="trigger"
                @click="isOpen ? close() : openAdd()"
                aria-expanded="false"
                :aria-expanded="isOpen"
                aria-haspopup="dialog"
                class="wk-touch-row inline-flex items-center gap-[var(--gap-wk-xs)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border-strong)] border-dashed rounded-[var(--radius-wk-full)] hover:text-[color:var(--color-wk-text)] hover:border-[var(--color-wk-border-strong-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors cursor-pointer"
            >
                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M7 2v10M2 7h10"/></svg>
                <span>{{ $addLabel }}</span>
            </button>

            {{-- Teleported to the overlay root at the end of <body> + Floating-UI positioned (see wirekitFilterBuilder)
                 so the panel escapes any clipping/stacking ancestor and flips/shifts to
                 stay on-screen. click.outside lives here (on the panel), not the root,
                 because teleporting moves the panel out of the root's subtree. --}}
            {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
            <div
                x-show="isOpen"
                x-cloak
                x-ref="panel"
                x-transition.origin.top.left
                x-on:click.outside="closeOutside($event)"
                {{-- The two edges the teleport broke. The panel is drawn beside the
                     trigger and lives at the end of <body>, so forwards off the last
                     control the browser would leave the document, and backwards off
                     the first it would land on whatever precedes the overlay root —
                     both while this dialog is still open and painted over the page.
                     Opening moves focus in here, so without this a reader was put
                     somewhere they could not Tab out of sensibly. --}}
                x-on:keydown.tab="tabWithinPanel($event)"
                x-on:keydown.escape="escapePanel($event)"
                role="dialog"
                aria-labelledby="{{ $popoverTitleId }}"
                class="fixed z-[var(--z-wk-dropdown)] {{ $panelWidth }} max-w-[calc(100vw-2rem)] overflow-y-auto overscroll-contain p-[var(--padding-wk-x-md)] bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)] shadow-[var(--shadow-wk-lg)] space-y-[var(--space-wk-sm)]"
            >
                <p data-wk-prose-skip id="{{ $popoverTitleId }}" class="text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]"
                   x-text="editIndex === null ? {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\SlotContent::textOf($addLabel)) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Edit filter')) }}"></p>

                {{-- Field --}}
                <label class="block">
                    <span class="{{ $controlLabel }}">{{ __('wirekit::Field') }}</span>
                    <div class="relative">
                        <select x-ref="fieldSelect" x-model="draft.field" @change="onFieldChange()" class="wk-field {{ $selectControl }}">
                            <template x-for="f in fields" :key="f.key">
                                <option :value="f.key" x-text="f.label"></option>
                            </template>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-[var(--padding-wk-x-sm)]">
                            <svg class="h-4 w-4 text-[color:var(--color-wk-text-subtle)]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                        </div>
                    </div>
                </label>

                {{-- Operator (typed by field) --}}
                <label class="block">
                    <span class="{{ $controlLabel }}">{{ __('wirekit::Condition') }}</span>
                    <div class="relative">
                        <select x-model="draft.op" @change="onOperatorChange()" class="wk-field {{ $selectControl }}">
                            <template x-for="o in operatorsFor(draft.field)" :key="o.op">
                                <option :value="o.op" x-text="o.label"></option>
                            </template>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-[var(--padding-wk-x-sm)]">
                            <svg class="h-4 w-4 text-[color:var(--color-wk-text-subtle)]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                        </div>
                    </div>
                </label>

                {{-- Value editor (typed by field). An operator that takes no value hides it, and one
                     that takes a range has the two fields below in its place. --}}
                <label class="block" x-show="draftTakesValue() && ! draftTakesRange()">
                    <span class="{{ $controlLabel }}">{{ __('wirekit::Value') }}</span>
                    <template x-if="draftValueType() === 'select'">
                        <div class="relative">
                            <select x-model="draft.value" class="wk-field {{ $selectControl }}">
                                <option value="" disabled>{{ __('wirekit::Choose…') }}</option>
                                <template x-for="opt in draftOptions()" :key="opt.value">
                                    <option :value="opt.value" x-text="opt.label"></option>
                                </template>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-[var(--padding-wk-x-sm)]">
                                <svg class="h-4 w-4 text-[color:var(--color-wk-text-subtle)]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                            </div>
                        </div>
                    </template>
                    <template x-if="draftValueType() === 'bool'">
                        <div class="relative">
                            {{-- .boolean is required: a non-multiple <select> x-model reads
                                 the option's DOM value, which is always a string ("false").
                                 Without it the model holds the truthy string "false" → the
                                 chip shows "Yes" and the emitted JSON carries a string, not a
                                 boolean. apply() also coerces as a defensive net. --}}
                            <select x-model.boolean="draft.value" class="wk-field {{ $selectControl }}">
                                <option :value="true">{{ __('wirekit::Yes') }}</option>
                                <option :value="false">{{ __('wirekit::No') }}</option>
                            </select>
                            <div class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-[var(--padding-wk-x-sm)]">
                                <svg class="h-4 w-4 text-[color:var(--color-wk-text-subtle)]" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" /></svg>
                            </div>
                        </div>
                    </template>
                    <template x-if="draftValueType() === 'number' && ! draftTakesRange()">
                        <input type="number" x-wk-ime x-model.number="draft.value" class="wk-field {{ $control }}" />
                    </template>
                    <template x-if="draftValueType() === 'date' && ! draftTakesRange()">
                        <input type="date" x-wk-ime x-model="draft.value" class="wk-field {{ $control }}" />
                    </template>
                    <template x-if="draftValueType() === 'text'">
                        <input type="text" x-wk-ime x-model="draft.value" @keydown.enter.prevent="apply()" class="wk-field {{ $control }}" />
                    </template>
                </label>

                {{-- The two ends of a range, each in a field with a word of its own, in a group named
                     as the single field is. Only a builder that offers such an operator has them,
                     side by side from the `sm` width on. --}}
                @if($offersRange)
                    <template x-if="draftTakesRange()">
                        <div role="group" aria-labelledby="{{ $valueLabelId }}">
                            <span id="{{ $valueLabelId }}" class="{{ $controlLabel }}">{{ __('wirekit::Value') }}</span>
                            <div class="grid grid-cols-1 gap-[var(--gap-wk-sm)] sm:grid-cols-2">
                                <label class="block min-w-0">
                                    <span class="{{ $controlLabel }}">{{ __('wirekit::From') }}</span>
                                    <template x-if="draftValueType() === 'number'">
                                        <input type="number" x-wk-ime x-model.number="draft.value" class="wk-field {{ $control }}" />
                                    </template>
                                    <template x-if="draftValueType() === 'date'">
                                        <input type="date" x-wk-ime x-model="draft.value" class="wk-field {{ $control }}" />
                                    </template>
                                </label>
                                <label class="block min-w-0">
                                    <span class="{{ $controlLabel }}">{{ __('wirekit::To') }}</span>
                                    <template x-if="draftValueType() === 'number'">
                                        <input type="number" x-wk-ime x-model.number="draft.end" class="wk-field {{ $control }}" />
                                    </template>
                                    <template x-if="draftValueType() === 'date'">
                                        <input type="date" x-wk-ime x-model="draft.end" class="wk-field {{ $control }}" />
                                    </template>
                                </label>
                            </div>
                        </div>
                    </template>
                @endif

                {{-- Actions --}}
                <div class="flex items-center justify-end gap-[var(--gap-wk-sm)] pt-[var(--padding-wk-y-xs)]">
                    {{-- Cancel is a labeled action, so it is a button of the kit and filled, its rank in
                         `intent`; the action beside it is filled in the accent already. --}}
                    <x-wirekit::button intent="neutral" size="sm" x-on:click="close(true)">{{ __('wirekit::Cancel') }}</x-wirekit::button>
                    <button type="button" @click="apply()" :disabled="!canApply()" class="wk-touch-row px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-inverse)] bg-[var(--color-wk-accent)] rounded-[var(--radius-wk-md)] disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer" x-text="editIndex === null ? {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Add')) }} : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Apply')) }}"></button>
                </div>
            </div>
            </template>{{ $lazyPanelClose }}
        </div>

        {{-- Clear all (only when filters exist): a labeled action, so a button of the kit, filled. --}}
        <x-wirekit::button intent="neutral" size="sm" x-show="filters.length > 0" x-cloak x-on:click="clearAll()">{{ __('wirekit::Clear all') }}</x-wirekit::button>
    </div>

    {{-- Optional result-count / status slot — wrap it in aria-live in your app
         so screen readers hear the count change as filters are applied. --}}
    @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($status ?? null))
        <div class="mt-[var(--space-wk-sm)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]" aria-live="polite">{{ $status }}</div>
    @endwirekitLast
</div>
