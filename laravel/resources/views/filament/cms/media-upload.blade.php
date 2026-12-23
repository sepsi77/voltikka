{{-- A plain form: its values come back from the controller with the errors. The file must be chosen again. --}}
@php
    use App\Filament\Cms\CmsLabels;
    use App\Services\Cms\Media\AssetMetadata;
@endphp

<form method="POST" action="{{ route('filament.admin.cms-media-upload') }}" enctype="multipart/form-data" style="display:grid;gap:1.5rem;max-width:40rem">
    @csrf

    <div>
        <label for="cms-file" style="font-weight:500">Tiedosto</label>
        <input id="cms-file" type="file" name="file" accept="image/jpeg,image/png,image/webp" required aria-describedby="cms-file-help" style="display:block;margin-top:.5rem">
        <p id="cms-file-help" style="font-size:.875rem;opacity:.75;margin-top:.5rem">
            JPEG, PNG tai WebP, enintään {{ $maxMegabytes }} Mt. Jakokuvaksi kelpaa vain kuva, jonka koko on vähintään 1200 × 630.
        </p>
        @error('file')
            <p role="alert" class="fi-fo-field-wrp-error-message">{{ $message }}</p>
        @enderror
    </div>

    @foreach (AssetMetadata::fields() as $name => $field)
        <div>
            <label for="cms-{{ $name }}" style="font-weight:500">{{ CmsLabels::field($name, 'media') }}{{ $field->required ? ' *' : '' }}</label>
            <x-filament::input.wrapper :valid="! $errors->has($name)" style="margin-top:.5rem">
                <x-filament::input type="text" :id="'cms-'.$name" :name="$name" :value="old($name)" :required="$field->required" />
            </x-filament::input.wrapper>
            <p style="font-size:.875rem;opacity:.75;margin-top:.5rem">{{ CmsLabels::hint($name, 'media', $field->note) }}</p>
            @error($name)
                <p role="alert" class="fi-fo-field-wrp-error-message">{{ $message }}</p>
            @enderror
        </div>
    @endforeach

    <div>
        <x-filament::button type="submit">Lisää kirjastoon</x-filament::button>
    </div>
</form>
