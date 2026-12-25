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

use function class_alias;
use function fclose;
use function fopen;
use function get_declared_classes;
use function spl_autoload_call;
use ArrayObject;
use Countable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\GlobalState\TestFixture\ChildClassWithStaticProperties;
use SebastianBergmann\GlobalState\TestFixture\ExcludedClass;
use SebastianBergmann\GlobalState\TestFixture\ExcludedInterface;
use SebastianBergmann\GlobalState\TestFixture\ParentClassWithStaticProperties;
use SebastianBergmann\GlobalState\TestFixture\SnapshotClass;
use SebastianBergmann\GlobalState\TestFixture\SnapshotClassTyped;
use SebastianBergmann\GlobalState\TestFixture\SnapshotClassTypedNotInitialised;
use SebastianBergmann\GlobalState\TestFixture\SnapshotTrait;
use stdClass;

#[CoversClass(Snapshot::class)]
#[UsesClass(ExcludeList::class)]
final class SnapshotTest extends TestCase
{
    private ExcludeList $excludeList;

    protected function setUp(): void
    {
        $this->excludeList = new ExcludeList;
    }

    public function testStaticAttributes(): void
    {
        SnapshotClass::init();

        $this->excludeAllLoadedClassesExceptClass(SnapshotClass::class);

        $snapshot = new Snapshot($this->excludeList, false, true, false, false, false, false, false, false, false);

        $expected = [
            SnapshotClass::class => [
                'string'  => 'string',
                'objects' => [new stdClass],
            ],
        ];

        $this->assertEquals($expected, $snapshot->staticProperties());
    }

    public function testStaticNotInitialisedAttributes(): void
    {
        /**
         * @noinspection PhpExpressionResultUnusedInspection
         *
         * @phpstan-ignore new.resultUnused
         */
        new SnapshotClassTypedNotInitialised;

        $this->excludeAllLoadedClassesExceptClass(SnapshotClassTypedNotInitialised::class);

        $snapshot = new Snapshot($this->excludeList, false, true, false, false, false, false, false, false, false);

        $expected = [
            SnapshotClassTypedNotInitialised::class => [
                'bool' => true,
            ],
        ];

        $this->assertEquals($expected, $snapshot->staticProperties());
    }

    public function testStaticInitialisedAttributes(): void
    {
        SnapshotClassTyped::init();

        $this->excludeAllLoadedClassesExceptClass(SnapshotClassTyped::class);

        $snapshot = new Snapshot($this->excludeList, false, true, false, false, false, false, false, false, false);

        $expected = [
            SnapshotClassTyped::class => [
                'bool'   => true,
                'string' => 'string',
            ],
        ];

        $this->assertEquals($expected, $snapshot->staticProperties());
    }

    public function testInheritedStaticPropertiesAreOnlyIncludedForClassThatDeclaresThem(): void
    {
        ChildClassWithStaticProperties::$inherited = 'configured';

        $snapshot         = new Snapshot($this->excludeList, false, true, false, false, false, false, false, false, false);
        $staticProperties = $snapshot->staticProperties();

        $this->assertArrayHasKey(ParentClassWithStaticProperties::class, $staticProperties);
        $this->assertArrayHasKey(ChildClassWithStaticProperties::class, $staticProperties);
        $this->assertSame(['inherited' => 'configured', 'redeclared' => 'parent'], $staticProperties[ParentClassWithStaticProperties::class]);
        $this->assertSame(['redeclared' => 'child'], $staticProperties[ChildClassWithStaticProperties::class]);
    }

    public function testInheritedStaticPropertiesAreNotIncludedWhenClassThatDeclaresThemIsExcluded(): void
    {
        ChildClassWithStaticProperties::$inherited = 'configured';

        $this->excludeAllLoadedClassesExceptClass(ChildClassWithStaticProperties::class);

        $snapshot = new Snapshot($this->excludeList, false, true, false, false, false, false, false, false, false);

        $expected = [
            ChildClassWithStaticProperties::class => [
                'redeclared' => 'child',
            ],
        ];

        $this->assertSame($expected, $snapshot->staticProperties());
    }

    public function testConstructorExcludesAspectsWhenTheyShouldNotBeIncluded(): void
    {
        $snapshot = new Snapshot(
            $this->excludeList,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
            false,
        );

        $this->assertCount(0, $snapshot->constants());
        $this->assertCount(0, $snapshot->functions());
        $this->assertCount(0, $snapshot->globalVariables());
        $this->assertCount(0, $snapshot->includedFiles());
        $this->assertCount(0, $snapshot->iniSettings());
        $this->assertCount(0, $snapshot->interfaces());
        $this->assertCount(0, $snapshot->staticProperties());
        $this->assertCount(0, $snapshot->superGlobalArrays());
        $this->assertCount(0, $snapshot->superGlobalVariables());
        $this->assertCount(0, $snapshot->traits());
    }

    public function testExcludeListCanBeAccessed(): void
    {
        $snapshot = new Snapshot(
            $this->excludeList,
            false,
            false,
            true,
            false,
            false,
            false,
            false,
            false,
            false,
        );

        $this->assertSame($this->excludeList, $snapshot->excludeList());
    }

    public function testGlobalVariableWithIntegerName(): void
    {
        $GLOBALS[5] = 'value';
        $GLOBALS[6] = 'value';

        $this->excludeList->addGlobalVariable('6');

        try {
            $snapshot = new Snapshot($this->excludeList, true, false, false, false, false, false, false, false, false);
        } finally {
            unset($GLOBALS[5], $GLOBALS[6]);
        }

        $this->assertArrayHasKey(5, $snapshot->globalVariables());
        $this->assertArrayNotHasKey(6, $snapshot->globalVariables());
    }

    public function testGlobalVariablesWithClosedResourcesAreNotIncluded(): void
    {
        $resource = fopen('php://memory', 'r');

        $this->assertIsResource($resource);

        fclose($resource);

        $object           = new stdClass;
        $object->property = $resource;

        $GLOBALS['closedResource']           = $resource;
        $GLOBALS['arrayWithClosedResource']  = [$resource];
        $GLOBALS['objectWithClosedResource'] = $object;

        try {
            $snapshot = new Snapshot($this->excludeList, true, false, false, false, false, false, false, false, false);
        } finally {
            unset($GLOBALS['closedResource'], $GLOBALS['arrayWithClosedResource'], $GLOBALS['objectWithClosedResource']);
        }

        $this->assertArrayNotHasKey('closedResource', $snapshot->globalVariables());
        $this->assertArrayNotHasKey('arrayWithClosedResource', $snapshot->globalVariables());
        $this->assertArrayNotHasKey('objectWithClosedResource', $snapshot->globalVariables());
    }

    public function testGlobalVariableWithArrayThatContainsItselfIsIncluded(): void
    {
        $array         = ['key' => 'value'];
        $array['self'] = &$array;

        $GLOBALS['arrayThatContainsItself'] = $array;

        try {
            $snapshot = new Snapshot($this->excludeList, true, false, false, false, false, false, false, false, false);
        } finally {
            unset($GLOBALS['arrayThatContainsItself']);
        }

        $this->assertArrayHasKey('arrayThatContainsItself', $snapshot->globalVariables());

        $copy = $snapshot->globalVariables()['arrayThatContainsItself'];

        $this->assertIsArray($copy);
        $this->assertSame('value', $copy['key']);
        $this->assertIsArray($copy['self']);
        $this->assertIsArray($copy['self']['self']);
        $this->assertSame('value', $copy['self']['self']['key']);
    }

    public function testGlobalVariableWithArrayThatContainsItselfAndClosureIsNotIncluded(): void
    {
        $array = [
            'closure' => static function (): void
            {
            },
        ];

        $array['self'] = &$array;

        $GLOBALS['arrayThatContainsItselfAndClosure'] = $array;

        try {
            $snapshot = new Snapshot($this->excludeList, true, false, false, false, false, false, false, false, false);
        } finally {
            unset($GLOBALS['arrayThatContainsItselfAndClosure']);
        }

        $this->assertArrayNotHasKey('arrayThatContainsItselfAndClosure', $snapshot->globalVariables());
    }

    public function testConstants(): void
    {
        $snapshot = new Snapshot($this->excludeList, false, false, true, false, false, false, false, false, false);

        $this->assertArrayHasKey('GLOBALSTATE_TESTSUITE', $snapshot->constants());
    }

    public function testFunctions(): void
    {
        $snapshot  = new Snapshot($this->excludeList, false, false, false, true, false, false, false, false, false);
        $functions = $snapshot->functions();

        $this->assertContains('sebastianbergmann\globalstate\testfixture\snapshotfunction', $functions);
        $this->assertNotContains('assert', $functions);
    }

    public function testClasses(): void
    {
        $snapshot = new Snapshot($this->excludeList, false, false, false, false, true, false, false, false, false);
        $classes  = $snapshot->classes();

        $this->assertContains(TestCase::class, $classes);
        $this->assertNotContains(Exception::class, $classes);
    }

    public function testInterfaces(): void
    {
        /**
         * @noinspection PhpExpressionResultUnusedInspection
         *
         * @phpstan-ignore new.resultUnused
         */
        new ExcludedClass;

        $snapshot   = new Snapshot($this->excludeList, false, false, false, false, false, true, false, false, false);
        $interfaces = $snapshot->interfaces();

        $this->assertContains(ExcludedInterface::class, $interfaces);
        $this->assertNotContains(Countable::class, $interfaces);
    }

    public function testClassesAndInterfacesThatWereDeclaredBeforeAliasForInternalClassOrInterfaceAreIncluded(): void
    {
        /**
         * @noinspection PhpExpressionResultUnusedInspection
         *
         * @phpstan-ignore new.resultUnused
         */
        new ExcludedClass;

        class_alias(ArrayObject::class, 'SebastianBergmann\GlobalState\TestFixture\AliasForInternalClass');
        class_alias(Countable::class, 'SebastianBergmann\GlobalState\TestFixture\AliasForInternalInterface');

        $snapshot = new Snapshot($this->excludeList, false, false, false, false, true, true, false, false, false);

        $this->assertContains(ExcludedClass::class, $snapshot->classes());
        $this->assertNotContains(ArrayObject::class, $snapshot->classes());
        $this->assertContains(ExcludedInterface::class, $snapshot->interfaces());
        $this->assertNotContains(Countable::class, $snapshot->interfaces());
    }

    public function testTraits(): void
    {
        spl_autoload_call('SebastianBergmann\GlobalState\TestFixture\SnapshotTrait');

        $snapshot = new Snapshot($this->excludeList, false, false, false, false, false, false, true, false, false);

        $this->assertContains(SnapshotTrait::class, $snapshot->traits());
    }

    public function testIniSettings(): void
    {
        $snapshot    = new Snapshot($this->excludeList, false, false, false, false, false, false, false, true, false);
        $iniSettings = $snapshot->iniSettings();

        $this->assertArrayHasKey('date.timezone', $iniSettings);
        $this->assertEquals('Etc/UTC', $iniSettings['date.timezone']);
    }

    public function testIncludedFiles(): void
    {
        $snapshot = new Snapshot($this->excludeList, false, false, false, false, false, false, false, false, true);
        $this->assertContains(__FILE__, $snapshot->includedFiles());
    }

    private function excludeAllLoadedClassesExceptClass(string $excludedClass): void
    {
        foreach (get_declared_classes() as $class) {
            if ($class === $excludedClass) {
                continue;
            }

            $this->excludeList->addClass($class);
        }
    }
}
