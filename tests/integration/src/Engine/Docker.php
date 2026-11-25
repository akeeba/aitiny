<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Engine;

/**
 * Reaches into the throwaway stack through `docker compose exec`. Whatever may hold a secret (SQL with an API key,
 * plugin parameters) travels over STDIN, never on the command line.
 */
final class Docker
{
	public function __construct(private string $dockerDir, private string $dbName, private string $prefix, private string $rootPass) {}

	/**
	 * Runs SQL in the db container. "#__" is replaced with the table prefix. Returns the rows, tab-separated.
	 *
	 * @return  string[][]
	 */
	public function sql(string $sql): array
	{
		$output = $this->exec(
			['db', 'mysql', '-N', '-uroot', '-p' . $this->rootPass, $this->dbName],
			str_replace('#__', $this->prefix, $sql)
		);

		/**
		 * `mysql -N` prints each row on its own line, values tab-separated (tabs and newlines inside a value are
		 * escaped). An empty value is nothing between two tabs, and a row of one empty value is an empty line, so only
		 * the newline ending the last row may be dropped. No output at all means no rows.
		 */
		if ($output === '')
		{
			return [];
		}

		return array_map(fn($line) => explode("\t", $line), explode("\n", str_ends_with($output, "\n") ? substr($output, 0, -1) : $output));
	}

	/**
	 * Merges $params into the AITiny plugin parameters (docker/scripts/merge-params.php).
	 */
	public function mergePluginParams(array $params): void
	{
		$this->exec(['php', 'php', '/opt/e2e/merge-params.php'], json_encode($params));
	}

	/**
	 * Issues an extension-supplied attachment token for a user, with the AITiny code deployed on the site
	 * (docker/scripts/sign-extras.php), as AITiny does when it renders a page with extras.
	 *
	 * @param   string  $type  'file' (an absolute path inside the php container) or 'url'.
	 */
	public function signExtrasAttachment(string $username, string $type, string $ref): string
	{
		return trim($this->exec(
			['php', 'php', '/opt/e2e/sign-extras.php'],
			json_encode(['username' => $username, 'type' => $type, 'ref' => $ref])
		));
	}

	/**
	 * Lets the Joomla API application serve the given users and the Super User (docker/scripts/provision-api.php).
	 *
	 * @param   array<string, int>  $users  Username => the Joomla user group the user is in.
	 *
	 * @return  array<string, string>  Username (the Super User as "superuser") => the X-Joomla-Token value.
	 */
	public function provisionApi(array $users): array
	{
		return json_decode(
			$this->exec(['php', 'php', '/opt/e2e/provision-api.php'], json_encode(['users' => $users])),
			true,
			flags: JSON_THROW_ON_ERROR
		);
	}

	/**
	 * Runs a Joomla console command in the php container.
	 */
	public function joomlaCli(string ...$arguments): string
	{
		return $this->exec(['php', 'php', 'cli/joomla.php', ...$arguments]);
	}

	private function exec(array $command, string $stdin = ''): string
	{
		$process = proc_open(
			['docker', 'compose', 'exec', '-T', ...$command],
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes,
			$this->dockerDir
		);

		fwrite($pipes[0], $stdin);
		fclose($pipes[0]);
		$stdout = stream_get_contents($pipes[1]);
		$stderr = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);

		if (proc_close($process) !== 0)
		{
			// The command line holds no secrets (they travel over STDIN), but stderr might echo the input back.
			throw new \RuntimeException(sprintf('docker compose exec %s failed', $command[0]));
		}

		return $stdout;
	}
}
