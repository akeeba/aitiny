<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\OpenAI;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

/**
 * AI service implementation for OpenAI.
 *
 * @since  1.0.0
 */
class Service extends AbstractOpenAICompatService
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint         = $this->defaultEndpoint ?: 'https://api.openai.com/v1';
		$this->defaultSystemPromptRole = RoleEnum::DEVELOPER;

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function isConfigured(): bool
	{
		return !empty(trim($this->config->apiKey ?? ''));
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function filterModels(array $model): bool
	{
		return true;
	}
}