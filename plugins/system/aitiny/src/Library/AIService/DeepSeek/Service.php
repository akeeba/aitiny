<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\DeepSeek;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

/**
 * AI service implementation for DeepSeek.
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
		$this->defaultEndpoint = 'https://api.deepseek.com/v1';

		parent::__construct($config);
	}
}