<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Google;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Joomla\CMS\Language\Text;
use RuntimeException;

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
	 * @since 2.2.0
	 */
	public function getSupportedAttachmentMimeTypes(): array
	{
		return [
			'image/jpeg',
			'image/png',
			'image/webp',
			'image/heic',
			'image/heif',
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function createAttachmentMessage(EmbeddedAttachment $attachment): MessageInterface
	{
		if (!in_array($attachment->getMimeType(), $this->getSupportedAttachmentMimeTypes(), true))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'));
		}

		return new $this->imageMessageClass($attachment->getDataUri());
	}
}