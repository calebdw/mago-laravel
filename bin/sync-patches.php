<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Builder;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Replaces `name<...>` with the result of a callback given its top level arguments.
 *
 * @param Closure(list<string>): string $replace
 */
function replace_generic(string $text, string $name, Closure $replace): string
{
    while (preg_match('/(?<![\w-])' . preg_quote($name, '/') . '</', $text, $match, PREG_OFFSET_CAPTURE) === 1) {
        $start = $match[0][1];
        $open = $start + strlen($match[0][0]);
        $depth = 1;
        $arguments = [''];

        for ($i = $open; $depth > 0; $i++) {
            $character = $text[$i] ?? throw new RuntimeException("Unbalanced `{$name}` type.");
            $depth += match ($character) {
                '<', '(', '{' => 1,
                '>', ')', '}' => -1,
                default => 0,
            };

            if ($depth === 0) {
                break;
            }

            if ($character === ',' && $depth === 1) {
                $arguments[] = '';

                continue;
            }

            $arguments[count($arguments) - 1] .= $character;
        }

        $text = substr($text, 0, $start) . $replace(array_map(trim(...), $arguments)) . substr($text, $i + 1);
    }

    return $text;
}

function convert_types(string $doc): string
{
    $doc = (string) preg_replace('/^\h*\*\h*@phpstan-type MorphTypes<.*\R/m', '', $doc);
    $doc = replace_generic(
        $doc,
        'MorphTypes',
        static fn(array $arguments): string => sprintf(
            'class-string<%1$s>|%2$s|array<int, class-string<%1$s>|%2$s>',
            ...$arguments,
        ),
    );
    // Mago does not resolve a condition within a parameter.
    $doc = (string) preg_replace('/\(\$operator is null \? static : [^)]+\)/', 'static', $doc);
    // Mago has no union of which one matching member is enough.
    $doc = replace_generic($doc, '__benevolent', static fn(array $arguments): string => $arguments[0]);
    $doc = replace_generic($doc, 'model-property', static fn(array $_): string => 'string');
    $doc = replace_generic($doc, 'eager-load-of', static fn(array $_): string => 'array<array-key, mixed>|string');
    $doc = replace_generic(
        $doc,
        'builder-of',
        static fn(array $arguments): string => '\Illuminate\Database\Eloquent\Builder<' . $arguments[0] . '>',
    );
    $doc = replace_generic(
        $doc,
        'collection-of',
        static fn(array $arguments): string => '\Illuminate\Database\Eloquent\Collection<int, ' . $arguments[0] . '>',
    );

    return str_replace(
        ['view-string', 'object{TAccessor:', '@method static bool restore()'],
        ['string', 'object{pivot:', '@method bool restore()'],
        $doc,
    );
}

/**
 * Aligns stubs with the installed framework, as Mago rejects a patch that
 * declares anything the original does not.
 */
$visitor = new class extends NodeVisitorAbstract {
    /** @var list<string> */
    public array $dropped = [];

    /** @var array<class-string, array<string, array<string, string>>> */
    public array $closures = [];

    public function enterNode(Node $node): ?Node
    {
        $doc = $node->getDocComment();
        if ($doc !== null) {
            $node->setDocComment(new Doc(convert_types($doc->getText())));
        }

        return null;
    }

    public function leaveNode(Node $node): ?int
    {
        if (!$node instanceof Stmt\ClassLike) {
            return null;
        }

        $name = $node->namespacedName?->toString() ?? '';
        $exists = match (true) {
            $node instanceof Stmt\Interface_ => interface_exists($name),
            $node instanceof Stmt\Trait_ => trait_exists($name),
            $node instanceof Stmt\Enum_ => enum_exists($name),
            default => class_exists($name) && !enum_exists($name),
        };

        if (!$exists) {
            $this->dropped[] = $name;

            return NodeVisitor::REMOVE_NODE;
        }

        // Without it, the macros of Eloquent look like those of the query it mixes in.
        if ($name === Builder::class) {
            $doc = $node->getDocComment()?->getText() ?? "/**\n */";
            $node->setDocComment(new Doc((string) preg_replace(
                '#\s*\*/$#',
                "\n * @method static void macro(string \$name, object|callable \$macro)\n */",
                $doc,
            )));
        }

        /** @var class-string $name */
        $this->alignClassLike($node, new ReflectionClass($name));

        // This says nothing that the original does not.
        return $node->stmts === [] && $node->getDocComment() === null ? NodeVisitor::REMOVE_NODE : null;
    }

    /** @param ReflectionClass<object> $original */
    private function alignClassLike(Stmt\ClassLike $class, ReflectionClass $original): void
    {
        $parent = $original->getParentClass() ?: null;
        $interfaces = array_map(
            static fn(string $name): FullyQualified => new FullyQualified($name),
            $this->directInterfaces($original),
        );

        if ($class instanceof Stmt\Class_) {
            $class->extends = $parent === null ? null : new FullyQualified($parent->getName());
            $class->implements = $interfaces;
        } elseif ($class instanceof Stmt\Interface_) {
            $class->extends = $interfaces;
        } elseif ($class instanceof Stmt\Enum_) {
            $class->implements = $interfaces;
        }

        $doc = $class->getDocComment();
        if ($doc !== null) {
            $parents = array_map(static fn(FullyQualified $name): string => $name->toString(), [
                ...($parent === null ? [] : [new FullyQualified($parent->getName())]),
                ...$interfaces,
            ]);
            $class->setDocComment(new Doc($this->withoutForeignParents($doc->getText(), $parents)));
        }

        $members = [];
        foreach ($class->stmts as $member) {
            if ($member instanceof Stmt\TraitUse) {
                continue;
            }

            if ($member instanceof Stmt\ClassMethod && !$this->matchesMethod($member, $original)) {
                $this->dropped[] = $original->getName() . '::' . $member->name->toString() . '()';

                continue;
            }

            if ($member instanceof Stmt\Property && !$this->matchesProperty($member, $original)) {
                $this->dropped[] = $original->getName() . '::$' . $member->props[0]->name->toString();

                continue;
            }

            if ($member instanceof Stmt\ClassMethod && !$class instanceof Stmt\Interface_ && !$member->isAbstract()) {
                $member->stmts ??= [];
            }

            $members[] = $member;
        }

        $class->stmts = $this->withClosureTypes($members, $original);
    }

    /**
     * @param list<Stmt> $members
     * @param ReflectionClass<object> $original
     *
     * @return list<Stmt>
     */
    private function withClosureTypes(array $members, ReflectionClass $original): array
    {
        $methods = $this->closures[$original->getName()] ?? [];
        unset($this->closures[$original->getName()]);
        foreach ($methods as $name => $parameters) {
            $isMethod = static fn(Node $node): bool => (
                $node instanceof Stmt\ClassMethod
                && $node->name->toString() === $name
            );
            $method = array_find($members, $isMethod);
            if ($method === null) {
                $method = $this->findOriginal($original)?->getMethod($name);
                if ($method === null) {
                    $this->dropped[] = $original->getName() . '::' . $name . '()';

                    continue;
                }

                $method->stmts = $method->stmts === null ? null : [];
                $members[] = $method;
            }

            $doc = $method->getDocComment()?->getText() ?? '';
            foreach ($parameters as $parameter => $types) {
                if ($parameter === '@template') {
                    preg_match_all('/(?:^|@template )(\w+)/', $types, $names);
                    $doc = (string) preg_replace('/\n\h*\* @template (?:' . implode('|', $names[1]) . ')\b.*/', '', $doc);
                    $doc = (string) preg_replace('/\n(?=\h*\* @param)/', "\n     * @template {$types}\n", $doc, limit: 1);

                    continue;
                }

                if ($parameter === '@return') {
                    $doc = $doc === '' ? "/**\n     * @return mixed\n     */" : $doc;
                    $doc = (string) preg_replace('/@return\h+\K.+/', addcslashes($types, '\\'), $doc, limit: 1);

                    continue;
                }

                // The whole type, for a parameter that is no closure or has no docblock.
                if (str_starts_with($types, '=')) {
                    $type = substr($types, 1);
                    $pattern = '/@param\h+\K.+?(?=\h+\$' . $parameter . '\b)/';
                    $doc = preg_match($pattern, $doc) === 1
                        ? (string) preg_replace($pattern, addcslashes($type, '\\'), $doc)
                        : (string) preg_replace(
                            '/\n(?=\h*\* @return)/',
                            "\n     * @param  " . addcslashes($type, '\\') . "  \\\${$parameter}\n",
                            $doc,
                            limit: 1,
                        );

                    continue;
                }

                $count = 0;
                $doc = (string) preg_replace_callback(
                    '/@param\h+\K.+?(?=\h+\$' . $parameter . '\b)/',
                    static function (array $match) use ($types, &$count): string {
                        return (string) preg_replace(
                            '/(?<![\w\\\\-])(\\\\?Closure|callable)(?![\w\\\\(-])/',
                            '($1(' . addcslashes($types, '\\') . '): mixed)',
                            $match[0],
                            count: $count,
                        );
                    },
                    $doc,
                );
                if ($count === 0 && !str_contains($doc, '$' . $parameter)) {
                    $line = '     * @param  \\Closure(' . $types . '): mixed  $' . $parameter . "\n";
                    $doc = (string) preg_replace_callback('/(?<=\n)(?=\h*\* @return)/', static fn(): string => $line, $doc, 1, $count);
                }

                if ($count !== 1) {
                    throw new RuntimeException("{$original->getName()}::{$name}() does not take a closure as \${$parameter}.");
                }
            }

            $method->setDocComment(new Doc($doc));
        }

        return $members;
    }

    /** @param list<string> $parents */
    private function isParent(string $name, array $parents): bool
    {
        foreach ($parents as $parent) {
            if ($parent === $name || str_ends_with($parent, '\\' . $name)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $parents */
    private function withoutForeignParents(string $doc, array $parents): string
    {
        $doc = (string) preg_replace('/@(?:phpstan|psalm)-require-(?:extends|implements)\h+[\w\\\\]+\h*/', '', $doc);

        return (string) preg_replace_callback(
            '/@(?:template-)?(?:extends|implements)\h+\\\\?([\w\\\\]+)<.*>\h*/',
            fn(array $match): string => $this->isParent($match[1], $parents) ? $match[0] : '',
            $doc,
        );
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return list<string>
     */
    private function directInterfaces(ReflectionClass $class): array
    {
        $declaration = $this->findOriginal($class);
        if ($declaration === null) {
            return $class->getInterfaceNames();
        }

        return array_map(static fn(Node\Name $name): string => $name->toString(), match (true) {
            $declaration instanceof Stmt\Class_, $declaration instanceof Stmt\Enum_ => $declaration->implements,
            $declaration instanceof Stmt\Interface_ => $declaration->extends,
            default => [],
        });
    }

    /** @param ReflectionClass<object> $class */
    private function findOriginal(ReflectionClass $class): ?Stmt\ClassLike
    {
        $file = $class->getFileName();
        if ($file === false) {
            return null;
        }

        $traverser = new NodeTraverser(new NameResolver());
        $statements = $traverser->traverse((new ParserFactory())
            ->createForNewestSupportedVersion()
            ->parse((string) file_get_contents($file)) ?? []);

        return (new NodeFinder())->findFirst(
            $statements,
            static fn(Node $node): bool => (
                $node instanceof Stmt\ClassLike
                && $node->namespacedName?->toString() === $class->getName()
            ),
        );
    }

    /** @param ReflectionClass<object> $original */
    private function matchesMethod(Stmt\ClassMethod $method, ReflectionClass $original): bool
    {
        $name = $method->name->toString();
        if (!$original->hasMethod($name)) {
            return false;
        }

        $reflection = $original->getMethod($name);

        return (
            $reflection->isStatic() === $method->isStatic()
            && $reflection->isPublic() === $method->isPublic()
            && $reflection->isPrivate() === $method->isPrivate()
            && array_map(
                static fn(ReflectionParameter $parameter): string => $parameter->getName(),
                $reflection->getParameters(),
            ) === array_map(static fn(Node\Param $parameter): mixed => $parameter->var->name ?? null, $method->params)
        );
    }

    /** @param ReflectionClass<object> $original */
    private function matchesProperty(Stmt\Property $property, ReflectionClass $original): bool
    {
        $name = $property->props[0]->name->toString();
        if (!$original->hasProperty($name)) {
            return false;
        }

        foreach ($original->getTraits() as $trait) {
            if ($trait->hasProperty($name)) {
                return false;
            }
        }

        $reflection = $original->getProperty($name);

        return (
            $reflection->isReadOnly() === $property->isReadonly()
            && $reflection->isStatic() === $property->isStatic()
            && $reflection->isPublic() === $property->isPublic()
        );
    }
};

/** @return array<string, string> */
function stub_files(string $directory): array
{
    if (!is_dir($directory)) {
        return [];
    }

    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
        $directory,
        FilesystemIterator::SKIP_DOTS,
    ));
    foreach ($iterator as $file) {
        if ($file->getExtension() === 'stub') {
            $files[substr($file->getPathname(), strlen($directory) + 1, -5)] = $file->getPathname();
        }
    }

    ksort($files);

    return $files;
}

$source = rtrim($argv[1] ?? '', '/');
$autoload = $argv[2] ?? '';
if (!is_dir($source . '/common') || !is_file($autoload)) {
    fwrite(STDERR, "Usage: php bin/sync-patches.php <phpstan-laravel>/stubs <laravel>/vendor/autoload.php\n");

    exit(1);
}

require $autoload;

$laravel = Illuminate\Foundation\Application::VERSION;
$files = stub_files($source . '/common');
$versions = array_map(basename(...), glob($source . '/[0-9]*', GLOB_ONLYDIR) ?: []);
usort($versions, version_compare(...));
foreach ($versions as $version) {
    if (version_compare($version, $laravel, '<=')) {
        $files = [...$files, ...stub_files($source . '/' . $version)];
    }
}

$target = dirname(__DIR__) . '/patches/laravel-' . explode('.', $laravel)[0];
if (is_dir($target)) {
    $existing = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($existing as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
}

$parser = (new ParserFactory())->createForNewestSupportedVersion();
$printer = new Standard();

$visitor->closures = require __DIR__ . '/closure-types.php';
foreach ($files as $name => $path) {
    $statements = $parser->parse((string) file_get_contents($path)) ?? [];
    $traverser = new NodeTraverser(new NameResolver(null, ['replaceNodes' => false]), $visitor);
    $output = $target . '/' . $name . '.php';

    if (!is_dir(dirname($output))) {
        mkdir(dirname($output), recursive: true);
    }

    file_put_contents($output, $printer->prettyPrintFile($traverser->traverse($statements)) . "\n");
}

// Those that phpstan-laravel has no stub for.
$remaining = '';
foreach (array_keys($visitor->closures) as $class) {
    $original = new ReflectionClass($class);
    $kind = match (true) {
        $original->isInterface() => 'interface',
        $original->isTrait() => 'trait',
        $original->isAbstract() => 'abstract class',
        default => 'class',
    };
    $remaining .= "namespace {$original->getNamespaceName()};\n{$kind} {$original->getShortName()} {}\n";
}

$traverser = new NodeTraverser(new NameResolver(null, ['replaceNodes' => false]), $visitor);
$statements = $traverser->traverse($parser->parse("<?php\n" . $remaining) ?? []);
file_put_contents($target . '/Closures.php', $printer->prettyPrintFile($statements) . "\n");

copy(__DIR__ . '/functions.stub', $target . '/Functions.php');

printf("Laravel %s: %d patches\n", $laravel, count($files));
foreach ($visitor->dropped as $symbol) {
    printf("  dropped %s\n", $symbol);
}
