<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\Helper;

use Joomla\CMS\Log\Log;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Registry\Registry;
use Symfony\Component\Console\Output\OutputInterface;

defined('_JEXEC') || die;

final class Logger
{
	/**
	 * Has this helper been configured using the plugin configuration options?
	 *
	 * @var   bool
	 * @since 1.0.0
	 */
	private static bool $configured = false;

	/**
	 * The configured API Key.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	private static string $apiKey = '';

	private static ?OutputInterface $cliOutput = null;

	private static int $cliEchoLevel = 0;

	private function __construct() {}

	public static function log(string $message, int $priority = Log::DEBUG, ?array $context = null): void
	{
		self::setup();

		$message = self::redactAPIKey($message);

		Log::add($message, $priority, 'aitiny');

		if (self::$cliEchoLevel > 0 && self::$cliEchoLevel <= $priority && self::$cliOutput instanceof OutputInterface)
		{
			self::$cliOutput->writeln($message);
		}

		// Joomla's formatted text logger does not output the context. So, we have to get creative!
		if (!is_array($context) || empty($context))
		{
			return;
		}

		Log::add(
			print_r(self::redactAPIKeyRecursive($context), true),
			$priority,
			'aitiny'
		);
	}

	public static function debug(string $message, ?array $context = null): void
	{
		self::log($message, Log::DEBUG, $context);
	}

	public static function info(string $message, ?array $context = null): void
	{
		self::log($message, Log::INFO, $context);
	}

	public static function notice(string $message, ?array $context = null): void
	{
		self::log($message, Log::NOTICE, $context);
	}

	public static function warning(string $message, ?array $context = null): void
	{
		self::log($message, Log::WARNING, $context);
	}

	public static function error(string $message, ?array $context = null): void
	{
		self::log($message, Log::ERROR, $context);
	}

	public static function critical(string $message, ?array $context = null): void
	{
		self::log($message, Log::CRITICAL, $context);
	}

	public static function alert(string $message, ?array $context = null): void
	{
		self::log($message, Log::ALERT, $context);
	}

	public static function emergency(string $message, ?array $context = null): void
	{
		self::log($message, Log::EMERGENCY, $context);
	}

	/**
	 * Set the CLI output object for echoing back debug messages.
	 *
	 * @param   OutputInterface|null  $cliOutput
	 *
	 * @since   2.0.0
	 */
	public static function setCliOutput(?OutputInterface $cliOutput): void
	{
		self::$cliOutput = $cliOutput;
	}

	/**
	 * Set the CLI log echo level.
	 *
	 * @param   int  $cliEchoLevel
	 *
	 * @since   2.0.0
	 */
	public static function setCliEchoLevel(int $cliEchoLevel): void
	{
		self::$cliEchoLevel = $cliEchoLevel;
	}

	/**
	 * Set the CLI log echo level based on the application's verbosity.
	 *
	 * @param   int  $cliEchoLevel
	 *
	 * @since   2.0.0
	 */
	public static function setCliEchoLevelFromVerbosity(int $verbosity): void
	{
		self::$cliEchoLevel = match ($verbosity) {
			OutputInterface::VERBOSITY_QUIET, OutputInterface::VERBOSITY_NORMAL => 0,
			OutputInterface::VERBOSITY_VERBOSE => Log::INFO,
			OutputInterface::VERBOSITY_VERY_VERBOSE, OutputInterface::VERBOSITY_DEBUG => Log::DEBUG,
		};
	}

	private static function redactAPIKey(?string $message): string
	{
		if (empty($message))
		{
			return '';
		}

		if (empty(self::$apiKey) || !str_contains($message, self::$apiKey))
		{
			return $message;
		}

		$apiKeyLength = strlen(self::$apiKey);

		$redactedKey = substr(self::$apiKey, 0, 2)
		               . str_repeat('*', $apiKeyLength - 4)
		               . substr(self::$apiKey, -2);

		if ($apiKeyLength < 6)
		{
			$redactedKey = str_repeat('*', $apiKeyLength);
		}

		return str_replace(self::$apiKey, $redactedKey, $message);
	}

	private static function redactAPIKeyRecursive(array $input): array
	{
		if (empty($input))
		{
			return [];
		}

		if (empty(self::$apiKey))
		{
			return $input;
		}

		return array_map(
			function ($item) {
				if (is_array($item))
				{
					return self::redactAPIKeyRecursive($item);
				}

				if (is_string($item))
				{
					return self::redactAPIKey($item);
				}

				return $item;
			},
			$input
		);
	}

	private static function setup(): void
	{
		if (self::$configured)
		{
			return;
		}

		self::$configured = true;

		if (defined('AKEEBA_AITINY_DISABLE_LOGGING'))
		{
			return;
		}

		$pluginConfig = new Registry(PluginHelper::getPlugin('system', 'aitiny')->params ?? '{}');

		$debugEnabled = $pluginConfig->get('logging', 0) == 1;
		self::$apiKey  = $pluginConfig->get('apikey', '') ?: '';

		// We only log errors unless Site Debug is enabled
		$logLevels = Log::ERROR | Log::CRITICAL | Log::ALERT | Log::EMERGENCY;

		if ($debugEnabled || (defined('JDEBUG') && JDEBUG))
		{
			$logLevels = Log::ALL;
		}

		// Add a formatted text logger
		Log::addLogger([
			'text_file'         => "aitiny.php",
			'text_entry_format' => '{DATETIME}	{PRIORITY} {CLIENTIP}	{MESSAGE}',
		], $logLevels, [
			'aitiny',
		]);
	}
}