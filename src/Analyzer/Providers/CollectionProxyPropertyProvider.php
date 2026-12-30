<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Analyzer\Providers;

use CalebDW\MagoLaravel\Support\CollectionProxyHelper;
use CalebDW\MagoLaravel\Support\ColumnHelper;
use Illuminate\Support\HigherOrderCollectionProxy;
use Mago\Sdk\Analyzer\PropertyTarget;
use Mago\Sdk\Analyzer\PropertyType;
use Mago\Sdk\Analyzer\PropertyTypeProvider;
use Mago\Sdk\Analyzer\PropertyTypeProviderContext;

/**
 * Types `$users->map->name`.
 */
final class CollectionProxyPropertyProvider implements PropertyTypeProvider
{
    public function __construct(
        private readonly CollectionProxyHelper $proxies,
        private readonly ColumnHelper $columns,
    ) {}

    public function getTargets(): array
    {
        return [PropertyTarget::allProperties(HigherOrderCollectionProxy::class)];
    }

    public function getPropertyType(PropertyTypeProviderContext $context): ?PropertyType
    {
        $proxy = $this->proxies->getProxy($context->access->receiverType);
        $member = $proxy === null
            ? null
            : $this->proxies->getUnknownItem($proxy) ?? $this->columns->getType(
                $proxy->value,
                $context->access->property,
                $context->codebase,
            );

        return $proxy === null || $member === null
            ? null
            : new PropertyType($this->proxies->getResult($proxy, $member));
    }
}
