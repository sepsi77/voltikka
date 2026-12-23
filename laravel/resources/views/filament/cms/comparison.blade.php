{{-- Two revisions: RevisionComparison::compare(), or null when a revision does not exist. --}}
@php
    use App\Filament\Cms\CmsLabels;

    $blockName = fn (array $block): string => CmsLabels::block($block['type']).' · '.$block['id'];
    $blocks = $comparison['blocks'] ?? [];
@endphp

@if ($comparison === null)
    <p>Valitse kaksi versiota.</p>
@elseif ($comparison['fields'] === [] && array_filter($blocks) === [])
    <p data-cms-comparison="same">Versioissa ei ole eroja.</p>
@else
    <div data-cms-comparison="changes" style="display:grid;gap:1.5rem">
        @foreach ($comparison['fields'] as $change)
            @include('filament.cms.change', ['name' => CmsLabels::field($change['field']), 'before' => $change['before'], 'after' => $change['after']])
        @endforeach

        @foreach ($blocks['changed'] as $block)
            @foreach ($block['fields'] as $change)
                @include('filament.cms.change', [
                    'name' => $blockName($block).' › '.CmsLabels::field($change['field'], $block['type']),
                    'before' => $change['before'],
                    'after' => $change['after'],
                ])
            @endforeach
        @endforeach

        @foreach ($blocks['added'] as $added)
            @include('filament.cms.change', ['name' => 'Lisätty lohko '.($added['index'] + 1).': '.$blockName($added['block']), 'before' => null, 'after' => $added['block']])
        @endforeach

        @foreach ($blocks['removed'] as $removed)
            @include('filament.cms.change', ['name' => 'Poistettu lohko '.($removed['index'] + 1).': '.$blockName($removed['block']), 'before' => $removed['block'], 'after' => null])
        @endforeach

        @if ($blocks['moved'] !== [])
            <div>
                <strong>Siirretyt lohkot</strong>
                <ul>
                    @foreach ($blocks['moved'] as $moved)
                        <li>{{ $moved['id'] }}: paikasta {{ $moved['from'] + 1 }} paikkaan {{ $moved['to'] + 1 }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif
