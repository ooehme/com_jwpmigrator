<?php

declare(strict_types=1);

namespace Jwpmigrator\Build;

use RuntimeException;

final class UpdateManifestValidator
{
    public function validate(string $path, string $version): void
    {
        $manifest = simplexml_load_file($path);
        $update = $manifest !== false ? $manifest->update : null;
        if ($update === null || (string) $update->version !== $version) {
            throw new RuntimeException('updates.xml does not match component version ' . $version . '.');
        }

        $expected = 'https://github.com/ooehme/com_jwpmigrator/releases/download/v' . $version
            . '/com_jwpmigrator-' . $version . '.zip';
        if (trim((string) $update->downloads->downloadurl) !== $expected) {
            throw new RuntimeException('updates.xml contains an unexpected release download URL.');
        }
    }
}
