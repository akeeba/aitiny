<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;

/**
 * Interface for an AI service provider definition.
 *
 * @since  1.0.0
 */
interface AIServiceInterface
{
	/**
	 * The constructor of the instance.
	 *
	 * @param   AIServiceConfigurationInterface  $configuration  The service configuration to use.
	 *
	 * @since   1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $configuration);

	/**
	 * Returns a list of models known to the service.
	 *
	 * @param   bool  $forceReload  Should I bypass the cache and reload the model list afresh?
	 * @param   bool  $withMeta     Set to true to return the raw model objects from the API.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array;

	/**
	 * Get generated text from the AI service.
	 *
	 * @param   UseCaseConfigurationInterface  $configuration  The use case configuration.
	 * @param   string                         $userPrompt     The user prompt.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string $userPrompt): string;
}