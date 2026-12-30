<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Generator;

use Illuminate\Database\Concerns\BuildsQueries;
use PhpParser\NameContext;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use PHPStan\PhpDocParser\Ast\NodeTraverser as DocTraverser;
use PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocNode;
use PHPStan\PhpDocParser\Lexer\Lexer;
use PHPStan\PhpDocParser\Parser\ConstExprParser;
use PHPStan\PhpDocParser\Parser\PhpDocParser;
use PHPStan\PhpDocParser\Parser\TokenIterator;
use PHPStan\PhpDocParser\Parser\TypeParser;
use PHPStan\PhpDocParser\ParserConfig;

use function file_get_contents;
use function in_array;
use function ltrim;
use function str_starts_with;
use function strtolower;
use function substr;

/**
 * Reads the doc block of a method, with every type fully qualified and in
 * terms of `TModel`.
 */
final class DocBlockReader
{
    private const KEYWORDS = [
        'array',
        'array-key',
        'bool',
        'boolean',
        'callable',
        'callable-string',
        'class-string',
        'double',
        'enum-string',
        'false',
        'float',
        'int',
        'integer',
        'iterable',
        'key-of',
        'list',
        'literal-string',
        'lowercase-string',
        'max',
        'min',
        'mixed',
        'model-property',
        'negative-int',
        'never',
        'non-empty-array',
        'non-empty-list',
        'non-empty-string',
        'non-falsy-string',
        'non-negative-int',
        'null',
        'numeric',
        'numeric-string',
        'object',
        'positive-int',
        'resource',
        'scalar',
        'string',
        'true',
        'value-of',
        'void',
    ];

    /** @var array<string, array{NameContext, array<string, ClassLike>}> */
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

    /** @param string $receiver What `$this` and `static` stand for. */
    public function read(string $file, string $class, string $method, string $receiver): ?PhpDocNode
    {
        $this->files[$file] ??= $this->parse($file);
        [$names, $classes] = $this->files[$file];
        $doc = ($classes[$class] ?? null)?->getMethod($method)?->getDocComment();
        if ($doc === null) {
            return null;
        }

        $node = $this->parser->parse(new TokenIterator($this->lexer->tokenize($doc->getText())));
        $templates = ['TModel'];
        foreach ($node->getTemplateTagValues() as $template) {
            $templates[] = $template->name;
        }

        $resolve = static fn(string $name): string => match (true) {
            in_array($name, $templates, strict: true),
            in_array(strtolower($name), self::KEYWORDS, strict: true),
                => $name,
            $name === 'TValue' && $class === BuildsQueries::class => 'TModel',
            in_array($name, ['static', 'self', '$this'], strict: true) => $receiver,
            default => self::qualify($name, $names),
        };

        (new DocTraverser([new DocTypeVisitor($resolve)]))->traverse([$node]);

        return $node;
    }

    private static function qualify(string $name, NameContext $names): string
    {
        $node = str_starts_with($name, '\\') ? new FullyQualified(substr($name, offset: 1)) : new Name($name);

        return '\\' . ltrim($names->getResolvedClassName($node)->toString(), characters: '\\');
    }

    /** @return array{NameContext, array<string, ClassLike>} */
    private function parse(string $file): array
    {
        $resolver = new NameResolver();
        $statements = (new NodeTraverser($resolver))->traverse((new ParserFactory())
            ->createForNewestSupportedVersion()
            ->parse((string) file_get_contents($file)) ?? []);

        $classes = [];
        foreach ((new NodeFinder())->findInstanceOf($statements, ClassLike::class) as $class) {
            $classes[(string) $class->namespacedName] = $class;
        }

        return [$resolver->getNameContext(), $classes];
    }
}
