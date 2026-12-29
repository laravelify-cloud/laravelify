<?php

namespace Tests\Feature;

use App\Livewire\Account\Profile;
use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Security\Users;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Website;
use App\Services\AccessGate;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class InvitationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create([
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function test_a_link_for_one_group_makes_an_account_that_sees_only_that_group(): void
    {
        $group = Group::factory()->create();
        $website = Website::factory()->for($group)->create();
        $other = Website::factory()->create();
        $this->actingAs($this->owner);

        Livewire::test(Users::class)
            ->call('invite')
            ->set('label', 'Friend')
            ->set('groupLevels.'.$group->id, 'read')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(Invitation::query()->sole()->url());

        auth()->logout();
        $invitation = Invitation::query()->sole();
        $this->get($invitation->url())->assertOk()->assertSee('Create your account');

        Livewire::test(AcceptInvitation::class, ['token' => $invitation->token])
            ->set(['name' => 'Friend', 'email' => 'friend@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'])
            ->call('register')
            ->assertRedirect(route('setup.two-factor'));

        $friend = User::query()->where('email', 'friend@example.com')->sole();
        $this->assertAuthenticatedAs($friend);
        $this->assertSame(User::MEMBER, $friend->role);
        $this->assertTrue($friend->canSee($website, 'monitoring'));
        $this->assertFalse($friend->canChange($website, 'monitoring'));
        $this->assertFalse($friend->canSee($website, 'environment'), 'Sections with a warning are off until chosen.');
        $this->assertFalse($friend->canSee($other));
        $this->assertNotNull($invitation->fresh()->used_at);
    }

    public function test_used_expired_and_made_up_links_make_no_account(): void
    {
        $used = Invitation::factory()->create(['used_at' => now(), 'created_by' => $this->owner->id]);
        $expired = Invitation::factory()->expired()->create(['created_by' => $this->owner->id]);

        foreach ([$used->token, $expired->token, str_repeat('a', 48)] as $token) {
            $this->get(route('invite', $token))->assertOk()->assertSee('This link no longer works');
            Livewire::test(AcceptInvitation::class, ['token' => $token])
                ->set(['name' => 'X', 'email' => 'x@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'])
                ->call('register');
        }

        $this->assertSame(1, User::query()->count());
        $this->assertGuest();
    }

    public function test_an_invitation_for_an_email_keeps_that_email(): void
    {
        $invitation = Invitation::factory()->create(['email' => 'friend@example.com', 'created_by' => $this->owner->id]);

        Livewire::test(AcceptInvitation::class, ['token' => $invitation->token])
            ->set(['name' => 'X', 'email' => 'someone@example.com', 'password' => 'long-password', 'password_confirmation' => 'long-password'])
            ->call('register');

        $this->assertDatabaseHas('users', ['email' => 'friend@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'someone@example.com']);
    }

    public function test_an_invitation_needs_a_website_and_a_section(): void
    {
        $website = Website::factory()->create();
        $this->actingAs($this->owner);

        Livewire::test(Users::class)->call('invite')->set('label', 'Friend')
            ->call('save')->assertHasErrors('scope')
            ->set('websiteLevels.'.$website->id, 'write')
            ->call('chooseSections', 'none')
            ->call('save')->assertHasErrors('sections');

        $this->assertSame(0, Invitation::query()->count());
    }

    public function test_only_the_owner_gives_and_takes_full_permission(): void
    {
        $admin = User::factory()->member()->create();
        $admin->forceFill(['role' => User::ADMIN])->save();
        $second = User::factory()->member()->create();
        $second->forceFill(['role' => User::ADMIN])->save();
        $this->actingAs($admin);

        Livewire::test(Users::class)->call('invite')->set('label', 'X')->call('setRole', 'full')->call('save')->assertHasErrors('role');
        Livewire::test(Users::class)->set('confirmName', $second->email)->call('remove', $second->id);
        Livewire::test(Users::class)->set('confirmName', $this->owner->email)->call('remove', $this->owner->id);
        $this->assertSame(3, User::query()->count());

        $this->actingAs($this->owner);
        Livewire::test(Users::class)->set('confirmName', $this->owner->email)->call('remove', $this->owner->id);
        Livewire::test(Users::class)->set('confirmName', $second->email)->call('remove', $second->id);
        $this->assertSame(2, User::query()->count());
    }

    public function test_a_section_with_changes_makes_the_read_only_websites_changeable(): void
    {
        $website = Website::factory()->create();
        $member = User::factory()->member(['websites' => [$website->id => 'read'], 'sections' => ['general' => 'read', 'logs' => 'read']])->create();
        $this->actingAs($this->owner);

        Livewire::test(Users::class)->call('edit', $member->id)
            ->call('setSection', 'general', 'write')
            ->assertSet('role', 'write')
            ->call('save')->assertHasNoErrors();

        $this->assertTrue($member->fresh()->canChange($website, 'general'));
        $this->assertFalse($member->fresh()->canChange($website, 'logs'));
    }

    public function test_access_that_changes_nothing_is_pointed_out_and_fixed(): void
    {
        $website = Website::factory()->create();
        $member = User::factory()->member(['websites' => [$website->id => 'read'], 'sections' => ['general' => 'write']])->create();
        $this->actingAs($this->owner);

        Livewire::test(Users::class)->call('edit', $member->id)
            ->assertSee('They could not change anything yet')
            ->call('allowChanges')
            ->assertDontSee('They could not change anything yet')
            ->call('save');

        $this->assertTrue($member->fresh()->canChange($website, 'general'));
    }

    public function test_databases_and_folders_are_chosen_in_the_form(): void
    {
        $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'access-'.uniqid();
        mkdir($root.'/storage/app', recursive: true);
        $website = Website::factory()->create(['deploy_path' => $root]);
        $member = User::factory()->member(['websites' => [$website->id => 'read'], 'sections' => ['files' => 'read', 'database' => 'read']])->create();
        $this->actingAs($this->owner);

        try {
            Livewire::test(Users::class)->call('edit', $member->id)
                ->call('browseFolders', $website->id)->assertSee('storage')
                ->call('toggleFolder', $website->id, 'storage/app')
                ->call('toggleFolder', $website->id, '../outside')
                ->set('databaseScope', 'chosen')
                ->call('save')->assertHasErrors('databases')
                ->set('databases', ['shop', 'mysql'])
                ->call('save')->assertHasNoErrors();
        } finally {
            File::deleteDirectory($root);
        }

        $rules = $member->fresh()->accessRules();
        $this->assertSame([$website->id => ['storage/app']], $rules->folders);
        $this->assertSame(['shop'], $rules->databases);
    }

    public function test_editing_access_keeps_what_was_given(): void
    {
        $website = Website::factory()->create();
        $access = ['all' => 'read', 'websites' => [$website->id => 'write'], 'sections' => ['general' => 'write', 'logs' => 'read'], 'server' => false];
        $member = User::factory()->member($access)->create();
        $before = $member->access;
        $this->actingAs($this->owner);

        Livewire::test(Users::class)->call('edit', $member->id)->call('save')->assertHasNoErrors();

        $this->assertEquals($before, $member->fresh()->access);
    }

    public function test_a_link_passes_the_panels_own_prompt(): void
    {
        app(AccessGate::class)->saveSettings('panel', ['enabled' => true, 'method' => AccessGate::METHOD_CODE, 'username' => '', 'password_hash' => '']);
        $invitation = Invitation::factory()->create(['created_by' => $this->owner->id]);

        $this->get(route('invite', str_repeat('a', 48)))->assertUnauthorized();
        $this->get($invitation->url())->assertOk();
    }

    public function test_changing_the_email_needs_the_password(): void
    {
        $member = User::factory()->member()->create(['password' => 'long-password']);
        $this->actingAs($member);

        Livewire::test(Profile::class)->set('name', 'New name')->call('saveProfile')->assertHasNoErrors()
            ->set('email', 'new@example.com')->call('saveProfile')->assertHasErrors('currentPassword')
            ->set('currentPassword', 'long-password')->call('saveProfile')->assertHasNoErrors();

        $this->assertSame(['New name', 'new@example.com'], [$member->fresh()->name, $member->fresh()->email]);
    }
}
