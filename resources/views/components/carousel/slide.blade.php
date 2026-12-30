{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // The slide's accessible name. `role="group"` conformance does not require one, but
    // `aria-roledescription` is what makes a screen reader say "slide" instead of
    // "group" — and it is unreliable on an element that has no name at all, so a track of
    // unnamed slides reads as N identical groups with nothing to tell them apart.
    //
    // It is a prop rather than only an `aria-label` passthrough because a prop is what the
    // props parser, the JSON export and the api-map can see; an attribute that happens to
    // work is not a documented affordance, and the parent's own name for the same idea is
    // `label` too.
    //
    // Deliberately not defaulted. There is no honest built-in name here: an anonymous Blade
    // slide has no index of its own, so anything this file could invent would name every
    // slide identically — the same reasoning that gates `role="region"` on a caller-supplied
    // name everywhere else in this library, rather than on a name the component made up.
    'label' => null,
    // The language of `label` where it differs from the page's. An `aria-label` takes the language
    // of its element, and `lang` on the slide would reach everything it holds, so with a language
    // the name comes through `aria-labelledby` from a hidden element that carries it.
    'labelLang' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('carousel.slide', $attributes->getAttributes());

    use Pushery\WireKit\WireKit;

    // A slide is a snap target that never shrinks. `basis` (not `w-`) because the
    // parent is a flex row: a width would still let flex-shrink squeeze it, and a
    // squeezed snap target lands the scroller between slides.
    //
    // The basis itself is set by the parent's perView through the marker class in
    // dist/wirekit.css, so a slide does not need to know how many share the view.
    $classes = 'wk-carousel-slide '.WireKit::resolveClasses('carousel.slide', 'base', implode(' ', [
        'snap-start shrink-0 grow-0',
        'w-full',
    ]), $scope);

    // `filled()`, never `??`: an interpolated caller value over a record with no title arrives as
    // an empty string, and `aria-label=""` is not a name. A caller's own `aria-label` or
    // `aria-labelledby` wins, so the two spellings never collide on one tag.
    $named = filled($label) && ! $attributes->has('aria-label') && ! $attributes->has('aria-labelledby');
    $labelLang = \Pushery\WireKit\Support\LanguageTag::of($labelLang);
    $labelId = $named && $labelLang !== null
        ? \Pushery\WireKit\Support\DomId::unique(null, 'wk-carousel-slide-label-')
        : null;
@endphp

{{-- role="group" + aria-roledescription="slide", per APG's non-tabbed carousel.
     It was role="tabpanel" before, but nothing pointed a tab at it — and the
     tab model cannot describe several slides sharing the view anyway. --}}
<div
    data-wk-carousel-slide
    role="group"
    aria-roledescription="{{ __('wirekit::slide') }}"
    @if($labelId !== null) aria-labelledby="{{ $labelId }}" @elseif($named) aria-label="{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}" @endif
    {{ $attributes->except('role')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}
>
    {{-- Hidden, and still the name: `aria-labelledby` reads an element it points at even where it is
         not rendered, and the hidden element keeps the label out of the slide's reading order. --}}
    @if($labelId !== null)<span id="{{ $labelId }}" lang="{{ $labelLang }}" hidden>{{ \Pushery\WireKit\Support\SlotContent::textOf($label) }}</span>@endif
    {{ $slot }}
</div>
