<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use BackedEnum;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Support\Stringable as FluentText;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\ComponentAttributeBag;
use Livewire\Mechanisms\ExtendBlade\ExtendBlade;
use Pushery\WireKit\WireKit;
use ReflectionProperty;
use Stringable;
use UnitEnum;

/**
 * The tooltip of a field's help, written without rendering the `tooltip` component.
 *
 * A page with many fields draws one help for each, and the component reads every trigger for a
 * name, a control and a shortcut of its own before it writes anything. For the help of a field
 * each of those answers is known: the trigger is the question mark the partial writes, it takes
 * no tab stop of its own, and it is named by its `aria-label`. So the tooltip's partials are
 * rendered once for the settings a request draws with, with a placeholder wherever one help
 * differs from the next, and each help puts its own id, text and button in their places. The
 * markup is the component's, written by its own partials.
 *
 * That copy is rendered again when a setting of the tooltip, a personalization of its panel, the
 * compact class names or Blade's escaping changes, and inside a Livewire component apart from
 * outside one, where Livewire marks no blocks. It lives no longer than the request or the queued
 * job. An application that replaced one of the tooltip's views gets the component, which renders
 * them.
 *
 * @internal Called by partials/field-help, and for the hidden words and the options by the
 *           tooltip's own views.
 */
final class FieldHelpTooltip
{
    /** The classes the tooltip component gives its panel, in its order. */
    private const PANEL_CLASSES = 'fixed w-max z-[var(--z-wk-tooltip)] max-w-[var(--size-wk-tooltip-max)] [overflow-wrap:anywhere] px-[var(--padding-wk-x-sm)] py-[var(--padding-wk-y-xs)] bg-[var(--color-wk-tooltip-bg)] text-[color:var(--color-wk-tooltip-text)] text-[length:var(--text-wk-sm)] font-[family-name:var(--font-wk-sans)] rounded-[var(--radius-wk-sm)] shadow-[var(--shadow-wk-md)]';

    /** The views a tooltip is drawn from, any of which an application may replace, and their files. */
    private const VIEWS = [
        'wirekit::components.tooltip' => 'components/tooltip.blade.php',
        'wirekit::components.partials.tooltip-root' => 'components/partials/tooltip-root.blade.php',
        'wirekit::components.partials.tooltip-panel' => 'components/partials/tooltip-panel.blade.php',
        'wirekit::components.partials.tooltip-words' => 'components/partials/tooltip-words.blade.php',
    ];

    // The copy's placeholders, one for each value that differs from one help to the next, written
    // in characters of the private use area, which no view of the kit writes and no escaping changes.
    private const ID = "\u{E000}id\u{E000}";

    private const FROM = "\u{E000}from\u{E000}";

    private const TRIGGER = "\u{E000}trigger\u{E000}";

    private const TEXT = "\u{E000}text\u{E000}";

    private const LAZY = "\u{E000}lazy\u{E000}";

    private const TIP = "\u{E000}tip\u{E000}";

    private const WORDS = "\u{E000}words\u{E000}";

    /** @var list<string> the files the views resolved to when they were last compared */
    private array $viewPaths = [];

    private bool $drawsPackageViews = false;

    /** @var list<mixed>|null what the copies were rendered with */
    private ?array $renderedFor = null;

    /** @var array{placement: string, offset: int, delayShow: int, delayHide: int, shared: bool, lazy: bool, classes: string, doubleEncode: bool}|null */
    private ?array $settings = null;

    /** @var array<string, string> the tooltip around the placeholders, by its shape */
    private array $copies = [];

    /**
     * The tooltip of one field's help around its button, or null where the component has to draw
     * it: the application replaced one of the tooltip's views, the help is an object of its own,
     * or the button carries the mark the component reads as a cut text in its trigger.
     *
     * @param  Htmlable|UnitEnum|Stringable|string|int|float|null  $text  the help
     * @param  string|null  $textFrom  the id of the element that holds the help's text, if one does
     * @param  string  $trigger  the button as the partial wrote it
     * @param  string  $label  the button's `aria-label`, unescaped
     */
    public static function markup(Htmlable|UnitEnum|Stringable|string|int|float|null $text, ?string $textFrom, string $trigger, string $label): ?HtmlString
    {
        app()->scopedIf(self::class);

        return app(self::class)->write($text, $textFrom, $trigger, $label);
    }

    /**
     * The words a tooltip keeps beside its trigger, hidden, where it draws into the page's shared
     * panel and no element holds its text already.
     */
    public static function words(string $id, string $escapedText): HtmlString
    {
        return new HtmlString('<span id="'.e($id).'" hidden data-wk-tooltip-words>'.$escapedText.'</span>');
    }

    /**
     * The options a tooltip hands its Alpine factory: those that differ from the factory's
     * defaults, the only ones written, since a page can hold a few hundred tooltips and every
     * option in the markup is bytes in each of them. An object always, `{}` with none, which the
     * factory reads as its defaults.
     */
    public static function options(string $placement, int $offset, int $delayShow, int $delayHide, bool $shared, string $describedById): object
    {
        return (object) array_filter([
            'placement' => $placement !== 'top' ? $placement : null,
            'offset' => $offset !== 6 ? $offset : null,
            'delayShow' => $delayShow !== 300 ? $delayShow : null,
            'delayHide' => $delayHide !== 100 ? $delayHide : null,
            'shared' => $shared ? true : null,
            'textFrom' => $shared ? $describedById : null,
        ], static fn (string|int|bool|null $value): bool => $value !== null);
    }

    private function write(Htmlable|UnitEnum|Stringable|string|int|float|null $text, ?string $textFrom, string $trigger, string $label): ?HtmlString
    {
        $text = self::read($text);

        // Any other object is the component's to write: `{{ }}` sends it through the echo handler
        // an application may have registered for its class. So is a trigger that carries the
        // attribute of a cut text, which a field's name can spell: the component draws the words of
        // that text above the tooltip's.
        if ((is_object($text) && ! $text instanceof Htmlable)
            || preg_match('/\sdata-wk-tooltip-cut(?=[\s=>\/])/', $trigger) === 1
            || ! $this->drawsPackageViews()) {
            return null;
        }

        $settings = $this->settings();
        $double = $settings['doubleEncode'];
        $from = trim((string) PropText::text($textFrom));
        $from = $from !== '' ? $from : null;

        $id = $from !== null ? DomId::distinct($from.'-tooltip') : DomId::unique(null, 'wk-tooltip-');

        // A text that says the button's own name describes nothing: a screen reader would say it twice.
        $tip = SlotContent::textOf($text);
        $name = html_entity_decode(e($label, $double), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $describes = $tip === '' || mb_strtolower(Str::squish($name)) !== mb_strtolower(Str::squish($tip));

        $shared = $settings['shared'];
        $lazyPanel = $settings['lazy'] && ! $shared;
        $wordsOnTrigger = $shared && $from === null && ! $describes;
        $describedById = match (true) {
            $lazyPanel => $id.'-words',
            $wordsOnTrigger => '',
            $shared && $from !== null => $from,
            default => $id,
        };

        $values = [
            self::ID => e($id, $double),
            self::FROM => e((string) $from, $double),
            self::TRIGGER => $trigger,
            self::TEXT => e($text, $double),
            self::LAZY => $lazyPanel ? e($text instanceof Htmlable ? Str::squish(SlotContent::spoken($text)) : trim((string) $text), $double) : '',
            self::TIP => $wordsOnTrigger ? e($tip, $double) : '',
            self::WORDS => $shared && $from === null && $describes ? self::words($id, e($text))->toHtml() : '',
        ];

        // The shared panel's options name the element that holds the words, encoded as a script
        // value, so their whole payload is put in place.
        if ($shared && ! $wordsOnTrigger) {
            $values[self::payload($settings, $from !== null ? self::FROM : self::ID)] = self::payload($settings, $describedById);
        }

        $fromGiven = $shared && $from !== null;
        $shape = ($fromGiven ? 'from,' : '').($describes ? 'describes' : 'names');
        $copy = $this->copies[$shape] ??= self::render($settings, $fromGiven, $describes);

        return new HtmlString(strtr($copy, $values));
    }

    /** Whether the tooltip's views are the package's own, rather than an application's. */
    private function drawsPackageViews(): bool
    {
        $finder = app('view')->getFinder();
        $paths = array_map($finder->find(...), array_keys(self::VIEWS));

        if ($paths !== $this->viewPaths) {
            $this->viewPaths = $paths;
            $this->drawsPackageViews = array_map(realpath(...), $paths) === array_map(
                static fn (string $file): string|false => realpath(dirname(__DIR__, 2).'/resources/views/'.$file),
                array_values(self::VIEWS),
            );
        }

        return $this->drawsPackageViews;
    }

    /**
     * The tooltip's settings as the component reads them. When one of them, the panel's classes,
     * the compact class names or Blade's escaping changed, the settings are read again and the
     * copies rendered with the old ones are dropped.
     *
     * @return array{placement: string, offset: int, delayShow: int, delayHide: int, shared: bool, lazy: bool, classes: string, doubleEncode: bool}
     */
    private function settings(): array
    {
        $placement = config('wirekit.components.tooltip.placement', 'top');
        $offset = config('wirekit.components.tooltip.offset', 6);
        $delayShow = config('wirekit.components.tooltip.delay-show', 300);
        $delayHide = config('wirekit.components.tooltip.delay-hide', 100);
        $shared = config('wirekit.components.tooltip.shared', false);
        $lazy = config('wirekit.components.tooltip.lazy', false);
        $classes = WireKit::resolveClasses('tooltip', 'panel', self::PANEL_CLASSES);
        $double = self::doubleEncodes();

        $renderedFor = [$placement, $offset, $delayShow, $delayHide, $shared, $lazy, $classes, $double, CompactClasses::enabled(), ExtendBlade::isRenderingLivewireComponent()];

        if ($this->settings === null || $renderedFor !== $this->renderedFor) {
            $this->copies = [];
            $this->settings = [
                'placement' => StrictnessGate::enforce('tooltip', 'placement', (string) ($placement ?: 'top'), [...FloatingPlacement::ALL, ...FloatingPlacement::LOGICAL], 'top'),
                'offset' => NumericProp::int($offset, 0, 'tooltip', 'offset'),
                'delayShow' => NumericProp::int($delayShow, 0, 'tooltip', 'delayShow'),
                'delayHide' => NumericProp::int($delayHide, 0, 'tooltip', 'delayHide'),
                'shared' => BooleanProp::from($shared, false, 'tooltip', 'shared'),
                'lazy' => BooleanProp::from($lazy, BooleanProp::from($lazy), 'tooltip', 'lazy'),
                'classes' => $classes,
                'doubleEncode' => $double,
            ];
            // Noted once the settings are read: a value that strict mode refuses is refused again.
            $this->renderedFor = $renderedFor;
        }

        return $this->settings;
    }

    /**
     * The tooltip as the component's partials render it with these settings, with a placeholder
     * wherever one help differs from the next.
     *
     * @param  array{placement: string, offset: int, delayShow: int, delayHide: int, shared: bool, lazy: bool, classes: string, doubleEncode: bool}  $settings
     * @param  bool  $fromGiven  whether an element holds the text the shared panel shows
     * @param  bool  $describes  whether the text describes the button, rather than saying its name
     */
    private static function render(array $settings, bool $fromGiven, bool $describes): string
    {
        $shared = $settings['shared'];
        $lazyPanel = $settings['lazy'] && ! $shared;
        $wordsOnTrigger = $shared && ! $fromGiven && ! $describes;

        /** @var view-string $root */
        $root = 'wirekit::components.partials.tooltip-root';

        $copy = view($root, [
            'as' => 'span',
            'attributes' => new ComponentAttributeBag(['class' => 'shrink-0', 'data-wk-field-help' => true]),
            'slot' => new HtmlString(self::TRIGGER),
            'disabled' => false,
            'surface' => 'inverted',
            'placement' => $settings['placement'],
            'tipOffset' => $settings['offset'],
            'tipDelayShow' => $settings['delayShow'],
            'tipDelayHide' => $settings['delayHide'],
            'sharedPanel' => $shared,
            'tooltipId' => self::ID,
            'describedById' => match (true) {
                $lazyPanel => self::ID.'-words',
                $wordsOnTrigger => '',
                $fromGiven => self::FROM,
                default => self::ID,
            },
            'tooltipClasses' => $settings['classes'],
            'defaultPanelClasses' => self::PANEL_CLASSES,
            'tipWordsAttribute' => $wordsOnTrigger ? self::TIP : null,
            'ownWords' => $shared && ! $fromGiven && $describes ? new HtmlString(self::WORDS) : '',
            'lazyPanel' => $lazyPanel,
            'lazyPanelOpen' => new HtmlString(LazyPanel::resolve(LazyPanel::OPEN, $lazyPanel)),
            'lazyPanelClose' => new HtmlString(LazyPanel::resolve(LazyPanel::CLOSE, $lazyPanel)),
            'tipDescribedWords' => self::LAZY,
            'text' => self::TEXT,
            'triggerDescribes' => $describes,
            'focusableTrigger' => false,
            'triggerIsButton' => false,
            'triggerExplainsDisabled' => false,
            'triggerFill' => false,
            'triggerName' => new HtmlString(''),
            'hasContent' => false,
            'content' => null,
            'tipShortcut' => null,
            'tipShortcutKeys' => null,
            'tipCutLead' => false,
            'scope' => null,
        ]);

        return $copy->render();
    }

    /**
     * The shared panel's options as the component's root partial writes them into `x-data`.
     *
     * @param  array{placement: string, offset: int, delayShow: int, delayHide: int, shared: bool, lazy: bool, classes: string, doubleEncode: bool}  $settings
     */
    private static function payload(array $settings, string $describedById): string
    {
        return e(AlpinePayload::from(self::options($settings['placement'], $settings['offset'], $settings['delayShow'], $settings['delayHide'], true, $describedById)), $settings['doubleEncode']);
    }

    /**
     * The help as the component reads it from its tag (Support\PropText): a fluent string or an
     * enum as its text, and Blade's escapes read back from a string.
     */
    private static function read(Htmlable|UnitEnum|Stringable|string|int|float|null $text): Htmlable|Stringable|string|int|float|null
    {
        return match (true) {
            $text instanceof FluentText => $text->toString(),
            $text instanceof UnitEnum => $text instanceof BackedEnum ? $text->value : $text->name,
            is_string($text) => PropText::text($text),
            default => $text,
        };
    }

    /** Whether `{{ }}` escapes a character reference again, which `Blade::withoutDoubleEncoding()` turns off. */
    private static function doubleEncodes(): bool
    {
        $compiler = app('blade.compiler');
        $format = (new ReflectionProperty(BladeCompiler::class, 'echoFormat'))->getValue($compiler);

        return ! (is_string($format) && str_contains($format, 'false'));
    }
}
