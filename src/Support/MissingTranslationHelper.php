<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use CalebDW\MagoLaravel\Rule;
use Illuminate\Contracts\Translation\Translator as TranslatorContract;
use Illuminate\Support\Str;
use Illuminate\Translation\Translator;
use Mago\Sdk\Analyzer\NodeAnalysisContext;
use Mago\Sdk\Reporting\Issue;
use Mago\Sdk\Reporting\Level;
use Mago\Sdk\Syntax\CallExpression;
use Throwable;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_unique;
use function array_values;
use function basename;
use function glob;
use function is_string;
use function preg_match;
use function sprintf;

/**
 * Finds keys like `messages.welcome` that no language has.
 */
final class MissingTranslationHelper
{
    /** @var list<string>|null */
    private ?array $locales = null;

    public function __construct(
        private readonly Application $application,
    ) {}

    public function check(CallExpression $call, NodeAnalysisContext $context): void
    {
        $argument = $call->getArgument(0, 'key');
        if ($argument === null || $argument->unpacked) {
            return;
        }

        foreach (LiteralHelper::getStrings($context->argumentTypes[$argument->index] ?? null) as $key) {
            if (!$this->isMissing($key)) {
                continue;
            }

            $context->report(
                Level::Error,
                Rule::MissingTranslation->value,
                Issue::new(sprintf('None of your languages have `%s`.', $key), $argument->value->span),
            );
        }
    }

    /** Anything that is not a key, such as `Save changes`, may well be its own translation. */
    private function isMissing(string $key): bool
    {
        if (preg_match('/^(?:[\w-]+::)?[\w\/-]+(?:\.[\w-]+)+$/', $key) !== 1) {
            return false;
        }

        try {
            $translator = $this->application->boot()->make(TranslatorContract::class);
            if (!$translator instanceof Translator || !$this->isNamespaceKnown($translator, $key)) {
                return false;
            }

            foreach ($this->getLocales() as $locale) {
                if ($translator->has($key, $locale)) {
                    return false;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /** The package behind `shop::messages.welcome` may not be loaded while Mago runs. */
    private function isNamespaceKnown(Translator $translator, string $key): bool
    {
        $namespace = Str::before($key, '::');

        return $namespace === $key || array_key_exists($namespace, $translator->getLoader()->namespaces());
    }

    /** @return list<string> */
    private function getLocales(): array
    {
        if ($this->locales !== null) {
            return $this->locales;
        }

        $files = glob($this->application->boot()->langPath('*'));
        $locales = [
            $this->application->config('app.locale'),
            $this->application->config('app.fallback_locale'),
            ...array_map(
                static fn(string $file): string => basename($file, suffix: '.json'),
                $files === false ? [] : $files,
            ),
        ];

        return $this->locales = array_values(array_unique(array_filter($locales, is_string(...))));
    }
}
