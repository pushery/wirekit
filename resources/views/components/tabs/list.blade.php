{{-- optimistic-ui: n/a — navigation
     The bar changes which view the server renders; it does not submit a value the server
     stores. There is nothing to anticipate and nothing to roll back — and the request it
     triggers is the developer's own `wire:click`, which is theirs to make optimistic if
     their action warrants it. --}}
{{-- A tab bar whose selection lives on the server, with no panels underneath.

     `<x-wirekit::tabs>` is the right component when the browser already holds every
     panel's content: it owns the selection in Alpine and shows the matching panel.
     This pair is the same bar for the arrangement a Livewire application reaches for
     first — a row of tabs above server-rendered content, where choosing one is a round
     trip and the page comes back different.

     The difference is not a smaller version of the same thing. There are no panels, so
     there is nothing for `aria-controls` to point at, and the full component's panel
     container plus its dangling references would be markup the developer has to work
     around rather than markup that helps them. And the selection is not this
     component's to hold: the server just rendered it.

     Why the focus model reads the DOM. Livewire replaces this markup on every
     selection. An index captured at init would outlive the elements it points at, and
     the failure is silent — focus lands on the wrong tab, or nowhere. So the keyboard
     handlers resolve the tabs at keypress time, every time. Shared with the full
     component, which needs the same property for the same reason.

     Why activation is manual. The APG allows selection to follow focus, and that is the
     nicer behavior when switching costs nothing. Here it costs a request: arrowing
     across five tabs would fire five round trips and render four pages nobody asked to
     see. Arrows move focus; Enter or Space commits. A button tab needs no handler for that,
     the browser does it; a link tab follows Enter on its own and gets Space from the list. --}}
@props([
    // Names the bar for assistive technology. A tablist with no accessible name is
    // announced as an unlabeled group, which is worse than no landmark at all when a
    // page carries two of them.
    'label' => null,
    // The default of every tab bar, this one and `tabs`, from `components.tabs.variant`: both are
    // drawn from Support\TablistStyles, so a variant set for tabs means the same in either.
    'variant' => config('wirekit.components.tabs.variant', 'underline'),
    'orientation' => 'horizontal',
    // Wrap the tabs onto further lines instead of scrolling, at every width by default or from a
    // breakpoint up, as on `tabs`; `:wrap="false"` keeps the bar that scrolls.
    'wrap' => true,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\TablistStyles;
    use Pushery\WireKit\WireKit;

    $attributes = BooleanProp::stripFalseHtmlFlags($attributes);

    WireKit::warnUnknownProps('tabs.list', $attributes->getAttributes());


    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.

    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    $isVertical = $orientation === 'vertical';

    if (! in_array($variant, ['underline', 'pills', 'bordered'], true)) {
        WireKit::validateProp('tabs.list', 'variant', $variant, ['underline', 'pills', 'bordered']);
    }

    if (! in_array($orientation, ['horizontal', 'vertical'], true)) {
        WireKit::validateProp('tabs.list', 'orientation', $orientation, ['horizontal', 'vertical']);
    }

    $listClasses = WireKit::resolveClasses('tabs', 'tablist', TablistStyles::list($variant, $isVertical), $scope);
    // Beside the class seam, so a scope that replaces the bar keeps the wrap asked for here.
    $wrapClasses = TablistStyles::wrap(TablistStyles::wrapValue($wrap, 'tabs.list'), $isVertical);

    // A bar with no selected tab has no tab stop, and that is the whole widget gone.
    //
    // `tabs.tab` renders `tabindex="0"` for the selected tab and `-1` for the rest, which
    // is the roving model and is right — but `selected` defaults to false, so a bar where
    // the server picked nothing puts every tab at -1. Tab skips the bar entirely, and the
    // arrow keys cannot rescue it because `moveRovingFocus` refuses to guess a starting
    // item when focus is not already inside (roving-focus.js, the `current === -1` return).
    // WCAG 2.1.1 and 2.4.3, with no visible symptom: the bar looks perfectly normal.
    //
    // It is not an exotic state. `docs/components/tabs.md` teaches
    // `:selected="$key === $current"`, which yields zero selected for every render where
    // `$current` is still null — the ordinary initial state of a Livewire component.
    //
    // Seeded here, on the server, rather than from the Alpine factory. `init()` runs once
    // per element instance while Livewire re-authors every tab's `tabindex` on each morph,
    // so a DOM seed would be overwritten by the next round trip without `init()` running
    // again — the silent staleness this pair's own docblocks were written against. Doing
    // it in the render means the answer is recomputed exactly as often as the markup is.
    //
    // `aria-selected` is deliberately not touched. Selection belongs to the server, and
    // inventing one here would be the second answer to a settled question that this
    // component exists to avoid. A tab stop is reachability, not a choice.
    //
    // The slot is stringified once and echoed as a string below: reading a ComponentSlot
    // and then also echoing it renders it twice. Same shape as `dropdown`.
    $slotHtml = (string) $slot;

    if (str_contains($slotHtml, 'role="tab"') && ! str_contains($slotHtml, 'tabindex="0"')) {
        $unselected = 'tabindex="-1"';
        $seedAt = null;
        $offset = 0;

        while (($at = strpos($slotHtml, $unselected, $offset)) !== false) {
            // Everything `tabs/tab.blade.php` authors runs from `role="tab"` to `class="`;
            // a call site's own attributes land after the class list. So this window can
            // hold our `aria-disabled` and nothing a caller wrote — which matters, because
            // an `x-on:click="() => {…}"` in the bag would defeat any wider match. Bounded
            // by the next tab as well, so a caller who wrote their own `tabindex` after the
            // class list cannot make the window read the tab after this one.
            $ends = array_filter([
                strpos($slotHtml, 'class="', $at),
                strpos($slotHtml, 'role="tab"', $at),
            ], static fn ($p): bool => $p !== false);

            $window = $ends === [] ? '' : substr($slotHtml, $at, min($ends) - $at);

            // First choice is a tab the reader can actually operate. A disabled tab stays
            // arrow-reachable by design (see tab.blade.php), so it is a fine second choice
            // and a poor entry point.
            $seedAt ??= $at;

            if (! str_contains($window, 'aria-disabled="true"')) {
                $seedAt = $at;
                break;
            }

            $offset = $at + strlen($unselected);
        }

        if ($seedAt !== null) {
            $slotHtml = substr_replace($slotHtml, 'tabindex="0"', $seedAt, strlen($unselected));
        }
    }
@endphp

<div
    x-data="wirekitTablist()"
    role="tablist"
    @if($label && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-label') && ! \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-labelledby')) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif
    aria-orientation="{{ $isVertical ? 'vertical' : 'horizontal' }}"
    {{-- Bound on the list rather than on each tab. The event originates at a tab and
         bubbles, so one pair of handlers covers every tab including the ones a later
         round trip adds — and a tab that Livewire replaces does not take its own
         handlers with it. --}}
    @if($isVertical)
        x-on:keydown.arrow-down.prevent="moveFocus('next')"
        x-on:keydown.arrow-up.prevent="moveFocus('prev')"
    @else
        x-on:keydown.arrow-right.prevent="moveFocus($wkInlineStep($event) === 1 ? 'next' : 'prev')"
        x-on:keydown.arrow-left.prevent="moveFocus($wkInlineStep($event) === 1 ? 'next' : 'prev')"
    @endif
    x-on:keydown.home.prevent="moveFocus('first')"
    x-on:keydown.end.prevent="moveFocus('last')"
    {{-- Without `.prevent`: a tab that is a button takes Space from the browser, and only a link
         tab, which would scroll the page on it, is answered here. --}}
    x-on:keydown.space="activateLink($event)"
    {{ $attributes->except('role')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$listClasses, $wrapClasses])) }}
>
    {!! $slotHtml !!}
</div>
