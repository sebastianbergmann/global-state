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

use function array_diff;
use function array_key_exists;
use function array_keys;
use function assert;
use function class_exists;
use function in_array;
use function property_exists;
use ReflectionClass;
use ReflectionProperty;

final class Restorer
{
    public function restoreGlobalVariables(Snapshot $snapshot): void
    {
        $this->restoreSuperGlobalArrays($snapshot);

        $globalVariables = $snapshot->globalVariables();
        $ignored         = ['GLOBALS', ...$snapshot->superGlobalArrays()];

        foreach (array_keys($GLOBALS + $globalVariables) as $key) {
            if (in_array($key, $ignored, true)) {
                continue;
            }

            if ($snapshot->excludeList()->isGlobalVariableExcluded((string) $key)) {
                continue;
            }

            if (!array_key_exists($key, $globalVariables)) {
                unset($GLOBALS[$key]);

                continue;
            }

            $GLOBALS[$key] = $globalVariables[$key];
        }
    }

    public function restoreStaticProperties(Snapshot $snapshot): void
    {
        $current    = new Snapshot($snapshot->excludeList(), false, false, false, false, true, false, false, false, false);
        $newClasses = array_diff($current->classes(), $snapshot->classes());

        unset($current);

        foreach ($snapshot->staticProperties() as $className => $staticProperties) {
            foreach ($staticProperties as $name => $value) {
                assert(class_exists($className));
                assert(property_exists($className, $name));

                $reflector = new ReflectionProperty($className, $name);
                $reflector->setValue(null, $value);
            }
        }

        foreach ($newClasses as $className) {
            $this->resetStaticProperties($className, $snapshot->excludeList());
        }
    }

    private function restoreSuperGlobalArrays(Snapshot $snapshot): void
    {
        foreach ($snapshot->superGlobalVariables() as $superGlobalArray => $variables) {
            $GLOBALS[$superGlobalArray] = $variables;
        }
    }

    /**
     * @param class-string $className
     */
    private function resetStaticProperties(string $className, ExcludeList $excludeList): void
    {
        $class    = new ReflectionClass($className);
        $defaults = $class->getDefaultProperties();

        foreach ($class->getProperties(ReflectionProperty::IS_STATIC) as $property) {
            // An inherited static property shares its storage with the class that declares it
            if ($property->getDeclaringClass()->getName() !== $className) {
                continue;
            }

            $name = $property->getName();

            if ($excludeList->isStaticPropertyExcluded($className, $name)) {
                continue;
            }

            if (!array_key_exists($name, $defaults)) {
                continue;
            }

            $property->setValue(null, $defaults[$name]);
        }
    }
}
