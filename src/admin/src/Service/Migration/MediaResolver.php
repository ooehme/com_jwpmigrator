<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Service\Migration;

defined('_JEXEC') or die;

final class MediaResolver
{
    private const MEDIA_EXTENSIONS = [
        'avif', 'bmp', 'gif', 'ico', 'jpeg', 'jpg', 'jpe', 'png', 'svg', 'tif', 'tiff', 'webp',
        'aac', 'flac', 'm4a', 'mp3', 'oga', 'ogg', 'wav',
        'avi', 'm4v', 'mov', 'mp4', 'mpeg', 'mpg', 'ogv', 'webm', 'wmv',
        'csv', 'doc', 'docx', 'epub', 'odg', 'odp', 'ods', 'odt', 'pdf', 'ppt', 'pptx',
        'rtf', 'txt', 'xls', 'xlsx', 'xml', 'zip',
    ];

    private string $siteRoot;
    private string $siteHost;
    private string $siteBasePath;
    /** @var array<string, array<int, string>> */
    private array $recursiveMediaIndex = [];
    private bool $recursiveMediaIndexBuilt = false;

    public function __construct(string $siteRoot, string $siteUrl)
    {
        $this->siteRoot = rtrim((string) realpath($siteRoot), DIRECTORY_SEPARATOR);
        $this->siteHost = strtolower((string) (parse_url($siteUrl, PHP_URL_HOST) ?: ''));
        $this->siteBasePath = trim((string) parse_url($siteUrl, PHP_URL_PATH), '/');
    }

    /** @return array<int, string> */
    public function extractMediaReferences(array $article): array
    {
        $references = [];
        foreach ([(string) ($article['introtext'] ?? ''), (string) ($article['fulltext'] ?? ''), (string) ($article['images'] ?? '')] as $value) {
            if ($value === '') continue;

            preg_match_all('/(?:src|href|poster|data-src|data-lazy-src)\s*=\s*(["\'])(.*?)\1/is', $value, $quoted);
            foreach ($quoted[2] ?? [] as $match) $references[] = $match;

            preg_match_all('/(?:src|href|poster|data-src|data-lazy-src)\s*=\s*([^\s"\'=<>`]+)/is', $value, $unquoted);
            foreach ($unquoted[1] ?? [] as $match) $references[] = $match;

            preg_match_all('/(?:srcset|data-srcset)\s*=\s*(["\'])(.*?)\1/is', $value, $srcsets);
            foreach ($srcsets[2] ?? [] as $srcset) {
                foreach (explode(',', $srcset) as $candidate) {
                    $references[] = preg_split('/\s+/', trim($candidate))[0] ?? '';
                }
            }

            preg_match_all('/url\(\s*(["\']?)(.*?)\1\s*\)/is', $value, $cssUrls);
            foreach ($cssUrls[2] ?? [] as $match) $references[] = $match;

            $decoded = json_decode($value, true);
            if (is_array($decoded)) $this->collectJsonStrings($decoded, $references);
        }

        return array_values(array_unique(array_filter(array_map('trim', $references))));
    }

    /** @return array<int, string> */
    public function featuredImageReferences(array $article): array
    {
        return array_values(array_unique(array_column($this->featuredImageCandidates($article), 'reference')));
    }

    /** @return array<int, array{reference: string, source: string}> */
    public function featuredImageCandidates(array $article): array
    {
        $images = json_decode((string) ($article['images'] ?? ''), true);
        $images = is_array($images) ? $images : [];
        $candidates = [
            ['reference' => trim((string) ($images['image_fulltext'] ?? '')), 'source' => 'Joomla-Hauptbild'],
            ['reference' => trim((string) ($images['image_intro'] ?? '')), 'source' => 'Joomla-Einleitungsbild'],
            ['reference' => $this->firstInlineImage($article), 'source' => 'Erstes Bild im Inhalt'],
        ];

        return array_values(array_filter($candidates, static fn (array $candidate): bool => $candidate['reference'] !== ''));
    }

    /** @return array{reference: string, source: string} */
    public function featuredImage(array $article): array
    {
        foreach ($this->featuredImageCandidates($article) as $candidate) return $candidate;

        return ['reference' => '', 'source' => 'Kein Bild'];
    }

    /** @return array{path: string, relative_path: string, resolved_by: string}|null */
    public function resolveLocalMedia(string $original, string $articleDate = '', bool $recursive = true): ?array
    {
        $decoded = trim(html_entity_decode($original, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($decoded === '') return null;

        $host = strtolower((string) (parse_url($decoded, PHP_URL_HOST) ?: ''));
        if ($host !== '' && ($this->siteHost === '' || $host !== $this->siteHost)) return null;

        $urlPath = parse_url($decoded, PHP_URL_PATH);
        if (!is_string($urlPath)) $urlPath = preg_split('/[?#]/', $decoded)[0] ?? '';
        $relativePath = ltrim(str_replace('\\', '/', rawurldecode($urlPath)), '/');
        if ($this->siteBasePath !== '' && str_starts_with($relativePath, $this->siteBasePath . '/')) {
            $relativePath = substr($relativePath, strlen($this->siteBasePath) + 1);
        }
        while (str_starts_with($relativePath, './') || str_starts_with($relativePath, '../')) {
            $relativePath = substr($relativePath, strpos($relativePath, '/') + 1);
        }

        $fragmentPath = '';
        if (preg_match('#\#joomlaImage://[^/]+/(.*?)(?:\?.*)?$#i', $decoded, $fragment)) {
            $fragmentPath = ltrim(str_replace('\\', '/', rawurldecode((string) $fragment[1])), '/');
        }
        $basename = basename($fragmentPath !== '' ? $fragmentPath : $relativePath);
        if (!in_array(strtolower(pathinfo($basename, PATHINFO_EXTENSION)), self::MEDIA_EXTENSIONS, true)) return null;

        $candidates = [
            [$this->siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath), 'gespeicherter Pfad'],
        ];
        $mediaRelative = preg_replace('#^images/#i', '', $relativePath);
        if (is_string($mediaRelative) && $mediaRelative !== '') {
            $candidates[] = [$this->siteRoot . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $mediaRelative), 'Medienpfad'];
        }
        if ($fragmentPath !== '') {
            $candidates[] = [$this->siteRoot . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $fragmentPath), 'Joomla-Bildreferenz'];
        }
        $validDate = $this->validJoomlaDate($articleDate);
        if ($validDate !== null && $basename !== '') {
            $date = new \DateTimeImmutable($validDate, new \DateTimeZone('UTC'));
            $candidates[] = [
                $this->siteRoot . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR
                    . $date->format('Y/m/d') . DIRECTORY_SEPARATOR . $basename,
                'Beitragsdatum',
            ];
        }

        foreach ($candidates as [$candidate, $resolvedBy]) {
            $resolved = $this->validateStoredFile($candidate, $resolvedBy);
            if ($resolved !== null) return $resolved;
        }

        if ($recursive && $basename !== '') {
            $this->buildRecursiveMediaIndex();
            $matches = $this->recursiveMediaIndex[strtolower($basename)] ?? [];
            if (count($matches) === 1) return $this->validateStoredFile($matches[0], 'eindeutige Dateinamenssuche');
        }

        return null;
    }

    /** @return array{path: string, relative_path: string, resolved_by: string}|null */
    public function validateStoredFile(string $candidate, string $resolvedBy): ?array
    {
        $realPath = realpath($candidate);
        if ($realPath === false || !is_file($realPath)) return null;
        if (!str_starts_with(strtolower($realPath), strtolower($this->siteRoot . DIRECTORY_SEPARATOR))) return null;

        return [
            'path' => $realPath,
            'relative_path' => str_replace(DIRECTORY_SEPARATOR, '/', substr($realPath, strlen($this->siteRoot) + 1)),
            'resolved_by' => $resolvedBy,
        ];
    }

    public function looksLikeLocalMedia(string $reference): bool
    {
        $host = strtolower((string) (parse_url($reference, PHP_URL_HOST) ?: ''));
        if ($host !== '' && ($this->siteHost === '' || $host !== $this->siteHost)) return false;

        return $this->looksLikeMediaReference($reference);
    }

    public function looksLikeMediaReference(string $reference): bool
    {
        $decoded = trim(html_entity_decode($reference, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($decoded === '' || preg_match('/^(?:data:|blob:|javascript:|mailto:|tel:|#(?!joomlaImage:))/i', $decoded)) return false;

        $path = (string) (parse_url($decoded, PHP_URL_PATH) ?: preg_split('/[?#]/', $decoded)[0]);
        if (preg_match('#\#joomlaImage://[^/]+/(.*?)(?:\?.*)?$#i', $decoded, $match)) $path = (string) $match[1];

        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::MEDIA_EXTENSIONS, true);
    }

    /** @param mixed $value @param array<int, string> $references */
    private function collectJsonStrings($value, array &$references): void
    {
        if (is_string($value)) {
            $references[] = $value;
            return;
        }
        if (is_array($value)) {
            foreach ($value as $child) $this->collectJsonStrings($child, $references);
        }
    }

    private function firstInlineImage(array $article): string
    {
        $html = (string) ($article['introtext'] ?? '') . "\n" . (string) ($article['fulltext'] ?? '');
        if (!preg_match('/<img\b[^>]*\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/is', $html, $match)) return '';
        foreach (array_slice($match, 1) as $candidate) {
            if ((string) $candidate !== '') {
                return trim(html_entity_decode((string) $candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        return '';
    }

    private function buildRecursiveMediaIndex(): void
    {
        if ($this->recursiveMediaIndexBuilt) return;
        $this->recursiveMediaIndexBuilt = true;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->siteRoot, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($iterator as $file) {
                if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->isLink()) continue;
                if (!in_array(strtolower($file->getExtension()), self::MEDIA_EXTENSIONS, true)) continue;
                $key = strtolower($file->getBasename());
                if (count($this->recursiveMediaIndex[$key] ?? []) < 20) $this->recursiveMediaIndex[$key][] = $file->getPathname();
            }
        } catch (\Throwable $error) {
            // Nicht lesbare Unterordner verhindern die Vorschau nicht.
        }
    }

    private function validJoomlaDate(string $value): ?string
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
