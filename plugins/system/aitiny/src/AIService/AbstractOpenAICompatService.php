<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Composer\CaBundle\CaBundle;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;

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

	/** @inheritDoc */
	public function __construct(AIServiceConfigurationInterface $config)
	{
		$this->config = $config;
	}

	/** @inheritDoc */
	public function getModels(bool $forceReload = false, bool $withMeta = false): array
	{
		if (!$this->isConfigured())
		{
			return [];
		}

		$cacheId = hash(
			'sha1',
			sprintf('%s:%s:%s', static::class, $this->getEndpoint(), $this->config->apiKey)
		);

		$cache = $this->getCacheController();

		if ($forceReload)
		{
			$cache->remove($cacheId);
		}

		$response = $cache->get(fn() => $this->getModelsRawData(), [], $cacheId);

		if (!is_array($response) || !isset($response['data']))
		{
			return [];
		}

		$modelsWithMeta = array_filter($response['data'], [$this, 'filterModels']);

		if ($withMeta)
		{
			return $modelsWithMeta;
		}

		return array_map(fn($model) => $model['id'] ?? $model['name'], $modelsWithMeta);
	}

	/** @inheritDoc */
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string|array $userPrompt): string
	{
		if (!$this->isConfigured())
		{
			return '';
		}

		// Create the messages for the payload
		$messages = [
			[
				'role'    => 'system',
				'content' => $this->config->systemPrompt,
			],
		];

		if ($configuration->systemPrompt)
		{
			$messages[] = [
				'role'    => 'system',
				'content' => $configuration->systemPrompt,
			];
		}

		if (is_string($userPrompt))
		{
			$messages[] = [
				'role'    => 'user',
				'content' => $userPrompt,
			];
		}
		else
		{
			foreach ($userPrompt as $aUserPrompt)
			{
				$messages[] = [
					'role'    => 'user',
					'content' => $aUserPrompt,
				];
			}
		}

		// Construct the payload
		$payload = [
			'model'       => $configuration->model ?: $this->config->model,
			'messages'    => $messages,
			'n'           => 1,
			'stream'      => false,
			'temperature' => $configuration->temperature ?? $this->config->temperature,
			'top_p'       => $configuration->top_p ?? $this->config->top_p,
		];

		$max_completion_tokens = $configuration->max_completion_tokens ?? $this->config->max_completion_tokens;

		if ($max_completion_tokens)
		{
			$payload['max_completion_tokens'] = $max_completion_tokens;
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

		// Get response
		$response = $this->request('/chat/completions', 'POST', json_encode($payload));

		$content = $response['choices'][0]['message']['content'] ?? null;

		if ($content === null)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT'));
		}

		return $content;
	}

	/** @inheritDoc */
	public function getEndpoint(): string
	{
		// Get the configured endpoint.
		$endpoint = trim($this->config->endpoint ?: $this->defaultEndpoint);;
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
		catch (\Exception $e)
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

	/** @inheritDoc */
	public function supportsParameter(string $parameterName): bool
	{
		return true;
	}

	/**
	 * Get the raw models data from the API.
	 *
	 * By default, it calls the `/models` path of the API endpoint.
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	protected function getModelsRawData(): array
	{
		return $this->request('/models', 'GET');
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
	abstract protected function filterModels(array $model): bool;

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
	 * Make an HTTP request to the service and return the parsed JSON response.
	 *
	 * @param   string       $path      The relative path to the endpoint URL.
	 * @param   string       $method    The HTTP method (default: POST).
	 * @param   string|null  $postData  POST data to send.
	 * @param   int          $timeout   Timeout in seconds (default: 600).
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	protected function request(string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600): array
	{
		set_time_limit(10 + $timeout);;

		if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
		{
			$url = $path;
		}
		else
		{
			$url = $this->getEndpoint() . ltrim($path, '/');
		}

		$headers = [
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		];

		if (trim($this->config->apiKey ?? ''))
		{
			$headers['Authorization'] = 'Bearer ' . trim($this->config->apiKey);
		}

		$client = HttpClient::create(
			[
				'cafile' => CaBundle::getBundledCaBundlePath(),
			]
		);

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
			throw new RuntimeException(
				Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, strip_tags($response->getContent()))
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
}