<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Google;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;

/**
 * AI service implementation for Google.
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
		$this->defaultEndpoint = 'https://generativelanguage.googleapis.com/v1beta/openai/';

		parent::__construct($config);
	}

	/**
	 * @inheritDoc
	 * @since 2.1.0
	 */
	public function getSupportedAttachmentMimeTypes(): array
	{
		return ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
	}
}