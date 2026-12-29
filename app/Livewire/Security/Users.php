<?php

namespace App\Livewire\Security;

use App\Livewire\PanelComponent;
use App\Models\Group;
use App\Models\Invitation;
use App\Models\User;
use App\Models\Website;
use App\Services\SiteUser;
use App\Support\AccessRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;

/**
 * Everyone who can sign in to the panel, and the registration links that let more people in, with
 * the websites and sections each of them gets.
 */
class Users extends PanelComponent
{
    public const FULL = 'full';

    public bool $formOpen = false;

    /** The account whose access is being changed; empty for a new invitation. */
    #[Locked]
    public ?int $userId = null;

    public string $label = '';

    public string $email = '';

    public int $days = 7;

    /** read, write, or full. For the first two it fills in the sections, which can then be changed. */
    public string $role = AccessRules::READ;

    /** "all" websites, or "chosen" groups and websites. */
    public string $scope = 'chosen';

    /** @var array<int, string> Group id => "", read, or write */
    public array $groupLevels = [];

    /** @var array<int, string> Website id => "" (as its group), none, read, or write */
    public array $websiteLevels = [];

    /** @var array<string, string> Section => "", read, or write */
    public array $sections = [];

    public bool $server = true;

    /** The invitation just made: its link is shown to copy. */
    #[Locked]
    public ?int $createdId = null;

    public function invite(): void
    {
        $this->resetForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $user = $this->changeable($id);

        if ($user === null) {
            return;
        }

        $this->resetForm();
        $this->userId = $user->id;
        $this->label = $user->name;

        if ($user->hasFullAccess()) {
            $this->role = self::FULL;
        } else {
            $rules = $user->accessRules();
            $this->role = $rules->all ?? (in_array(AccessRules::WRITE, [...$rules->groups, ...$rules->websites], true) ? AccessRules::WRITE : AccessRules::READ);
            $this->scope = $rules->all !== null ? 'all' : 'chosen';
            $this->groupLevels = array_replace($this->groupLevels, array_intersect_key($rules->groups, $this->groupLevels));
            $this->websiteLevels = array_replace($this->websiteLevels, array_intersect_key($rules->websites, $this->websiteLevels));
            $this->sections = array_replace(array_fill_keys(array_keys(AccessRules::SECTIONS), ''), $rules->sections);
            $this->server = $rules->server;
        }

        $this->formOpen = true;
    }

    /**
     * Read only, read and write, or full: levels chosen so far follow the role.
     */
    public function setRole(string $role): void
    {
        if (! in_array($role, [AccessRules::READ, AccessRules::WRITE, self::FULL], true)) {
            return;
        }

        $this->role = $role;

        if ($role === self::FULL) {
            return;
        }

        $follow = fn (string $level): string => in_array($level, [AccessRules::READ, AccessRules::WRITE], true) ? $role : $level;
        $this->groupLevels = array_map($follow, $this->groupLevels);
        $this->websiteLevels = array_map($follow, $this->websiteLevels);

        foreach ($this->sections as $key => $level) {
            $this->sections[$key] = $level !== '' && ($role === AccessRules::WRITE || ! (AccessRules::SECTIONS[$key]['write_only'] ?? false)) ? $role : '';
        }
    }

    /**
     * Fill in the sections at the role's level: "all" of them, those "safe" to give, or "none".
     */
    public function chooseSections(string $which): void
    {
        $level = $this->role === AccessRules::WRITE ? AccessRules::WRITE : AccessRules::READ;
        $safe = AccessRules::defaultSections($level);

        foreach (AccessRules::SECTIONS as $key => $section) {
            $give = $which === 'all' || ($which === 'safe' && isset($safe[$key]));
            $this->sections[$key] = $give && ($level === AccessRules::WRITE || ! ($section['write_only'] ?? false)) ? $level : '';
        }
    }

    public function save(): void
    {
        $this->label = trim($this->label);
        $this->email = trim($this->email);
        $this->validate([
            'label' => [$this->userId === null ? 'required' : 'nullable', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')],
            'days' => ['required', Rule::in(Invitation::DAYS)],
            'role' => ['required', Rule::in([AccessRules::READ, AccessRules::WRITE, self::FULL])],
        ], ['email.unique' => 'Someone with this email already has an account.']);

        if ($this->role === self::FULL && ! auth()->user()->isOwner()) {
            $this->addError('role', 'Only the owner of the panel can give full permission.');

            return;
        }

        $role = $this->role === self::FULL ? User::ADMIN : User::MEMBER;
        $rules = AccessRules::from([
            // "All websites" follows the role; a website chosen below it still has its own level.
            'all' => $this->scope === 'all' ? $this->role : null,
            'groups' => $this->scope === 'all' ? [] : $this->groupLevels,
            'websites' => $this->websiteLevels,
            'sections' => $this->sections,
            'server' => $this->server,
        ]);

        if ($role === User::MEMBER && ! $rules->givesWebsites()) {
            $this->addError('scope', 'Choose at least one group or website, or all websites.');

            return;
        }

        if ($role === User::MEMBER && $rules->sections === []) {
            $this->addError('sections', 'Choose at least one section.');

            return;
        }

        if ($this->userId !== null) {
            $user = $this->changeable($this->userId);

            if ($user === null) {
                return;
            }

            $user->grant($role, $rules);
            $this->toast('Access of '.$user->name.' saved. It applies from their next click.');
        } else {
            $this->createdId = Invitation::issue(auth()->user(), $this->label, $this->email ?: null, $role, $rules, $this->days)->id;
            $this->toast('Registration link ready. Copy it and send it.');
        }

        $this->formOpen = false;
    }

    public function revoke(int $id): void
    {
        $invitation = Invitation::query()->whereNull('used_at')->find($id);

        // A link with full permission is the owner's to give and to take back.
        if ($invitation === null || ($invitation->role === User::ADMIN && ! auth()->user()->isOwner())) {
            return;
        }

        $invitation->delete();
        $this->toast('The link no longer works.');
    }

    public function remove(int $id): void
    {
        $user = $this->changeable($id);

        if ($user === null || ! $this->confirmed($user->email)) {
            return;
        }

        $user->delete();
        $this->toast($user->name.' can no longer sign in.');
    }

    /**
     * An account the signed-in one may change: never the owner or themselves, and another account
     * with full permission only by the owner.
     */
    private function changeable(int $id): ?User
    {
        $user = User::query()->find($id);

        if ($user === null || ! $this->mayChange($user)) {
            $this->toast('You cannot change this account.', 'error');

            return null;
        }

        return $user;
    }

    private function mayChange(User $user): bool
    {
        return ! $user->isOwner() && ! $user->is(auth()->user()) && (! $user->hasFullAccess() || auth()->user()->isOwner());
    }

    private function resetForm(): void
    {
        $this->reset('userId', 'label', 'email', 'days', 'role', 'scope', 'server', 'createdId');
        $this->resetErrorBag();
        $this->groupLevels = Group::query()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ''])->all();
        $this->websiteLevels = Website::query()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ''])->all();
        $this->sections = array_fill_keys(array_keys(AccessRules::SECTIONS), '');
        $this->chooseSections('safe');
    }

    /**
     * What someone was given, in a few words.
     *
     * @param  Collection<int, string>  $groups
     * @param  Collection<int, string>  $websites
     */
    private function summary(string $role, ?array $access, Collection $groups, Collection $websites): string
    {
        if ($role !== User::MEMBER) {
            return $role === User::OWNER ? 'Owner of the panel' : 'Full permission';
        }

        $rules = AccessRules::from($access);
        $names = [
            ...$groups->only(array_keys($rules->groups))->values(),
            ...$websites->only(array_keys(array_diff($rules->websites, [AccessRules::NONE])))->values(),
        ];
        $where = $rules->all !== null
            ? 'All websites'
            : implode(', ', array_slice($names, 0, 3)).(count($names) > 3 ? ' and '.(count($names) - 3).' more' : '');
        $level = in_array(AccessRules::WRITE, $rules->sections, true)
            && in_array(AccessRules::WRITE, [$rules->all, ...$rules->groups, ...$rules->websites], true) ? 'read and write' : 'read only';

        return ($where !== '' ? $where : 'Nothing left').' · '.$level.' · '.count($rules->sections).' of '.count(AccessRules::SECTIONS).' sections';
    }

    public function render(): View
    {
        $groups = Group::query()->with(['websites' => fn ($query) => $query->orderBy('name')])->orderBy('name')->get();
        $websites = $groups->flatMap->websites;
        $groupNames = $groups->pluck('name', 'id');
        $websiteNames = $websites->pluck('name', 'id');

        return view('livewire.security.users', [
            'users' => User::query()->orderBy('id')->get()->map(fn (User $user): array => [
                'user' => $user,
                'summary' => $this->summary($user->role, $user->access, $groupNames, $websiteNames),
                'changeable' => $this->mayChange($user),
            ]),
            'invitations' => Invitation::query()->open()->with('creator')->latest('id')->get()
                // The link itself gives the access, so one with full permission shows only to the owner.
                ->filter(fn (Invitation $invitation): bool => $invitation->role !== User::ADMIN || auth()->user()->isOwner())
                ->map(fn (Invitation $invitation): array => [
                    'invitation' => $invitation,
                    'summary' => $this->summary($invitation->role, $invitation->access, $groupNames, $websiteNames),
                ]),
            'created' => $this->createdId !== null ? Invitation::query()->open()->find($this->createdId) : null,
            'groups' => $groups,
            'areas' => collect(AccessRules::SECTIONS)->groupBy('area', true),
            'canGiveFull' => auth()->user()->isOwner(),
            // Older websites share a Linux user, so commands of one reach the files of the others.
            'shared' => $this->formOpen && config('laravelify.host_commands')
                ? $websites->reject(fn (Website $website): bool => app(SiteUser::class)->for($website)->isOwn())->pluck('name')->values()->all()
                : [],
        ])->layout('layouts.app')->title('Users and invites');
    }
}
