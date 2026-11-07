<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService\Custom;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AbstractOpenAICompatService;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Exception;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

/**
 * AI service implementation for custom OpenAI-compatible APIs.
 *
 * @since  1.0.0
 */
class Service extends AbstractOpenAICompatService
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function filterModels(array $model): bool
	{
		if (!isset($model['status']) || ($model['status'] ?? '') === 'downloaded')
		{
			return true;
		}

		return false;
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string|array $prompts, ?array $jsonSchema = null): string
	{
		$this->conditionalStartModel($configuration);

		return parent::getChatCompletion($configuration, $prompts, $jsonSchema);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function getEndpoint(): string
	{
		// Get the configured endpoint.
		$endpoint = trim($this->config->endpoint ?: $this->defaultEndpoint);;

		return $this->sanitiseEndpoint($endpoint);
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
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
	 * @since 3.0.0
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
	 * Auto-starts the model if necessary.
	 *
	 * @param   UseCaseConfigurationInterface  $configuration
	 *
	 * @return  void
	 * @throws  ClientExceptionInterface
	 * @throws  RedirectionExceptionInterface
	 * @throws  ServerExceptionInterface
	 * @throws  TransportExceptionInterface
	 * @since   1.0.0
	 */
	private function conditionalStartModel(UseCaseConfigurationInterface $configuration): void
	{
		if (!$this->config->try_start)
		{
			return;
		}

		try
		{
			$response = $this->requestProcessor->request(
				'/models/start', 'POST', json_encode(
				[
					'model' => $configuration->model ?: $this->config->model,
				]
			), 600
			);
		}
		catch (Exception)
		{
			// Ignore failure at this stage.
		}
	}
}