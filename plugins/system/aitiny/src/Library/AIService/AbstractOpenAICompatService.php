<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\EmbeddedAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\RemoteAttachment;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\ImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Helper\ReasoningStripper;
use Akeeba\Plugin\System\AITiny\Library\Helper\SseReasoningFilter;
use Akeeba\Plugin\System\AITiny\Library\Request\OpenAIRequest;
use Akeeba\Plugin\System\AITiny\Library\Request\RequestInterface;
use Composer\CaBundle\CaBundle;
use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;

/**
 * An abstract implementation of an OpenAI-compatible service.
 *
 * @since  1.0.0
 */
abstract class AbstractOpenAICompatService implements AIServiceInterface
{
	/**
	 * The service configuration.
	 *
	 * @var   AIServiceConfigurationInterface
	 * @since 1.0.0
	 */
	protected AIServiceConfigurationInterface $config;

	/**
	 * The default endpoint for this service, if none is specified.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $defaultEndpoint = '';

	/**
	 * The default user role for system prompts.
	 *
	 * On OpenAI we can use DEVELOPER, so that the user prompt cannot override the system prompt. Everywhere else, we
	 * use SYSTEM.
	 *
	 * @var   RoleEnum
	 * @since 1.0.0
	 */
	protected RoleEnum $defaultSystemPromptRole = RoleEnum::SYSTEM;

	/**
	 * The URI path to fetch a list of models.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $uriPathForModels = '/models';

	/**
	 * The URI path to ask the AI service for chat completion.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $uriPathForChatCompletion = '/chat/completions';

	/**
	 * The class name for creating a text message.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $textMessageClass = TextMessage::class;

	/**
	 * The class name for creating an image message.
	 *
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $imageMessageClass = ImageMessage::class;

	protected RequestInterface $requestProcessor;

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->config = $config;
		$this->requestProcessor = new OpenAIRequest(
			$this->getEndpoint(),
			$this->requestHTTPHeaders()
		);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array
	{
		if (!$this->isConfigured())
		{
			return [];
		}

		$cacheId = hash(
			'sha1',
			sprintf('%s:%s:%s:%s', static::class, $this->getEndpoint(), $this->config->apiKey, $withMeta ? 'meta' : 'nometa')
		);

		$cache = $this->getCacheController();

		// Only remove what exists: Joomla's file storage warns when unlinking a cache file which is not there.
		if ($forceReload && $cache->contains($cacheId))
		{
			$cache->remove($cacheId);
		}

		$response = $cache->get(fn() => $this->getModelsRawData(), [], $cacheId);

		if ($response instanceof Throwable)
		{
			throw $response;
		}

		if (!is_array($response))
		{
			return [];
		}

		$modelsWithMeta = array_filter($response['data'] ?? $response, [$this, 'filterModels']);

		if ($withMeta)
		{
			return $modelsWithMeta;
		}

		return array_map(fn($model) => $model['id'] ?? $model['name'], $modelsWithMeta);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function getChatCompletion(
		UseCaseConfigurationInterface $configuration, string|array $prompts, ?array $jsonSchema = null
	): string
	{
		if (!$this->isConfigured())
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NOT_CONFIGURED'));
		}

		$payload  = $this->prepareChatCompletionPayload($configuration, $prompts, $jsonSchema);
		$postData = json_encode($payload);

		// The payload may carry attachments tens of MiB in size; free it before the request.
		unset($payload);

		// Get the response.
		$response = $this->requestProcessor->request(
			$this->uriPathForChatCompletion, 'POST', $postData, 600
		);

		unset($postData);

		return $this->extractContentFromResponse($response);
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function proxyChatCompletion(
		UseCaseConfigurationInterface $configuration, string|array $userPrompt, ?array $jsonSchema = null
	): never
	{
		if (!$this->isConfigured())
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NOT_CONFIGURED_FOR_STREAM'));
		}

		if (!function_exists('curl_init'))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CURL'));
		}

		// Get the request payload
		$payload  = $this->prepareChatCompletionPayload($configuration, $userPrompt, $jsonSchema, true);
		$postData = json_encode($payload);

		// The payload may carry attachments tens of MiB in size; free it before the request.
		unset($payload);

		// Execute the request
		$this->requestProcessor->proxyRequest(
			$this->uriPathForChatCompletion, 'POST', $postData, 600, new SseReasoningFilter()
		);

		// Finally, close the application.
		Factory::getApplication()->close();

		// The following line never executes; it's here only because close() is type `void` instead of `never`.
		throw new \LogicException('This error message should never be displayed.');
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function getEndpoint(): string
	{
		return $this->sanitiseEndpoint($this->defaultEndpoint);
	}

	/**
	 * Sanitises the AI service's endpoint URL.
	 *
	 * @param   string  $endpoint  The endpoint URL.
	 *
	 * @return  string  The sanitised endpoint URL.
	 * @since   1.0.0
	 */
	protected function sanitiseEndpoint(string $endpoint): string
	{
		$endpoint = rtrim($endpoint, '/');;

		// Sanity check: the endpoint cannot be empty.
		if (empty($endpoint))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_ENDPOINT'));
		}

		// Sanity check: the endpoint must be a valid http or https URL.
		try
		{
			$uri = new Uri($endpoint);
		}
		catch (Exception $e)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_ENDPOINT'));
		}

		if (!in_array($uri->getScheme(), ['http', 'https']))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_ENDPOINT'));
		}

		$endpoint = rtrim($endpoint, '/') . '/';

		return $endpoint;
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function supportsParameter(string $parameterName): bool
	{
		return true;
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	public function getSupportedAttachmentMimeTypes(): array
	{
		return [];
	}

	/**
	 * Creates a provider-specific message from an embedded attachment.
	 *
	 * The default implementation rejects all attachments.
	 *
	 * @param   EmbeddedAttachment  $attachment  The embedded attachment to convert.
	 *
	 * @return  MessageInterface
	 * @throws  RuntimeException When the provider does not support this attachment type.
	 * @since   3.0.0
	 */
	protected function createAttachmentMessage(EmbeddedAttachment $attachment): MessageInterface
	{
		throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'));
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	public function getSupportedAttachmentUrlMimeTypes(): array
	{
		return [];
	}

	/**
	 * Creates a provider-specific message from an attachment given by URL.
	 *
	 * The default implementation rejects all attachments given by URL.
	 *
	 * @param   RemoteAttachment  $attachment  The attachment to convert.
	 *
	 * @return  MessageInterface
	 * @throws  RuntimeException When the provider does not support this attachment type by URL.
	 * @since   3.0.0
	 */
	protected function createRemoteAttachmentMessage(RemoteAttachment $attachment): MessageInterface
	{
		throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'));
	}

	/**
	 * Extract the text content from the AI service's response array.
	 *
	 * @param   array  $response  The raw response array.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	protected function extractContentFromResponse(array $response): string
	{
		$content = $response['choices'][0]['message']['content'] ?? null;

		if ($content === null)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT'));
		}

		// Reasoning models may return their reasoning inline, in a leading <think>…</think> block.
		return ReasoningStripper::strip($content);
	}

	/**
	 * Prepare the request payload for a chat completion
	 *
	 * @param   UseCaseConfigurationInterface  $configuration  The use case configuration.
	 * @param   string|array                   $userPrompt     The user prompt(s) to use.
	 * @param   array|null                     $jsonSchema     Optional. Use this JSON schema in the reply.
	 * @param   bool                           $streaming      Is it a streaming reply?
	 *
	 * @return  array|null
	 * @since   1.0.0
	 */
	protected function prepareChatCompletionPayload(
		UseCaseConfigurationInterface $configuration, string|array $userPrompt, ?array $jsonSchema = null,
		bool $streaming = false
	): ?array
	{
		if (!$this->isConfigured())
		{
			return null;
		}

		// Create the messages for the payload
		$messages = [
			TextMessage::fromString($this->config->systemPrompt)->role($this->defaultSystemPromptRole),
		];

		if ($configuration->systemPrompt)
		{
			if ($configuration->overrideSystem)
			{
				$messages = [];
			}

			$messages[] = TextMessage::fromString($configuration->systemPrompt)->role($this->defaultSystemPromptRole);
		}

		if ($configuration->tonePrompt)
		{
			$messages[] = TextMessage::fromString($configuration->tonePrompt)->role($this->defaultSystemPromptRole);
		}

		$messages = array_merge($messages, $this->mapUserPrompt($userPrompt));

		// Construct the payload. Temperature and top_p lower than 0.001 are not sent at all.
		$payload = [
			'model'       => $configuration->model ?: $this->config->model,
			'messages'    => $messages,
			'n'           => 1,
			'stream'      => $streaming,
			'temperature' => $configuration->temperature ?? $this->config->temperature,
			'top_p'       => $configuration->top_p ?? $this->config->top_p,
		];

		if ($payload['temperature'] < 0.001)
		{
			unset($payload['temperature']);
		}

		if ($payload['top_p'] < 0.001)
		{
			unset($payload['top_p']);
		}

		$max_completion_tokens = $configuration->max_completion_tokens ?? $this->config->max_completion_tokens;

		if ($max_completion_tokens)
		{
			$payload['max_completion_tokens'] = $max_completion_tokens;
		}

		if (!empty($jsonSchema))
		{
			$payload['response_format'] = [
				'type'        => 'json_schema',
				'json_schema' => $jsonSchema,
			];
		}

		// Filter out unsupported parameters
		if (!$this->supportsParameter('n'))
		{
			unset($payload['n']);
		}

		if (!$this->supportsParameter('stream'))
		{
			unset($payload['stream']);
		}

		if (!$this->supportsParameter('temperature'))
		{
			unset($payload['temperature']);
		}

		if (!$this->supportsParameter('top_p'))
		{
			unset($payload['top_p']);
		}

		if (!$this->supportsParameter('max_completion_tokens'))
		{
			// Providers which only know the older max_tokens parameter get the limit under that name.
			if (isset($payload['max_completion_tokens']) && $this->supportsParameter('max_tokens'))
			{
				$payload['max_tokens'] = $payload['max_completion_tokens'];
			}

			unset($payload['max_completion_tokens']);
		}

		if (!empty($jsonSchema) && !$this->supportsParameter('response_format'))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_JSON_SCHEMA_NOT_SUPPORTED'));
		}

		return $payload;
	}

	/**
	 * Get the raw models data from the API.
	 *
	 * By default, it calls the `/models` path of the API endpoint.
	 *
	 * @return  array
	 * @throws  ClientExceptionInterface
	 * @throws  RedirectionExceptionInterface
	 * @throws  ServerExceptionInterface
	 * @throws  TransportExceptionInterface
	 * @since   1.0.0
	 */
	protected function getModelsRawData(): array|Throwable
	{
		try
		{
			$data = $this->requestProcessor->request($this->uriPathForModels, 'GET', 5, 600);
		}
		catch (Throwable $e)
		{
			return $e;
		}

		return $data;
	}

	/**
	 * Filter function to choose the models to return.
	 *
	 * This method is fed one model definition at a time. It needs to return true if the model is to be included in the
	 * list of models to return.
	 *
	 * @param   array  $model
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	protected function filterModels(array $model): bool
	{
		return true;
	}

	/**
	 * Is the service fully and properly configured?
	 *
	 * @return  bool
	 * @since   1.0.0
	 */
	protected function isConfigured(): bool
	{
		return true;
	}

	/**
	 * Returns an associative array of HTTP headers to use when making requests to the AI service.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	protected function requestHTTPHeaders(): array
	{
		$apiKey = trim($this->config->apiKey ?: '') ?: null;

		return array_filter(
			[
				'Content-Type'  => 'application/json',
				'Accept'        => 'application/json',
				'Authorization' => $apiKey ? ('Bearer ' . trim($this->config->apiKey)) : null,
			]
		);
	}

	/**
	 * Retrieves the Joomla callback cache controller instance configured with specific options.
	 *
	 * @return  CallbackController  The cache controller instance.
	 *
	 * @throws  Exception
	 * @since   1.0.0
	 */
	protected function getCacheController(): CallbackController
	{
		$application = Factory::getApplication();
		$options     = [
			'defaultgroup' => 'plg_system_aitiny',
			'cachebase'    => $application->get('cache_path', JPATH_CACHE),
			'lifetime'     => 3600,
			'language'     => $application->get('language', 'en-GB'),
			'storage'      => $application->get('cache_handler', 'file'),
			'locking'      => true,
			'locktime'     => 15,
			'checkTime'    => true,
			'caching'      => true,
		];

		return Factory::getContainer()
			->get(CacheControllerFactoryInterface::class)
			->createCacheController('callback', $options);

	}

	/**
	 * Maps a user prompt input to an array of message objects.
	 *
	 * If the input is a string, it creates a single message with a user-defined role.
	 * If the input is an array, it processes each element, ensuring all elements are message objects.
	 *
	 * @param   array|string  $userPrompt  The user prompt input.
	 *
	 * @return  array  An array of message objects derived from the provided user prompt input.
	 * @since   1.0.0
	 */
	protected function mapUserPrompt(array|string $userPrompt): array
	{
		if (is_string($userPrompt))
		{
			// Detect Base64 images, return them as a single member ImageMessage array
			if (preg_match('#^data:image/[a-z]+;base64,[A-Za-z0-9+/]+={0,2}$#', $userPrompt))
			{
				return [(new $this->imageMessageClass($userPrompt))->role(RoleEnum::USER)];
			}

			// Otherwise default to a standard TextMessage
			return [(new $this->textMessageClass($userPrompt))->role(RoleEnum::USER)];
		}

		// These are context messages, giving us the chat history.
		if (isset($userPrompt['role']) && isset($userPrompt['message']))
		{
			return [(new $this->textMessageClass($userPrompt['message']))
				->role(RoleEnum::tryFrom($userPrompt['role']) ?? RoleEnum::USER)];
		}

		return array_map(
			fn($aUserPrompt) => match (true)
				{
					$aUserPrompt instanceof MessageInterface     => $aUserPrompt,
					$aUserPrompt instanceof EmbeddedAttachment  => $this->createAttachmentMessage($aUserPrompt)->role(RoleEnum::USER),
					$aUserPrompt instanceof RemoteAttachment    => $this->createRemoteAttachmentMessage($aUserPrompt)->role(RoleEnum::USER),
					default                                      => $this->mapUserPrompt($aUserPrompt)[0],
				},
			$userPrompt
		);
	}
}