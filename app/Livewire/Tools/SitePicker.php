<?php

namespace App\Livewire\Tools;

use App\Livewire\PanelComponent;
use App\Models\Website;
use App\Services\MemberGuard;
use Illuminate\Contracts\View\View;

/**
 * Files, Terminal, and Database in the menu of an invited account: its own websites instead of the
 * tools for the whole server.
 */
class SitePicker extends PanelComponent
{
    public const TOOLS = ['files' => 'File manager', 'terminal' => 'Terminal', 'database' => 'Database'];

    public string $tool = 'files';

    public function mount(string $tool): void
    {
        abort_unless(isset(self::TOOLS[$tool]), 404);

        $this->tool = $tool;
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.tools.site-picker', [
            'rows' => $this->tool === 'database'
                ? MemberGuard::databases($user)->values()->map(fn (array $database): array => [
                    'name' => $database['website']?->name ?? $database['name'],
                    'detail' => $database['name'],
                    'url' => route('database.show', $database['name']),
                ])
                : Website::query()->visibleTo($user, $this->tool)->with('group')->orderBy('name')->get()->map(fn (Website $website): array => [
                    'name' => $website->name,
                    'detail' => $website->group?->name,
                    'url' => route('websites.show', ['website' => $website, 'tab' => $this->tool]),
                ]),
        ])->layout('layouts.app')->title(self::TOOLS[$this->tool]);
    }
}
