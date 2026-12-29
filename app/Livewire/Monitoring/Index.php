<?php

namespace App\Livewire\Monitoring;

use App\Livewire\PanelComponent;
use App\Models\SiteIssue;
use App\Models\Website;
use App\Services\SiteMetrics;
use Livewire\Attributes\Url;

/**
 * Every website at a glance: up or down, traffic, errors, speed, and threats over the last 24
 * hours. The Issues, Performance and Logs tabs show GlitchTip's data here, in the panel.
 */
class Index extends PanelComponent
{
    /** overview, issues, performance or logs (the last three come from GlitchTip). */
    #[Url(history: true)]
    public string $tab = 'overview';

    public function render(SiteMetrics $metrics)
    {
        if (! in_array($this->tab, ['overview', 'issues', 'performance', 'logs'], true)) {
            $this->tab = 'overview';
        }

        $user = auth()->user();

        // The other tabs show GlitchTip's data of every website; a member's websites have their own.
        if (! $user->hasFullAccess()) {
            $this->tab = 'overview';
        }

        $websites = Website::query()->visibleTo($user, 'monitoring')->with('group')->orderBy('name')->get();
        $overview = $metrics->overview($websites);
        $openIssues = SiteIssue::query()
            ->whereIn('website_id', $websites->modelKeys())
            ->where('status', 'open')
            ->selectRaw('website_id, count(*) as total')
            ->groupBy('website_id')
            ->pluck('total', 'website_id');

        return view('livewire.monitoring.index', [
            'full' => $user->hasFullAccess(),
            'websites' => $websites,
            'overview' => $overview,
            'openIssues' => $openIssues,
            'totals' => [
                'up' => collect($overview)->where('up', true)->count(),
                'checked' => collect($overview)->whereNotNull('up')->count(),
                'requests' => collect($overview)->sum('requests'),
                'server_errors' => collect($overview)->sum('server_errors'),
                'issues' => (int) $openIssues->sum(),
                'threats' => collect($overview)->sum('threats'),
            ],
        ])->layout('layouts.app')->title('Monitoring');
    }
}
