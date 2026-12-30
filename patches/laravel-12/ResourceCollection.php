<?php

namespace Illuminate\Http\Resources\Json;

class JsonResource implements \ArrayAccess, \JsonSerializable, \Illuminate\Contracts\Support\Responsable, \Illuminate\Contracts\Routing\UrlRoutable
{
}
/**
 * @template TKey of array-key = array-key
 * @template TResource = mixed
 *
 * @implements \IteratorAggregate<TKey, TResource>
 */
class ResourceCollection extends \Illuminate\Http\Resources\Json\JsonResource implements \Countable, \IteratorAggregate
{
    /** @var \Illuminate\Support\Collection<TKey, TResource>|null */
    public $collection;
    /** @return \ArrayIterator<TKey, TResource> */
    public function getIterator()
    {
    }
}
/**
 * @template TKey of array-key = array-key
 * @template TResource = mixed
 *
 * @extends ResourceCollection<TKey, TResource>
 */
class AnonymousResourceCollection extends \Illuminate\Http\Resources\Json\ResourceCollection
{
}
