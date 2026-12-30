{{-- optimistic-ui: n/a — navigation
     Tiles that link somewhere. They navigate. --}}
@props([
    // The empty state. `empty` replaces the body rather than sitting beside it: the screen a
    // new user sees first is the one with no data, and a single muted sentence can only say
    // that nothing is here — it cannot say what to do about it, which is the whole job of that
    // screen. `emptyText` is the default, so a caller that does not care changes nothing.
    // Same shape as data-table.
    'emptyText' => __('wirekit::Nothing here yet'),
    // The fleet: a list of entities to render as status tiles. Each entry:
    //   ['key' => 'app-1', 'label' => __('wirekit::shop.example'), 'intent' => 'danger', 'href' => '…', 'meta' => '2 issues']
    // intent ∈ success | warning | danger | info | neutral (anything else → neutral).
    // 'href' makes the tile a keyboard-operable link; 'meta' is an optional caption.
    'items' => [],
    // Show a count-per-intent legend above the grid (only intents present are listed).
    'legend' => false,
    // Responsive grid column spec, forwarded verbatim to the grid component (never
    // interpolated here — the literal-class safelist lives in grid).
    'columns' => '2 sm:3 md:4 lg:6',
    'gap' => 'sm',
    // Promote the status word from the screen-reader-only span into a visible,
    // intent-tinted caption on every tile. Off by default: the word is then for
    // screen readers only.
    'showStatus' => false,
    // Let the caption wrap instead of clamping it to one line. Off by default, and
    // that default is load-bearing rather than caution: a wrapping caption grows the
    // whole grid row, so flipping it for everyone would move every dashboard that
    // uses this. On for the case the clamp destroys — when the caption is the
    // message ("Used disk space: 87% on /var") rather than a two-word count.
    'wrapMeta' => false,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('status-tiles', $attributes->getAttributes());

    // A caller's `wire:key`, `x-show`, `wire:show` and their transitions are about the whole
    // component, so they go on the outermost element while the bag lands further in: see
    // Support\OuterAttributes.
    [$outerAttributes, $attributes] = \Pushery\WireKit\Support\OuterAttributes::split($attributes);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $legend = BooleanProp::from($legend, false, 'status-tiles', 'legend');
    $showStatus = BooleanProp::from($showStatus, false, 'status-tiles', 'showStatus');
    $wrapMeta = BooleanProp::from($wrapMeta, false, 'status-tiles', 'wrapMeta');

    // One variable rather than the same ternary twice: the two render branches
    // below are copies of each other, and a fix applied to one of them is the
    // shape of bug this component would hide well.
    $metaClamp = $wrapMeta ? 'break-words' : 'truncate';

    // Status-Tiles — N entities as colored status tiles, one glance (a fleet light).
    // Each tile is colored by its intent and carries a distinct icon shape plus a
    // spoken status word, so status never depends on color alone — WCAG 1.4.1. The
    // soft tinted surface + 25%-tinted border mirror the badge component's soft
    // intents so the whole library reads with one visual grammar.

    $intents = ['success', 'warning', 'danger', 'info', 'neutral'];

    // Soft tile surface (background + border) per intent — the badge-soft treatment.
    $intentSurface = fn (string $intent): string => match ($intent) {
        'success' => 'bg-[color-mix(in_srgb,var(--color-wk-success)_12%,var(--color-wk-bg))] border-[color-mix(in_srgb,var(--color-wk-success)_25%,transparent)]',
        'warning' => 'bg-[color-mix(in_srgb,var(--color-wk-warning)_12%,var(--color-wk-bg))] border-[color-mix(in_srgb,var(--color-wk-warning)_25%,transparent)]',
        'danger' => 'bg-[color-mix(in_srgb,var(--color-wk-danger)_12%,var(--color-wk-bg))] border-[color-mix(in_srgb,var(--color-wk-danger)_25%,transparent)]',
        'info' => 'bg-[color-mix(in_srgb,var(--color-wk-info-tone)_8%,var(--color-wk-bg))] border-[color-mix(in_srgb,var(--color-wk-info-tone)_20%,transparent)]',
        default => 'bg-[var(--color-wk-bg-muted)] border-[var(--color-wk-border-subtle)]',
    };

    // Icon-tint color per intent (the -text variants clear ≥4.5:1 on the soft bg).
    $intentColor = fn (string $intent): string => match ($intent) {
        'success' => 'var(--color-wk-success-text)',
        'warning' => 'var(--color-wk-warning-text)',
        'danger' => 'var(--color-wk-danger-text)',
        'info' => 'var(--color-wk-info-text)',
        default => 'var(--color-wk-text-muted)',
    };

    // A distinct icon shape per intent — the shape (not the color) is what survives a
    // monochrome (color-stripped) render, so a colorblind reader still tells the states apart.
    $intentIconClasses = e(\Pushery\WireKit\Support\CompactClasses::map('h-4 w-4'));
    $intentIcon = fn (string $intent): string => match ($intent) {
        'success' => '<svg aria-hidden="true" class="'.$intentIconClasses.'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.7-9.7a1 1 0 00-1.4-1.4L9 10.2 7.7 8.9a1 1 0 00-1.4 1.4l2 2a1 1 0 001.4 0l4-4z" clip-rule="evenodd"/></svg>',
        'warning' => '<svg aria-hidden="true" class="'.$intentIconClasses.'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.5 2.9c.7-1.2 2.4-1.2 3 0l6 10.4c.7 1.1-.2 2.6-1.5 2.6H4c-1.3 0-2.2-1.5-1.5-2.6L8.5 2.9zM10 6a1 1 0 00-1 1v3a1 1 0 002 0V7a1 1 0 00-1-1zm0 8a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>',
        'danger' => '<svg aria-hidden="true" class="'.$intentIconClasses.'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.7 7.3a1 1 0 00-1.4 1.4L8.6 10l-1.3 1.3a1 1 0 101.4 1.4L10 11.4l1.3 1.3a1 1 0 001.4-1.4L11.4 10l1.3-1.3a1 1 0 10-1.4-1.4L10 8.6 8.7 7.3z" clip-rule="evenodd"/></svg>',
        'info' => '<svg aria-hidden="true" class="'.$intentIconClasses.'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM9 8a1 1 0 012 0v5a1 1 0 01-2 0V8zm1-4a1 1 0 100 2 1 1 0 000-2z" clip-rule="evenodd"/></svg>',
        default => '<svg aria-hidden="true" class="'.$intentIconClasses.'" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM6 9a1 1 0 000 2h8a1 1 0 100-2H6z" clip-rule="evenodd"/></svg>',
    };

    // The spoken status word (screen readers + legend). Translatable.
    $intentWord = fn (string $intent): string => match ($intent) {
        'success' => __('wirekit::OK'),
        'warning' => __('wirekit::Warning'),
        'danger' => __('wirekit::Critical'),
        'info' => __('wirekit::Info'),
        default => __('wirekit::Unknown'),
    };

    // Shared tile-box classes; link tiles additionally get hover elevation + a focus ring.
    // justify-center: the grid stretches every tile to the row's tallest (the ones with
    // a `meta` caption), so a tile without meta would otherwise top-align its single line
    // and leave a lopsided gap below. Centering the content balances the vertical spacing
    // in every tile regardless of whether it has a caption.
    // The tile is a block outer carrying the real padding, wrapping an inner flex
    // centerer ($tileInner). This is deliberate: a flex column used directly as a
    // stretched grid item sizes the auto row to its content height and then border-box
    // squeezes the vertical padding to zero, so a two-line tile would jam its label against
    // the top edge, and a fixed min-height would hold for one font size only. A block
    // outer's padding is counted in the grid row, so it always applies and adapts to the
    // real content; the inner flex then vertically centers, balancing both the two-line
    // tiles and the single-line (no-caption) ones at the same row height.
    // h-full so the tile fills the listitem wrapper the grid stretches (the wrapper, not
    // the tile, is the grid item: role="listitem" sits on the wrapper so the <a> keeps
    // its native link role).
    $tileBase = 'block h-full rounded-[var(--radius-wk-md)] border-[length:var(--border-wk-width)] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] text-[color:var(--color-wk-text)]';
    $tileInner = 'flex h-full flex-col justify-center gap-[var(--gap-wk-xs)]';
    $tileLink = ' transition-shadow hover:shadow-[var(--shadow-wk-sm)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]';

    // Normalize + pre-resolve every tile so the markup below stays pure data (no
    // closures / dynamic element tags — those break Blade's slot compilation), and
    // tally each intent for the legend.
    $tiles = [];
    $counts = array_fill_keys($intents, 0);
    foreach (\Pushery\WireKit\Support\ListProp::from($items, 'status-tiles', 'items') as $item) {
        // A tile without an intent is neutral. One outside the list is reported and neutral as well.
        $givenIntent = $item['intent'] ?? null;
        $intent = in_array($givenIntent, $intents, true) ? $givenIntent : 'neutral';

        if ($givenIntent !== null && $givenIntent !== '' && $intent !== $givenIntent) {
            \Pushery\WireKit\Support\StrictnessGate::reject('status-tiles', 'items', 'intent '.(is_bool($givenIntent) ? ($givenIntent ? 'true' : 'false') : \Pushery\WireKit\Support\NumericProp::text($givenIntent)), 'an intent of success, warning, danger, info or neutral', 'neutral');
        }
        // Tiles come from a database, and a target that could run script draws as a tile
        // without a link, the same as a tile that never had one.
        // Compared with '' rather than tested for truth: `0` is a relative URL.
        $href = \Pushery\WireKit\Support\SafeUrl::href($item['href'] ?? null);
        $href = $href === '' ? null : $href;

        // The word the tile says, which is not the same question as how severe it is.
        //
        // Derived from the intent unless the caller states it. There are five words on
        // the intent axis and domains have more states than that, so deriving forces
        // two of them onto one word — and the pair it collapses is usually the one that
        // matters. A health check that ran and reports a problem and a check that
        // crashed are both `danger`: the first points at the application, the second at
        // the monitoring. Shown as one word, an operator is sent to the wrong place, and
        // the color cannot rescue it because the color is the same by construction.
        //
        // Absent, the word comes from the intent. Present, only the word
        // moves: the `sr-only` "Status:" prefix, the intent tint and the shaped icon are
        // all untouched, so a custom word cannot cost the tile its accessible name or
        // its non-color channel.
        $statusWord = isset($item['status']) && (string) $item['status'] !== ''
            ? (string) $item['status']
            : $intentWord($intent);
        $tiles[] = [
            'key' => (string) ($item['key'] ?? ''),
            'label' => (string) ($item['label'] ?? ''),
            'href' => $href,
            'meta' => isset($item['meta']) ? (string) $item['meta'] : null,
            'color' => $intentColor($intent),
            'icon' => $intentIcon($intent),
            // NB the space before $intentSurface: without it the last $tileBase class
            // (py-1) would glue onto the first surface class (bg-…) and silently kill
            // the tile's vertical padding.
            'statusText' => __('wirekit::Status: :status', ['status' => $statusWord]),
            // The blank status word (no "Status:" prefix) for the visible caption.
            'statusWord' => $statusWord,
            'class' => $tileBase.' '.$intentSurface($intent).($href !== null ? $tileLink : ''),
        ];
        $counts[$intent]++;
    }

    $wrapperClasses = WireKit::resolveClasses('status-tiles', 'base', 'flex flex-col gap-[var(--gap-wk-md)]', $scope);
@endphp

<div {{ $outerAttributes }} {{ $attributes->only('class')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$wrapperClasses])) }} data-wk-sr-host>
    @if($legend && count($tiles) > 0)
        {{-- Legend: intent word + count + shaped icon (never color alone). --}}
        <div class="flex flex-wrap gap-x-[var(--gap-wk-md)] gap-y-[var(--gap-wk-xs)]">
            @foreach($counts as $intent => $n)
                @if($n > 0)
                    <span class="inline-flex items-center gap-[var(--gap-wk-xs)] text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]">
                        <span style="color: {{ $intentColor($intent) }}">{!! $intentIcon($intent) !!}</span>
                        {{ $intentWord($intent) }} ({{ $n }})
                    </span>
                @endif
            @endforeach
        </div>
    @endif

    {{-- The tile grid is the ARIA list (role on the grid element itself, so the
         tiles are its direct listitem children). The caller's aria-label + other
         attributes forward onto it. --}}
    @wirekitLast($tiles === [])
        {{-- The empty state replaces the grid rather than sitting inside it: a `role="list"`
             with no listitem is a list that promises entries and has none, and axe reports it.
             The container keeps the centering and padding either way, so a slot holding an
             `<x-wirekit::empty-state>` lands where the sentence does. --}}
        <div {{ $attributes->except('class')->class(['flex flex-col items-center justify-center gap-[var(--gap-wk-xs)] px-[var(--padding-wk-x-md)] py-[var(--padding-wk-y-xl)] text-center']) }}>
            @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($empty ?? null))
                {{ $empty }}
            @else
                <p data-wk-prose-skip class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $emptyText }}</p>
            @endwirekitLast
        </div>
    @else
        <x-wirekit::grid role="list" :cols="$columns" :gap="$gap" {{ $attributes->except('class') }}>
        @foreach($tiles as $tile)
            {{-- The listitem role sits on the wrapper, never on the <a> — an explicit
                 role on a link replaces its implicit `link` role, so the tile would
                 vanish from the link list and from "step through all links" navigation. Both branches share this wrapper so the linked and
                 non-linked tiles are structurally identical grid items. --}}
            <div role="listitem" @if($tile['key'] !== '') data-key="{{ $tile['key'] }}" @endif>
                @wirekitLast($tile['href'] !== null)
                    <a data-wk-prose-skip href="{{ $tile['href'] }}" title="{{ $tile['label'] }}" class="{{ $tile['class'] }}">
                        <span class="{{ $tileInner }}">
                            <span class="flex items-center gap-[var(--gap-wk-xs)] min-w-0">
                                <span class="shrink-0" style="color: {{ $tile['color'] }}">{!! $tile['icon'] !!}</span>
                                <span class="truncate text-[length:var(--text-wk-sm)] font-[family-name:var(--font-wk-sans)] text-[color:var(--color-wk-text)]" title="{{ $tile['label'] }}">{{ $tile['label'] }}</span>
                            </span>
                            @if($tile['meta'] !== null)
                                {{-- Its own title when it clamps. The tile carries `title=label`,
                                     so hovering a truncated meta caption would surface the
                                     label instead — a tooltip that answers a question the reader did
                                     not ask, and reads as a bug rather than as a missing
                                     feature. Only when it can actually clip: an unclamped
                                     caption wraps and needs no tooltip at all. --}}
                                <span class="{{ $metaClamp }} text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]" @if(! $wrapMeta) title="{{ $tile['meta'] }}" @endif>{{ $tile['meta'] }}</span>
                            @endif
                            @wirekitLast($showStatus)
                                <span class="truncate text-[length:var(--text-wk-xs)] font-[family-name:var(--font-wk-sans)]" style="color: {{ $tile['color'] }}"><span class="sr-only">{{ __('wirekit::Status:') }}</span>{{ $tile['statusWord'] }}</span>
                            @else
                                <span class="sr-only">{{ $tile['statusText'] }}</span>
                            @endwirekitLast
                        </span>
                    </a>
                @else
                    <div title="{{ $tile['label'] }}" class="{{ $tile['class'] }}">
                        <span class="{{ $tileInner }}">
                            <span class="flex items-center gap-[var(--gap-wk-xs)] min-w-0">
                                <span class="shrink-0" style="color: {{ $tile['color'] }}">{!! $tile['icon'] !!}</span>
                                <span class="truncate text-[length:var(--text-wk-sm)] font-[family-name:var(--font-wk-sans)] text-[color:var(--color-wk-text)]" title="{{ $tile['label'] }}">{{ $tile['label'] }}</span>
                            </span>
                            @if($tile['meta'] !== null)
                                {{-- Its own title when it clamps. The tile carries `title=label`,
                                     so hovering a truncated meta caption would surface the
                                     label instead — a tooltip that answers a question the reader did
                                     not ask, and reads as a bug rather than as a missing
                                     feature. Only when it can actually clip: an unclamped
                                     caption wraps and needs no tooltip at all. --}}
                                <span class="{{ $metaClamp }} text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]" @if(! $wrapMeta) title="{{ $tile['meta'] }}" @endif>{{ $tile['meta'] }}</span>
                            @endif
                            @wirekitLast($showStatus)
                                <span class="truncate text-[length:var(--text-wk-xs)] font-[family-name:var(--font-wk-sans)]" style="color: {{ $tile['color'] }}"><span class="sr-only">{{ __('wirekit::Status:') }}</span>{{ $tile['statusWord'] }}</span>
                            @else
                                <span class="sr-only">{{ $tile['statusText'] }}</span>
                            @endwirekitLast
                        </span>
                    </div>
                @endwirekitLast
            </div>
        @endforeach
        </x-wirekit::grid>
    @endwirekitLast
</div>
