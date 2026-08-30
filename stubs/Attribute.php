<?php

declare(strict_types=1);

namespace Illuminate\Database\Eloquent\Casts;

/**
 * @template-covariant TGet
 * @template TSet
 */
class Attribute
{
    /** @var (callable(mixed, array<string, mixed>): TGet)|null */
    public $get;

    /** @var (callable(TSet, array<string, mixed>): mixed)|null */
    public $set;

    public bool $withCaching = false;

    public bool $withObjectCaching = true;

    /**
     * @param (callable(mixed, array<string, mixed>): TGet)|null $get
     * @param (callable(TSet, array<string, mixed>): mixed)|null $set
     */
    public function __construct(?callable $get = null, ?callable $set = null)
    {
        $this->get = $get;
        $this->set = $set;
    }

    /**
     * @template TMakeGet
     * @template TMakeSet
     * @param (callable(mixed, array<string, mixed>): TMakeGet)|null $get
     * @param (callable(TMakeSet, array<string, mixed>): mixed)|null $set
     * @return Attribute<TMakeGet, TMakeSet>
     */
    public static function make(?callable $get = null, ?callable $set = null): static
    {
        return new static($get, $set);
    }

    /**
     * @template T
     * @param callable(mixed, array<string, mixed>): T $get
     * @return Attribute<T, never>
     */
    public static function get(callable $get)
    {
        return new static($get);
    }

    /**
     * @template T
     * @param callable(T, array<string, mixed>): mixed $set
     * @return Attribute<never, T>
     */
    public static function set(callable $set)
    {
        return new static(null, $set);
    }

    public function withoutObjectCaching(): static
    {
        $this->withObjectCaching = false;

        return $this;
    }

    public function shouldCache(): static
    {
        $this->withCaching = true;

        return $this;
    }
}
