<?php

declare(strict_types=1);

namespace Jwpmigrator\Build;

use RuntimeException;
use ZipArchive;

final class PackageValidator
{
    public function validate(string $packagePath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($packagePath) !== true) throw new RuntimeException('Package cannot be opened.');

        try {
            $manifestData = $zip->getFromName('jwpmigrator.xml');
            if ($manifestData === false) throw new RuntimeException('Manifest is not located at the ZIP root.');
            $manifest = simplexml_load_string($manifestData);
            if ($manifest === false || (string) $manifest['type'] !== 'component') {
                throw new RuntimeException('Manifest is not a valid component manifest.');
            }
            if ((string) $manifest->name !== 'com_jwpmigrator') throw new RuntimeException('Unexpected component name.');

            $adminFiles = $manifest->administration->files;
            $base = rtrim((string) $adminFiles['folder'], '/') . '/';
            foreach ($adminFiles->children() as $entry) {
                $path = $base . trim((string) $entry, '/');
                if ($entry->getName() === 'filename' && $zip->locateName($path) === false) {
                    throw new RuntimeException('Missing manifest file entry: ' . $path);
                }
                if ($entry->getName() === 'folder' && $zip->locateName($path . '/') === false) {
                    throw new RuntimeException('Missing manifest folder entry: ' . $path . '/');
                }
            }

            foreach ([
                'script.php',
                'administrator/services/provider.php',
                'administrator/src/Controller/ApiController.php',
                'administrator/src/Service/WordPressApiService.php',
                'administrator/src/Service/WordPress/WordPressClient.php',
                'administrator/src/Service/Migration/ArticleAnalyzer.php',
                'administrator/src/Service/Migration/ArticleRepository.php',
                'administrator/src/Service/Migration/MediaResolver.php',
                'administrator/media/js/api-transfer.js',
            ] as $requiredFile) {
                if ($zip->locateName($requiredFile) === false) {
                    throw new RuntimeException('Required package file is missing: ' . $requiredFile);
                }
            }
        } finally {
            $zip->close();
        }
    }
}
