<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        .meta { color: #6b7280; font-size: 10px; margin-bottom: 20px; }
        .alteracao { margin-bottom: 24px; page-break-inside: avoid; }
        .alteracao h2 { font-size: 12px; margin-bottom: 2px; }
        .alterador { color: #6b7280; font-size: 10px; margin-bottom: 8px; }
        .coluna { width: 48%; display: inline-block; vertical-align: top; font-size: 10px; line-height: 1.4; }
        .coluna.antes { margin-right: 2%; }
        .coluna h4 { font-size: 10px; color: #6b7280; margin-bottom: 4px; }
        .vazio { color: #9ca3af; font-style: italic; }
    </style>
</head>
<body>
    <h1>{{ $publicacao->titulo }} — histórico de alterações</h1>
    <p class="meta">{{ $publicacao->eli_id }}</p>

    @if ($alteracoes->isEmpty())
        <p class="vazio">Não há alterações registadas para esta lei.</p>
    @endif

    @foreach ($alteracoes as $alteracao)
        <div class="alteracao">
            <h2>Alteração de {{ $alteracao->data_alteracao->toDateString() }}</h2>
            @if ($alteracao->diploma_alterador_eli_id)
                <p class="alterador">Diploma alterador (atribuição automática, pode estar incorreta): {{ $alteracao->diploma_alterador_eli_id }}</p>
            @endif
            <div class="coluna antes">
                <h4>Antes</h4>
                <div>{!! nl2br(e($alteracao->versao_anterior_texto ?? '')) ?: '<span class="vazio">(sem texto anterior)</span>' !!}</div>
            </div>
            <div class="coluna">
                <h4>Depois</h4>
                <div>{!! nl2br(e($alteracao->versao_nova_texto ?? '')) ?: '<span class="vazio">(sem texto)</span>' !!}</div>
            </div>
        </div>
    @endforeach
</body>
</html>
