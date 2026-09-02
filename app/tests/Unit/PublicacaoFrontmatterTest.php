<?php

use App\Services\LegalizePt\FrontmatterParseException;
use App\Services\LegalizePt\PublicacaoFrontmatter;

test('parseia com sucesso um ficheiro com todos os metadados obrigatórios', function () {
    $raw = <<<'MD'
        ---
        title: "Decreto-Lei n.º 111-A/2017"
        identifier: "DRE-DL-111-A-2017"
        country: "pt"
        rank: "decreto-lei"
        publication_date: "2017-08-31"
        last_updated: "1900-01-01"
        status: "in_force"
        source: "https://dre.pt/application/conteudo/108086598"
        department: "Planeamento e das Infraestruturas"
        official_number: "111-A/2017"
        dr_number: "168/2017"
        ---
        # Decreto-Lei n.º 111-A/2017

        Texto do diploma.
        MD;

    $resultado = PublicacaoFrontmatter::fromRawFile($raw, 'pt/DRE-DL-111-A-2017.md');

    expect($resultado->eliId)->toBe('DRE-DL-111-A-2017');
    expect($resultado->tipo)->toBe('decreto-lei');
    expect($resultado->titulo)->toBe('Decreto-Lei n.º 111-A/2017');
    expect($resultado->dataPublicacao->toDateString())->toBe('2017-08-31');
    expect($resultado->corpo)->toContain('Texto do diploma.');
    expect($resultado->serie)->toBe('I');
});

test('lê a série real do frontmatter quando presente, em vez de assumir sempre "I"', function () {
    $raw = <<<'MD'
        ---
        title: "Portaria n.º 761/2005 (2.ª série)"
        identifier: "DRE-2005-761-3089750"
        rank: "portaria"
        publication_date: "2005-07-20"
        series: "II"
        ---
        # Portaria n.º 761/2005 (2.ª série)

        Texto do diploma.
        MD;

    $resultado = PublicacaoFrontmatter::fromRawFile($raw, 'pt/DRE-2005-761-3089750.md');

    expect($resultado->serie)->toBe('II');
});

test('falha com uma mensagem clara quando falta o campo identifier', function () {
    $raw = <<<'MD'
        ---
        title: "Decreto-Lei sem identificador"
        rank: "decreto-lei"
        publication_date: "2024-01-01"
        ---
        Texto.
        MD;

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/sem-id.md'))
        ->toThrow(FrontmatterParseException::class, "Campo obrigatório 'identifier' em falta");
});

test('falha quando falta o campo rank', function () {
    $raw = <<<'MD'
        ---
        title: "Sem rank"
        identifier: "DRE-X-1-2024"
        publication_date: "2024-01-01"
        ---
        Texto.
        MD;

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/sem-rank.md'))
        ->toThrow(FrontmatterParseException::class, "Campo obrigatório 'rank' em falta");
});

test('falha quando não há bloco frontmatter nenhum', function () {
    $raw = "# Só Markdown, sem frontmatter\n\nTexto qualquer.";

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/sem-frontmatter.md'))
        ->toThrow(FrontmatterParseException::class);
});

test('falha quando a data de publicação é inválida', function () {
    $raw = <<<'MD'
        ---
        title: "Data inválida"
        identifier: "DRE-X-2-2024"
        rank: "decreto-lei"
        publication_date: "31 de fevereiro de 2024"
        ---
        Texto.
        MD;

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/data-invalida.md'))
        ->toThrow(FrontmatterParseException::class);
});

test('falha quando o YAML do frontmatter é sintaticamente inválido', function () {
    $raw = <<<'MD'
        ---
        title: "Aspas por fechar
        identifier: "DRE-X-3-2024"
        ---
        Texto.
        MD;

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/yaml-invalido.md'))
        ->toThrow(FrontmatterParseException::class);
});

test('falha quando o corpo do documento está vazio', function () {
    $raw = <<<'MD'
        ---
        title: "Sem corpo"
        identifier: "DRE-X-4-2024"
        rank: "decreto-lei"
        publication_date: "2024-01-01"
        ---

        MD;

    expect(fn () => PublicacaoFrontmatter::fromRawFile($raw, 'pt/sem-corpo.md'))
        ->toThrow(FrontmatterParseException::class, 'Corpo do documento vazio');
});
