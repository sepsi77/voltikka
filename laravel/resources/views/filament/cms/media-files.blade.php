{{-- The files of one image (AssetView), whether the public can open them, and the contents that use it. --}}
@php
    use App\Filament\Cms\CmsLabels;
    use App\Filament\Resources\CmsContents\CmsContentResource;

    $file = fn (array $variant, array $query = []): string => route('filament.admin.cms-media-file', [$asset['id'], $variant['name'], ...$query]);
@endphp

<div style="display:grid;gap:1.5rem">
    <img src="{{ $file($asset['variants'][0]) }}" alt="{{ $asset['alt'] }}" style="max-width:100%;max-height:28rem;border-radius:.5rem">

    <dl style="display:grid;grid-template-columns:max-content 1fr;gap:.25rem 1rem;font-size:.875rem">
        <dt>Tunnus</dt><dd>{{ $asset['id'] }}</dd>
        <dt>Näkyvyys</dt><dd>{{ $isPublic ? 'Julkinen' : 'Yksityinen: mikään julkaistu sisältö ei käytä kuvaa' }}</dd>
        @if ($createdBy !== null)
            <dt>Lisännyt</dt><dd>{{ $createdBy }}</dd>
            <dt>Tekstejä muuttanut</dt><dd>{{ $updatedBy }}</dd>
        @endif
    </dl>

    <div>
        <strong>Lataa tiedosto</strong>
        <ul>
            @foreach ($asset['variants'] as $variant)
                <li>
                    <a href="{{ $file($variant, ['download' => 1]) }}" style="text-decoration:underline">{{ $variant['name'] }}</a>:
                    {{ $variant['width'] }} × {{ $variant['height'] }}, {{ $variant['mime'] }}, {{ number_format($variant['bytes'] / 1024, 0, ',', ' ') }} kt
                </li>
            @endforeach
        </ul>
    </div>

    <div>
        <strong>Käyttö</strong>
        @if ($uses === [])
            <p>Mikään sisältö ei käytä kuvaa.</p>
        @else
            <ul>
                @foreach ($uses as $use)
                    <li>
                        <a href="{{ CmsContentResource::getUrl('edit', ['record' => $use['id']]) }}" style="text-decoration:underline">{{ $use['title'] }}</a>
                        ({{ mb_strtolower(CmsLabels::TYPES[$use['type']]) }}, {{ implode(' ja ', array_filter([$use['working'] ? 'uusin versio' : null, $use['published'] ? 'julkaistu versio' : null])) }})
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
