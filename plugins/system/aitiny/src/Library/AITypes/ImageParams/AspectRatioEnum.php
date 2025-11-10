<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams;

use Joomla\CMS\Language\Text;

defined('_JEXEC') || die;

enum AspectRatioEnum: string
{
	case SQUARE = '1:1';

	case SCREEN_PORTRAIT = '3:4';

	case SCREEN_LANDSCAPE = '4:3';

	case PHOTO_PORTRAIT = '2:3';

	case PHOTO_LANDSCAPE = '3:2';

	case WIDESCREEN_PORTRAIT = '9:16';

	case WIDESCREEN_LANDSCAPE = '16:9';

	case CINEMASCOPE = '21:9';

	/**
	 * Returns the best matching aspect ratio given an image size in pixels.
	 *
	 * The best match is that whose aspect ratio (when expressed as a float) has the minimum delta from the image's
	 * natural aspect ratio.
	 *
	 * @param   int  $x  The width of the image.
	 * @param   int  $y  The height of the image.
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public static function fromPixelSize(int $x, int $y): self
	{
		$asFloat = $x / $y;
		$cases   = self::cases();
		$deltas  = array_combine(
			array_column($cases, 'value'),
			array_map(
				fn(self $case) => abs($case->asFloat() - abs($asFloat)),
				$cases
			)
		);

		return self::from(array_keys($deltas, min($deltas))[0]);
	}

	/**
	 * Converts the aspect ratio to a concrete [x, y] pixel size given the pixel size of the longest side.
	 *
	 * @param   int  $longSide
	 *
	 * @return  int[]
	 * @since   2.0.0
	 */
	public function toPixels(int $longSide = 1024): array
	{
		[$factorX, $factorY] = explode(':', $this->value);

		if ($factorX > $factorY)
		{
			$x = $longSide;
			$y = (int) ($factorY * $x / $factorX);
		}
		else
		{
			$y = $longSide;
			$x = (int) ($factorX * $y / $factorY);
		}

		return [$x, $y];
	}

	/**
	 * Converts the aspect ratio into a float value.
	 *
	 * The method calculates the ratio by dividing the first aspect factor (X) by the second (Y).
	 *
	 * @return  float  The calculated aspect ratio as a float.
	 * @since   2.0.0
	 */
	public function asFloat(): float
	{
		[$factorX, $factorY] = explode(':', $this->value);

		return $factorX / $factorY;
	}

	/**
	 * Retrieves the Joomla!-translated text for the specified image aspect ratio configuration.
	 *
	 * @return  string  The translated text corresponding to the configured aspect ratio.
	 * @since   2.0.0
	 */
	public function translatedText(): string
	{
		return Text::_('PLG_SYSTEM_AITINY_CONFIG_IMAGE_ASPECT_OPT_' . str_replace(':', '_', $this->value));
	}
}
