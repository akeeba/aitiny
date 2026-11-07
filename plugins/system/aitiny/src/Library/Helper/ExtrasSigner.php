<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

\defined('_JEXEC') || die;

/**
 * Issues and verifies the opaque tokens which stand for extension-supplied attachments in the browser.
 *
 * Third-party extensions name attachments (local files, URLs) in the `plg_system_aitiny_extras` script options. The
 * browser sends them back with the AI request, so the server must be able to tell that a reference was put on the page
 * by the server, not made up by the user; otherwise any user allowed to run an AI action could have AITiny read
 * arbitrary server files, e.g. configuration.php, and send them to the AI service.
 *
 * Each token is the reference, its type, the user it was issued to and an expiry time, encrypted and authenticated
 * with libsodium's secretbox (XSalsa20-Poly1305) under a key derived from the site's secret. Encryption, not just a
 * signature, keeps the server's file paths out of the page.
 *
 * @since 3.0.0
 */
final class ExtrasSigner
{
	/**
	 * Token type: an absolute path to a local file.
	 *
	 * @since 3.0.0
	 */
	public const TYPE_FILE = 'file';

	/**
	 * Token type: an http(s) URL, passed as-is to the AI service.
	 *
	 * @since 3.0.0
	 */
	public const TYPE_URL = 'url';

	/**
	 * How long a token is valid for, in seconds.
	 *
	 * @since 3.0.0
	 */
	public const TTL = 86400;

	/**
	 * Token format version prefix.
	 *
	 * @since 3.0.0
	 */
	private const PREFIX = 'v1.';

	/**
	 * Key derivation label, keeping this key distinct from any other use of the site secret.
	 *
	 * @since 3.0.0
	 */
	private const KEY_LABEL = 'AITiny extension-supplied attachment reference, v1';

	/**
	 * The encryption key.
	 *
	 * @var   string
	 * @since 3.0.0
	 */
	private string $key;

	/**
	 * Returns the current UNIX timestamp.
	 *
	 * @var   \Closure
	 * @since 3.0.0
	 */
	private \Closure $clock;

	/**
	 * Constructor.
	 *
	 * @param   string         $secret  The site's secret (Joomla's `secret` Global Configuration option).
	 * @param   int            $userId  The user the tokens are issued to, or verified for. 0 for guests.
	 * @param   callable|null  $clock   Returns the current UNIX timestamp. Defaults to time().
	 *
	 * @throws  \RuntimeException  When the site secret is empty.
	 * @since   3.0.0
	 */
	public function __construct(string $secret, private int $userId, ?callable $clock = null)
	{
		if ($secret === '')
		{
			throw new \RuntimeException('The site secret is empty; cannot sign attachment references.');
		}

		$this->key   = hash_hmac('sha256', self::KEY_LABEL, $secret, true);
		$this->clock = \Closure::fromCallable($clock ?? 'time');
	}

	/**
	 * Issue a token for a reference.
	 *
	 * @param   string  $type  One of the TYPE_* constants.
	 * @param   string  $ref   The absolute file path, or the URL.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public function sign(string $type, string $ref): string
	{
		$payload = json_encode(
			[
				't' => $type,
				'r' => $ref,
				'u' => $this->userId,
				'e' => ($this->clock)() + self::TTL,
			],
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
		);

		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

		return self::PREFIX . self::base64UrlEncode($nonce . sodium_crypto_secretbox($payload, $nonce, $this->key));
	}

	/**
	 * Verify a token, and return the reference it stands for.
	 *
	 * @param   string  $token  The token sent by the browser.
	 *
	 * @return  array{type: string, ref: string}|null  NULL if the token is invalid, expired or issued to another user.
	 * @since   3.0.0
	 */
	public function verify(string $token): ?array
	{
		if (!str_starts_with($token, self::PREFIX))
		{
			return null;
		}

		$raw = self::base64UrlDecode(substr($token, \strlen(self::PREFIX)));

		if ($raw === null || \strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES)
		{
			return null;
		}

		try
		{
			$payload = sodium_crypto_secretbox_open(
				substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
				substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
				$this->key
			);
		}
		catch (\Throwable)
		{
			return null;
		}

		if ($payload === false)
		{
			return null;
		}

		try
		{
			$data = json_decode($payload, true, 4, JSON_THROW_ON_ERROR);
		}
		catch (\JsonException)
		{
			return null;
		}

		if (
			!\is_array($data)
			|| !\in_array($data['t'] ?? null, [self::TYPE_FILE, self::TYPE_URL], true)
			|| !\is_string($data['r'] ?? null) || $data['r'] === ''
			|| ($data['u'] ?? null) !== $this->userId
			|| !\is_int($data['e'] ?? null) || $data['e'] < ($this->clock)()
		)
		{
			return null;
		}

		return ['type' => $data['t'], 'ref' => $data['r']];
	}

	/**
	 * URL-safe base64 encoding, without padding.
	 *
	 * @param   string  $data  Binary data.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private static function base64UrlEncode(string $data): string
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	/**
	 * URL-safe base64 decoding.
	 *
	 * @param   string  $data  Encoded data.
	 *
	 * @return  string|null  NULL if the data is not valid URL-safe base64.
	 * @since   3.0.0
	 */
	private static function base64UrlDecode(string $data): ?string
	{
		if ($data === '' || !preg_match('#^[A-Za-z0-9_-]+$#', $data))
		{
			return null;
		}

		$decoded = base64_decode(strtr($data, '-_', '+/'), true);

		return $decoded === false ? null : $decoded;
	}
}
