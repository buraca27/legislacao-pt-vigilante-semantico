<?php

namespace App\Services\LegalizePt;

use Carbon\CarbonImmutable;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Representa os metadados + corpo de um ficheiro .md do legalize-pt, já
 * validados. Ver exemplo real do formato em:
 * https://github.com/legalize-dev/legalize-pt/blob/main/pt/DRE-DL-111-A-2017.md
 *
 * Campos obrigatórios no frontmatter (confirmados a partir de ficheiros
 * reais do repositório, não assumidos): identifier, rank, publication_date,
 * title. `dr_number` e `department` existem mas não são usados por este
 * sistema.
 */
final class PublicacaoFrontmatter
{
    private function __construct(
        public readonly string $eliId,
        public readonly string $tipo,
        public readonly CarbonImmutable $dataPublicacao,
        public readonly string $titulo,
        public readonly string $corpo,
        public readonly string $serie,
    ) {}

    public static function fromRawFile(string $raw, string $origemPath): self
    {
        if (! str_starts_with(ltrim($raw), '---')) {
            throw new FrontmatterParseException("Ficheiro sem bloco frontmatter YAML: {$origemPath}");
        }

        // O frontmatter está delimitado por duas linhas "---". Usa PREG_DOTALL
        // via modificador 's' para o corpo poder conter novas linhas.
        if (! preg_match('/^---\s*\n(.*?)\n---\s*\n(.*)$/s', ltrim($raw), $matches)) {
            throw new FrontmatterParseException("Bloco frontmatter malformado (delimitadores '---' em falta ou incompletos): {$origemPath}");
        }

        [, $yamlBlock, $body] = $matches;

        try {
            $data = Yaml::parse($yamlBlock);
        } catch (ParseException $e) {
            throw new FrontmatterParseException("YAML inválido no frontmatter de {$origemPath}: {$e->getMessage()}", previous: $e);
        }

        if (! is_array($data)) {
            throw new FrontmatterParseException("Frontmatter de {$origemPath} não é um mapa YAML válido.");
        }

        foreach (['identifier', 'rank', 'publication_date', 'title'] as $required) {
            if (empty($data[$required])) {
                throw new FrontmatterParseException("Campo obrigatório '{$required}' em falta no frontmatter de {$origemPath}.");
            }
        }

        try {
            $dataPublicacao = CarbonImmutable::createFromFormat('Y-m-d', (string) $data['publication_date']);
        } catch (\Throwable $e) {
            throw new FrontmatterParseException(
                "Data de publicação inválida ('{$data['publication_date']}') em {$origemPath}: {$e->getMessage()}",
                previous: $e
            );
        }

        if ($dataPublicacao === false) {
            throw new FrontmatterParseException("Data de publicação inválida ('{$data['publication_date']}') em {$origemPath}.");
        }

        $body = trim($body);
        if ($body === '') {
            throw new FrontmatterParseException("Corpo do documento vazio em {$origemPath}.");
        }

        return new self(
            eliId: (string) $data['identifier'],
            tipo: (string) $data['rank'],
            dataPublicacao: $dataPublicacao,
            titulo: (string) $data['title'],
            corpo: $body,
            // 'series' não é um campo obrigatório documentado (nem sempre
            // presente em ficheiros mais antigos) — 'I' como omissão é
            // seguro porque é de longe a série mais comum no repositório
            // real (~90% numa amostra de 800 ficheiros; o resto é quase
            // todo Série II). Antes, este valor era sempre descartado e
            // fixado a 'I' em IngerirLegislacao.php, mesmo para os
            // ficheiros que já traziam "series: II" no frontmatter — bug
            // real corrigido aqui (ver README).
            serie: isset($data['series']) ? (string) $data['series'] : 'I',
        );
    }
}
