{{-- A plain form, as media-upload: the files must be chosen again after an error. --}}
@php
    use App\Services\Cms\Reviews\BundleValidator;
@endphp

<form method="POST" action="{{ route('filament.admin.cms-review-import') }}" enctype="multipart/form-data" style="display:grid;gap:1.5rem;max-width:40rem">
    @csrf
    <p>
        Kuvioiden tiedot, jotka market-review/tools/site_payloads.py kirjoittaa, ja katsauksen avainluvut CSV-tiedostona.
        Tuonti ei muuta julkisia sivuja: valitse aineisto sen jälkeen katsauksen lomakkeella.
    </p>

    <div>
        <label for="cms-month" style="font-weight:500">Katsauksen kuukausi *</label>
        <x-filament::input.wrapper :valid="! $errors->has('month')" style="margin-top:.5rem">
            <x-filament::input type="text" id="cms-month" name="month" :value="old('month')" placeholder="2026-12" required />
        </x-filament::input.wrapper>
        @error('month')
            <p role="alert" class="fi-fo-field-wrp-error-message">{{ $message }}</p>
        @enderror
    </div>

    @foreach (BundleValidator::FILES as $number => $name)
        <div>
            <label for="cms-file-{{ $number }}" style="font-weight:500">{{ $name }} *</label>
            <input id="cms-file-{{ $number }}" type="file" name="files[{{ $number }}]" accept="{{ str_ends_with($name, '.csv') ? '.csv' : '.json' }}" required style="display:block;margin-top:.5rem">
            @foreach ($errors->get("files.{$name}*") as $path => $messages)
                <p role="alert" class="fi-fo-field-wrp-error-message">{{ ltrim(substr($path, strlen("files.{$name}")), '.') }} {{ implode(' ', $messages) }}</p>
            @endforeach
        </div>
    @endforeach

    <div>
        <x-filament::button type="submit">Tuo aineisto</x-filament::button>
    </div>
</form>
