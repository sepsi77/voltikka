{{-- JSON_HEX_TAG: a text with </script> must not end the element. --}}
@props([
    'schemas' => [],
])

@foreach ($schemas as $schema)
    @if (!empty($schema))
        <script type="application/ld+json">
            {!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_PRETTY_PRINT) !!}
        </script>
    @endif
@endforeach
