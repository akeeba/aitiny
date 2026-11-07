<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\FileUpload;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `generate` AJAX command which is used to generate non-streaming AI responses.
 *
 * @since  1.0.0
 */
class Generate extends AbstractHandler implements AjaxHandlerInterface
{
	private bool $checkToken = true;

	private string $requestSource = 'post';

	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: generate');

		// CSRF token check
		if ($this->checkToken && !$this->getApplication()->checkToken('post'))
		{
			Logger::critical('Anti-CSRF token was not present in POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}

		// Get the input
		$input   = $this->getApplication()->getInput()->{$this->requestSource};
		$useCase = $input->getString('useCase');
		$context = $input->getString('context');
		$prompt  = $input->getRaw('prompt', '');
		$tone    = $input->getCmd('tone', '');

		if (empty($useCase))
		{
			$effectiveUseCase = $useCase ?? '(none specified)';

			Logger::alert(sprintf("Invalid use case specified: %s", $effectiveUseCase));

			throw new RuntimeException(
				Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_USECASE', $effectiveUseCase), 403
			);
		}

		// Get plugin parameters
		$pluginParams = $this->getPluginParams();
		$serviceName  = $pluginParams->get('service', 'openai');

		$serviceConfig = AIServiceConfiguration::fromPlugin($pluginParams);
		$service       = (new AIServiceFactory())->get($serviceName, $serviceConfig);

		$useCaseConfig = UseCaseConfiguration::fromPlugin($useCase, $pluginParams);

		if (!$useCaseConfig->show || !$this->isAllowedAccessLevel($useCaseConfig->accessLevel))
		{
			if (!$useCaseConfig->show)
			{
				Logger::alert(sprintf('The ‘%s’ feature has been disabled.', $useCase));
			}
			else
			{
				Logger::alert(
					sprintf(
						'User ‘%s’ does not have access to feature ‘%s’.',
						$this->getApplication()->getIdentity()?->name ?? '(Guest)',
						$useCase
					)
				);
			}

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}

		// Applying tone of voice
		$tonePrompt = empty($tone) ? null : ToneOfVoice::getPrompt($tone);

		if ($tonePrompt !== null)
		{
			$tempConfigSource               = $useCaseConfig->toArray();
			$tempConfigSource['tonePrompt'] = $tonePrompt;
			$useCaseConfig                  = new UseCaseConfiguration($tempConfigSource);
		}

		Logger::info('Sending chat completion request to the AI service and returning the final results');

		// Normalise the context, if any.
		if (!is_array($context) || empty($context))
		{
			$context = [];
		}

		// The prompt must be an array of strings, handled by AbstractOpenAICompatService::mapUserPrompt.
		if (!is_array($prompt))
		{
			$prompt = [$prompt];
		}

		// The context precedes the prompt, giving the LLM the correct timeline for chat completions.
		$prompt = array_merge($context, $prompt);

		// Handle optional file attachments.
		$attachmentsInput = $this->getApplication()->getInput()->files->get('attachments', []);

		if (!empty($attachmentsInput))
		{
			if ($useCase !== 'custom' && !str_starts_with($useCase, 'customaction'))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_CUSTOM'), 403);
			}

			$supportedMimeTypes = $service->getSupportedAttachmentMimeTypes();

			if (empty($supportedMimeTypes))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'), 403);
			}
		}

		$attachments = [];

		try
		{
			$uploadedBytes = 0;
			$uploadedFiles = 0;

			if (!empty($attachmentsInput))
			{
				$attachments           = FileUpload::handleUploadedFiles($attachmentsInput, $supportedMimeTypes);
				$uploadedBytes         = array_sum(array_map(fn($attachment) => $attachment->getSize(), $attachments));
				$uploadedFiles         = count($attachments);
				$embeddedAttachments   = FileUpload::embedFilesAsDataUris($attachments);
				$prompt                = array_merge($prompt, $embeddedAttachments);

				// The prompt now holds the only references to the (potentially large) embedded data.
				unset($embeddedAttachments, $attachmentsInput);

				// Temp files are no longer needed once embedded; clean up before the AI invocation.
				FileUpload::cleanupTempFiles($attachments);
				$attachments           = [];
			}

			/**
			 * Extension-specific information goes first, before the conversation and the user's prompt. Its files
			 * belong to third-party extensions: they never enter $attachments, so they are never deleted.
			 */
			if ($this->shouldIncludeExtras($useCase, $useCaseConfig, $input))
			{
				$extras = $this->getExtrasPrompt($input, $service, $uploadedBytes, $uploadedFiles);
				$prompt = array_merge($extras['items'], $prompt);

				$this->sendNoticesHeader($extras['notices']);

				unset($extras);
			}

			return $service->getChatCompletion($useCaseConfig, $prompt);
		}
		catch (\Throwable $e)
		{
			Logger::critical(sprintf('Chat completion failed (%s #%d)', get_class($e), $e->getCode()));
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
		finally
		{
			FileUpload::cleanupTempFiles($attachments);
		}
	}

	/**
	 * Set the value of CheckToken.
	 *
	 * @param   bool  $checkToken
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public function setCheckToken(bool $checkToken): self
	{
		$this->checkToken = $checkToken;

		return $this;
	}

	/**
	 * Set the value of RequestSource.
	 *
	 * @param   string  $requestSource
	 *
	 * @return  self
	 * @since   2.0.0
	 */
	public function setRequestSource(string $requestSource): self
	{
		$this->requestSource = $requestSource;

		return $this;
	}
}