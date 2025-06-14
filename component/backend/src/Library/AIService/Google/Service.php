<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Google;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\OpenAI\Service as OpenAIService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

class Service extends OpenAIService
{
	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->defaultEndpoint = 'https://generativelanguage.googleapis.com/v1beta/openai/';

		parent::__construct($config);
	}
}