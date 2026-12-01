{{-- optimistic-ui: n/a — client-only
     Open state and the list it was given. --}}
@props([
    'items' => [],                  // [{id,type,title,body?,timeLabel?,read?,group?,href?,actionLabel?}]
    'groupBy' => config('wirekit.components.notification-center.group-by', 'none'), // none | time | type ('time' groups by each item's `group` label)
    // Panel heading, bell name — and the switch that makes the list a landmark.
    //
    // Four elements read this and only one of them is gated on it. The trigger, the panel and
    // the heading are always named, so the fallback below survives for them; the scrolling list
    // becomes `role="region"` only when the caller supplied a title, because the derived
    // "Notifications list" was identical on every unnamed center on a page (axe:
    // `landmark-unique`).
    'title' => null,
    'filters' => config('wirekit.components.notification-center.filters', false), // show type-filter tabs
    'realtimeEvent' => null,        // window event name to listen for new items
    'open' => false,                // start with the panel open (inline embeds / demos)
    'seeAllHref' => null,           // footer "see all" link
    // A check where the unread dot stands, on a read notification, with "Read." for a screen
    // reader. `false` leaves a read row with nothing in that place.
    'readMarker' => true,
    // "Delete read" in the panel's head: takes the read notifications out of the list and names
    // their ids in a bubbling `notification-delete-read`, for the application to delete them.
    'deleteRead' => false,
    // Whether "Delete read" asks first, in an alert dialog of the kit: a destructive action asks
    // before it runs. `false` deletes at once, for a panel where the question stands in the way.
    'confirmDeleteRead' => true,
    // Both defaults resolve through the catalog, the way faq's `label` does. They were
    // English literals, so a German application rendered a fully translated panel with
    // an English footer link and an English empty state — the catalog that would have
    // fixed it was already installed; the strings simply never asked.
    'seeAllLabel' => __('wirekit::See all'),
    'emptyText' => __("wirekit::You're all caught up"),
    'name' => null,                 // hidden-input name mirroring the unread count
    // How the panel is opened: `bell`, the icon button; `row`, an entry of a navigation with the
    // bell, the title and the unread count, in the look of a sidebar item, for a center that stands
    // among the entries of a sidebar; or `rail`, an entry of an app rail drawn by the rail's own
    // entry, the bell alone in a narrow rail and with the title in a wide one. Without it the
    // configured trigger, `bell` unless the project names another, so an application sets it once
    // for a center it does not render itself.
    'trigger' => config('wirekit.components.notification-center.trigger', 'bell'),
    // Whether the panel waits out of the page until the pointer or the focus reaches the trigger,
    // or the panel opens. A page with a center that is rarely opened then starts no part of its
    // panel with the page. The default comes from the configuration
    // (`components.notification-center.lazy`).
    'lazy' => config('wirekit.components.notification-center.lazy', false),
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('notification-center', $attributes->getAttributes());

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:keydown.escape', 'x-on:keydown.escape.window']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $open = BooleanProp::from($open, false, 'notification-center', 'open');
    // Same contract, different spelling of the default: a `config()` fallback declares a
    // boolean as surely as a literal does. This one gates the whole filter strip above the
    // list, so the string 'false' rendered a control row the call site had turned off.
    $filters = BooleanProp::from($filters, false, 'notification-center', 'filters');
    $readMarker = BooleanProp::from($readMarker, true, 'notification-center', 'readMarker');
    $deleteRead = BooleanProp::from($deleteRead, false, 'notification-center', 'deleteRead');
    $confirmDeleteRead = BooleanProp::from($confirmDeleteRead, true, 'notification-center', 'confirmDeleteRead');

    $groupBy = WireKit::validateProp('notification-center', 'groupBy', $groupBy, ['none', 'time', 'type']);
    $trigger = WireKit::validateProp('notification-center', 'trigger', $trigger, ['bell', 'row', 'rail']);
    // Whether the row stands in a sidebar that can collapse to an icon rail, and so in a tooltip
    // that names the bell there. It is the sidebar's own `collapsible`, read from that family
    // only (Support\AwareProp): a `sidebar.group` around the row folds its entries, never the rail.
    $bellInTip = $trigger === 'row'
        && BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('collapsible', ['sidebar'], false), false, 'sidebar', 'collapsible');
    // The row's layout for the folded column is written only where its sidebar can fold, as a
    // sidebar item decides it: a row that renders without its sidebar on the stack writes it.
    $folds = \Pushery\WireKit\Support\AwareProp::within(['sidebar']) !== true
        || BooleanProp::from(\Pushery\WireKit\Support\AwareProp::read('collapsible', ['sidebar'], false), false);
    // The dot the row's counter becomes in the folded column (partials.notification-center-row-trigger).
    $rowCounterFold = $folds ? ' '.implode(' ', [
        'group-data-[collapsed]/wk-sidebar:absolute',
        'group-data-[collapsed]/wk-sidebar:top-[var(--padding-wk-y-sm)]',
        'group-data-[collapsed]/wk-sidebar:end-[var(--padding-wk-x-sm)]',
        'group-data-[collapsed]/wk-sidebar:ms-0',
        'group-data-[collapsed]/wk-sidebar:p-0',
        'group-data-[collapsed]/wk-sidebar:h-2',
        'group-data-[collapsed]/wk-sidebar:w-2',
    ]) : '';
    // Seeded from `name`: Livewire's morph matches on the id, so a fresh one each render
    // would mean destroy-and-rebuild, and the Alpine-only state — the open panel, the
    // active filter — would go with it on the next round trip.
    // A second center with the same name on the page gets `-2`, so its panel's
    // `aria-labelledby` names its own title and not the first one's (DomId::distinct keeps
    // the first verbatim).
    $id = $attributes->has('id')
        ? $attributes->get('id')
        : \Pushery\WireKit\Support\DomId::distinct(\Pushery\WireKit\WireKit::stableId('notification-center', $name ?? $attributes->get('name')));
    $name = $name ?? $attributes->get('name');

    // A plain list for the payload, whatever the caller passed: an array, a Collection, a lazy
    // one or a paginator, which hands over the notifications of its page. Each notification
    // carries the keys the panel reads and no other, because the list is written into the page:
    // a notification built from a model would otherwise put each of its attributes there.
    $itemsArr = (array) \Pushery\WireKit\Support\ListProp::renumbered(\Pushery\WireKit\Support\ListProp::only(
        $items,
        ['id', 'type', 'title', 'body', 'timeLabel', 'read', 'group', 'href', 'actionLabel'],
        'notification-center', 'items',
    ));
    // A notification's id comes back from the script with each event the panel sends, so one
    // beyond what a script's number holds exactly travels as its digits (Support\ExactIds).
    $itemsArr = \Pushery\WireKit\Support\ExactIds::in($itemsArr, 'id');
    // Server-side unread count for the no-flash initial badge.
    $serverUnread = collect($itemsArr)->reject(fn ($i) => (bool) (((array) $i)['read'] ?? false))->count();

    // The ids below are built from the id without whitespace (Support\DomId::valid()): a caller's
    // `team inbox` keeps its place on the root, and each `aria-labelledby` names one id per part.
    $idBase = (string) \Pushery\WireKit\Support\DomId::valid((string) $id);
    $titleId = $idBase.'-title';
    // The question before Delete read, named after this panel: the dialog stands in the overlay
    // root, outside the panel, so its yes comes back as an event that names the question.
    $deleteReadAsks = $deleteRead && $confirmDeleteRead;
    $deleteReadQuestion = $idBase.'-delete-read-question';
    // Where the focus goes after the yes, the button that asked being gone: this panel's list. An
    // attribute selector, which takes any id the caller gives without escaping it for CSS.
    $deleteReadListId = $idBase.'-list';
    $deleteReadFocusTo = '[id="'.$deleteReadListId.'"]';

    // The footer link is named by its own text and the panel's title, `See all Notifications`:
    // alone in the footer, `See all` carries no sentence, paragraph, list item or table cell that
    // says where it goes, which is the context WCAG 2.4.4 allows, and a link list read it bare.
    // Its own text comes first, so the words a voice user reads aloud still start the name.
    $seeAllId = $idBase.'-see-all';
    // A group's label names the group's list, by an id that is bound per group inside the panel.
    $groupLabelId = \Pushery\WireKit\Support\AlpinePayload::string($idBase.'-group-').' + groupIndex';

    // The display title, resolved once. The raw `$title` stays the record of whether the caller
    // supplied one — that is what the list's landmark role is gated on — while everything that
    // must always carry a name renders this.
    $titleResolved = filled($title) ? $title : __('wirekit::Notifications');

    $base = in_array($trigger, ['row', 'rail'], true)
        // A row takes the width of its column, as the entries around it do.
        ? WireKit::resolveClasses('notification-center', 'base-row', 'relative block w-full font-[family-name:var(--font-wk-sans)]', $scope)
        : WireKit::resolveClasses('notification-center', 'base', 'relative inline-block font-[family-name:var(--font-wk-sans)]', $scope);

    // The row trigger in the look of a sidebar item: its height floor, padding, rounding, resting
    // color, hover and focus ring, and the centering of its lone icon in a collapsed rail.
    $rowTriggerClasses = WireKit::resolveClasses('notification-center', 'row-trigger', implode(' ', [
        'relative flex w-full items-center gap-[var(--space-wk-nav-icon-gap)]',
        ...($folds ? ['group-data-[collapsed]/wk-sidebar:justify-center'] : []),
        'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]',
        'min-h-[calc(1lh_+_var(--padding-wk-y-sm)_*_2)]',
        'rounded-[var(--radius-wk-nav-item)]',
        'text-[color:var(--color-wk-text-muted)]',
        'hover:bg-[var(--color-wk-bg-active)]',
        'hover:text-[color:var(--color-wk-text)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'cursor-pointer',
    ]), $scope);

    $tab = 'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)] rounded-[var(--radius-wk-full)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] cursor-pointer transition-colors';

    // Shared row chrome for both row variants (a real <a> when the item carries
    // an href, a <button> otherwise) — one interactive element per row.
    $row = 'w-full flex items-start gap-[var(--space-wk-sm)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] text-start hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-inset transition-colors cursor-pointer border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]';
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
    // A lazy center holds the teleport of its panel in a template of its own, which the browser
    // keeps out of the page until the factory builds it (utils/lazy-panel.js). The wrapper is an
    // echo rather than a block: Livewire writes no morph markers around an echo, and a marker
    // inside the template's content would be built with the panel. The root names itself to the
    // render hook and builds on the pointer or the focus: the panel is teleported out, so the
    // root's area is the trigger's.
    $lazy = \Pushery\WireKit\Support\BooleanProp::from($lazy, \Pushery\WireKit\Support\BooleanProp::from(config('wirekit.components.notification-center.lazy', false)), 'notification-center', 'lazy');
    $lazyPanelOpen = $lazy ? new \Illuminate\Support\HtmlString('<template data-wk-lazy-panel>') : '';
    $lazyPanelClose = $lazy ? new \Illuminate\Support\HtmlString('</template>') : '';
@endphp

<div
    {{ $attributes->except(['id', 'name', 'class', 'aria-labelledby', 'aria-label'])->whereDoesntStartWith('wire:model') }}
    id="{{ $id }}"
    {{-- State-mutating demo (open/close, mark-read, realtime): opt into the docs
         replay affordance so a "used-up" preview can be reset (mirrors alert/badge). --}}
    data-replayable="true"
    {{-- The notifications travel on an attribute of their own, so `x-data` renders the same
         on every update: a morph that changed it would have Alpine reset the component to the
         new expression and initialize it again, closing an open panel each time one arrived.
         The factory reads them once and follows Livewire's later renders of them. --}}
    data-wk-items="{{ \Pushery\WireKit\Support\AlpinePayload::json($itemsArr) }}"
    x-data="wirekitNotificationCenter({ latestLabels: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\PluralPhrases::from('wirekit::unread. Latest:')) }}, bellNames: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\PluralPhrases::from('wirekit:::title, :count unread', null, ['title' => \Pushery\WireKit\Support\SlotContent::textOf($titleResolved)])) }}, locale: {{ \Pushery\WireKit\Support\AlpinePayload::from(\Pushery\WireKit\Support\IcuLocale::tag()) }}, otherGroupLabel: {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit::Other')) }}, groupBy: {{ \Pushery\WireKit\Support\AlpinePayload::string($groupBy) }}, open: {{ filter_var($open, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false' }}@if($realtimeEvent), realtimeEvent: {{ \Pushery\WireKit\Support\AlpinePayload::string($realtimeEvent) }}@endif })"
    {{-- click.outside lives on the teleported panel (it's no longer in this subtree).
         Escape is heard on the bell here, in the panel below, and on the window for a
         press from anywhere else. The bell and the panel mark the press they close on,
         so a modal or a drawer around the bell stays open; the window listener leaves a
         press alone that something else already handled (escapeFlyout()). --}}
    x-on:keydown.escape="escapeFlyout($event)"
    x-on:keydown.escape.window="escapeFlyout($event)"
    {{-- The yes of the question before Delete read. The dialog stands in the overlay root, outside
         this scope, and its yes names the question, so a second panel on the page deletes nothing;
         the panel reads the name to stay open while the question is asked. --}}
    @if($deleteReadAsks) data-wk-delete-read-question="{{ $deleteReadQuestion }}" x-on:wirekit:notification-delete-read-confirmed.window="$event.detail.question === {{ \Pushery\WireKit\Support\AlpinePayload::from($deleteReadQuestion) }} && deleteRead()" @endif
    {{ $attributes->only('class')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$base])) }}
    @if($lazy) data-wk-lazy-panel-host x-on:pointerenter="preparePanel()" x-on:focusin="preparePanel()" @endif
>
    {{-- For a `name` or a `wire:model`: the root leaves the binding off, so without this field
         a binding on the tag would reach no element. --}}
    @if(filled($name) || $attributes->whereStartsWith('wire:model')->isNotEmpty())
        {{-- Mirrors the live unread count for a wire:model bridge. --}}
        {{-- Static value as well as the bound one: the field is empty until Alpine
         boots, and a form submitted in that window sends nothing while the
         visible control already shows the value. Both come from the same PHP
         expression that feeds the factory, so they cannot drift. --}}
        <input type="hidden" x-ref="model" @if(filled($name)) name="{{ $name }}" @endif {{ $attributes->whereStartsWith('wire:model') }} value="{{ $serverUnread }}" :value="unreadCount" @if($formOwner) form="{{ $formOwner }}" @endif />
    @endif

    {{-- Screen-reader announcement for new notifications. Fed from the same
         Alpine state as the badge; the text carries the latest item's title (items[0])
         so a fresh notification re-announces even when the count is unchanged — a
         count-only region would stay silent when one notification replaces another.
         Polite (never assertive): a notification must not interrupt the user. --}}
    <p data-wk-prose-skip class="sr-only" role="status" aria-live="polite" aria-atomic="true"
       x-text="summaryLine"></p>

    @if($trigger === 'row')
    {{-- In a sidebar that collapses to an icon rail, the row stands in a tooltip with its title,
         as a sidebar item does: collapsed, the rail shows the bell alone, and the tooltip names it
         for a reader holding a pointer. It shows while the rail is collapsed and the panel is
         shut, and a press closes it, so it never covers the panel that opens beside the row.
         `$data`, not a bare `collapsed`: where no scope defines it, the tooltip stays disabled.
         `$data.close()` for the same reason: a bare `close` that finds no scope is `window.close`.
         A sidebar that cannot collapse never hides the title, so its row is not wrapped. --}}
    @if($bellInTip)
        <x-wirekit::tooltip
            :text="\Pushery\WireKit\Support\SlotContent::textOf($titleResolved)"
            placement="right"
            focusable-trigger="false"
            class="w-full"
            data-wk-ref-scope
            x-bind:data-wk-tooltip-disabled="! $data.collapsed || panelOpen"
            x-on:click="$data.close()"
        >@include('wirekit::components.partials.notification-center-row-trigger')</x-wirekit::tooltip>
    @else
        @include('wirekit::components.partials.notification-center-row-trigger')
    @endif
    @elseif($trigger === 'rail')
    {{-- An entry of an app rail, drawn by the rail's own entry: the bell, the title and the unread
         count, in every labeling mode the rail has. Narrow, the entry is the bell with its name in a
         tooltip; wide, the bell and the title. The count follows the center live (`live-badge`).

         Wired as the row is, and for the same reasons: the entry may stand in a tooltip of its own,
         and `aria-expanded` has to read `panelOpen`, since the tooltip has an `isOpen` of its own.
         `x-on:`/`x-bind:` rather than `@`/`:`, because on a component tag Blade reads those itself.

         The entry is a part of the rail, so it hands a caller's `x-ref` on above the nearest boundary,
         and the nearest one around it is the rail's root: the bell was filed above the rail, or on
         nothing where no root stands there, and the panel was never placed. The element around the
         entry is the boundary the row's tooltip is, so the bell is filed on this center. --}}
    @php($railTitle = \Pushery\WireKit\Support\SlotContent::textOf($titleResolved))
    <div data-wk-ref-scope style="display: contents">
    <x-wirekit::app-rail.item
        as="button"
        icon="bell"
        :label="$railTitle"
        :badge="$serverUnread > 0 ? $serverUnread : null"
        live-badge="unreadCount"
        x-ref="bell"
        x-on:click="toggle()"
        aria-haspopup="dialog"
        aria-expanded="false"
        x-bind:aria-expanded="panelOpen"
        :aria-label="$railTitle"
        x-bind:aria-label="unreadCount > 0 ? bellName() : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit:::title, none unread', ['title' => \Pushery\WireKit\Support\SlotContent::textOf($titleResolved)])) }}"
        data-wk-notification-trigger-rail
    />
    </div>
    @else
    {{-- Bell trigger. The accessible name carries the live unread count so a
         screen reader announces "Notifications, 3 unread" (not color/dot alone). --}}
    <button
        type="button"
        x-ref="bell"
        @click="toggle()"
        {{-- Collapsed until the script runs, `open` or not: the panel is teleported, so before the
             script it is not in the document. --}}
        aria-expanded="false"
        :aria-expanded="isOpen"
        aria-haspopup="dialog"
        aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($titleResolved) }}"
        {{-- Only the count is unknown server-side, so the title is in every form the factory
             chooses from, in the form the count takes ("1 non lu", "3 non lus"). --}}
        :aria-label="unreadCount > 0 ? bellName() : {{ \Pushery\WireKit\Support\AlpinePayload::from(__('wirekit:::title, none unread', ['title' => \Pushery\WireKit\Support\SlotContent::textOf($titleResolved)])) }}"
        class="wk-touch-target relative inline-flex items-center justify-center h-[var(--size-wk-md)] w-[var(--size-wk-md)] rounded-[var(--radius-wk-md)] text-[color:var(--color-wk-text-muted)] hover:text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-active)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors cursor-pointer"
    >
        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 01-3.4 0"/></svg>
        {{-- Unread count pill (decorative — the count is in the bell's aria-label).

             Intentionally hand-rolled, not <x-wirekit::indicator> + <x-wirekit::badge>:
             a bell count wants a compact pill anchored at the button corner. The
             indicator would anchor at the icon corner (~10px inward) and badge's
             smallest size is a step taller — both are visible changes, so neither
             is used here. Do not "dedupe" this into the indicator; the compact
             custom pill is the choice.

             (No literal Tailwind class names in this comment on purpose — Tailwind's
             @source scans comments as text and would compile any class named here.) --}}
        {{-- With unread entries the pill stands from the start, with the count the server wrote, as
             the script shows it; without, it waits under `x-cloak`. --}}
        <span
            x-show="unreadCount > 0"
            @if($serverUnread === 0) x-cloak @endif
            aria-hidden="true"
            class="absolute -top-0.5 -end-0.5 min-w-[1rem] h-4 px-1 inline-flex items-center justify-center text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-danger-fg)] bg-[var(--color-wk-danger)] rounded-[var(--radius-wk-full)]"
        ><span x-text="unreadCount > 99 ? '99+' : unreadCount">{{ $serverUnread > 99 ? '99+' : $serverUnread }}</span></span>
    </button>
    @endif

    {{-- Panel — teleported out of the document flow + Floating-UI positioned (see
         wirekitNotificationCenter._anchor) so it escapes any clipping/stacking
         ancestor and opens toward the inline-end (rightward) into available space,
         shifting back on-screen when the edge would overflow. click.outside lives
         here (on the panel), not the root, because teleporting moves the panel out
         of the root's subtree. Near-full-width on small screens. --}}
    {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
    <div
        x-show="isOpen"
        x-cloak
        x-ref="panel"
        tabindex="-1"
        x-transition.origin.top.left
        x-on:click.outside="closeOutside($event)"
        {{-- Tab containment lives here, on the teleported panel: its events bubble
             to <body> and never reach the component root. Both edges are wrong by
             default — the panel is drawn beside the bell and sits at the end of
             <body> — so leaving it either way closes it and continues from the bell's
             position. See wirekitNotificationCenter.tabWithinPanel. Escape is heard
             here for the same reason, before a dialog around the bell reads it. --}}
        x-on:keydown.tab="tabWithinPanel($event)"
        x-on:keydown.escape="escapeFlyout($event)"
        role="dialog"
        {{-- The panel, and not the trigger: the trigger's name carries the unread count, which a
             reference would replace. `title` names the trigger. --}}
        @if($callerLabelledBy === null && $callerLabel !== null) aria-label="{{ $callerLabel }}" @else aria-labelledby="{{ $callerLabelledBy ?? $titleId }}" @endif
        class="fixed z-[var(--z-wk-dropdown)] w-[22rem] max-w-[calc(100vw-2rem)] bg-[var(--color-wk-bg-elevated)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)] rounded-[var(--radius-wk-lg)] shadow-[var(--shadow-wk-lg)] focus-visible:outline-hidden overflow-y-auto overscroll-contain"
    >
        {{-- Header --}}
        <div class="flex items-center justify-between gap-[var(--gap-wk-sm)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
            <p data-wk-prose-skip id="{{ $titleId }}" class="text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">{{ $titleResolved }}</p>
            {{-- The panel's actions, at the end of its head. Each shows only while it has
                 something to do, and a wrapper keeps them together beside the title. --}}
            {{-- Labeled actions, so buttons of the kit and filled, each with its rank in `intent`:
                 marking is neutral, deleting is a destructive action and takes `danger`. --}}
            <div class="flex items-center gap-[var(--gap-wk-xs)]">
                <x-wirekit::button intent="neutral" size="xs" data-wk-mark-all-read x-show="unreadCount > 0" x-cloak x-on:click="markAllRead()">{{ __('wirekit::Mark all read') }}</x-wirekit::button>
                @if($deleteReadAsks)
                    <x-wirekit::button intent="danger" size="xs" data-wk-delete-read x-show="readCount > 0" x-cloak x-on:click="$dispatch('wirekit-alert-dialog-show', { name: {{ \Pushery\WireKit\Support\AlpinePayload::from($deleteReadQuestion) }} })">{{ __('wirekit::Delete read') }}</x-wirekit::button>
                @elseif($deleteRead)
                    <x-wirekit::button intent="danger" size="xs" data-wk-delete-read x-show="readCount > 0" x-cloak x-on:click="deleteRead()">{{ __('wirekit::Delete read') }}</x-wirekit::button>
                @endif
            </div>
        </div>

        @if($filters)
            {{-- Type filter — a single-select radiogroup, not tabs: the buttons
                 filter one list in place and own no tabpanels, so radio semantics
                 (aria-checked + roving tabindex + arrows move-and-select, wrapping)
                 are the honest contract. --}}
            <div x-show="types.length > 0" x-cloak role="radiogroup" aria-label="{{ __('wirekit::Filter notifications') }}"
                @keydown.arrow-right.prevent="filterMove($wkInlineStep($event))"
                @keydown.arrow-down.prevent="filterMove(1)"
                @keydown.arrow-left.prevent="filterMove($wkInlineStep($event))"
                @keydown.arrow-up.prevent="filterMove(-1)"
                class="flex flex-wrap items-center gap-[var(--gap-wk-xs)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]">
                {{-- The checked filter is a fill, which forced colors does not paint, so
                     `wk-state-button` is the marker the stylesheet frames it by in that mode. --}}
                <button type="button" role="radio" data-filter="all" @click="setFilter('all')" :aria-checked="activeFilter === 'all'" :tabindex="activeFilter === 'all' ? 0 : -1" :class="activeFilter === 'all' ? 'bg-[var(--color-wk-bg-inverse)] text-[color:var(--color-wk-text-inverse)]' : 'text-[color:var(--color-wk-text-muted)] hover:bg-[var(--color-wk-bg-active)]'" class="wk-state-button wk-touch-row {{ $tab }}">{{ __('wirekit::All') }}</button>
                <template x-for="t in types" :key="t">
                    <button type="button" role="radio" :data-filter="t" @click="setFilter(t)" :aria-checked="activeFilter === t" :tabindex="activeFilter === t ? 0 : -1" x-text="t" :class="activeFilter === t ? 'bg-[var(--color-wk-bg-inverse)] text-[color:var(--color-wk-text-inverse)]' : 'text-[color:var(--color-wk-text-muted)] hover:bg-[var(--color-wk-bg-active)]'" class="wk-state-button wk-touch-row {{ $tab }} capitalize"></button>
                </template>
            </div>
        @endif

        {{-- List — a labeled, keyboard-reachable scroll region (WCAG 2.1.1). --}}
        {{-- Reachability unconditional (WCAG 2.1.1), landmark only when the caller named the
             center: the derived name was the same on every unnamed one. The ring runs inside the
             list, as on the kit's other scroll regions: the list fills the panel from edge to edge,
             and the panel scrolls, so it clips a ring drawn outside the list on both sides. --}}
        <div data-wk-notification-list id="{{ $deleteReadListId }}" @if(filled($title)) role="region" aria-label="{{ __('wirekit:::title list', ['title' => \Pushery\WireKit\Support\SlotContent::textOf($title)]) }}" @endif tabindex="0" class="relative max-h-[24rem] overflow-y-auto wk-scrollbar focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-inset focus-visible:ring-[var(--color-wk-ring)]">
            {{-- Empty state --}}
            <div x-show="isEmpty" x-cloak class="flex flex-col items-center justify-center gap-[var(--gap-wk-sm)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-xl)] text-center">
                <svg aria-hidden="true" class="h-8 w-8 text-[color:var(--color-wk-text-subtle)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><path d="M22 4L12 14.01l-3-3"/></svg>
                <p data-wk-prose-skip class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $emptyText }}</p>
            </div>

            {{-- Grouped notification list --}}
            <template x-for="(group, groupIndex) in groups" :key="groupKey(group)">
                <div>
                    {{-- A group's label stays at the top of the list while its items scroll, and tells the
                         list how much of the top it covers, so an item that takes the focus on the way up
                         rests below it (WCAG 2.4.11). --}}
                    <p data-wk-prose-skip :id="{{ $groupLabelId }}" data-wk-scroll-inset="top" x-show="group.label" x-cloak class="sticky top-0 px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-xs)] text-[length:var(--text-wk-xs)] uppercase tracking-wide font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text-subtle)] bg-[var(--color-wk-bg-elevated)]" x-text="group.label"></p>
                    {{-- The group is a list, so a screen reader hears how many notifications it holds and
                         can move from one to the next, and its label names it when the panel is grouped:
                         "Today, list, 3 items" says which notifications the label stands over (WCAG 1.3.1).
                         An ungrouped panel is one list without a name. role="list" is not redundant: WebKit
                         drops the semantics of a list whose markers are removed, and the inline list-style
                         keeps the markers off where a stylesheet did not scan this view, as in cart-list. --}}
                    <ul data-wk-prose-skip role="list" :aria-labelledby="group.label ? {{ $groupLabelId }} : null" class="list-none" style="list-style: none; margin: 0; padding: 0;">
                        <template x-for="item in group.items" :key="item.id">
                            {{-- One interactive element per row. Items with href render as a
                                 real <a> (native navigation + middle-click work) and items
                                 without one as a <button>; both route through activate(item),
                                 which marks the row read and dispatches the bubbling
                                 `notification-action` event ({id, href}) the developer
                                 listens for. actionLabel renders as the row's call-to-action
                                 line — never a nested control (button-in-button is invalid). --}}
                            <li data-wk-prose-skip>
                                <template x-if="item.href">
                                    <a data-wk-prose-skip
                                        data-wk-notification-row
                                        :href="item.href"
                                        @click="activate(item)"
                                        class="wk-touch-row {{ $row }}"
                                    >
                                        {{-- No aria-label on the row. An aria-label replaces the name
                                             computed from the content, so a row labeled with title +
                                             actionLabel announced the headline and silently dropped the
                                             body and the time — the substance of the notification and
                                             the thing a reader triages by. The name is computed from
                                             the content instead, which reads in visual order: unread
                                             prefix, title, body, time, action. --}}
                                        {{-- The read state, as the partial explains: a dot or a
                                             check, each with its word for a screen reader. --}}
                                        @include('wirekit::components.partials.notification-center-read-state')
                                        <span class="min-w-0 flex-1">
                                            <span class="block leading-snug text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]" :class="item.read ? '' : 'font-[number:var(--font-wk-heading-weight)]'" x-text="item.title"></span>
                                            <span x-show="item.body" x-cloak class="block leading-snug text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]" x-text="item.body"></span>
                                            <span x-show="item.timeLabel" x-cloak class="block text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-subtle)]" x-text="item.timeLabel"></span>
                                            <span x-show="item.actionLabel" x-cloak class="mt-0.5 block text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-accent-text)]" x-text="item.actionLabel"></span>
                                        </span>
                                    </a>
                                </template>
                                <template x-if="!item.href">
                                    <button
                                        type="button"
                                        data-wk-notification-row
                                        @click="activate(item)"
                                        class="wk-touch-row {{ $row }}"
                                    >
                                        {{-- No aria-label here either — same reason as the link row. --}}
                                        {{-- The read state, as the partial explains: a dot or a
                                             check, each with its word for a screen reader. --}}
                                        @include('wirekit::components.partials.notification-center-read-state')
                                        <span class="min-w-0 flex-1">
                                            {{-- leading-snug tightens the title's line-box so the
                                                 time/body sit closer to the name (the default
                                                 line-height left too generous a vertical gap). --}}
                                            <span class="block leading-snug text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]" :class="item.read ? '' : 'font-[number:var(--font-wk-heading-weight)]'" x-text="item.title"></span>
                                            <span x-show="item.body" x-cloak class="block leading-snug text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]" x-text="item.body"></span>
                                            <span x-show="item.timeLabel" x-cloak class="block text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-subtle)]" x-text="item.timeLabel"></span>
                                            <span x-show="item.actionLabel" x-cloak class="mt-0.5 block text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-accent-text)]" x-text="item.actionLabel"></span>
                                        </span>
                                    </button>
                                </template>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>

        @if($seeAllHref)
            {{-- Footer — a link, since it goes to another page, with a subtle full-width hover
                 surface rather than a hover underline; the actions of the head are buttons. --}}
            <a data-wk-prose-skip id="{{ $seeAllId }}" aria-labelledby="{{ $seeAllId }} {{ $titleId }}" href="{{ $seeAllHref }}" class="block px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-sm)] text-center text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-accent-text)] hover:bg-[var(--color-wk-bg-active)] border-t-[length:var(--border-wk-width)] border-[var(--color-wk-border)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] focus-visible:ring-inset transition-colors">{{ $seeAllLabel }}</a>
        @endif
    </div>
    </template>{{ $lazyPanelClose }}

    {{-- The question before Delete read, in the overlay root like every dialog. Its yes deletes the
         read notifications through the event above, its no leaves them all and gives the focus back
         to Delete read; after the yes the focus goes to the list, the button being gone. --}}
    @wirekitLast($deleteReadAsks)
        <x-wirekit::alert-dialog :name="$deleteReadQuestion" :close-on-confirm="true" :focus-return-to="$deleteReadFocusTo">
            <x-wirekit::alert-dialog.title>{{ __('wirekit::Delete the read notifications?') }}</x-wirekit::alert-dialog.title>
            <x-wirekit::alert-dialog.actions>
                <x-wirekit::alert-dialog.cancel />
                <x-wirekit::button intent="danger" data-wk-dialog-primary x-on:click="$dispatch('wirekit:notification-delete-read-confirmed', { question: {{ \Pushery\WireKit\Support\AlpinePayload::from($deleteReadQuestion) }} })">{{ __('wirekit::Delete read') }}</x-wirekit::button>
            </x-wirekit::alert-dialog.actions>
        </x-wirekit::alert-dialog>
    @endwirekitLast
</div>
