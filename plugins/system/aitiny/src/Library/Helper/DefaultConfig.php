<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

\defined('_JEXEC') || die;

/**
 * A class to retrieve default system prompts and icons for the predefined actions.
 *
 * The defaults are stored in the defaults.json file under the `src/Library` folder of the plugin.
 *
 * @since  1.0.0
 */
abstract class DefaultConfig
{
	/**
	 * The loaded default configuration.
	 *
	 * @var   array|null
	 * @since 1.0.0
	 */
	private static ?array $defaults = null;

	/**
	 * Returns the default prompt which is used to generate image prompts.
	 *
	 * @return  string|null  The user prompt. NULL if it's not found.
	 * @since   1.0.0
	 */
	public static function imagePrompt(): ?string
	{
		self:: loadDefaults();

		$system = self::$defaults['system'] ?? [];

		if (!is_array($system))
		{
			return null;
		}

		return $system['imagePrompt'] ?? null;
	}

	/**
	 * Returns a predefined system prompt.
	 *
	 * @param   string|null  $useCase  The use case. Leave NULL for the main system prompt.
	 *
	 * @return  string|null  The system prompt. NULL if it's not found.
	 * @since   1.0.0
	 */
	public static function systemPrompt(?string $useCase = null): ?string
	{
		self::loadDefaults();

		if (empty($useCase))
		{
			$system = self::$defaults['system'] ?? [];

			if (!is_array($system))
			{
				return null;
			}

			return $system['prompt'] ?? null;
		}

		$ret = self::getItem($useCase, 'prompt');

		return is_string($ret) ? $ret : null;
	}

	/**
	 * Returns a predefined tone of voice.
	 *
	 * @param   string|null  $useCase  The use case.
	 *
	 * @return  string  The tone of voice. Defaults to 'none' if not found.
	 * @since   1.0.0
	 */
	public static function tone(?string $useCase = null): string
	{
		self::loadDefaults();

		if (empty($useCase))
		{
			$system = self::$defaults['system'] ?? [];

			if (!is_array($system))
			{
				return 'none';
			}

			return $system['tone'] ?? 'none';
		}

		return self::getItem($useCase, 'tone') ?? 'none';
	}

	/**
	 * Returns a predefined icon.
	 *
	 * @param   string|null  $useCase  The use case.
	 *
	 * @return  string|null  The icon. NULL if it's not found.
	 * @since   1.0.0
	 */
	public static function icon(?string $useCase): ?string
	{
		$ret = self::getItem($useCase, 'icon');

		return is_string($ret) ? $ret : null;
	}

	/**
	 * Returns a predefined JSON schema.
	 *
	 * @param   string|null  $useCase  The use case.
	 *
	 * @return  array|null  The JSON schema. NULL if it's not found.
	 * @since   1.0.0
	 */
	public static function jsonSchema(?string $useCase): ?array
	{
		$ret = self::getItem($useCase, 'json_schema');

		return is_array($ret) ? $ret : null;
	}

	/**
	 * Returns a predefined JSON schema as English text instructions (e.g. for Anthropic).
	 *
	 * @param   string|null  $useCase  The use case.
	 *
	 * @return  string|null  The JSON schema as English text.
	 * @since   1.0.0
	 */
	public static function jsonSchemaAsEnglishText(?string $useCase): ?string
	{
		$ret = self::getItem($useCase, 'json_schema_english_text');

		return is_string($ret) ? $ret : null;
	}

	/**
	 * Get an item from the defaults JSON file.
	 *
	 * @param   string|null  $useCase  The use case to retrieve the configuration item for.
	 * @param   string       $key      The configuration item key to return.
	 *
	 * @return  mixed
	 * @since   1.0.0
	 */
	private static function getItem(?string $useCase, string $key): mixed
	{
		self::loadDefaults();

		if (empty($useCase))
		{
			return null;
		}

		$actions = self::$defaults['actions'] ?? null;

		if (!is_array($actions))
		{
			return null;
		}

		$useCaseProperties = $actions[$useCase] ?? null;

		if (!is_array($useCaseProperties))
		{
			return null;
		}

		return $useCaseProperties[$key] ?? null;
	}

	/**
	 * Loads the default settings from the defaults.json file.
	 *
	 * @param   bool  $force  Should I force-reload the JSON file?
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private static function loadDefaults(bool $force = false): void
	{
		if (self::$defaults !== null && !$force)
		{
			return;
		}

		self::$defaults = [];

		$sourceFile = realpath(__DIR__ . '/../../defaults.json');

		if (!@file_exists($sourceFile) || !@is_file($sourceFile) || !@is_readable($sourceFile))
		{
			return;
		}

		try
		{
			$jsonContents   = @file_get_contents($sourceFile);
			self::$defaults = @json_decode($jsonContents ?: '{}', true);
		}
		catch (\Throwable $e)
		{
			self::$defaults = [];

			return;
		}
	}
}