{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'name' => '',
    // Raw amount — formatted by the price component, so a plan never
    // hard-codes a currency string.
    'price' => null,
    // Interval-keyed amounts for a table that offers a billing toggle, e.g.
    // :prices="['monthly' => 4900, 'annual' => 49000]". Every amount is rendered
    // and formatted SERVER-SIDE; the surrounding pricing-table's toggle only
    // switches which one is visible, so the currency/locale/minor-unit logic is
    // never reimplemented in JavaScript. `price` still works on its own.
    'prices' => null,
    'currency' => null,
    // "mo", "year", "seat/mo" — rendered next to the amount.
    'period' => null,
    // Per-interval period labels, e.g. :periods="['monthly' => 'mo', 'annual' => 'yr'].
    // Falls back to `period` for any interval not listed.
    'periods' => null,
    // Copy under the plan name.
    'description' => null,
    // The recommended plan. Highlighted with a badge and a ring — never a tint
    // alone (WCAG 1.4.1).
    'featured' => false,
    // Text for the featured badge.
    'featuredLabel' => __('wirekit::Most popular'),
    // Shown instead of an amount ("Let's talk") for a contact-us tier.
    'priceLabel' => null,
    // Forwarded to the inner price component so a tier can render minor-unit
    // amounts (e.g. 4900 -> EUR 49.00), locale-format them, and size the amount.
    'minorUnits' => false,
    'locale' => null,
    'priceSize' => 'lg',
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('pricing-tier', $attributes->getAttributes());

    // An unknown `priceSize` is reported (Support\StrictnessGate) and renders as `lg`; a bound
    // `null` or empty string is `lg` without a word.
    $priceSize = \Pushery\WireKit\WireKit::validateProp('pricing-tier', 'priceSize', \Pushery\WireKit\Support\NumericProp::text($priceSize ?: 'lg'), ['lg', 'xs', 'sm', 'md', 'xl']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $featured = BooleanProp::from($featured, false, 'pricing-tier', 'featured');
    $minorUnits = BooleanProp::from($minorUnits, false, 'pricing-tier', 'minorUnits');

    // The amounts and the periods per billing interval may arrive as Collections; the template
    // below tests both for an array.
    $prices = \Pushery\WireKit\Support\ListProp::from($prices, 'pricing-tier', 'prices');
    $periods = \Pushery\WireKit\Support\ListProp::from($periods, 'pricing-tier', 'periods');

    $isFeatured = filter_var($featured, FILTER_VALIDATE_BOOLEAN);

    // The contact-us placeholder ("Let's talk") must not out-shout a real price.
    // It used a fixed --text-wk-2xl (1.5rem) while an actual amount rendered at
    // priceSize (lg = 1rem), so the tier without a number looked the loudest —
    // backwards. Match the placeholder to priceSize instead.
    $priceLabelTextClass = match ($priceSize) {
        'xs' => 'text-[length:var(--text-wk-xs)]',
        'sm' => 'text-[length:var(--text-wk-sm)]',
        'md' => 'text-[length:var(--text-wk-md)]',
        'xl' => 'text-[length:var(--text-wk-xl)]',
        default => 'text-[length:var(--text-wk-lg)]',
    };

    // The featured plan is lifted with a ring, not scaled up: scaling a card
    // reflows the row and makes the other plans look broken on a phone.
    $featuredClasses = $isFeatured
        ? 'ring-2 ring-[color:var(--color-wk-accent-text)]'
        : '';

    $classes = WireKit::resolveClasses('pricing-tier', 'base', implode(' ', array_filter([
        'flex h-full flex-col',
        'rounded-[var(--radius-wk-lg)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'p-[var(--padding-wk-x-lg)]',
        'font-[family-name:var(--font-wk-sans)]',
        $featuredClasses,
    ])), $scope);
@endphp

<li data-wk-prose-skip
    data-wk-pricing-tier
    @if($isFeatured) data-featured="true" @endif
    {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    <div class="flex items-center gap-[var(--gap-wk-sm)]">
        <span data-wk-pricing-name class="text-[length:var(--text-wk-lg)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">{{ $name }}</span>

        @wirekitLast($isFeatured)
            {{-- The badge is the accessible half of "featured": the ring alone
                 would be invisible to a screen reader and to anyone who cannot
                 tell the accent color apart. --}}
            <x-wirekit::badge intent="primary" size="sm" data-wk-pricing-featured>{{ $featuredLabel }}</x-wirekit::badge>
        @endwirekitLast
    </div>

    @if($description)
        {{-- A div: a description slot may hold paragraphs or a list, which a parser moves out of a p. --}}
        <div data-wk-prose-skip data-wk-pricing-description class="mt-[var(--space-wk-xs)] text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">{{ $description }}</div>
    @endif

    <div data-wk-pricing-price class="mt-[var(--space-wk-md)] flex items-baseline gap-[var(--space-wk-xs)]">
        @wirekitLast($priceLabel !== null)
            {{-- A contact-us tier has no number, and inventing one would be a lie. --}}
            <span class="{{ $priceLabelTextClass }} font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">{{ $priceLabel }}</span>
        @elseif(is_array($prices) && $prices !== [])
            {{-- One rendered, server-formatted amount per billing interval. The
                 surrounding pricing-table owns `interval` in its Alpine scope and
                 this reads it through the DOM, so switching costs no round trip and
                 no client-side money formatting.

                 Only the first is visible before Alpine boots (the rest carry
                 `x-cloak`, which the kit's stylesheet hides until Alpine removes it),
                 so the page never flashes every price at once, under a `style-src`
                 policy that drops inline styles as well.

                 The amounts read `$data.interval` rather than a bare `interval`. A
                 table without `intervals` holds no interval, and a bare name that
                 finds none throws inside any Alpine scope around the table, a
                 Livewire component's included, and the throw hides every amount.
                 Without an interval the first amount stands, as it does before
                 Alpine boots. --}}
            @foreach($prices as $intervalKey => $intervalAmount)
                <span
                    @if($loop->first)
                        x-show="! $data.interval || $data.interval === {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $intervalKey) }}"
                    @else
                        x-show="$data.interval === {{ \Pushery\WireKit\Support\AlpinePayload::from((string) $intervalKey) }}"
                        x-cloak
                    @endif
                    class="flex items-baseline gap-[var(--space-wk-xs)]"
                    data-wk-pricing-interval="{{ $intervalKey }}"
                >
                    @wirekitLast($intervalAmount !== null && $intervalAmount !== '')
                        <x-wirekit::price :amount="$intervalAmount" :currency="$currency" :minor-units="$minorUnits" :locale="$locale" :size="$priceSize" />
                        @php($intervalPeriod = is_array($periods) ? ($periods[$intervalKey] ?? $period) : $period)
                        @wirekitLast($intervalPeriod)
                            <span class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">/{{ $intervalPeriod }}</span>
                        @endwirekitLast
                    @endwirekitLast
                </span>
            @endforeach
        @elseif($price !== null && $price !== '')
            {{-- Without an amount there is no price, and a period after nothing would read as one:
                 `price` draws nothing for a missing amount rather than a 0 nobody gave. --}}
            <x-wirekit::price :amount="$price" :currency="$currency" :minor-units="$minorUnits" :locale="$locale" :size="$priceSize" />
            @wirekitLast($period)
                <span class="text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)]">/{{ $period }}</span>
            @endwirekitLast
        @endwirekitLast
    </div>

    @if(\Pushery\WireKit\Support\SlotContent::given($features ?? null))
        <div data-wk-pricing-features class="mt-[var(--space-wk-md)] flex-1">
            {{ $features }}
        </div>
    @endif

    @wirekitLast(\Pushery\WireKit\Support\SlotContent::given($action ?? null))
        {{-- mt-auto pins every plan's CTA to the same baseline, however long the
             feature lists are — a row of buttons at different heights is the
             tell of a hand-built pricing grid. --}}
        <div data-wk-pricing-action class="mt-auto pt-[var(--space-wk-md)]">
            {{ $action }}
        </div>
    @endwirekitLast
</li>
