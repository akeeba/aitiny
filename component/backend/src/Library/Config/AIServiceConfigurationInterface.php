<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\Config;

\defined('_JEXEC') || die;

/**
 * Interface to an immutable AI service configuration object.
 *
 * @property-read  string|null $endpoint                 Custom endpoint URL.
 * @property-read  string|null $apiKey                   The API key to use.
 * @property-read  string      $systemPrompt             The system prompt to use.
 * @property-read  string      $model                    The model to use.
 * @property-read  bool        $try_start                Should I try starting the model?
 * @property-read  int         $max_completion_tokens    Maximum completion tokens.
 * @property-read  float       $temperature              The model temperature (0 to 2).
 * @property-read  float       $top_p                    The model top_p (0 to 1).
 *
 * @since  1.0.0
 */
interface AIServiceConfigurationInterface
{
	/**
	 * Constructor method to initialize the class with the configuration options.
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