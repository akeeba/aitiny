<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\GitHub;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

class Service extends AbstractOpenAICompatService
{
	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint          = 'https://models.github.ai';
		$this->uriPathForModels         = '/catalog/models';
		$this->uriPathForChatCompletion = '/inference/chat/completions';

		parent::__construct($config);
	}

	/** @inheritDoc */
	public function supportsParameter(string $parameterName): bool
	{
		/** @link https://docs.anthropic.com/en/api/openai-sdk#detailed-openai-compatible-api-support */
		return match (strtolower(trim($parameterName)))
		{
			/**
			 * Explicitly supported parameters.
			 *
			 * @link https://docs.github.com/en/rest/models/inference?apiVersion=2022-11-28
			 */
			'frequency_penalty',
			'modalities',
			'presence_penalty',
			'response_format',
			'seed',
			'max_tokens',
			'model',
			'stop',
			'stream',
			'stream_options',
			'temperature',
			'tool_choice',
			'tools',
			'top_p',
			=> true,
			// Everything else: let's assume it's not supported...
			default => false,
		};
	}

	/** @inheritDoc */
	protected function requestHTTPHeaders(): array
	{
		return array_merge(
			parent::requestHTTPHeaders(),
			[
				// See https://docs.github.com/en/rest/models/inference?apiVersion=2022-11-28
				'X-GitHub-Api-Version' => '2022-11-28'
			]
		);
	}


}