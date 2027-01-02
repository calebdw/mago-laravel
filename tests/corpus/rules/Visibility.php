<?php

declare(strict_types=1);

namespace Corpus\Rules;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

interface HasPublished
{
    /** @param Builder<Folder> $query */
    public function scopePublished(Builder $query): void;
}

trait Archives
{
    /** @param Builder<Folder> $query */
    abstract public function scopeArchived(Builder $query): void;
}

class Folder extends Model implements HasPublished
{
    use Archives;

    /** @param Builder<self> $query */
    protected function scopeActive(Builder $query): void
    {
        $query->whereKey(1);
    }

    /** @param Builder<self> $query */
    public function scopePublished(Builder $query): void
    {
        $query->whereKey(1);
    }

    /** @param Builder<self> $query */
    public function scopeArchived(Builder $query): void
    {
        $query->whereKey(1);
    }

    public function scopeOf(string $name): string
    {
        return $name;
    }

    public function scopes(): string
    {
        return 'none';
    }

    /** @return Attribute<string, never> */
    public static function plain(): Attribute
    {
        return Attribute::get(static fn(): string => 'plain');
    }

    /** @return Attribute<string, never> */
    public function build(string $name): Attribute
    {
        return Attribute::get(static fn(): string => $name);
    }

    /** @param Builder<self> $query */
    // @mago-expect analysis:laravel/eloquent/laravel-model-method-visibility
    public function scopeOpen(Builder $query): void
    {
        $query->whereKey(1);
    }

    /** @param Builder<self> $query */
    #[Scope]
    // @mago-expect analysis:laravel/eloquent/laravel-model-method-visibility
    public function closed(Builder $query): void
    {
        $query->whereKey(1);
    }

    /** @param Builder<self> $query */
    // @mago-expect analysis:laravel/eloquent/laravel-model-method-visibility
    // @mago-expect analysis:unused-method
    private function scopeHidden(Builder $query): void
    {
        $query->whereKey(1);
    }

    /** @return Attribute<string, never> */
    // @mago-expect analysis:laravel/eloquent/laravel-model-method-visibility
    public function title(): Attribute
    {
        return Attribute::get(static fn(): string => 'title');
    }

    /** @return Attribute<string, never> */
    protected function subtitle(): Attribute
    {
        return Attribute::get(static fn(): string => 'subtitle');
    }
}

final class Drawer extends Folder
{
    public function scopeOpen(Builder $query): void
    {
        $query->whereKey(2);
    }
}

final class NoModel
{
    /** @param Builder<Folder> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereKey(1);
    }
}
