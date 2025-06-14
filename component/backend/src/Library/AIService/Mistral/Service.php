<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AIService\Mistral;

\defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Library\AIService\OpenAI\Service as OpenAIService;
use Akeeba\Component\AITiny\Administrator\Library\Config\AIServiceConfigurationInterface;

class Service extends OpenAIService
{
	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://api.mistral.ai/v1';

		parent::__construct($config);
	}

	public function supportsParameter(string $parameterName): bool
	{
		return !in_array(
			strtolower(trim($parameterName)),
			['max_completion_tokens']
		);
	}
}