<?php

declare(strict_types=1);

namespace CalebDW\MagoLaravel\Tests;

use CalebDW\MagoLaravel\Linter\LinterRules;
use CalebDW\MagoLaravel\Linter\RuleDefinitions;
use Mago\Sdk\Reporting\Safety;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_map;
use function basename;
use function chdir;
use function copy;
use function count;
use function dirname;
use function exec;
use function file_get_contents;
use function file_put_contents;
use function getcwd;
use function glob;
use function implode;
use function is_file;
use function json_decode;
use function sort;
use function sprintf;
use function unlink;

final class LinterFixTest extends TestCase
{
    private const DIRECTORY = __DIR__ . '/../corpus/lint/';

    private const FILE = self::DIRECTORY . 'Lint.php';

    protected function tearDown(): void
    {
        if (is_file(self::FILE)) {
            unlink(self::FILE);
        }
    }

    /** @return iterable<string, array{string, int, Safety}> */
    public static function rules(): iterable
    {
        yield 'abort-if' => ['abort-if', 8, Safety::Safe];
        yield 'environment-check' => ['environment-check', 9, Safety::Safe];
        yield 'filled-blank' => ['filled-blank', 6, Safety::Safe];
        yield 'nullsafe-optional' => ['nullsafe-optional', 19, Safety::PotentiallyUnsafe];
        yield 'permanent-redirect' => ['permanent-redirect', 3, Safety::Safe];
        yield 'redirect-helper' => ['redirect-helper', 8, Safety::Safe];
        yield 'report-if' => ['report-if', 2, Safety::Safe];
        yield 'resolve' => ['resolve', 3, Safety::Safe];
        yield 'today' => ['today', 4, Safety::Safe];
        yield 'validation-rule-list' => ['validation-rule-list', 8, Safety::Safe];
    }

    #[DataProvider('rules')]
    public function testItFixesWhatTheRuleReports(string $rule, int $count, Safety $safety): void
    {
        $before = self::DIRECTORY . $rule . '.before.stub';
        $after = self::DIRECTORY . $rule . '.after.stub';
        copy($before, self::FILE);

        /** @var array{issues: list<mixed>} $report */
        $report = json_decode($this->lint($rule, '--reporting-format json 2>/dev/null'), associative: true);
        self::assertCount($count, $report['issues']);

        $output = $this->lint($rule, '--fix 2>&1');
        self::assertFileEquals($safety === Safety::Safe ? $after : $before, self::FILE, $output);

        $output = $this->lint($rule, '--fix --potentially-unsafe 2>&1');
        self::assertFileEquals($after, self::FILE, $output);

        $output = $this->lint($rule, '--fix --potentially-unsafe 2>&1');
        self::assertFileEquals($after, self::FILE, 'A second run has nothing left to do. ' . $output);

        $lines = [];
        $status = 1;
        exec('php -l ' . self::FILE . ' 2>&1', $lines, $status);
        self::assertSame(0, $status, implode("\n", $lines));
    }

    public function testItOnlyTrustsTheNameOfAVariableWhenAskedTo(): void
    {
        $code = "<?php\n\n\$request->validate(['a' => '%s']);\n\$this->validate(\$request, ['a' => '%s']);\n";
        file_put_contents(self::FILE, sprintf($code, 'required|string', 'required|string'));

        $this->lint('validation-rule-list', '--fix 2>&1');
        self::assertStringEqualsFile(self::FILE, sprintf($code, 'required|string', 'required|string'));

        $this->lint('validation-rule-list', '--fix --potentially-unsafe 2>&1');
        self::assertStringNotContainsString('|', (string) file_get_contents(self::FILE));
    }

    public function testItTellsYourFunctionsFromThoseOfLaravel(): void
    {
        copy(self::DIRECTORY . 'shadowed.stub', self::FILE);

        $this->lint('today', '--fix 2>&1');
        $this->lint('filled-blank', '--fix 2>&1');

        $contents = (string) file_get_contents(self::FILE);
        self::assertStringContainsString("\n\\today();\n! blank(\$name);\n\\filled(\$name);\n", $contents);
    }

    public function testEveryRuleIsTestedAndOff(): void
    {
        $files = glob(self::DIRECTORY . '*.before.stub');
        $tested = array_map(
            static fn(string $file): string => RuleDefinitions::PREFIX . basename($file, suffix: '.before.stub'),
            $files === false ? [] : $files,
        );
        $rules = [];
        foreach (LinterRules::all() as $rule) {
            $rules[] = $rule->getDefinition()->code;
            self::assertFalse($rule->getDefinition()->defaultEnabled);
        }

        sort($tested);
        sort($rules);
        self::assertSame($rules, $tested);
        self::assertCount(count($rules), [...self::rules()]);
    }

    private function lint(string $rule, string $options): string
    {
        $output = [];
        $directory = (string) getcwd();
        chdir(dirname(self::DIRECTORY));
        exec(
            dirname(__DIR__, levels: 2)
            . '/vendor/bin/mago --config lint.toml lint --only '
            . RuleDefinitions::PREFIX
            . "{$rule} {$options}",
            $output,
        );
        chdir($directory);

        return implode("\n", $output);
    }
}
