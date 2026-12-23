{{--
    Layout of a private preview (App\Services\Cms\Rendering\PreviewRenderer). It loads nothing: no
    analytics, consent banner, web fonts, Livewire or player, and the policy below makes the browser
    refuse any request that a block would add by mistake. Styles and scripts are inline.
--}}
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="utf-8">
    <meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Esikatselu: {{ $title }}</title>
    {{ app(\App\Support\PageAssets::class)->load('resources/css/app.css') }}
    <style>
        .cms-preview { padding: 14px 0; border-bottom: 2px solid var(--color-ink); background: var(--color-night); color: #fff; font-size: 14px; line-height: 21px; }
        .cms-preview strong { font-weight: 800; }
        .cms-preview dl { margin-top: 8px; }
        .cms-preview dl > div { display: flex; flex-wrap: wrap; gap: 0 8px; }
        .cms-preview dt { font-weight: 700; }
        a[data-private-preview]::after { content: " (yksityinen esikatselu)"; font-weight: 400; color: var(--color-warning-ink); }
    </style>
</head>
<body class="font-sans antialiased bg-ground text-ink-body">
    <header class="cms-preview">
        <div class="vk-wrap">
            <p><strong>Yksityinen esikatselu</strong>, {{ $typeName }}, versio {{ $revision }}, {{ $isPublic ? 'julkaistu' : 'ei julkaistu' }}.@if ($isLive) Esikatselu on luotu {{ now('Europe/Helsinki')->format('j.n.Y \k\l\o G.i') }}. Hintaluvut ja kuvaajat ovat samat kuin sivustolla sillä hetkellä.@endif</p>
            <dl>
                <div><dt>Otsikko hakutuloksessa:</dt><dd>{{ $title }}</dd></div>
                <div><dt>Kuvaus hakutuloksessa:</dt><dd>{{ $metaDescription }}</dd></div>
            </dl>
        </div>
    </header>
    <main class="overflow-x-clip">
        {!! \App\Services\Cms\Rendering\PreviewRenderer::selfContained((string) $slot) !!}
    </main>
    @stack('scripts')
</body>
</html>
