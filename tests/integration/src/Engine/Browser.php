<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Engine;

/**
 * A minimal cURL browser with its own cookie jar: one instance is one logged-in (or anonymous) visitor.
 */
final class Browser
{
	private string $cookieJar;

	public function __construct(private string $baseUrl)
	{
		$this->baseUrl   = rtrim($baseUrl, '/') . '/';
		$this->cookieJar = tempnam(sys_get_temp_dir(), 'aitiny_e2e_cookies_');
	}

	public function __destruct()
	{
		@unlink($this->cookieJar);
	}

	/**
	 * @return  array{status: int, body: string, url: string, headers: array<string, string>}
	 */
	public function get(string $path): array
	{
		return $this->request($path);
	}

	/**
	 * @param   array     $fields   Form fields; sent as application/x-www-form-urlencoded.
	 * @param   string[]  $headers  Extra request headers, as "Name: value" lines.
	 *
	 * @return  array{status: int, body: string, url: string, headers: array<string, string>}
	 */
	public function post(string $path, array $fields, array $headers = []): array
	{
		return $this->request($path, http_build_query($fields), $headers);
	}

	/**
	 * Logs in through Joomla's own login form, backend or frontend.
	 */
	public function login(string $username, string $password, bool $backend): void
	{
		$loginPage = $backend ? 'administrator/index.php' : 'index.php?option=com_users&view=login';
		$form      = $this->get($loginPage)['body'];
		$token     = self::formToken($form);

		$fields = [
			'username' => $username,
			'passwd'   => $password,
			'password' => $password,
			'option'   => $backend ? 'com_login' : 'com_users',
			'task'     => $backend ? 'login' : 'user.login',
			$token     => '1',
		];

		$this->post($backend ? 'administrator/index.php' : 'index.php?option=com_users&task=user.login', $fields);

		$check = $this->get($backend ? 'administrator/index.php' : 'index.php?option=com_users&view=profile');

		if (str_contains($check['body'], 'name="passwd"') || str_contains($check['body'], 'id="login-form"') || str_contains($check['body'], 'com-users-login'))
		{
			throw new \RuntimeException(sprintf('Could not log in as %s (%s)', $username, $backend ? 'backend' : 'frontend'));
		}
	}

	/**
	 * The anti-CSRF token on a page: the name of the hidden input whose value is 1, or Joomla's script options.
	 */
	public static function formToken(string $html): string
	{
		if (preg_match('#"csrf\.token"\s*:\s*"([a-f0-9]{32})"#', $html, $m))
		{
			return $m[1];
		}

		if (preg_match('#<input[^>]+type="hidden"[^>]+name="([a-f0-9]{32})"[^>]+value="1"#', $html, $m))
		{
			return $m[1];
		}

		throw new \RuntimeException('No anti-CSRF token found on the page');
	}

	private function request(string $path, ?string $postBody = null, array $requestHeaders = []): array
	{
		$url     = str_starts_with($path, 'http') ? $path : $this->baseUrl . ltrim($path, '/');
		$ch      = curl_init($url);
		$headers = [];

		curl_setopt_array(
			$ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_COOKIEJAR      => $this->cookieJar,
				CURLOPT_COOKIEFILE     => $this->cookieJar,
				CURLOPT_TIMEOUT        => 180,
				CURLOPT_USERAGENT      => 'AITiny-E2E',
				// The final response's headers, lower-cased names. A status line starts a new (redirected) response.
				CURLOPT_HEADERFUNCTION => function ($ch, string $line) use (&$headers): int {
					if (str_starts_with($line, 'HTTP/'))
					{
						$headers = [];
					}
					elseif (str_contains($line, ':'))
					{
						[$name, $value] = explode(':', $line, 2);
						$headers[strtolower(trim($name))] = trim($value);
					}

					return strlen($line);
				},
			]
		);

		if ($requestHeaders !== [])
		{
			curl_setopt($ch, CURLOPT_HTTPHEADER, $requestHeaders);
		}

		if ($postBody !== null)
		{
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
		}

		$body = curl_exec($ch);

		if ($body === false)
		{
			throw new \RuntimeException('HTTP request failed: ' . curl_error($ch));
		}

		return [
			'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
			'body'   => $body,
			'url'     => (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL),
			'headers' => $headers,
		];
	}
}
