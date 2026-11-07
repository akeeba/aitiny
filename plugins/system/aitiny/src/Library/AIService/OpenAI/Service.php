<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\OpenAI;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Joomla\CMS\Language\Text;
use RuntimeException;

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
	 * @since 2.2.0
	 */
	public function getSupportedAttachmentMimeTypes(): array
	{
		return [
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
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

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function getSupportedAttachmentUrlMimeTypes(): array
	{
		// Chat Completions fetches images given by URL; other file types need the Files API.
		return [
			'image/jpeg',
			'image/png',
			'image/gif',
			'image/webp',
		];
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function createRemoteAttachmentMessage(RemoteAttachment $attachment): MessageInterface
	{
		if (!in_array($attachment->getMimeType(), $this->getSupportedAttachmentUrlMimeTypes(), true))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'));
		}

		return $this->imageMessageClass::fromURL($attachment->getUrl());
	}
}