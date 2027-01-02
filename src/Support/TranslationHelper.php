<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Analyzer\Types\TypeParser;
use Illuminate\Contracts\Translation\Translator;
use Mago\Sdk\Analyzer\Invocation;
use Mago\Sdk\Analyzer\Type;

use function is_array;
use function rescue;

/**
 * Knows whether a translation is a line or a whole group of them.
 */
final class TranslationHelper
{
    public function __construct(
        private readonly Application $application,
    ) {}

    public function getType(Invocation $invocation): ?Type
    {
        $key = $invocation->getArgument(0, '$key', 'key')?->type?->getLiteralString();
        if ($key === null) {
            return null;
        }

        /** @var mixed $line */
        $line = rescue(fn(): mixed => $this->application->boot()->make(Translator::class)->get($key), report: false);

        // Laravel gives back the key of a line that is not there.
        return is_array($line) ? Type::array(TypeParser::arrayKey(), Type::mixed()) : Type::string();
    }
}
