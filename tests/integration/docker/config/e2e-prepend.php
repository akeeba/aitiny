<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 *
 * Loaded before every PHP script of the throwaway test site (auto_prepend_file in php.ini).
 *
 * It records every PHP notice, warning and deprecation -- whatever error_reporting says, and whoever triggered it --
 * into akeeba-e2e-notices.jsonl in the site root, together with the request URI and a compact stack trace. Nothing is
 * displayed and PHP's own handling is left alone. notices-report.php turns the log into a readable report which tells
 * the notices coming from our code apart from the ones coming from Joomla itself.
 */

(function ()
{
	$logFile = '/var/www/html/akeeba-e2e-notices.jsonl';

	$names = [
		E_WARNING => 'E_WARNING', E_NOTICE => 'E_NOTICE', E_DEPRECATED => 'E_DEPRECATED',
		E_USER_WARNING => 'E_USER_WARNING', E_USER_NOTICE => 'E_USER_NOTICE', E_USER_DEPRECATED => 'E_USER_DEPRECATED',
		E_STRICT => 'E_STRICT', E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR', E_USER_ERROR => 'E_USER_ERROR',
		E_ERROR => 'E_ERROR', E_PARSE => 'E_PARSE', E_CORE_ERROR => 'E_CORE_ERROR', E_COMPILE_ERROR => 'E_COMPILE_ERROR',
	];

	// A request records each distinct notice once, and the log stops growing at 64 MiB: CLI commands and long
	// backups raise the same deprecation thousands of times, and the log (in the site root) used to reach gigabytes,
	// which slowed every backup that swept it into an archive.
	$seen    = [];
	$maxSize = 64 * 1024 * 1024;

	$write = static function (array $entry) use ($logFile, &$seen, $maxSize): void
	{
		$key = md5(($entry['level'] ?? '') . '|' . ($entry['file'] ?? '') . ':' . ($entry['line'] ?? '') . '|' . ($entry['message'] ?? ''));

		if (isset($seen[$key]))
		{
			return;
		}

		$seen[$key] = true;

		clearstatcache(true, $logFile);

		if (@filesize($logFile) > $maxSize)
		{
			return;
		}

		$entry = [
			'time' => date('c'),
			'uri'  => PHP_SAPI === 'cli' ? 'cli: ' . implode(' ', array_slice($_SERVER['argv'] ?? [], 0, 4))
				: (($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? '')),
		] + $entry;

		@file_put_contents($logFile, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
	};

	$handler = 
		static function (int $errno, string $errstr, string $errfile, int $errline) use ($names, $write)
		{
			// Skip warnings and notices silenced with the @ operator (PHP 8 leaves only the fatal bits in
			// error_reporting()). This only works while error_reporting is not 0, so keep Joomla's Error Reporting at
			// "Default". Deprecations are recorded even when silenced: Joomla and Symfony raise theirs with
			// @trigger_error(), so they are not displayed but reach collectors like this one.
			if (error_reporting() === 4437 && !($errno & (4437 | E_DEPRECATED | E_USER_DEPRECATED)))
			{
				return false;
			}

			$trace = [];

			foreach (array_slice(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 25), 1) as $frame)
			{
				if (isset($frame['file']))
				{
					$trace[] = $frame['file'] . ':' . ($frame['line'] ?? 0);
				}
			}

			$write([
				'level'   => $names[$errno] ?? 'E_' . $errno,
				'message' => $errstr,
				'file'    => $errfile,
				'line'    => $errline,
				'trace'   => $trace,
			]);

			// Let PHP carry on with its normal handling (logging, display settings).
			return false;
		};

	/**
	 * Joomla's includes/framework.php calls set_error_handler(null, E_USER_DEPRECATED), which silently replaces any
	 * handler registered before it -- for every level, since PHP only consults the top handler. So the handler is
	 * (re)installed from an autoloader as well: it runs on every class load, and is a no-op while ours is on top.
	 */
	$install = static function () use (&$handler): void
	{
		$previous = set_error_handler($handler);

		if ($previous === $handler)
		{
			restore_error_handler();
		}
	};

	$install();

	spl_autoload_register(
		static function () use ($install): void
		{
			$install();
		},
		true,
		true
	);

	register_shutdown_function(
		static function () use ($names, $write)
		{
			$last = error_get_last();

			if ($last !== null && ($last['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR)))
			{
				$write([
					'level'   => $names[$last['type']] ?? 'E_' . $last['type'],
					'message' => $last['message'],
					'file'    => $last['file'],
					'line'    => $last['line'],
					'trace'   => [],
				]);
			}
		}
	);
})();
