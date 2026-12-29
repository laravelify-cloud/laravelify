<?php

namespace App\Livewire\Concerns;

use App\Models\Group;
use App\Models\Website;
use App\Services\Telegram;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * The part of a Telegram chat form that says which messages it gets: all websites or chosen groups
 * and websites (only ones the signed-in account may see), and which events.
 */
trait ChoosesTelegramWebsites
{
    public bool $allWebsites = true;

    /** @var list<int|string> */
    public array $groupIds = [];

    /** @var list<int|string> */
    public array $websiteIds = [];

    /** @var list<string> */
    public array $events = [];

    /**
     * @return array<string, mixed>
     */
    protected function choiceRules(): array
    {
        return [
            'allWebsites' => ['boolean'],
            'groupIds' => ['array'],
            'websiteIds' => ['array'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in(array_keys(Telegram::EVENTS))],
        ];
    }

    /**
     * @return array{events: list<string>, all_websites: bool, group_ids: list<int>, website_ids: list<int>}|null Null when nothing is chosen.
     */
    protected function chosen(): ?array
    {
        $user = auth()->user();
        $groups = Group::query()->visibleTo($user)->whereKey(array_map(intval(...), $this->groupIds))->pluck('id')->all();
        $websites = Website::query()->visibleTo($user)->whereKey(array_map(intval(...), $this->websiteIds))->pluck('id')->all();

        if (! $this->allWebsites && $groups === [] && $websites === []) {
            $this->addError('websiteIds', 'Choose at least one group or website, or all websites.');

            return null;
        }

        return [
            'events' => array_values($this->events),
            'all_websites' => $this->allWebsites,
            'group_ids' => $this->allWebsites ? [] : $groups,
            'website_ids' => $this->allWebsites ? [] : $websites,
        ];
    }

    /**
     * @return Collection<int, Group>
     */
    protected function choices(): Collection
    {
        $user = auth()->user();

        return Group::query()->visibleTo($user)
            ->with(['websites' => fn ($query) => $query->visibleTo($user)->orderBy('name')])
            ->orderBy('name')->get();
    }
}
