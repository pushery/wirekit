{{-- optimistic-ui: n/a — passthrough
     A navigation entry that may carry a developer action; the action's result is not this component's. --}}
@props([
    'href' => '#',
    // `a` or `button`. A rail module is a destination, so a link is the default and stays
    // the default — this exists for the other thing a rail entry legitimately is: the
    // trigger of a dropdown, which our own console-shell blueprint builds out of one.
    //
    // As a link that trigger is subtly broken: a link activates on Enter and not on Space,
    // so Space would leave the menu closed and `aria-expanded` at "false". In a `viewport`
    // shell Space is not even scrolling, so the key would have no effect anywhere. On top of that every click on an `href="#"`
    // pushes a history entry and writes `…#` into the address bar, and a modified click
    // opens a dead duplicate tab.
    //
    // Opt-in on purpose: switching automatically when `href` is "#" would be the tidier API,
    // and would change the rendered element, and the caller's CSS with it, for a caller who
    // never asked.
    'as' => 'a',
    'active' => false,
    // What the active entry is to a screen reader: `page` for the page itself, the default,
    // `location` for an entry that leads the section the page lies in, `true` for neither.
    // The highlight is the same for all three.
    'current' => 'page',
    // The module's icon. A bare name string ("chart-bar") resolves through the WireKit
    // icon system; a <x-slot:icon> or inline markup renders verbatim. Consistent with
    // sidebar.item / dropdown.item / command-palette.item.
    'icon' => null,
    // The module's name. Required, and not merely by convention: in the rail's default
    // mode nothing of it is drawn, so this string is the link's only accessible name.
    // Leave it out and a screen reader announces "link" — the failure that makes icon
    // rails inaccessible in practice, and the reason this is a prop rather than the
    // default slot (a slot cannot also be a tooltip's text without rendering twice).
    'label' => '',
    // Opt-in: a visible name that does not fit is cut with an ellipsis instead of wrapping.
    //
    // This is a deliberate exception to an absolute rule, scoped to exactly what the rule
    // protects. The rule below (a visible name is never truncated) is about destinations:
    // "Insig…" cannot be told apart from "Insights" or "Insight reports", so a clipped module
    // name names nothing. That argument does not reach an entry that is not a destination —
    // the account trigger at the foot of a rail, labeled with a person's name, which is
    // unambiguous even when cut and whose row would otherwise grow past its neighbors.
    //
    // So the default stays the rule. A caller
    // who sets this takes the trade knowingly, on an entry where the name is not what tells
    // the entries apart. The full name stays in the accessible name untouched (the span is
    // clipped visually, never shortened), and it is repeated as a `title`, because the kit's
    // own tooltip switches itself off while the rail is expanded and a clipped name would
    // otherwise have no way back to its full text for a sighted reader.
    'truncate' => false,
    // A trailing counter. Digits where a label is visible, a dot where it is not — the
    // digits have no room in a 3.5rem rail, but an unread signal must not simply vanish
    // where it matters most. The count stays in the accessible name in both states.
    'badge' => null,
    // What the counter counts, as a sentence: "3 vouchers wait for review". A dot says only that
    // something waits, and digits beside a visible name say how many but never of what. With it
    // the module carries a tooltip with the sentence in every mode, under the name where the name
    // is a tooltip as well, and the sentence becomes the link's description for a screen reader,
    // so the bare count leaves the name. Ignored without a `badge`.
    //
    // A list of sentences names each waiting item on a line of its own: the tooltip shows at
    // most `badgeLabelLimit` of them and then how many more there are, and the description
    // names every one.
    'badgeLabel' => null,
    'badgeLabelLimit' => 5,
    // A counter that changes in the page: an Alpine expression read in the scope around the entry,
    // a property name such as `unreadCount`. The counter shows while it is above zero and draws its
    // value, `99+` beyond 99. `badge` still gives the count the server knows, for the first paint.
    // A notification center drawn as an entry of the rail keeps its unread count here.
    'liveBadge' => null,
    // Where the tooltip opens: toward the content, the end of the line for a rail at its start,
    // which is the right of a page that reads from the left and the left of one that reads from
    // the right. A rail at the end of the line wants `start`; a side word fixes the side.
    'placement' => 'end',
    // The keyboard shortcut the module's tooltip draws after its name, ⌘ S on a Mac and Ctrl S
    // elsewhere. Unset, the tooltip draws the one the module binds with `x-wk-shortcut`; this is
    // for a shortcut registered another way, and `false` draws none.
    'shortcut' => null,
    'scope' => null,
])

{{-- Read from the enclosing app-rail component. The item cannot decide on its own
     whether its label is drawn — that is the rail's mode — and prop-drilling it onto
     every module is exactly the repetition `@aware` exists to remove. --}}
@aware(['labels' => 'tooltip', 'expandable' => false, 'trackCurrent' => false])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // `@aware` takes a key from any ancestor that holds it; these are read from the family only
    // (Support\AwareProp).
    $labels = \Pushery\WireKit\Support\AwareProp::read('labels', ['app-rail'], 'tooltip');
    $trackCurrent = \Pushery\WireKit\Support\AwareProp::read('trackCurrent', ['app-rail'], false);

    // The modes as the rail wrote them. `@aware` hands back the value the rail was called with,
    // and the rail replaces a value it does not know with its first one, so a rejected value
    // reads here as what `data-labels` and `data-indicator` say.
    $labels = in_array($labels, ['tooltip', 'below', 'inline'], true) ? $labels : 'tooltip';
    $indicator = \Pushery\WireKit\Support\AwareProp::read('indicator', ['app-rail'], 'pill');
    $indicator = in_array($indicator, ['pill', 'edge'], true) ? $indicator : 'pill';

    // An entry writes the classes of the modes its rail can be in, and no others. At runtime
    // `data-labels` holds the mode the rail was given or `inline`, which every rail switches to
    // when it shows its names, and `data-indicator` never changes. So `below` is written only for
    // a rail given `below`, and one indicator's classes only for that indicator, and a rail of
    // twenty entries does not carry the classes of every mode twenty times, nor send them again
    // with every Livewire update.
    //
    // That takes the rail on the component stack. An entry that renders without it, as one inside
    // a component Livewire renders on its own does on an update, cannot tell its rail's modes and
    // writes the classes of all of them.
    $railKnown = \Pushery\WireKit\Support\AwareProp::within(['app-rail']) === true;
    $labelsBelow = ! $railKnown || $labels === 'below';
    $labelsTooltip = ! $railKnown || $labels === 'tooltip';
    $indicatorPill = ! $railKnown || $indicator === 'pill';
    $indicatorEdge = ! $railKnown || $indicator === 'edge';

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('app-rail.item', $attributes->getAttributes());

    // A caller's `x-ref` is filed above the parent component, whose root is the boundary.
    $attributes = \Pushery\WireKit\Support\CallerRef::forward($attributes);

    // HTML reads a boolean attribute by presence, so `disabled="false"` disables and
    // `autofocus="false"` focuses — the opposite of what the call site says, with no error
    // either way. Strip such flags when their value reads as false, before the bag is printed.
    $attributes = \Pushery\WireKit\Support\BooleanProp::stripFalseHtmlFlags($attributes);
    // Echoed into the tag or bound, the URL is written escaped once (Support\UrlProp).
    // An empty address, one of white space or `false` is none, so the item keeps its own `#`.
    $href = \Pushery\WireKit\Support\UrlProp::text($href) ?? '#';

    $active = BooleanProp::from($active, false, 'app-rail.item', 'active');
    $ariaCurrent = \Pushery\WireKit\WireKit::validateProp('app-rail.item', 'current', (string) $current, ['page', 'location', 'true']);
    $truncate = BooleanProp::from($truncate, false, 'app-rail.item', 'truncate');
    // Checked here, under this component's name, so a word the tooltip cannot place is reported
    // where it was written (Support\FloatingPlacement); the tooltip gets the word it can place.
    $placement = \Pushery\WireKit\Support\StrictnessGate::enforce('app-rail.item', 'placement', (string) ($placement ?: 'end'), [...\Pushery\WireKit\Support\FloatingPlacement::ALL, ...\Pushery\WireKit\Support\FloatingPlacement::LOGICAL], 'end');

    // `@aware` hands back the value the parent was called with, before that component's
    // own normalization ran — so `expandable` arrives raw here and gets the same
    // treatment it got there. And, unlike `@props`, `@aware` does not remove its keys
    // from the attribute bag, so a key also written on this tag would render as a stray
    // HTML attribute. Blade accepts both spellings, so both are dropped.
    $expandable = BooleanProp::from($expandable, false);
    $attributes = $attributes->except(['labels', 'expandable', 'trackCurrent', 'track-current']);

    // A caller may mark the module current with `data-current` in the attribute bag
    // instead of `:active`; an explicit `:active` always wins. Livewire's own
    // `data-current` on a `wire:navigate` link is written in the browser and never
    // reaches this bag.
    if (! $active) {
        $dataCurrent = $attributes->get('data-current');
        if ($dataCurrent === true || $dataCurrent === 'true' || $dataCurrent === '1' || $dataCurrent === 'page') {
            $active = true;
        }
    }

    // Text, for the tooltip's name line and its `text`, which escape it once themselves.
    $labelText = $label !== '' ? \Pushery\WireKit\Support\SlotContent::textOf($label) : \Pushery\WireKit\Support\SlotContent::plain($slot);

    // A name under its icon is fitted: it shrinks before a word of it breaks. It keeps the lines it
    // takes at its own size, so a name of several words still wraps between them and shrinks only
    // as far as its widest word needs, never onto fewer lines.
    $labelFitted = $labelsBelow;

    // The counter's sentences, only beside a counter: without one they describe nothing. A string
    // is one sentence, as it always was; a list is one sentence per waiting item.
    $badgeLabel = \Pushery\WireKit\Support\ListProp::renumbered($badgeLabel);
    $liveBadge = is_string($liveBadge) && trim($liveBadge) !== '' ? trim($liveBadge) : null;
    $badgeSentences = match (true) {
        \Pushery\WireKit\Support\LocalizedNumber::countOrNull($badge) === null => [],
        is_array($badgeLabel) => array_values(array_filter(
            array_map(static fn ($sentence): string => trim((string) $sentence), $badgeLabel),
            static fn (string $sentence): bool => $sentence !== '',
        )),
        filled($badgeLabel) => [(string) $badgeLabel],
        default => [],
    };

    // The tooltip's lines: as many sentences as the limit allows, then one line saying how many
    // more wait, so a module with many waiting items keeps a tooltip that fits beside the rail.
    $badgeShown = array_slice($badgeSentences, 0, max(1, \Pushery\WireKit\Support\NumericProp::int($badgeLabelLimit, 0, 'app-rail.item', 'badgeLabelLimit')));
    $badgeMore = count($badgeSentences) - count($badgeShown);

    // The description names every sentence. Several are read as one run of text, so each one
    // without a closing mark of its own ends with a period, and the reader pauses between them.
    $badgeSentence = match (count($badgeSentences)) {
        0 => null,
        1 => $badgeSentences[0],
        default => implode(' ', array_map(
            static fn (string $sentence): string => preg_match('/[.!?…:;]$/u', $sentence) === 1 ? $sentence : $sentence.'.',
            $badgeSentences,
        )),
    };
    $badgeSentenceId = $badgeSentence !== null ? \Pushery\WireKit\Support\DomId::unique(null, 'wk-rail-badge-') : null;

    // The link's description: a caller's own first, then the counter's sentence. Taken out of the
    // bag so the attribute is written once, by the partial.
    $linkDescribedBy = trim(implode(' ', array_filter([(string) $attributes->get('aria-describedby', ''), (string) $badgeSentenceId])));
    $attributes = $attributes->except('aria-describedby');

    // A name tooltip is rendered only where the label is not drawn. Beside a visible caption
    // it is not merely redundant: it gives the link a second source of the same name,
    // which a screen-reader user pays for twice. The counter's sentence is another matter: no
    // mode draws it, so it has a tooltip wherever it is given.
    $nameTooltip = $labels === 'tooltip' && $labelText !== '';
    $needsTooltip = $nameTooltip || $badgeSentence !== null;

    $classes = WireKit::resolveClasses('app-rail.item', 'base', implode(' ', [
        // `relative` is the containing block for both the counter dot and the edge
        // indicator; without it they would anchor to the scroller.
        'relative flex items-center',
        // Derived from the container rather than fixed: a rounded column re-points this for
        // its own subtree so the two arcs stay concentric. See dist/wirekit.css.
        'rounded-[var(--radius-wk-nav-item)]',
        // The inline padding reads a token so the brand can read the same one. Beside an
        // inset panel `--size-wk-rail`'s inset-and-border budget is underspent and the
        // leftover lands inside this module, so the column re-points this token there and the
        // glyph ends up on the column's axis instead of 2.5px beside it. Everywhere else the
        // fallback, the `sm` padding tier, applies. See the `[data-wk-nav-gutter]` block in
        // dist/wirekit.css for the derivation.
        'px-[var(--wk-rail-item-pad,var(--padding-wk-x-sm))] py-[var(--padding-wk-y-sm)]',
        'gap-[var(--space-wk-nav-icon-gap)]',
        // Leading-aligned, not centered — and in the icon-only mode that looks identical,
        // because `--size-wk-rail` is derived from exactly this content: the icon plus these
        // paddings plus the border. Centering there had nothing left to center.
        //
        // Where it stops being identical is the panel shell, which widens the column by the
        // gap to the panel and insets the contents by it. The module is then wider than the
        // glyph and its padding, and a leading-aligned glyph sits off the module's own center
        // by half the surplus.
        //
        // Not centered: a folding column must not move its icon sideways, and centering the
        // icon-only mode alone would do exactly that. The expanded row carries a label beside
        // its glyph and has to stay leading-aligned, so a centered glyph would move by half the
        // surplus on every fold.
        //
        // The surplus exists only beside an inset panel. Removing it would satisfy both, and
        // it cannot be removed without moving one of two further guarded edges: the panel's
        // even four-sided inset, or the module's symmetric visible chrome. Three requirements,
        // satisfiable in pairs and not together, which makes it a decision rather than a defect.
        'justify-start',
        // …except with a caption under the icon, where the row is `flex-col` and the main
        // axis is vertical. There `justify-center` centers the pair in the row's height,
        // which is a different question and still the right answer. Horizontal centering in
        // that mode comes from `items-center` above, on the cross axis.
        //
        // A caption under the icon also takes a tighter gap than the row form — a vertical pair
        // reads as one unit at a spacing that would look cramped horizontally.
        //
        // The inline padding drops to the xs tier in this mode, and that is what buys the
        // caption its room: at the sm tier the pill would take 20px of a 76px column and clip
        // every name over seven characters. The pill still spans the full column, so
        // nothing about the hover target changes.
        ...($labelsBelow ? [
            'group-data-[labels=below]/wk-rail:justify-center',
            'group-data-[labels=below]/wk-rail:flex-col group-data-[labels=below]/wk-rail:gap-[2px]',
            'group-data-[labels=below]/wk-rail:px-[var(--padding-wk-x-xs)]',
        ] : []),
        // The label beside the icon, in the wide rail.
        'group-data-[labels=inline]/wk-rail:justify-start',
        // Resting foreground scoped to NON-active items. Unscoped, this and the active
        // block's foreground are both single-class selectors in the same layer, so the
        // winner would be decided by Tailwind's emission order rather than by state, and
        // the active item could render muted, as sidebar.item notes for itself.
        'not-[[aria-current]]:text-[color:var(--color-wk-rail-muted)]',
        'not-[[aria-current]]:hover:bg-[var(--color-wk-rail-hover-bg)]',
        'not-[[aria-current]]:hover:text-[color:var(--color-wk-rail-hover-fg)]',
        'focus-visible:outline-hidden',
        'focus-visible:ring-[length:var(--ring-wk-width)]',
        'focus-visible:ring-[var(--color-wk-rail-ring)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
    ]), $scope);

    // Two ways to mark the current module, and they are alternatives rather than a base
    // with an addition: `pill` fills the item's box, `edge` draws a bar on the rail's
    // inline-end edge and deliberately leaves the box unfilled. Doing both reads as two
    // selections. Each stays scoped to the rail's `data-indicator`, and only the rail's own
    // indicator is written at all.
    $activeClasses = WireKit::resolveClasses('app-rail.item', 'active', implode(' ', [
        'text-[color:var(--color-wk-rail-active-text)]',
        'font-[number:var(--font-wk-body-weight)]',
        ...($indicatorPill ? [
            'group-data-[indicator=pill]/wk-rail:bg-[var(--color-wk-rail-active-bg)]',
            // The foreground on the fill, which stops being the same color as the foreground on
            // the column once the column is colored — see the accent tone in dist/wirekit.css.
            'group-data-[indicator=pill]/wk-rail:text-[color:var(--color-wk-rail-active-fg)]',
        ] : []),
        // The edge bar. Inset as a percentage rather than given a height, so it tracks
        // the row in every labeling mode — a fixed height is wrong the moment a caption
        // makes the row taller.
        //
        // It sits inside the row. Pulled out into the column's gutter by a negative inset,
        // it would need clearance on the row's end side that the start side does not have,
        // so a column whose rows look symmetrical would not be, and the marker would ride
        // on the outside of a rounded box, where a shape meant to say "this row" stops
        // belonging to the row. Fully rounded, and inset by the hairline that keeps it
        // clear of the row's own corner radius.
        ...($indicatorEdge ? [
            'group-data-[indicator=edge]/wk-rail:after:absolute',
            'group-data-[indicator=edge]/wk-rail:after:top-[20%]',
            'group-data-[indicator=edge]/wk-rail:after:bottom-[20%]',
            'group-data-[indicator=edge]/wk-rail:after:end-[2px]',
            'group-data-[indicator=edge]/wk-rail:after:w-[3px]',
            'group-data-[indicator=edge]/wk-rail:after:rounded-[var(--radius-wk-full)]',
            'group-data-[indicator=edge]/wk-rail:after:bg-[var(--color-wk-rail-active-text)]',
        ] : []),
    ]), $scope);

    // The glyph follows the token the rail's width is built from, rather than a literal of the
    // same size: a theme that sets `--size-wk-rail-icon` would otherwise widen the rail around
    // icons that do not grow. Under the name (`labels="below"`) it follows its own token, which defaults to the
    // same size, so the labeled rail can carry a larger icon without widening the narrow one.
    $iconClasses = WireKit::resolveClasses('app-rail.item', 'icon', implode(' ', [
        'size-[var(--size-wk-rail-icon)]',
        ...($labelsBelow ? ['group-data-[labels=below]/wk-rail:size-[var(--size-wk-rail-icon-labeled)]'] : []),
    ]), $scope);

    // `sr-only` is the resting state, never `hidden` — the string is the link's
    // accessible name and has to survive every mode.
    //
    // And it is never truncated by default. A navigation entry whose name is clipped does not name
    // anything: "Insig…" is not a destination, and the reader cannot tell it from
    // "Insights" or "Insight reports" without hovering. The rule is absolute — so a name
    // that does not fit wraps. An item two lines tall beside items one line tall is a small
    // untidiness; a module nobody can identify is a defect.
    //
    // The one way out is `truncate`, opt-in and argued at the prop: it exists for an entry
    // that is not a destination, and it leaves this default untouched.
    //
    // `break-words` rather than plain wrapping, because a single long word has no space to
    // break at and would otherwise overflow the column instead of wrapping inside it.
    $labelClasses = WireKit::resolveClasses('app-rail.item', 'label', implode(' ', [
        'sr-only',
        // The words wait for `data-wk-names`; the mode does not. Held together on one marker,
        // the icon would ride the widening column out to its middle and snap back at the end.
        // The mode still decides how a
        // name is laid out (below, inline); this decides only whether it is in the layout yet.
        'group-data-[wk-names]/wk-rail:not-sr-only',
        // `max-w-full`, not a full width, and the difference is the whole point. The reset of
        // `sr-only` on the line above sets `width: auto`, and it is emitted after the width
        // utility at the same specificity, so with a full width the name would be as wide as
        // its text: no wrapping could apply, and "Benachrichtigungen" would run out of the
        // rail. That reset does not touch
        // `max-width`, so this bound holds in every build. (The reset's class name is not
        // written out here: Tailwind reads this file as text and would compile it bare.)
        //
        // A name with a word that does not fit shrinks before the word breaks (`$labelFitted`,
        // FitText in the link partial). A word wider than the entry even at the floor breaks at a
        // syllable with a hyphen where the document's `lang` tells the browser how; `break-words`
        // stays the fallback for a word it cannot hyphenate.
        ...($labelsBelow ? [
            'group-data-[labels=below]/wk-rail:max-w-full',
            'group-data-[labels=below]/wk-rail:break-words',
            'group-data-[labels=below]/wk-rail:hyphens-auto',
            'group-data-[labels=below]/wk-rail:text-center',
            'group-data-[labels=below]/wk-rail:text-[length:var(--text-wk-xs)]',
            'group-data-[labels=below]/wk-rail:leading-tight',
        ] : []),

        'group-data-[labels=inline]/wk-rail:min-w-0',
        'group-data-[labels=inline]/wk-rail:flex-1',
        'group-data-[labels=inline]/wk-rail:break-words',
        'group-data-[labels=inline]/wk-rail:text-[length:var(--text-wk-sm)]',

        // Only when the caller opted in. `min-w-0` lets the span shrink below its content in
        // every flex context; `flex-1` is the half `inline` already carries and the expanded
        // `tooltip` state never had, without which an ellipsis has no bounded box to appear in.
        // Written out literally because Tailwind reads source text and cannot extract a class
        // name assembled at runtime.
        // `tooltip` is the mode a rail is given or never holds, so its half waits for that.
        ...($truncate ? [
            'group-data-[wk-names]/wk-rail:min-w-0',
            ...($labelsTooltip ? ['group-data-[labels=tooltip]/wk-rail:flex-1'] : []),
            // Cut only under a pointer that can hover, where the label's tooltip shows the name
            // whole; on a touch screen it wraps (`wk-cut-label` in the stylesheet).
            'wk-cut-label',
        ] : []),
    ]), $scope);

    // Auto-inject rel="noopener noreferrer" when target="_blank". `$attributes->merge`
    // would treat rel as a default, so a caller's own rel (even rel="prev") would win
    // and silently defeat the tabnabbing guard — hence the remove-and-render form.
    $targetAttr = $attributes->get('target', '');
    $opensNewTab = str_contains($targetAttr, '_blank');
    $relAttr = $attributes->get('rel', '');
    $finalRel = $opensNewTab && ! str_contains($relAttr, 'noopener')
        ? trim($relAttr.' noopener noreferrer')
        : $relAttr;
    $computedRel = $opensNewTab ? $finalRel : ($relAttr ?: null);

    // Resolved here rather than inside the partial, and that is not tidiness. Inside a
    // component's slot `$attributes` is the WRAPPER's bag, not this component's — so a
    // partial that reached for it would silently render the tooltip's attributes onto
    // the link in the tooltip branch and this component's in the other, which is a
    // difference no test would notice until something depended on it.
    $railTag = \Pushery\WireKit\WireKit::validateProp('app-rail.item', 'as', (string) $as, ['a', 'button']);

    // A `<button>` arrives with a border, a background, its own font and centered text, and
    // none of that is in the rail's class list because an anchor needs none of it. The reset
    // lives in the shipped stylesheet, not as utilities here — otherwise `as="button"` would
    // work only where the developer's build scanned this package.
    $buttonReset = $railTag === 'button' ? 'wk-rail-item-button' : '';

    // The two pieces of a button's own look that the entry's classes set only in some state:
    // the fill, which the hover and the current pill paint, and the weight, which the current
    // entry sets. At rest they are put back here as utilities, so every state above them still
    // wins. In the reset rule they beat the hover as well, and an entry rendered as a button
    // never answered the pointer.
    $buttonRest = $railTag === 'button' && ! $active ? 'bg-transparent [font-weight:inherit]' : '';

    // The pointer rides the same condition but stays a utility rather than joining
    // that reset rule. Tailwind v4's preflight no longer sets `cursor: pointer` on
    // `button` (v3 did), so every button in this package puts the affordance back through
    // its own class list — the rail item is the one that would spell it somewhere
    // else, and a cursor is an affordance rather than a piece of the UA-chrome reset
    // the rule above undoes. The `<a>` branch gets none: an anchor with an href
    // already carries the pointer, and one without should not claim it.
    $buttonCursor = $railTag === 'button' ? 'cursor-pointer' : '';

    // Under the rail's `track-current` a link entry carries the active classes it does not share
    // with its base, which `x-wk-current` moves after a visit (Support\CurrentState). Its resting
    // look follows `aria-current` by itself (`not-[[aria-current]]:`).
    $trackAttributes = \Pushery\WireKit\Support\BooleanProp::from($trackCurrent, false) && $railTag === 'a'
        ? \Pushery\WireKit\Support\CurrentState::attributes($classes.' '.$activeClasses, $classes)
        : [];

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // item, so they go on its outermost element (Support\OuterAttributes). Where a tooltip wraps
    // the link, that is a `contents` wrapper around the tooltip; a plain link is outermost itself.
    [$outerAttributes, $withoutOuterAttributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    if ($needsTooltip) {
        $attributes = $withoutOuterAttributes;
    } else {
        $outerAttributes = new \Illuminate\View\ComponentAttributeBag([]);
    }

    $linkAttributes = $attributes->except('rel')->merge($trackAttributes)->class(\Pushery\WireKit\Support\CompactClasses::list(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, ['wk-rail-item', 'wk-touch-row', $classes, $activeClasses => $active, $buttonReset => $railTag === 'button', $buttonRest => $buttonRest !== '', $buttonCursor => $railTag === 'button'])));
@endphp

{{-- Three literal branches, and the shape is forced rather than chosen.

     Blade compiles component tags in a pass that runs before statements and echoes, with
     its own attribute scanner — so neither `@if(…) x-bind:… @endif` nor a spread
     `{{ $bag }}` inside the tag is understood. Both leave the opening tag uncompiled
     while the closing tag compiles normally, and the view then dies on an `endif` with
     nothing to open it, at a line number that names the wrong thing entirely.

     So each branch carries a complete, literal tag pair. What would otherwise be three
     copies of the link is one @include — the same reason the sidebar's zones live in a
     partial: the copy that drifts is always the second one.

     `w-full` makes the wrapper fill the rail's column; without it the module's hover
     target is narrower than the row it appears to occupy. No display class sits beside it:
     the tooltip keeps its own `inline-block`, and a second one in this attribute would be
     decided by the stylesheet's order, not by the attribute. `focusable-trigger="false"`
     because the slot is already an <a> — the default would put a second tab stop in front of
     every module. --}}
{{-- `data-wk-rail-item-outer` lets the rail's footer reach the entry through this wrapper, which
     has no box of its own: the room the expanded rail keeps for its toggle is a width cap on the
     last row, and on a `contents` element a width does nothing. --}}
@if($outerAttributes->isNotEmpty())<div class="contents" data-wk-rail-item-outer {{ $outerAttributes }}>@endif
@if($badgeSentence !== null)
    {{-- The counter's sentence, in a tooltip that never goes quiet: no mode draws it. Where the
         name is a tooltip too, the name is the first line while the names are hidden, and goes
         once they show (`expanded` is the rail's live state, as in the branch below).

         `describes` is off in all three branches. The tooltip's text is the link's name, which a
         description would read a second time, or the sentence, which is the link's description
         already through the element after the link. That element sits outside the link, because
         text inside it would join the link's name. --}}
    <x-wirekit::tooltip :placement="$placement" focusable-trigger="false" :describes="false" :shortcut="$shortcut" class="w-full">
        <x-slot:content>
            @if($nameTooltip)
                <span class="block" x-show="! expanded">{{ $labelText }}</span>
            @endif
            {{-- Two or more waiting items are a list, a bullet before each, and a sentence that wraps
                 goes on under its own words rather than under the bullet. One sentence stands
                 alone, and the line of how many more is no item. --}}
            @if(count($badgeShown) > 1)
                <ul data-wk-prose-skip role="list" style="list-style: none; margin: 0; padding: 0;" class="list-none flex flex-col">
                    @foreach($badgeShown as $shownSentence)
                        <li data-wk-prose-skip class="flex gap-[var(--gap-wk-xs)]"><span aria-hidden="true">•</span><span>{{ $shownSentence }}</span></li>
                    @endforeach
                </ul>
            @else
                @foreach($badgeShown as $shownSentence)
                    <span class="block">{{ $shownSentence }}</span>
                @endforeach
            @endif
            @if($badgeMore > 0)
                <span class="block">{{ \Pushery\WireKit\Support\Plural::choice('wirekit::and :count more', $badgeMore, ['count' => $badgeMore]) }}</span>
            @endif
        </x-slot:content>
        @include('wirekit::components.partials.app-rail-link')
        <span id="{{ $badgeSentenceId }}" hidden>{{ $badgeSentence }}</span>
    </x-wirekit::tooltip>
@elseif($needsTooltip)
    {{-- The tooltip must go quiet the moment the label becomes visible, so `disabled` is bound
         to live state rather than decided at render: the tooltip reads the attribute at trigger
         time. Every rail can show its names at runtime, an expandable one on its toggle and any
         rail in a drawer it has to itself, and `expanded` is in scope because the rail's Alpine
         component wraps this subtree. --}}
    <x-wirekit::tooltip :text="$labelText" :placement="$placement" focusable-trigger="false" :describes="false" :shortcut="$shortcut" class="w-full" x-bind:data-wk-tooltip-disabled="expanded">@include('wirekit::components.partials.app-rail-link')</x-wirekit::tooltip>
@else
    @include('wirekit::components.partials.app-rail-link')
@endif
@if($outerAttributes->isNotEmpty())</div>@endif
