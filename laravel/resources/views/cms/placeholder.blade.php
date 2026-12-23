{{-- Placeholder of the public CMS pages until the rendering slice of VOL-62 replaces it. --}}
<!DOCTYPE html>
<html lang="fi">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex">
    <title>{{ $title }} | Voltikka</title>
</head>
<body>
    <h1>{{ $title }}</h1>
    @foreach ($lists as $name => $contents)
        <ul data-list="{{ $name }}">
            @foreach ($contents as $content)
                <li><a href="{{ $content->currentPath() }}">{{ $content->publishedRevision->document['title'] }}</a></li>
            @endforeach
        </ul>
    @endforeach
</body>
</html>
