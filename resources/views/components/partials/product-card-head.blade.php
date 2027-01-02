{{-- optimistic-ui: n/a — sub-component
     Not a component but an @include of `product-card`, whose claim it carries: the name is a link
     or a text, and nothing here changes on the server. --}}
{{-- The name, the description and the stars of a product card. An aligned card wraps them in one
     element, which is its line of the row, and a card that is not aligned has no such element.
     Included from both branches, so each branch holds its element whole.

     Reads the card's $levelValue, $href, $name, $description, $ratingValue, $reviewTotal,
     $ratingNote, $hasRatingNote and the class strings of the name, its link and the text beside
     the stars. The include line carries the indentation of the first element, because a view's
     output is trimmed at its start. --}}
        <h{{ $levelValue }} data-wk-prose-skip class="{{ $titleClasses }}">
            @wirekitLast($href !== null)
                {{-- stretched-link: the whole card is clickable by pointer while
                     the link is still just the name. The pointer target and the
                     accessible name do not have to be the same rectangle. --}}
                {{-- On card hover the name dims — the same cue WireKit links use,
                     the `--opacity-wk-hover` token. The whole card is the pointer target
                     (stretched link), so the reaction belongs on the name it points
                     at. Opacity, not an accent color: on the stock theme accent
                     (oklch 20.5%) barely differs from text (14.5%) and in dark mode
                     they are identical, so a color hover would be invisible. --}}
                <a data-wk-prose-skip href="{{ $href }}" data-wk-product-card-link class="{{ $titleLinkClasses }}">
                    {{ $name }}
                </a>
            @else
                {{ $name }}
            @endwirekitLast
        </h{{ $levelValue }}>

        @if($description)
            {{-- A div: a description slot may hold paragraphs or a list, which a parser moves out of a p.
                 Two lines at most. A card with a link leads to the whole text; one without carries it in
                 its title, where the cut lines can be read whole.
                 A link or a button in it stands above the card's link, which covers the card, so it
                 takes its own clicks; the text around it stays part of the card. --}}
            <div data-wk-product-card-description data-wk-prose-skip @if($href === null) title="{{ \Pushery\WireKit\Support\SlotContent::plain(is_scalar($description) ? (string) $description : $description) }}" @endif class="line-clamp-2 text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text-muted)] [&_a]:relative [&_a]:z-10 [&_button]:relative [&_button]:z-10">{{ $description }}</div>
        @endif

        @if($ratingValue !== null)
            <span @class(['flex items-center gap-[var(--gap-wk-sm)]', 'flex-wrap' => $hasRatingNote])>
                <x-wirekit::rating :value="$ratingValue" readonly size="sm" data-wk-product-card-rating />
                @if($reviewTotal !== null)
                    {{-- The count says what the stars are worth. "4.5 stars" from
                         two people and from two thousand are different claims. --}}
                    <span data-wk-product-card-reviews class="{{ $ratingTextClasses }}">
                        {{ \Pushery\WireKit\Support\Plural::choice('wirekit::{1} :count review|[2,*] :count reviews', $reviewTotal, ['count' => \Pushery\WireKit\Support\LocalizedNumber::integer($reviewTotal)]) }}
                    </span>
                @endif
@wirekitLast($hasRatingNote)
                {{-- The `ratingNote` slot stands right after the count, in the same row as the
                     stars: where a shop says whether and how it checks that its reviews come from
                     buyers, or a mark that leads straight to where it says so, which a statement on
                     the product page alone does not replace. A card without stars has nothing for
                     it to qualify and renders none, and a card without the slot no trace of it. Its
                     link stands above the card's link, as in the description. --}}
                <span data-wk-product-card-rating-note class="{{ $ratingTextClasses }} [&_a]:relative [&_a]:z-10 [&_button]:relative [&_button]:z-10">{{ $ratingNote }}</span>
@endwirekitLast
            </span>
        @endif
