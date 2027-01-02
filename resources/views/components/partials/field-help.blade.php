{{-- optimistic-ui: n/a — sub-component
     A partial of the field components. It explains a field and changes nothing. --}}
{{-- The help of a field: a question mark in a circle beside the label, which shows the text in
     a tooltip on hover and on keyboard focus, and the same text as the field's description.
     Included by label.blade.php, and by the fields that write their own label, with:

       $helpText    the explanation
       $helpName    the label's text, which names the button ("Help for Type"); may be empty
       $helpId      the id the control lists in aria-describedby, or null
       $helpButton  false where the label is visually hidden: a button nobody can see must
                    not take a tab stop, and the description still reaches a screen reader
       $helpField   the field's name, or its id where it has none; may be empty
       $helpStopsClick  true where the help stands in something that acts on a click itself, a
                    table head that sorts: the click opens the help and goes no further

     A click on the button, which Enter and Space make as well, dispatches `wirekit:field-help`
     from the button, bubbling, with the field's name and label: a page that explains a field at
     greater length, in a modal of its own, listens for it. The tooltip shows on hover and focus
     either way, and on a click or a tap: `data-wk-toggletip` marks the button as the one that
     shows it, so a touch screen reaches the help with a tap, and a press on the button leaves it
     open where a press on another control in a tooltip closes it.
     The button is a `span` with the role, not a `<button>`: a `<fieldset disabled>` disables every
     form control inside it, and a reader who may only look at a form still needs the explanation
     of its fields. The keyboard model a `<button>` brings is written out below for that reason.

     Beside the `<label>`, never inside it. A named control inside a label becomes part of the
     name of the field the label names, and the field would be announced as "Type Help for
     Type".

     The description is a `hidden` element. A screen reader reading the page in order then
     meets the text once, on the field, rather than again after the label; an element that is
     hidden still describes the control that points at it.

     The tooltip around the button is written by Support\FieldHelpTooltip, from the tooltip's
     partials rendered once per request rather than through the `tooltip` component for every
     field. It draws the component around the same button where an application replaced one of
     the tooltip's views. --}}
@php
    // The name is one line of text: a label or legend written over several lines in a view hands
    // over its line breaks and indentation, and neither belongs in the button's name or the
    // event's label.
    $helpName = trim((string) preg_replace('/\s+/u', ' ', (string) ($helpName ?? '')));
@endphp
@if($helpButton ?? true)
    @php
        $helpAriaLabel = filled($helpName) ? __('wirekit::Help for :label', ['label' => $helpName]) : __('wirekit::Help');
        // The button is captured, so either way of drawing the tooltip writes this one markup.
        ob_start();
    @endphp
        <span
            role="button"
            tabindex="0"
            data-wk-toggletip
            aria-label="{{ $helpAriaLabel }}"
            @if($helpStopsClick ?? false)
                x-on:click.stop="$dispatch('wirekit:field-help', { name: {{ \Pushery\WireKit\Support\AlpinePayload::string($helpField ?? '') }}, label: {{ \Pushery\WireKit\Support\AlpinePayload::string($helpName ?? '') }} })"
            @else
                x-on:click="$dispatch('wirekit:field-help', { name: {{ \Pushery\WireKit\Support\AlpinePayload::string($helpField ?? '') }}, label: {{ \Pushery\WireKit\Support\AlpinePayload::string($helpName ?? '') }} })"
            @endif
            x-on:keydown.enter.prevent="$el.click()"
            x-on:keydown.space.prevent="$el.click()"
            {{-- 24px, the WCAG 2.2 target size, and a negative block margin of 4px on each side,
                 so the row it shares with the label is exactly as tall as a label without it:
                 fields side by side keep their controls on one line whether or not they have
                 help. A block rather than an inline box, so it opens no line box in the tooltip's
                 wrapper: the page's line height would make that wrapper taller than the label. --}}
            class="-my-1 flex items-center justify-center min-w-[24px] min-h-[24px] rounded-full text-[color:var(--color-wk-text-subtle)] hover:text-[color:var(--color-wk-text-muted)] focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)] transition-colors duration-[var(--transition-wk-duration)] cursor-help"
        >
            {{-- A filled circle with the mark cut out, the same in every icon preset: Lucide has no
                 filled question mark, and an alias needs a glyph in every preset. The mark sits in
                 the middle of the circle: its height spans 6 to 18 around the center of 12, and its
                 stem and dot stand on the vertical axis. The mark shows what is behind it, so mark and
                 circle contrast as circle and page do, light and dark. --}}
            {{ \Pushery\WireKit\Support\KitIcons::svg('help', 'w-4 h-4') }}
        </span>
    @php
        $helpTrigger = trim((string) ob_get_clean());
        $helpTextFrom = filled($helpId ?? null) ? $helpId : null;
        $helpTooltip = \Pushery\WireKit\Support\FieldHelpTooltip::markup($helpText, $helpTextFrom, $helpTrigger, $helpAriaLabel);
        // The line below holds its condition in PHP, which Livewire does not mark at both ends as
        // it marks a Blade one, and starts at the margin: the help can stand in running text, and
        // the only white space in front of its tooltip is the indentation of the block above.
    @endphp
@php if ($helpTooltip === null): @endphp<x-wirekit::tooltip as="span" :text="$helpText" :text-from="$helpTextFrom" :focusable-trigger="false" class="shrink-0" data-wk-field-help>{{ new \Illuminate\Support\HtmlString($helpTrigger) }}</x-wirekit::tooltip>@php else: echo $helpTooltip; endif; @endphp
@endif
@if(filled($helpId ?? null))
    <span id="{{ $helpId }}" hidden>{{ $helpText }}</span>
@endif
