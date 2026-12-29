<?php

namespace App\Livewire\Websites;

use App\Livewire\Concerns\FollowsTasks;
use App\Livewire\PanelComponent;
use App\Models\CloudflareTunnel;
use App\Models\GithubApp;
use App\Models\PanelTask;
use App\Models\Website;
use App\Services\AutoBlocker;
use App\Services\ConfigRenderer;
use App\Services\DatabaseProvisioner;
use App\Services\DatabaseServers;
use App\Services\Glitchtip;
use App\Services\HostWriter;
use App\Services\PanelPreview;
use App\Services\PanelTaskRunner;
use App\Services\ServerProcesses;
use App\Services\SiteFiles;
use App\Services\SiteSecurity;
use App\Services\SiteUser;
use App\Services\WebsiteDomains;
use App\Services\WebsiteRedirects;
use App\Services\WebsiteSwitch;
use App\Support\AccessRules;
use App\Support\BuildOutput;
use App\Support\DatabaseEngines;
use App\Support\EnvFile;
use App\Support\GitInput;
use App\Support\NodeVersion;
use App\Support\Redirects;
use App\Support\SentrySetup;
use App\Support\SiteTypes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\WithPagination;
use Throwable;

class Show extends PanelComponent
{
    use FollowsTasks;
    use WithPagination;

    /** Deployments shown per page in the Deployments tab. */
    public const DEPLOYMENTS_PER_PAGE = 20;

    public Website $website;

    public string $name = '';

    public string $domain = '';

    /** Other domains that open this website, one per line. */
    public string $aliases_text = '';

    /**
     * Redirect rows of the Redirects tab.
     *
     * @var list<array{from: string, to: string, code: int, keep_path: bool, match: string}>
     */
    public array $redirect_rows = [];

    public string $http_port = '';

    public string $repository = '';

    public string $branch = 'main';

    public string $cloudflare_tunnel_id = '';

    public string $github_app_id = '';

    public string $php_version = '8.4';

    public string $node_version = '22';

    public string $runtime_version = '';

    public string $install_command = '';

    public string $build_command = '';

    public string $start_command = '';

    public string $public_dir = '';

    public ?int $port = null;

    public bool $enable_reverb = false;

    public string $env_content = '';

    /** The .env is in the page: only after the authenticator code (it holds the site's secrets). */
    public bool $envUnlocked = false;

    public string $nginx_config = '';

    public string $process_config = '';

    public bool $hide_from_search = false;

    public bool $block_crawlers = false;

    public bool $basic_auth_enabled = false;

    /** password: a username and password; code: the admin's 6-digit authenticator code, for a day. */
    public string $basic_auth_mode = Website::BASIC_AUTH_PASSWORD;

    public string $basic_auth_user = '';

    /** Only sent when changing it; the saved password is never loaded back. */
    public string $basic_auth_password = '';

    public string $basic_auth_except = '';

    public string $blocked_ips = '';

    public ?int $deploymentId = null;

    /** @var list<string> */
    public array $selectedDeployments = [];

    public function mount(Website $website): void
    {
        $this->website = $website;
        $this->fillFromWebsite();
        $this->deploymentId = $website->deployments()->value('id');
    }

    public function saveGeneral(WebsiteDomains $domains): void
    {
        // Where the code comes from and the tunnel can reach the owner's other projects.
        if (! auth()->user()->hasFullAccess()) {
            $this->repository = (string) $this->website->repository;
            $this->github_app_id = (string) $this->website->github_app_id;
            $this->cloudflare_tunnel_id = (string) $this->website->cloudflare_tunnel_id;
        }

        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'http_port' => $this->http_port === ''
                ? ['nullable']
                : ['integer', 'between:80,65535', Rule::unique('websites', 'http_port')->ignore($this->website->id), Rule::notIn([8000, 3306, 6379])],
            'repository' => ['nullable', 'string', 'max:500', fn (string $attribute, mixed $value, \Closure $fail) => GitInput::validRepository((string) $value) ? null : $fail('Use a Git URL like https://github.com/owner/repo.git, owner/repo, or a folder path.')],
            'branch' => [fn (string $attribute, mixed $value, \Closure $fail) => GitInput::validBranch((string) $value) ? null : $fail('That is not a branch name.'), 'required', 'string', 'max:120'],
            'cloudflare_tunnel_id' => $this->cloudflare_tunnel_id === ''
                ? ['nullable']
                : ['integer', 'exists:cloudflare_tunnels,id'],
            'github_app_id' => $this->github_app_id === ''
                ? ['nullable']
                : ['integer', 'exists:github_apps,id'],
        ]);

        $domain = trim($this->domain) !== '' ? WebsiteDomains::normalize($this->domain)[0] ?? null : null;
        $aliases = WebsiteDomains::normalize($this->aliases_text);

        if ($this->cloudflare_tunnel_id !== '' && $domain === null) {
            $this->addError('domain', 'A Cloudflare tunnel needs a domain.');

            return;
        }

        $domains->validate($this->website, $domain, array_values(array_diff($aliases, [$domain])));

        $httpPort = $this->http_port !== '' ? (int) $this->http_port : null;

        if ($domain === null && $httpPort === null) {
            $httpPort = Website::nextPort('http_port', (int) config('laravelify.http_port_start'));
        }

        $previousTunnel = $this->website->tunnel;
        $previousDomains = $this->website->hostnames();

        $this->website->update([
            'name' => $this->name,
            'http_port' => $httpPort,
            'repository' => $this->repository !== '' ? $this->repository : null,
            'branch' => $this->branch,
            'cloudflare_tunnel_id' => $this->cloudflare_tunnel_id !== '' ? (int) $this->cloudflare_tunnel_id : null,
            'github_app_id' => $this->github_app_id !== '' ? (int) $this->github_app_id : null,
        ]);

        $this->website->refresh();

        // nginx, the tunnel, and Cloudflare DNS (several API calls) follow in the background; a
        // site that moved to another tunnel (or none) leaves its routes on the old one there too.
        $movedFrom = $previousTunnel && $previousTunnel->id !== $this->website->cloudflare_tunnel_id ? $previousTunnel->id : null;
        $this->runInBackground('websites.domains', 'website:'.$this->website->id, 'Applying the domains of '.$this->website->name, [
            'website_id' => $this->website->id,
            'domain' => $domain,
            'aliases' => array_values(array_diff($aliases, [$domain])),
            'previous_tunnel_id' => $movedFrom,
            'previous_domains' => $movedFrom ? $previousDomains : [],
        ]);
        $this->fillFromWebsite();

        $this->toast('General settings saved. The domains are being applied to nginx, the tunnel, and Cloudflare in the background.', 'info');
        $this->saved();
    }

    public function saveRuntime(): void
    {
        $website = $this->website;
        $command = ['nullable', 'string', 'max:500', 'regex:/^[^\r\n\0]*$/'];
        $folder = ['nullable', 'string', 'max:190', function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value !== null && $value !== '' && ! BuildOutput::safe(trim((string) $value, '/'))) {
                $fail('Use a folder inside the repository, like dist or public (no spaces or ..).');
            }
        }];

        $rules = match (true) {
            $website->isPhp() => [
                'php_version' => ['required', Rule::in(config('laravelify.php_versions'))],
                'enable_reverb' => ['boolean'],
                'public_dir' => $folder,
            ],
            $website->isNode() => [
                'node_version' => $website->hasToolchain() ? ['nullable'] : NodeVersion::rule(),
                'runtime_version' => $website->hasToolchain() ? ['required', 'string', 'max:20', 'regex:'.SiteTypes::TOOLCHAINS[$website->toolchain()]['pattern']] : ['nullable'],
                'port' => ['required', 'integer', 'min:1024', 'max:65535', Rule::unique('websites', 'port')->ignore($website->id)],
                'install_command' => $command,
                'build_command' => $command,
                'start_command' => $command,
            ],
            default => [
                'node_version' => $website->usesNode() ? NodeVersion::rule() : ['nullable'],
                'runtime_version' => $website->hasToolchain() ? ['required', 'string', 'max:20', 'regex:'.SiteTypes::TOOLCHAINS[$website->toolchain()]['pattern']] : ['nullable'],
                'install_command' => $command,
                'build_command' => $command,
                'public_dir' => $folder,
            ],
        };

        $this->validate($rules);
        $blank = fn (string $value): ?string => trim($value) !== '' ? trim($value) : null;

        if ($website->isLaravel()) {
            $reverbPort = $website->reverb_port;

            if ($this->enable_reverb && ! $reverbPort) {
                $reverbPort = Website::nextPort('reverb_port', (int) config('laravelify.reverb_port_start'));
            }

            $website->update([
                'php_version' => $this->php_version,
                'enable_reverb' => $this->enable_reverb,
                'reverb_port' => $this->enable_reverb ? $reverbPort : null,
            ]);
        } elseif ($website->isPhp()) {
            $website->update([
                'php_version' => $this->php_version,
                'public_dir' => $blank(trim($this->public_dir, '/')) ?? 'public',
            ]);
        } elseif ($website->isNode()) {
            $website->update([
                'node_version' => $this->node_version,
                'runtime_version' => $website->hasToolchain() ? $this->runtime_version : null,
                'port' => $this->port,
                'install_command' => $blank($this->install_command),
                'build_command' => $blank($this->build_command),
                'start_command' => $website->isNextjs() ? null : $blank($this->start_command),
            ]);
        } else {
            $website->update([
                'node_version' => $website->usesNode() ? $this->node_version : null,
                'runtime_version' => $website->hasToolchain() ? $this->runtime_version : null,
                'install_command' => $website->usesNode() ? $blank($this->install_command) : null,
                'build_command' => $website->usesNode() ? $blank($this->build_command) : null,
                'public_dir' => $blank(trim($this->public_dir, '/')),
            ]);
        }

        $website->refresh();
        $this->toast($website->hasProcessFile()
            ? 'Runtime saved. Regenerate nginx and the process file to apply it, then deploy.'
            : 'Runtime saved. Regenerate nginx to apply it, then deploy.');
        $this->saved();
    }

    /** Load the .env into the page, after the authenticator code. */
    public function loadEnvironment(): void
    {
        if (! self::secretsUnlocked()) {
            return;
        }

        $this->env_content = (string) ($this->website->env_content ?? '');
        $this->envUnlocked = true;
    }

    public function saveEnvironment(HostWriter $hostWriter): void
    {
        // Saving what was never loaded would wipe the .env.
        if (! $this->envUnlocked) {
            $this->toast('Show the environment with your authenticator code first.', 'error');

            return;
        }

        $this->validate([
            'env_content' => ['nullable', 'string'],
        ]);

        $this->website->update(['env_content' => $this->env_content]);

        try {
            $hostWriter->writeWebsite($this->website);
            $this->toast($this->website->isPhp() || $this->website->isLaravel()
                ? 'Environment saved.'
                : 'Environment saved. Values that the build reads (NEXT_PUBLIC_, VITE_, and similar) are built into the app, so deploy to apply them.');
        } catch (Throwable $exception) {
            $this->addError('env_content', 'Environment saved. Applying it on the server failed: '.$exception->getMessage());
            $this->toast('Environment saved. Applying it on the server failed: '.$exception->getMessage(), 'error');
        }

        $this->saved();
    }

    public function addRedirect(string $kind = 'domain'): void
    {
        $this->redirect_rows[] = ['from' => $kind === 'path' ? '/' : '', 'to' => '', 'code' => 301, 'keep_path' => true, 'match' => 'exact', 'via' => 'tunnel'];
    }

    public function removeRedirect(int $index): void
    {
        unset($this->redirect_rows[$index]);
        $this->redirect_rows = array_values($this->redirect_rows);
    }

    public function saveRedirects(WebsiteRedirects $redirects): void
    {
        $this->resetErrorBag();

        // Mistakes show at once; nginx, the tunnel, and Cloudflare follow in the background.
        $errors = $redirects->check($this->website, $this->redirect_rows)['errors'];

        if ($errors !== []) {
            foreach ($errors as $row => $message) {
                $this->addError('redirects.'.($row - 1), $message);
            }

            $this->toast(reset($errors), 'error');

            return;
        }

        $this->runInBackground('websites.redirects', 'website:'.$this->website->id, 'Applying the redirects of '.$this->website->name, [
            'website_id' => $this->website->id,
            'rows' => $this->redirect_rows,
        ]);

        $this->toast('Redirects saved. They are being applied to nginx and Cloudflare in the background.', 'info');
        $this->saved();
    }

    public function saveNginx(HostWriter $hostWriter): void
    {
        $this->validate(['nginx_config' => ['required', 'string']]);
        $this->website->update(['nginx_config' => $this->nginx_config]);

        try {
            $hostWriter->writeWebsite($this->website);
            $this->toast('Nginx saved and applied.');
            $this->saved();
        } catch (Throwable $exception) {
            $this->addError('nginx_config', $exception->getMessage());
            $this->toast($exception->getMessage(), 'error');
        }
    }

    public function saveProcess(HostWriter $hostWriter): void
    {
        $this->validate(['process_config' => ['required', 'string']]);
        $this->website->update(['process_config' => $this->process_config]);
        $typed = $this->process_config;

        try {
            $hostWriter->writeWebsite($this->website);
            $this->toast(match (true) {
                ! $this->website->isLaravel() => 'PM2 file saved and applied.',
                trim((string) $this->website->process_config) !== trim($typed) => 'Supervisor file saved and applied. Program names now start with the site name, and each runs as the site user with its log in the site log folder.',
                default => 'Supervisor file saved and applied.',
            });
            $this->saved();
        } catch (Throwable $exception) {
            $this->addError('process_config', $exception->getMessage());
            $this->toast($exception->getMessage(), 'error');
        }

        // What was applied: program names, user, and log paths may have been brought up to date.
        $this->process_config = (string) $this->website->fresh()?->process_config;
    }

    public function regenerate(ConfigRenderer $renderer, HostWriter $hostWriter): void
    {
        $this->website->nginx_config = $renderer->withRedirects($this->website, $renderer->nginx($this->website));
        $this->website->process_config = $renderer->process($this->website);
        $this->website->save();
        $this->nginx_config = $this->website->nginx_config;
        $this->process_config = $this->website->process_config;

        try {
            $hostWriter->writeWebsite($this->website);
            $this->toast('Nginx and process files were regenerated from the template.');
            $this->saved();
        } catch (Throwable $exception) {
            $this->addError('nginx_config', $exception->getMessage());
            $this->toast($exception->getMessage(), 'error');
        }
    }

    /** Make the website's database: in $engine the first time, again in its own engine after that. */
    /** The database engine the page offers to install (PostgreSQL or MongoDB), or ''. */
    public string $installEngine = '';

    /** Install the engine asked about in the background, then create this site's database in it. */
    public function installDatabaseEngine(): void
    {
        $engine = $this->installEngine;
        $this->installEngine = '';

        if (! DatabaseServers::installable($engine)) {
            return;
        }

        $this->runInBackground('databases.install', 'databases', 'Installing '.DatabaseEngines::label($engine).' for '.$this->website->name, [
            'engine' => $engine,
            'website_id' => $this->website->id,
        ]);
    }

    public function provisionDatabase(DatabaseProvisioner $databases, string $engine = ''): void
    {
        if (! $this->website->isPhp() && ! $this->website->isNode()) {
            return;
        }

        $this->installEngine = '';

        // PostgreSQL or MongoDB not on this server yet: the page asks whether to install it first.
        if (! $this->website->db_name && DatabaseServers::installable($engine)) {
            $this->installEngine = $engine;

            return;
        }

        try {
            $this->toast($databases->provisionFor($this->website, $engine));

            if ($this->envUnlocked) {
                $this->env_content = (string) $this->website->env_content;
            }
        } catch (Throwable $exception) {
            $this->addError('database', $exception->getMessage());
            $this->toast($exception->getMessage(), 'error');
        }
    }

    /**
     * Search-engine blocking and basic auth, applied to nginx straight away.
     */
    public function saveSecurity(HostWriter $hostWriter, SiteSecurity $security): void
    {
        $byPassword = $this->basic_auth_enabled && $this->basic_auth_mode !== Website::BASIC_AUTH_CODE;
        $needsPassword = $byPassword && blank($this->website->basic_auth_hash);

        $this->validate([
            'basic_auth_mode' => ['required', 'in:'.Website::BASIC_AUTH_PASSWORD.','.Website::BASIC_AUTH_CODE],
            'basic_auth_user' => [$byPassword ? 'required' : 'nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._@-]+$/'],
            'basic_auth_password' => [$needsPassword ? 'required' : 'nullable', 'string', 'min:8', 'max:128', 'regex:/^[^\r\n]+$/'],
            'basic_auth_except' => ['nullable', 'string', 'max:2000'],
        ], [
            'basic_auth_user.regex' => 'Use letters, numbers, dots, dashes, underscores, or @.',
            'basic_auth_password.required' => 'Set a password to turn basic auth on.',
        ]);

        $invalid = collect(preg_split('/\R/', $this->basic_auth_except) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->filter(fn (string $line): bool => $line !== '' && ! in_array($line, SiteSecurity::parseExceptions($line), true));

        if ($invalid->isNotEmpty()) {
            $this->addError('basic_auth_except', 'Each line must be a path starting with / using letters, numbers, / _ . - only. Check: '.$invalid->first());

            return;
        }

        $badIp = collect(preg_split('/[\s,]+/', $this->blocked_ips) ?: [])
            ->map(fn (string $line): string => trim($line))
            ->first(fn (string $line): bool => $line !== '' && (! SiteSecurity::validIp($line) || in_array($line, ['127.0.0.1', '::1'], true)));

        if ($badIp !== null) {
            $this->addError('blocked_ips', 'Not a valid IP or range (or it is this server): '.$badIp);

            return;
        }

        $unblocked = array_values(array_diff($security->blockedIps($this->website), SiteSecurity::parseIps($this->blocked_ips)));

        $this->website->fill([
            'hide_from_search' => $this->hide_from_search,
            'block_crawlers' => $this->block_crawlers,
            'basic_auth_enabled' => $this->basic_auth_enabled,
            'basic_auth_mode' => $this->basic_auth_mode,
            'basic_auth_user' => $this->basic_auth_user !== '' ? $this->basic_auth_user : null,
            'basic_auth_except' => implode("\n", SiteSecurity::parseExceptions($this->basic_auth_except)) ?: null,
            'blocked_ips' => implode("\n", SiteSecurity::parseIps($this->blocked_ips)) ?: null,
        ]);

        if ($this->basic_auth_password !== '') {
            $this->website->basic_auth_hash = $security->hash($this->basic_auth_password);
            $this->website->basic_auth_password = $this->basic_auth_password;
        }

        if ($security->active($this->website) && ! $security->hasInclude($this->website) && ! $security->ensureInclude($this->website)) {
            $this->addError('security', 'Could not find a server_name line in the Nginx tab to attach the rules to. Add this line inside each server block: '.trim($security->includeLine($this->website)));

            return;
        }

        $this->website->save();
        app(AutoBlocker::class)->release($this->website, $unblocked);
        $this->basic_auth_password = '';
        $this->nginx_config = (string) $this->website->nginx_config;

        $this->blocked_ips = (string) $this->website->blocked_ips;

        try {
            $hostWriter->writeNginx($this->website);
            $this->toast('Security settings applied.');
        } catch (Throwable $exception) {
            $this->addError('security', 'Saved, but applying nginx failed: '.$exception->getMessage());
            $this->toast('Saved, but applying nginx failed.', 'error');
        }

        $this->saved();
    }

    /**
     * Ports for the "Used ports" modal (loaded when it opens, without a re-render).
     *
     * @return array{rows: list<array<string, mixed>>, next_free: int, checked: bool}
     */
    #[Renderless]
    public function portMap(ServerProcesses $processes): array
    {
        return $processes->portMap();
    }

    /**
     * Keeps the Security tab in step when an IP is blocked from the Monitoring tab.
     */
    #[On('blocked-ips-changed')]
    public function syncBlockedIps(string $ips): void
    {
        if (auth()->user()->canSee($this->website, 'security')) {
            $this->blocked_ips = $ips;
        }
    }

    /**
     * Saved secrets of this website, for the eye buttons (after the authenticator code).
     */
    protected function revealableSecret(string $key): ?string
    {
        return match ($key) {
            'basic_auth_password' => $this->website->basic_auth_password,
            'webhook_secret' => $this->website->webhook_secret,
            'db_password' => $this->website->db_password,
            'glitchtip_password' => app(Glitchtip::class)->login()['password'] ?? null,
            default => null,
        };
    }

    /**
     * Open the site at <panel>/p/<token>/, or give the preview a new address.
     */
    public function enablePreview(PanelPreview $preview, bool $newAddress = false, ?string $mode = null): void
    {
        try {
            $url = $preview->enable($this->website, $newAddress, in_array($mode, ['subdomain', 'path'], true) ? $mode : null);
            $this->toast('Preview ready at '.$url.($preview->mode($this->website) === 'subdomain' ? ' A new DNS name can take a minute to answer.' : ''));
        } catch (Throwable $exception) {
            $this->toast('Could not turn on the preview: '.$exception->getMessage(), 'error');
        }
    }

    public function disablePreview(PanelPreview $preview): void
    {
        try {
            $preview->disable($this->website);
            $this->toast('Preview turned off.');
        } catch (Throwable $exception) {
            $this->toast('Could not turn off the preview: '.$exception->getMessage(), 'error');
        }
    }

    public function toggleAutoDeploy(): void
    {
        $this->website->update(['auto_deploy' => ! $this->website->auto_deploy]);
        $this->toast($this->website->auto_deploy ? 'Pushes to '.$this->website->branch.' now deploy automatically.' : 'Auto deploy is off. Pushes are recorded but not deployed.');
    }

    /** Put an earlier deployment's code live again (the code live now is saved first). */
    public function rollBack(int $id): void
    {
        $to = $this->website->deployments()->whereKey($id)->where('status', 'success')->whereNotNull('commit_sha')->first();

        if (! $to) {
            $this->toast('Only a deployment that finished can be rolled back to.', 'error');

            return;
        }

        if (! $this->website->enabled) {
            $this->toast('This website is turned off. Turn it on in the Danger zone to deploy.', 'error');

            return;
        }

        $deployment = $this->website->queueRollback($to);

        if (! $deployment) {
            $this->toast('A deployment is already running. Try again when it is done.', 'error');

            return;
        }

        $this->deploymentId = $deployment->id;
        $this->toast('Rolling back to '.substr((string) $to->commit_sha, 0, 7).'. The code live now is saved first.');
    }

    /** The code a rollback replaced, as the .tar.gz it was saved to. */
    public function downloadSnapshot(int $id, SiteFiles $files): mixed
    {
        $deployment = $this->website->deployments()->whereKey($id)->whereNotNull('snapshot_path')->first();
        $path = (string) $deployment?->snapshot_path;

        if (! auth()->user()->foldersOf($this->website)->isWhole()) {
            $this->toast('Your access includes only some folders, and this is the whole code.', 'warning');

            return null;
        }

        if ($path === '' || ! str_ends_with($path, '.tar.gz')) {
            $this->toast('No saved code for this deployment.', 'error');

            return null;
        }

        $copy = storage_path('app/tmp/snapshot-'.bin2hex(random_bytes(6)).'.tar.gz');
        File::ensureDirectoryExists(dirname($copy));
        $read = $files->execToFile(['cat', $path], $copy, null, app(SiteUser::class)->for($this->website));

        if (! $read->ok || ! is_file($copy) || filesize($copy) === 0) {
            @unlink($copy);
            $this->toast('The saved code could not be read: '.($read->output ?: 'the file is gone.'), 'error');

            return null;
        }

        return response()->download($copy, basename($path))->deleteFileAfterSend();
    }

    public function deploy(): void
    {
        if (! $this->website->enabled) {
            $this->toast('This website is turned off. Turn it on in the Danger zone to deploy.', 'error');

            return;
        }

        $deployment = $this->website->queueDeployment('manual');

        if (! $deployment) {
            $this->addError('deploy', 'A deployment is already running.');
            $this->toast('A deployment is already running.', 'error');

            return;
        }

        $this->deploymentId = $deployment->id;
        $this->toast('Deployment queued.');
    }

    public function stopDeploy(): void
    {
        $active = $this->website->deployments()->whereIn('status', ['queued', 'running'])->latest()->first();

        if (! $active) {
            return;
        }

        $active->update([
            'status' => 'cancelled',
            'log' => trim($active->log."\nDeploy stopped."),
            'finished_at' => $active->status === 'queued' ? now() : $active->finished_at,
        ]);
        $this->deploymentId = $active->id;
    }

    public function toggleDeploymentSelection(): void
    {
        $ids = $this->website->deployments()->forPage($this->getPage('deploys'), self::DEPLOYMENTS_PER_PAGE)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->selectedDeployments = count($this->selectedDeployments) === count($ids) ? [] : $ids;
    }

    public function deleteDeployments(): void
    {
        if (! $this->confirmed('delete')) {
            return;
        }

        $ids = array_map(intval(...), $this->selectedDeployments);
        $active = $this->website->deployments()->whereIn('id', $ids)->whereIn('status', ['queued', 'running'])->exists();

        if ($active) {
            $this->addError('deployments', 'Stop the running deployment before deleting it.');
            $this->toast('Stop the running deployment before deleting it.', 'error');

            return;
        }

        $this->website->deployments()->whereIn('id', $ids)->delete();
        $this->selectedDeployments = [];

        if ($this->deploymentId && ! $this->website->deployments()->whereKey($this->deploymentId)->exists()) {
            $this->deploymentId = $this->website->deployments()->value('id');
        }
    }

    public function setEnabled(WebsiteSwitch $switch, bool $enabled): void
    {
        try {
            $enabled ? $switch->enable($this->website) : $switch->disable($this->website);
            $this->website->refresh();
            $this->toast($enabled ? $this->website->name.' is on again.' : $this->website->name.' is turned off.');
        } catch (Throwable $exception) {
            $this->toast($exception->getMessage(), 'error');
        }
    }

    public function destroy(PanelTaskRunner $tasks): void
    {
        if (! $this->confirmed($this->website->name)) {
            return;
        }

        $group = $this->website->group;
        $name = $this->website->name;

        // The queue removes nginx, PM2, and the tunnel. Doing that in this request drops the
        // panel's own Cloudflare connection and the browser shows a 502.
        $tasks->start('websites.delete', 'websites', 'Deleting '.$name, [
            'website_ids' => [$this->website->id],
        ]);

        $this->toastAfterRedirect($name.' is being deleted. Its folder moves to /var/www/.trash.');
        $this->redirect(route('groups.show', $group), navigate: true);
    }

    /** Install GlitchTip for the whole server, in the background (a minute or two). */
    public function enableErrorTracking(): void
    {
        // One install at a time: a second click (or another admin tab) waits for the running one.
        if ($this->glitchtipInstall() !== null) {
            $this->toast('GlitchTip is already being installed. Its progress shows here.', 'warning');

            return;
        }

        $this->runInBackground('glitchtip.install', 'glitchtip', 'Turning on error tracking (GlitchTip)', ['user_id' => Auth::id()]);
    }

    /** Remove GlitchTip from the server, with every error it kept, in the background. */
    public function disableErrorTracking(): void
    {
        if (! $this->confirmed('glitchtip')) {
            return;
        }

        $this->runInBackground('glitchtip.remove', 'glitchtip', 'Turning off error tracking (GlitchTip)', []);
    }

    /** Add the Sentry SDK to this website's code (connecting it first), push it, and deploy, in the background. */
    public function setUpErrorTracking(): void
    {
        $this->runInBackground('glitchtip.sdk', 'website:'.$this->website->id, 'Adding the Sentry SDK to '.$this->website->name, ['website_id' => $this->website->id]);
    }

    /** Give this website a GlitchTip project and put its key in the .env. */
    public function connectErrorTracking(Glitchtip $glitchtip): void
    {
        try {
            $result = $glitchtip->connect($this->website);
        } catch (Throwable $exception) {
            $this->toast('Could not connect error tracking: '.$exception->getMessage(), 'error');

            return;
        }

        $this->website->refresh();
        $this->toast($result['keys'] === []
            ? 'Connected. Add the key below to your code, then deploy.'
            : 'Connected: '.implode(' and ', $result['keys']).' set in .env. Add the SDK below, then deploy.');
    }

    public function render()
    {
        $user = auth()->user();
        $full = $user->hasFullAccess();
        $sections = collect(AccessRules::SECTIONS)->keys();

        return view('livewire.websites.show', [
            'full' => $full,
            // What this account may open and change here: section => true or false.
            'sees' => $sections->mapWithKeys(fn (string $section): array => [$section => $user->canSee($this->website, $section)])->all(),
            'changes' => $sections->mapWithKeys(fn (string $section): array => [$section => $user->canChange($this->website, $section)])->all(),
            'phpVersions' => config('laravelify.php_versions'),
            'nodeVersions' => config('laravelify.node_versions'),
            'tunnels' => $full ? CloudflareTunnel::query()->orderBy('name')->get() : collect(),
            'sources' => $full ? GithubApp::query()->orderBy('name')->get() : collect(),
            'deployments' => $deployments = $this->website->deployments()->paginate(self::DEPLOYMENTS_PER_PAGE, pageName: 'deploys'),
            'latestDeployment' => $this->website->deployments()->first(),
            'deploying' => $this->website->deployments()->whereIn('status', ['queued', 'running'])->exists(),
            'selectedDeployment' => $this->deploymentId
                ? $this->website->deployments()->find($this->deploymentId)
                : $this->website->deployments()->first(),
            'webhookUrl' => url('/hooks/github/'.$this->website->slug),
            'deployApp' => $this->website->githubApp,
            'errorTracking' => $user->canSee($this->website, 'glitchtip') ? $this->errorTracking() : null,
        ])->layout('layouts.app', ['mobile' => true])->title($this->website->name);
    }

    /**
     * Error tracking for the Errors section: whether GlitchTip is on, this website's key, its open
     * issues (asked of GlitchTip at most every 30 seconds), and which setup guide fits.
     *
     * @return array<string, mixed>
     */
    /**
     * @return array{progress: int, step: string, queued: bool}|null
     */
    private function glitchtipInstall(): ?array
    {
        $task = PanelTask::query()
            ->where('kind', 'glitchtip.install')
            ->whereIn('status', [PanelTask::QUEUED, PanelTask::RUNNING])
            ->latest('id')
            ->first();

        return $task === null ? null : [
            'progress' => (int) $task->progress,
            'step' => $task->status === PanelTask::QUEUED ? 'Waiting for the background worker...' : ($task->message ?: 'Starting the install...'),
            'queued' => $task->status === PanelTask::QUEUED,
        ];
    }

    private function errorTracking(): array
    {
        $glitchtip = app(Glitchtip::class);
        $connected = $glitchtip->installed() && $this->website->glitchtip_project !== null;
        $issues = [];
        $dsn = null;
        $problem = null;

        if ($connected) {
            try {
                [$dsn, $issues] = Cache::remember('glitchtip:website:'.$this->website->id, 30, fn () => [$glitchtip->dsn($this->website), $glitchtip->issues($this->website)]);
            } catch (Throwable $exception) {
                $problem = 'GlitchTip did not answer: '.$exception->getMessage();
            }
        }

        $keys = $glitchtip->envKeys($this->website);
        $keysSet = $keys !== [] && ! in_array(null, EnvFile::values((string) $this->website->env_content, $keys), true);
        $sdk = $glitchtip->sdkFound($this->website);
        // Sites that have no .env when they run carry the key in a file: is it this GlitchTip's?
        $keyFile = SentrySetup::keyFile($this->website);
        $keyPath = rtrim((string) $this->website->deploy_path, '/').'/'.$keyFile;
        $keyInCode = $keyFile === null || $dsn === null || ! is_file($keyPath) || ! is_readable($keyPath)
            ? null
            : str_contains((string) file_get_contents($keyPath), $dsn);
        $sdkFile = match ($this->website->type) {
            'laravel', 'php' => 'composer.json',
            'static' => 'index.html',
            'spring' => is_file($this->website->deploy_path.'/build.gradle') || is_file($this->website->deploy_path.'/build.gradle.kts') ? 'build.gradle' : 'pom.xml',
            'aspnet' => 'the .csproj',
            'django', 'flask', 'fastapi' => 'requirements.txt',
            'go' => 'go.mod',
            default => 'package.json',
        };

        // ok: true is done, false needs doing, null is waiting or does not apply.
        $checks = [
            ['label' => 'GlitchTip on this server', 'ok' => $glitchtip->installed(), 'detail' => $glitchtip->installed() ? 'Installed at '.$glitchtip->url() : 'Not installed yet'],
            ['label' => 'Website connected', 'ok' => $connected, 'detail' => $connected ? 'Project '.$this->website->glitchtip_project : 'No GlitchTip project yet'],
            $keyFile === null
                ? ['label' => 'Key in .env', 'ok' => $keys === [] ? null : ($connected && $keysSet), 'detail' => match (true) {
                    $keys === [] => 'This kind of site has no .env at run time: the key goes in the code (see the steps)',
                    $connected && $keysSet => implode(' and ', $keys),
                    default => 'Set when the website is connected',
                }]
                : ['label' => 'Key in the code', 'ok' => $keyInCode, 'detail' => match ($keyInCode) {
                    true => 'In '.$keyFile,
                    false => 'Not in '.$keyFile.' yet, or an old one: click Install SDK in the code',
                    null => $connected ? 'No '.$keyFile.' yet: deploy the website first' : 'Set when the website is connected',
                }],
            ['label' => 'Sentry SDK in the code', 'ok' => $sdk, 'detail' => match ($sdk) {
                true => 'Found in '.$sdkFile,
                false => 'Not in '.$sdkFile.' yet: click Install SDK in the code, or follow the steps below',
                null => 'No '.$sdkFile.' yet: deploy the website first',
            }],
            ['label' => 'Errors received', 'ok' => $issues !== [] ? true : null, 'detail' => $issues !== [] ? count($issues).' open '.str('issue')->plural(count($issues)) : 'None yet'],
        ];

        return [
            'checks' => $checks,
            // The install running now (from any page or tab), with its percent and step.
            'installing' => $this->glitchtipInstall(),
            // One click adds the SDK to the code, once GlitchTip is on and the site has a repository.
            'canSetUp' => $glitchtip->installed() && ($sdk !== true || $keyInCode === false) && filled($this->website->repository),
            'installed' => $glitchtip->installed(),
            'connected' => $connected,
            'dsn' => $dsn,
            'keys' => $glitchtip->envKeys($this->website),
            'guide' => $glitchtip->guide($this->website),
            'type' => $this->website->type,
            'issues' => $issues,
            'problem' => $problem,
            'url' => $connected ? $glitchtip->projectUrl($this->website) : $glitchtip->open(),
            'login' => auth()->user()->hasFullAccess() ? $glitchtip->login() : ['email' => null, 'password' => null],
        ];
    }

    private function saved(): void
    {
        $this->dispatch('saved');
    }

    private function fillFromWebsite(): void
    {
        $this->name = $this->website->name;
        $this->domain = $this->website->domain ?? '';
        $this->aliases_text = implode('
', (array) ($this->website->aliases ?? []));
        $this->redirect_rows = Redirects::normalize((array) ($this->website->redirects ?? []));
        $this->http_port = $this->website->http_port ? (string) $this->website->http_port : '';
        $this->repository = $this->website->repository ?? '';
        $this->branch = $this->website->branch;
        $this->cloudflare_tunnel_id = (string) ($this->website->cloudflare_tunnel_id ?? '');
        $this->github_app_id = (string) ($this->website->github_app_id ?? '');
        $this->php_version = $this->website->php_version ?: '8.4';
        $this->node_version = $this->website->node_version ?: '22';
        $this->runtime_version = (string) ($this->website->runtimeVersion() ?? '');
        $this->install_command = (string) ($this->website->install_command ?? '');
        $this->build_command = (string) ($this->website->build_command ?? '');
        $this->start_command = (string) ($this->website->start_command ?? '');
        $this->public_dir = (string) ($this->website->public_dir ?? '');
        $this->port = $this->website->port;
        $this->enable_reverb = $this->website->enable_reverb;
        $this->envUnlocked = self::secretsUnlocked();
        $this->env_content = $this->envUnlocked ? (string) ($this->website->env_content ?? '') : '';
        $this->nginx_config = $this->website->nginx_config ?? '';
        $this->process_config = $this->website->process_config ?? '';
        $this->hide_from_search = (bool) $this->website->hide_from_search;
        $this->block_crawlers = (bool) $this->website->block_crawlers;
        $this->basic_auth_enabled = (bool) $this->website->basic_auth_enabled;
        $this->basic_auth_mode = $this->website->basic_auth_mode === Website::BASIC_AUTH_CODE ? Website::BASIC_AUTH_CODE : Website::BASIC_AUTH_PASSWORD;
        $this->basic_auth_user = (string) ($this->website->basic_auth_user ?? '');
        $this->basic_auth_except = (string) ($this->website->basic_auth_except ?? '');
        $this->blocked_ips = (string) ($this->website->blocked_ips ?? '');
        $this->basic_auth_password = '';
        $this->hideUngranted();
    }

    /**
     * Everything above is sent to the browser: leave out what this account may not open.
     */
    private function hideUngranted(): void
    {
        $user = auth()->user();
        $fields = [
            'general' => ['name', 'domain', 'aliases_text', 'http_port', 'repository', 'branch', 'cloudflare_tunnel_id', 'github_app_id'],
            'environment' => ['env_content', 'envUnlocked'],
            'runtime' => ['install_command', 'build_command', 'start_command', 'public_dir'],
            'nginx' => ['nginx_config'],
            'processes' => ['process_config'],
            'security' => ['basic_auth_user', 'basic_auth_except', 'blocked_ips'],
            'redirects' => ['redirect_rows'],
        ];

        foreach ($fields as $section => $names) {
            if (! $user->canSee($this->website, $section)) {
                $this->reset($names);
            }
        }
    }
}
