@use('App\Services\Cms\Rendering\TableCells')
@if ($block['style'] === 'compare')
    <div class="mr-table-wrap">
        <table class="mr-compare">
            @isset($block['caption'])
                <caption class="sr-only">{{ $block['caption'] }}</caption>
            @endisset
            <thead>
                <tr>
                    @foreach ($block['headers'] as $header)
                        @php($column = TableCells::contractColumn($header))
                        <th scope="col" class="{{ $column === null ? 'mr-caps' : "mr-compare-head mr-compare-head--{$column}" }}">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach (TableCells::compare($block, $context) as $row)
                    <tr @class(['mr-compare-total' => $row['total']])>
                        @foreach ($row['cells'] as $index => $cell)
                            @if ($index === 0)
                                <th scope="row">{{ $cell['main'] }}@if ($cell['small']) <span>{{ $cell['small'] }}</span>@endif</th>
                            @elseif (TableCells::contractColumn($block['headers'][$index]) === null)
                                <td @class(['mr-diff', 'mr-diff--'.$cell['tone'] => $cell['tone']])>{{ $cell['main'] }}@if ($cell['small']) {{ $cell['small'] }}@endif</td>
                            @else
                                <td><span class="mr-num">{{ $cell['main'] }}</span>@if ($cell['small']) <span>{{ $cell['small'] }}</span>@endif</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@elseif ($block['style'] === 'factors')
    <div class="mr-table-wrap">
        <table class="mr-factors">
            @isset($block['caption'])
                <caption class="sr-only">{{ $block['caption'] }}</caption>
            @endisset
            <thead>
                <tr>
                    @foreach ($block['headers'] as $header)
                        <th scope="col">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($block['rows'] as $row)
                    <tr>
                        @foreach ($row as $index => $cell)
                            @if ($index === 0)
                                <th scope="row">{{ $context->inline($cell) }}</th>
                            @elseif ($index === 1)
                                @php($effect = TableCells::effect($cell))
                                <td @class(['mr-effect', 'mr-effect--'.$effect => $effect])>{{ $context->inline($cell) }}</td>
                            @else
                                <td>{{ $context->inline($cell) }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    @php($classes = TableCells::columnClasses($block))
    <div class="vk-lr-table-wrap">
        <table class="vk-lr-table">
            @isset($block['caption'])
                <caption class="cms-caption">{{ $block['caption'] }}</caption>
            @endisset
            <thead>
                <tr>
                    @foreach ($block['headers'] as $index => $header)
                        <th scope="col" class="{{ $classes[$index] }}">{{ $header }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($block['rows'] as $row)
                    <tr>
                        @foreach ($row as $index => $cell)
                            @if ($index === 0)
                                <th scope="row" class="{{ $classes[0] }}">{{ $context->inline($cell) }}</th>
                            @else
                                <td class="{{ $classes[$index] }}">{{ $context->inline($cell) }}</td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
