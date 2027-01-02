<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Linter;

use CalebDW\MagoLaravel\Linter\Rules\AnonymousMigrationRule;
use CalebDW\MagoLaravel\Linter\Rules\ConditionalHelperRule;
use CalebDW\MagoLaravel\Linter\Rules\DefaultAuthorizeRule;
use CalebDW\MagoLaravel\Linter\Rules\EnvironmentCheckRule;
use CalebDW\MagoLaravel\Linter\Rules\FacadeAliasRule;
use CalebDW\MagoLaravel\Linter\Rules\FilledBlankRule;
use CalebDW\MagoLaravel\Linter\Rules\NullsafeOptionalRule;
use CalebDW\MagoLaravel\Linter\Rules\PermanentRedirectRule;
use CalebDW\MagoLaravel\Linter\Rules\QueueableTraitRule;
use CalebDW\MagoLaravel\Linter\Rules\RedirectHelperRule;
use CalebDW\MagoLaravel\Linter\Rules\RelationTypeRule;
use CalebDW\MagoLaravel\Linter\Rules\ResolveRule;
use CalebDW\MagoLaravel\Linter\Rules\ScopeTypeRule;
use CalebDW\MagoLaravel\Linter\Rules\TodayRule;
use CalebDW\MagoLaravel\Linter\Rules\ValidationRuleListRule;
use Mago\Sdk\Linter\Rule;

/**
 * The rules for `mago lint`. They only look at the code, so none of them needs your application.
 */
final class LinterRules
{
    /** @return list<Rule> */
    public static function all(): array
    {
        return [
            new AnonymousMigrationRule(),
            new ConditionalHelperRule('abort'),
            new ConditionalHelperRule('report'),
            new DefaultAuthorizeRule(),
            new EnvironmentCheckRule(),
            new FacadeAliasRule(),
            new FilledBlankRule(),
            new NullsafeOptionalRule(),
            new PermanentRedirectRule(),
            new QueueableTraitRule(),
            new RedirectHelperRule(),
            new RelationTypeRule(),
            new ResolveRule(),
            new ScopeTypeRule(),
            new TodayRule(),
            new ValidationRuleListRule(),
        ];
    }
}
