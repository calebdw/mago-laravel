<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel;

/**
 * The checks an application can turn on. Those in `defaults()` are always on.
 *
 * @mago-expect lint:too-many-enum-cases
 */
enum Rule: string
{
    /** Reports `$user->where()`. */
    case ModelForwardingToBuilder = 'laravel-model-forwarding-to-builder';

    /** Reports `User::where()`. */
    case ModelStaticForwardingToBuilder = 'laravel-model-static-forwarding-to-builder';

    /** Reports `User::with('psots')`. */
    case RelationExistence = 'laravel-relation-existence';

    /** Reports `Storage::disk('s4')`. */
    case UndefinedConfigName = 'laravel-undefined-config-name';

    /** Reports `$this->option('foce')` in a command. */
    case UndefinedCommandInput = 'laravel-undefined-command-input';

    /** Reports `User::make()`. */
    case ModelMake = 'laravel-model-make';

    /** Reports names in `$appends` that have no accessor. */
    case ModelAppends = 'laravel-model-appends';

    /** Reports `->get()->count()`. */
    case UnnecessaryCollectionCall = 'laravel-unnecessary-collection-call';

    /** Reports `toArray()` on a collection where `all()` does the same. */
    case UnnecessaryToArray = 'laravel-unnecessary-to-array';

    /** Reports `env()` outside of the config files. */
    case EnvCallOutsideConfig = 'laravel-env-call-outside-config';

    /** Reports `value()` and `with()` calls that do nothing. */
    case UselessConstruct = 'laravel-useless-construct';

    /** Reports `SendInvoice::dispatch('a')` when the job takes something else. */
    case DispatchArguments = 'laravel-dispatch-arguments';

    /** Reports `__('messages.welcom')` when none of your languages have it. */
    case MissingTranslation = 'laravel-missing-translation';

    /** Reports unique jobs without a `uniqueId()`, although they get something to work on. */
    case UniqueJobUniqueId = 'laravel-unique-job-unique-id';

    /** Reports unique jobs that do not say how long their lock lasts. */
    case UniqueJobUniqueFor = 'laravel-unique-job-unique-for';

    /** Reports jobs with a model in them that do not use `SerializesModels`. */
    case JobSerializesModels = 'laravel-job-serializes-models';

    /** Reports batchable jobs that keep running when their batch is cancelled. */
    case BatchableJobChecksCancellation = 'laravel-batchable-job-checks-cancellation';

    /** Reports `Bus::batch([new SendInvoice()])` when that job is not batchable. */
    case BatchedJobIsBatchable = 'laravel-batched-job-is-batchable';

    /** Reports unique jobs in a batch, where nothing keeps them unique. */
    case BatchedUniqueJob = 'laravel-batched-unique-job';

    /** Reports jobs dispatched in `DB::transaction()` without `->afterCommit()`. */
    case DispatchInTransactionAfterCommit = 'laravel-dispatch-in-transaction-after-commit';

    /** Reports scopes and accessors that are public, while only Laravel calls them. */
    case ModelMethodVisibility = 'laravel-model-method-visibility';

    /** Reports `Config::string('app.debug')`, as that is a boolean. */
    case ConfigAccessor = 'laravel-config-accessor';

    /** Reports deferred service providers without a `provides()` method. */
    case DeferredProviderProvides = 'laravel-deferred-provider-provides';

    /** Reports `Auth::user()` where you could use `$request->user()`. */
    case AuthInRequestScope = 'laravel-auth-in-request-scope';

    /** Reports singletons that hold on to the container, the request or the config. */
    case OctaneCompatibility = 'laravel-octane-compatibility';

    /** Reports `$posts->count() === 0`. */
    case CollectionCountComparison = 'laravel-collection-count-comparison';

    /** Reports `! $posts->contains($post)`. */
    case NegatedCollectionCall = 'laravel-negated-collection-call';

    /** Reports `use HasFactory;` without `@use HasFactory<UserFactory>`. */
    case MissingFactoryType = 'laravel-missing-factory-type';

    /** Reports `where('title', 'ilike', $search)`. */
    case WhereIlikeComparison = 'laravel-where-ilike-comparison';

    /** Reports `where('deleted_at', null)`. */
    case WhereNullComparison = 'laravel-where-null-comparison';

    /** Reports `orderBy('created_at', 'desc')`. */
    case OrderByCreatedAt = 'laravel-order-by-created-at';

    /**
     * These only report what is certainly missing.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::RelationExistence, self::UndefinedCommandInput];
    }
}
