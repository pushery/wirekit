{{-- optimistic-ui: n/a — passthrough
     Same shape as navbar/item. --}}
@props([
    'trigger' => null,
    // The language of `trigger` where it differs from the page's, written on the trigger's text
    // alone: the panel keeps the page's language, and the id made from the trigger stays as it is.
    'triggerLang' => null,
    'href' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('navigation-menu.item', $attributes->getAttributes());

    // The language of the trigger's text as HTML reads it: `pt_BR` is the tag `pt-BR`, and a blank
    // one is none.
    $triggerLangTag = \Pushery\WireKit\Support\LanguageTag::of(\Pushery\WireKit\Support\SlotContent::textOf($triggerLang));

    // A caller's listener for an event this view listens to on the element the bag lands on
    // goes in the other spelling, so both run (Support\CallerListeners).
    $attributes = \Pushery\WireKit\Support\CallerListeners::beside($attributes, ['x-on:mouseenter', 'x-on:mouseleave']);
    // Echoed into the tag or bound, the URL is written escaped once (Support\UrlProp).
    $href = \Pushery\WireKit\Support\UrlProp::text($href);

    use Pushery\WireKit\WireKit;

    // Navigation menu item — either a simple link or a trigger with flyout panel.
    //
    // $name is this item's identity twice over: the Alpine state key the whole
    // open/close model compares against (activeItem === $name), and the base the
    // panel's DOM id below is built from. With no trigger label to slug it is
    // counted, not randomized: a uniqid() would move both halves on every render,
    // so `activeItem === $name` could not match an item after a morph, and the
    // panel — which teleports out of the morphed subtree — would keep the previous
    // id while the trigger's aria-controls named a new one. DomId's counter is per
    // request and per prefix, so stable markup order returns the same value; a
    // label that slugs to nothing takes the same route.
    // A trigger given as markup, or as a slot, names the item by its text.
    $slug = \Illuminate\Support\Str::slug($trigger instanceof \Illuminate\Contracts\Support\Htmlable ? \Pushery\WireKit\Support\SlotContent::textOf($trigger) : (string) $trigger);
    $name = $slug !== '' ? $slug : \Pushery\WireKit\Support\DomId::unique(null, 'wk-nav-item-');

    // The panel's DOM id, so the trigger's aria-controls has something to name.
    // Derived from $name and deduped per request rather than randomized: the
    // panel teleports out of the subtree Livewire morphs, so a fresh id per
    // render would update the trigger's aria-controls while the panel already in
    // the document still carried the previous one. Both halves stay well-formed
    // and simply name different things — the same trap dropdown.blade.php
    // documents.
    $panelId = \Pushery\WireKit\Support\DomId::unique($name.'-panel', 'wk-nav-panel-');

    $triggerClasses = WireKit::resolveClasses('navigation-menu.item', 'trigger', implode(' ', [
        'inline-flex items-center gap-[var(--gap-wk-xs)]',
        'px-[var(--padding-wk-x-sm)]',
        'py-[var(--padding-wk-y-sm)]',
        'cursor-pointer',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text)]',
        'rounded-[var(--radius-wk-sm)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'hover:bg-[var(--color-wk-bg-hover)]',
        'focus:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
    ]), $scope);

    // Panel classes — the before: pseudo-element creates an invisible "bridge"
    // above the panel that covers the Floating UI offset gap (4px). Without it,
    // slow mouse movement from trigger to panel crosses a dead zone where neither
    // element receives hover, causing the panel to close prematurely.
    $panelClasses = WireKit::resolveClasses('navigation-menu.item', 'panel', implode(' ', [
        'fixed z-[var(--z-wk-dropdown)]',
        // Never exceed the viewport on narrow screens — a wide mega-menu
        // (multi-column grid in the slot) otherwise bled off the right edge
        // on mobile. Pairs with the JS `crossAxisShift` that pulls the panel
        // back from the edge; the clamp forces it to wrap instead of overflow.
        'max-w-[calc(100vw-1rem)]',
        'bg-[var(--color-wk-bg-elevated)]',
        'border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'rounded-[var(--radius-wk-lg)]',
        'shadow-[var(--shadow-wk-lg)]',
        'p-[var(--padding-wk-x-lg)]',
        "before:content-[''] before:absolute before:-top-2 before:start-0 before:end-0 before:h-2",
        // A column, so the scroller inside shrinks to the height the position helper caps the
        // panel to. The panel itself does not scroll: an overflow on it would clip the hover
        // bridge above it, and the pointer would cross a gap between trigger and panel again.
        'flex flex-col',
    ]), $scope);

    // The panel's content scrolls inside it once the panel is capped to a short window. Its links
    // are tab stops, and focusing one scrolls it into view, so the region is reached without a
    // stop of its own. The negative margin and the padding of one ring keep a focused link's ring
    // whole at the scroller's edge without moving the content.
    $panelScrollClasses = 'wk-scrollbar '.WireKit::resolveClasses('navigation-menu.item', 'panel-scroll', implode(' ', [
        'relative min-h-0 overflow-y-auto overscroll-contain',
        // A token with no break point, an email address or a URL, breaks inside the panel rather
        // than scrolling it sideways; `break-word` leaves every min-content width alone, so the
        // rows inside keep their layout.
        '[overflow-wrap:break-word]',
        '-m-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] p-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))] scroll-p-[calc(var(--ring-wk-width)_+_var(--ring-wk-offset))]',
    ]), $scope);

    $hasPanel = $href === null;

    // Auto-inject rel="noopener noreferrer" + SR hint when target="_blank".
    // See dropdown/item.blade.php for rationale on except('rel') + explicit
    // rel render (avoids $attributes->merge treating rel as a default).
    $targetAttr = $attributes->get('target', '');
    $opensNewTab = $href !== null && str_contains($targetAttr, '_blank');
    // The new-tab hint stands after the label, so it is an echo rather than a block and Livewire
    // writes no morph markers around it. Its class goes through CompactClasses, as a class
    // attribute in the markup does.
    $newTabHint = $opensNewTab
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e(__('wirekit::(opens in new tab)')).'</span>')
        : '';

    $relAttr = $attributes->get('rel', '');
    $finalRel = $opensNewTab && ! str_contains($relAttr, 'noopener')
        ? trim($relAttr.' noopener noreferrer')
        : $relAttr;
    $computedRel = $opensNewTab ? $finalRel : ($relAttr ?: null);

    // A caller's name for the item, `aria-label` or `aria-labelledby`, belongs on the trigger of a
    // flyout; on its wrapper, a `div` with no role, it names nothing (Support\CallerName). A link
    // item is the anchor itself and keeps the name.
    $callerLabelledBy = null;
    $callerLabel = null;
    $callerDescribedBy = null;

    if ($href === null) {
        [$callerLabelledBy, $callerLabel, $attributes] = \Pushery\WireKit\Support\CallerName::split($attributes);
        // A caller's `aria-describedby` goes with the name: a description is announced only for the
        // element that carries it.
        [$callerDescribedBy, $attributes] = \Pushery\WireKit\Support\CallerName::description($attributes);
    }
    // Where a lazy navigation menu's template for this panel opens and closes, and the mark of the
    // wrapper the template stands in; the navigation menu resolves them (Support\LazyPanel).
    $lazyPanelOpen = new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\LazyPanel::OPEN);
    $lazyPanelClose = new \Illuminate\Support\HtmlString(\Pushery\WireKit\Support\LazyPanel::CLOSE);
@endphp

@if($href !== null)
    {{-- Simple link item (no flyout). The link text comes from the slot
         (the canonical pattern: `<x-wirekit::navigation-menu.item href="/x">Label</x-wirekit::navigation-menu.item>`)
         or from the `trigger` prop (legacy / explicit-prop pattern). One
         of the two must be non-empty — otherwise the link has no
         accessible name and axe-core's "link-name" rule fails. We fall
         back from $slot to $trigger so authors who pass either form
         get a working link. --}}
    <a data-wk-prose-skip
        href="{{ $href }}"
        @if($computedRel) rel="{{ $computedRel }}" @endif
        {{-- Through ->class(), not as a hardcoded attribute beside the bag: a caller's own
             class would otherwise arrive as a second class attribute, which the browser
             discards, and their styling would vanish with nothing to see. The sibling
             anchor below merges the same way.

             No utility class is named in this comment on purpose. Tailwind scans Blade
             comments too, so an illustrative one here would compile into the stylesheet as
             a real rule that nothing emits. --}}
        {{ $attributes->except('rel')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-touch-row', $triggerClasses])) }}
    >
        @if($slot->hasActualContent()){{ $slot }}@elseif($triggerLangTag !== null)<span lang="{{ $triggerLangTag }}">{{ $trigger }}</span>@else{{ $trigger }}@endif
        {{ $newTabHint }}</a>
@else
    {{-- Trigger + flyout panel --}}
    <div {{ \Pushery\WireKit\Support\LazyPanel::HOST }}
        x-on:mouseenter="open({{ \Pushery\WireKit\Support\AlpinePayload::string($name) }})"
        x-on:mouseleave="scheduleClose()"
        {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, 'relative')) }}
    >
        <button
            type="button"
            {{ \Pushery\WireKit\Support\CallerName::attribute($callerLabelledBy, $callerLabel) }}
            @if($callerDescribedBy !== null) aria-describedby="{{ $callerDescribedBy }}" @endif
            x-on:click="open({{ \Pushery\WireKit\Support\AlpinePayload::string($name) }}, $el)"
            aria-expanded="false"
            :aria-expanded="activeItem === {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }} ? 'true' : 'false'"
            {{-- aria-expanded + aria-controls, and deliberately no aria-haspopup.
                 This is a disclosure navigation menu: the button reveals a
                 region of links in place, it does not summon a menu or a dialog.
                 The trigger carried aria-haspopup="dialog" while a role-less div
                 opened, so a screen reader announced a dialog that never
                 existed — and the a11y rules forbid a value that does not match
                 what actually opens just as firmly as they forbid the generic
                 "true". --}}
            aria-controls="{{ $panelId }}"
            {{-- A panel a lazy menu has not built yet is no element to name: the binding names it from
                 the build on, and Alpine's clone of the incoming trigger keeps it through an update. --}}
            :aria-controls="controlsFor({{ \Pushery\WireKit\Support\AlpinePayload::string($name) }}, {{ \Pushery\WireKit\Support\AlpinePayload::string($panelId) }})"
            data-wk-nav-trigger="{{ $name }}"
            class="wk-touch-row {{ $triggerClasses }}"
        >
            @if($triggerLangTag !== null)<span lang="{{ $triggerLangTag }}">{{ $trigger }}</span>@else{{ $trigger }}@endif
            {{-- Chevron indicator --}}
            <svg class="w-4 h-4 text-[color:var(--color-wk-text-muted)] transition-transform duration-[var(--transition-wk-duration)]" :class="activeItem === {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }} && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
            </svg>
        </button>

        {{-- Flyout panel. Wrapped in `<template x-teleport="#wk-overlay-root">` so the
             `position: fixed` mega-menu escapes every ancestor `transform` /
             `contain` / `overflow: hidden` container and anchors against the
             true viewport — same pattern as Context-Menu, Modal, and Tooltip.
             Without it, a navigation-menu rendered inside a transformed
             ancestor (which establishes a containing block for fixed
             descendants) opened its flyout relative to that ancestor instead
             of the viewport. Alpine's x-teleport preserves `x-ref` + `x-data`
             scope across the move, so the hover handlers and
             `this.$refs['panel-<name>']` (used by the JS to position the
             panel and for the outside-tap / scroll-close guards) keep working,
             and the per-instance ref namespace avoids cross-menu collisions.
             The `before:` hover-bridge is positioned relative to the panel, so
             it still covers the trigger→panel offset gap at the panel's fixed
             location. --}}
        {{ $lazyPanelOpen }}<template x-teleport="#wk-overlay-root">
            <div
                {{-- The morph key, and writing the id above is what makes it necessary.
                     Livewire resolves a node's identity as `wire:id`, then `wire:key`,
                     then `el.id`. With neither of the first two present the id is the
                     key — and this id is deduped per request, so a re-render that
                     mounts a different number of menus hands the morph a key that no
                     longer matches the live node's. A key mismatch does not patch, it
                     swaps: the incoming node is inserted as a native `cloneNode(true)`,
                     which copies attributes and children and no Alpine expandos. The
                     replacement arrives without `_x_dataStack`, so `x-show` resolves
                     `activeItem` on the global object and every handler on it is bound
                     to nothing.
                     Derived from $name — the item's own identity, which `x-ref` and
                     `data-wk-nav-panel` already key on and which the @php block above
                     keeps stable across renders — so the key is both steady and
                     distinct per item in a bar that holds several. Deliberately not
                     $panelId: that one is deduped per request, so it is the single
                     value here that cannot be relied on to agree across two renders. --}}
                {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-nav-panel-'.$name) }}
                id="{{ $panelId }}"
                x-ref="panel-{{ $name }}"
                x-show="activeItem === {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }}"
                x-on:mouseenter="cancelClose()"
                {{-- Leaving closes only after the pointer moved in the panel: a panel opened from
                     the keyboard can be entered and left by a pointer that never moved (leavePanel()). --}}
                x-on:pointermove.passive="notePanelPointerMove()"
                x-on:mouseleave="leavePanel()"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 translate-y-1"
                x-transition:enter-end="opacity-100 translate-y-0"
                x-transition:leave="transition ease-in duration-150"
                x-transition:leave-start="opacity-100 translate-y-0"
                x-transition:leave-end="opacity-0 translate-y-1"
                {{-- The panel has teleported out of the nav, so its events bubble
                     to <body> and never reach the bar's own keydown listener.
                     Escape closes and returns focus to the trigger (WCAG 2.4.3 —
                     otherwise it falls to <body>), and the two Tab edges hand focus
                     back to the bar instead of off the end of the document. --}}
                x-on:keydown="handlePanelKeydown($event, {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }})"
                x-on:focusout="handlePanelFocusOut($event, {{ \Pushery\WireKit\Support\AlpinePayload::string($name) }})"
                data-wk-nav-panel="{{ $name }}"
                class="{{ $panelClasses }}"
                x-cloak
            >
                <div data-wk-nav-panel-scroll class="{{ $panelScrollClasses }}">
                    {{ $slot }}
                </div>
            </div>
        </template>{{ $lazyPanelClose }}
    </div>
@endif
