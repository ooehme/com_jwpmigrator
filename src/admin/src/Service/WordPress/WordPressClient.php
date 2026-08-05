<?php

namespace OliverOehme\Component\Jwpmigrator\Administrator\Service\WordPress;

defined('_JEXEC') or die;

use Joomla\CMS\Http\HttpFactory;

final class WordPressClient
{
    private string $apiRoot;
    private string $username;
    private string $applicationPassword;
    private bool $allowCertificateNameMismatch;

    public function __construct(
        string $wordpressUrl,
        string $username,
        string $applicationPassword,
        bool $allowCertificateNameMismatch = false
    ) {
        $this->apiRoot = $this->normalizeApiRoot($wordpressUrl);
        $this->username = trim($username);
        $this->applicationPassword = (string) preg_replace('/\s+/', '', trim($applicationPassword));
        $this->allowCertificateNameMismatch = $allowCertificateNameMismatch;

        if ($this->username === '' || $this->applicationPassword === '') {
            throw new \InvalidArgumentException('WordPress-Benutzername und Anwendungspasswort sind erforderlich.');
        }
    }

    public function apiRoot(): string
    {
        return $this->apiRoot;
    }

    public function allowsCertificateNameMismatch(): bool
    {
        return $this->allowCertificateNameMismatch;
    }

    /** @return array<int, array{id: int, name: string, slug: string}> */
    public function listAuthors(): array
    {
        $authors = [];
        $current = $this->requestJson(
            'GET',
            $this->endpoint('users/me', ['context' => 'edit', '_fields' => 'id,name,slug'])
        );

        if (!is_array($current) || (int) ($current['id'] ?? 0) < 1) {
            throw new \RuntimeException('Das WordPress-Anwendungspasswort konnte keinem Benutzer zugeordnet werden.');
        }

        $authors[(int) $current['id']] = [
            'id' => (int) $current['id'],
            'name' => (string) ($current['name'] ?? ''),
            'slug' => (string) ($current['slug'] ?? ''),
        ];

        for ($offset = 0; $offset < 10000; $offset += 100) {
            $batch = $this->requestJson('GET', $this->endpoint('users', [
                'per_page' => 100,
                'offset' => $offset,
                'orderby' => 'name',
                'order' => 'asc',
                '_fields' => 'id,name,slug',
            ]));

            if (!is_array($batch)) {
                throw new \RuntimeException('WordPress hat keine gültige Autorenliste geliefert.');
            }

            foreach ($batch as $author) {
                if (!is_array($author) || (int) ($author['id'] ?? 0) < 1) {
                    continue;
                }
                $authors[(int) $author['id']] = [
                    'id' => (int) $author['id'],
                    'name' => (string) ($author['name'] ?? ''),
                    'slug' => (string) ($author['slug'] ?? ''),
                ];
            }

            if (count($batch) < 100) {
                break;
            }
        }

        $authors = array_values($authors);
        usort($authors, static fn (array $left, array $right): int => strcasecmp($left['name'], $right['name']));

        return $authors;
    }

    /** @return array{id: int, name: string, slug: string} */
    public function getAuthor(int $authorId): array
    {
        if ($authorId < 1) {
            throw new \InvalidArgumentException('Bitte einen WordPress-Autor auswählen.');
        }

        $author = $this->requestJson('GET', $this->endpoint('users/' . $authorId, ['_fields' => 'id,name,slug']));
        if (!is_array($author) || (int) ($author['id'] ?? 0) !== $authorId) {
            throw new \RuntimeException('Der ausgewählte WordPress-Autor ist nicht verfügbar.');
        }

        return [
            'id' => $authorId,
            'name' => (string) ($author['name'] ?? ''),
            'slug' => (string) ($author['slug'] ?? ''),
        ];
    }

    /** @return array<string, mixed> */
    public function savePost(array $payload, int $postId = 0): array
    {
        $post = $this->requestJson(
            'POST',
            $this->endpoint($postId > 0 ? 'posts/' . $postId : 'posts'),
            $this->encodeJson($payload),
            ['Content-Type' => 'application/json; charset=utf-8']
        );

        if (!is_array($post) || (int) ($post['id'] ?? 0) < 1) {
            throw new \RuntimeException('WordPress hat den Beitrag nicht bestätigt.');
        }

        return $post;
    }

    /** @return array<string, mixed> */
    public function assignFeaturedMedia(int $postId, int $mediaId): array
    {
        $post = $this->requestJson(
            'POST',
            $this->endpoint('posts/' . $postId),
            $this->encodeJson(['featured_media' => $mediaId]),
            ['Content-Type' => 'application/json; charset=utf-8']
        );

        if (!is_array($post) || (int) ($post['id'] ?? 0) !== $postId) {
            throw new \RuntimeException('WordPress hat die Beitragsbild-Zuweisung nicht bestätigt.');
        }

        return $post;
    }

    /** @return array{id: int, url: string} */
    public function uploadMedia(string $path, string $relativePath, int $authorId): array
    {
        $body = @file_get_contents($path);
        if ($body === false) {
            throw new \RuntimeException('Mediendatei konnte nicht gelesen werden: ' . $relativePath);
        }

        $mimeType = function_exists('mime_content_type') ? (mime_content_type($path) ?: '') : '';
        $media = $this->requestJson(
            'POST',
            $this->endpoint('media', ['author' => $authorId]),
            $body,
            [
                'Content-Type' => $mimeType !== '' ? $mimeType : 'application/octet-stream',
                'Content-Disposition' => 'attachment; filename="' . $this->safeUploadFilename(basename($relativePath)) . '"',
                'Content-Length' => (string) strlen($body),
            ],
            120
        );

        if (!is_array($media) || (int) ($media['id'] ?? 0) < 1 || empty($media['source_url'])) {
            throw new \RuntimeException('WordPress hat den Medien-Upload nicht bestätigt: ' . $relativePath);
        }

        return ['id' => (int) $media['id'], 'url' => (string) $media['source_url']];
    }

    /** @param array<string, string> $extraHeaders @return mixed */
    private function requestJson(
        string $method,
        string $url,
        ?string $body = null,
        array $extraHeaders = [],
        int $timeout = 60
    ) {
        $headers = array_merge([
            'Accept' => 'application/json',
            'Authorization' => 'Basic ' . base64_encode($this->username . ':' . $this->applicationPassword),
        ], $extraHeaders);

        try {
            $options = ['follow_location' => false];
            $adapters = ['curl', 'stream'];
            if ($this->allowCertificateNameMismatch) {
                if (!function_exists('curl_version') || !defined('CURLOPT_SSL_VERIFYHOST')) {
                    throw new \RuntimeException('Die Zertifikatsausnahme benötigt die PHP-cURL-Erweiterung.');
                }
                $options['transport.curl'] = [CURLOPT_SSL_VERIFYHOST => 0];
                $adapters = ['curl'];
            }

            $http = HttpFactory::getHttp($options, $adapters);
            $response = match (strtoupper($method)) {
                'GET' => $http->get($url, $headers, $timeout),
                'POST' => $http->post($url, $body, $headers, $timeout),
                default => throw new \InvalidArgumentException('Nicht unterstützte HTTP-Methode: ' . $method),
            };
        } catch (\Throwable $error) {
            throw new \RuntimeException('WordPress ist nicht erreichbar: ' . $error->getMessage(), 0, $error);
        }

        $responseBody = (string) ($response->body ?? '');
        $status = (int) ($response->code ?? 0);
        $decoded = $responseBody !== '' ? json_decode($responseBody, true) : null;

        if ($status < 200 || $status >= 300) {
            $message = is_array($decoded) ? trim(strip_tags((string) ($decoded['message'] ?? ''))) : '';
            if ($message === '' && $responseBody !== '') {
                $message = trim((string) preg_replace('/\s+/', ' ', strip_tags($responseBody)));
            }
            if ($message === '') {
                $message = 'HTTP ' . $status;
            }
            if ($status === 401) {
                $message .= ' Browser-Anmeldungen gelten nicht für API-Aufrufe; benötigt werden Benutzername und Anwendungspasswort.';
            }

            throw new \RuntimeException('WordPress-API (HTTP ' . $status . '): ' . mb_substr($message, 0, 500));
        }

        if ($responseBody !== '' && json_last_error() !== JSON_ERROR_NONE) {
            throw new \RuntimeException('WordPress hat eine ungültige JSON-Antwort geliefert.');
        }

        return $decoded;
    }

    private function normalizeApiRoot(string $wordpressUrl): string
    {
        $url = rtrim(trim($wordpressUrl), '/');
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            throw new \InvalidArgumentException('Die WordPress-Adresse muss eine vollständige HTTPS-URL sein.');
        }
        if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('Die WordPress-Adresse ist ungültig.');
        }

        $this->assertPublicHost((string) $parts['host']);
        if (isset($parts['query'])) {
            parse_str((string) $parts['query'], $query);
            if (count($query) !== 1 || !isset($query['rest_route']) || !is_string($query['rest_route'])) {
                throw new \InvalidArgumentException('Die WordPress-Adresse enthält nicht unterstützte URL-Parameter.');
            }
            $route = '/' . trim($query['rest_route'], '/');
            if ($route !== '/' && rtrim($route, '/') !== '/wp/v2') {
                throw new \InvalidArgumentException('Als REST-Route sind nur / oder /wp/v2 erlaubt.');
            }

            return rtrim((string) preg_replace('/\?.*$/', '', $url), '/') . '?rest_route=/wp/v2';
        }
        if (preg_match('#/wp-json/wp/v2$#i', $url)) return $url;
        if (preg_match('#/wp-json$#i', $url)) return $url . '/wp/v2';

        return $url . '/wp-json/wp/v2';
    }

    /** @param array<string, scalar> $query */
    private function endpoint(string $resource, array $query = []): string
    {
        $resource = ltrim($resource, '/');
        if (str_contains($this->apiRoot, '?rest_route=')) {
            $baseUrl = strstr($this->apiRoot, '?', true);
            return $baseUrl . '?' . http_build_query(
                array_merge(['rest_route' => '/wp/v2/' . $resource], $query),
                '',
                '&',
                PHP_QUERY_RFC3986
            );
        }
        $url = $this->apiRoot . '/' . $resource;

        return $query === [] ? $url : $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private function assertPublicHost(string $host): void
    {
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (!filter_var($host, FILTER_VALIDATE_IP) && function_exists('dns_get_record')) {
            foreach (dns_get_record($host, DNS_AAAA) ?: [] as $record) {
                if (!empty($record['ipv6'])) $addresses[] = $record['ipv6'];
            }
        }
        if ($addresses === []) {
            throw new \InvalidArgumentException('Der Hostname der WordPress-Adresse konnte nicht aufgelöst werden.');
        }
        foreach (array_unique($addresses) as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new \InvalidArgumentException('Private oder reservierte WordPress-Zieladressen sind nicht erlaubt.');
            }
        }
    }

    private function safeUploadFilename(string $filename): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $stem = trim((string) preg_replace('/[^A-Za-z0-9._-]+/u', '-', pathinfo($filename, PATHINFO_FILENAME)), '-.');
        if ($stem === '') $stem = 'joomla-media';

        return $extension !== '' ? $stem . '.' . $extension : $stem;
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
