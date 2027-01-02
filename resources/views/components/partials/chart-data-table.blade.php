{{-- optimistic-ui: n/a — presentational
     Not a component but an @include of `chart`, which renders its data with it; it holds no
     control and no state. --}}
{{-- A chart's data as a table (Charts\ChartDataTable): one row per label, named by a row header,
     one column per dataset, named by a column header, and the chart's name as the caption, so a
     screen reader that reaches the table on its own knows which chart it belongs to. The corner
     cell is a plain cell: a header cell with no words is an empty name. The cells carry no classes:
     `.wk-chart-table` in the stylesheet draws them, so a cell writes only its text however many
     points the chart holds. They keep the compact inline padding there, as a chart's table stands
     in the width of its chart: a week of seven series fits a chart in half a card, and only a table
     its data makes wider than its frame scrolls there. --}}
<table data-wk-prose-skip class="wk-chart-table w-full border-collapse text-[length:var(--text-wk-sm)] text-[color:var(--color-wk-text)]">
    {{-- Held at the start edge, as the chart's links are: hidden text there cannot reach past the
         far edge of the frame that scrolls a wide table, the only edge at which it would widen the
         page. --}}
    <caption data-wk-prose-skip class="sr-only start-0">{{ $wkCaption }}</caption>
    <thead data-wk-prose-skip>
        <tr data-wk-prose-skip>
            <td></td>
            @foreach ($wkTable['columns'] as $wkColumn)
                <th scope="col">{{ $wkColumn }}</th>
            @endforeach
        </tr>
    </thead>
    {{-- A long table's body stays empty here: the browser writes its rows from the text beside the
         table (`wirekitChartRows`), and `wire:ignore` keeps a Livewire update from taking them away
         again. The two bodies carry different keys, so an update that turns a long table into a short
         one, or back, puts the other body in place rather than updating this one. --}}
    @wirekitLast($wkRowsInTheBrowser ?? false)
        <tbody data-wk-prose-skip wire:ignore {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-chart-rows-in-the-browser') }}></tbody>
    @else
        <tbody data-wk-prose-skip {{ \Pushery\WireKit\Support\MorphKey::attribute('wk-chart-rows') }}>
            @foreach ($wkTable['rows'] as $wkRow)
                <tr data-wk-prose-skip>
                    <th scope="row">{{ $wkRow['label'] }}</th>
                    @foreach ($wkRow['cells'] as $wkCell)
                        <td>{{ $wkCell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    @endwirekitLast
</table>
