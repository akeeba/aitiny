<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Unit\Support;

/**
 * Tests for a known, filed bug assert the CORRECT behaviour and are skipped until the bug is fixed.
 *
 * Set AITINY_RUN_KNOWN_BUGS=1 to run them anyway, e.g. to watch one fail before fixing its bug. Fixing the bug
 * means deleting the knownBug() call, which turns the test into the regression test.
 */
trait KnownBug
{
	protected function knownBug(int $issue, string $summary): void
	{
		if (getenv('AITINY_RUN_KNOWN_BUGS'))
		{
			return;
		}

		$this->markTestSkipped(sprintf('Bug #%d: %s', $issue, $summary));
	}

	/**
	 * A bug found while writing the test suites, not yet filed as an issue. Same behaviour as knownBug().
	 */
	protected function newBug(string $summary): void
	{
		if (getenv('AITINY_RUN_KNOWN_BUGS'))
		{
			return;
		}

		$this->markTestSkipped('New bug: ' . $summary);
	}

	/**
	 * Returns a closure which calls a private or protected static method of $class.
	 */
	protected static function privateStatic(string $class, string $method): \Closure
	{
		return \Closure::bind(fn(...$args) => static::$method(...$args), null, $class);
	}
}
