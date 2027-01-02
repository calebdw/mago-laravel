<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Support;

use Mago\Sdk\Span;
use Mago\Sdk\Syntax\Node;

/**
 * A call like `SendInvoice::dispatch(1)->onQueue('mail')`.
 */
final class PendingJob
{
    /**
     * @param Node $expression The whole chain.
     * @param Span $span The `dispatch` in it.
     * @param bool|null $afterCommit What the chain says about that, if anything.
     */
    public function __construct(
        public readonly string $class,
        public readonly Node $expression,
        public readonly Span $span,
        public readonly ?bool $afterCommit,
        public readonly ?string $connection,
    ) {}
}
