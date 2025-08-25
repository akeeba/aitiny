<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AIService;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\MessageInterface;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\ImageMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\TextMessage;
use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\RoleEnum;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Composer\CaBundle\CaBundle;
use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;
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

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->config = $config;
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

		if ($forceReload)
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

		$payload = $this->prepareChatCompletionPayload($configuration, $prompts, $jsonSchema);

		// Get the response.
		$response = $this->request($this->uriPathForChatCompletion, 'POST', json_encode($payload));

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
		$payload = $this->prepareChatCompletionPayload($configuration, $userPrompt, $jsonSchema, true);

		// Execute the request
		$this->proxyRequest($this->uriPathForChatCompletion, 'POST', json_encode($payload));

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

		return $content;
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

		// Construct the payload
		$payload = [
			'model'       => $configuration->model ?: $this->config->model,
			'messages'    => $messages,
			'n'           => 1,
			'stream'      => $streaming,
			'temperature' => $configuration->temperature ?? $this->config->temperature,
			'top_p'       => $configuration->top_p ?? $this->config->top_p,
		];

		if ($payload['temperature'] < 0)
		{
			unset($payload['temperature']);
		}

		if ($payload['top_p'] < 0)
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
			$data = $this->request($this->uriPathForModels, 'GET', timeout: 5);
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
	 * Make an HTTP request to the service and return the parsed JSON response.
	 *
	 * @param   string       $path      The relative path to the endpoint URL.
	 * @param   string       $method    The HTTP method (default: POST).
	 * @param   string|null  $postData  POST data to send.
	 * @param   int          $timeout   Timeout in seconds (default: 600).
	 *
	 * @return  array
	 * @throws  ClientExceptionInterface
	 * @throws  RedirectionExceptionInterface
	 * @throws  ServerExceptionInterface
	 * @throws  TransportExceptionInterface
	 * @since   1.0.0
	 */
	protected function request(string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600): array
	{
		set_time_limit(10 + $timeout);

		if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
		{
			$url = $path;
		}
		else
		{
			$url = $this->getEndpoint() . ltrim($path, '/');
		}

		$headers = $this->requestHTTPHeaders();
		$headers = array_map(
			fn($k, $v) => $k . ': ' . $v,
			array_keys($headers), array_values($headers),
		);

		$client = HttpClient::create(
			[
				'cafile' => CaBundle::getBundledCaBundlePath(),
			]
		);

		Logger::debug(sprintf('%s request to %s', strtoupper($method), $url));
		Logger::debug('Headers:', $headers);

		if (strtoupper($method) === 'POST')
		{
			Logger::debug('POST data: ' . $postData);
		}

		/** @var \Symfony\Contracts\HttpClient\ResponseInterface $response */
		$response = match (strtoupper($method))
		{
			'POST' => $client->request(
				'POST', $url, [
					'body'    => $postData,
					'headers' => $headers,
					'timeout' => $timeout,
				]
			),
			default => $client->request(
				'GET', $url, [
					'headers' => $headers,
					'timeout' => $timeout,
				]
			),
		};

		$statusCode = $response->getStatusCode();

		if ($statusCode < 200 || $statusCode >= 300)
		{
			$errorResponse = strip_tags($response->getContent(false));

			try
			{
				$parsedErrorResponse = json_decode($errorResponse, false, flags: JSON_THROW_ON_ERROR);
				$errorMessage        = $parsedErrorResponse?->error?->message ?? ($parsedErrorResponse?->error ?? null);
				$errorMessage        = is_string($errorMessage) ? $errorMessage : null;

				if ($errorMessage)
				{
					throw new RuntimeException(
						Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, $errorMessage)
					);
				}
			}
			catch (\JsonException $e)
			{
				// Fall through.
			}

			throw new RuntimeException(
				Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, $errorResponse)
			);
		}

		$body = $response->getContent();

		try
		{
			return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $e)
		{
			throw new RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_BODY', $e->getMessage()));
		}
	}

	/**
	 * Make an HTTP request to the service and proxy the response to the browser.
	 *
	 * @param   string       $path      The relative path to the endpoint URL.
	 * @param   string       $method    The HTTP method (default: POST).
	 * @param   string|null  $postData  POST data to send.
	 * @param   int          $timeout   Timeout in seconds (default: 600).
	 *
	 * @return  void
	 * @throws  Exception
	 * @since   1.0.0
	 */
	protected function proxyRequest(string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600
	): void
	{
		// Set a reasonable time limit.
		set_time_limit(10 + $timeout);

		// Allow user abort
		if (function_exists('ignore_user_abort'))
		{
			ignore_user_abort(false);
		}

		// Disable output compression, and try to enable implicit flush(), just in case.
		if (function_exists('ini_set'))
		{
			@ini_set('zlib.output_compression', 0);
			@ini_set('implicit_flush', 1);
			@ini_set('output_buffering', 0);
		}

		// Disable output buffering.
		$junk = 0;

		while (@ob_end_clean())
		{
			// Useless junk for static analysers...
			$junk++;
		}

		// Try enabling implicit flush another way, just in case.
		if (function_exists('ob_implicit_flush'))
		{
			@ob_implicit_flush(true);
		}

		/**
		 * THIS IS VERY IMPORTANT! DO NOT REMOVE! DO NOT CHANGE!
		 *
		 * If you do not set this header, window.fetch will NOT treat the response as streaming!
		 */
		header('Content-Type: text/event-stream; charset=utf-8');
		// Send HTTP headers to keep the connection open
		header('Cache-Control: no-cache');
		header('Connection: keep-alive');
		header('X-Content-Type-Options: nosniff');

		/**
		 * Disable buffering on NginX
		 * @link https://nginx.org/en/docs/http/ngx_http_proxy_module.html#proxy_buffering
		 */
		header('X-Accel-Buffering: no');

		// Normalise the AI service URL.
		if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
		{
			$url = $path;
		}
		else
		{
			$url = $this->getEndpoint() . ltrim($path, '/');
		}

		// Set up the request HTTP headers.
		$headers = $this->requestHTTPHeaders();

		if (isset($headers['Accept']))
		{
			unset ($headers['Accept']);
		}

		if (isset($headers['Expect']))
		{
			unset ($headers['Expect']);
		}

		if (!empty($postData))
		{
			$headers['Content-Length'] = \strlen($postData);
		}

		$headers = array_map(
			fn($k, $v) => $k . ': ' . $v,
			array_keys($headers), array_values($headers),
		);

		$cURLOptions = [
			// This is necessary, as we are proxying using CURLOPT_WRITEFUNCTION
			CURLOPT_RETURNTRANSFER   => false,
			CURLOPT_HTTPHEADER       => $headers,
			CURLOPT_POSTFIELDS       => $postData,
			CURLOPT_BUFFERSIZE       => 128,
			CURLOPT_WRITEFUNCTION    => function ($ch, $data) {
				echo $data;

				flush();

				return strlen($data);
			},
			CURLOPT_TIMEOUT          => $timeout,
			CURLOPT_CONNECTTIMEOUT   => $timeout,
			CURLOPT_USERAGENT        => (new Version())->getUserAgent('Joomla', true, false),
			CURLOPT_FOLLOWLOCATION   => true,
			CURLOPT_PROGRESSFUNCTION => function ($ch, $download_size, $downloaded, $upload_size, $uploaded) {
				if (connection_aborted())
				{
					return 1;
				}

				return 0;
			},
			CURLOPT_NOPROGRESS       => 0,
		];

		// Proxy configuration
		$app = Factory::getApplication();

		if ($app->get('proxy_enable'))
		{
			$cURLOptions[CURLOPT_PROXY] = $app->get('proxy_host') . ':' . $app->get('proxy_port');

			if ($user = $app->get('proxy_user'))
			{
				$cURLOptions[CURLOPT_PROXYUSERPWD] = $user . ':' . $app->get('proxy_pass');
			}
		}

		// HTTP method
		switch (strtoupper($method))
		{
			case 'POST':
				$cURLOptions[CURLOPT_POST] = true;
				break;

			case 'GET':
				$cURLOptions[CURLOPT_HTTPGET] = true;
				break;

			default:
				$cURLOptions[CURLOPT_CUSTOMREQUEST] = strtoupper($method);
				break;
		}

		// Run the cURL request
		$ch = curl_init($url);

		curl_setopt_array($ch, $cURLOptions);
		curl_exec($ch);

		// Cache any errors
		$errno = curl_errno($ch);
		$error = curl_error($ch);

		// Close cURL
		curl_close($ch);

		if ($errno > 0)
		{
			throw new RuntimeException(
				sprintf('cURL error #%d: %s', $errno, $error),
				500
			);
		}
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
			fn($aUserPrompt) => $aUserPrompt instanceof MessageInterface
				? $aUserPrompt
				: $this->mapUserPrompt($aUserPrompt)[0],
			$userPrompt
		);
	}
}