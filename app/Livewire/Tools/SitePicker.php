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
        $websites = $this->tool === 'database'
            ? MemberGuard::databaseWebsites($user)
            : Website::query()->visibleTo($user, $this->tool)->with('group')->orderBy('name')->get();

        return view('livewire.tools.site-picker', [
            'websites' => $websites->map(fn (Website $website): array => [
                'website' => $website,
                'url' => $this->tool === 'database'
                    ? route('database.show', $website->db_name)
                    : route('websites.show', ['website' => $website, 'tab' => $this->tool]),
            ]),
        ])->layout('layouts.app')->title(self::TOOLS[$this->tool]);
    }
}
