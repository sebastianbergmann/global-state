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

use function array_fill_keys;
use function array_keys;
use function class_alias;
use function class_exists;
use function get_declared_classes;
use function ksort;
use function str_starts_with;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\GlobalState\TestFixture\ChildClassLoadedAfterSnapshot;
use SebastianBergmann\GlobalState\TestFixture\ClassLoadedAfterSnapshot;
use SebastianBergmann\GlobalState\TestFixture\ClassWithInstancePropertyLoadedAfterSnapshot;
use SebastianBergmann\GlobalState\TestFixture\ClassWithoutDefaultValueLoadedAfterSnapshot;
use SebastianBergmann\GlobalState\TestFixture\ClassWithPublicStaticProperty;
use SebastianBergmann\GlobalState\TestFixture\ExcludedClassLoadedAfterSnapshot;
use SebastianBergmann\GlobalState\TestFixture\ParentClassWithStaticProperties;

#[CoversClass(Restorer::class)]
#[UsesClass(ExcludeList::class)]
#[UsesClass(Snapshot::class)]
final class RestorerTest extends TestCase
{
    /**
     * @return non-empty-array<non-empty-string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function globalVariablesProvider(): array
    {
        return [
            'no global variables' => [
                [],
                [],
                [],
            ],
            'global variable that was changed' => [
                ['variable' => 'original'],
                ['variable' => 'original'],
                ['variable' => 'changed'],
            ],
            'global variable that was added' => [
                [],
                [],
                ['variable' => 'added'],
            ],
            'global variable that is excluded' => [
                ['excluded' => 'changed'],
                ['excluded' => 'original'],
                ['excluded' => 'changed'],
            ],
            'global variable named GLOBALS' => [
                ['GLOBALS' => 'changed'],
                ['GLOBALS' => 'original'],
                ['GLOBALS' => 'changed'],
            ],
            'element of super-global array that was changed' => [
                ['_GET' => ['key' => 'original']],
                ['_GET' => ['key' => 'original']],
                ['_GET' => ['key' => 'changed']],
            ],
            'element of super-global array that was added' => [
                ['_GET' => []],
                ['_GET' => []],
                ['_GET' => ['key' => 'added']],
            ],
            'element of super-global array that was removed' => [
                ['_GET' => ['key' => 'original']],
                ['_GET' => ['key' => 'original']],
                ['_GET' => []],
            ],
        ];
    }

    public static function setUpBeforeClass(): void
    {
        $GLOBALS['varBool'] = false;
        $GLOBALS['varNull'] = null;
        $_ENV['varNull']    = null;
        $_GET['varGet']     = 0;
    }

    public function testRestorerGlobalVariable(): void
    {
        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);
        $restorer = new Restorer;
        $restorer->restoreGlobalVariables($snapshot);

        $this->assertArrayHasKey('varBool', $GLOBALS);
        $this->assertEquals(false, $GLOBALS['varBool']);
        $this->assertArrayHasKey('varNull', $GLOBALS);
        $this->assertEquals(null, $GLOBALS['varNull']);
        $this->assertArrayHasKey('varNull', $_ENV);
        $this->assertEquals(null, $_ENV['varNull']);
        $this->assertArrayHasKey('varGet', $_GET);
        $this->assertEquals(0, $_GET['varGet']);
    }

    public function testIntegrationRestorerGlobalVariables(): void
    {
        $this->assertArrayHasKey('varBool', $GLOBALS);
        $this->assertEquals(false, $GLOBALS['varBool']);
        $this->assertArrayHasKey('varNull', $GLOBALS);
        $this->assertEquals(null, $GLOBALS['varNull']);
        $this->assertArrayHasKey('varNull', $_ENV);
        $this->assertEquals(null, $_ENV['varNull']);
        $this->assertArrayHasKey('varGet', $_GET);
        $this->assertEquals(0, $_GET['varGet']);
    }

    #[Depends('testIntegrationRestorerGlobalVariables')]
    public function testIntegrationRestorerGlobalVariables2(): void
    {
        $this->assertArrayHasKey('varBool', $GLOBALS);
        $this->assertEquals(false, $GLOBALS['varBool']);
        $this->assertArrayHasKey('varNull', $GLOBALS);
        $this->assertEquals(null, $GLOBALS['varNull']);
        $this->assertArrayHasKey('varNull', $_ENV);
        $this->assertEquals(null, $_ENV['varNull']);
        $this->assertArrayHasKey('varGet', $_GET);
        $this->assertEquals(0, $_GET['varGet']);
    }

    public function testRestoresGlobalVariableThatWasUnsetAfterSnapshotWasTaken(): void
    {
        $GLOBALS['variable'] = 'original';

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);

        unset($GLOBALS['variable']);

        $restorer = new Restorer;
        $restorer->restoreGlobalVariables($snapshot);

        $restored = $GLOBALS['variable'] ?? null;

        unset($GLOBALS['variable']);

        $this->assertSame('original', $restored);
    }

    public function testRestoresSuperGlobalArraysThatWereUnsetOrReplacedAfterSnapshotWasTaken(): void
    {
        $_COOKIE = ['key' => 'original'];
        $_POST   = ['key' => 'original'];

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);

        unset($_COOKIE);
        $_POST = 'not an array';

        $restorer = new Restorer;
        $restorer->restoreGlobalVariables($snapshot);

        $restoredCookie = $GLOBALS['_COOKIE'] ?? null;
        $restoredPost   = $GLOBALS['_POST'] ?? null;

        $_COOKIE = [];
        $_POST   = [];

        $this->assertSame(['key' => 'original'], $restoredCookie);
        $this->assertSame(['key' => 'original'], $restoredPost);
    }

    /**
     * @param array<string, mixed> $expected
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    #[DataProvider('globalVariablesProvider')]
    public function testRestoresGlobalVariables(array $expected, array $before, array $after): void
    {
        $excludeList = new ExcludeList;
        $excludeList->addGlobalVariable('excluded');

        $backup = $GLOBALS;

        try {
            $this->replaceGlobalVariables($before);

            $snapshot = new Snapshot($excludeList, true, false, false, false, false, false, false, false, false);

            $this->replaceGlobalVariables($after);

            $restorer = new Restorer;
            $restorer->restoreGlobalVariables($snapshot);

            $actual = $GLOBALS;
        } finally {
            $this->replaceGlobalVariables($backup);
        }

        // All super-global arrays exist after they were restored
        $expected += array_fill_keys($snapshot->superGlobalArrays(), []);

        ksort($expected);
        ksort($actual);

        $this->assertSame($expected, $actual);
    }

    public function testRestoresSuperGlobalArrayWithIntegerKeys(): void
    {
        $_POST = [5 => 'original', 6 => 'removed'];

        $snapshot = new Snapshot(null, true, false, false, false, false, false, false, false, false);

        $_POST = [5 => 'changed', 7 => 'added'];

        $restorer = new Restorer;
        $restorer->restoreGlobalVariables($snapshot);

        $restored = $_POST;
        $_POST    = [];

        $this->assertSame([5 => 'original', 6 => 'removed'], $restored);
    }

    public function testRestoresStaticProperties(): void
    {
        ClassWithPublicStaticProperty::$property = 'original';

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        ClassWithPublicStaticProperty::$property = 'changed';

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('original', ClassWithPublicStaticProperty::$property);
    }

    public function testDoesNotResetStaticPropertyWhenClassThatInheritsItIsLoadedAfterSnapshotWasTaken(): void
    {
        $this->assertFalse(class_exists(ChildClassLoadedAfterSnapshot::class, false));

        ParentClassWithStaticProperties::$inherited = 'configured';

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        $this->assertTrue(class_exists(ChildClassLoadedAfterSnapshot::class));

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('configured', ParentClassWithStaticProperties::$inherited);
    }

    public function testDoesNotResetStaticPropertyWhenAliasForItsClassIsCreatedAfterSnapshotWasTaken(): void
    {
        ParentClassWithStaticProperties::$inherited = 'configured';

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        class_alias(ParentClassWithStaticProperties::class, 'SebastianBergmann\GlobalState\TestFixture\Alias');

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('configured', ParentClassWithStaticProperties::$inherited);
    }

    public function testResetsStaticPropertiesOfClassThatIsLoadedAfterSnapshotWasTaken(): void
    {
        $this->assertFalse(class_exists(ClassLoadedAfterSnapshot::class, false));

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        ClassLoadedAfterSnapshot::$string   = 'changed';
        ClassLoadedAfterSnapshot::$nullable = 'changed';

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('default', ClassLoadedAfterSnapshot::$string);
        $this->assertNull(ClassLoadedAfterSnapshot::$nullable);
    }

    public function testDoesNotResetStaticPropertyWithoutDefaultValueOfClassThatIsLoadedAfterSnapshotWasTaken(): void
    {
        $this->assertFalse(class_exists(ClassWithoutDefaultValueLoadedAfterSnapshot::class, false));

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        ClassWithoutDefaultValueLoadedAfterSnapshot::$property = 'changed';

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('changed', ClassWithoutDefaultValueLoadedAfterSnapshot::$property);
    }

    public function testDoesNotResetInstancePropertyOfClassThatIsLoadedAfterSnapshotWasTaken(): void
    {
        $this->assertFalse(class_exists(ClassWithInstancePropertyLoadedAfterSnapshot::class, false));

        $snapshot = $this->snapshotStaticPropertiesOfFixtures();

        $object = new ClassWithInstancePropertyLoadedAfterSnapshot;

        $object->instance                                     = 'changed';
        ClassWithInstancePropertyLoadedAfterSnapshot::$static = 'changed';

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('changed', $object->instance);
        $this->assertSame('default', ClassWithInstancePropertyLoadedAfterSnapshot::$static);
    }

    public function testDoesNotResetExcludedStaticPropertyOfClassThatIsLoadedAfterSnapshotWasTaken(): void
    {
        $this->assertFalse(class_exists(ExcludedClassLoadedAfterSnapshot::class, false));

        $excludeList = new ExcludeList;
        $excludeList->addStaticProperty(ExcludedClassLoadedAfterSnapshot::class, 'property');

        $snapshot = $this->snapshotStaticPropertiesOfFixtures($excludeList);

        ExcludedClassLoadedAfterSnapshot::$property = 'changed';

        $restorer = new Restorer;
        $restorer->restoreStaticProperties($snapshot);

        $this->assertSame('changed', ExcludedClassLoadedAfterSnapshot::$property);
    }

    /**
     * @param array<mixed> $globalVariables
     */
    private function replaceGlobalVariables(array $globalVariables): void
    {
        foreach (array_keys($GLOBALS) as $key) {
            unset($GLOBALS[$key]);
        }

        foreach ($globalVariables as $key => $value) {
            $GLOBALS[$key] = $value;
        }
    }

    private function snapshotStaticPropertiesOfFixtures(ExcludeList $excludeList = new ExcludeList): Snapshot
    {
        foreach (get_declared_classes() as $className) {
            if (!str_starts_with($className, 'SebastianBergmann\GlobalState\TestFixture\\')) {
                $excludeList->addClass($className);
            }
        }

        return new Snapshot($excludeList, false, true, false, false, false, false, false, false, false);
    }
}
