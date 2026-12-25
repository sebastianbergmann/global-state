<?php declare(strict_types=1);
/*
 * This file is part of sebastian/global-state.
 *
 * (c) Sebastian Bergmann <sebastian@phpunit.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace SebastianBergmann\GlobalState\TestFixture;

/**
 * A typed static property cannot be uninitialised once it was initialised:
 * no test must initialise SnapshotClassTypedNotInitialised::$string.
 */
class SnapshotClassTypedNotInitialised
{
    private static bool $bool = true;
    private static string $string;
}
