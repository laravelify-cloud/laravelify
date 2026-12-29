<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Deployments\Index as DeploymentsIndex;
use App\Livewire\Groups\Index as GroupsIndex;
use App\Livewire\Groups\Show as GroupShow;
use App\Livewire\Security\Users;
use App\Livewire\Settings\Telegram;
use App\Livewire\Websites\Files;
use App\Livewire\Websites\Health;
use App\Livewire\Websites\Logs;
use App\Livewire\Websites\Monitoring;
use App\Livewire\Websites\PhpConfig;
use App\Livewire\Websites\Show;
use App\Livewire\Websites\Terminal;
use App\Models\Deployment;
use App\Models\Group;
use App\Models\PanelTask;
use App\Models\User;
use App\Models\Website;
use App\Services\MemberGuard;
use App\Support\AccessRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberAccessTest extends TestCase
{
    use RefreshDatabase;

    private Group $group;

    private Website $website;

    private Website $other;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        User::factory()->create();
        $this->group = Group::factory()->create(['name' => 'berberim.az']);
        $this->website = Website::factory()->for($this->group)->create(['name' => 'Berberim API']);
        $this->other = Website::factory()->for(Group::factory()->create(['name' => 'Secret client']))->create(['name' => 'Hidden shop']);
    }

    /**
     * @param  array<string, string>|null  $sections  Every section by default
     */
    private function member(string $level = 'write', ?array $sections = null, bool $server = false): User
    {
        $user = User::factory()->member([
            'groups' => [$this->group->id => $level],
            'sections' => $sections ?? array_fill_keys(array_keys(AccessRules::SECTIONS), $level),
            'server' => $server,
        ])->create();
        $this->actingAs($user);

        return $user;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function foreignDeployment(array $attributes = []): Deployment
    {
        return $this->other->deployments()->create(['status' => 'success', 'trigger' => 'manual', ...$attributes]);
    }

    public function test_lists_show_only_the_given_group_and_its_websites(): void
    {
        $this->member();
        $this->foreignDeployment(['commit_message' => 'Hidden commit']);

        Livewire::test(GroupsIndex::class)->assertSee('berberim.az')->assertDontSee('Secret client')->assertDontSee('New group');
        Livewire::test(GroupShow::class, ['group' => $this->group])->assertSee('Berberim API')->assertDontSee('Add website');
        Livewire::test(DeploymentsIndex::class)->assertSee('Berberim API')->assertDontSee('Hidden shop');
        Livewire::test(Dashboard::class)->assertDontSee('Hidden shop')->assertDontSee('Hidden commit');
    }

    public function test_pages_of_other_websites_and_of_the_server_are_refused(): void
    {
        $this->member();
        $deployment = $this->foreignDeployment();
        $task = PanelTask::query()->create(['kind' => 'files.compress', 'scope' => 'files:website:'.$this->other->id, 'label' => 'Zip', 'status' => PanelTask::QUEUED, 'payload' => []]);

        $this->get(route('websites.show', $this->website))->assertOk()->assertSee('Berberim API')->assertDontSee(route('settings.mcp'));

        foreach ([
            route('websites.show', $this->other),
            route('groups.show', $this->other->group),
            route('websites.files.download', [$this->other, 'path' => '.env']),
            route('websites.vscode', $this->other),
            route('monitoring.website.live', $this->other),
            route('deployments.log', $deployment),
            route('tasks.download', $task),
            route('monitoring.server'),
            route('groups.create'),
            route('security.users'),
            route('settings.telegram'),
            route('settings.mcp'),
            route('server.index'),
            route('ai.chat'),
            route('files.download', ['path' => '/etc/passwd']),
            route('database.show', 'mysql'),
            route('tools.phpmyadmin'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_every_other_page_of_the_panel_is_closed(): void
    {
        $this->member(server: true);
        $open = ['dashboard', 'groups.index', 'deployments.index', 'monitoring.index', 'monitoring.server', 'monitoring.server.live', 'account.profile', 'account.security', 'account.access'];

        foreach (app('router')->getRoutes()->getRoutesByName() as $name => $route) {
            $pageOfPanel = in_array('web', $route->gatherMiddleware(), true) && in_array('GET', $route->methods(), true);

            if (! $pageOfPanel || str_contains($route->uri(), '{') || str_starts_with($route->uri(), 'livewire') || str_starts_with($route->uri(), '_access') || in_array($name, [...$open, 'login', 'setup', 'setup.two-factor', 'cloud-login', 'cloud-login.confirm'], true)) {
                continue;
            }

            $response = $this->get(route($name));

            if (in_array($name, ['files.index', 'terminal.index', 'database.index'], true)) {
                $response->assertRedirectContains('/my-websites/');
            } else {
                $this->assertSame(403, $response->status(), $name);
            }
        }
    }

    public function test_components_that_are_not_given_cannot_be_mounted(): void
    {
        $this->member();

        foreach ([Users::class, Telegram::class] as $component) {
            Livewire::test($component)->assertForbidden();
        }

        Livewire::test(Show::class, ['website' => $this->other])->assertForbidden();
        Livewire::test(Files::class, ['website' => $this->other])->assertForbidden();
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function sectionComponents(): array
    {
        return [
            'files' => [Files::class, 'files'],
            'health' => [Health::class, 'health'],
            'logs' => [Logs::class, 'logs'],
            'monitoring' => [Monitoring::class, 'monitoring'],
            'php' => [PhpConfig::class, 'php'],
            'terminal' => [Terminal::class, 'terminal'],
        ];
    }

    #[DataProvider('sectionComponents')]
    public function test_a_section_opens_only_when_it_is_given(string $component, string $section): void
    {
        $this->member(sections: [$section => 'write']);
        Livewire::test($component, ['website' => $this->website])->assertOk();

        $this->member(sections: ['general' => 'write']);
        Livewire::test($component, ['website' => $this->website])->assertForbidden();
    }

    public function test_read_only_access_looks_but_does_not_change(): void
    {
        $this->member('read');

        Livewire::test(Show::class, ['website' => $this->website])
            ->assertSee('You can look at this section, not change it.')
            ->set('name', 'Renamed')
            ->call('saveGeneral')
            ->assertDispatched('toast', type: 'warning')
            ->call('deploy')
            ->call('destroy');

        $this->assertSame('Berberim API', $this->website->fresh()->name);
        $this->assertSame(0, $this->website->deployments()->count());

        Livewire::test(DeploymentsIndex::class)->call('deploy', $this->website->id);
        $this->assertSame(0, $this->website->deployments()->count());
    }

    public function test_writing_needs_the_section_and_the_website_level(): void
    {
        $this->member('write', ['general' => 'read', 'deployments' => 'write']);

        Livewire::test(Show::class, ['website' => $this->website])->set('name', 'Renamed')->call('saveGeneral')->call('deploy');

        $this->assertSame('Berberim API', $this->website->fresh()->name);
        $this->assertSame(1, $this->website->deployments()->count());
    }

    public function test_the_repository_stays_with_the_owner(): void
    {
        $this->member();
        $repository = $this->website->repository;

        Livewire::test(Show::class, ['website' => $this->website])
            ->set('name', 'Renamed')
            ->set('repository', 'https://github.com/someone/else.git')
            ->call('saveGeneral');

        $this->assertSame('Renamed', $this->website->fresh()->name);
        $this->assertSame($repository, $this->website->fresh()->repository);
    }

    public function test_what_is_not_given_is_not_sent_to_the_browser(): void
    {
        $this->website->update(['nginx_config' => 'server_name nginx-secret;', 'process_config' => 'process-secret']);
        $this->member(sections: ['deployments' => 'read']);

        $page = Livewire::test(Show::class, ['website' => $this->website])
            ->assertSet('nginx_config', '')
            ->assertSet('process_config', '')
            ->assertDontSee('Danger zone')
            ->assertDontSee('Save and apply');
        $this->assertStringNotContainsString('nginx-secret', json_encode($page->snapshot).$page->html());
    }

    public function test_a_page_cannot_be_pointed_at_another_website(): void
    {
        $this->member();
        $foreign = $this->foreignDeployment(['log' => 'x']);

        Livewire::test(Show::class, ['website' => $this->website])
            ->set('deploymentId', $foreign->id)
            ->assertViewHas('selectedDeployment', null);
        Livewire::test(Show::class, ['website' => $this->website])->set('website', $this->other->id)->assertForbidden();
        Livewire::test(Show::class, ['website' => $this->website])->set('envUnlocked', true)->assertForbidden();
    }

    public function test_access_taken_away_closes_an_open_page(): void
    {
        $user = $this->member();
        $page = Livewire::test(Show::class, ['website' => $this->website]);

        $user->grant(User::MEMBER, AccessRules::from(['websites' => [$this->other->id => 'read'], 'sections' => ['general' => 'read']]));

        $page->call('deploy')->assertForbidden();
        $this->assertSame(0, $this->website->deployments()->count());
    }

    public function test_a_website_rule_wins_over_its_group_and_environments_follow_their_website(): void
    {
        $left = Website::factory()->for($this->group)->create();
        $environment = Website::factory()->for($this->group)->create(['parent_id' => $left->id, 'environment' => 'staging']);
        $later = Website::factory()->for($this->group)->create();
        $user = User::factory()->member([
            'groups' => [$this->group->id => 'read'],
            'websites' => [$left->id => 'none', $this->website->id => 'write'],
            'sections' => ['general' => 'write', 'terminal' => 'read'],
        ])->create();

        $this->assertFalse($user->canSee($left));
        $this->assertFalse($user->canSee($environment));
        $this->assertTrue($user->canSee($later, 'general'));
        $this->assertFalse($user->canChange($later, 'general'));
        $this->assertTrue($user->canChange($this->website, 'general'));
        $this->assertFalse($user->canSee($this->website, 'terminal'), 'A terminal cannot be read-only.');
        $this->assertEqualsCanonicalizing([$this->website->id, $later->id], Website::query()->visibleTo($user)->pluck('id')->all());
    }

    public function test_only_the_websites_own_database_is_open(): void
    {
        $this->website->update(['db_name' => 'berberim', 'db_engine' => 'mysql']);
        $this->other->update(['db_name' => 'hidden_shop', 'db_engine' => 'mysql']);
        $user = $this->member();

        $this->assertTrue(MemberGuard::canChangeDatabase($user, 'berberim'));
        $this->assertFalse(MemberGuard::canSeeDatabase($user, 'hidden_shop'));
        $this->get(route('my-websites', 'database'))->assertOk()->assertSee('berberim')->assertDontSee('hidden_shop');
        $this->post(route('database.export'), ['database' => 'hidden_shop'])->assertForbidden();
        $this->post(route('database.import.start', 'berberim'))->assertForbidden();
    }

    public function test_chosen_databases_replace_the_websites_own(): void
    {
        $this->website->update(['db_name' => 'berberim', 'db_engine' => 'mysql']);
        $access = ['groups' => [$this->group->id => 'write'], 'sections' => ['database' => 'write'], 'databases' => ['reports', 'mysql', (string) config('database.connections.mysql.database')]];
        $user = User::factory()->member($access)->create();
        $this->actingAs($user);

        $this->assertSame(['reports'], MemberGuard::databases($user)->keys()->all(), 'The databases of MySQL and of the panel are never given.');
        $this->assertTrue(MemberGuard::canChangeDatabase($user, 'reports'));
        $this->get(route('my-websites', 'database'))->assertOk()->assertSee('reports')->assertDontSee('berberim');
        $this->get(route('database.show', 'berberim'))->assertForbidden();

        $user->grant(User::MEMBER, AccessRules::from([...$access, 'groups' => [$this->group->id => 'read']]));
        $this->assertTrue(MemberGuard::canSeeDatabase($user, 'reports'));
        $this->assertFalse(MemberGuard::canChangeDatabase($user, 'reports'));

        $user->grant(User::MEMBER, AccessRules::from([...$access, 'sections' => ['general' => 'write']]));
        $this->assertFalse(MemberGuard::canSeeDatabase($user, 'reports'));
    }

    public function test_a_refused_change_answers_with_a_message_instead_of_an_error_page(): void
    {
        $this->member('read');

        $page = Livewire::test(Monitoring::class, ['website' => $this->website])->call('setView', 'security');
        $page->assertDontSee('Use on every website');

        $this->withHeaders(['X-Livewire' => 'true'])->get(route('settings.telegram'))
            ->assertForbidden()->assertJson(['message' => 'Your access does not include this page. Ask the owner of the panel.']);
        $this->flushHeaders()->get(route('settings.telegram'))->assertForbidden()->assertSee('This is not part of your access');

        $page->set('auto_block_after', '20')->assertForbidden();
        $this->assertNull($this->website->fresh()->auto_block_after);
    }

    public function test_an_open_page_learns_that_its_access_changed(): void
    {
        $user = $this->member('read');
        $before = $user->accessVersion();

        $this->get(route('dashboard'))->assertSee('data-access="'.$before.'"', false);
        $this->getJson(route('account.access'))->assertExactJson(['version' => $before]);

        $user->grant(User::MEMBER, AccessRules::from(['all' => 'write', 'sections' => ['general' => 'write']]));

        $this->assertNotSame($before, $this->getJson(route('account.access'))->json('version'));
    }

    public function test_full_permission_opens_everything(): void
    {
        $admin = User::factory()->member()->create();
        $admin->grant(User::ADMIN, AccessRules::from([]));
        $this->actingAs($admin);

        $this->get(route('websites.show', $this->other))->assertOk();
        $this->get(route('settings.telegram'))->assertOk();
    }

    /**
     * A method that is renamed or removed must leave the list too.
     */
    public function test_the_list_of_allowed_methods_names_real_methods(): void
    {
        $methods = (new \ReflectionClass(MemberGuard::class))->getConstant('METHODS');

        foreach ($methods as $component => $allowed) {
            foreach (array_keys($allowed) as $method) {
                $this->assertTrue(method_exists($component, $method), $component.'::'.$method);
            }
        }
    }
}
