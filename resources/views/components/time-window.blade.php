{{-- optimistic-ui: n/a — presentational
     Renders no interactive element, so there is no action whose result could be
     shown early. --}}
{{-- A window of time: "from: …" over "until: …", or one side alone, each moment a `<time>` with its
     instant in `datetime`. Whether a moment has passed is put in its title when it is pointed at, by
     one listener for the page (resources/js/utils/time-window-hints.js), in the two words the window
     carries.

     A list that writes its rows from parts calls Support\TimeWindow::html(), which writes this
     markup without a component for every row. The classes below are that class's BASE_CLASSES and
     MOMENT_CLASSES, written out here because Tailwind reads them here. The moments come from
     TimeWindow::lines() rather than a loop in this view, which Livewire would mark in the output,
     and the markup stands on one line, so that both write the same bytes. --}}
@props([
    'from' => null,
    'until' => null,
    'format' => null,
    'timezone' => null,
    'scope' => null,
])

@php
    // Dev-only — flags unknown props in debug (silent in prod). Declared list
    // auto-derived from this component's @props.
    \Pushery\WireKit\WireKit::warnUnknownProps('time-window', $attributes->getAttributes());

    $lines = \Pushery\WireKit\Support\TimeWindow::lines($from, $until, $format, $timezone, \Pushery\WireKit\WireKit::resolveClasses('time-window', 'moment', 'block whitespace-nowrap', $scope));
@endphp
<span data-wk-time-window data-wk-past="{{ __('wirekit::In the past') }}" data-wk-future="{{ __('wirekit::In the future') }}" {{ $attributes->class(\Pushery\WireKit\Support\UtilityClasses::yieldToCaller($attributes, [\Pushery\WireKit\WireKit::resolveClasses('time-window', 'base', 'block', $scope)])) }}>{{ $lines }}</span>