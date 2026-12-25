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

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_values;
use function assert;
use function get_declared_classes;
use function get_declared_interfaces;
use function get_declared_traits;
use function get_defined_constants;
use function get_defined_functions;
use function get_included_files;
use function in_array;
use function ini_get_all;
use function is_array;
use function is_object;
use function is_scalar;
use function serialize;
use function unserialize;
use ReflectionClass;
use ReflectionProperty;
use ReflectionReference;
use SebastianBergmann\ObjectReflector\ObjectReflector;
use SebastianBergmann\RecursionContext\Context;
use Throwable;

/**
 * A snapshot of global state.
 */
final class Snapshot
{
    private ExcludeList $excludeList;

    /**
     * @var array<string, mixed>
     */
    private array $globalVariables = [];

    /**
     * @var list<string>
     */
    private array $superGlobalArrays = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $superGlobalVariables = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $staticProperties = [];

    /**
     * @var array<non-empty-string, array{global_value: string, local_value: string, access: int}>
     */
    private array $iniSettings = [];

    /**
     * @var list<string>
     */
    private array $includedFiles = [];

    /**
     * @var array<string, mixed>
     */
    private array $constants = [];

    /**
     * @var list<callable-string>
     */
    private array $functions = [];

    /**
     * @var list<class-string>
     */
    private array $interfaces = [];

    /**
     * @var list<class-string>
     */
    private array $classes = [];

    /**
     * @var list<class-string>
     */
    private array $traits = [];

    public function __construct(?ExcludeList $excludeList = null, bool $includeGlobalVariables = true, bool $includeStaticProperties = true, bool $includeConstants = true, bool $includeFunctions = true, bool $includeClasses = true, bool $includeInterfaces = true, bool $includeTraits = true, bool $includeIniSettings = true, bool $includeIncludedFiles = true)
    {
        if ($excludeList === null) {
            $excludeList = new ExcludeList;
        }

        $this->excludeList = $excludeList;

        if ($includeConstants) {
            $this->snapshotConstants();
        }

        if ($includeFunctions) {
            $this->snapshotFunctions();
        }

        if ($includeStaticProperties) {
            $this->snapshotClasses();
            $this->snapshotStaticProperties();
        } elseif ($includeClasses) {
            $this->snapshotClasses();
        }

        if ($includeInterfaces) {
            $this->snapshotInterfaces();
        }

        if ($includeGlobalVariables) {
            $this->snapshotSuperGlobalArrays();
            $this->snapshotGlobals();
        }

        if ($includeIniSettings) {
            $iniSettings = ini_get_all(null, false);

            assert($iniSettings !== false);

            /* @phpstan-ignore assign.propertyType */
            $this->iniSettings = $iniSettings;
        }

        if ($includeIncludedFiles) {
            $this->includedFiles = get_included_files();
        }

        if ($includeTraits) {
            $this->traits = get_declared_traits();
        }
    }

    public function excludeList(): ExcludeList
    {
        return $this->excludeList;
    }

    /**
     * @return array<string, mixed>
     */
    public function globalVariables(): array
    {
        return $this->globalVariables;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function superGlobalVariables(): array
    {
        return $this->superGlobalVariables;
    }

    /**
     * @return list<string>
     */
    public function superGlobalArrays(): array
    {
        return $this->superGlobalArrays;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function staticProperties(): array
    {
        return $this->staticProperties;
    }

    /**
     * @return array<non-empty-string, array{global_value: string, local_value: string, access: int}>
     */
    public function iniSettings(): array
    {
        return $this->iniSettings;
    }

    /**
     * @return list<string>
     */
    public function includedFiles(): array
    {
        return $this->includedFiles;
    }

    /**
     * @return array<string, mixed>
     */
    public function constants(): array
    {
        return $this->constants;
    }

    /**
     * @return list<callable-string>
     */
    public function functions(): array
    {
        return $this->functions;
    }

    /**
     * @return list<class-string>
     */
    public function interfaces(): array
    {
        return $this->interfaces;
    }

    /**
     * @return list<class-string>
     */
    public function classes(): array
    {
        return $this->classes;
    }

    /**
     * @return list<class-string>
     */
    public function traits(): array
    {
        return $this->traits;
    }

    private function snapshotConstants(): void
    {
        $constants = get_defined_constants(true);

        if (isset($constants['user'])) {
            $this->constants = $constants['user'];
        }
    }

    private function snapshotFunctions(): void
    {
        $functions = get_defined_functions();

        $this->functions = $functions['user'];
    }

    private function snapshotClasses(): void
    {
        $this->classes = $this->filterUserDefined(get_declared_classes());
    }

    private function snapshotInterfaces(): void
    {
        $this->interfaces = $this->filterUserDefined(get_declared_interfaces());
    }

    /**
     * Aliases for internal classes and interfaces can be declared at any time:
     * the names of internal classes and interfaces are not necessarily listed
     * before the names of user-defined classes and interfaces.
     *
     * @param list<class-string> $names
     *
     * @return list<class-string>
     */
    private function filterUserDefined(array $names): array
    {
        return array_values(
            array_filter(
                $names,
                static fn (string $name): bool => (new ReflectionClass($name))->isUserDefined(),
            ),
        );
    }

    private function snapshotSuperGlobalArrays(): void
    {
        $this->superGlobalArrays = [
            '_ENV',
            '_POST',
            '_GET',
            '_COOKIE',
            '_SERVER',
            '_FILES',
            '_REQUEST',
        ];

        foreach ($this->superGlobalArrays as $superGlobalArray) {
            $this->superGlobalVariables[$superGlobalArray] = $this->copySuperGlobalArray($superGlobalArray);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function copySuperGlobalArray(string $superGlobalArray): array
    {
        if (!isset($GLOBALS[$superGlobalArray])) {
            return [];
        }

        if (!is_array($GLOBALS[$superGlobalArray])) {
            return [];
        }

        /* @phpstan-ignore return.type */
        return array_map($this->copyWithSerialize(...), $GLOBALS[$superGlobalArray]);
    }

    private function snapshotGlobals(): void
    {
        $ignored = ['GLOBALS', ...$this->superGlobalArrays];

        foreach (array_keys($GLOBALS) as $key) {
            if (in_array($key, $ignored, true)) {
                continue;
            }

            if ($this->excludeList->isGlobalVariableExcluded((string) $key)) {
                continue;
            }

            if (!$this->canBeSerialized($GLOBALS[$key])) {
                continue;
            }

            /* @phpstan-ignore assign.propertyType */
            $this->globalVariables[$key] = $this->copyWithSerialize($GLOBALS[$key]);
        }
    }

    private function snapshotStaticProperties(): void
    {
        foreach ($this->classes as $className) {
            $staticProperties = $this->copyStaticProperties($className);

            if ($staticProperties !== []) {
                $this->staticProperties[$className] = $staticProperties;
            }
        }
    }

    /**
     * @param class-string $className
     *
     * @return array<string, mixed>
     */
    private function copyStaticProperties(string $className): array
    {
        $result = [];

        foreach ((new ReflectionClass($className))->getProperties(ReflectionProperty::IS_STATIC) as $property) {
            if ($this->isInheritedFromUserDefinedClass($property, $className)) {
                continue;
            }

            $name = $property->getName();

            if ($this->excludeList->isStaticPropertyExcluded($className, $name)) {
                continue;
            }

            if (!$property->isInitialized()) {
                continue;
            }

            $value = $property->getValue();

            if (!$this->canBeSerialized($value)) {
                continue;
            }

            $result[$name] = $this->copyWithSerialize($value);
        }

        return $result;
    }

    /**
     * An inherited static property is processed for the class that declares it,
     * unless that class is an internal class: these are not part of the snapshot.
     */
    private function isInheritedFromUserDefinedClass(ReflectionProperty $property, string $className): bool
    {
        $declaringClass = $property->getDeclaringClass();

        return $declaringClass->isUserDefined() && $declaringClass->getName() !== $className;
    }

    private function copyWithSerialize(mixed $variable): mixed
    {
        if ($this->isScalarOrNull($variable)) {
            return $variable;
        }

        /* @noinspection UnserializeExploitsInspection */
        return unserialize(serialize($variable));
    }

    private function canBeSerialized(mixed $variable): bool
    {
        foreach ($this->enumerateObjectsAndResources($variable) as $value) {
            // What is not an object is a resource
            if (!is_object($value)) {
                return false;
            }

            if ((new ReflectionClass($value))->isAnonymous()) {
                return false;
            }

            try {
                @serialize($value);
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, true> $processedReferences
     *
     * @return list<mixed>
     */
    private function enumerateObjectsAndResources(mixed $variable, Context $processedObjects = new Context, array &$processedReferences = []): array
    {
        if ($this->isScalarOrNull($variable)) {
            return [];
        }

        if (is_array($variable)) {
            $values = $variable;
            $result = [];
        } elseif (is_object($variable)) {
            if ($processedObjects->contains($variable) !== false) {
                return [];
            }

            /* @noinspection UnusedFunctionResultInspection */
            $processedObjects->add($variable);

            $values = (new ObjectReflector)->getProperties($variable);
            $result = [$variable];
        } else {
            // What is neither a scalar, null, an array, nor an object is an open or closed resource
            return [$variable];
        }

        foreach ($values as $key => $value) {
            if ($this->isScalarOrNull($value)) {
                continue;
            }

            if ($this->isProcessedReference($values, $key, $processedReferences)) {
                continue;
            }

            /** @noinspection SlowArrayOperationsInLoopInspection */
            $result = array_merge($result, $this->enumerateObjectsAndResources($value, $processedObjects, $processedReferences));
        }

        return $result;
    }

    /**
     * An array can only contain itself through a reference.
     *
     * @param array<mixed>        $array
     * @param array<string, true> $processedReferences
     */
    private function isProcessedReference(array $array, int|string $key, array &$processedReferences): bool
    {
        if (!is_array($array[$key])) {
            return false;
        }

        $reference = ReflectionReference::fromArrayElement($array, $key);

        if ($reference === null) {
            return false;
        }

        $id = $reference->getId();

        if (isset($processedReferences[$id])) {
            return true;
        }

        $processedReferences[$id] = true;

        return false;
    }

    private function isScalarOrNull(mixed $variable): bool
    {
        return $variable === null || is_scalar($variable);
    }
}
