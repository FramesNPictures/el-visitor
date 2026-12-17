<?php

namespace FNP\ElVisitor;

use FNP\ElVisitor\Console\VisitorMmdbCommand;
use FNP\ElVisitor\Http\Controllers\BrowserDataController;
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Services\BrowserScript;
use FNP\ElVisitor\Services\VisitorService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

class ElVisitorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/visitor.php', 'visitor');

        $this->app->singleton(VisitorService::class);
        $this->app->singleton(Visitor::class, fn () => app(VisitorService::class)->visitor());
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->registerBladeDirective();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/visitor.php' => config_path('visitor.php'),
            ], 'config');

            $this->commands([VisitorMmdbCommand::class]);
        }
    }

    protected function registerRoutes(): void
    {
        if ($this->app->routesAreCached() || ! config('visitor.browser.enabled', true)) {
            return;
        }

        Route::post(config('visitor.browser.path', 'api/v1/visitor'), BrowserDataController::class)
            ->middleware(config('visitor.browser.middleware', ['web']))
            ->name('visitor.browser');
    }

    protected function registerBladeDirective(): void
    {
        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade): void {
            $blade->directive(
                'visitor',
                fn (?string $arguments) => '<?php echo app(' . BrowserScript::class . "::class)->render({$arguments}); ?>",
            );
        });
    }
}
