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
 * Provides functionality to handle AI image generation style promtps.
 *
 * @since  2.0.0
 */
class ImageStyle
{
	/**
	 * The loaded image styles
	 *
	 * @var   array|null
	 * @since 2.0.0
	 */
	private static ?array $styles = null;

	/**
	 * Retrieves the prompt associated with a specific image style.
	 *
	 * @param   string  $style  The key identifying the style to retrieve the prompt for.
	 *
	 * @return  string|null  The formatted prompt, or null if the voice does not exist or has no prompt.
	 * @since   2.0.0
	 */
	public static function getPrompt(string $style): ?string
	{
		self::load();

		if (!isset(self::$styles[$style]) || self::$styles[$style]['prompt'] === '')
		{
			return null;
		}

		return trim(self::$styles[$style]['prompt']) ?: null;
	}

	/**
	 * Returns an array of image styles as key => label.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public static function getStyleLabels(): array
	{
		self::load();

		$keys   = array_map(fn($v) => $v['slug'], self::$styles);
		$labels = array_map(fn($v) => $v['title'], self::$styles);
		$ret    = array_combine($keys, $labels);

		asort($ret);

		return $ret;
	}

	/**
	 * Loads voice data from a JSON file into the internal storage.
	 *
	 * @param   bool  $force  If true, forces the reload of the voice data even if already loaded.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	private static function load(bool $force = false): void
	{
		if (self::$styles !== null && !$force)
		{
			return;
		}

		self::$styles = [];

		$sourceFile = realpath(__DIR__ . '/../../styles.json');

		if (!@file_exists($sourceFile) || !@is_file($sourceFile) || !@is_readable($sourceFile))
		{
			return;
		}

		try
		{
			$jsonContents = @file_get_contents($sourceFile);
			self::$styles = @json_decode($jsonContents ?: '{}', true);
		}
		catch (\Throwable $e)
		{
			self::$styles = [];

			return;
		}

		self::$styles = array_combine(
			array_map(
				fn($x) => $x['slug'],
				self::$styles
			),
			array_map(
				function (array $item): array {
					$langKey       = 'PLG_SYSTEM_AITINY_CONFIG_IMAGE_STYLE_OPT_' . strtoupper($item['slug']);
					$translation   = Text::_($langKey);
					$item['title'] = $translation === $langKey ? $item['title'] : $translation;

					return $item;
				},
				self::$styles
			)
		);
	}
}