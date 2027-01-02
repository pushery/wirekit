{{-- optimistic-ui: candidate — the quantity field is the only asynchronous surface here, and
     `number-input` already carries `optimistic`/`optimisticArgs`. Deliberately not opted in yet:
     the optimistic contract has to be satisfied first, and a rollback that moves focus or
     announces twice is worse than no optimism at all. With `stepper="buttons"` nothing is shown
     ahead of the application either: the quantity there is the one it answered with. --}}
@props([
    // The product name. Also the thing the remove control has to say, which is why it is a prop
    // rather than a slot: ten controls that all announce "Remove" cannot be told apart by anyone
    // using voice control, and a slot cannot be read into an aria-label.
    'name' => null,
    // The name as a link to its product, in either layout. The controls of the line still say
    // the name in theirs.
    'href' => null,
    // The language of the name, where it is not the page's, such as a product sold under its name
    // in another language. It goes on the name alone, so a screen reader says it in that voice.
    'nameLang' => null,
    // Thumbnail. `imageAlt` defaults to empty on purpose — the name is already in the row as
    // text, so a repeated alt reads the product twice. Pass one only when the image carries
    // information the name does not.
    'image' => null,
    'imageAlt' => '',
    // The width of the picture, a CSS length such as `8.375rem` or `4rem`, in either layout and for
    // the `media` slot too. Unset, it is 4rem, and in the compact layout the height of a control.
    // In a cart list it takes at most two fifths of the list.
    'mediaSize' => null,
    // Unit price, and the struck-through previous price. Both go straight through to `price`,
    // which already draws the strike and an sr-only "Previous price" — this component does not
    // re-solve that, and must not.
    'price' => null,
    'compareAt' => null,
    'currency' => config('wirekit.currency', 'USD'),
    'minorUnits' => false,
    // At most this many decimals for the unit price and the previous one, handed to their `price`:
    // a piece can cost 0.045 €. The line total is an amount and keeps its currency's digits.
    'maxPrecision' => null,
    // The locale the row writes its numbers in: every amount, handed to each `price` with the
    // currency, and the quantity. Unset, they follow the application's locale, as a `price` of
    // its own would.
    'locale' => null,
    // What the line costs at this quantity. The application computes it. A cart that multiplies
    // here would own state, and cart state belongs to Livewire rather than to this library —
    // every second application has to take an assumption like that back out.
    'lineTotal' => null,
    // The quantity column. `min` defaults to 1 because a cart line with zero of something is a
    // removal rather than a quantity, and `max` is the stock ceiling when the caller knows it.
    'quantity' => 1,
    'min' => config('wirekit.components.cart-item.min', 1),
    'max' => null,
    'step' => 1,
    // The size of the stepper. `lg` rather than the `md` default, and that is a deliberate choice:
    // `--size-wk-md` is 2.5rem = 40px, which clears WCAG 2.2 SC 2.5.8 (24px, level AA) with room
    // but misses the 44px of SC 2.5.5 (level AAA) and of platform touch guidance. `--size-wk-lg`
    // is 3rem = 48px and clears both. Raising the token instead would move every component that
    // reads it for one ecommerce case, so the preset carries it and a caller can still override.
    'size' => config('wirekit.components.cart-item.size', 'lg'),
    // A unit suffix for the stepper — "kg", "pair", "m". `number-input` already has `suffix`.
    'unit' => null,
    // The name a form sends the quantity under, for a cart that works without script:
    // `lines[42][quantity]`. Without one the field carries no name, because a field named after its
    // id would be sent under a name the page never chose and no application could match to a line.
    'quantityName' => null,
    // Whether the built-in remove control renders. The `remove` slot overrides it entirely.
    'removable' => true,
    // The glyph of the built-in remove control, an icon alias of the preset: `close` draws a
    // cross, `trash` a bin. A − that takes the line out (`removesAtZero`) draws it too, so a line
    // says "remove" with one picture.
    'removeIcon' => 'close',
    // A line that is only shown, never operated: the customer-facing screen of a till, a
    // receipt, an order confirmation. The quantity reads as text with its unit instead of a
    // stepper, which on a screen nobody touches would look operable and do nothing, and the
    // built-in remove control goes. A `remove` slot still renders: writing one is the caller's
    // decision.
    'readonly' => false,
    // A read-only line without its quantity, visibly and for a screen reader: an article whose
    // quantity another device shows, such as the weight a scale displays, where a "1" would read
    // as one piece or one kilogram. An editable line ignores it: its field is its quantity.
    'hideQuantity' => false,
    // The unit price a measured article has to show beside its price, the Grundpreis of the
    // German PAngV: "10,00 € / 1 pair". Handed to `price`, which formats it and puts it where
    // price-marking law wants it; `unitMeasure` is the reference, "kg" or "1 pair".
    'unitPrice' => null,
    'unitMeasure' => null,
    // `compact` sets the line in two rows for a narrow column, a till's for one: the name beside
    // the line total, and under them the variant and the unit price on the left, the quantity and
    // the line's actions on the right. `default` is the row a shop's cart shows.
    'layout' => 'default',
    // Whether `compact` cuts the name after its second line and the line under it after its first,
    // with the rest in a tooltip. `false` lets both wrap: an overview the reader confirms an order
    // on states the name and the variant in full. The `default` layout wraps either way.
    'truncate' => config('wirekit.components.cart-item.truncate', true),
    // `buttons` shows − and + with the quantity between them, and each press dispatches an event
    // for the application to act on: `wirekit:cart-decrement` or `wirekit:cart-increment`, with
    // the line's key. Every press counts, and the quantity shown is the one the application
    // answers with. `field` is the number field a `wire:model` binds.
    'stepper' => 'field',
    // The surface of the − and + of `stepper="buttons"`, as on a button: `outline`, `soft`,
    // `filled` or `ghost`. Without it the configured surface, `outline` unless the project names
    // another, so a project whose buttons all carry a fill sets it once.
    'stepperSurface' => config('wirekit.components.cart-item.stepper-surface', 'outline'),
    // Whether the application takes the line out when its quantity reaches zero. With
    // `stepper="buttons"` and `:min="0"`, the − whose press brings the line to zero then draws the
    // remove glyph and is named "Remove", because that is what the press does. It still dispatches
    // `wirekit:cart-decrement`: the application decides what the press means.
    'removesAtZero' => false,
    // Whether − at the smallest quantity takes the line out. One less of the last piece is a
    // removal, so − stays in use there, draws the remove glyph, is named "Remove …" and takes the
    // line out as the remove control does, after the same question (`confirmRemove`). Off, − is
    // disabled at the minimum. A line that cannot be removed, is only shown or brings its own
    // `remove` slot keeps − disabled there, and the press stepper of a line that leaves at zero
    // (`removesAtZero`) keeps to that rule.
    'removeAtMin' => config('wirekit.components.cart-item.remove-at-min', true),
    // Whether taking the line out asks first. The remove control and − at the smallest quantity
    // open the line's question, "Remove …?", and only its yes dispatches `wirekit:cart-remove`.
    // Off, both dispatch it at once: a till that answers every press at once has no time for a
    // question.
    'confirmRemove' => config('wirekit.components.cart-item.confirm-remove', true),
    // The size of the line total, on the scale of `price`: `xs` to `xl`. A screen read across a
    // counter looks for what a line costs first, and at the default size the total stands no
    // larger than the name. Without it the total takes the size `price` is configured with.
    'totalSize' => null,
    // Shrinks the line total down to a floor so it fits its line, as `fit` on `price`: true for the
    // `--text-wk-fit-floor` token, a length for a floor of its own, null or false for none. In the
    // compact line the name keeps eight characters before the total shrinks, and gives up more only
    // once the total stands at its floor.
    'fitTotal' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Fully qualified: this view's
    // imports live in the block below, which does not reach this call.
    \Pushery\WireKit\WireKit::warnUnknownProps('cart-item', $attributes->getAttributes());

    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\Support\LocalizedNumber;
    use Pushery\WireKit\WireKit;

    $size = WireKit::validateProp('cart-item', 'size', $size, ['sm', 'md', 'lg']);
    $removable = BooleanProp::from($removable, true, 'cart-item', 'removable');
    $removeAtMin = BooleanProp::from($removeAtMin, true, 'cart-item', 'removeAtMin');
    $confirmRemove = BooleanProp::from($confirmRemove, true, 'cart-item', 'confirmRemove');
    $minorUnits = BooleanProp::from($minorUnits, false, 'cart-item', 'minorUnits');
    // An empty string is no amount, as null is: the value of a field nobody has filled. Left as it
    // is, it would reach `price` and its row would stand empty.
    $price = $price === '' ? null : $price;
    $compareAt = $compareAt === '' ? null : $compareAt;
    $lineTotal = $lineTotal === '' ? null : $lineTotal;
    $readonly = BooleanProp::from($readonly, false, 'cart-item', 'readonly');
    $truncate = BooleanProp::from($truncate, true, 'cart-item', 'truncate');
    $removesAtZero = BooleanProp::from($removesAtZero, false, 'cart-item', 'removesAtZero');
    // A line whose quantity can be changed ignores it: its field is its quantity.
    $hideQuantity = BooleanProp::from($hideQuantity, false, 'cart-item', 'hideQuantity') && $readonly;
    $layoutValue = WireKit::validateProp('cart-item', 'layout', $layout, ['default', 'compact']);
    $stepperValue = WireKit::validateProp('cart-item', 'stepper', $stepper, ['field', 'buttons']);
    // `link` is no surface for these: it has no height, and the − and + are targets for a finger.
    // `outlined`, the spelling `card` takes, draws `outline`, as it does on a button.
    $stepperSurfaceAliases = ['outlined' => 'outline'];
    $stepperSurface = \Pushery\WireKit\Support\NumericProp::key($stepperSurface);
    $stepperSurface = is_string($stepperSurface) ? ($stepperSurfaceAliases[$stepperSurface] ?? $stepperSurface) : $stepperSurface;
    $stepperSurfaceValue = WireKit::validateProp('cart-item', 'stepperSurface', $stepperSurface, ['outline', 'soft', 'filled', 'ghost']);
    $totalSizeValue = $totalSize === null
        ? config('wirekit.components.price.size', 'md')
        : WireKit::validateProp('cart-item', 'totalSize', $totalSize, ['xs', 'sm', 'md', 'lg', 'xl']);

    // A readonly line has no quantity field, so a caller's `wire:model` has nothing to bind.
    if ($readonly) {
        \Pushery\WireKit\Support\StrictnessGate::warnWireModelInAModeWithoutOne('cart-item', $attributes->getAttributes(), 'while `readonly`', 'A readonly line shows its `quantity`.');
    }

    // The total's `fit`, in the form `price` reads: null for none, true for the token's floor, or the
    // floor itself.
    $fitTotalFloor = \Pushery\WireKit\Support\FitText::prop($fitTotal, 'cart-item', 'fitTotal');
    $totalFit = $fitTotalFloor === false ? null : ($fitTotalFloor === '' ? true : $fitTotalFloor);

    // The column a thumbnail takes: a picture from `image`, or the `media` slot, which wins. The
    // slot is for what is not a URL, the painted placeholder of an article without a photo, so
    // that the names of a list with and without pictures start in one column. There is no
    // automatic placeholder, as on `product-card`: a line that has no picture and no slot has no
    // column.
    $hasMedia = \Pushery\WireKit\Support\SlotContent::given($media ?? null);
    // The line says on itself whether it carries actions of its own and a picture, so the list's
    // columns read the line's own attributes rather than looking inside it.
    $hasActions = \Pushery\WireKit\Support\SlotContent::given($actions ?? null);
    // An empty image address, or one of white space, is no image, so the line has no empty frame
    // where a thumbnail would stand (Support\UrlProp::source()).
    $image = \Pushery\WireKit\Support\UrlProp::source($image);
    // The picture's width, where the line names one and has a picture. The line states it once, as
    // a property of its own, and the picture column and the rules of the cart list read it there.
    $mediaSizeValue = \Pushery\WireKit\Support\CssValue::prop($mediaSize, 'cart-item', 'mediaSize');
    $sizedMedia = $mediaSizeValue !== null && ($hasMedia || $image);
    // The line says on itself, too, whether further lines stand under it and whether its price
    // shows a unit price: with the first, its parts start at the top, and with the second, a compact
    // line sets its controls a row down sooner. A unit price shows as `price` reads it, a finite
    // number with its measure; `price` reports any other value, so this asks without reporting.
    $hasDetails = \Pushery\WireKit\Support\SlotContent::given($details ?? null);
    $showsUnitMeasure = is_numeric($price) && is_numeric($unitPrice) && is_finite($unitPrice + 0) && $unitMeasure;

    // Bounds the wrong way round would disable both buttons; read as written they say "between
    // these two", so they change places, as two days do in a calendar.
    [$min, $max] = \Pushery\WireKit\Support\NumericProp::ordered(\Pushery\WireKit\Support\NumericProp::orNull($min, 'cart-item', 'min'), \Pushery\WireKit\Support\NumericProp::orNull($max, 'cart-item', 'max'));

    // A list or an object holds no quantity, and the casts below end the page on an object: it
    // reads as the default. A text keeps the reading the casts give it, and the field below takes
    // the quantity as it came.
    if ($quantity instanceof \Stringable) {
        $quantity = (string) $quantity;
    } elseif ($quantity !== null && ! is_scalar($quantity)) {
        $quantity = 1;
    }

    // The bounds of the press buttons. A − at `min` would ask for a quantity the line refuses, so
    // it is disabled there, as the number field's is, unless the line asks there whether it goes
    // (`removeAtMin`). A caller whose − on the last piece takes the line out passes `:min="0"`.
    $atMin = $min !== null && (float) $quantity <= (float) $min;
    $atMax = $max !== null && (float) $quantity >= (float) $max;

    // The − whose press takes the line out: on a line that leaves at zero, the press that brings it
    // there. A disabled − at the minimum never takes the remove glyph, since it presses nothing.
    $removeIcon = filled($removeIcon) ? (string) $removeIcon : 'close';
    $decrementRemoves = $removesAtZero
        && $stepperValue === 'buttons'
        && ! $atMin
        && (float) $quantity - (float) ($step ?? 1) <= 0;

    // The names of the icon buttons. Each is the button's accessible name, in its slot, and the
    // text of its tooltip, so a reader who sees no word on the button can still read what it does.
    // A name given as markup is read as its text there.
    $nameText = \Pushery\WireKit\Support\SlotContent::textOf($name);
    $removeName = $name ? __('wirekit::Remove :name', ['name' => $nameText]) : __('wirekit::Remove');
    // The line's own remove control: on a line that can be removed, is operated and brings no
    // `remove` slot of its own.
    $builtInRemove = $removable && ! $readonly && ! (\Pushery\WireKit\Support\SlotContent::given($remove ?? null));
    // Whether taking the line out asks first (`confirmRemove`), from the remove control and from −
    // at the smallest quantity alike, in a question of the line's own whose yes is the removal.
    $removeAsks = $confirmRemove && $builtInRemove;
    // − at the smallest quantity takes the line out (`removeAtMin`), on a line the remove control
    // can take out. With the press stepper the server knows the minimum is reached; the number
    // field knows it in the browser, and sends its event from there. The press stepper of a line
    // that leaves at zero keeps to `removesAtZero`, whose last press is a decrement.
    $removesAtMin = $removeAtMin && $builtInRemove;
    $decrementRemovesAtMin = $removesAtMin && $stepperValue === 'buttons' && $atMin && ! $removesAtZero;

    // While − is the removal, the remove control beside it would offer the same removal a second
    // time, so the controls hold it back (`data-wk-cart-item-remove-held`), and it turns invisible
    // in its place. − is the removal at the smallest quantity (`removeAtMin`) and on the last press
    // of a line that leaves at zero (`removesAtZero`). That last press asks nothing: it dispatches
    // the decrement the application answers by taking the line out. The press stepper's quantity
    // is the server's, so the state is drawn; the number field's − turns into the removal in the
    // browser, and tells the controls each time it does.
    $removeFollowsTheField = $removesAtMin && $stepperValue === 'field';
    $removeHeld = $decrementRemovesAtMin
        || ($decrementRemoves && $builtInRemove)
        || ($removeFollowsTheField && $atMin);

    $decrementName = $decrementRemoves || $decrementRemovesAtMin
        ? $removeName
        : ($name ? __('wirekit::Decrease the quantity of :name', ['name' => $nameText]) : __('wirekit::Decrease :field', ['field' => __('wirekit::Quantity')]));
    $incrementName = $name ? __('wirekit::Increase the quantity of :name', ['name' => $nameText]) : __('wirekit::Increase :field', ['field' => __('wirekit::Quantity')]);

    // One live region per row: the line total, except where a press moves the quantity itself,
    // which is then the region (partials/cart-item-quantity).
    $totalLive = $readonly || $stepperValue !== 'buttons';

    // The quantity as a reader sees it: in the locale's own digits and separators, "0,532 kg"
    // for a weighed article in German, with a no-break space so the unit never wraps away. Both
    // places show it on the page, so a unit given as markup, a square meter with its superscript,
    // stays markup there.
    $quantityNumber = LocalizedNumber::format((float) $quantity, maxPrecision: 3, locale: $locale);
    $quantityText = $unit instanceof \Illuminate\Contracts\Support\Htmlable && filled($unit)
        ? new \Illuminate\Support\HtmlString(e($quantityNumber)."\u{00A0}".$unit->toHtml())
        : $quantityNumber.(filled($unit) ? "\u{00A0}".$unit : '');

    // A stable identity for the row, so the remove dispatch says which line and a Livewire
    // re-render keeps the quantity field's DOM. Derived from the name when the caller gives no
    // id, because `uniqid()` would differ between two renders of the same page.
    $itemKey = $attributes->get('id') ?: 'wk-cart-item-'.substr(md5((string) ($name ?? '')), 0, 8);

    // The row's DOM id is that key the first time it appears on the page and `-2`, `-3` after, so
    // a second cart with the same line (a mini cart beside the cart page) keeps its own ids. The
    // events still carry the key itself: it names the line for the application.
    $rowId = \Pushery\WireKit\Support\DomId::distinct($itemKey);

    // The question taking the line out asks: an alert dialog of the line's own, named after the row
    // so two carts on one page ask apart.
    $removeQuestion = $rowId.'-remove-question';

    // A caller's binding belongs on the quantity field and nowhere else, in every form it takes.
    // A fixed list of keys forwarded `wire:model` and `wire:model.live` and left `.blur` and
    // `.live.debounce…` on the row alone, where `blur` never arrives; and the row rendered the
    // whole bag, so even a forwarded binding sat on it too and wrote the property a second time
    // from the input events bubbling up. On a line that is only shown there is no field, and
    // the binding lands nowhere.
    $binding = $attributes->whereStartsWith(['wire:model', 'x-model'])->whereDoesntStartWith('x-modelable');
    $rowAttributes = $attributes->except(['id', ...array_keys($binding->getAttributes())]);
    // The picture's width as a property of the row, before any style of the caller's.
    if ($sizedMedia) {
        $rowAttributes = $rowAttributes->merge(['style' => '--wk-cart-item-media-size: '.$mediaSizeValue.';']);
    }

    // A sale is a compare-at that is actually higher. Passing a lower or equal one through would
    // draw a strike over a number that never came down, which reads as a discount that is not
    // one. Same guard `product-card` applies, and the two must not disagree. A compare-at reaches
    // `price` only on a sale, and a text casts to 0, which is never one, so a text that holds no
    // number is reported here.
    \Pushery\WireKit\Support\NumericProp::check($compareAt, 'cart-item', 'compareAt');
    $onSale = $compareAt !== null && $price !== null && (float) $compareAt > (float) $price;

    $classes = WireKit::resolveClasses('cart-item', 'base', implode(' ', [
        // `flex-wrap` plus the container query on the controls below. A cart line has five
        // columns — thumbnail, name, stepper, total, remove — and on a narrow list the trailing
        // cluster of controls keeps its width while the name collapses: `flex-1 min-w-0` gives
        // way to `shrink-0`, so the column that matters is the one that disappears. Below the
        // threshold the cluster takes a row of its own instead.
        //
        // The name, the variant and the unit price form one block in the middle of the line,
        // as the stepper and the total beside them do, and the line sets its own line height:
        // inherited from a page set for paragraphs, the three stood a paragraph's lines apart.
        'flex flex-wrap items-center gap-[var(--gap-wk-md)]',
        'py-[var(--padding-wk-y-md)]',
        'leading-[var(--leading-wk-tight)]',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    // The compact line: two rows in one column beside an optional thumbnail, at a tighter rhythm,
    // because a till lists more lines than a shop's cart and its column is narrower.
    $compactClasses = WireKit::resolveClasses('cart-item', 'compact', implode(' ', [
        'flex items-start gap-[var(--gap-wk-sm)]',
        'py-[var(--padding-wk-y-sm)]',
        'leading-[var(--leading-wk-tight)]',
        'font-[family-name:var(--font-wk-sans)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);

    $nameClasses = WireKit::resolveClasses('cart-item', 'name', implode(' ', [
        'font-[number:var(--font-wk-heading-weight)]',
        'text-[length:var(--text-wk-md)]',
    ]), $scope);

    // A name with `href` is a link, drawn as the name it was, with a link's underline on hover and
    // the focus ring every control of the kit draws. An empty address, one of white space or `false`
    // is none (Support\UrlProp), so the name is no link to the page it stands on.
    $nameHref = is_string($href) || $href instanceof \Stringable || $href instanceof \BackedEnum ? \Pushery\WireKit\Support\UrlProp::text($href) : null;
    $nameLangValue = \Pushery\WireKit\Support\LanguageTag::of($nameLang);
    $nameLinkClasses = $nameHref !== null ? WireKit::resolveClasses('cart-item', 'name-link', implode(' ', [
        'hover:underline underline-offset-2',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] rounded-[var(--radius-wk-sm)]',
    ]), $scope) : '';

    // The name of the compact line, which `text` cuts at the end of its line. Beside a fitted total
    // it grows from a basis of eight characters and barely shrinks (the row below says why).
    $compactNameClasses = \Illuminate\Support\Arr::toCssClasses([$nameClasses, $nameLinkClasses => $nameHref !== null, 'min-w-0', 'flex-[1_0.0001_8ch]' => $totalFit !== null]);

    $metaClasses = WireKit::resolveClasses('cart-item', 'meta', implode(' ', [
        'text-[length:var(--text-wk-sm)]',
        'text-[color:var(--color-wk-text-muted)]',
    ]), $scope);

    // The message of the line, such as stock that ran out while it stood in the cart, in the color
    // of a message at a field.
    $messageClasses = WireKit::resolveClasses('cart-item', 'message', implode(' ', [
        'text-[length:var(--text-wk-sm)]',
        'text-[color:var(--color-wk-danger-text)]',
    ]), $scope);
@endphp

@if($layoutValue === 'compact')
{{-- Two rows for a narrow column: the name beside what the line costs, then what it is and how
     many on one row. The name and the variant stay on one line and end in an ellipsis; the full
     text is still the element's text, so a screen reader reads all of it, and while it is cut the
     kit's tooltip shows it on hover, on keyboard focus and on a tap, where a `title` would show it
     to a mouse alone. --}}
<li data-wk-prose-skip
    data-wk-cart-item
    data-wk-cart-item-layout="compact"
    @if($hasMedia || $image) data-wk-cart-item-with-media @endif
    @if($sizedMedia) data-wk-cart-item-media-size @endif
    @if($hasActions) data-wk-cart-item-with-actions @endif
    @if($hasDetails) data-wk-cart-item-with-details @endif
    @if($showsUnitMeasure) data-wk-cart-item-with-unit-measure @endif
    id="{{ $rowId }}"
    {{ $rowAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$compactClasses])) }}
>
    @if($hasMedia || $image)
        {{-- The height of a control, so the thumbnail follows the size scale with the stepper, or
             the width `mediaSize` names, which overrides the class from the line's property. --}}
        <div data-wk-cart-item-media class="shrink-0 w-[var(--size-wk-md)]" @if($sizedMedia) style="width: var(--wk-cart-item-media-size);" @endif>
            @wirekitLast($hasMedia)
                {{ $media }}
            @else
                <x-wirekit::image :src="$image" :alt="$imageAlt" ratio="1/1" fit="cover" rounded />
            @endwirekitLast
        </div>
    @endif

    <div data-wk-cart-item-main class="flex min-w-0 flex-1 flex-col gap-[var(--gap-wk-xs)]">
        <div data-wk-cart-item-head class="flex min-w-0 items-start justify-between gap-[var(--gap-wk-sm)]">
            {{-- A fitted total gives way before the name does: the name grows into the row from a
                 basis of eight characters and barely shrinks, so a narrow row first shrinks the
                 total down to its floor, which is as narrow as it gets, and only then the name.

                 The name takes up to two lines and is cut after the second, with the whole name in
                 its tooltip, and it and the total stand at the top of the row. --}}
            @if($name)
                <x-wirekit::text :as="$nameHref !== null ? 'a' : 'span'" :href="$nameHref" :lang="$nameLangValue" :truncate="$truncate ? 'tooltip' : false" :line-clamp="$truncate ? 2 : null" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" data-wk-cart-item-name class="{{ $compactNameClasses }}">{{ $name }}</x-wirekit::text>
            @endif

            @wirekitLast($lineTotal !== null)
                <span data-wk-cart-item-total @if($totalLive) aria-live="polite" @endif @class(['shrink-0' => $totalFit === null, 'text-end'])>
                    <x-wirekit::price
                        :amount="$lineTotal"
                        :size="$totalSizeValue"
                        :currency="$currency"
                        :minor-units="$minorUnits"
                        :locale="$locale"
                        :fit="$totalFit"
                    />
                </span>
            @endwirekitLast
        </div>

        {{-- `flex-wrap` for the column that is narrower still: the controls then take a row of
             their own under what the line is, rather than pushing it to a sliver. The column of
             what the line is starts from the width of its content (`flex-auto`), so the row wraps
             as soon as the unit price no longer fits beside the controls; the variant does not
             count toward that width (`contain-inline-size`), since it shortens to what is left. On
             a row of their own the controls keep to the end. --}}
        <div data-wk-cart-item-row class="flex flex-wrap items-center justify-between gap-x-[var(--gap-wk-sm)] gap-y-[var(--gap-wk-xs)]">
            <div data-wk-cart-item-info class="flex min-w-0 flex-auto flex-col {{ $metaClasses }}">
                @if($slot->hasActualContent())
                    <x-wirekit::text as="span" :truncate="$truncate ? 'tooltip' : false" intent="inherit" size="inherit" weight="inherit" family="inherit" leading="inherit" class="contain-inline-size">{{ $slot }}</x-wirekit::text>
                @endif

                @wirekitLast($price !== null)
                    <span data-wk-cart-item-unit-price>
                        <x-wirekit::price
                            :amount="$price"
                            :base="$onSale ? $compareAt : null"
                            :unit-price="$unitPrice"
                            :unit-measure="$unitMeasure"
                            :currency="$currency"
                            :minor-units="$minorUnits"
                            :locale="$locale"
                            :max-precision="$maxPrecision"
                            size="sm"
                        />
                    </span>
                @endwirekitLast
            </div>

            {{-- A line's own actions stand left of the quantity, in the order a keyboard reaches
                 them, so the quantity, and in the other layout the total, keep one column. The
                 remove control stands between them and the quantity, beside the − rather than at
                 the end of the line, where it would draw the eye before the quantity does. --}}
            <div data-wk-cart-item-controls @if($removeHeld) data-wk-cart-item-remove-held @endif @if($removeFollowsTheField) x-data x-on:wirekit:number-input-min-acts="$el.toggleAttribute('data-wk-cart-item-remove-held', $event.detail.acts)" @endif class="ms-auto flex shrink-0 items-center gap-[var(--gap-wk-xs)]">
                @if($hasActions)
                    <div data-wk-cart-item-actions class="flex shrink-0 items-center gap-[var(--gap-wk-xs)]">{{ $actions }}</div>
                @endif

                {{-- The slot is named here, where the partial is included, so the catalog reads it
                     as this component's. The partial shares the scope either way. --}}
                @include('wirekit::components.partials.cart-item-remove', ['remove' => isset($remove) ? $remove : null, 'removeInRow' => true])

                @include('wirekit::components.partials.cart-item-quantity')
            </div>
        </div>

        @if($hasDetails)
            <div data-wk-cart-item-details class="{{ $metaClasses }}">{{ $details }}</div>
        @endif

        {{-- Under all the line shows. In the markup as soon as the slot is passed, empty too, so a
             script can fill it and a screen reader hears it; empty, it holds nothing at all, and the
             stylesheet takes it out of the flow (`:empty`). --}}
        @wirekitLast(isset($message))
            <div data-wk-cart-item-message role="status" class="{{ $messageClasses }}">{{ \Pushery\WireKit\Support\SlotContent::given($message) ? $message : '' }}</div>
        @endwirekitLast
    </div>
</li>
@else
<li data-wk-prose-skip
    data-wk-cart-item
    @if($hasMedia || $image) data-wk-cart-item-with-media @endif
    @if($sizedMedia) data-wk-cart-item-media-size @endif
    @if($hasActions) data-wk-cart-item-with-actions @endif
    @if($hasDetails) data-wk-cart-item-with-details @endif
    @if($showsUnitMeasure) data-wk-cart-item-with-unit-measure @endif
    id="{{ $rowId }}"
    {{ $rowAttributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    @if($hasMedia || $image)
        <div data-wk-cart-item-media class="shrink-0 w-16" @if($sizedMedia) style="width: var(--wk-cart-item-media-size);" @endif>
            @wirekitLast($hasMedia)
                {{ $media }}
            @else
                <x-wirekit::image :src="$image" :alt="$imageAlt" ratio="1/1" fit="cover" rounded />
            @endwirekitLast
        </div>
    @endif

    <div data-wk-cart-item-info class="flex min-w-0 flex-1 flex-col gap-[var(--gap-wk-xs)]">
        @if($name)
            @if($nameHref !== null)
                <a data-wk-prose-skip href="{{ $nameHref }}" data-wk-cart-item-name @if($nameLangValue !== null) lang="{{ $nameLangValue }}" @endif class="{{ $nameClasses }} {{ $nameLinkClasses }}">{{ $name }}</a>
            @else
                <span data-wk-cart-item-name @if($nameLangValue !== null) lang="{{ $nameLangValue }}" @endif class="{{ $nameClasses }}">{{ $name }}</span>
            @endif
        @endif

        {{-- The variant line — "Size M · Blue". A slot rather than a prop because it is display
             copy the application composes, and because a prop would invite a single string where
             two facts belong. --}}
        @if($slot->hasActualContent())
            <span class="{{ $metaClasses }}">{{ $slot }}</span>
        @endif

        @if($price !== null)
            <span data-wk-cart-item-unit-price>
                <x-wirekit::price
                    :amount="$price"
                    :base="$onSale ? $compareAt : null"
                    :unit-price="$unitPrice"
                    :unit-measure="$unitMeasure"
                    :currency="$currency"
                    :minor-units="$minorUnits"
                    :locale="$locale"
                    :max-precision="$maxPrecision"
                    size="sm"
                />
            </span>
        @endif

        {{-- Further lines about this line: what it saves, the promotion it is part of. Display
             copy the application composes, for the reason the variant line above is a slot, and
             it may hold components of its own, a badge for the promotion. --}}
        @wirekitLast($hasDetails)
            <div data-wk-cart-item-details class="{{ $metaClasses }}">{{ $details }}</div>
        @endwirekitLast
    </div>

    {{-- `@max-lg` is 32rem = 512px, which is the arithmetic rather than a round number: 64px of
         thumbnail plus 262px of controls plus the gaps leaves a name column under 160px on
         anything narrower, and a product name is not a thing to abbreviate. Outside a
         `cart-list` the named container does not exist, so none of these match and the line
         stays on one row — which is the ordinary behavior, not a broken one. --}}

    {{-- `flex-wrap` on the cluster itself, and it is not redundant with the one on the line
         above: that one wraps the cluster away from the name, this one wraps inside the
         cluster. In a narrow column the stepper, the line total and the remove control can
         need more than the cluster gets, and `justify-between` distributes spare width and
         has none to distribute, so the line total would paint past the right edge.
         Below that width it takes a row of its own; above it there is room, nothing wraps,
         and a wrap only happens where the content already did not fit. --}}
    <div data-wk-cart-item-controls @if($removeHeld) data-wk-cart-item-remove-held @endif @if($removeFollowsTheField) x-data x-on:wirekit:number-input-min-acts="$el.toggleAttribute('data-wk-cart-item-remove-held', $event.detail.acts)" @endif class="flex shrink-0 flex-wrap items-center gap-[var(--gap-wk-md)] @max-lg/wk-cart-list:w-full @max-lg/wk-cart-list:justify-between">
        {{-- A line's own actions first, then the remove control, both left of the quantity, as
             in the compact layout above. --}}
        @if($hasActions)
            <div data-wk-cart-item-actions class="flex shrink-0 items-center gap-[var(--gap-wk-xs)]">{{ $actions }}</div>
        @endif

        {{-- Named here for the catalog, as in the compact layout above. --}}
        @include('wirekit::components.partials.cart-item-remove', ['remove' => isset($remove) ? $remove : null, 'removeInRow' => false])

        @include('wirekit::components.partials.cart-item-quantity')

        {{-- The line total. `aria-live="polite"` sits here and on nothing else in the row: a
             quantity change moves this number and the cart's grand total, and announcing both
             speaks twice for one click. The line is the one the person just acted on. With
             `stepper="buttons"` the quantity is the region instead (see the partial). --}}
        @wirekitLast($lineTotal !== null)
            <span data-wk-cart-item-total @if($totalLive) aria-live="polite" @endif class="min-w-[calc(6*var(--ch-wk-sans,1ch))] text-end">
                <x-wirekit::price
                    :amount="$lineTotal"
                    :size="$totalSizeValue"
                    :currency="$currency"
                    :minor-units="$minorUnits"
                    :locale="$locale"
                    :fit="$totalFit"
                />
            </span>
        @endwirekitLast
    </div>

    {{-- Under all the line shows, as in the compact layout above. --}}
    @wirekitLast(isset($message))
        <div data-wk-cart-item-message role="status" class="basis-full min-w-0 {{ $messageClasses }}">{{ \Pushery\WireKit\Support\SlotContent::given($message) ? $message : '' }}</div>
    @endwirekitLast
</li>
@endif
