<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AIService\OpenAI;

\defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Component\AITiny\Administrator\Library\AITypes\Messages\RoleEnum;
use Akeeba\Component\AITiny\Administrator\Library\Config\AIServiceConfigurationInterface;

class Service extends AbstractOpenAICompatService
{
	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint         = $this->defaultEndpoint ?: 'https://api.openai.com/v1';
		$this->defaultSystemPromptRole = RoleEnum::DEVELOPER;

		parent::__construct($config);
	}

	/** @inheritDoc */
	protected function isConfigured(): bool
	{
		return !empty(trim($this->config->apiKey ?? ''));
	}


	/** @inheritDoc */
	protected function filterModels(array $model): bool
	{
		return true;
	}
}