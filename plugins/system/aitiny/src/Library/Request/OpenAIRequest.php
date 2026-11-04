<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Request;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Composer\CaBundle\CaBundle;
use Joomla\CMS\Factory;
use Akeeba\Plugin\System\AITiny\Library\Helper\Translate;
use Joomla\CMS\Version;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;

class OpenAIRequest extends AbstractRequest
{
	/**
	 * @inheritDoc
	 * @since   2.0.0
	 */
	public function request(string $path, string $method = 'POST', string|array|null $postData = '', int $timeout = 600): array
	{
		set_time_limit(10 + $timeout);

		if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://'))
		{
			$url = $path;
		}
		else
		{
			$url = $this->endpoint . ltrim($path, '/');
		}

		$headers = array_map(
			fn($k, $v) => $k . ': ' . $v,
			array_keys($this->headers), array_values($this->headers),
		);

		$client = $this->httpClient ?? HttpClient::create(
			[
				'cafile' => CaBundle::getBundledCaBundlePath(),
			]
		);

		Logger::debug(sprintf('%s request to %s', strtoupper($method), $url));
		Logger::debug('Headers:', $headers);

		if (strtoupper($method) === 'POST' && is_string($postData))
		{
			if (str_contains($postData, ';base64,'))
			{
				Logger::debug('POST data: [base64 payload omitted]');
			}
			else
			{
				Logger::debug('POST data: ' . $postData);
			}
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
						Translate::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, $errorMessage)
					);
				}
			}
			catch (\JsonException $e)
			{
				// Fall through.
			}

			throw new RuntimeException(
				Translate::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_HTTP', $statusCode, $errorResponse)
			);
		}

		$body = $response->getContent();

		try
		{
			return json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $e)
		{
			throw new RuntimeException(Translate::sprintf('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_BODY', $e->getMessage()));
		}
	}

	/**
	 * @inheritDoc
	 * @since   2.0.0
	 */
	public function proxyRequest(
		string $path, string $method = 'POST', ?string $postData = '', int $timeout = 600,
		?StreamFilterInterface $filter = null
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
		self::clearOutputBuffers();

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
			$url = $this->endpoint . ltrim($path, '/');
		}

		// Set up the request HTTP headers.
		$headers = $this->headers;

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
			CURLOPT_WRITEFUNCTION    => function ($ch, $data) use ($filter) {
				echo $filter ? $filter->write($data) : $data;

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

		if ($filter)
		{
			echo $filter->finish();

			flush();
		}

		// Cache any errors
		$errno = curl_errno($ch);
		$error = curl_error($ch);

		if ($errno > 0)
		{
			throw new RuntimeException(
				sprintf('cURL error #%d: %s', $errno, $error),
				500
			);
		}
	}

	/**
	 * Discards all active output buffers, down to the given nesting level.
	 *
	 * Stops early if a buffer cannot be removed, so it can never loop forever.
	 *
	 * @param   int  $targetLevel  The output buffer nesting level to leave in place.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	protected static function clearOutputBuffers(int $targetLevel = 0): void
	{
		while (ob_get_level() > $targetLevel)
		{
			if (!@ob_end_clean())
			{
				break;
			}
		}
	}
}
