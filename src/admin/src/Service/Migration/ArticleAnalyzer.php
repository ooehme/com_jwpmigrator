<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration;

defined('_JEXEC') or die;

final class ArticleAnalyzer
{
    /** @var array<string, array<string, array{path: string, relative_path: string, resolved_by: string}>> */
    private array $resolutionMap = [];

    public function __construct(
        private ArticleRepository $articles,
        private MediaResolver $media
    ) {
    }

    /** @return array<string, mixed> */
    public function preview(): array
    {
        $this->resolutionMap = [];
        $rows = array_map(fn (array $article): array => $this->analyse($article), $this->articles->all());

        return [
            'generated_at' => gmdate('c'),
            'summary' => [
                'articles' => count($rows),
                'importable' => count(array_filter($rows, static fn (array $row): bool => $row['target_status'] !== 'skip')),
                'publish' => count(array_filter($rows, static fn (array $row): bool => $row['target_status'] === 'publish')),
                'draft' => count(array_filter($rows, static fn (array $row): bool => $row['target_status'] === 'draft')),
                'future' => count(array_filter($rows, static fn (array $row): bool => $row['target_status'] === 'future')),
                'skipped' => count(array_filter($rows, static fn (array $row): bool => $row['target_status'] === 'skip')),
                'covers_found' => count(array_filter($rows, static fn (array $row): bool => (bool) ($row['cover']['exists'] ?? false))),
                'covers_missing' => count(array_filter($rows, static fn (array $row): bool => !empty($row['cover']['reference']) && empty($row['cover']['exists']))),
                'articles_without_cover' => count(array_filter($rows, static fn (array $row): bool => empty($row['cover']['reference']))),
                'media_references' => array_sum(array_column(array_column($rows, 'media'), 'references')),
                'media_local' => array_sum(array_column(array_column($rows, 'media'), 'local')),
                'media_missing' => array_sum(array_column(array_column($rows, 'media'), 'missing')),
                'media_external' => array_sum(array_column(array_column($rows, 'media'), 'external')),
                'auto_resolved' => array_sum(array_column(array_column($rows, 'media'), 'auto_resolved')),
                'articles_with_warnings' => count(array_filter($rows, static fn (array $row): bool => $row['warnings'] !== [])),
            ],
            'articles' => $rows,
        ];
    }

    /** @return array<string, array<string, array{path: string, relative_path: string, resolved_by: string}>> */
    public function resolutionMap(): array
    {
        return $this->resolutionMap;
    }

    /** @return array{source: string, target: string} */
    public function state(array $article): array
    {
        $state = (int) ($article['state'] ?? 0);
        if ($state === -2) return ['source' => 'Papierkorb', 'target' => 'skip'];
        if ($state === 2) return ['source' => 'Archiviert', 'target' => 'draft'];
        if ($state !== 1) return ['source' => $state === 0 ? 'Unveröffentlicht' : 'Status ' . $state, 'target' => 'draft'];

        $publishUp = $this->validDate((string) ($article['publish_up'] ?? ''));
        $publishDown = $this->validDate((string) ($article['publish_down'] ?? ''));
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($publishUp !== null && new \DateTimeImmutable($publishUp, new \DateTimeZone('UTC')) > $now) {
            return ['source' => 'Geplant', 'target' => 'future'];
        }
        if ($publishDown !== null && new \DateTimeImmutable($publishDown, new \DateTimeZone('UTC')) <= $now) {
            return ['source' => 'Abgelaufen', 'target' => 'draft'];
        }

        return ['source' => 'Veröffentlicht', 'target' => 'publish'];
    }

    public function migrationDate(array $article): string
    {
        return $this->validDate((string) ($article['publish_up'] ?? ''))
            ?? $this->validDate((string) ($article['created'] ?? ''))
            ?? '';
    }

    /** @return array<string, mixed> */
    private function analyse(array $article): array
    {
        $articleId = (int) ($article['id'] ?? 0);
        $articleDate = $this->migrationDate($article);
        $state = $this->state($article);
        $cover = $this->media->featuredImage($article);
        $coverSources = [];
        foreach ($this->media->featuredImageCandidates($article) as $candidate) {
            $coverSources[$candidate['reference']] ??= $candidate['source'];
        }
        $references = array_values(array_unique(array_filter(
            array_merge($this->media->featuredImageReferences($article), $this->media->extractMediaReferences($article)),
            fn (string $reference): bool => $this->media->looksLikeMediaReference($reference)
        )));
        $local = $missing = $external = $autoResolved = 0;
        $coverFile = null;

        foreach ($references as $reference) {
            $host = strtolower((string) (parse_url($reference, PHP_URL_HOST) ?: ''));
            if ($host !== '' && !$this->media->looksLikeLocalMedia($reference)) {
                $external++;
                continue;
            }
            $file = $this->media->resolveLocalMedia($reference, $articleDate, true);
            if ($file === null) {
                $missing++;
                continue;
            }
            $local++;
            if (!in_array($file['resolved_by'], ['gespeicherter Pfad', 'Medienpfad'], true)) $autoResolved++;
            $this->resolutionMap[(string) $articleId][$reference] = $file;
            if ($coverFile === null && isset($coverSources[$reference])) {
                $cover = ['reference' => $reference, 'source' => $coverSources[$reference]];
                $coverFile = $file;
            }
        }

        $warnings = [];
        if ($cover['reference'] === '') $warnings[] = 'Kein Beitragsbild hinterlegt.';
        elseif ($coverFile === null) $warnings[] = 'Beitragsbild nicht gefunden: ' . $cover['reference'];
        if ($missing > ($cover['reference'] !== '' && $coverFile === null ? 1 : 0)) {
            $warnings[] = $missing . ' weitere lokale Mediendatei(en) fehlen.';
        }
        if ($state['target'] === 'skip') $warnings[] = 'Beitrag liegt im Papierkorb und wird übersprungen.';

        return [
            'id' => $articleId,
            'title' => (string) ($article['title'] ?? ''),
            'alias' => (string) ($article['alias'] ?? ''),
            'source_status' => $state['source'],
            'target_status' => $state['target'],
            'date' => $articleDate,
            'category' => (string) ($article['category_title'] ?? ''),
            'cover' => [
                'reference' => $cover['reference'],
                'source' => $cover['source'],
                'exists' => $coverFile !== null,
                'path' => $coverFile['relative_path'] ?? null,
                'resolved_by' => $coverFile['resolved_by'] ?? null,
            ],
            'media' => [
                'references' => count($references),
                'local' => $local,
                'missing' => $missing,
                'external' => $external,
                'auto_resolved' => $autoResolved,
            ],
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function validDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) return null;
        try {
            new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            return $value;
        } catch (\Throwable $error) {
            return null;
        }
    }
}
