<?php

namespace App\Support;

use App\Models\Website;

/**
 * What an invited account may see and change: websites (one by one, by group, or all), and which
 * sections of them. A website's own choice wins over its parent website's (for environments), then
 * its group's, then "all websites". What someone can do in a section is the lower of the website's
 * level and the section's.
 */
final readonly class AccessRules
{
    public const READ = 'read';

    public const WRITE = 'write';

    /** A website left out of a group (or of all websites) that is given. */
    public const NONE = 'none';

    /**
     * Every section that can be given, as on a website's page. "risk" says why a section is off
     * until it is chosen; "write_only" sections have nothing to only look at.
     *
     * @var array<string, array{label: string, area: string, help: string, risk?: string, write_only?: bool}>
     */
    public const SECTIONS = [
        'general' => ['label' => 'General', 'area' => 'Settings', 'help' => 'Name, domains, port, and branch. The repository, GitHub App, and tunnel stay yours.'],
        'environment' => ['label' => 'Environment', 'area' => 'Settings', 'help' => 'The .env file.', 'risk' => 'Holds passwords, keys, and tokens.'],
        'runtime' => ['label' => 'Runtime', 'area' => 'Settings', 'help' => 'PHP or Node.js version and the build commands.', 'risk' => 'Its commands run on the server at every deploy.'],
        'php' => ['label' => 'PHP', 'area' => 'Settings', 'help' => 'PHP version and options. Extensions are shared by the server and stay yours.'],
        'nginx' => ['label' => 'Nginx', 'area' => 'Settings', 'help' => 'The nginx site file.', 'risk' => 'Changing it can serve other folders of the server.'],
        'security' => ['label' => 'Security', 'area' => 'Settings', 'help' => 'Basic auth, crawlers, and blocked IPs.'],
        'redirects' => ['label' => 'Redirects', 'area' => 'Settings', 'help' => 'Domain and page redirects.'],
        'monitoring' => ['label' => 'Monitoring', 'area' => 'Observe', 'help' => 'Uptime, requests, issues, and attacks.'],
        'deployments' => ['label' => 'Deployments', 'area' => 'Observe', 'help' => 'Build logs; with changes: deploy, stop, and roll back.'],
        'logs' => ['label' => 'Logs', 'area' => 'Observe', 'help' => 'Laravel, nginx, and process logs.'],
        'glitchtip' => ['label' => 'GlitchTip', 'area' => 'Observe', 'help' => 'Errors and stack traces of the website.'],
        'health' => ['label' => 'Health', 'area' => 'Observe', 'help' => 'Checks; with changes: restart its processes.'],
        'processes' => ['label' => 'Processes', 'area' => 'Observe', 'help' => 'Queue workers and the PM2 file.', 'risk' => 'Changing it runs commands on the server.'],
        'terminal' => ['label' => 'Terminal', 'area' => 'Observe', 'help' => 'Run commands in the website folder.', 'risk' => 'Can read and change everything of the website.', 'write_only' => true],
        'files' => ['label' => 'Files', 'area' => 'Observe', 'help' => 'The website folder.', 'risk' => 'Includes the .env file.'],
        'database' => ['label' => 'Database', 'area' => 'Observe', 'help' => 'Tables and rows of the website\'s own MySQL database, without the SQL editor.', 'risk' => 'Holds the website\'s data, like its customers.'],
        'editor' => ['label' => 'Code editor', 'area' => 'Operations', 'help' => 'VS Code for the website.', 'risk' => 'Uses your AI sign-ins and Git access.', 'write_only' => true],
        'danger' => ['label' => 'Danger zone', 'area' => 'Operations', 'help' => 'Turn the website off, or delete it.', 'risk' => 'Can delete the website.', 'write_only' => true],
    ];

    /**
     * @param  array<int, string>  $groups  Group id => level
     * @param  array<int, string>  $websites  Website id => level, or none
     * @param  array<string, string>  $sections  Section => level
     * @param  list<string>|null  $databases  The databases given by name; null for the websites' own ones
     * @param  array<int, list<string>>  $folders  Website id => the only folders of it to show in Files
     */
    private function __construct(
        public ?string $all,
        public array $groups,
        public array $websites,
        public array $sections,
        public bool $server,
        public ?array $databases,
        public array $folders,
    ) {}

    /**
     * Rules from what was saved or posted; anything unknown is dropped.
     *
     * @param  array<string, mixed>|null  $access
     */
    public static function from(?array $access): self
    {
        $levels = [self::READ, self::WRITE];
        $chosen = fn (mixed $values, array $allowed): array => collect(is_array($values) ? $values : [])
            ->filter(fn (mixed $level, int|string $id): bool => ctype_digit((string) $id) && in_array($level, $allowed, true))
            ->mapWithKeys(fn (string $level, int|string $id): array => [(int) $id => $level])
            ->all();

        $sections = [];

        foreach (self::SECTIONS as $key => $section) {
            $level = $access['sections'][$key] ?? null;

            if (in_array($level, $levels, true) && ! ($level === self::READ && ($section['write_only'] ?? false))) {
                $sections[$key] = $level;
            }
        }

        return new self(
            in_array($access['all'] ?? null, $levels, true) ? $access['all'] : null,
            $chosen($access['groups'] ?? [], $levels),
            $chosen($access['websites'] ?? [], [...$levels, self::NONE]),
            $sections,
            (bool) ($access['server'] ?? false),
            is_array($access['databases'] ?? null) ? array_values(array_unique(array_filter($access['databases'], is_string(...)))) : null,
            self::folders($access['folders'] ?? []),
        );
    }

    /**
     * A website listed with folders stays limited, even when none of them is usable.
     *
     * @return array<int, list<string>>
     */
    private static function folders(mixed $folders): array
    {
        return collect(is_array($folders) ? $folders : [])
            ->filter(fn (mixed $paths, int|string $id): bool => ctype_digit((string) $id) && is_array($paths) && $paths !== [])
            ->mapWithKeys(fn (array $paths, int|string $id): array => [(int) $id => collect($paths)
                ->map(fn (mixed $path): ?string => is_string($path) ? FolderLimit::clean($path) : null)
                ->filter()->unique()->values()->all()])
            ->all();
    }

    /**
     * The sections a role starts with: everything without a risk.
     *
     * @return array<string, string>
     */
    public static function defaultSections(string $level): array
    {
        return array_map(fn (): string => $level, array_filter(self::SECTIONS, fn (array $section): bool => ! isset($section['risk'])));
    }

    /**
     * @return array{all: ?string, groups: array<int, string>, websites: array<int, string>, sections: array<string, string>, server: bool, databases: ?list<string>, folders: array<int, list<string>>}
     */
    public function toArray(): array
    {
        return ['all' => $this->all, 'groups' => $this->groups, 'websites' => $this->websites, 'sections' => $this->sections, 'server' => $this->server, 'databases' => $this->databases, 'folders' => $this->folders];
    }

    /** Whether any website can come out of these rules. */
    public function givesWebsites(): bool
    {
        return $this->all !== null || $this->groups !== [] || array_diff($this->websites, [self::NONE]) !== [];
    }

    /**
     * read, write, or null for a website the account does not see.
     */
    public function level(int $websiteId, ?int $parentId, ?int $groupId): ?string
    {
        $level = $this->websites[$websiteId]
            ?? ($parentId !== null ? $this->websites[$parentId] ?? null : null)
            ?? ($groupId !== null ? $this->groups[$groupId] ?? null : null)
            ?? $this->all;

        return $level === self::NONE ? null : $level;
    }

    /** Whether anything can be changed in at least one website. */
    public function changesWebsites(): bool
    {
        return in_array(self::WRITE, [$this->all, ...$this->groups, ...$this->websites], true);
    }

    /**
     * The only folders of the website to show, or null for all of them. An environment follows its
     * main website.
     *
     * @return list<string>|null
     */
    public function foldersOf(Website $website): ?array
    {
        return $this->folders[$website->id] ?? ($website->parent_id !== null ? $this->folders[$website->parent_id] ?? null : null);
    }

    public function allows(Website $website, ?string $section = null, bool $write = false): bool
    {
        $level = $this->level($website->id, $website->parent_id, $website->group_id);

        if ($level === null) {
            return false;
        }

        if ($section === null) {
            return ! $write || $level === self::WRITE;
        }

        $given = $this->sections[$section] ?? null;
        $needsWrite = $write || (self::SECTIONS[$section]['write_only'] ?? false);

        return $given !== null && (! $needsWrite || ($level === self::WRITE && $given === self::WRITE));
    }
}
