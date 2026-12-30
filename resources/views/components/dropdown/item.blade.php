{{-- optimistic-ui: n/a — passthrough
     The action is the developer's, arriving through the attribute bag. Optimism belongs to whatever that action changes. --}}
@props([
    'href' => null,
    'danger' => false,
    'disabled' => false,
    'icon' => null,
    'shortcut' => null, // keyboard-shortcut hint shown at the inline-end (e.g. "⌘K"), or a list of its keys
    // A count or a short word at the end of the entry, drawn as the sidebar item draws its
    // badge, and part of the entry's name: "My drafts 3". Empty draws nothing.
    'badge' => null,
    // "This is the page you are on." A navigation menu's most common state. Without it the
    // only mark on screen would be the focus ring the menu puts on its first item when it
    // opens, which reads as a selection to everyone who did not put it there.
    //
    // Deliberately not painted as a background. Hover and focus already use the subtle
    // surface, and a third thing that looks like those two would not tell them apart. The
    // current entry is marked by weight and text color, which survives beside either.
    'active' => false,
    // The ARIA role, `menuitem` unless a caller asks for something else.
    //
    // A group of mutually exclusive menu options is `menuitemradio` + `aria-checked` under the
    // APG menu pattern, and no amount of `aria-current` substitutes: `aria-current` says which
    // item is the current one within a set of related items and carries no group membership at
    // all. A reader hears "System, current" instead of "System, radio button, checked, 1 of 3"
    // — never told that the three are one choice, nor how many there are.
    //
    // Opt-in rather than inferred, because this sub-component cannot see whether its siblings
    // form a set. The caller knows; the item does not.
    'role' => 'menuitem',
    // Hold the busy state of one Livewire action, as a button does: while the action named here
    // is in flight the control is disabled (`wire:loading.attr` with `wire:target`), so a second
    // press cannot overtake the first, and an unrelated request leaves it alone.
    // `disable-on-loading` set to false marks it `aria-busy` instead and keeps the focus on it,
    // which a disabled control loses the moment it is disabled.
    'loadingTarget' => null,
    'disableOnLoading' => true,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('dropdown.item', $attributes->getAttributes());

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);
    // Echoed into the tag or bound, the URL is written escaped once (Support\UrlProp).
    $href = \Pushery\WireKit\Support\UrlProp::text($href);

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $danger = BooleanProp::from($danger, false, 'dropdown.item', 'danger');
    $disabled = BooleanProp::from($disabled, false, 'dropdown.item', 'disabled');
    $active = BooleanProp::from($active, false, 'dropdown.item', 'active');
    $disableOnLoading = BooleanProp::from($disableOnLoading, true, 'dropdown.item', 'disableOnLoading');
    $loadingTarget = is_string($loadingTarget) && trim($loadingTarget) !== '' ? trim($loadingTarget) : null;

    // Base item classes — full-width flex row with hover state
    $classes = WireKit::resolveClasses('dropdown.item', 'base', implode(' ', [
        'flex items-center gap-x-[var(--gap-wk-sm)] w-full',
        // The label is a flex item of the row, and a flex item is never narrower than its longest
        // word: `anywhere` lets an email address or a URL break inside the row where the panel's
        // cap leaves less room than that word, which `break-word` on the panel does not.
        '[overflow-wrap:anywhere]',
        'px-[var(--padding-wk-x-md)]',
        'py-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-md)]',
        'font-[family-name:var(--font-wk-sans)]',
        'transition-colors',
        'duration-[var(--transition-wk-duration)]',
        'ease-[var(--transition-wk-easing)]',
        // The item's own shape, and the panel's inline padding is what makes room for it.
        // A square row would sit oddly inside a rounded panel, and the ring follows the
        // box: `--radius-wk-nav-item` is the panel radius minus that
        // padding, set on the panel in the stylesheet with the same arithmetic the rounded
        // navigation columns use.
        'rounded-[var(--radius-wk-nav-item)]',
        'focus:outline-hidden',
        // `focus-visible`, not `focus`, and a ring rather than only a surface.
        //
        // The menu focuses its first item on open so keyboard users land inside it. With a
        // plain `focus:` background every mouse-opened menu would paint its first entry the
        // moment it appeared — and a filled row reads as "you are here", not as "the
        // caret is here", even on a page the menu does not list.
        //
        // `focus-visible` is the heuristic the browser already maintains: it matches after a
        // programmatic focus when the last interaction was the keyboard, and does not after a
        // click. So the keyboard user keeps the mark and the mouse user, who never asked for
        // it, does not get one. The ring is what separates focus from the `active` state
        // below, which is a weight-and-color change and can sit under it without conflict.
        'focus-visible:bg-[var(--color-wk-bg-hover)]',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-inset',
        'focus-visible:ring-[var(--color-wk-ring)]',
        'cursor-pointer',
    ]), $scope);

    // Color classes: the destructive color, the accent of the current entry, or the neutral text.
    // One text color per state, never two side by side. Between two utilities that set one
    // property, the compiled stylesheet decides by its own order and not by the class attribute,
    // and Tailwind writes the neutral color after the accent. `danger` keeps its own color: an
    // active destructive item is still destructive.
    $colorClasses = match (true) {
        $danger => 'text-[color:var(--color-wk-danger-text)] hover:bg-[var(--color-wk-bg-hover)]',
        $active => 'text-[color:var(--color-wk-accent-text)] hover:bg-[var(--color-wk-bg-hover)]',
        default => 'text-[color:var(--color-wk-text)] hover:bg-[var(--color-wk-bg-hover)]',
    };

    // Disabled state — muted appearance, no pointer events
    $disabledClasses = $disabled
        ? 'opacity-[var(--opacity-wk-disabled)] pointer-events-none'
        : '';

    // The current entry. Weight and color only, the color set above: hover and focus own the
    // surface, and a third background would be indistinguishable from them at exactly the moment
    // it matters. This stays legible while an item is hovered and while it holds focus, which a
    // surface cannot.
    $activeClasses = $active ? 'font-medium' : '';

    // The checked entry of a group built from items, `menuitemradio` or `menuitemcheckbox` with
    // `aria-checked`, as the theme controller's modes are. It is drawn as the current entry is,
    // from the attribute itself, so a state that only the browser knows needs no class of its own
    // and shows from the first paint. The variant's selector outranks the neutral color, whatever
    // the order of the two in the stylesheet.
    $checkedClasses = match (true) {
        ! in_array($role, ['menuitemradio', 'menuitemcheckbox'], true) => '',
        $danger => 'aria-checked:font-medium',
        default => 'aria-checked:font-medium aria-checked:text-[color:var(--color-wk-accent-text)]',
    };

    // Render as <a> when href is provided, otherwise <button>
    $tag = $href !== null ? 'a' : 'button';

    // Auto-inject rel="noopener noreferrer" + SR hint when target="_blank".
    // Careful: $attributes->merge(['rel' => ...]) treats rel as a default —
    // if caller passed rel="prev", theirs wins and our auto-injection is lost,
    // silently leaving the page open to tabnabbing. Hence except('rel')
    // + explicit rel attribute render.
    $targetAttr = $attributes->get('target', '');
    $opensNewTab = $href !== null && str_contains($targetAttr, '_blank');
    $relAttr = $attributes->get('rel', '');
    $finalRel = $opensNewTab && ! str_contains($relAttr, 'noopener')
        ? trim($relAttr.' noopener noreferrer')
        : $relAttr;
    $computedRel = $opensNewTab ? $finalRel : ($relAttr ?: null);

    // The keys of the shortcut hint, one text or a list (Support\KeyShortcuts::hintKeys()),
    // drawn as one line, a space between the keys.
    $shortcutText = implode(' ', \Pushery\WireKit\Support\KeyShortcuts::hintKeys($shortcut));

    /*
     * The parts after the label are written as echoes rather than blocks, so Livewire writes no
     * morph markers around them. A part that comes or goes there moves only the parts after it,
     * which hold neither focus nor state. The icon stands before the label and keeps its block: a
     * part that came in there without markers would pair the label with the node before it, and
     * the morph would build the label anew. Each class goes through CompactClasses, as a class
     * attribute in the markup does.
     *
     * The counter is pushed to the inline-end and read with the entry: it is text in the item, not
     * a hint beside it. The space that parts it from the entry's last word stands in a visually
     * hidden box of its own, which takes no place in the row, as the space before the new-tab hint
     * stands inside that hint. The keyboard-shortcut hint is decorative. Behind a counter it keeps
     * its place after it: a second auto margin in the row would split the free space with the
     * counter's and stand the counter in the middle.
     */
    $badgeText = \Pushery\WireKit\Support\LocalizedNumber::countOrNull($badge);
    $badgePart = $badgeText === null ? '' : new \Illuminate\Support\HtmlString(
        '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'"> </span>'
        .'<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('shrink-0 ms-auto inline-flex items-center justify-center px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-full)] text-[length:var(--text-wk-xs)] font-[number:var(--font-wk-heading-weight)] tabular-nums bg-[var(--color-wk-accent)] text-[color:var(--color-wk-accent-fg)]')).'" data-wk-dropdown-item-badge>'.e($badgeText).'</span>'
    );
    $shortcutPart = $shortcutText === '' ? '' : new \Illuminate\Support\HtmlString(
        '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map(\Illuminate\Support\Arr::toCssClasses(['ms-auto' => $badgeText === null, 'shrink-0 ps-[var(--padding-wk-x-md)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)] tabular-nums']))).'" aria-hidden="true" data-wk-shortcut-hint>'.e($shortcutText).'</span>'
    );
    $newTabHint = $opensNewTab
        ? new \Illuminate\Support\HtmlString('<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'"> '.e(__('wirekit::(opens in new tab)')).'</span>')
        : '';
@endphp

<{{ $tag }} data-wk-prose-skip
    @if($href !== null) href="{{ $href }}" @endif
    {{-- Honor a caller-provided type so a no-href item can drive a form
         (e.g. type="submit" for a CSRF logout inside a wrapping <form>);
         defaults to "button". The bag's `type` is stripped below so it
         renders exactly once. --}}
    @if($tag === 'button') type="{{ $attributes->get('type', 'button') }}" @endif
    role="{{ $role }}"
    tabindex="-1"
    @if($disabled) aria-disabled="true" @endif
    {{-- The state said out loud, not only drawn. `page` when the item navigates, `true` when it
         does not — an item without an href is an action, and "page" would be a claim about a
         document that is not being visited. A caller who set `aria-current` themselves keeps
         theirs: this fills a gap rather than overriding an author. --}}
    @if($active && ! $attributes->has('aria-current')) aria-current="{{ $href !== null ? 'page' : 'true' }}" @endif
    @if($computedRel) rel="{{ $computedRel }}" @endif
    {{-- The busy state of the one action `loading-target` names, as on a button: `disabled` is inert on a
         link, so a link item takes the treatment of a disabled link while the action is in flight. --}}
    @if($loadingTarget !== null) @if($tag === 'button') wire:loading.attr="{{ $disableOnLoading ? 'disabled' : 'aria-busy' }}" @else wire:loading.class="opacity-[var(--opacity-wk-disabled)] pointer-events-none" @endif wire:target="{{ $loadingTarget }}" @endif
    {{ $attributes->except(['rel', 'type', 'role', 'tabindex'])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-touch-row', $classes, $colorClasses, $activeClasses, $checkedClasses, $disabledClasses])) }}
>{{--
    The parts of the item touch: no text of this template stands between them. A `<button>` keeps
    a run of white space as a flex item in Blink and WebKit, where another flex container drops
    it, and the gap then stands beside an empty item: before a label that opens with an element,
    or after one that ends in a visually hidden addition. PHP drops the line break after a
    directive; an echo keeps its own, so every echo here is followed by the next directive or tag
    on its line.

    Optional icon (resolved via WireKit icon system).
--}}@if($icon)
<span class="shrink-0 w-5 h-5" aria-hidden="true">{{ \Pushery\WireKit\Support\IconSvg::html($icon, ['class' => 'w-5 h-5']) }}</span>@endif
{{ $slot }}{{-- The counter, the shortcut hint and the new-tab hint, built in the php block
     above. --}}{{ $badgePart }}{{ $shortcutPart }}{{ $newTabHint }}</{{ $tag }}>
