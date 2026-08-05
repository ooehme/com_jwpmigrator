<?php

declare(strict_types=1);

use Jwpmigrator\Build\PackageBuilder;
use Jwpmigrator\Build\PackageValidator;
use Jwpmigrator\Build\UpdateManifestValidator;

require __DIR__ . '/src/PackageBuilder.php';
require __DIR__ . '/src/PackageValidator.php';
require __DIR__ . '/src/UpdateManifestValidator.php';

$projectRoot = dirname(__DIR__);
$builder = new PackageBuilder($projectRoot);
$version = $builder->version();
(new UpdateManifestValidator())->validate($projectRoot . '/updates.xml', $version);
$expectedVersion = $argv[1] ?? null;
if ($expectedVersion !== null && ltrim($expectedVersion, 'v') !== $version) {
    fwrite(STDERR, "Tag/version mismatch: {$expectedVersion} != {$version}\n");
    exit(1);
}

$output = $projectRoot . '/dist/com_jwpmigrator-' . $version . '.zip';
try {
    $builder->build($output);
    (new PackageValidator())->validate($output);
    fwrite(STDOUT, "PACKAGE_OK\n{$output}\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
