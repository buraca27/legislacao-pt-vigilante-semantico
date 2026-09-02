<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        .meta { color: #6b7280; font-size: 10px; margin-bottom: 20px; }
        h2, h3, h4, h5, h6 { margin-top: 16px; margin-bottom: 6px; }
        p { line-height: 1.5; }
    </style>
</head>
<body>
    <h1>{{ $publicacao->titulo }}</h1>
    <p class="meta">{{ $publicacao->eli_id }} · publicado em {{ $publicacao->data_publicacao->toDateString() }}</p>
    {!! $corpoHtml !!}
</body>
</html>
