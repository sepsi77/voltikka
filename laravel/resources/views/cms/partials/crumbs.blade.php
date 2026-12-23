<nav class="vk-crumbs" aria-label="Breadcrumb">
    <ol>
        <li><a href="/" class="vk-focus">Etusivu</a></li>
        @foreach ($crumbs as $crumb)
            <li aria-hidden="true">/</li>
            <li>@if ($crumb['url'])<a href="{{ $crumb['url'] }}" class="vk-focus">{{ $crumb['title'] }}</a>@else{{ $crumb['title'] }}@endif</li>
        @endforeach
        <li aria-hidden="true">/</li>
        <li aria-current="page">{{ $current }}</li>
    </ol>
</nav>
