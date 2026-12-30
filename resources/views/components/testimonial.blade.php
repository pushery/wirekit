{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // Who said it. An unattributed testimonial is just marketing copy in
    // quotation marks, so this carries the whole credibility of the block.
    'author' => '',
    // Their role / company ("CTO, Acme").
    'role' => null,
    // Avatar image for the author. Without one, the author's initials are
    // derived and rendered instead — never an empty gray circle.
    'avatar' => null,
    // Override the derived initials (non-Latin names, mononyms, brand accounts).
    'initials' => null,
    // Company logo shown beside the attribution.
    'logo' => null,
    // Accessible name for the logo. Leave null when the author is already named
    // in text (the logo is then decoration and stays silent); pass it when the
    // logo is the only attribution.
    'logoAlt' => null,
    // Intrinsic aspect ratio of `$logo`, as `'width/height'` — e.g. `'3/1'`.
    //
    // Same reasoning as brand's `logoAspect`: the mark is `w-auto` at the `xs` height, so the height is
    // fixed and the width comes from the image. Until its bytes arrive there is nothing
    // to derive that width from, and the attribution row re-flows when they land. The
    // min-width floor below keeps the worst case at a square rather than at nothing.
    'logoAspect' => null,
    // Optional star rating (0..5). Always read-only — a testimonial is a record,
    // not an input.
    'rating' => null,
    'scope' => null,
])

@php
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('testimonial', $attributes->getAttributes());

    // Inline rather than a utility class: the ratio is caller data, and a Tailwind class
    // cannot be built from a runtime value.
    // One value for `aspect-ratio`, or none: a text that carries a declaration of its own would
    // style the mark with it (Support\CssValue), and is reported.
    $logoAspect = \Pushery\WireKit\Support\CssValue::prop($logoAspect, 'testimonial', 'logoAspect');
    $wkLogoStyle = ($logoAspect ? 'aspect-ratio: '.e($logoAspect).'; ' : '').'min-width: var(--size-wk-xs);';

    // A score that is no number is reported and shows no stars, rather than the number PHP reads
    // from it ("4,5" would be 4).
    $ratingValue = \Pushery\WireKit\Support\NumericProp::orNullReported($rating, 'testimonial', 'rating');

    // Derive initials from the author name so an avatar-less testimonial still
    // shows a person, not a blank disc: "Ada Lovelace" -> "AL", "Ada" -> "A".
    $derivedInitials = $initials ?? \Pushery\WireKit\Support\Initials::from($author);

    // An empty address, or one of white space, is no portrait and no logo: the author keeps the
    // initials, and no image of a broken file stands beside the name (Support\UrlProp::source()).
    $avatar = \Pushery\WireKit\Support\UrlProp::source($avatar);
    $logo = \Pushery\WireKit\Support\UrlProp::source($logo);

    $classes = WireKit::resolveClasses('testimonial', 'base', implode(' ', [
        // A typed token with no break point, an email address or a URL, breaks rather than running
        // out of the box. Inherited by everything inside; `break-word` leaves every min-content width
        // alone, so a table or a flex row in the content keeps the layout it had.
        '[overflow-wrap:break-word]',
        'flex h-full flex-col gap-[var(--gap-wk-md)]',
        'rounded-[var(--radius-wk-lg)] border-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'bg-[var(--color-wk-bg-elevated)]',
        'text-[color:var(--color-wk-text)]',
        'p-[var(--padding-wk-x-lg)]',
        'font-[family-name:var(--font-wk-sans)]',
    ]), $scope);
@endphp

{{-- figure + blockquote + figcaption is the real semantic shape of a quotation
     with an attribution: assistive tech announces it as a quote and ties the
     attribution to it. A stack of divs says nothing.

     Deliberately not built on the message component — that is a chat bubble
     (author, timestamp, side, reactions). This is a cited quotation. --}}
<figure data-wk-testimonial {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}>
    @if($ratingValue !== null)
        <x-wirekit::rating :value="$ratingValue" readonly size="sm" data-wk-testimonial-rating />
    @endif

    <blockquote data-wk-prose-skip data-wk-testimonial-quote class="flex-1 text-[length:var(--text-wk-md)] text-[color:var(--color-wk-text)]">
        {{ $slot }}
    </blockquote>

    <figcaption data-wk-testimonial-author class="flex items-center gap-[var(--gap-wk-sm)]">
        @if($avatar || $derivedInitials)
            {{-- `alt=""`, not the author's name: the name is the very next thing in this
                 figcaption, as real text. Naming the image with it would make every
                 attribution announce the person twice — "Ada Lovelace, image. Ada
                 Lovelace" — which is the decorative-image case WCAG describes, and the
                 image genuinely is one here because the information it carries is already
                 present. --}}
            <x-wirekit::avatar
                :src="$avatar"
                alt=""
                :initials="$derivedInitials"
                :from-initials="$avatar === null"
                size="sm"
            />
        @endif

        <span class="min-w-0 flex-1">
            {{-- Name and role wrap rather than end in an ellipsis: they are the quote's source, read
                 whole. A token with no break point breaks through the card's own overflow-wrap. --}}
            <span class="block text-[length:var(--text-wk-sm)] font-[number:var(--font-wk-heading-weight)] text-[color:var(--color-wk-text)]">{{ $author }}</span>
            @wirekitLast($role)
                <span data-wk-testimonial-role class="block text-[length:var(--text-wk-xs)] text-[color:var(--color-wk-text-muted)]">{{ $role }}</span>
            @endwirekitLast
        </span>

        @wirekitLast($logo)
            {{-- A bare img, not the image component: that one always wraps its
                 output in a figure, and a figure nested inside this figcaption
                 would make a screen reader announce the company mark as its own
                 "figure" in the middle of the attribution. --}}
            <img data-wk-prose-skip
                src="{{ $logo }}"
                alt="{{ $logoAlt ?? '' }}"
                loading="lazy"
                data-wk-testimonial-logo
                class="h-[var(--size-wk-xs)] w-auto shrink-0 opacity-70"
                style="{{ $wkLogoStyle }}"
            />
        @endwirekitLast
    </figcaption>
</figure>
