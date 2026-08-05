<?php

defined('_JEXEC') or die;

final class Com_JwpmigratorInstallerScript
{
    public function install($parent): bool
    {
        $this->removeObsoleteExportFiles();

        return true;
    }

    public function update($parent): bool
    {
        $this->removeObsoleteExportFiles();

        return true;
    }

    private function removeObsoleteExportFiles(): void
    {
        $base = JPATH_ADMINISTRATOR . '/components/com_jwpmigrator/src/';

        foreach (['Controller/ExportController.php', 'Service/ExportService.php'] as $relativePath) {
            $path = $base . $relativePath;
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }
}
