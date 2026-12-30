{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    // A sentence under the heading. A `description` slot takes markup.
    'description' => null,
    // The element of the head. Unset, it is a span in a card whose element holds phrasing content
    // only, `as="button"` among them, and a div everywhere else; the boxes inside follow it.
    'as' => null,
    // Takes the height the body and the footer leave, so they stand at the bottom of the card and
    // the line under the head moves down to them. In a grid row every card is as tall as the
    // tallest, so in cards whose bodies are equally tall the lines and the bodies stand at one
    // height. The card lays its parts out as a column for it, through a rule of the shipped
    // stylesheet (`data-wk-card-header-grow`). The heading, the sentence under it and the buttons
    // keep to the top of the head.
    'grow' => false,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('card.header', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy, so `grow="false"`
    // would otherwise mean the opposite of what the call site reads as.
    $grow = \Pushery\WireKit\Support\BooleanProp::from($grow, false, 'card.header', 'grow');

    use Pushery\WireKit\Support\PhrasingContent;
    use Pushery\WireKit\WireKit;

    // `as` is written into the opening tag, and Blade's escape stops neither a space nor an `=`,
    // so `tagName()` admits a tag name and nothing else. A head in a button holds phrasing content
    // only, so it is a span there, and so is every box inside it: each is a flex item, or a block
    // where it stands in one.
    $tag = filled($as) ? WireKit::tagName('card.header', (string) $as) : PhrasingContent::inCard();
    $box = PhrasingContent::only($tag) ? 'span' : 'div';

    // Header section — title area with bottom border separator
    $classes = WireKit::resolveClasses('card.header', 'base', implode(' ', [
        'px-[var(--padding-wk-x-lg)]',
        'py-[var(--padding-wk-x-lg)]',
        'border-b-[length:var(--border-wk-width)]',
        'border-[var(--color-wk-border-subtle)]',
        'font-[family-name:var(--font-wk-sans)]',
        'font-[number:var(--font-wk-heading-weight)]',
        'text-[length:var(--text-wk-lg)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);
@endphp

@php
    // — iconSlot symmetry: optional named slot for a header
    // icon/avatar/illustration. Renders before the default slot content.
    $hasIconSlot = \Pushery\WireKit\Support\SlotContent::given($iconSlot ?? null);

    // The buttons at the end of the head, and the sentence under the heading. With either, the head
    // lays out as `page-header` does: the heading column asks for 16rem, and the buttons stand
    // beside it while the head has room and drop under it where it has not. The break is the
    // head's own width, not the window's, since a card stands in a column of its own. Without
    // either the head is the row it always was.
    $hasActions = \Pushery\WireKit\Support\SlotContent::given($actions ?? null);

    // A card that is a link or a button is one control, and its head takes no buttons. With `href`
    // the card renders as an `<a>`, with `as="button"` as a `<button>`, and `role="button"` makes it
    // one: a button inside is a control inside a control, which HTML does not allow, and a screen
    // reader reads what a button holds as its name, so the buttons inside are not reached as
    // controls of their own. The card is read by Support\CardContext, and the buttons are reported
    // as `collapsible` is on a card with `href`: the card stays the one control it was written as.
    // A heading that links gives such a card its destination and keeps the buttons.
    $cardIsControl = \Pushery\WireKit\Support\CardContext::isControl();

    if ($hasActions && $cardIsControl) {
        \Pushery\WireKit\Support\StrictnessGate::reject('card.header', 'actions', 'a slot', 'a card without href and not a button: such a card is one control, and a button inside it would be a control inside a control', '');
        $hasActions = false;
    }

    $hasDescription = $description instanceof \Illuminate\View\ComponentSlot ? $description->hasActualContent() : filled($description);
    $laidOut = $hasActions || $hasDescription;

    $descriptionClasses = WireKit::resolveClasses('card.header', 'description', implode(' ', [
        'mt-[var(--space-wk-xs)]',
        'font-[number:var(--font-wk-body-weight)]',
        'text-[length:var(--text-wk-sm)]',
        'text-[color:var(--color-wk-text-muted)]',
    ]), $scope);

    // The buttons keep the body's type, so a link or a badge among them does not take the heading's.
    $actionsClasses = WireKit::resolveClasses('card.header', 'actions', implode(' ', [
        'flex flex-wrap items-center gap-[var(--gap-wk-sm)]',
        'font-[number:var(--font-wk-body-weight)]',
        'text-[length:var(--text-wk-md)]',
    ]), $scope);
@endphp

@if($laidOut)
    {{-- With a sentence under the heading, the buttons keep to the top of the column; with the
         heading alone, to its middle. The heading and the sentence stand in a box that is no flex
         container, so as spans they are laid out as blocks. A head that grows packs its lines at
         the top, so the heading and the buttons keep their places and the new height stays under
         them. The heading column asks for 16rem, and its longest word is the least it takes, up to
         the width of the head: a word that grows with the type takes the buttons under the heading
         rather than breaking, and only a word wider than the head breaks. --}}
    <{{ $tag }} data-wk-prose-skip data-wk-card-header {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, 'flex flex-wrap justify-between gap-[var(--gap-wk-sm)]', $hasDescription ? 'items-start' : 'items-center', 'grow content-start' => $grow])) }}@if($grow) data-wk-card-header-grow @endif>
        <{{ $box }} data-wk-prose-skip class="flex max-w-full grow basis-[16rem] items-center gap-[var(--gap-wk-card-header-icon)]">
            @if($hasIconSlot)
                <{{ $box }} data-wk-prose-skip class="shrink-0">{{ $iconSlot }}</{{ $box }}>
            @endif
            <{{ $box }} data-wk-prose-skip class="min-w-0 flex-1">
                <{{ $box }} data-wk-prose-skip class="block">{{ $slot }}</{{ $box }}>
                @wirekitLast($hasDescription)
                    <{{ $box }} data-wk-prose-skip data-wk-card-header-description class="{{ $box === 'span' ? 'block ' : '' }}{{ $descriptionClasses }}">{{ $description }}</{{ $box }}>
                @endwirekitLast
            </{{ $box }}>
        </{{ $box }}>
        @wirekitLast($hasActions)
            <{{ $box }} data-wk-prose-skip data-wk-card-header-actions class="{{ $actionsClasses }}">{{ $actions }}</{{ $box }}>
        @endwirekitLast
    </{{ $tag }}>
@else
    {{-- A head that grows wraps its one line, which then packs at the top: a line that does not
         wrap takes the whole height, and the heading would stand in its middle. The box of the
         heading asks for no width of its own, so the icon and the heading stay on one line. --}}
    <{{ $tag }} data-wk-prose-skip {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes, 'flex items-center gap-[var(--gap-wk-card-header-icon)]', 'grow flex-wrap content-start' => $grow])) }}@if($grow) data-wk-card-header-grow @endif>
        @if($hasIconSlot)
            <{{ $box }} data-wk-prose-skip class="shrink-0">{{ $iconSlot }}</{{ $box }}>
        @endif
        <{{ $box }} data-wk-prose-skip class="flex-1 min-w-0">{{ $slot }}</{{ $box }}>
    </{{ $tag }}>
@endif
