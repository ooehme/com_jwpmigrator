<?php

declare(strict_types=1);

namespace Jwpmigrator\Build;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class PackageBuilder
{
    public function __construct(private string $projectRoot)
    {
    }

    public function version(): string
    {
        $manifest = simplexml_load_file($this->projectRoot . '/jwpmigrator.xml');
        $version = $manifest !== false ? trim((string) $manifest->version) : '';
        if (!preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new RuntimeException('The component manifest contains no valid semantic version.');
        }

        return $version;
    }

    public function build(string $outputPath): void
    {
        $staging = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'jwpmigrator-package-' . bin2hex(random_bytes(12));

        try {
            $this->createDirectory($staging . '/administrator');
            copy($this->projectRoot . '/jwpmigrator.xml', $staging . '/jwpmigrator.xml');
            copy($this->projectRoot . '/script.php', $staging . '/script.php');
            $this->copyDirectory($this->projectRoot . '/src/admin', $staging . '/administrator');
            $this->createDirectory(dirname($outputPath));
            $this->createZip($staging, $outputPath);
        } finally {
            $this->removeDirectory($staging);
        }
    }

    private function copyDirectory(string $source, string $target): void
    {
        $this->createDirectory($target);
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relative = substr($item->getPathname(), strlen($source) + 1);
            $destination = $target . DIRECTORY_SEPARATOR . $relative;
            if ($item->isDir()) {
                $this->createDirectory($destination);
            } elseif (!copy($item->getPathname(), $destination)) {
                throw new RuntimeException('Could not copy ' . $relative);
            }
        }
    }

    private function createZip(string $source, string $outputPath): void
    {
        $zip = new ZipArchive();
        if ($zip->open($outputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create package archive.');
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($source) + 1));
            if ($item->isDir()) $zip->addEmptyDir($relative);
            elseif (!$zip->addFile($item->getPathname(), $relative)) {
                $zip->close();
                throw new RuntimeException('Could not add ' . $relative . ' to package.');
            }
        }
        if (!$zip->close()) throw new RuntimeException('Could not finalize package archive.');
    }

    private function createDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
            throw new RuntimeException('Could not create directory: ' . $path);
        }
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) return;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($path);
    }
}
