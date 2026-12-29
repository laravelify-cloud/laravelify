<?php

namespace App\Support;

use App\Models\PanelTask;

/**
 * The folders of a website someone may open in its files. Paths are relative to the website's
 * folder and already resolved: a link is checked by where it leads.
 */
final readonly class FolderLimit
{
    /**
     * @param  list<string>|null  $folders  Null for the whole website
     */
    public function __construct(private ?array $folders) {}

    /** A relative path without empty parts, or null when it is the root or tries to leave it. */
    public static function clean(string $path): ?string
    {
        $parts = array_values(array_filter(explode('/', str_replace('\\', '/', $path)), fn (string $part): bool => $part !== ''));

        return $parts === [] || str_contains($path, "\0") || array_intersect($parts, ['.', '..']) !== [] ? null : implode('/', $parts);
    }

    public function isWhole(): bool
    {
        return $this->folders === null;
    }

    /** One of the folders, or anything inside them. */
    public function allows(string $relative): bool
    {
        return $this->folders === null
            || collect($this->folders)->contains(fn (string $folder): bool => $relative === $folder || str_starts_with($relative, $folder.'/'));
    }

    /** Also the folders on the way to them, which show nothing else. */
    public function shows(string $relative): bool
    {
        return $this->allows($relative)
            || $relative === ''
            || collect($this->folders)->contains(fn (string $folder): bool => str_starts_with($folder, $relative.'/'));
    }

    /** A background task that only worked with allowed files. */
    public function allowsTask(PanelTask $task): bool
    {
        if ($this->folders === null) {
            return true;
        }

        $paths = array_map(strval(...), (array) ($task->payload['relatives'] ?? []));

        return $paths !== [] && collect($paths)->every(fn (string $path): bool => ($clean = self::clean($path)) !== null && $this->allows($clean));
    }
}
