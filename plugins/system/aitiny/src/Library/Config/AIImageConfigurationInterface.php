<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\AspectRatioEnum;
use Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams\ImageSizeEnum;

\defined('_JEXEC') || die;

/**
 * Interface to an immutable AI image service configuration object.
 *
 * @property-read  string|null     $endpoint        Custom endpoint URL.
 * @property-read  string|null     $apiKey          The API key to use.
 * @property-read  string          $model           The model to use.
 * @property-read  string          $promptTemplate  The prompt template to use.
 * @property-read  AspectRatioEnum $aspectRatio     The aspect ratio of the image.
 * @property-read  ImageSizeEnum   $size            The image size.
 * @property-read  string          $sampler         A1111 sampling method.
 * @property-read  int             $steps           A1111 number of sampling steps.
 * @property-read  float           $cfg_scale       A1111 distilled CFG scale.
 *
 * @since  2.0.0
 */
interface AIImageConfigurationInterface
{
	/**
	 * Constructor method to initialise the class with the configuration options.
	 *
	 * @param   array  $options  An array of options to configure the instance.
	 *
	 * @since   2.0.0
	 */
	public function __construct(array $options = []);

	/**
	 * Retrieves the configuration value associated with the given key.
	 *
	 * @param   string  $key      The key to retrieve the associated value for.
	 * @param   mixed   $default  The default value to return if the key does not exist.
	 *
	 * @return  mixed  The value associated with the key, or default value if it does not exist.
	 * @since   2.0.0
	 */
	public function get(string $key, mixed $default = null): mixed;

	/**
	 * Returns the options as an associative array.
	 *
	 * @return  array
	 * @since   2.0.0
	 */
	public function toArray(): array;
}