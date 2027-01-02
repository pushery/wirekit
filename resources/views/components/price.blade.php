{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'amount' => null,
    'currency' => config('wirekit.currency', 'USD'),
    'locale' => null,
    'base' => null,
    // A visible name for the `base` amount, written in front of it: "UVP" or "RRP" for a
    // recommended retail price. With a name the amount is a reference price and is not struck
    // through: a strike-through reads as a reduction of the seller's own price, which a
    // recommended price is not. A screen reader hears the name in place of the hidden
    // "Previous price".
    'baseLabel' => null,
    'unitPrice' => null,
    'unitMeasure' => null,
    'delta' => null,
    'deltaFormat' => 'percent',
    'size' => config('wirekit.components.price.size', 'md'),
    'minorUnits' => false,
    // Divides `amount`, `base` and `unitPrice` by the minor unit ISO 4217 gives the currency, as a
    // payment provider hands an amount over: 1500 is ¥1,500, 2999 is $29.99, 1500 is BHD 1.500. The
    // price then shows as many decimals as the standard gives the currency. Not beside `minorUnits`,
    // which divides by 100 for every currency.
    'currencyMinorUnits' => false,
    // The amount is the lowest of several, the price of the cheapest variant of a product: a word
    // before it, "from" in the application's language, says so on screen and to a screen reader.
    'from' => false,
    // The amount is a reference price standing on its own, a recommended retail price on a line under
    // the price: muted and in the body weight, as a named `base` amount is drawn in front of a price.
    // The name, "UVP" or "RRP", is the caller's text beside it.
    'reference' => false,
    // At most this many decimals, for a price that has more than its currency: a price per piece
    // such as 0.045 €. Never fewer than the currency's own, and trailing zeros drop back to them.
    'maxPrecision' => null,
    // Shrinks the price from its size down to a floor so it fits its line: the struck price, the word
    // "from" and the amount shrink together, the change, the suffix and the unit price keep their
    // size. true for the `--text-wk-fit-floor` token, a length such as `8px` for a floor of its own,
    // null or false for none.
    'fit' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\LocalizedNumber;
    use Pushery\WireKit\Support\StrictnessGate;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('price', $attributes->getAttributes());

    // An unknown `deltaFormat` is reported (Support\StrictnessGate) and renders as `absolute`, as a
    // bound `null` or empty string always has: only `percent` reads as a percentage.
    $deltaFormat = \Pushery\WireKit\WireKit::validateProp('price', 'deltaFormat', \Pushery\WireKit\Support\NumericProp::text($deltaFormat ?: 'absolute'), ['absolute', 'percent']);

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    $minorUnits = BooleanProp::from($minorUnits, false, 'price', 'minorUnits');
    $currencyMinorUnits = BooleanProp::from($currencyMinorUnits, false, 'price', 'currencyMinorUnits');
    $from = BooleanProp::from($from, false, 'price', 'from');
    $reference = BooleanProp::from($reference, false, 'price', 'reference');
    // A price stands out in the heading weight and the text color; a reference price stands back in
    // the body weight and the muted color, the classes a named `base` amount carries.
    $amountWeight = $reference ? 'font-[number:var(--font-wk-body-weight)]' : 'font-[number:var(--font-wk-heading-weight)]';
    $amountColor = $reference ? 'text-[color:var(--color-wk-text-muted)]' : 'text-[color:var(--color-wk-text)]';
    $fitFloor = \Pushery\WireKit\Support\FitText::prop($fit, 'price');
    // A name only when it holds text: a blank one falls back to the hidden "Previous price". Markup
    // such as an `<abbr>` is shown as markup and read as its text where the line is measured.
    $baseLabelText = \Pushery\WireKit\Support\SlotContent::textOf($baseLabel);
    $hasBaseLabel = $baseLabelText !== '';

    // An empty locale is none, and the application's counts: ICU's root locale writes "€ 1234.50".
    $locale = is_string($locale) && trim($locale) !== '' ? trim($locale) : app()->getLocale();

    // A currency is a code of three letters (ISO 4217). An empty one is none, and the
    // application's counts, as for no currency at all: ICU writes "XXX", the code for no currency,
    // for an empty one. Any other value is reported. A text then stands where the currency's
    // symbol would (Support\LocalizedNumber), and a value that is no text reads as none.
    $currencyDefault = config('wirekit.currency');
    $currencyDefault = is_string($currencyDefault) && trim($currencyDefault) !== '' ? trim($currencyDefault) : 'USD';
    $currency = is_string($currency) || is_int($currency) || $currency instanceof \Stringable ? trim((string) $currency) : $currency;

    if ($currency === null || $currency === '' || is_bool($currency)) {
        $currency = $currencyDefault;
    } elseif (! is_string($currency)) {
        $currency = StrictnessGate::reject('price', 'currency', get_debug_type($currency), 'a currency code of three letters such as "EUR"', $currencyDefault);
    } elseif (preg_match('/^[A-Za-z]{3}$/', $currency) !== 1) {
        $currency = StrictnessGate::reject('price', 'currency', $currency, 'a currency code of three letters such as "EUR"', $currency);
    }

    // The digits of the currency's minor unit as ISO 4217 gives them (Support\CurrencyMinorUnits),
    // for an amount read in that unit. Beside `minorUnits` the two ways of reading an amount would
    // divide twice: that is reported, and the standard's way counts. A currency the standard gives
    // no minor unit, a precious metal or `XXX`, and a code it does not list have nothing to divide
    // by: that is reported too, and the price is left out further down.
    $isoDigits = null;

    if ($currencyMinorUnits) {
        if ($minorUnits) {
            StrictnessGate::reject('price', 'minorUnits', 'beside currencyMinorUnits', 'one of minor-units and currency-minor-units, not both', '');
            $minorUnits = false;
        }

        $isoDigits = \Pushery\WireKit\Support\CurrencyMinorUnits::digits((string) $currency);

        if ($isoDigits === null) {
            StrictnessGate::reject('price', 'currencyMinorUnits', (string) $currency, 'a currency whose minor unit ISO 4217 names, such as "EUR" or "JPY"', '');
        }
    }

    // An amount written in another language than the page's carries it in `lang` (WCAG 3.1.2), as a
    // calendar's dates do: read by the page's rules, "1.234,50 €" on an English page is another
    // number. Without `intl` every amount is written the English way (Support\LocalizedNumber), so
    // English is then the language it carries. Two spellings of one language are one, and the
    // words around an amount, "from" and "Previous price", are the page's and stay outside it.
    $languageOf = static fn (string $tag): string => strtolower(explode('-', str_replace('_', '-', $tag), 2)[0]);
    $writtenIn = extension_loaded('intl') ? \Pushery\WireKit\Support\IcuLocale::tag($locale) : 'en';
    $amountLang = new \Illuminate\Support\HtmlString($languageOf($writtenIn) !== $languageOf(app()->getLocale()) ? ' lang="'.e($writtenIn).'"' : '');

    // A figure is a number as PHP reads one: an int, a finite float, or a numeric string such as
    // the "19.99" a decimal cast stores. Anything else cannot be the price. Read as a number,
    // "19,99" would show 19.00 and a word 0.00, and with minor units the division would throw. A
    // float that is no number, NAN or INF as `fdiv()` returns them and a `double precision` column
    // can hold them, and a numeric string that reads as one ("1e999"), would be written as
    // "NaN €" or "∞ €". A wrong price is worse than none, so such a value is reported while you
    // develop and, in production, the part it stands for is left out: the whole price for
    // `amount`, only itself for the rest.
    $figure = static function (mixed $value, string $prop): int|float|string|false|null {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value)
            || (is_float($value) && is_finite($value))
            || (is_string($value) && is_numeric(trim($value)) && is_finite((float) trim($value)))) {
            return is_string($value) ? trim($value) : $value;
        }

        // The value as its text for the report, NAN and INF by name: PHP 8.5 warns about the cast.
        StrictnessGate::reject('price', $prop, is_scalar($value) ? \Pushery\WireKit\Support\NumericProp::text($value) : get_debug_type($value), 'a number such as 19.99', '');

        return false;
    };

    // An amount that is refused leaves the whole price out. So does no amount at all, null or an
    // empty string: a price on request has no number, and 0.00 would say it costs nothing. That one
    // is not reported, because a missing price is a state a catalog has. A 0 stays a 0.
    $amount = $figure($amount, 'amount');
    $amount = $amount === false ? null : $amount;
    $base = $figure($base, 'base');
    $base = $base === false ? null : $base;
    $unitPrice = $figure($unitPrice, 'unitPrice');
    $unitPrice = $unitPrice === false ? null : $unitPrice;
    $delta = $figure($delta, 'delta');
    $delta = $delta === false ? null : $delta;

    // A currency without a minor unit to divide by leaves the whole price out: a wrong price is
    // worse than none.
    $amount = $currencyMinorUnits && $isoDigits === null ? null : $amount;

    // An amount in a minor unit becomes one in the currency's major unit: divided by 100 with
    // `minorUnits`, by ten to the currency's own digits with `currencyMinorUnits`.
    $divisor = $isoDigits !== null ? 10 ** $isoDigits : ($minorUnits ? 100 : null);
    $displayAmount = $divisor !== null && $amount !== null ? $amount / $divisor : $amount;
    $displayBase = ($base !== null && $divisor !== null) ? $base / $divisor : $base;
    $displayUnitPrice = ($unitPrice !== null && $divisor !== null) ? $unitPrice / $divisor : $unitPrice;

    // Locale-aware currency display, through the helper that also knows what to write without
    // the intl extension: WireKit does not require it, and a formatter built here directly
    // would not exist in an application that lacks it, so the whole page would fail to render.
    // A whole number of decimals from 0 to 20, as an attribute writes it ("4") or as a bound int.
    // Anything else is refused like any prop value, and the price keeps its currency's digits.
    if ($maxPrecision !== null && $maxPrecision !== '') {
        // NAN is refused before the filter, which writes its value as text and so raises the
        // warning PHP 8.5 gives for NAN as text.
        $precision = is_float($maxPrecision) && is_nan($maxPrecision)
            ? false
            : filter_var($maxPrecision, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 20]]);

        if ($precision === false) {
            StrictnessGate::reject('price', 'maxPrecision', is_scalar($maxPrecision) ? \Pushery\WireKit\Support\NumericProp::text($maxPrecision) : get_debug_type($maxPrecision), 'a whole number of decimals from 0 to 20', '');
        }

        $maxPrecision = $precision === false ? null : $precision;
    } else {
        $maxPrecision = null;
    }

    $money = static fn ($value): string => LocalizedNumber::currency((float) $value, (string) $currency, $locale, maxPrecision: $maxPrecision, digits: $isoDigits);
    $formattedAmount = $money($displayAmount);
    $formattedBase = $displayBase !== null ? $money($displayBase) : null;

    // Unit price (Grundpreis), required beside the selling price for goods offered by
    // weight, volume, length or area: EU Price Indication Directive 98/6/EC, and in
    // Germany the PAngV (Preisangabenverordnung). The reference unit is 1 kg, 1 l, 1 m,
    // 1 m² or 1 m³, or a unit a member state customarily uses for a product; in Germany,
    // loose goods sold by weight or volume may use 100 g or 100 ml where that is the
    // custom. Format: "(€8.99 / L)" beside the main price, in the same currency and the
    // same field of vision. The component does not validate the reference unit: which
    // one applies depends on the jurisdiction and the product.
    $formattedUnitPrice = ($displayUnitPrice !== null && $unitMeasure) ? $money($displayUnitPrice) : null;

    // Delta formatting
    $formattedDelta = null;
    $deltaIntent = 'neutral';
    if ($delta !== null) {
        $deltaIntent = $delta < 0 ? 'success' : ($delta > 0 ? 'danger' : 'neutral');
        $sign = $delta > 0 ? '+' : '';
        // The number in the locale's own writing, beside an amount that already is: `-12,5 %`
        // in German rather than `-12.5%`. The plus stays this component's, a minus comes with
        // the number.
        $formattedDelta = $sign.($deltaFormat === 'percent'
            ? LocalizedNumber::percent((float) $delta, 2, $locale)
            : LocalizedNumber::format((float) $delta, maxPrecision: 2, locale: $locale));
    }

    // The meaning is carried by content, not by an `aria-label` on the wrapper below. The
    // wrapper is a roleless <span>, and ARIA prohibits `aria-label` on `generic`, so such a
    // name is not required to reach assistive tech at all; a unit price hidden behind it
    // would be a legally required figure (Price Indication Directive 98/6/EC, PAngV) that
    // nothing guarantees is spoken.
    //
    // The struck compare-at price gets a visually-hidden prefix, because <del> maps to
    // `role="deletion"` and screen readers
    // do not announce it by default; the unit price is simply read out, being visible
    // text; and the delta keeps its own sign, which is exactly what tells a sighted
    // reader the direction too.

    // Size classes for the primary amount
    $sizeClasses = match (WireKit::validateProp('price', 'size', $size, ['xs', 'sm', 'md', 'lg', 'xl'])) {
        'xs' => 'text-[length:var(--text-wk-xs)]',
        'sm' => 'text-[length:var(--text-wk-sm)]',
        'md' => 'text-[length:var(--text-wk-md)]',
        'lg' => 'text-[length:var(--text-wk-lg)]',
        'xl' => 'text-[length:var(--text-wk-xl)]',
    };

    // Base classes. `flex-wrap`: a price wider than its column breaks its line between its parts
    // instead of running past the column; the word "from" and its amount stand in one group below,
    // so the break never parts them.
    $baseClasses = WireKit::resolveClasses('price', 'base', implode(' ', [
        'inline-flex flex-wrap items-baseline gap-x-1.5',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);

    // With `fit`, the struck price, the word "from" and the amount are one fitted text on one line, so
    // they keep one size as they shrink. The box carries the size and the amount's weight, so the
    // copies that measure the text are as wide as its widest part; the struck price and the word keep
    // the body weight they show without `fit`, and inherit the fitted size.
    $fitted = null;

    if ($fitFloor !== false) {
        $fitParts = [];

        if ($formattedBase !== null) {
            // A named amount is a reference price and is not struck; see the markup below.
            $fitParts[] = $hasBaseLabel
                ? '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text-muted)]')).'">'.e($baseLabel).' <bdi'.$amountLang.'>'.e($formattedBase).'</bdi></span>'
                : '<del class="'.e(\Pushery\WireKit\Support\CompactClasses::map('font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text-muted)]')).'" style="text-decoration: line-through; text-decoration-color: var(--color-wk-text-muted); text-decoration-thickness: from-font;">'
                    .'<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('sr-only')).'">'.e(__('wirekit::Previous price')).'</span><bdi'.$amountLang.'>'.e($formattedBase).'</bdi></del>';
        }

        if ($from) {
            $fitParts[] = '<span class="'.e(\Pushery\WireKit\Support\CompactClasses::map('font-[number:var(--font-wk-body-weight)] text-[color:var(--color-wk-text-muted)]')).'">'.e(__('wirekit::from')).'</span>';
        }

        $fitParts[] = '<bdi'.$amountLang.' class="'.e(\Pushery\WireKit\Support\CompactClasses::map($amountColor)).'">'.e($formattedAmount).'</bdi>';

        // What a reader sees, which the copies measure: the screen reader's "Previous price" is not
        // part of the line.
        $fitPlain = implode(' ', array_filter(
            [$hasBaseLabel && $formattedBase !== null ? $baseLabelText : null, $formattedBase, $from ? __('wirekit::from') : null, $formattedAmount],
            static fn (?string $part): bool => $part !== null && $part !== '',
        ));

        $fitted = \Pushery\WireKit\Support\FitText::box(
            new \Illuminate\Support\HtmlString(implode(' ', $fitParts)),
            new \Illuminate\View\ComponentAttributeBag(array_filter([
                'class' => \Pushery\WireKit\Support\CompactClasses::list($sizeClasses.' '.$amountWeight),
                'style' => $fitFloor !== '' ? '--wk-fit-floor: '.$fitFloor.';' : null,
            ])),
            false,
            $fitPlain,
        );
    }

    // Delta intent classes
    $deltaClasses = match ($deltaIntent) {
        'success' => implode(' ', [
            'text-[color:var(--color-wk-success-text)]',
            'font-[number:var(--font-wk-heading-weight)]',
        ]),
        'danger' => implode(' ', [
            'text-[color:var(--color-wk-danger-text)]',
            'font-[number:var(--font-wk-heading-weight)]',
        ]),
        default => implode(' ', [
            'text-[color:var(--color-wk-text-muted)]',
            'font-[number:var(--font-wk-heading-weight)]',
        ]),
    };
@endphp

@if($amount !== null)
<span data-wk-sr-host {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$baseClasses])) }}>
    @if($fitted !== null)
        {{ $fitted }}
    @else
    {{-- Strike-through compare-at price (UVP / RRP / MSRP).
         Uses inline `text-decoration` to bypass Tailwind v4 class-ordering
         where `no-underline` could shadow `line-through` on the same element,
         and to pin the decoration color to text-muted (border-token is too
         faint at 91% lightness to read as a strike). --}}
    @if($formattedBase !== null)
        {{-- The compare-at matches the main price size (same $sizeClasses); the
             de-emphasis comes from the muted color + the strike, not a smaller
             font. A one-step-smaller old price would read as odd next to the
             current one — equal size keeps the pair balanced while the strike
             still says which is the old number. --}}
        {{-- A named amount, "UVP" for a recommended price, is a reference price: muted and not
             struck through, outside <del>. A strike-through is the form of a reduction of the
             seller's own price, and a comparison with a recommended price must not read as one
             (Commission notice 2021/C 526/02, section 3). The name is what a screen reader hears
             before the amount, so nothing is announced twice. The name and the amount are one
             group, so a narrow column never breaks them apart. Each branch opens and closes its
             own elements, so Livewire's block markers stay around whole elements. --}}
        @if($hasBaseLabel)
            <span class="inline-flex items-baseline gap-x-1.5 text-[color:var(--color-wk-text-muted)] {{ $sizeClasses }}"><span>{{ $baseLabel }}</span> <bdi{{ $amountLang }} data-wk-prose-skip>{{ $formattedBase }}</bdi></span>
        @else
            <del
                class="text-[color:var(--color-wk-text-muted)] {{ $sizeClasses }}"
                style="text-decoration: line-through; text-decoration-color: var(--color-wk-text-muted); text-decoration-thickness: from-font;"
            >
                {{-- The strike is the only thing that says "old price", and it says it to the
                     eye alone: <del> exposes `role="deletion"`, which screen readers do not
                     announce by default. This prefix is what makes the pair readable as a
                     pair rather than as two unrelated amounts. --}}
                <span class="sr-only">{{ __('wirekit::Previous price') }}</span>
                <bdi{{ $amountLang }} data-wk-prose-skip>{{ $formattedBase }}</bdi>
            </del>
        @endif
    @endif

    {{-- Primary price, behind the word "from" when it is the lowest of several. The word and the
         amount stand in one group that does not wrap, so where the line breaks it breaks before
         the word, and a price without it renders the amount alone. Each branch opens and closes
         its own elements, so Livewire's block markers stay around whole elements. The word is
         text a screen reader reads with the amount: "from €19.99", after a struck price
         "Previous price €24.99, from €19.99". --}}
    @if($from)
        <span class="inline-flex items-baseline gap-x-1.5"><span class="{{ $sizeClasses }} text-[color:var(--color-wk-text-muted)]">{{ __('wirekit::from') }}</span> <bdi{{ $amountLang }} data-wk-prose-skip class="{{ $sizeClasses }} {{ $amountWeight }} {{ $amountColor }}">{{ $formattedAmount }}</bdi></span>
    @else
    <bdi{{ $amountLang }} data-wk-prose-skip class="{{ $sizeClasses }} {{ $amountWeight }} {{ $amountColor }}">
        {{ $formattedAmount }}
    </bdi>
    @endif
    @endif

    {{-- Delta badge --}}
    @if($formattedDelta !== null)
        {{-- <bdi> like the two amounts above, and for a sharper reason: the delta carries a
             leading sign. A `+` or `-` next to a number takes its direction from the
             surrounding paragraph, so in a line that reads from the right the sign jumps to the other
             end and "+12%" reads as "12%+" — or worse, as a minus in the reader's eye. --}}
        <span class="{{ $deltaClasses }} text-[length:var(--text-wk-xs)]">
            <bdi{{ $amountLang }} data-wk-prose-skip>{{ $formattedDelta }}</bdi>
        </span>
    @endif

    {{-- Suffix slot (e.g. "per month") --}}
    @if(\Pushery\WireKit\Support\SlotContent::given($suffix ?? null))
        <span class="text-[color:var(--color-wk-text-muted)] text-[length:var(--text-wk-sm)]">
            {{ $suffix }}
        </span>
    @endif

    {{-- Unit price (Grundpreis) — formatted as "(€8.99 / L)" alongside the
         main price. It is read out like any other visible text, not hidden
         behind the wrapper's aria-label: that label sits on a roleless <span>,
         where ARIA prohibits it, so the figure the Price Indication Directive
         requires would hang on a name nothing guarantees is spoken.

         The reference and its slash do not wrap, so "1 kg" never breaks between the 1 and the
         kg; a box narrower than the whole unit price breaks it before the slash. --}}
    @wirekitLast($formattedUnitPrice !== null)
        <span class="text-[color:var(--color-wk-text-muted)] text-[length:var(--text-wk-sm)]">
            (<bdi{{ $amountLang }} data-wk-prose-skip>{{ $formattedUnitPrice }}</bdi> <span class="whitespace-nowrap">/ {{ $unitMeasure }}</span>)
        </span>
    @endwirekitLast
</span>
@endif
