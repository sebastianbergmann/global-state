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

use Countable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SebastianBergmann\GlobalState\TestFixture\ExcludedChildClass;
use SebastianBergmann\GlobalState\TestFixture\ExcludedClass;
use SebastianBergmann\GlobalState\TestFixture\ExcludedImplementor;
use SebastianBergmann\GlobalState\TestFixture\ExcludedInterface;
use SebastianBergmann\GlobalState\TestFixture\SnapshotClass;

#[CoversClass(ExcludeList::class)]
final class ExcludeListTest extends TestCase
{
    private ExcludeList $excludeList;

    /**
     * @return non-empty-array<non-empty-string, array{bool, ?non-empty-string, ?non-empty-string, ?non-empty-string}>
     */
    public static function rulesProvider(): array
    {
        $matchingPrefix    = 'SebastianBergmann\GlobalState\TestFixture\Excluded';
        $otherPrefix       = 'Vendor\Package';
        $matchingParent    = ExcludedClass::class;
        $otherParent       = SnapshotClass::class;
        $matchingInterface = ExcludedInterface::class;
        $otherInterface    = Countable::class;

        return [
            'prefix does not match'                                    => [false, $otherPrefix, null, null],
            'parent class does not match'                              => [false, null, $otherParent, null],
            'interface does not match'                                 => [false, null, null, $otherInterface],
            'neither prefix nor parent class match'                    => [false, $otherPrefix, $otherParent, null],
            'neither prefix nor interface match'                       => [false, $otherPrefix, null, $otherInterface],
            'neither parent class nor interface match'                 => [false, null, $otherParent, $otherInterface],
            'neither prefix nor parent class nor interface match'      => [false, $otherPrefix, $otherParent, $otherInterface],
            'parent class matches, prefix does not match'              => [true, $otherPrefix, $matchingParent, null],
            'interface matches, prefix does not match'                 => [true, $otherPrefix, null, $matchingInterface],
            'interface matches, parent class does not match'           => [true, null, $otherParent, $matchingInterface],
            'interface matches, neither prefix nor parent class match' => [true, $otherPrefix, $otherParent, $matchingInterface],
            'prefix matches, neither parent class nor interface match' => [true, $matchingPrefix, $otherParent, $otherInterface],
        ];
    }

    protected function setUp(): void
    {
        $this->excludeList = new ExcludeList;
    }

    public function testGlobalVariableThatIsNotExcludedIsNotTreatedAsExcluded(): void
    {
        $this->assertFalse($this->excludeList->isGlobalVariableExcluded('variable'));
    }

    public function testGlobalVariableCanBeExcluded(): void
    {
        $this->excludeList->addGlobalVariable('variable');

        $this->assertTrue($this->excludeList->isGlobalVariableExcluded('variable'));
    }

    public function testStaticPropertyThatIsNotExcludedIsNotTreatedAsExcluded(): void
    {
        $this->assertFalse(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedClass::class,
                'property',
            ),
        );
    }

    public function testClassCanBeExcluded(): void
    {
        $this->excludeList->addClass(ExcludedClass::class);

        $this->assertTrue(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedClass::class,
                'property',
            ),
        );
    }

    public function testSubclassesCanBeExcluded(): void
    {
        $this->excludeList->addSubclassesOf(ExcludedClass::class);

        $this->assertTrue(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedChildClass::class,
                'property',
            ),
        );
    }

    public function testImplementorsCanBeExcluded(): void
    {
        $this->excludeList->addImplementorsOf(ExcludedInterface::class);

        $this->assertTrue(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedImplementor::class,
                'property',
            ),
        );
    }

    public function testClassNamePrefixesCanBeExcluded(): void
    {
        $this->excludeList->addClassNamePrefix('SebastianBergmann\GlobalState');

        $this->assertTrue(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedClass::class,
                'property',
            ),
        );
    }

    public function testStaticPropertyCanBeExcluded(): void
    {
        $this->excludeList->addStaticProperty(
            ExcludedClass::class,
            'property',
        );

        $this->assertTrue(
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedClass::class,
                'property',
            ),
        );
    }

    public function testMultipleStaticPropertiesOfTheSameClassCanBeExcluded(): void
    {
        $this->excludeList->addStaticProperty(ExcludedClass::class, 'property');
        $this->excludeList->addStaticProperty(ExcludedClass::class, 'anotherProperty');

        $this->assertTrue($this->excludeList->isStaticPropertyExcluded(ExcludedClass::class, 'property'));
        $this->assertTrue($this->excludeList->isStaticPropertyExcluded(ExcludedClass::class, 'anotherProperty'));
        $this->assertFalse($this->excludeList->isStaticPropertyExcluded(ExcludedClass::class, 'yetAnotherProperty'));
    }

    /**
     * @param ?non-empty-string $classNamePrefix
     * @param ?non-empty-string $parentClass
     * @param ?non-empty-string $interface
     */
    #[DataProvider('rulesProvider')]
    public function testStaticPropertyIsOnlyExcludedWhenAtLeastOneRuleMatches(bool $expected, ?string $classNamePrefix, ?string $parentClass, ?string $interface): void
    {
        if ($classNamePrefix !== null) {
            $this->excludeList->addClassNamePrefix($classNamePrefix);
        }

        if ($parentClass !== null) {
            $this->excludeList->addSubclassesOf($parentClass);
        }

        if ($interface !== null) {
            $this->excludeList->addImplementorsOf($interface);
        }

        $this->assertSame(
            $expected,
            $this->excludeList->isStaticPropertyExcluded(
                ExcludedChildClass::class,
                'property',
            ),
        );
    }
}
