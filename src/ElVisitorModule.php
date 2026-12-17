<?php

namespace FNP\ElVisitor;

use Fnp\ElModule\ElModule;
use Fnp\ElModule\Features\ModuleConfigMerge;
use Fnp\ElModule\Features\ModuleConsoleCommands;
use Fnp\ElModule\Features\ModuleRoutesCustom;
use Fnp\ElModule\Features\ModuleSingletons;
use FNP\ElVisitor\Console\VisitorMmdbCommand;
use FNP\ElVisitor\Http\Controllers\BrowserDataController;
use FNP\ElVisitor\Models\Visitor;
use FNP\ElVisitor\Services\BrowserScript;
use FNP\ElVisitor\Services\VisitorService;
use Illuminate\Routing\Router;
use Illuminate\View\Compilers\BladeCompiler;

class ElVisitorModule extends ElModule
{
    use ModuleConfigMerge;
    use ModuleConsoleCommands;
    use ModuleRoutesCustom;
    use ModuleSingletons;

    public function boot(): void
    {
        parent::boot();

        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade): void {
            $blade->directive(
                'visitor',
                fn (?string $arguments) => '<?php echo app(' . BrowserScript::class . "::class)->render({$arguments}); ?>",
            );
        });
    }

    public function defineCustomRoutes(Router $router): void
    {
        if ( ! config('visitor.browser.enabled', true)) {
            return;
        }

        $router->post(config('visitor.browser.path', 'api/v1/visitor'), BrowserDataController::class)
            ->middleware(config('visitor.browser.middleware', ['web']))
            ->name('visitor.browser');
    }

    public function defineSingletons(): array
    {
        return [
            VisitorService::class => VisitorService::class,
            Visitor::class => fn () => app(VisitorService::class)->visitor(),
        ];
    }

    public function defineConfigMergeFiles(): array
    {
        $this->publishes([
            __DIR__ . '/../config/visitor.php' => config_path('visitor.php'),
        ], 'config');

        return [
            'visitor' => __DIR__ . '/../config/visitor.php',
        ];
    }

    public function defineConsoleCommands(): array
    {
        return [
            VisitorMmdbCommand::class,
        ];
    }
}
