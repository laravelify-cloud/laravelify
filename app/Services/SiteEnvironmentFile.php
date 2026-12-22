<?php

namespace App\Services;

use App\Models\Website;
use App\Support\EnvFile;

/**
 * Keeps the .env in a site folder and the copy saved in the panel together. A deploy writes the
 * panel's copy, so an edit that only reached the file would be undone by the next deploy.
 */
class SiteEnvironmentFile
{
    /**
     * Save a site's .env in the panel after the file manager wrote it.
     *
     * @return bool Whether the path is the .env a website is deployed with.
     */
    public function remember(string $path): bool
    {
        if (basename($path) !== '.env' || is_link($path) || ! is_file($path)) {
            return false;
        }

        $folder = $this->normalize(dirname($path));
        $website = Website::query()->whereNotNull('deploy_path')->get()
            ->first(fn (Website $website): bool => $website->deploy_path !== '' && $this->normalize((string) $website->deploy_path) === $folder);
        $content = $website ? @file_get_contents($path) : false;

        if ($content === false) {
            return false;
        }

        $website->update(['env_content' => $content]);

        return true;
    }

    /**
     * The variables edited in the file on the server but not in the panel (a terminal, VS Code).
     * A variable that still has the value the panel wrote last was changed in the panel instead.
     *
     * @return list<string>
     */
    public function editedOutside(Website $website): array
    {
        $path = $website->deploy_path.'/.env';
        $onServer = is_file($path) ? @file_get_contents($path) : false;

        if ($onServer === false) {
            return [];
        }

        $saved = (string) $website->env_content;
        $writtenPath = storage_path('app/rendered/sites/'.$website->slug.'/.env');
        $written = is_file($writtenPath) ? @file_get_contents($writtenPath) : false;
        $keys = array_values(array_unique([...EnvFile::keys($onServer), ...EnvFile::keys($saved)]));

        $serverValues = EnvFile::values($onServer, $keys);
        $savedValues = EnvFile::values($saved, $keys);
        $writtenValues = $written === false ? null : EnvFile::values($written, $keys);

        return array_values(array_filter($keys, fn (string $key): bool => $serverValues[$key] !== $savedValues[$key]
            && ($writtenValues === null || $serverValues[$key] !== $writtenValues[$key])));
    }

    private function normalize(string $folder): string
    {
        return rtrim(str_replace('\\', '/', realpath($folder) ?: $folder), '/');
    }
}
