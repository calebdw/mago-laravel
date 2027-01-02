<?php

declare(strict_types=1);

namespace App\Skeleton;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

/** Doc blocks as they come with Laravel, or as they did in older versions. */
final class EventServiceProvider extends ServiceProvider
{
    /** @var array<class-string, array<int, class-string>> */
    protected $listen = [Registered::class => []];
}

final class Membership extends Model
{
    /** @var string */
    protected $table = 'membership';

    /**
     * @mago-expect analysis:incompatible-property-type
     *
     * @var int
     */
    protected $connection = 1;
}

/** @extends Factory<User> */
final class PersonFactory extends Factory
{
    /** @var string */
    protected $model = User::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [];
    }
}
