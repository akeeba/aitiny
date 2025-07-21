<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

/**
 * Provides functionality to handle tones of voice-specific prompts.
 *
 * @since  1.0.0
 */
abstract class ToneOfVoice
{
	/**
	 * The loaded tones of voice.
	 *
	 * @var   array|null
	 * @since 1.0.0
	 */
	private static ?array $voices = null;

	/**
	 * Retrieves the prompt associated with a specific voice.
	 *
	 * @param   string  $voice  The key identifying the voice whose prompt is to be retrieved.
	 *
	 * @return  string|null  The formatted prompt, or null if the voice does not exist or has no prompt.
	 * @since   1.0.0
	 */
	public static function getPrompt(string $voice): ?string
	{
		self::load();

		if (!isset(self::$voices[$voice]) || self::$voices[$voice]['prompt'] === '')
		{
			return null;
		}

		$voicePrompt = trim(self::$voices[$voice]['prompt']);

		if (empty($voicePrompt))
		{
			return null;
		}

		return <<< TEXT
# Tone Of Voice Instructions

- {$voicePrompt}
TEXT;

	}

	/**
	 * Returns an array of voices as key => label.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public static function getVoicesLabels(): array
	{
		self::load();

		$keys   = array_keys(self::$voices);
		$labels = array_map(fn($v) => $v['label'], self::$voices);

		return array_combine($keys, $labels);
	}

	/**
	 * Returns an array of voices for use by Joomla's drop-down select field.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public static function getVoicesOptions(): array
	{
		self::load();

		$keys = array_keys(self::$voices);

		return array_combine(
			$keys,
			array_map(fn($k) => Text::_('PLG_SYSTEM_AITINY_CONFIG_TONE_OPT_' . $k), $keys)
		);
	}

	/**
	 * Loads voice data from a JSON file into the internal storage.
	 *
	 * @param   bool  $force  If true, forces the reload of the voice data even if already loaded.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private static function load(bool $force = false): void
	{
		if (self::$voices !== null && !$force)
		{
			return;
		}

		self::$voices = [];

		$sourceFile = realpath(__DIR__ . '/../../voices.json');

		if (!@file_exists($sourceFile) || !@is_file($sourceFile) || !@is_readable($sourceFile))
		{
			return;
		}

		try
		{
			$jsonContents = @file_get_contents($sourceFile);
			self::$voices = @json_decode($jsonContents ?: '{}', true);
		}
		catch (\Throwable $e)
		{
			self::$voices = [];

			return;
		}
	}
}