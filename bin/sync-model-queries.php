<?php

declare(strict_types=1);

use Illuminate\Database\Concerns\BuildsQueries;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use PHPStan\PhpDocParser\Ast\ConstExpr\ConstFetchNode;
use PHPStan\PhpDocParser\Ast\Node;
use PHPStan\PhpDocParser\Ast\NodeTraverser as DocTraverser;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Ast\Type\ArrayShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\GenericTypeNode;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\ObjectShapeItemNode;
use PHPStan\PhpDocParser\Ast\Type\ThisTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

require dirname(__DIR__) . '/vendor/autoload.php';

const KEYWORDS = [
    'array', 'array-key', 'bool', 'boolean', 'callable', 'callable-string', 'class-string', 'double', 'enum-string',
    'false', 'float', 'int', 'integer', 'iterable', 'key-of', 'list', 'literal-string', 'lowercase-string', 'max', 'min', 'mixed',
    'model-property', 'negative-int', 'never', 'non-empty-array', 'non-empty-list', 'non-empty-string',
    'non-falsy-string', 'non-negative-int', 'null', 'numeric', 'numeric-string', 'object', 'positive-int', 'resource',
    'scalar', 'string', 'true', 'value-of', 'void',
];

/**
 * Reads the doc blocks of a file, with every type fully qualified and
 * expressed in terms of `TModel`.
 */
final class DocReader
{
    /** @var array<string, array{NameResolver, array<string, Stmt\ClassLike>}> */
    private array $files = [];

    private readonly PhpDocParser $parser;

    private readonly Lexer $lexer;

    public function __construct()
    {
        $config = new ParserConfig([]);
        $constants = new ConstExprParser($config);
        $this->parser = new PhpDocParser($config, new TypeParser($config, $constants), $constants);
        $this->lexer = new Lexer($config);
    }

    public function read(string $file, string $class, string $method, string $receiver): ?PhpDocNode
    {
        [$resolver, $classes] = $this->files[$file] ??= $this->parse($file);
        $doc = ($classes[$class] ?? null)?->getMethod($method)?->getDocComment();
        if ($doc === null) {
            return null;
        }

        $node = $this->parser->parse(new TokenIterator($this->lexer->tokenize($doc->getText())));
        $templates = ['TModel'];
        foreach ($node->getTemplateTagValues() as $template) {
            $templates[] = $template->name;
        }

        $resolve = function (string $name) use ($resolver, $class, $templates, $receiver): string {
            return match (true) {
                in_array($name, $templates, true), in_array(strtolower($name), KEYWORDS, true) => $name,
                $name === 'TValue' && $class === BuildsQueries::class => 'TModel',
                in_array($name, ['static', 'self', '$this'], true) => $receiver,
                default => '\\' . ltrim(
                    $resolver->getNameContext()->getResolvedClassName(
                        $name[0] === '\\'
                            ? new PhpParser\Node\Name\FullyQualified(substr($name, 1))
                            : new PhpParser\Node\Name($name),
                    )->toString(),
                    '\\',
                ),
            };
        };

        $visitor = new class($resolve) extends AbstractNodeVisitor {
            public function __construct(
                private readonly Closure $resolve,
            ) {}

            public function enterNode(Node $node): ?Node
            {
                if (
                    ($node instanceof ArrayShapeItemNode || $node instanceof ObjectShapeItemNode)
                    && $node->keyName instanceof IdentifierTypeNode
                ) {
                    $node->keyName = new PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode(
                        $node->keyName->name,
                        PHPStan\PhpDocParser\Ast\ConstExpr\ConstExprStringNode::SINGLE_QUOTED,
                    );
                }

                if ($node instanceof ConstFetchNode && $node->className !== '') {
                    $node->className = ($this->resolve)($node->className);
                }

                return null;
            }

            public function leaveNode(Node $node): ?Node
            {
                return match (true) {
                    $node instanceof ThisTypeNode => new IdentifierTypeNode(($this->resolve)('$this')),
                    $node instanceof GenericTypeNode && str_contains($node->type->name, '<') => $node->type,
                    $node instanceof IdentifierTypeNode => new IdentifierTypeNode(($this->resolve)($node->name)),
                    default => null,
                };
            }
        };

        [$resolved] = (new DocTraverser([$visitor]))->traverse([$node]);

        return $resolved;
    }

    /** @return array{NameResolver, array<string, Stmt\ClassLike>} */
    private function parse(string $file): array
    {
        $resolver = new NameResolver();
        $statements = (new NodeTraverser($resolver))->traverse(
            (new ParserFactory())->createForNewestSupportedVersion()->parse((string) file_get_contents($file)) ?? [],
        );

        $classes = [];
        foreach ((new NodeFinder())->findInstanceOf($statements, Stmt\ClassLike::class) as $class) {
            $classes[(string) $class->namespacedName] = $class;
        }

        return [$resolver, $classes];
    }
}

/** @return array<string, string> */
function patch_files(string $directory): array
{
    $classes = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $directory,
        FilesystemIterator::SKIP_DOTS,
    )) as $file) {
        $statements = (new NodeTraverser(new NameResolver()))->traverse(
            (new ParserFactory())
                ->createForNewestSupportedVersion()
                ->parse((string) file_get_contents($file->getPathname())) ?? [],
        );
        foreach ((new NodeFinder())->findInstanceOf($statements, Stmt\ClassLike::class) as $class) {
            $classes[(string) $class->namespacedName] = $file->getPathname();
        }
    }

    return $classes;
}

/** Finds the class or trait whose source holds the method. */
function declaring_class(ReflectionMethod $method): ReflectionClass
{
    $class = $method->getDeclaringClass();
    $pending = $class->getTraits();
    while ($pending !== []) {
        $trait = array_shift($pending);
        if ($trait->getFileName() === $method->getFileName()) {
            return $trait;
        }

        $pending = [...$pending, ...$trait->getTraits()];
    }

    return $class;
}

function native_type(?ReflectionType $type, string $receiver): ?string
{
    return match (true) {
        $type === null => null,
        $type instanceof ReflectionNamedType => ($type->allowsNull() && !in_array($type->getName(), ['mixed', 'null'], true) ? 'null|' : '')
            . match (true) {
                in_array($type->getName(), ['static', 'self'], true) => $receiver,
                $type->isBuiltin() => $type->getName(),
                default => '\\' . $type->getName(),
            },
        $type instanceof ReflectionUnionType => implode('|', array_map(
            static fn(ReflectionType $member): string => (string) native_type($member, $receiver),
            $type->getTypes(),
        )),
        default => 'mixed',
    };
}

function default_value(mixed $value): string
{
    return match (true) {
        is_array($value) => '[' . implode(', ', array_map(default_value(...), $value)) . ']',
        $value === null => 'null',
        default => var_export($value, true),
    };
}

$autoload = $argv[1] ?? '';
if (!is_file($autoload)) {
    fwrite(STDERR, "Usage: php bin/sync-model-queries.php <laravel>/vendor/autoload.php\n");

    exit(1);
}

require $autoload;

$major = explode('.', Illuminate\Foundation\Application::VERSION)[0];
$patches = patch_files(dirname(__DIR__) . '/patches/laravel-' . $major);
$reader = new DocReader();
$builder = '\\' . EloquentBuilder::class . '<TModel>';
$passthru = array_map(strtolower(...), (new ReflectionClass(EloquentBuilder::class))->getDefaultProperties()['passthru']);
$methods = [];

foreach ([EloquentBuilder::class => $builder, QueryBuilder::class => '\\' . QueryBuilder::class] as $class => $receiver) {
    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $name = $method->getName();
        if (
            $method->isStatic()
            || str_starts_with($name, '__')
            || array_key_exists($name, $methods)
            || method_exists(Model::class, $name) && (new ReflectionMethod(Model::class, $name))->isPublic()
        ) {
            continue;
        }

        $declaring = declaring_class($method);
        $sourceName = $method->getName();
        $docs = array_values(array_filter([
            array_key_exists($class, $patches) ? $reader->read($patches[$class], $class, $name, $receiver) : null,
            array_key_exists($declaring->getName(), $patches)
                ? $reader->read($patches[$declaring->getName()], $declaring->getName(), $sourceName, $receiver)
                : null,
            $reader->read((string) $declaring->getFileName(), $declaring->getName(), $sourceName, $receiver),
        ]));

        $parameterTypes = [];
        $templates = [];
        $return = null;
        foreach ($docs as $doc) {
            $used = false;
            foreach (['@phpstan-param', '@param'] as $tag) {
                foreach ($doc->getParamTagValues($tag) as $parameter) {
                    if (!array_key_exists($parameter->parameterName, $parameterTypes)) {
                        $parameterTypes[$parameter->parameterName] = (string) $parameter->type;
                        $used = true;
                    }
                }
            }

            foreach (['@phpstan-return', '@return'] as $tag) {
                foreach ($doc->getReturnTagValues($tag) as $value) {
                    $used = $used || $return === null;
                    $return ??= (string) $value->type;
                }
            }

            foreach ($used ? $doc->getTemplateTagValues() : [] as $template) {
                $templates[$template->name] ??= '@template ' . $template;
            }
        }

        $return ??= native_type($method->getReturnType(), $receiver) ?? 'mixed';
        if ($class === QueryBuilder::class && !in_array(strtolower($name), $passthru, true)) {
            $return = $builder;
        }

        $tags = array_values($templates);
        $signature = [];
        foreach ($method->getParameters() as $parameter) {
            $variable = '$' . $parameter->getName();
            $variadic = $parameter->isVariadic() ? '...' : '';
            $type = $parameterTypes[$variable] ?? native_type($parameter->getType(), $receiver) ?? 'mixed';
            $tags[] = "@param {$type} {$variadic}{$variable}";
            $signature[] = ($parameter->isPassedByReference() ? '&' : '') . $variadic . $variable
                . ($parameter->isDefaultValueAvailable() ? ' = ' . default_value($parameter->getDefaultValue()) : '');
        }

        $tags[] = '@return ' . $return;
        $methods[$name] = sprintf(
            "/**\n     * %s\n     */\npublic function %s(%s) {}\n",
            implode("\n     * ", $tags),
            $name,
            implode(', ', $signature),
        );
    }
}

ksort($methods);
$code = "<?php\n\nnamespace CalebDW\\MagoLaravel\\Stubs;\n\n"
    . "/**\n * The builder methods a model forwards, generated by bin/sync-model-queries.php.\n *\n"
    . " * @template TModel of \\Illuminate\\Database\\Eloquent\\Model\n */\nabstract class ModelQueries\n{\n"
    . implode("\n", $methods) . "}\n";

$target = dirname(__DIR__) . '/stubs/laravel-' . $major;
if (!is_dir($target)) {
    mkdir($target, recursive: true);
}

file_put_contents(
    $target . '/ModelQueries.php',
    (new Standard())->prettyPrintFile((new ParserFactory())->createForNewestSupportedVersion()->parse($code) ?? []) . "\n",
);
printf("Laravel %s: %d forwarded methods\n", $major, count($methods));
