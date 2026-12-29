<?php

namespace App\Providers;

use App\Services\DisplayTime;
use App\Services\MemberGuard;
use App\Services\PanelWorker;
use App\Services\PortAllocator;
use App\Services\ServerProcesses;
use App\Services\UploadLimits;
use App\Support\ServerAddress;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Fresh per request (and per test), so a saved setting shows on the next page.
        $this->app->scoped(DisplayTime::class);
        // Per request: the listening ports are read once, and ports already handed out stay taken.
        $this->app->scoped(ServerProcesses::class);
        $this->app->scoped(PortAllocator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Invited accounts: what each page and action needs.
        $this->app->make(MemberGuard::class)->register();

        // The panel's queue worker says it is alive (see PanelWorker: the watchdog and the banner).
        Queue::looping(fn () => PanelWorker::beat());

        // A panel without a domain follows the server address set in Settings → General.
        config(['app.url' => ServerAddress::panelUrl((string) config('app.url'))]);

        // Behind a proxied DNS record Cloudflare is not a trusted proxy, so its header is not used:
        // a panel whose address is https:// on this host is https all the same.
        $panel = parse_url((string) config('app.url'));

        if (str_starts_with((string) request()->header('X-Forwarded-Proto'), 'https')
            || (($panel['scheme'] ?? '') === 'https' && ($panel['host'] ?? '') === request()->getHost())) {
            URL::forceScheme('https');
        }

        config([
            'livewire.temporary_file_upload.rules' => ['required', 'file', 'max:'.(UploadLimits::MEGABYTES * 1024)],
        ]);

        // Dates in the timezone and format from Settings → General: @datetime($at), @date, @time, @ago.
        foreach (['datetime', 'date', 'time', 'ago'] as $method) {
            Blade::directive($method, fn (string $expression): string => '<?php echo e(app(\\'.DisplayTime::class.'::class)->'.$method.'('.$expression.')); ?>');
        }
    }
}
