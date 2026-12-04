<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;

/**
 * A PHP \Error in a Dream Scheduled Task is a failed run like any other: Joomla releases the task's lock and records
 * the failure (gh-61).
 *
 * The error is provoked with a non-numeric `temperature` plugin option, a TypeError while the routine builds its AI
 * service, before any AI request.
 */
final class SchedulerTaskTest extends AbstractE2ETestCase
{
	private int $taskId = 0;

	private string $params = '';

	protected function setUp(): void
	{
		// Keep the plugin options as they are, to put them back byte for byte. Hex: they are JSON with newlines.
		$this->params = (string) (self::docker()->sql(
			"SELECT HEX(params) FROM #__extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'aitiny';"
		)[0][0] ?? '');

		$this->assertNotSame('', $this->params, 'Could not read the plugin options');

		self::docker()->mergePluginParams(
			['dream_enabled' => 1, 'dream_service' => '', 'dream_model' => '', 'temperature' => 'not-a-number']
		);

		// Due far in the future, so that only `scheduler:run --id` ever runs it.
		$rows = self::docker()->sql(
			'INSERT INTO #__scheduler_tasks (title, type, execution_rules, cron_rules, state, next_execution, params, created) '
			. "VALUES ('AITiny E2E Dream', 'aitiny.dream', "
			. "'{\"rule-type\":\"interval-days\",\"interval-days\":\"30\",\"exec-day\":\"01\",\"exec-time\":\"00:00\"}', "
			. "'{\"type\":\"interval\",\"exp\":\"P30D\"}', 1, '2099-01-01 00:00:00', '{\"time_budget\":10}', UTC_TIMESTAMP());\n"
			. 'SELECT LAST_INSERT_ID();'
		);

		$this->taskId = (int) ($rows[0][0] ?? 0);

		$this->assertGreaterThan(0, $this->taskId, 'Could not create the test task');
	}

	protected function tearDown(): void
	{
		if ($this->taskId > 0)
		{
			self::docker()->sql('DELETE FROM #__scheduler_tasks WHERE id = ' . $this->taskId . ';');
		}

		if ($this->params !== '')
		{
			self::docker()->sql(
				"UPDATE #__extensions SET params = UNHEX('" . $this->params . "') "
				. "WHERE type = 'plugin' AND folder = 'system' AND element = 'aitiny';"
			);
		}
	}

	public function testAPhpErrorReleasesTheLockAndRecordsTheFailure(): void
	{
		try
		{
			self::docker()->joomlaCli('scheduler:run', '--id=' . $this->taskId);
		}
		catch (\RuntimeException)
		{
			// A failed run exits with a non-zero status. The task's row says what Joomla made of it.
		}

		$row = self::docker()->sql(
			'SELECT locked IS NULL, times_failed, last_exit_code, last_execution IS NOT NULL '
			. 'FROM #__scheduler_tasks WHERE id = ' . $this->taskId . ';'
		)[0] ?? [];

		$this->assertSame(1, (int) ($row[0] ?? 0), 'The task is still locked');
		$this->assertSame(1, (int) ($row[1] ?? 0), 'The failure was not counted');
		$this->assertNotSame(0, (int) ($row[2] ?? 0), 'No failed exit code was recorded');
		$this->assertSame(1, (int) ($row[3] ?? 0), 'The run was not recorded');
	}
}
