<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Service;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;
use OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration\ArticleAnalyzer;
use OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration\ArticleRepository;
use OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration\MediaResolver;
use OliverOehme\Component\Jwpmigrator\Administrator\Service\WordPress\WordPressClient;

final class WordPressApiService
{
    private const JOB_PREFIX = 'jwpmigrator-api-';
    private const JOB_MAX_AGE = 86400;

    private WordPressClient $wordpress;
    private ArticleRepository $articles;
    private MediaResolver $media;
    private ArticleAnalyzer $analyzer;
    private string $temporaryRoot;

    public function __construct(
        DatabaseInterface $db,
        string $siteRoot,
        string $temporaryRoot,
        string $siteUrl,
        string $wordpressUrl,
        string $username,
        string $applicationPassword,
        bool $allowCertificateNameMismatch = false
    ) {
        $this->wordpress = new WordPressClient(
            $wordpressUrl,
            $username,
            $applicationPassword,
            $allowCertificateNameMismatch
        );
        $this->articles = new ArticleRepository($db);
        $this->media = new MediaResolver($siteRoot, $siteUrl);
        $this->analyzer = new ArticleAnalyzer($this->articles, $this->media);
        $this->temporaryRoot = $this->selectTemporaryRoot($temporaryRoot);
    }

    /** @return array<int, array{id: int, name: string, slug: string}> */
    public function listAuthors(): array
    {
        return $this->wordpress->listAuthors();
    }

    /** @return array<string, mixed>|null */
    public function findActiveJob(int $ownerId): ?array
    {
        foreach ($this->jobPathsByNewest() as $path) {
            $handle = $this->openShared($path);
            if ($handle === null) continue;

            try {
                $state = $this->readState($handle);
                $this->validateState($state, $ownerId);
                $total = count($state['article_ids']);
                $completed = (int) $state['cursor'];
                if ($completed >= $total) continue;

                $token = $this->tokenFromPath($path);
                if ($token === null) continue;

                return [
                    'job' => $token,
                    'total' => $total,
                    'completed' => $completed,
                    'author_id' => (int) ($state['author_id'] ?? 0),
                    'last_error' => $state['last_error'] ?? null,
                ];
            } catch (\Throwable $error) {
                continue;
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function findRecentCompletedJob(int $ownerId): ?array
    {
        foreach ($this->jobPathsByNewest() as $path) {
            $handle = $this->openShared($path);
            if ($handle === null) continue;

            try {
                $state = $this->readState($handle);
                $this->validateState($state, $ownerId);
                $total = count($state['article_ids']);
                if ((int) $state['cursor'] < $total) continue;
                $items = $this->skippedItems($state);

                return [
                    'total' => $total,
                    'completed' => (int) $state['cursor'],
                    'skipped_count' => count($items),
                    'skipped_items' => $items,
                ];
            } catch (\Throwable $error) {
                continue;
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function previewArticles(): array
    {
        return $this->analyzer->preview();
    }

    /** @return array{job: string, total: int, completed: int, author: array<string, mixed>} */
    public function startJob(int $ownerId, int $authorId): array
    {
        $author = $this->wordpress->getAuthor($authorId);
        $preview = $this->analyzer->preview();
        $ids = array_values(array_map(
            static fn (array $article): int => (int) $article['id'],
            array_filter($preview['articles'], static fn (array $article): bool => $article['target_status'] !== 'skip')
        ));
        $token = bin2hex(random_bytes(24));
        $path = $this->jobPath($token);
        $state = [
            'version' => 1,
            'owner_id' => $ownerId,
            'api_root' => $this->wordpress->apiRoot(),
            'author_id' => $authorId,
            'allow_certificate_name_mismatch' => $this->wordpress->allowsCertificateNameMismatch(),
            'article_ids' => $ids,
            'cursor' => 0,
            'media_map' => [],
            'post_map' => [],
            'resolution_map' => $this->analyzer->resolutionMap(),
            'errors' => [],
            'skipped' => [],
            'created_at' => time(),
            'updated_at' => time(),
            'last_result' => null,
            'last_error' => null,
        ];

        $this->cleanupOldJobs();
        $handle = @fopen($path, 'x+b');
        if ($handle === false) throw new \RuntimeException('Der Transferauftrag konnte nicht angelegt werden.');
        try {
            $this->writeState($handle, $state);
            @chmod($path, 0600);
        } finally {
            fclose($handle);
        }

        return ['job' => $token, 'total' => count($ids), 'completed' => 0, 'author' => $author];
    }

    /** @return array<string, mixed> */
    public function transferNext(string $token, int $ownerId): array
    {
        $path = $this->jobPath($token);
        $handle = @fopen($path, 'r+b');
        if ($handle === false) throw new \RuntimeException('Der Transferauftrag wurde nicht gefunden oder ist abgelaufen.');
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new \RuntimeException('Der Transferauftrag ist bereits beschäftigt.');
        }

        try {
            $state = $this->readState($handle);
            $this->validateState($state, $ownerId);
            foreach (['post_map', 'resolution_map', 'errors', 'skipped'] as $key) {
                $state[$key] = is_array($state[$key] ?? null) ? $state[$key] : [];
            }
            $total = count($state['article_ids']);
            $cursor = (int) $state['cursor'];
            if ($cursor >= $total) return $this->progressResponse($state, true);

            $articleId = (int) $state['article_ids'][$cursor];
            try {
                $article = $this->articles->find($articleId);
                if ($this->analyzer->state($article)['target'] === 'skip') {
                    $state['skipped'][(string) $articleId] = [
                        'article_id' => $articleId,
                        'title' => (string) ($article['title'] ?? ''),
                        'reason' => 'Papierkorb',
                    ];
                    $result = [
                        'joomla_id' => $articleId,
                        'title' => (string) ($article['title'] ?? ''),
                        'skipped' => true,
                        'reason' => 'Papierkorb',
                        'warnings' => [],
                    ];
                } else {
                    $result = $this->transferArticle(
                        $article,
                        $state['media_map'],
                        $state['post_map'],
                        $state['resolution_map'],
                        (int) $state['author_id']
                    );
                }

                $state['cursor'] = $cursor + 1;
                $state['last_result'] = $result;
                $state['last_error'] = null;
                $state['updated_at'] = time();
                $this->writeState($handle, $state);
            } catch (\Throwable $error) {
                $state['last_error'] = ['article_id' => $articleId, 'message' => $error->getMessage()];
                $state['updated_at'] = time();
                $this->writeState($handle, $state);
                throw $error;
            }

            return $this->progressResponse($state, (int) $state['cursor'] >= $total, $result);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** @return array<string, mixed> */
    public function skipCurrent(string $token, int $ownerId): array
    {
        $path = $this->jobPath($token);
        $handle = @fopen($path, 'r+b');
        if ($handle === false) throw new \RuntimeException('Der Transferauftrag wurde nicht gefunden oder ist abgelaufen.');
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new \RuntimeException('Der Transferauftrag ist bereits beschäftigt.');
        }

        try {
            $state = $this->readState($handle);
            $this->validateState($state, $ownerId);
            $state['errors'] = is_array($state['errors'] ?? null) ? $state['errors'] : [];
            $state['skipped'] = is_array($state['skipped'] ?? null) ? $state['skipped'] : [];
            $total = count($state['article_ids']);
            $cursor = (int) $state['cursor'];
            if ($cursor >= $total) return $this->progressResponse($state, true) + ['skipped' => null];

            $articleId = (int) $state['article_ids'][$cursor];
            $error = $state['last_error'] ?? ['article_id' => $articleId, 'message' => 'Manuell übersprungen.'];
            $state['errors'][(string) $articleId] = $error;
            try {
                $title = (string) ($this->articles->find($articleId)['title'] ?? '');
            } catch (\Throwable $ignored) {
                $title = '(nicht mehr vorhanden)';
            }
            $state['skipped'][(string) $articleId] = [
                'article_id' => $articleId,
                'title' => $title,
                'reason' => (string) ($error['message'] ?? 'Manuell übersprungen.'),
            ];
            $state['cursor'] = $cursor + 1;
            $state['last_error'] = null;
            $state['updated_at'] = time();
            $this->writeState($handle, $state);

            return $this->progressResponse($state, (int) $state['cursor'] >= $total)
                + ['skipped' => ['article_id' => $articleId]];
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param array<string, array{id: int, url: string}> $mediaMap
     * @param array<string, array{id: int}> $postMap
     * @param array<string, array<string, array{path: string, relative_path: string, resolved_by: string}>> $resolutionMap
     * @return array<string, mixed>
     */
    private function transferArticle(
        array $article,
        array &$mediaMap,
        array &$postMap,
        array $resolutionMap,
        int $authorId
    ): array {
        $intro = (string) ($article['introtext'] ?? '');
        $full = (string) ($article['fulltext'] ?? '');
        $content = $intro . ($intro !== '' && $full !== '' ? "\n<!--more-->\n" : '') . $full;
        $references = $this->media->extractMediaReferences($article);
        $featured = $this->media->featuredImageReferences($article);
        $articleDate = $this->analyzer->migrationDate($article);
        $articleId = (int) ($article['id'] ?? 0);
        $uploaded = $reused = $featuredId = 0;
        $warnings = [];

        foreach ($featured as $original) {
            $file = $this->resolveTransferMedia($original, $articleId, $articleDate, $resolutionMap);
            if ($file === null) {
                if ($this->media->looksLikeLocalMedia($original)) $warnings[] = 'Beitragsbild nicht gefunden: ' . $original;
                continue;
            }
            $key = hash('sha256', strtolower($file['relative_path']));
            if (!isset($mediaMap[$key])) {
                $mediaMap[$key] = $this->wordpress->uploadMedia($file['path'], $file['relative_path'], $authorId);
                $uploaded++;
            }
            $featuredId = (int) $mediaMap[$key]['id'];
            break;
        }

        foreach ($references as $original) {
            $file = $this->resolveTransferMedia($original, $articleId, $articleDate, $resolutionMap);
            if ($file === null) {
                if ($this->media->looksLikeLocalMedia($original)) $warnings[] = 'Nicht gefunden: ' . $original;
                continue;
            }
            $key = hash('sha256', strtolower($file['relative_path']));
            if (!isset($mediaMap[$key])) {
                $mediaMap[$key] = $this->wordpress->uploadMedia($file['path'], $file['relative_path'], $authorId);
                $uploaded++;
            } else {
                $reused++;
            }
            $content = str_replace($original, $mediaMap[$key]['url'], $content);
        }

        $status = $this->analyzer->state($article)['target'];
        $payload = [
            'title' => (string) ($article['title'] ?? ''),
            'content' => $content,
            'author' => $authorId,
            'status' => $status,
        ];
        $alias = trim((string) ($article['alias'] ?? ''));
        if ($alias !== '' && $status !== 'draft') $payload['slug'] = $alias;
        $dateGmt = $this->wordpressDate($articleDate);
        if ($dateGmt !== null) $payload['date_gmt'] = $dateGmt;
        $excerpt = trim((string) ($article['metadesc'] ?? ''));
        if ($excerpt !== '') $payload['excerpt'] = $excerpt;

        try {
            $post = $this->wordpress->savePost($payload, (int) ($postMap[(string) $articleId]['id'] ?? 0));
        } catch (\Throwable $error) {
            throw new \RuntimeException(
                'Joomla-Beitrag #' . $articleId . ' („' . (string) ($article['title'] ?? '') . '“): ' . $error->getMessage(),
                0,
                $error
            );
        }
        $postMap[(string) $articleId] = ['id' => (int) $post['id']];

        if ($featuredId > 0) {
            try {
                $post = $this->wordpress->assignFeaturedMedia((int) $post['id'], $featuredId);
            } catch (\Throwable $error) {
                $warnings[] = 'Beitragsbild konnte nicht zugewiesen werden: ' . $error->getMessage();
            }
        }

        return [
            'joomla_id' => $articleId,
            'title' => (string) ($article['title'] ?? ''),
            'wordpress_id' => (int) $post['id'],
            'wordpress_url' => (string) ($post['link'] ?? ''),
            'media_uploaded' => $uploaded,
            'media_reused' => $reused,
            'warnings' => array_slice(array_values(array_unique($warnings)), 0, 20),
        ];
    }

    /** @return array{path: string, relative_path: string, resolved_by: string}|null */
    private function resolveTransferMedia(string $original, int $articleId, string $articleDate, array $resolutionMap): ?array
    {
        $stored = $resolutionMap[(string) $articleId][$original] ?? null;
        if (is_array($stored) && !empty($stored['path'])) {
            $resolved = $this->media->validateStoredFile((string) $stored['path'], (string) ($stored['resolved_by'] ?? 'Vorschau'));
            if ($resolved !== null) return $resolved;
        }

        return $this->media->resolveLocalMedia($original, $articleDate, true);
    }

    /** @return array<string, mixed> */
    private function progressResponse(array $state, bool $done, ?array $result = null): array
    {
        $items = $this->skippedItems($state);

        return [
            'done' => $done,
            'total' => count($state['article_ids']),
            'completed' => (int) $state['cursor'],
            'result' => $result ?? ($state['last_result'] ?? null),
            'errors' => count(is_array($state['errors'] ?? null) ? $state['errors'] : []),
            'skipped_count' => count($items),
            'skipped_items' => $items,
        ];
    }

    /** @param array<string, mixed> $state @return array<int, array{article_id: int, title: string, reason: string}> */
    private function skippedItems(array $state): array
    {
        $items = [];
        foreach (is_array($state['skipped'] ?? null) ? $state['skipped'] : [] as $entry) {
            if (!is_array($entry) || (int) ($entry['article_id'] ?? 0) < 1) continue;
            $id = (int) $entry['article_id'];
            $items[$id] = [
                'article_id' => $id,
                'title' => (string) ($entry['title'] ?? ''),
                'reason' => (string) ($entry['reason'] ?? 'Übersprungen'),
            ];
        }
        foreach (is_array($state['errors'] ?? null) ? $state['errors'] : [] as $entry) {
            if (!is_array($entry) || (int) ($entry['article_id'] ?? 0) < 1) continue;
            $id = (int) $entry['article_id'];
            $items[$id] ??= [
                'article_id' => $id,
                'title' => '',
                'reason' => (string) ($entry['message'] ?? 'Fehlerhaft übersprungen'),
            ];
        }
        foreach ($items as $id => &$item) {
            if ($item['title'] !== '') continue;
            try {
                $item['title'] = (string) ($this->articles->find((int) $id)['title'] ?? '');
            } catch (\Throwable $ignored) {
                $item['title'] = '(nicht mehr vorhanden)';
            }
        }
        unset($item);
        ksort($items, SORT_NUMERIC);

        return array_values($items);
    }

    /** @return array<int, string> */
    private function jobPathsByNewest(): array
    {
        $paths = glob($this->temporaryRoot . DIRECTORY_SEPARATOR . self::JOB_PREFIX . '*.json') ?: [];
        usort($paths, static fn (string $left, string $right): int => (int) filemtime($right) <=> (int) filemtime($left));

        return $paths;
    }

    /** @return resource|null */
    private function openShared(string $path)
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false || !flock($handle, LOCK_SH)) {
            if (is_resource($handle)) fclose($handle);
            return null;
        }

        return $handle;
    }

    private function tokenFromPath(string $path): ?string
    {
        $token = substr(basename($path), strlen(self::JOB_PREFIX), -5);

        return preg_match('/^[a-f0-9]{48}$/', $token) ? $token : null;
    }

    /** @param resource $handle @return array<string, mixed> */
    private function readState($handle): array
    {
        rewind($handle);
        $state = json_decode((string) stream_get_contents($handle), true);
        if (!is_array($state)) throw new \RuntimeException('Der Transferauftrag ist beschädigt.');

        return $state;
    }

    /** @param resource $handle @param array<string, mixed> $state */
    private function writeState($handle, array $state): void
    {
        $json = $this->encodeJson($state);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $json) !== strlen($json)) {
            throw new \RuntimeException('Der Transferfortschritt konnte nicht gespeichert werden.');
        }
        fflush($handle);
    }

    /** @param array<string, mixed> $state */
    private function validateState(array $state, int $ownerId): void
    {
        if ((int) ($state['version'] ?? 0) !== 1
            || (int) ($state['owner_id'] ?? 0) !== $ownerId
            || (string) ($state['api_root'] ?? '') !== $this->wordpress->apiRoot()
            || (bool) ($state['allow_certificate_name_mismatch'] ?? false) !== $this->wordpress->allowsCertificateNameMismatch()
            || !isset($state['article_ids'], $state['cursor'], $state['media_map'])
            || !is_array($state['article_ids'])
            || !is_array($state['media_map'])) {
            throw new \RuntimeException('Der Transferauftrag passt nicht zu dieser Sitzung oder WordPress-Adresse.');
        }
    }

    private function jobPath(string $token): string
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) throw new \InvalidArgumentException('Ungültiger Transferauftrag.');

        return $this->temporaryRoot . DIRECTORY_SEPARATOR . self::JOB_PREFIX . $token . '.json';
    }

    private function cleanupOldJobs(): void
    {
        $threshold = time() - self::JOB_MAX_AGE;
        foreach ($this->jobPathsByNewest() as $path) {
            if (is_file($path) && (int) filemtime($path) < $threshold) @unlink($path);
        }
    }

    private function selectTemporaryRoot(string $configured): string
    {
        $configured = rtrim($configured, DIRECTORY_SEPARATOR);
        if ($configured !== '' && is_dir($configured) && is_writable($configured)) return $configured;

        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR);
    }

    private function wordpressDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || str_starts_with($value, '0000-00-00')) return null;
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s');
        } catch (\Throwable $error) {
            return null;
        }
    }

    /** @param mixed $value */
    private function encodeJson($value): string
    {
        return json_encode(
            $value,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );
    }
}
