<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Hooks;

use CalebDW\MagoLaravel\Generator\ModelQueriesGenerator;
use CalebDW\MagoLaravel\Generator\PatchIndex;
use CalebDW\MagoLaravel\Support\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\HigherOrderCollectionProxy;
use Mago\Sdk\Analyzer\InitializationContext;
use Mago\Sdk\Analyzer\InitializationHook;
use ReflectionClass;
use RuntimeException;

use function dirname;
use function explode;
use function file_get_contents;
use function is_dir;
use function preg_replace;

/**
 * Adds the classes that only exist during the analysis.
 */
final class AddStubs implements InitializationHook
{
    public function __construct(
        private readonly Application $application,
        private readonly bool $forwardModelCalls,
    ) {}

    public function initialize(InitializationContext $context): void
    {
        $this->application->boot();

        $major = explode('.', \Illuminate\Foundation\Application::VERSION)[0];
        $patches = dirname(__DIR__, levels: 3) . '/patches/laravel-' . $major;
        if (!is_dir($patches)) {
            throw new RuntimeException('Laravel ' . $major . ' is not supported yet.');
        }

        $context->addStub(
            'CountedFactory.php',
            "<?php\n\nnamespace CalebDW\\MagoLaravel\\Stubs;\n\ninterface CountedFactory {}\n",
        );

        // Its mixins claim that `$users->each->delete()` returns what `delete()` does.
        $context->addStub(
            'HigherOrderCollectionProxy.php',
            (string) preg_replace(
                '/^ \* @mixin .*\R/m',
                replacement: '',
                subject: $this->read((string) (new ReflectionClass(HigherOrderCollectionProxy::class))->getFileName()),
            ),
        );

        // Mago does not ask for the type of a declared property at the start of a
        // method, and all that is declared for this one is `mixed`.
        $context->addStub(
            'JsonResource.php',
            (string) preg_replace(
                ['/^\h+public \$resource;\R/m', '/\(public \$resource\)/'],
                replacement: ['', '(\$resource)'],
                subject: $this->read((string) (new ReflectionClass(JsonResource::class))->getFileName()),
            ),
        );

        if ($this->forwardModelCalls) {
            $this->forwardModelCalls($context, $patches);
        }
    }

    /**
     * Lets Mago see the builder methods a model forwards through `__callStatic()`.
     *
     * Patches cannot add a `@mixin`, so the installed model class is replaced by
     * a copy of itself that has one. The mixin is a class of its own because the
     * `static` of a mixed in builder would turn into the model.
     */
    private function forwardModelCalls(InitializationContext $context, string $patches): void
    {
        $count = 0;
        $model = preg_replace(
            '/^abstract class Model\b/m',
            replacement: "/** @mixin \\CalebDW\\MagoLaravel\\Stubs\\ModelQueries<static> */\n$0",
            subject: $this->read((string) (new ReflectionClass(Model::class))->getFileName()),
            limit: 1,
            count: $count,
        );
        if ($model === null || $count !== 1) {
            throw new RuntimeException('Your version of Laravel has a model class this extension does not recognize.');
        }

        $context->addStub('Model.php', $model);
        $context->addStub('ModelQueries.php', (new ModelQueriesGenerator(new PatchIndex($patches)))->generate());
    }

    private function read(string $file): string
    {
        $contents = file_get_contents($file);
        if ($contents === false) {
            throw new RuntimeException('Unable to read ' . $file . '.');
        }

        return $contents;
    }
}
