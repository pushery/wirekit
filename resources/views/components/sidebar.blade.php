{{-- optimistic-ui: n/a — client-only
     Its state is rail collapse state. That is not a value a server owns, so there is
     nothing to anticipate and nothing to roll back. --}}
@props([
    // Collapse-to-icon rail. When true, the sidebar can collapse to a narrow
    // icon-only rail: an auto-rendered toggle flips the state, item/group labels
    // become sr-only (accessible names preserved), and only icons stay visible.
    'collapsible' => false,
    // Initial collapsed state (only meaningful with `collapsible`). Left unset, the
    // cookie driver below is allowed to answer it instead — which is the whole point
    // of that driver, so an explicit value here wins and turns the seeding off.
    //
    // Null rather than false so those two cases stay apart. Once the boolean cast has
    // run they are the same value, and a server that cannot tell "not set" from
    // "explicitly collapsed=false" would override a developer who asked for expanded.
    'collapsed' => null,
    // The state on a first visit, before the store has anything to say. Of the three cases, an
    // explicit `collapsed` wins and turns the seeding off, a stored value decides when there is
    // one, and with neither this does — so an application whose sidebar should start collapsed
    // and follow the reader afterwards can say so.
    //
    // Both drivers answer this the same way, which is the half that makes it one idea rather
    // than two. The cookie driver seeds the first render from here; the local driver renders
    // from here and then hands this same value to the store read as its fallback, so an empty
    // localStorage keeps it instead of collapsing to `false`.
    //
    // Default `false`.
    'defaultCollapsed' => null,
    // Surface shape. `card` (default) is the self-contained panel: background,
    // border on all four sides, rounded, meant to sit inside a padded column.
    // `flush` is the full-bleed navigation column of the common admin layout —
    // no radius, no surrounding border, the surface inherited from the host, and
    // a single inline-end edge separating it from the content.
    //
    // Two variants rather than a set of booleans, because the halves are not
    // independent: a rounded panel with no border reads as a rendering fault, and
    // a full-bleed column with a radius shows a sliver of the page at each corner.
    // Default `card`.
    // Which ARIA contract this column carries, and the two are not interchangeable.
    //
    // `navigation` (the default) is a list of links: each row is in the tab order, Enter
    // follows it, and the row for
    // the page you are on is marked `aria-current`.
    //
    // `selection` is one control holding many choices: the container is in the tab order
    // once, the arrows move an `aria-activedescendant` marker without moving focus, and
    // the chosen row is marked `aria-selected`. It emits no `aria-current` at all, which
    // is the whole point — announcing a page you are on and a value you have picked are
    // two different claims, and a column that made both would be lying about one.
    'mode' => 'navigation',
    // The chosen value, in `selection` mode. Matched against each row's `value`, so the
    // column can render already-selected on the server rather than waiting for Alpine —
    // a listbox whose selection appears one frame late reads as a flicker.
    'selected' => null,
    'variant' => 'card',
    // The surface tone, on the same `--color-wk-rail-*` roles the module rail reads —
    // minus `accent`, for the reason spelled out where the value is validated. `default` paints
    // the generic surface; the other tones let the second
    // navigation column carry its own color, which is what a console shell needs when
    // its rail is dark chrome and the content is a light sheet.
    //
    // Shared roles rather than a private `--color-wk-sidebar-*` set on purpose: a rail
    // and the column beside it must agree about a color, and two components that must
    // agree should not each own a copy of it.
    'tone' => 'default',
    // Where the auto-rendered collapse toggle sits, or `none` to omit it and
    // supply your own. `none` keeps the state machinery here, so a trigger
    // elsewhere does not mean switching `collapsible` off and rebuilding the rail's
    // Alpine state, the persisted flag and the marker the descendant items read,
    // which would be vendor mechanics reimplemented in an app.
    // An outside trigger reaches this sidebar through the `wirekit:sidebar:toggle`
    // window event instead; see the docs page.
    'toggle' => 'end',
    // Which side of the content this column stands on: 'start' (default) or 'end'.
    //
    // It decides two things a reader reads as one — where the separator is drawn, and which
    // way the collapse chevron points. Both belong on the edge that faces the content: a
    // details panel on the trailing side draws its rule on its leading edge and closes to
    // the right, and the mirror image of that is a rule on the page margin and a chevron
    // pointing into the panel it is closing.
    //
    // Not derivable from `toggle`: `toggle` says where the control sits inside the column,
    // not which side the column is on — the multi-column shell uses `toggle="start"` for a
    // list on the left and a details panel on the right, so the inference would break the
    // list to fix the panel.
    'side' => 'start',
    // Below the shell's breakpoint the column leaves the flow and opens as a drawer from its side,
    // behind a floating button it renders itself, as the shell's navigation opens behind its menu
    // button; from `lg` up it stands in the content as it does without. For a column in the
    // content, such as a details panel beside a reading column, that would keep its width on a phone.
    'drawer' => false,
    // Optional storage key — persists the collapsed state across reloads.
    'persist' => null,
    // Where that choice is remembered: 'local' (default) or 'cookie'.
    //
    // No server can read localStorage, so a column that remembers being collapsed
    // renders at its seed width and corrects itself after the first paint. A nonced
    // script after the column closes that gap — see the partial it includes — but the driver
    // below remains the only way the first render is right without any script at all. The
    // usual answer, a blocking inline script in the head, is unavailable under a strict
    // `script-src 'self'` policy without a nonce.
    //
    // A cookie is the only store Blade and Alpine both read, so this driver mirrors the
    // flag there and the first render is already right. Opt-in on purpose: writing a
    // cookie where a developer asked for localStorage is a behavior change, and a cookie
    // is something an application has to be able to account for.
    'persistDriver' => 'local',
    // Accessible name for the navigation landmark. Defaults to "Sidebar" so
    // assistive tech can tell it apart from the main <nav>; override it when the
    // page carries more than one navigation landmark. Passing aria-label or
    // aria-labelledby directly on the component also wins over this default
    // (and suppresses it, so the <nav> never gets a duplicate/conflicting name).
    'label' => __('wirekit::Sidebar'),
    // The edge shadows on the scrolling middle. On by default, because a
    // scrollbar alone is easy to miss on a track that fades when idle.
    //
    // It has to be separable from the zones, and that is the point of the prop:
    // a developer with their own edge treatment can drop ours without dropping
    // `header` and `footer`, and with them the sticky head and foot, a
    // completely unrelated capability.
    'scrollShadows' => true,
    // The head and foot zones inset their content to line up with the navigation
    // below them. That is right for a brand row or a plain block, and wrong for a
    // component that already insets itself: a `sidebar.item` placed in a zone
    // carries its own padding and ends up indented twice, sitting visibly right of
    // the items it belongs with. Set `false` when the zone's content brings its own.
    'zoneInset' => true,
    // Keep the current entry with the address in a sidebar Livewire keeps across `wire:navigate`
    // visits with `@persist`, which it does not render again: after each visit the entry whose
    // link matches the page takes the current state and `aria-current`, in the browser
    // (`x-wk-current`, utils/current.js). `sidebar.item` reads it from here. Navigation mode only:
    // a picked value is not a page.
    'trackCurrent' => false,
    // Opt-in: a name that does not fit is cut with an ellipsis on one line instead of wrapping,
    // for every entry of the column. `sidebar.item`, `sidebar.collapsible` and `sidebar.group`
    // read it from here and take `truncate` of their own, which wins for that entry and, on a
    // group or a section, for the entries inside it.
    //
    // The default stays the rule of `app-rail.item`: a clipped destination names nothing, so a
    // name wraps. A column narrow by design, with names a reader tells apart by their start,
    // takes the trade knowingly. The full name stays the entry's accessible name, since the cut
    // is visual, and it repeats as a `title` for a pointer.
    'truncate' => false,
    // A handle on the edge that faces the content, by which a reader sets the column's width:
    // dragged, stepped with the side keys or with the two controls beside its grip. The width is
    // kept under `persist` with the same driver as the folded state, and each sidebar keeps its
    // own. Not in `selection` mode, where the column is one control and a separator inside it
    // would be a second.
    'resizable' => false,
    // The width the handle starts from and returns to on Enter or Space, a length in `rem` or
    // `px`. Only with `resizable`; left out, `16rem`, the width the column has without it.
    'width' => null,
    // The bounds of the width a reader drags, lengths in `rem` or `px`. Only with `resizable`.
    'minWidth' => '12rem',
    'maxWidth' => '24rem',
    // The two step controls beside the handle's grip, for a pointer that cannot drag (WCAG 2.5.7),
    // as on `resizable.handle`. Off, that pointer has only the keyboard left. Only with `resizable`.
    'handleSteps' => true,
    // When the three dots of the handle's grip show: `always`, or `hover`, only while the edge is
    // pointed at, focused from the keyboard or dragged; where the pointer cannot hover, at rest
    // either way. Only with `resizable`.
    'handleGrip' => 'always',
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('sidebar', $attributes->getAttributes());

    // The sidebar holds parts with Alpine roots of their own (`sidebar.collapsible`, the collapse
    // toggle): its root is the boundary above which a caller's `x-ref` on them is filed.
    $attributes = \Pushery\WireKit\Support\CallerRef::onRoot($attributes, holdsParts: true);

    // An unknown value of one of these props is reported (Support\StrictnessGate) and renders as
    // the default; a bound `null` or empty string is the default without a word.
    $mode = \Pushery\WireKit\WireKit::validateProp('sidebar', 'mode', \Pushery\WireKit\Support\NumericProp::text($mode ?: 'navigation'), ['navigation', 'selection']);
    $variant = \Pushery\WireKit\WireKit::validateProp('sidebar', 'variant', \Pushery\WireKit\Support\NumericProp::text($variant ?: 'card'), ['card', 'flush']);
    $toggle = \Pushery\WireKit\WireKit::validateProp('sidebar', 'toggle', \Pushery\WireKit\Support\NumericProp::text($toggle ?: 'end'), ['end', 'start', 'none']);
    $side = \Pushery\WireKit\WireKit::validateProp('sidebar', 'side', \Pushery\WireKit\Support\NumericProp::text($side ?: 'start'), ['start', 'end']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $collapsible = BooleanProp::from($collapsible, false, 'sidebar', 'collapsible');
    $zoneInset = BooleanProp::from($zoneInset, true, 'sidebar', 'zoneInset');
    $trackCurrent = BooleanProp::from($trackCurrent, false, 'sidebar', 'trackCurrent');

    // Selection mode and the collapse-to-icon rail do not compose, and the refusal is
    // explicit rather than a half-working hybrid. A collapsed rail hides every label, and
    // a listbox whose options have no visible names is a control nobody can use — while
    // `aria-selected` would still be announced, so it would read as usable to a screen
    // reader and be unusable on screen. Navigation survives collapsing because an icon
    // plus an accessible name is still a link; a choice needs its label.
    //
    // Decided before anything reads the mode, so the fallback is navigation everywhere: the width
    // a reader drags and `track-current` read this, not the mode on the tag, and so do the rows.
    $selectionMode = $mode === 'selection' && ! $collapsible;

    $persistDriver = WireKit::validateProp('sidebar', 'persistDriver', $persistDriver, ['local', 'cookie']);

    // Whether the caller set `collapsed`, taken before anything below answers it: an explicit
    // value wins over the store, in the factory and in the seed script alike.
    $collapsedPinned = $collapsed !== null;

    // The server half of the cookie driver, and it runs before the boolean cast on purpose:
    // the cast turns null into false, and after that "not set" and "explicitly expanded" are
    // one value. Seeding then would override the developer instead of filling in for them.
    // Which store is asked, and in what order, is `PersistedCookie`'s to say: `app-rail` and
    // `sidebar.collapse-toggle` read the same flag, and one read keeps the three agreeing.
    if ($collapsed === null && $persistDriver === 'cookie' && $persist !== null) {
        $collapsed = \Pushery\WireKit\Support\PersistedCookie::flag($persist);
    }

    // The seeding above only fires when the store has something. Where it does not, this is the
    // answer.
    $defaultCollapsed = BooleanProp::from($defaultCollapsed, false, 'sidebar', 'defaultCollapsed');
    $collapsed = BooleanProp::from($collapsed, $defaultCollapsed, 'sidebar', 'collapsed');

    // The width a reader sets. A length is a number with `rem` or `px`; anything else is reported
    // and takes the default, as an unknown value of a list does.
    // Normalized here for the report a value that is no boolean gets at the tag that carries it;
    // the rows read `truncate` from their family through AwareProp, where the nearest value wins.
    $truncate = BooleanProp::from($truncate, false, 'sidebar', 'truncate');
    $resizable = BooleanProp::from($resizable, false, 'sidebar', 'resizable') && ! $selectionMode;
    $drawer = BooleanProp::from($drawer, false, 'sidebar', 'drawer');
    $drawerId = $drawer ? \Pushery\WireKit\Support\DomId::unique(null, 'wk-sidebar-drawer-') : null;
    $sidebarLength = static function (mixed $value, string $prop, string $default): string {
        if ($value === null || $value === '') {
            return $default;
        }

        $text = trim(\Pushery\WireKit\Support\NumericProp::text($value));

        return preg_match('/^\d+(?:\.\d+)?(?:px|rem)$/', $text) === 1
            ? $text
            : \Pushery\WireKit\Support\StrictnessGate::reject('sidebar', $prop, $text, 'a length in rem or px, such as 16rem', $default);
    };
    $width = $resizable ? $sidebarLength($width, 'width', '16rem') : null;
    $minWidth = $resizable ? $sidebarLength($minWidth, 'minWidth', '12rem') : null;
    $maxWidth = $resizable ? $sidebarLength($maxWidth, 'maxWidth', '24rem') : null;
    $handleSteps = BooleanProp::from($handleSteps, true, 'sidebar', 'handleSteps') && $resizable;
    $handleGrip = $resizable ? WireKit::validateProp('sidebar', 'handleGrip', \Pushery\WireKit\Support\NumericProp::text($handleGrip ?: 'always'), ['always', 'hover']) : 'always';

    // The handle is named after the column it sizes, as text: a label given as markup would
    // otherwise reach the attribute with its tags. Without a label it keeps the default name, since
    // a separator a reader can move needs one.
    $widthHandleLabel = $resizable ? \Pushery\WireKit\Support\SlotContent::textOf($label) : null;
    $widthHandleLabel = $widthHandleLabel === '' ? __('wirekit::Sidebar') : $widthHandleLabel;

    // The first paint at the width the reader left. The cookie driver answers here, the local
    // driver through the seed after the column. A stored width is clamped in CSS, so bounds that
    // were narrowed since the reader's last visit hold from the first frame.
    if ($resizable) {
        $storedWidth = $persist !== null && $persistDriver === 'cookie'
            ? \Pushery\WireKit\Support\PersistedCookie::pixels($persist.'-width')
            : null;

        $attributes = $attributes->style([
            '--wk-sidebar-w: '.($storedWidth === null ? $width : "clamp({$minWidth}, {$storedWidth}px, {$maxWidth})"),
        ]);
    }

    // Landmark accessible name. Only emit our default `aria-label` when the
    // developer supplied neither aria-label nor aria-labelledby directly on the
    // component — a raw aria-label / aria-labelledby always wins and suppresses
    // the default, so the <nav> never carries a duplicate or conflicting name.
    // Merging (vs a hardcoded literal) also keeps every other passed-through
    // attribute (id, data-*) intact instead of dropping it.
    $navLabelAttrs = ($attributes->has('aria-label') || $attributes->has('aria-labelledby'))
        ? []
        : ['aria-label' => $label !== null ? \Pushery\WireKit\Support\SlotContent::textOf($label) : null];

    // With `drawer`: the column's name names the dialog it is below the breakpoint and the button
    // that opens it, which reads as that name with its expanded state. The panel stands in the row
    // as `display: contents` from `lg` up, and below it is fixed at the column's side, as wide as the
    // column and never wider than the screen less the strip the kit's drawer leaves. Its foot stays
    // clear for the close button, which stands on the spot of the floating button, so the column's
    // last rows never sit under it.
    $drawerName = $drawer
        ? (filled(\Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label')) ? (string) \Pushery\WireKit\Support\AttributeText::get($attributes, 'aria-label') : ($label !== null ? \Pushery\WireKit\Support\SlotContent::textOf($label) : __('wirekit::Sidebar')))
        : null;
    $drawerPanelClasses = implode(' ', [
        'wk-sidebar-drawer lg:contents focus:outline-hidden',
        'max-lg:fixed max-lg:inset-y-0 max-lg:z-[var(--z-wk-drawer)] max-lg:overflow-y-auto',
        $side === 'end' ? 'max-lg:end-0' : 'max-lg:start-0',
        'max-lg:w-[min(var(--wk-sidebar-w,16rem),calc(100vw-var(--size-wk-drawer-inset)))]',
        'max-lg:pb-[calc(var(--size-wk-touch-target)_+_var(--padding-wk-y-lg)_*_2_+_env(safe-area-inset-bottom,0px))]',
        'max-lg:bg-[var(--color-wk-bg-elevated)] max-lg:shadow-[var(--shadow-wk-lg)]',
    ]);
    $drawerBackdropClasses = 'lg:hidden fixed inset-0 z-[calc(var(--z-wk-drawer)-1)] bg-[var(--color-wk-overlay)]';
    $drawerToggleClasses = implode(' ', [
        'lg:hidden fixed bottom-[calc(var(--padding-wk-y-lg)_+_env(safe-area-inset-bottom,0px))] z-[var(--z-wk-sticky)]',
        $side === 'end' ? 'end-[calc(var(--padding-wk-x-lg)_+_var(--wk-scrollbar-inset,0px))]' : 'start-[var(--padding-wk-x-lg)]',
        'wk-touch-target inline-flex items-center justify-center size-[var(--size-wk-touch-target)] rounded-full cursor-pointer',
        'bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)] border-[length:var(--border-wk-width)] border-[color:var(--color-wk-border)] shadow-[var(--shadow-wk-lg)]',
        'hover:bg-[var(--color-wk-bg-hover)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
    ]);

    // Merged into the bag rather than written as a conditional attribute on the tag.
    // `<nav @if(…) data-wk-tone=… @endif {{ $attributes }}>` leaves the spaces around the
    // conditional behind when it is false, so an untoned sidebar would render
    // `<nav  aria-label=` with two spaces.
    // One merge, not two chained ones: a second `->merge()` call re-orders the rendered
    // attributes (class ahead of aria-label). The union keeps the label first.
    $navLabelAttrs += $tone === 'default' ? [] : ['data-wk-tone' => $tone];

    // Published so the token remap in dist/wirekit.css can tell a flush column — which
    // paints nothing and therefore sits on whatever chrome is behind it — from a card, which
    // brings its own surface and must keep its own tokens with it.
    $navLabelAttrs += ['data-variant' => $variant];

    // The current entry follows the address after a visit, in the same merge for the same reason.
    $navLabelAttrs += $trackCurrent && ! $selectionMode ? ['x-wk-current' => ''] : [];

    // Sidebar root: a semantic <nav> landmark that holds grouped navigation
    // items. Uniform `p-[var(--padding-wk-y-sm)]` (= 0.375rem all four
    // sides) so the outer gap between the sidebar border and each item's
    // hover/active highlight matches the inner gap between the item edge
    // and the label text. With asymmetric `px-x-sm py-y-sm` (0.625rem
    // horizontal, 0.375rem vertical) the outer gap would look 67% larger
    // than the inner — visually unbalanced.

    // No `accent` here, and the omission is deliberate rather than an oversight.
    //
    // A sidebar's contents are ordinary components — items, groups, disclosures, a profile
    // row — and they read the generic tokens, which a toned column remaps for its subtree.
    // That works for a tone whose hover and active surfaces are a small tint: the foreground
    // stays legible on them. It does not work for the accent tone, whose hover and active
    // states invert, because a generic component paints its foreground from one token and its
    // hover surface from another and cannot switch them together. The result would be a label
    // in exactly the color of the fill behind it.
    //
    // The rail is safe there because its items switch both at once, through roles built for
    // it (`--color-wk-rail-hover-fg` / `-active-fg`). Rather than ship a combination that is
    // unreadable on several of the bundled themes, the scale here stops at the tones a generic
    // subtree can carry. A colored second column is expressible by toning the rail and
    // leaving this one neutral, which is what every reference console does anyway.
    $tone = WireKit::validateProp('sidebar', 'tone', $tone, ['default', 'muted', 'inverse']);

    // A toned column paints from the roles; an untoned one keeps the generic literals
    // rather than routing through a variable with the same value. The two resolve
    // identically, and that is exactly the reason: a sidebar nobody toned must not depend
    // on a token a developer might repoint for their rail.
    $toneSurface = $tone === 'default'
        ? 'bg-[var(--color-wk-bg-elevated)] text-[color:var(--color-wk-text)]'
        : 'bg-[var(--color-wk-rail-bg)]';
    $toneBorder = $tone === 'default'
        ? 'border-[var(--color-wk-border)]'
        : 'border-[var(--color-wk-rail-border)]';

    // The surface half, split out so the two shapes read as alternatives rather
    // than as a base with exceptions bolted on. `border-e` is the logical
    // inline-end edge, so a document that reads from the right gets the separator on the side
    // that faces its content instead of the side that faces the page margin.
    // The edge that faces the content, written out as two literal class names.
    //
    // `'border-'.$edge.'-[length:…]'` reads better and is invisible to Tailwind: the scanner
    // reads text, so a class assembled from fragments appears nowhere in this file and is
    // emitted into no stylesheet. Both sides would lose their separator entirely, so both
    // spellings stay whole here.
    //
    // Logical edges, so a document that reads from the right mirrors with the writing direction rather
    // than against it.
    $contentEdgeBorder = $side === 'end'
        ? 'border-s-[length:var(--border-wk-width)]'
        : 'border-e-[length:var(--border-wk-width)]';

    // The collapse glyph reads `$side` too; it is drawn in `partials/sidebar-collapse-glyph`, which
    // `sidebar.collapse-toggle` shares.

    $surface = $variant === 'flush'
        ? [
            $contentEdgeBorder,
            $toneBorder,
            // Fills its column: the edge is drawn on this element, so a nav sized to
            // its content would end the separator wherever the last item happens to
            // fall, which reads as a rendering fault rather than as a short list. The
            // card variant must not have it, because a card is supposed to be as tall
            // as its content.
            'h-full',
            // A flush column deliberately paints nothing by default — flush means the
            // host's background is the column's. A toned one has to paint, or the tone it
            // was given is simply not there. Emitted only when toned, so a default
            // flush column paints nothing.
            ...($tone === 'default' ? [] : [$toneSurface]),
        ]
        : [
            $toneSurface,
            'border-[length:var(--border-wk-width)]',
            $toneBorder,
            'rounded-[var(--radius-wk-lg)]',
        ];

    $classes = WireKit::resolveClasses('sidebar', 'base', implode(' ', [
        // Marker class. The tone remap in dist/wirekit.css addresses the column through
        // it — a `group/wk-sidebar` name is a Tailwind grouping handle, not something a
        // stylesheet or a script can select.
        'wk-sidebar',
        // Publishes what this column pads its children by, so a chrome band placed in a zone
        // can cancel it without hardcoding the token. See shell-bar's `bleed`.
        '[--wk-nav-pad:var(--padding-wk-y-sm)]',
        'flex flex-col',
        // No gap between the zones, deliberately. A gap here would space head-from-scroller
        // and scroller-from-foot, so the first row would sit a full 8px lower than the
        // rail's first module before its own spacing even began. The scroller pads itself,
        // exactly as the rail's does, which puts the two columns on one rhythm instead of
        // two that happen to look close.
        'p-[var(--padding-wk-y-sm)]',
        'text-[length:var(--text-wk-sm)]',
        ...$surface,
        // The handle stands on the column's edge, placed against it. A column that does not fold
        // takes its width from the handle here; a folding one swaps its two widths below. Both keep
        // the width the reader gives them: in a row beside text, a flex item that may shrink gives
        // way to the text and stands narrower than the reader made it, and a drag or a step of the
        // keys then moves its edge only part of the way.
        ...($resizable ? ['relative', 'shrink-0'] : []),
        ...($resizable && ! $collapsible ? ['w-[var(--wk-sidebar-w,16rem)]'] : []),
    ]), $scope);

    // The refusal of selection mode with the rail is decided above, where `$selectionMode` is set.
    if ($mode === 'selection' && $collapsible && config('app.debug')) {
        $collapsibleSelectionWarning = '[wirekit] sidebar: `mode="selection"` is ignored while '
            .'`collapsible` is set. A collapsed rail hides the labels a listbox option needs, so '
            .'the column would announce a selection nobody can read. Drop `collapsible`, or keep '
            .'the navigation contract.';
    }

    // Collapse toggle button — only rendered (and only styled) for a collapsible
    // sidebar. Resolvable rather than a local variable: as a local it could not be
    // themed, moved or replaced, and the only way to restyle the one chrome control
    // in the component would be a CSS rule against `> button:first-child` — a selector
    // that depends on the vendor's child order and breaks the moment anything is
    // rendered before it.
    // Where the control stands in the column, on the tooltip around it: the tooltip's root is
    // the column's child, and placement written on the button inside it reached nothing, so the
    // button stood at the start in both states, a few pixels off the item icons. Expanded it
    // lines up with the icons at the inline start, collapsed it centers in the rail as they do.
    // Inside the footer band the band places it, and these say nothing.
    $collapsePlacementClasses = \Pushery\WireKit\Support\SlotContent::given($footer ?? null)
        ? ''
        : 'self-start group-data-[collapsed]/wk-sidebar:self-center';

    $collapseBtnClasses = WireKit::resolveClasses('sidebar', 'toggle', implode(' ', [
        // Bottom of the column, and never touching the row above it.
        //
        // The documentation tells the reader to click "the chevron toggle at the bottom of
        // the sidebar", and the app rail's expander is down there too: two components, one
        // gesture, one place to look for it.
        //
        // `mt-auto` claims the leftover height when the column is taller than its content;
        // with a short list it simply ends up last, which is the same thing to look at.
        //
        // The spacing lives here, and only one `mt-` utility may: two on one element fight
        // and the later one wins.
        //
        // A row gap on the column could not be selective: it would space every zone
        // boundary, including the one between the scroller's bottom shadow and the
        // footer's rule, where the rule is the boundary and wants nothing in front of it.
        //
        // `mt-auto` still does the pushing; the gap token is added on top so the control
        // keeps its distance from the last row of a short list.
        // The push and the gap cannot sit here together: an auto top margin and a tokened
        // one are the same property, so the later one in the emitted stylesheet wins and the
        // other is simply not applied. So the two jobs live on two different elements: the
        // wrapper at the include site claims the leftover height, and the token margin stays
        // here on the button. One `margin-top` each, so neither can silently drop the other.
        // This note does not spell the combined utility: Tailwind scans this file as text, so
        // an example class written in prose becomes a real rule in the compiled sheet with
        // nothing in the markup behind it.
        \Pushery\WireKit\Support\SlotContent::given($footer ?? null) ? '' : 'mt-[var(--space-wk-nav-gap)]',
        'inline-flex items-center justify-center shrink-0',
        // The row's own inset across, so the glyph stands in the column of the item icons, in
        // the footer band as in the column.
        'py-[var(--padding-wk-y-xs)] px-[var(--padding-wk-x-sm)] rounded-[var(--radius-wk-sm)]',
        'text-[color:var(--color-wk-text-muted)]',
        'hover:bg-[var(--color-wk-bg-active)] hover:text-[color:var(--color-wk-text)]',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        'transition-colors duration-[var(--transition-wk-duration)] cursor-pointer',
        // Riding on the footer band, in flow. The band places it (`.wk-shell-foot` in
        // `dist/wirekit.css`), the one place that knows how tall it is: a 28px control in a
        // 56px band that is a flex row stretches nothing, and the highlight of the row beside
        // it stops where the control's space begins. Out of flow it would need offsets
        // assembled here in PHP, which Tailwind never sees, and they would resolve against
        // the tooltip wrapper beside the button rather than against the band.
        '',
    ]), $scope);

    // Three zones — fixed head, scrolling middle, fixed foot — but only when a
    // head or foot is actually supplied. A sidebar with neither renders its slot
    // bare.
    //
    // The zones exist because every developer building this layout writes the same
    // three lines and makes the same mistake in them: without `min-h-0` on the
    // middle, a flex item refuses to shrink below its content, so the head and
    // foot are pushed out of view and scroll away with the list instead of staying
    // put. The bug looks like the scroll region is missing when in fact it is the
    // whole column that scrolled.
    $hasZones = \Pushery\WireKit\Support\SlotContent::given($header ?? null) || \Pushery\WireKit\Support\SlotContent::given($footer ?? null);
    $scrollShadows = BooleanProp::from($scrollShadows, true, 'sidebar', 'scrollShadows');
@endphp

@if(isset($collapsibleSelectionWarning))
    {{-- Dev-only, and it renders before the column so it is visible even when the sidebar
         itself is what looks wrong. Silent in production, like every other dev warning
         here — it uses the same Alpine helper because naming `console` throws while
         building a component under Alpine's CSP build. --}}
    <div x-data="wirekitDevWarning({ message: {{ \Pushery\WireKit\Support\AlpinePayload::from($collapsibleSelectionWarning) }} })" hidden></div>
@endif

{{-- With `drawer` the column stands in a panel that is `display: contents` from `lg` up, so it
     stays a flex item of its row, and below it the panel is the drawer: shown only while open
     (`data-open`, read by the stylesheet, so a first paint before the script shows no drawer), a
     dialog with the column's name, and the overlay's trap, Escape and backdrop around it. The
     seeds after the column stay inside the panel, right after the column they read. The column
     is `partials.sidebar-column`, so each branch below holds its whole element. --}}
@if($drawer)
<div class="contents" x-data="wirekitSidebarDrawer({ name: {{ \Pushery\WireKit\Support\AlpinePayload::string((string) $drawerId) }} })" x-on:keydown.escape.window="onWindowEscape($event)">
    <div x-ref="panel" id="{{ $drawerId }}" data-wk-sidebar-drawer tabindex="-1" x-bind:data-open="isOpen ? '' : null" x-bind:role="isDrawer ? 'dialog' : null" x-bind:aria-modal="isDrawer ? 'true' : null" x-bind:aria-label="isDrawer ? {{ \Pushery\WireKit\Support\AlpinePayload::string((string) $drawerName) }} : null" class="{{ $drawerPanelClasses }}">
        {{-- The drawer's own close control, on the spot of the floating button that opened it, as
             the shell's drawer puts its close button on the spot of its menu button: one control in
             one place opens and closes the column, and a second tap there closes it rather than
             landing on whatever the column drew in that corner. First in the panel, so first in its
             tab order. It has the floating button's look and place, and is hidden from the
             breakpoint up, where the column stands in its row. --}}
        <button type="button" data-wk-sidebar-drawer-close x-on:click="$data.close()" aria-label="{{ __('wirekit::Close') }}" class="{{ $drawerToggleClasses }}">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
            </svg>
        </button>
        @include('wirekit::components.partials.sidebar-column')
    </div>
    <div x-show="isOpen && isDrawer" x-cloak aria-hidden="true" x-on:click="handleBackdropClick()" class="{{ $drawerBackdropClasses }}"></div>
    {{-- The floating button: below the breakpoint only, at the column's side over the content. A
         panel with a column at that side, mirrored in a page read from the right. --}}
    <button type="button" data-wk-sidebar-drawer-toggle x-on:click="show($el)" aria-expanded="false" x-bind:aria-expanded="isOpen ? 'true' : 'false'" aria-controls="{{ $drawerId }}" aria-label="{{ $drawerName }}" class="{{ $drawerToggleClasses }}">
        <svg class="h-5 w-5 rtl:-scale-x-100" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <rect x="3.75" y="4.5" width="16.5" height="15" rx="2.25" />
            <path stroke-linecap="round" d="{{ $side === 'end' ? 'M14.25 4.5v15' : 'M9.75 4.5v15' }}" />
        </svg>
    </button>
</div>
@else
@include('wirekit::components.partials.sidebar-column')
@endif
