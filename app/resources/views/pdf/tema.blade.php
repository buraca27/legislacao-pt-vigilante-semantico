<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        .meta { color: #6b7280; font-size: 10px; margin-bottom: 8px; }
        .aviso { background: #fef3c7; color: #92400e; padding: 8px; border-radius: 4px; margin-bottom: 16px; font-size: 10px; }
        .lei { margin-bottom: 20px; page-break-inside: avoid; border-bottom: 1px solid #e5e7eb; padding-bottom: 12px; }
        .lei h2 { font-size: 13px; margin-bottom: 2px; }
        .lei .info { color: #6b7280; font-size: 10px; margin-bottom: 6px; }
        .lei .corpo { font-size: 10px; line-height: 1.4; }
        .lei .truncado { color: #6b7280; font-style: italic; }
    </style>
</head>
<body>
    <h1>Legislação — {{ $termo !== '' ? "pesquisa \"{$termo}\"" : 'exportação por tema' }}</h1>
    <p class="meta">
        {{ $publicacoes->count() }} publicaç{{ $publicacoes->count() === 1 ? 'ão' : 'ões' }}
        @if ($tipo !== '') · tipo: {{ $tipo }} @endif
    </p>

    @if ($total > $limite)
        <div class="aviso">
            Esta pesquisa encontrou {{ $total }} publicações — só as primeiras {{ $limite }} (por relevância) estão incluídas neste PDF, para não gerar um ficheiro com milhares de páginas. Refina a pesquisa para reduzir o número de resultados se precisares de todas.
        </div>
    @endif

    @foreach ($publicacoes as $publicacao)
        @php
            $foiTruncado = mb_strlen($publicacao->texto_completo) > $limiteCaracteresPorLei;
            $corpo = $foiTruncado
                ? \Illuminate\Support\Str::limit($publicacao->texto_completo, $limiteCaracteresPorLei, '')
                : $publicacao->texto_completo;
        @endphp
        <div class="lei">
            <h2>{{ $publicacao->titulo }}</h2>
            <p class="info">{{ $publicacao->eli_id }} · {{ $publicacao->tipo }} · publicado em {{ $publicacao->data_publicacao->toDateString() }}</p>
            <div class="corpo">{!! \Illuminate\Support\Str::markdown($corpo) !!}</div>
            @if ($foiTruncado)
                <p class="truncado">— texto truncado; consulta a página da lei ou exporta-a individualmente para o texto completo —</p>
            @endif
        </div>
    @endforeach
</body>
</html>
