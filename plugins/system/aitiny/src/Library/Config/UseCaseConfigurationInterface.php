<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Config;

\defined('_JEXEC') || die;

/**
 * Interface to an immutable AI use case configuration object.
 *
 * @property-read bool        $show                  Should I show this item in the UI?
 * @property-read string|null $shortcut              The shortcut to use. NULL or empty to omit.
 * @property-read string|null $model                 The model to use. NULL to inherit from the service.
 * @property-read string|null $systemPrompt          The additional system prompt to use. NULL to omit.
 * @property-read bool        $overrideSystem        Should the additional prompt override the system prompt?
 * @property-read string|null $tonePrompt            Tone of voice prompt
 * @property-read int         $max_completion_tokens Maximum completion tokens.
 * @property-read float       $temperature           The model temperature (0 to 2).
 * @property-read float       $top_p                 The model top_p (0 to 1).
 * @property-read int|null    $accessLevel           The Joomla access level.
 * @property-read bool        $includeExtras         Include extension-specific information in the prompt?
 *
 * @since  1.0.0
 */
interface UseCaseConfigurationInterface
{
	/**
	 * Constructor method to initialise the class with the configuration options.
	 *
	 * @param   array  $options  An array of options to configure the instance.
	 *
	 * @since   1.0.0
	 */
	public function __construct(array $options = []);

	/**
	 * Retrieves the configuration value associated with the given key.
	 *
	 * @param   string  $key      The key to retrieve the associated value for.
	 * @param   mixed   $default  The default value to return if the key does not exist.
	 *
	 * @return  mixed  The value associated with the key, or default value if it does not exist.
	 * @since   1.0.0
	 */
	public function get(string $key, mixed $default = null): mixed;

	/**
	 * Returns the options as an associative array.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public function toArray(): array;
}