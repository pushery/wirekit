<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

use Dom\HTMLDocument;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\ComponentAttributeBag;
use ReflectionNamedType;

/**
 * A caller's `wire:model` on a field that gives its value as text, read as a boolean where it binds
 * one.
 *
 * A native select, radio or checkbox, and the hidden input a segmented control writes, give their
 * value as text. So a binding sends `"false"` to a property declared `bool`, which PHP reads as
 * `true`, and a select shows its first option while the property is `false`, until Livewire has
 * written the value into the field.
 *
 * Livewire hands the modifiers before `.live` to Alpine's `x-model`, and `x-model.boolean` reads the
 * field as a boolean. So where the bound property is declared `bool`, `.boolean` goes in right after
 * `wire:model`, as `.number` does for a number (NumericModel). A `?bool` keeps its binding as
 * written: there `null` stands for no choice, which `.boolean` would not keep apart from an option
 * of its own.
 *
 * `.boolean` only reads the field. Which option a field shows for a property stays a comparison of
 * texts, so its options are named `true` and `false`, or `1` and `0` where the field reads those as
 * booleans too. A radio button does, a `select` and a segmented control do not. With `.boolean`
 * their `0` would become `false`, which matches no option, and the field would jump back once
 * chosen. So those two read their field as a boolean only where an option is named for it
 * (`reads()`).
 */
final class BooleanModel
{
    /** The texts Livewire writes a boolean as, which an option of a `select` has to carry. */
    public const TEXTS = ['true', 'false'];

    /**
     * The options of a `select` or a segmented control that arrive right in a `bool`: the words,
     * which `.boolean` reads, and `1` and `0`, whose text PHP reads as the same boolean.
     */
    public const CARRIED = [...self::TEXTS, '1', '0'];

    /** What `x-model.boolean` reads as a boolean, and checks a radio button against. */
    public const READINGS = ['true', 'false', '1', '0', 'yes', 'no', 'on', 'off'];

    /**
     * The attributes with each `wire:model` that binds a `bool` reading its field as one, in the
     * order they came. The component is the one whose view renders the field, the one Livewire is
     * rendering when none is given; with neither, the attributes stay as they are.
     */
    public static function boolean(ComponentAttributeBag $attributes, ?object $component = null): ComponentAttributeBag
    {
        $component ??= BoundProperty::rendering();

        if ($component === null) {
            return $attributes;
        }

        $out = [];

        foreach ($attributes->getAttributes() as $key => $value) {
            $out[is_string($key) && is_string($value) ? self::name($key, $value, $component) : $key] = $value;
        }

        return new ComponentAttributeBag($out);
    }

    /**
     * The name an attribute takes for the path it binds: a `wire:model` whose path ends on a `bool`
     * reads it as one, any other attribute stays as written.
     */
    public static function name(string $attribute, string $path, ?object $component = null): string
    {
        $component ??= BoundProperty::rendering();

        if ($component === null || ! str_starts_with($attribute, 'wire:model') || ! self::bindsABool($component, $path)) {
            return $attribute;
        }

        return self::withBoolean($attribute);
    }

    /**
     * Whether a `wire:model` path ends on a property declared `bool`, not nullable and not part of
     * a union. The path is followed through the objects it names, as for a number.
     */
    public static function bindsABool(object $component, string $path): bool
    {
        $found = BoundProperty::find($component, $path);
        $type = $found === null ? null : $found[1]->getType();

        return $type instanceof ReflectionNamedType && $type->getName() === 'bool' && ! $type->allowsNull();
    }

    /**
     * Whether any `wire:model` among the attributes binds a `bool`.
     */
    public static function binds(ComponentAttributeBag $attributes, ?object $component = null): bool
    {
        $component ??= BoundProperty::rendering();

        if ($component === null) {
            return false;
        }

        foreach ($attributes->getAttributes() as $key => $value) {
            if (is_string($key) && is_string($value) && explode('.', $key)[0] === 'wire:model' && self::bindsABool($component, $value)) {
                return true;
            }
        }

        return false;
    }

    /**
     * One attribute name with `.boolean` right after `wire:model`, and no other `.boolean` in it.
     */
    public static function withBoolean(string $name): string
    {
        $parts = explode('.', $name);

        if ($parts[0] !== 'wire:model') {
            return $name;
        }

        $modifiers = array_values(array_filter(array_slice($parts, 1), static fn (string $part): bool => $part !== 'boolean'));

        return implode('.', ['wire:model', 'boolean', ...$modifiers]);
    }

    /**
     * The value of the option a boolean chooses: the first of `true` and `1`, or of `false`, `0`
     * and the empty value, that the options carry. The empty value is what `false` is as text, so
     * it stands for "no" where nothing else does. With none of them the answer is the word.
     *
     * @param  list<string>  $names  the values of the field's options
     */
    public static function option(bool $value, array $names): string
    {
        $carriers = $value ? ['true', '1'] : ['false', '0', ''];

        foreach ($carriers as $carrier) {
            if (in_array($carrier, $names, true)) {
                return $carrier;
            }
        }

        return $carriers[0];
    }

    /**
     * The values of a `select`'s options, those of its groups included.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<string>
     */
    public static function names(array $options): array
    {
        return array_column(self::choices($options), 0);
    }

    /**
     * Each option of the `options` prop as its value and whether it is disabled, those of its
     * groups included. A group is an array without a `label` key, as SelectOptions reads it.
     *
     * @param  array<array-key, mixed>  $options
     * @return list<array{string, bool}>
     */
    public static function choices(array $options): array
    {
        $choices = [];

        foreach ($options as $value => $label) {
            $group = is_array($label) && ! array_key_exists('label', $label) ? $label : [$value => $label];

            foreach ($group as $name => $option) {
                $choices[] = [(string) $name, is_array($option) && BooleanProp::from($option['disabled'] ?? false)];
            }
        }

        return $choices;
    }

    /**
     * The same for the options written into a `select`'s slot. The markup is parsed, so a text or a
     * comment that only mentions a value names no option. An option without a `value` gives its
     * text, as in a browser.
     *
     * @return list<array{string, bool}>
     */
    public static function slotChoices(Htmlable|string|null $slot): array
    {
        $html = $slot instanceof Htmlable ? $slot->toHtml() : (string) $slot;

        // Without the DOM extension there is nothing to parse with, and the binding stays as written.
        if (trim($html) === '' || ! class_exists(HTMLDocument::class)) {
            return [];
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><body><select>'.$html.'</select>', LIBXML_NOERROR, 'UTF-8');
        $choices = [];

        foreach ($document->querySelectorAll('option') as $option) {
            $choices[] = [
                $option->getAttribute('value') ?? trim((string) preg_replace('/[ \t\n\f\r]+/', ' ', (string) $option->textContent), ' '),
                $option->hasAttribute('disabled') || $option->closest('optgroup[disabled]') !== null,
            ];
        }

        return $choices;
    }

    /**
     * Whether a `select` or a segmented control reads its field as a boolean. An option has to be
     * named `true` or `false`, the texts Livewire writes a boolean as. Where an empty option can be
     * chosen and none is named `false`, the field stays as written: its empty value then arrives as
     * `false`, while `.boolean` reads it as no value, which a `bool` cannot hold.
     *
     * @param  list<array{string, bool}>  $choices  each option's value, and whether it is disabled
     */
    public static function reads(array $choices): bool
    {
        $names = array_column($choices, 0);

        return in_array('false', $names, true)
            || (in_array('true', $names, true) && ! in_array(['', false], $choices, true));
    }

    /**
     * Whether the choices set an empty one against words for "yes" only, as `''` and `on`. Such a
     * field arrives right as written, its empty value as `false` and the other as `true`, so there
     * is nothing to report. An empty choice that is disabled is a placeholder and counts for none.
     *
     * @param  list<array{string, bool}>  $choices  each option's value, and whether it is disabled
     */
    public static function emptyMeansNo(array $choices): bool
    {
        return in_array(['', false], $choices, true)
            && array_diff(array_column($choices, 0), ['', 'true', '1', 'yes', 'on']) === [];
    }

    /**
     * Log a field bound to a `bool` that offers no value which would arrive as one, on a strict
     * request only. A production page renders as written and says nothing.
     *
     * @param  list<string>  $names  the values the field offers
     * @param  list<string>  $fitting  the values that arrive right from this field
     */
    public static function report(string $context, string $key, ComponentAttributeBag $attributes, array $names, array $fitting, string $expected): void
    {
        if ($names === [] || array_intersect($names, $fitting) !== [] || ! StrictnessGate::isStrict() || ! self::binds($attributes)) {
            return;
        }

        StrictnessGate::warnOncePerView($context, "WireKit [{$context}]: Invalid {$key} \"".LogValue::quote(implode(', ', $names))."\". Expected {$expected}.");
    }
}
