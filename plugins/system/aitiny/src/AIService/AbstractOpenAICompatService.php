<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\AIService;

use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfigurationInterface;
use Akeeba\Plugin\System\AITiny\Library\Filter\TextFilter;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\CallbackController;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\String\PunycodeHelper;
use Joomla\CMS\Uri\Uri;
use RuntimeException;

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
		$cacheId = hash(
			'sha1',
			sprintf('%s:%s:%s', static::class, $this->getEndpoint(), $this->config->apiKey)
		);

		$cache = $this->getCacheController();

		if ($forceReload)
		{
			$cache->remove($cacheId);
		}

		$response = $cache->get(fn() => $this->request('/v1/models', 'GET'), [], $cacheId);

		if (!is_array($response) || !isset($response['data']))
		{
			return [];
		}

		$modelsWithMeta = array_filter($response['data'], [$this, 'filterModels']);

		if ($withMeta)
		{
			return $modelsWithMeta;
		}

		return array_map(fn($model) => $model['id'], $modelsWithMeta);
	}

	/** @inheritDoc */
	public function getChatCompletion(UseCaseConfigurationInterface $configuration, string $userPrompt): string
	{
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

		$messages[] = [
			'role'    => 'user',
			'content' => $userPrompt,
		];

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

		$url      = $this->getEndpoint() . '/v1/chat/completions';
		$response = $this->request($url, 'POST', json_encode($payload));

		$content = $response['choices'][0]['message']['content'] ?? null;

		if ($content === null)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_NO_CONTENT'));
		}

		return TextFilter::getInstance()->clean($content);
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
	 * Retrieves the configured endpoint after performing validation checks.
	 *
	 * @return  string  The validated endpoint URL.
	 *
	 * @throws  RuntimeException If the endpoint is empty.
	 * @throws  RuntimeException If the endpoint is not a valid HTTP or HTTPS URL.
	 * @throws  RuntimeException If the endpoint's hostname cannot be resolved.
	 *
	 * @since   1.0.0
	 */
	protected function getEndpoint(): string
	{
		// Get the configured endpoint.
		$endpoint = trim($this->config->endpoint ?: $this->defaultEndpoint);;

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

		// Sanity check: the endpoint hostname must resolve
		$hostPunyCode = PunycodeHelper::toPunycode($uri->getHost());
		$host         = $uri->getHost();
		$isValidHost  = dns_check_record($host, 'A')
		                || dns_check_record($host, 'AAAA')
		                || dns_check_record($host, 'CNAME')
		                || dns_check_record($hostPunyCode, 'A')
		                || dns_check_record($hostPunyCode, 'AAAA')
		                || dns_check_record($hostPunyCode, 'CNAME');

		if (!$isValidHost)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_ENDPOINT_HOSTNAME'));
		}

		$endpoint = rtrim($endpoint, '/') . '/';

		return $endpoint;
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

		$http    = HttpFactory::getHttp();
		$url     = $this->getEndpoint() . ltrim($path, '/');
		$headers = [
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		];

		if (trim($this->config->apiKey ?? ''))
		{
			$headers['Authorization'] = 'Bearer ' . trim($this->config->apiKey);
		}

		$response = match (strtoupper($method))
		{
			'POST' => $http->post($url, $postData, $headers, $timeout),
			default => $http->get($url, $headers, $timeout),
		};

		$statusCode = $response->getStatusCode();

		if ($statusCode < 200 || $statusCode >= 300)
		{
			throw new RuntimeException(Text::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, $response->body));
		}

		$body = $response->body;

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