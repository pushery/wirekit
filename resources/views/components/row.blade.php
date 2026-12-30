{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
@props([
    'gap' => config('wirekit.components.row.gap', 'md'),
    'align' => 'center',
    // Line the controls up when this row holds form fields.
    //
    // A labeled field is taller than an unlabeled one and a field with a hint is taller
    // still, so any single `align` value lines up the wrong edge for some mix of them:
    // `center` leaves the controls apart, `end` lines them up until one field carries a
    // hint, and `start`/`stretch`/`baseline` are worse than either.
    //
    // With this on, the row becomes a three-row grid — labels, controls, messages — that
    // every field shares, so a control sits on the control row whatever its neighbors
    // carry. Children that are not fields (a submit button) sit on the control row too.
    //
    // Opt-in, and it has to be: it changes the row's display model and asks the fields
    // inside it to render placeholder parts. Nothing renders differently until asked.
    'alignFields' => false,
    // With `alignFields` and `wrap`, the narrowest a column of fields gets before the row starts
    // another band of them: as many columns as fit at this width, each band lined up on its own
    // controls. A CSS length; 14rem when unset. Without both of those props nothing reads it.
    'min' => null, // @example "14rem" @example "18rem"
    'justify' => 'start',
    // Which spacing ladder `gap` names a rung on.
    //
    // WireKit defines two, they share the rung names `xs`…`2xl`, and from `md`
    // up they are different numbers — `--gap-wk-md` is 0.75rem against
    // `--space-wk-md`'s 1rem. The kit's own components read `--gap-wk-*` in
    // dozens of places, so a container written as `gap-[var(--gap-wk-md)]`
    // becomes a `row` with `scale="gap"` and keeps its spacing.
    //
    // Default `space`: `gap="md"` names `--space-wk-md`, and only `scale="gap"`
    // reads the other ladder.
    //
    // The two maps below are written out rather than derived. Tailwind emits an
    // arbitrary utility only when it can see the class as a literal string in a
    // scanned file, so a token name assembled at runtime produces a class that
    // never gets generated — a gap that silently does nothing.
    'scale' => 'space',
    // The gap between the lines of a wrapping row, a rung on the same ladder as `gap`, which then
    // spaces the items of a line. A list of links that wraps wants its lines closer together than
    // its items. Unset, `gap` spaces both. An aligned row of fields (`alignFields`) spaces its
    // tracks with the one `gap` and leaves this out, as it does `align` and `justify`.
    'rowGap' => null,
    'wrap' => false,
    // `inline-flex` instead of `flex`: the row stands in the line of the text around it and is as
    // wide as its items, as `center` does with the same prop. Its items stay where `justify`
    // puts them, at the start by default. An aligned row of fields (`alignFields`) is a grid and
    // stays a block.
    'inline' => false,
    'as' => 'div',
    'scope' => null,
])

@php
    use Pushery\WireKit\Support\BooleanProp;
    use Pushery\WireKit\WireKit;

    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('row', $attributes->getAttributes());

    // Blade compiles an unbound attribute to a string, and 'false' is truthy — so
    // `prop="false"` would otherwise mean the opposite of what the call site reads as, silently.
    // Normalized against each prop's own default so a cast never flips a feature that was on.
    // TRI-STATE, not a boolean: `false` (default) · `true` · `"responsive"`.
    //
    // A row is `flex-row` with no wrapping, which is right for a two- or three-item row and
    // wrong for the multi-item ones a phone gets: they overflow the viewport instead of
    // breaking. Two labeled buttons in a narrow card are such a row as well: at 320 pixels, in a
    // long language or under the text spacing of WCAG 1.4.12 they run out of the card, so the
    // buttons of a form take `wrap`, which `wirekit:doctor:props` hints at.
    //
    // Wrapping is an opt-in rather than the default: wrapping by default would reflow every
    // multi-item row an application already lays out.
    //
    // `toolbar` wraps unconditionally, so there is no inconsistency to resolve there. `stack` is `flex-col`,
    // where wrapping means additional columns rather than additional rows, and `badge`'s
    // `wrap` is about a label breaking inside one badge — neither is this concept.
    //
    // `true`, `false` or `responsive`, the last in any case. Another word is reported
    // (Support\StrictnessGate) and wraps as `true` does; a word such as `yes` or `0` reads as the
    // switch it names.
    if (is_string($wrap) && trim($wrap) !== '' && BooleanProp::orNull($wrap) === null && strtolower(trim($wrap)) !== 'responsive') {
        $wrap = WireKit::validateProp('row', 'wrap', $wrap, ['true', 'false', 'responsive']);
    }

    $wrapMode = is_string($wrap) && strtolower(trim($wrap)) === 'responsive'
        ? 'responsive'
        : (BooleanProp::from($wrap, false) ? 'always' : 'never');

    // Resolved before the rungs, so an unknown ladder name is reported as what
    // it is rather than silently falling through to the historical one.
    $scale = WireKit::validateProp('row', 'scale', (string) $scale, ['space', 'gap']);

    $rungs = ['none', 'xs', 'sm', 'md', 'lg', 'xl', '2xl'];
    $gapRung = WireKit::validateProp('row', 'gap', $gap, $rungs);

    // An unknown rung is reported, and the row keeps its one gap rather than taking the first rung
    // of the list, which would close up its lines.
    $rowGapRung = null;

    if ($rowGap !== null && trim((string) $rowGap) !== '') {
        $validated = WireKit::validateProp('row', 'rowGap', trim((string) $rowGap), $rungs);
        $rowGapRung = in_array(trim((string) $rowGap), $rungs, true) ? $validated : null;
    }

    $gapClasses = $scale === 'gap'
        ? match ($gapRung) {
            'none' => '',
            'xs' => 'gap-[var(--gap-wk-xs,0.25rem)]',
            'sm' => 'gap-[var(--gap-wk-sm,0.5rem)]',
            'md' => 'gap-[var(--gap-wk-md,0.75rem)]',
            'lg' => 'gap-[var(--gap-wk-lg,1rem)]',
            'xl' => 'gap-[var(--gap-wk-xl,1.5rem)]',
            '2xl' => 'gap-[var(--gap-wk-2xl,2rem)]',
        }
        : match ($gapRung) {
            'none' => '',
            'xs' => 'gap-[var(--space-wk-xs,0.25rem)]',
            'sm' => 'gap-[var(--space-wk-sm,0.5rem)]',
            'md' => 'gap-[var(--space-wk-md,1rem)]',
            'lg' => 'gap-[var(--space-wk-lg,1.5rem)]',
            'xl' => 'gap-[var(--space-wk-xl,2.5rem)]',
            '2xl' => 'gap-[var(--space-wk-2xl,4rem)]',
        };

    // With `rowGap`, one axis each: `gap-x` from `gap` and `gap-y` from `rowGap`, every class
    // written out for the same reason as above. A developer's `gap-y-…` replaces only the
    // second, and a `gap-…` both (Support\UtilityClasses::yieldToCaller).
    $splitGapClasses = $rowGapRung === null ? '' : implode(' ', array_filter([
        $scale === 'gap'
            ? match ($gapRung) {
                'none' => '',
                'xs' => 'gap-x-[var(--gap-wk-xs,0.25rem)]',
                'sm' => 'gap-x-[var(--gap-wk-sm,0.5rem)]',
                'md' => 'gap-x-[var(--gap-wk-md,0.75rem)]',
                'lg' => 'gap-x-[var(--gap-wk-lg,1rem)]',
                'xl' => 'gap-x-[var(--gap-wk-xl,1.5rem)]',
                '2xl' => 'gap-x-[var(--gap-wk-2xl,2rem)]',
            }
            : match ($gapRung) {
                'none' => '',
                'xs' => 'gap-x-[var(--space-wk-xs,0.25rem)]',
                'sm' => 'gap-x-[var(--space-wk-sm,0.5rem)]',
                'md' => 'gap-x-[var(--space-wk-md,1rem)]',
                'lg' => 'gap-x-[var(--space-wk-lg,1.5rem)]',
                'xl' => 'gap-x-[var(--space-wk-xl,2.5rem)]',
                '2xl' => 'gap-x-[var(--space-wk-2xl,4rem)]',
            },
        $scale === 'gap'
            ? match ($rowGapRung) {
                'none' => '',
                'xs' => 'gap-y-[var(--gap-wk-xs,0.25rem)]',
                'sm' => 'gap-y-[var(--gap-wk-sm,0.5rem)]',
                'md' => 'gap-y-[var(--gap-wk-md,0.75rem)]',
                'lg' => 'gap-y-[var(--gap-wk-lg,1rem)]',
                'xl' => 'gap-y-[var(--gap-wk-xl,1.5rem)]',
                '2xl' => 'gap-y-[var(--gap-wk-2xl,2rem)]',
            }
            : match ($rowGapRung) {
                'none' => '',
                'xs' => 'gap-y-[var(--space-wk-xs,0.25rem)]',
                'sm' => 'gap-y-[var(--space-wk-sm,0.5rem)]',
                'md' => 'gap-y-[var(--space-wk-md,1rem)]',
                'lg' => 'gap-y-[var(--space-wk-lg,1.5rem)]',
                'xl' => 'gap-y-[var(--space-wk-xl,2.5rem)]',
                '2xl' => 'gap-y-[var(--space-wk-2xl,4rem)]',
            },
    ]));

    $alignClasses = match (WireKit::validateProp('row', 'align', $align, ['start', 'center', 'end', 'stretch', 'baseline'])) {
        'start' => 'items-start',
        'center' => 'items-center',
        'end' => 'items-end',
        'stretch' => 'items-stretch',
        'baseline' => 'items-baseline',
    };

    $justifyClasses = match (WireKit::validateProp('row', 'justify', $justify, ['start', 'center', 'end', 'between', 'around', 'evenly'])) {
        'start' => 'justify-start',
        'center' => 'justify-center',
        'end' => 'justify-end',
        'between' => 'justify-between',
        'around' => 'justify-around',
        'evenly' => 'justify-evenly',
    };

    $alignFields = BooleanProp::from($alignFields, false, 'row', 'alignFields');
    $inline = BooleanProp::from($inline, false, 'row', 'inline');

    // Aligned and wrapping: the fields wrap into bands of three shared tracks each, and every band
    // lines up on its own controls (`.wk-form-row[data-wk-form-row-wrap]` in dist/wirekit.css).
    // `responsive` is left out on purpose: below the breakpoint an aligned row stacks anyway, and
    // above it `responsive` holds one line, which is what an aligned row already does.
    $bandWrap = $alignFields && $wrapMode === 'always';

    // A field's `after` part takes a fourth track below the messages, in an aligned row that holds
    // one. The row reads that from the fields it renders, so the track is decided once, here, and
    // the stylesheet reads the row's own attribute.
    $holdsAfter = $alignFields && str_contains((string) $slot, 'data-wk-field-after');

    // A CSS length, and nothing else, because it is written into a style attribute; the same shape
    // `grid` accepts for its `min`. Anything else is reported and the row keeps its 14rem.
    $bandMin = null;

    if ($bandWrap && $min !== null && trim((string) $min) !== '') {
        if (preg_match('/^\d+(?:\.\d+)?(?:rem|em|px|ch|%|vw|vmin|vmax)$/', trim((string) $min)) === 1) {
            $bandMin = trim((string) $min);
        } else {
            WireKit::validateProp('row', 'min', (string) $min, ['a CSS length such as 14rem, 20ch, 280px']);
        }
    }

    $classes = WireKit::resolveClasses('row', 'base', implode(' ', array_filter([
        // `wk-form-row` replaces the flex model with a shared three-row grid, so the flex
        // utilities below would be dead weight rather than harmless — and `align`/`justify`
        // no longer describe anything, which is why they are dropped rather than overridden.
        $alignFields ? 'wk-form-row' : ($inline ? 'inline-flex flex-row' : 'flex flex-row'),
        $alignFields || $rowGapRung === null ? $gapClasses : $splitGapClasses,
        $alignFields ? '' : $alignClasses,
        $alignFields ? '' : $justifyClasses,
        // Both literals are written out. Tailwind scans source text, so a class assembled
        // from `'flex-wrap md:flex-'.$x` is never generated and the binding does nothing.
        $alignFields ? '' : match ($wrapMode) {
            'always' => 'flex-wrap',
            'responsive' => 'flex-wrap md:flex-nowrap',
            default => '',
        },
    ])), $scope);

    // `as` is interpolated straight into the opening tag, and Blade's escaping does
    // not stop a space or an `=` — so an unvalidated value renders as an attribute.
    $as = \Pushery\WireKit\WireKit::tagName('row', (string) $as);
@endphp

<{{ $as }} data-wk-prose-skip @if($bandWrap) data-wk-form-row-wrap @endif @if($holdsAfter) data-wk-form-row-after @endif{{ $attributes->merge($bandMin !== null ? ['style' => '--wk-form-row-min: '.$bandMin.';'] : [])->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$classes])) }}>
    {{ $slot }}
</{{ $as }}>