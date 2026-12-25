<?php declare(strict_types=1);
/*
 * This file is part of sebastian/global-state.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\GlobalState;

use function array_keys;
use function define;
use function ini_get;
use function ini_set;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(CodeExporter::class)]
#[UsesClass(ExcludeList::class)]
#[UsesClass(Snapshot::class)]
final class CodeExporterTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{string, mixed}>
     */
    public static function valueProvider(): array
    {
        return [
            'null' => [
                'NULL',
                null,
            ],
            'empty array' => [
                <<<'EOT'
array (
)
EOT,
                [],
            ],
            'array with scalar' => [
                <<<'EOT'
array (
  0 => 'bar',
)
EOT,
                ['bar'],
            ],
            'array with null' => [
                <<<'EOT'
array (
  0 => NULL,
)
EOT,
                [null],
            ],
            'nested array with scalar' => [
                "array (\n  'bar' => \n  array (\n    0 => 'baz',\n  ),\n)",
                ['bar' => ['baz']],
            ],
            'object' => [
                <<<'EOT'
unserialize('O:8:"stdClass":0:{}')
EOT,
                new stdClass,
            ],
            'array with object' => [
                <<<'EOT'
unserialize('a:1:{i:0;O:8:"stdClass":0:{}}')
EOT,
                [new stdClass],
            ],
            'nested array with object' => [
                <<<'EOT'
unserialize('a:1:{s:3:"bar";a:1:{i:0;O:8:"stdClass":0:{}}}')
EOT,
                ['bar' => [new stdClass]],
            ],
            'array with object that is followed by scalar' => [
                <<<'EOT'
unserialize('a:2:{i:0;O:8:"stdClass":0:{}i:1;s:3:"bar";}')
EOT,
                [new stdClass, 'bar'],
            ],
            'nested array with object that is followed by scalar' => [
                <<<'EOT'
unserialize('a:2:{i:0;a:1:{i:0;O:8:"stdClass":0:{}}i:1;s:3:"bar";}')
EOT,
                [[new stdClass], 'bar'],
            ],
        ];
    }

    public function testCanExportGlobalVariablesToCode(): void
    {
        $expected = <<<'EOT'
call_user_func(
    function ()
    {
        foreach (array_keys($GLOBALS) as $key) {
            unset($GLOBALS[$key]);
        }
    }
);

$GLOBALS['foo'] = 'bar';

EOT;

        $this->cleanGlobals();
        $GLOBALS['foo'] = 'bar';

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);
        $exporter = new CodeExporter;

        $this->assertSame($expected, $exporter->globalVariables($snapshot));
    }

    public function testCanExportGlobalVariableWithArrayThatContainsItselfToCode(): void
    {
        $array         = ['key' => 'value'];
        $array['self'] = &$array;

        $this->cleanGlobals();
        $GLOBALS['foo'] = $array;

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);
        $exporter = new CodeExporter;

        unset($GLOBALS['foo']);

        $this->assertStringContainsString(
            '$GLOBALS[\'foo\'] = unserialize(\'a:2:{s:3:"key";s:5:"value";s:4:"self";a:2:{s:3:"key";s:5:"value";s:4:"self";R:3;}}\');',
            $exporter->globalVariables($snapshot),
        );
    }

    #[DataProvider('valueProvider')]
    public function testCanExportGlobalVariableWithValueToCode(string $expected, mixed $value): void
    {
        $this->cleanGlobals();
        $GLOBALS['foo'] = $value;

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);
        $exporter = new CodeExporter;

        $this->assertStringEndsWith(
            "\n\n\$GLOBALS['foo'] = " . $expected . ";\n",
            $exporter->globalVariables($snapshot),
        );
    }

    public function testExportsOnlyCodeThatUnsetsGlobalVariablesWhenSnapshotDoesNotContainGlobalVariables(): void
    {
        $expected = <<<'EOT'
call_user_func(
    function ()
    {
        foreach (array_keys($GLOBALS) as $key) {
            unset($GLOBALS[$key]);
        }
    }
);


EOT;

        $this->assertSame($expected, (new CodeExporter)->globalVariables($this->emptySnapshot()));
    }

    public function testCanExportIniSettingsToCode(): void
    {
        $iniSettingName = 'display_errors';
        ini_set($iniSettingName, '1');
        $iniValue = ini_get($iniSettingName);

        $snapshot = new Snapshot(null, false, false, false, false, false, false, false, true, false);

        $export = (new CodeExporter)->iniSettings($snapshot);

        $pattern = "/@ini_set\('{$iniSettingName}', '{$iniValue}'\);/";

        $this->assertMatchesRegularExpression(
            $pattern,
            $export,
        );
    }

    public function testDoesNotExportCodeForIniSettingsWhenSnapshotDoesNotContainIniSettings(): void
    {
        $this->assertSame('', (new CodeExporter)->iniSettings($this->emptySnapshot()));
    }

    public function testCanExportConstantsToCode(): void
    {
        define('FOO', 'BAR');

        $snapshot = new Snapshot(null, false, false, true, false, false, false, false, false, false);

        $exporter = new CodeExporter;

        $this->assertStringContainsString(
            "if (!defined('FOO')) define('FOO', 'BAR');",
            $exporter->constants($snapshot),
        );
    }

    public function testEscapesConstantNamesWhenExportingToCode(): void
    {
        define("evil' . phpinfo() . '", true);

        $snapshot = new Snapshot(null, false, false, true, false, false, false, false, false, false);

        $exporter = new CodeExporter;

        $code = $exporter->constants($snapshot);

        $this->assertStringContainsString(
            "if (!defined('evil\\' . phpinfo() . \\'')) define('evil\\' . phpinfo() . \\'', true);",
            $code,
        );

        $this->assertStringNotContainsString(
            "if (!defined('evil' . phpinfo() . '')",
            $code,
        );
    }

    public function testDoesNotExportCodeForConstantsWhenSnapshotDoesNotContainConstants(): void
    {
        $this->assertSame('', (new CodeExporter)->constants($this->emptySnapshot()));
    }

    private function emptySnapshot(): Snapshot
    {
        return new Snapshot(null, false, false, false, false, false, false, false, false, false);
    }

    /**
     * @see https://github.com/sebastianbergmann/global-state/issues/31
     * @see https://wiki.php.net/rfc/restrict_globals_usage
     */
    private function cleanGlobals(): void
    {
        foreach (array_keys($GLOBALS) as $key) {
            if ($key === 'GLOBALS') {
                continue;
            }

            unset($GLOBALS[$key]);
        }
    }
}
