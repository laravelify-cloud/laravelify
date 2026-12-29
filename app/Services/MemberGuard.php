<?php

namespace App\Services;

use App\Livewire\Account;
use App\Livewire\Dashboard;
use App\Livewire\Database;
use App\Livewire\Deployments;
use App\Livewire\Groups;
use App\Livewire\Monitoring;
use App\Livewire\PanelComponent;
use App\Livewire\Tools\SitePicker;
use App\Livewire\Websites;
use App\Models\Group;
use App\Models\User;
use App\Models\Website;
use App\Support\AccessRules;
use App\Support\DatabaseEngines;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Features\SupportEvents\SupportEvents;

use function Livewire\before;
use function Livewire\on;

/**
 * What an invited account (User::MEMBER) may do on the panel's pages. Everything is refused unless
 * it is listed here: the page component, and each of its methods with the section it belongs to.
 * A new page or method is therefore closed to members until it is added. Accounts with full access
 * are never checked.
 */
class MemberGuard
{
    /** Allowed for everyone who may see the page. */
    private const ANY = 'any';

    /** Livewire's own actions and the base component's, on every allowed page. */
    private const COMMON = [
        '$refresh', '$set', '$sync', '$commit', '__lazyLoad',
        'clearCodeError', 'unlockSecrets',
        'setPage', 'gotoPage', 'nextPage', 'previousPage', 'resetPage',
    ];

    /**
     * Properties that say which website, database, or task a page works with, or that the server
     * filled in to check later. The browser may not change them.
     */
    private const FIXED = ['website', 'group', 'database', 'table', 'lockedProject', 'followed', 'checks', 'envUnlocked', 'workingDirectory', 'encryptedValues', 'total', 'tool', 'entries'];

    /**
     * Page => what it needs to open: a website section, several (any one of them), or null for the
     * website itself. Pages that are not about one website are in open().
     *
     * @var array<class-string<Component>, list<string>|null>
     */
    private const WEBSITE_PAGES = [
        Websites\Show::class => null,
        Websites\Environments::class => null,
        Websites\Files::class => ['files'],
        Websites\Health::class => ['health'],
        Websites\Logs::class => ['logs'],
        Websites\Monitoring::class => ['monitoring'],
        Websites\PhpConfig::class => ['php'],
        Websites\Terminal::class => ['terminal'],
        Websites\VsCode::class => ['editor'],
        Monitoring\Glitchtip::class => ['glitchtip', 'monitoring'],
        Database\Show::class => ['database'],
        Database\Table::class => ['database'],
    ];

    /**
     * Page => method => "read:<section>", "write:<section>", or any.
     *
     * @var array<class-string<Component>, array<string, string>>
     */
    private const METHODS = [
        Deployments\Index::class => ['deploy' => self::ANY],
        Monitoring\Server::class => ['setRange' => self::ANY],
        Account\Security::class => [
            'checkPassword' => self::ANY, 'savePassword' => self::ANY, 'startNewKey' => self::ANY, 'startOwnKey' => self::ANY,
            'cancelKey' => self::ANY, 'checkNewKey' => self::ANY, 'saveNewKey' => self::ANY,
        ],
        Account\Profile::class => ['saveProfile' => self::ANY, 'saveTelegram' => self::ANY, 'sendTest' => self::ANY, 'removeTelegram' => self::ANY],
        Websites\Show::class => [
            'saveGeneral' => 'write:general',
            'saveRuntime' => 'write:runtime',
            'regenerate' => 'write:runtime',
            'loadEnvironment' => 'read:environment',
            'saveEnvironment' => 'write:environment',
            'addRedirect' => 'write:redirects',
            'removeRedirect' => 'write:redirects',
            'saveRedirects' => 'write:redirects',
            'saveNginx' => 'write:nginx',
            'saveProcess' => 'write:processes',
            'saveSecurity' => 'write:security',
            'syncBlockedIps' => self::ANY,
            'toggleAutoDeploy' => 'write:deployments',
            'rollBack' => 'write:deployments',
            'deploy' => 'write:deployments',
            'stopDeploy' => 'write:deployments',
            'toggleDeploymentSelection' => 'write:deployments',
            'deleteDeployments' => 'write:deployments',
            'downloadSnapshot' => 'read:files',
            'connectErrorTracking' => 'write:glitchtip',
            'setEnabled' => 'write:danger',
            'destroy' => 'write:danger',
            'pollFollowedTasks' => self::ANY,
        ],
        Websites\Files::class => [
            'goToPath' => 'read:files', 'openDirectory' => 'read:files', 'up' => 'read:files', 'sort' => 'read:files', 'refreshList' => 'read:files',
            'openFile' => 'read:files', 'closeFile' => 'read:files', 'openTrash' => 'read:files', 'closeTrash' => 'read:files',
            'compressPlan' => 'read:files', 'prepareDownload' => 'read:files', 'pollTasks' => 'read:files', 'dismissTask' => 'read:files', 'folderTree' => 'read:files',
            'saveFile' => 'write:files', 'createFolder' => 'write:files', 'createFile' => 'write:files', 'renameEntry' => 'write:files', 'storeUploads' => 'write:files',
            'deleteEntry' => 'write:files', 'deleteEntries' => 'write:files', 'restoreTrash' => 'write:files', 'restoreTrashPaths' => 'write:files',
            'purgeTrashPaths' => 'write:files', 'purgeTrash' => 'write:files', 'emptyTrash' => 'write:files', 'duplicateEntry' => 'write:files',
            'transferEntries' => 'write:files', 'chmodEntry' => 'write:files', 'compressEntries' => 'write:files', 'extractEntry' => 'write:files',
            '_startUpload' => 'write:files', '_finishUpload' => 'write:files', '_uploadErrored' => 'write:files', '_removeUpload' => 'write:files',
        ],
        Websites\Health::class => ['runChecks' => 'read:health', 'restart' => 'write:health', 'enableNginxLogs' => 'write:health'],
        Websites\Logs::class => ['show' => 'read:logs', 'load' => 'read:logs', 'logZone' => 'read:logs', 'clearLog' => 'write:logs', 'enableNginxLogs' => 'write:logs'],
        Websites\Monitoring::class => [
            'setRange' => 'read:monitoring', 'setView' => 'read:monitoring', 'setFilter' => 'read:monitoring', 'showRequests' => 'read:monitoring',
            'setIssueStatus' => 'read:monitoring', 'openIssue' => 'read:monitoring', 'closeIssue' => 'read:monitoring',
            'markIssue' => 'write:monitoring', 'checkIp' => 'write:monitoring', 'blockIp' => 'write:monitoring', 'unblockIp' => 'write:monitoring',
            'addHeartbeat' => 'write:monitoring', 'deleteHeartbeat' => 'write:monitoring', 'saveSettings' => 'write:monitoring', 'enableTracking' => 'write:monitoring',
        ],
        Websites\PhpConfig::class => ['saveVersion' => 'write:php', 'saveOptions' => 'write:php', 'resetOptions' => 'write:php', 'resetExtensions' => 'read:php', 'pollFollowedTasks' => self::ANY],
        Websites\Terminal::class => ['run' => 'write:terminal', 'artisanCommands' => 'write:terminal'],
        Websites\VsCode::class => ['launch' => 'write:editor', 'retry' => 'write:editor', 'checkMove' => 'write:editor'],
        Monitoring\Glitchtip::class => ['toggleIssue' => self::ANY, 'goTo' => self::ANY, 'showSection' => self::ANY, 'setStatus' => 'write:glitchtip'],
        Database\Show::class => ['sortBy' => 'read:database', 'openExport' => 'read:database', 'runSearch' => 'read:database', 'bulkTables' => 'write:database'],
        Database\Table::class => [
            'openExport' => 'read:database', 'sortBy' => 'read:database', 'fetchRows' => 'read:database', 'columnValues' => 'read:database',
            'setColumnFilter' => 'read:database', 'sortTo' => 'read:database', 'goTo' => 'read:database', 'addFilter' => 'read:database', 'removeFilter' => 'read:database',
            'openRow' => 'read:database', 'closeRow' => 'read:database', 'toggleRawColumn' => 'read:database',
            'editRow' => 'write:database', 'newRow' => 'write:database', 'saveRow' => 'write:database',
            'askDelete' => 'write:database', 'deleteOpenRow' => 'write:database', 'confirmDelete' => 'write:database',
        ],
    ];

    /** Properties that save something as soon as they change: page => property => section. */
    private const SAVING_PROPERTIES = [
        Websites\Monitoring::class => ['auto_block_after' => 'monitoring'],
        Websites\Files::class => ['uploads' => 'files'],
    ];

    /** Saved secrets a website's page can show: key => what it needs. The others stay with full access. */
    private const SECRETS = ['basic_auth_password' => 'write:security'];

    /**
     * Check every Livewire component before it is drawn, changed, or called.
     */
    public function register(): void
    {
        before('mount', fn (Component $component, array $params) => $this->checkPage($component, ($params['website'] ?? null) instanceof Website ? $params['website'] : null, true));
        // A lazy page that is not loaded yet does not know its website: it is checked when it is drawn.
        before('hydrate', fn (Component $component, array $memo) => $this->checkPage($component, null, ($memo['lazyLoaded'] ?? null) === false));
        // Once more when it is drawn: only now a mounted page says what it is about.
        on('render', fn (Component $component) => $this->checkPage($component));
        before('update', fn (Component $component, string $path) => $this->checkUpdate($component, explode('.', $path)[0]));
        before('call', function (Component $component, string $method, array $params, mixed $context, callable $returnEarly): void {
            $this->checkCall($component, $method, $params, $returnEarly);
        });
    }

    /** The signed-in account, when it is one to check. */
    private function member(Component $component): ?User
    {
        $user = Auth::user();

        return $component instanceof PanelComponent && $user instanceof User && ! $user->hasFullAccess() ? $user : null;
    }

    private function checkPage(Component $component, ?Website $given = null, bool $mounting = false): void
    {
        $member = $this->member($component);

        if ($member === null) {
            return;
        }

        if (! array_key_exists($component::class, self::WEBSITE_PAGES)) {
            abort_unless($this->open($component, $member, $mounting), 403);

            return;
        }

        if ($component instanceof Database\Show || $component instanceof Database\Table) {
            // Being made, it does not know its database yet; it is checked again when it is drawn.
            abort_unless(($mounting && $component->database === '') || self::canSeeDatabase($member, $component->database), 403);

            return;
        }

        $website = $given ?? $this->websiteOf($component);

        // A page being made does not know its website yet; it is checked again when it is drawn.
        if ($website === null && $mounting) {
            return;
        }

        $sections = self::WEBSITE_PAGES[$component::class];
        $allowed = $website !== null && ($sections === null
            ? $member->canSee($website)
            : collect($sections)->contains(fn (string $section): bool => $member->canSee($website, $section)));

        abort_unless($allowed, 403);
    }

    /** Pages that are not about one website: each shows only what the account may see. */
    private function open(Component $component, User $member, bool $mounting): bool
    {
        return match ($component::class) {
            Dashboard::class, Groups\Index::class, Deployments\Index::class, Monitoring\Index::class,
            Account\Security::class, Account\Profile::class, SitePicker::class => true,
            Monitoring\Server::class => $member->canSeeServer(),
            Groups\Show::class => $mounting || Group::query()->visibleTo($member)->whereKey($component->group->id)->exists(),
            default => false,
        };
    }

    private function websiteOf(Component $component): ?Website
    {
        if ($component instanceof Monitoring\Glitchtip) {
            return (int) $component->lockedProject > 0 ? Website::query()->where('glitchtip_project_id', $component->lockedProject)->first() : null;
        }

        // Unset until mount() ran.
        return isset($component->website) ? $component->website : null;
    }

    public static function canSeeDatabase(User $user, string $database): bool
    {
        return $user->hasFullAccess() || self::databases($user)->has($database);
    }

    public static function canChangeDatabase(User $user, string $database): bool
    {
        return $user->hasFullAccess() || self::databases($user)->get($database, ['changeable' => false])['changeable'];
    }

    /**
     * The MySQL databases an invited account may open: the ones chosen for it, or else its
     * websites' own. A chosen one that belongs to one of its websites follows that website's level.
     *
     * @return Collection<string, array{name: string, website: ?Website, changeable: bool}>
     */
    public static function databases(User $member): Collection
    {
        $rules = $member->accessRules();
        $given = $rules->sections['database'] ?? null;

        if ($given === null) {
            return collect();
        }

        $websites = Website::query()->visibleTo($member, 'database')->whereNotNull('db_name')->orderBy('name')->get()
            ->filter(fn (Website $website): bool => $website->db_name !== '' && in_array($website->db_engine, [null, '', DatabaseEngines::MYSQL], true))
            // One that can be changed first, should two websites share a database.
            ->sortByDesc(fn (Website $website): bool => $member->canChange($website, 'database'))
            ->unique('db_name')->keyBy('db_name');

        return collect($rules->databases ?? $websites->keys())
            ->filter(fn (string $name): bool => DatabaseBrowser::validDatabase($name))
            ->mapWithKeys(fn (string $name): array => [$name => [
                'name' => $name,
                'website' => $websites->get($name),
                'changeable' => $websites->has($name)
                    ? $member->canChange($websites->get($name), 'database')
                    : $given === AccessRules::WRITE && $rules->changesWebsites(),
            ]]);
    }

    private function checkUpdate(Component $component, string $property): void
    {
        $member = $this->member($component);

        if ($member === null) {
            return;
        }

        abort_if(in_array($property, self::FIXED, true), 403);

        $section = self::SAVING_PROPERTIES[$component::class][$property] ?? null;

        if ($section !== null) {
            $website = $this->websiteOf($component);
            abort_unless($website !== null && $member->canChange($website, $section), 403, 'You have read-only access here.');
        }
    }

    /**
     * @param  array<int|string, mixed>  $params
     */
    private function checkCall(Component $component, string $method, array $params, callable $returnEarly): void
    {
        $member = $this->member($component);

        if ($member === null) {
            return;
        }

        // An event runs its listener inside Livewire's own check, so it cannot be skipped here.
        if ($method === '__dispatch') {
            abort_unless($this->allows($component, $member, SupportEvents::getListenerMethodName($component, (string) ($params[0] ?? '')), []), 403);

            return;
        }

        if ($this->allows($component, $member, $method, $params)) {
            return;
        }

        $component->dispatch('toast', type: 'warning', message: 'Your access does not include this. Ask the owner of the panel.');
        $returnEarly();
    }

    /**
     * @param  array<int|string, mixed>  $params
     */
    private function allows(Component $component, User $member, string $method, array $params): bool
    {
        if (in_array($method, self::COMMON, true)) {
            return true;
        }

        $rule = $method === 'revealSecret'
            ? ($component instanceof Websites\Show ? self::SECRETS[(string) (array_values($params)[0] ?? '')] ?? null : null)
            : self::METHODS[$component::class][$method] ?? null;

        // The account's own authenticator key.
        if ($method === 'revealSecret' && $component instanceof Account\Security) {
            return true;
        }

        if ($rule === null || $rule === self::ANY) {
            return $rule === self::ANY;
        }

        [$level, $section] = explode(':', $rule);

        if ($component instanceof Database\Show || $component instanceof Database\Table) {
            return $level === 'write' ? self::canChangeDatabase($member, $component->database) : self::canSeeDatabase($member, $component->database);
        }

        $website = $this->websiteOf($component);

        return $website !== null && ($level === 'write' ? $member->canChange($website, $section) : $member->canSee($website, $section));
    }
}
