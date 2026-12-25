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

use const PHP_EOL;
use function array_all;
use function array_any;
use function is_array;
use function is_scalar;
use function serialize;
use function sprintf;
use function var_export;
use ReflectionReference;

final class CodeExporter
{
    public function constants(Snapshot $snapshot): string
    {
        $result = '';

        foreach ($snapshot->constants() as $name => $value) {
            $result .= sprintf(
                'if (!defined(%s)) define(%s, %s);' . "\n",
                $this->exportVariable($name),
                $this->exportVariable($name),
                $this->exportVariable($value),
            );
        }

        return $result;
    }

    public function globalVariables(Snapshot $snapshot): string
    {
        $result = <<<'EOT'
call_user_func(
    function ()
    {
        foreach (array_keys($GLOBALS) as $key) {
            unset($GLOBALS[$key]);
        }
    }
);


EOT;

        foreach ($snapshot->globalVariables() as $name => $value) {
            $result .= sprintf(
                '$GLOBALS[%s] = %s;' . PHP_EOL,
                $this->exportVariable($name),
                $this->exportVariable($value),
            );
        }

        return $result;
    }

    public function iniSettings(Snapshot $snapshot): string
    {
        $result = '';

        foreach ($snapshot->iniSettings() as $key => $value) {
            $result .= sprintf(
                '@ini_set(%s, %s);' . "\n",
                $this->exportVariable($key),
                $this->exportVariable($value),
            );
        }

        return $result;
    }

    private function exportVariable(mixed $variable): string
    {
        if ($this->containsOnlyScalars($variable)) {
            return var_export($variable, true);
        }

        return 'unserialize(' . var_export(serialize($variable), true) . ')';
    }

    private function containsOnlyScalars(mixed $variable): bool
    {
        if ($variable === null) {
            return true;
        }

        if (is_array($variable)) {
            // var_export() cannot export an array that contains itself, which is only possible through a reference
            if ($this->containsReferenceToArray($variable)) {
                return false;
            }

            return array_all($variable, fn (mixed $element): bool => $this->containsOnlyScalars($element));
        }

        return is_scalar($variable);
    }

    /**
     * @param array<mixed> $array
     */
    private function containsReferenceToArray(array $array): bool
    {
        return array_any(
            $array,
            static fn (mixed $element, int|string $key): bool => is_array($element) && ReflectionReference::fromArrayElement($array, $key) !== null,
        );
    }
}
