{{-- optimistic-ui: n/a — client-only
     Its buttons command the editor in the page. --}}
@props([
    // Command vocabulary to render. '|' is a visual separator. Commands the active
    // extension set doesn't support simply no-op (Tiptap's chain ignores them).
    'commands' => ['bold', 'italic', 'strike', 'link', '|', 'bullet-list', 'ordered-list'],
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props. Fully qualified: this view's
    // imports may live in a later @php block, which does not reach this one.
    \Pushery\WireKit\WireKit::warnUnknownProps('editor.toolbar', $attributes->getAttributes());

    use Pushery\WireKit\WireKit;

    // command => [accessible label, glyph, glyph-style, isActive() expr | null (action, not toggle)].
    // Glyphs are text where a letterform is the convention and the letter stands in the
    // label (B / I / U / S), or where it is a sign a name never contains (¶, arrows), and
    // flat inline SVGs (stroke currentColor — never emoji codepoints, which
    // render as colored "3D" emoji and clash with the flat set; the link 🔗 was
    // exactly that bug) where the convention is pictographic (link, undo/redo, the two
    // lists, task-list). A letter or a figure that is no part of the label is drawn as well: the
    // headings and the numbered list stand for their command as a symbol does, and as text
    // `H1` and `1.` would be a visible label the button's name does not contain (WCAG 2.5.3).
    // The two lists come from one icon set and draw their lines at the same heights, so they
    // read as one pair; a bullet sign beside the drawn numbers would stand smaller and lower.
    // Static blade-authored markup, never developer-controlled.
    //
    // The label goes through the translator. It reaches the page twice — as the button's
    // `aria-label` and as the visible tooltip text below it — so an untranslated literal
    // here would give a German application a translated form with a toolbar that announces
    // and hovers "Bold", "Italic", "Bullet list".
    // The keys are written out literally, one `__()` per row, for the same reason
    // countdown.blade.php gives: `lang:extract` reads the source, so a key built from a
    // variable is a key no reference file can ever know about.
    $svgAttrs = 'class="'.e(\Pushery\WireKit\Support\CompactClasses::map('h-4 w-4')).'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $meta = [
        'bold' => [__('wirekit::Bold'), 'B', 'font-bold', "isActive('bold')"],
        'italic' => [__('wirekit::Italic'), 'I', 'italic', "isActive('italic')"],
        'underline' => [__('wirekit::Underline'), 'U', 'underline', "isActive('underline')"],
        'strike' => [__('wirekit::Strikethrough'), 'S', 'line-through', "isActive('strike')"],
        'code' => [__('wirekit::Inline code'), '</>', 'font-mono text-[0.7em]', "isActive('code')"],
        'link' => [__('wirekit::Link'), '<svg '.$svgAttrs.'><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>', '', "isActive('link')"],
        'heading-1' => [__('wirekit::Heading 1'), '<svg '.$svgAttrs.'><path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="m17 12 3-2v8"/></svg>', '', "isActive('heading', { level: 1 })"],
        'heading-2' => [__('wirekit::Heading 2'), '<svg '.$svgAttrs.'><path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="M21 18h-4c0-4 4-3 4-6 0-1.5-2-2.5-4-1"/></svg>', '', "isActive('heading', { level: 2 })"],
        'heading-3' => [__('wirekit::Heading 3'), '<svg '.$svgAttrs.'><path d="M4 12h8"/><path d="M4 18V6"/><path d="M12 18V6"/><path d="M17.5 10.5c1.7-1 3.5 0 3.5 1.5a2 2 0 0 1-2 2"/><path d="M17 17.5c2 1.5 4 .3 4-1.5a2 2 0 0 0-2-2"/></svg>', '', "isActive('heading', { level: 3 })"],
        'paragraph' => [__('wirekit::Paragraph'), '¶', '', "isActive('paragraph')"],
        'quote' => [__('wirekit::Quote'), '”', 'font-serif', "isActive('blockquote')"],
        'bullet-list' => [__('wirekit::Bullet list'), '<svg '.$svgAttrs.'><path d="M3 5h.01"/><path d="M3 12h.01"/><path d="M3 19h.01"/><path d="M8 5h13"/><path d="M8 12h13"/><path d="M8 19h13"/></svg>', '', "isActive('bulletList')"],
        'ordered-list' => [__('wirekit::Numbered list'), '<svg '.$svgAttrs.'><path d="M11 5h10"/><path d="M11 12h10"/><path d="M11 19h10"/><path d="M4 4h1v5"/><path d="M4 9h2"/><path d="M6.5 20H3.4c0-1 2.6-1.925 2.6-3.5a1.5 1.5 0 0 0-2.6-1.02"/></svg>', '', "isActive('orderedList')"],
        'task-list' => [__('wirekit::Task list'), '<svg '.$svgAttrs.'><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/><path d="m9 11 3 3L22 4"/></svg>', '', "isActive('taskList')"],
        'code-block' => [__('wirekit::Code block'), '{}', 'font-mono', "isActive('codeBlock')"],
        'horizontal-rule' => [__('wirekit::Divider'), '―', '', null],
        'align-left' => [__('wirekit::Align left'), '⇤', '', "isActive({ textAlign: 'left' })"],
        'align-center' => [__('wirekit::Align center'), '↔', '', "isActive({ textAlign: 'center' })"],
        'align-right' => [__('wirekit::Align right'), '⇥', '', "isActive({ textAlign: 'right' })"],
        'align-justify' => [__('wirekit::Justify'), '☰', '', "isActive({ textAlign: 'justify' })"],
        'clear-formatting' => [__('wirekit::Clear formatting'), '⨉', '', null],
        'undo' => [__('wirekit::Undo'), '<svg '.$svgAttrs.'><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5v0a5.5 5.5 0 0 1-5.5 5.5H11"/></svg>', '', null],
        'redo' => [__('wirekit::Redo'), '<svg '.$svgAttrs.'><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5A5.5 5.5 0 0 0 4 14.5v0A5.5 5.5 0 0 0 9.5 20H13"/></svg>', '', null],
    ];

    $buttonClasses = implode(' ', [
        'inline-flex items-center justify-center shrink-0',
        'h-[var(--size-wk-sm)] min-w-[var(--size-wk-sm)] px-[var(--padding-wk-x-sm)]',
        'rounded-[var(--radius-wk-sm)]',
        'text-[length:var(--text-wk-md)]',
        'text-[color:var(--color-wk-text-muted)]',
        'transition-colors duration-[var(--transition-wk-duration)]',
        'hover:bg-[var(--color-wk-bg-active)] hover:text-[color:var(--color-wk-text)]',
        // A pressed command: the fill and text of the hover paint, and an inset edge the hover
        // does not add, so a command the pointer rests on is not taken for a pressed one. The edge
        // is drawn in the muted text color, which holds 3:1 against the pressed fill in every
        // preset. `inset-ring` keeps the focus ring outside, since it writes its own shadow rather
        // than the ring's, and the floor holds the edge under a theme whose border width is 0px.
        // The state is `aria-pressed`, whose selector outranks the muted resting color above
        // whatever the order of the two in the stylesheet, and buttons without it are untouched.
        'aria-pressed:bg-[var(--color-wk-bg-active)] aria-pressed:text-[color:var(--color-wk-text)]',
        'aria-pressed:inset-ring-[length:max(1px,var(--border-wk-width))] aria-pressed:inset-ring-[var(--color-wk-text-muted)]',
        'focus-visible:outline-hidden focus-visible:ring-[length:var(--ring-wk-width)] focus-visible:ring-[var(--color-wk-ring)]',
        'cursor-pointer',
        // Disabled state — only the history buttons (undo/redo) ever set [disabled]
        // (when there's nothing to undo/redo). The disabled: variants are inert on
        // every other button. pointer-events-none also kills the hover bg/text.
        'disabled:opacity-[var(--opacity-wk-disabled)] disabled:cursor-not-allowed disabled:pointer-events-none',
    ]);

    // A Collection is read as its list, and a text, a number or a switch as no commands, reported
    // (Support\ListProp).
    $commands = \Pushery\WireKit\Support\ListProp::renumbered($commands, 'editor.toolbar', 'commands');

    // History buttons whose availability gates :disabled. The reactive guards
    // (canUndo()/canRedo()) live in the wirekitEditor Alpine component.
    $historyGuard = ['undo' => 'canUndo()', 'redo' => 'canRedo()'];

    // Which button is the toolbar's single tab stop. `role="toolbar"` promises a
    // screen reader that Tab reaches the group once and the arrow keys move
    // inside it, so exactly one button may carry tabindex="0" — the `full` preset
    // is otherwise seventeen consecutive tab stops between whatever precedes the
    // editor and the editable surface itself. From there the tabindex roves with
    // the focus (focusToolbarCommand() in the wirekitEditor component).
    //
    // The history buttons are skipped when choosing it: undo/redo bind :disabled
    // to an empty history stack, and a disabled element is not focusable — a
    // toolbar whose only tab stop starts out disabled cannot be entered at all.
    $tabStopKeys = array_keys(array_filter(
        $commands,
        fn ($command) => isset($meta[$command]) && ! isset($historyGuard[$command]),
    ));
    // No such button (a toolbar of undo/redo alone): fall back to the first one
    // that renders, which is focusable the moment there is anything to undo.
    if ($tabStopKeys === []) {
        $tabStopKeys = array_keys(array_filter($commands, fn ($command) => isset($meta[$command])));
    }
    $tabStopKey = $tabStopKeys[0] ?? null;

    $toolbarClasses = WireKit::resolveClasses('editor.toolbar', 'base', implode(' ', [
        'flex flex-wrap items-center gap-0.5',
        'px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-sm)]',
        'border-b-[length:var(--border-wk-width)] border-[var(--color-wk-border)]',
        'bg-[var(--color-wk-bg-subtle)]',
        'text-[color:var(--color-wk-text)]',
    ]), $scope);
@endphp

{{-- The arrow keys are bound on the container rather than on each button: keydown
     bubbles out of the button (and out of the tooltip wrapper around it), so one
     pair of handlers covers a vocabulary of any length and there is nothing to
     keep in step when a command is added. focusToolbarCommand() lives in the
     wirekitEditor Alpine component, the same scope the buttons already call
     cmd() and isActive() in. --}}
<div
    role="toolbar"
    @unless(\Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-label') || \Pushery\WireKit\Support\CallerAttribute::writes($attributes, 'aria-labelledby')) aria-label="{{ __('wirekit::Editor commands') }}" @endunless
    x-on:keydown.arrow-right.prevent="focusToolbarCommand($event, $wkInlineStep($event) === 1 ? 'next' : 'prev')"
    x-on:keydown.arrow-left.prevent="focusToolbarCommand($event, $wkInlineStep($event) === 1 ? 'next' : 'prev')"
    x-on:keydown.home.prevent="focusToolbarCommand($event, 'first')"
    x-on:keydown.end.prevent="focusToolbarCommand($event, 'last')"
    {{ $attributes->except('role')->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [$toolbarClasses])) }}
>
    @foreach($commands as $commandKey => $command)
        @if($command === '|')
            <span class="mx-[var(--space-wk-xs)] h-5 w-px shrink-0 bg-[var(--color-wk-border)]" aria-hidden="true"></span>
        @elseif(isset($meta[$command]))
            @php([$label, $glyph, $glyphClass, $active] = $meta[$command])
            {{-- WireKit's own tooltip (not the native browser `title`): a styled,
                 themed hover/focus hint placed below the toolbar. The button keeps
                 `aria-label` as its accessible name, so the tooltip is purely the
                 visual affordance — no double-announce.

                 `focusable-trigger="false"` because the slot is already a button.
                 The tooltip's trigger wrapper is focusable by default, which is right
                 for a tooltip on an icon or a span and wrong here: it puts a
                 `tabindex="0"` div in front of every command, so the toolbar would
                 still be one tab stop per command however the buttons themselves are
                 numbered. The trigger opens on `focusin`, which bubbles, so the
                 button's own focus still shows the hint. --}}
            <x-wirekit::tooltip :text="$label" placement="bottom" focusable-trigger="false">
                <button
                    type="button"
                    {{-- A toolbar click must not take the editor's focus or selection before the command runs on it. --}}
                    x-on:mousedown.prevent=""
                    x-on:click="cmd({{ \Pushery\WireKit\Support\AlpinePayload::string($command) }})"
                    @if(isset($historyGuard[$command]))
                        {{-- Undo/redo disable themselves when the history stack is empty, which
                             it is as the editor starts, so they start disabled in the markup too. --}}
                        disabled
                        :disabled="!{{ $historyGuard[$command] }}"
                    @endif
                    @if($active)
                        {{-- Not pressed until the editor exists and reads the selection. The
                             pressed look follows this state through the `aria-pressed:` classes
                             of the button. --}}
                        aria-pressed="false"
                        :aria-pressed="{{ $active }} ? 'true' : 'false'"
                    @endif
                    aria-label="{{ $label }}"
                    tabindex="{{ $commandKey === $tabStopKey ? '0' : '-1' }}"
                    {{-- A pressed command is a tint, which forced colors does not paint, so
                         `wk-state-button` is the marker the stylesheet frames it by in that mode. --}}
                    class="wk-state-button {{ $buttonClasses }}"
                >
                    {{-- SVG glyphs are static blade-authored markup from the $meta map
                         above (same safe class as alert's $defaultIcon — never
                         developer-controlled), so raw output is safe here. --}}
                    @wirekitLast(str_starts_with($glyph, '<svg'))
                        <span class="{{ $glyphClass }}" aria-hidden="true">{!! $glyph !!}</span>
                    @else
                        <span class="{{ $glyphClass }}" aria-hidden="true">{{ $glyph }}</span>
                    @endwirekitLast
                </button>
            </x-wirekit::tooltip>
        @endif
    @endforeach
</div>
