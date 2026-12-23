{{-- One publish or unpublish: Impact::toArray(). The panel has no Tailwind build of its own, so the layout is inline. --}}
@php
    use App\Filament\Cms\CmsLabels;
    use App\Filament\Resources\CmsContents\CmsContentResource;

    $actions = ['publish' => 'Julkaistaan', 'update' => 'Päivitetään', 'move' => 'Osoite muuttuu', 'unpublish' => 'Poistetaan julkaisusta'];
    $cell = 'padding:.5rem 1rem .5rem 0;text-align:left;vertical-align:top;overflow-wrap:anywhere';
@endphp

@foreach (['blockers' => ['Esteet', 'danger'], 'notices' => ['Huomaa', 'warning']] as $key => [$heading, $color])
    @if ($impact[$key] !== [])
        <x-filament::callout :color="$color" :heading="$heading" style="margin-bottom:1rem">
            <x-slot name="description">
                <ul data-cms-impact="{{ $key }}">
                    @foreach ($impact[$key] as $finding)
                        <li>
                            {{ $finding['message'] }}
                            @foreach ($finding['ids'] as $id)
                                <a href="{{ CmsContentResource::getUrl('edit', ['record' => $id]) }}" style="text-decoration:underline">{{ $id }}</a>{{ $loop->last ? '' : ', ' }}
                            @endforeach
                        </li>
                    @endforeach
                </ul>
            </x-slot>
        </x-filament::callout>
    @endif
@endforeach

@if ($impact['changes'] !== [])
    <div style="overflow-x:auto">
        <table data-cms-impact="changes" style="width:100%;font-size:.875rem">
            <thead>
                <tr>
                    @foreach (['Sisältö', 'Muutos', 'Osoite nyt', 'Uusi osoite', 'Uudelleenohjaus'] as $heading)
                        <th scope="col" style="{{ $cell }};font-weight:600">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($impact['changes'] as $change)
                    <tr style="border-top:1px solid rgb(128 128 128 / .3)">
                        <td style="{{ $cell }}">{{ $change['title'] }} ({{ mb_strtolower(CmsLabels::TYPES[$change['type']]) }})</td>
                        <td style="{{ $cell }}">{{ $actions[$change['action']] ?? $change['action'] }}</td>
                        <td style="{{ $cell }}">{{ $change['old_path'] ?? '–' }}</td>
                        <td style="{{ $cell }}">{{ $change['new_path'] ?? '404' }}</td>
                        <td style="{{ $cell }}">{{ implode(', ', $change['new_aliases']) ?: '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
