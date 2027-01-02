<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Analyzer\Metadata\FunctionLikeMetadata;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use PhpToken;

use function file_get_contents;
use function in_array;
use function is_file;
use function substr;

use const T_COMMENT;
use const T_DOC_COMMENT;

/**
 * Reads the code of a method, which may be in another file.
 */
final class MethodTextReader
{
    /** @var array<string, string> */
    private array $files = [];

    public function __construct(
        private readonly Application $application,
    ) {}

    /** @return string The method without its comments, or nothing when it cannot be read. */
    public function read(FunctionLikeMetadata $method, NodeAnalysisContext $context): string
    {
        $file = $method->location->file ?? '';
        $contents = $file === $context->source->path ? $context->source->contents : $this->getContents($file);
        $span = $method->location->span;

        $code = '';
        foreach (PhpToken::tokenize('<?php ' . substr($contents, $span->start, $span->length())) as $token) {
            $code .= in_array($token->id, [T_COMMENT, T_DOC_COMMENT], strict: true) ? ' ' : $token->text;
        }

        return substr($code, offset: 6);
    }

    private function getContents(string $file): string
    {
        $path = is_file($file) ? $file : $this->application->basePath . '/' . $file;

        return $this->files[$path] ??= is_file($path) ? (string) file_get_contents($path) : '';
    }
}
