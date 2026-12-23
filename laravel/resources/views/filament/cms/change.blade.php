{{-- One changed value of a comparison, old beside new. A list or a block shows its data as JSON. --}}
@php
    $text = fn (mixed $value): string => match (true) {
        $value === null || $value === [] => '–',
        is_bool($value) => $value ? 'Kyllä' : 'Ei',
        is_array($value) => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        default => (string) $value,
    };
@endphp

<div>
    <strong>{{ $name }}</strong>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(16rem,1fr));gap:1rem;margin-top:.25rem">
        @foreach (['Vanha' => $before, 'Uusi' => $after] as $side => $value)
            <div style="border:1px solid rgb(128 128 128 / .3);border-radius:.5rem;padding:.5rem .75rem;min-width:0">
                <div style="font-size:.75rem;opacity:.7">{{ $side }}</div>
                <div style="white-space:pre-wrap;overflow-wrap:anywhere;font-size:.875rem">{{ $text($value) }}</div>
            </div>
        @endforeach
    </div>
</div>
