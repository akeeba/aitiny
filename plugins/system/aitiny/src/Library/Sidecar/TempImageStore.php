<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Sidecar;

\defined('_JEXEC') || die;

/**
 * Temporary storage for the images generated in the AI overlay's Image tab.
 *
 * Generated images are kept in `{baseDir}/aitiny_sidecar/{userId}/{token}.{ext}` until the user saves them to the
 * Media Manager, discards them, or they expire. The token is 32 random hexadecimal characters; it is the only thing
 * the browser ever sees, so it cannot be used to reach any other file.
 *
 * Images expire after 24 hours: gc() deletes the user's expired images on each generate, and purgeExpired() those of
 * every user, at most once an hour, from the backend housekeeping. deleteUserFolder() deletes all of a user's images,
 * for privacy removal and user deletion.
 *
 * @since 3.0.0
 */
final class TempImageStore
{
	/**
	 * The file extensions of the images we store, and their MIME types.
	 *
	 * @since 3.0.0
	 */
	public const EXTENSIONS = [
		'png'  => 'image/png',
		'jpg'  => 'image/jpeg',
		'webp' => 'image/webp',
	];

	/**
	 * The name of the folder, under the base directory, which holds every user's temporary images.
	 *
	 * @since 3.0.0
	 */
	public const FOLDER = 'aitiny_sidecar';

	/**
	 * What a token looks like.
	 *
	 * @since 3.0.0
	 */
	private const TOKEN_PATTERN = '/\A[a-f0-9]{32}\z/';

	/**
	 * The file, in FOLDER, whose modification time records the last site-wide clean-up.
	 *
	 * @since 3.0.0
	 */
	private const GC_MARKER = '.gc';

	/**
	 * Returns the current time as a UTC \DateTimeImmutable.
	 *
	 * @var   \Closure
	 * @since 3.0.0
	 */
	private \Closure $clock;

	/**
	 * Constructor.
	 *
	 * @param   string         $baseDir  The base directory, normally the site's temporary directory (`tmp_path`).
	 * @param   int            $userId   The user whose images this store holds.
	 * @param   \Closure|null  $clock    Returns the current time as a \DateTimeImmutable; default: now, in UTC.
	 *
	 * @throws  \InvalidArgumentException  When the base directory is empty or the user ID is not positive.
	 * @since   3.0.0
	 */
	public function __construct(private string $baseDir, private int $userId, ?\Closure $clock = null)
	{
		if (trim($baseDir) === '')
		{
			throw new \InvalidArgumentException('The temporary image store needs a base directory.');
		}

		if ($userId <= 0)
		{
			throw new \InvalidArgumentException('The temporary image store needs a logged-in user.');
		}

		$this->baseDir = rtrim($baseDir, '/\\');
		$this->clock   = $clock ?? fn() => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}

	/**
	 * Is this a well-formed token?
	 *
	 * @param   string  $token  The token to check.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public static function isValidToken(string $token): bool
	{
		return preg_match(self::TOKEN_PATTERN, $token) === 1;
	}

	/**
	 * Returns the MIME type of a stored image, from its file extension.
	 *
	 * @param   string  $path  The image's path, as returned by path().
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public static function mimeType(string $path): string
	{
		return self::EXTENSIONS[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
	}

	/**
	 * Stores an image and returns its token.
	 *
	 * @param   string  $blob  The image data.
	 * @param   string  $ext   The file extension: png, jpg or webp.
	 *
	 * @return  string  The token: 32 lowercase hexadecimal characters.
	 * @throws  \InvalidArgumentException  When the extension is not supported.
	 * @throws  \RuntimeException  When the image cannot be written.
	 * @since   3.0.0
	 */
	public function put(string $blob, string $ext): string
	{
		$ext = strtolower($ext);

		if (!isset(self::EXTENSIONS[$ext]))
		{
			throw new \InvalidArgumentException('Unsupported temporary image type.');
		}

		$this->ensureDirectory();

		$token = bin2hex(random_bytes(16));
		$file  = $this->userDirectory() . '/' . $token . '.' . $ext;
		$wrote = @file_put_contents($file, $blob, LOCK_EX);

		// purgeExpired() may have removed the then empty folder in the meantime.
		if ($wrote === false && !is_dir($this->userDirectory()))
		{
			$this->ensureDirectory();

			$wrote = @file_put_contents($file, $blob, LOCK_EX);
		}

		if ($wrote !== strlen($blob))
		{
			@unlink($file);

			throw new \RuntimeException('Cannot write the generated image to the temporary directory.');
		}

		return $token;
	}

	/**
	 * Returns the path of a stored image.
	 *
	 * @param   string  $token  The image's token.
	 *
	 * @return  string|null  NULL when the token is malformed or there is no such image.
	 * @since   3.0.0
	 */
	public function path(string $token): ?string
	{
		if (!self::isValidToken($token))
		{
			return null;
		}

		foreach (array_keys(self::EXTENSIONS) as $ext)
		{
			$file = $this->userDirectory() . '/' . $token . '.' . $ext;

			if (is_file($file))
			{
				return $file;
			}
		}

		return null;
	}

	/**
	 * Deletes a stored image.
	 *
	 * @param   string  $token  The image's token.
	 *
	 * @return  bool  True when an image was deleted.
	 * @since   3.0.0
	 */
	public function delete(string $token): bool
	{
		$file = $this->path($token);

		return $file !== null && @unlink($file);
	}

	/**
	 * Deletes the user's stored images which are older than the given age.
	 *
	 * @param   int  $maxAgeSeconds  The maximum age of an image, in seconds.
	 *
	 * @return  int  The number of images deleted.
	 * @since   3.0.0
	 */
	public function gc(int $maxAgeSeconds = 86400): int
	{
		$directory = $this->userDirectory();

		if (!is_dir($directory))
		{
			return 0;
		}

		$cutOff  = ($this->clock)()->getTimestamp() - max(0, $maxAgeSeconds);
		$deleted = 0;
		$pattern = '/\A[a-f0-9]{32}\.(' . implode('|', array_keys(self::EXTENSIONS)) . ')\z/';

		foreach (new \DirectoryIterator($directory) as $file)
		{
			if (!$file->isFile() || !preg_match($pattern, $file->getFilename()))
			{
				continue;
			}

			if ($file->getMTime() < $cutOff && @unlink($file->getPathname()))
			{
				$deleted++;
			}
		}

		return $deleted;
	}

	/**
	 * Deletes every user's expired images, and the folders of users left without any; at most once per interval.
	 *
	 * The time of the last run is the modification time of a marker file in FOLDER, so that calling this on every
	 * backend page costs one stat() call until the interval has passed.
	 *
	 * @param   string         $baseDir        The base directory, normally the site's temporary directory.
	 * @param   int            $maxAgeSeconds  The maximum age of an image, in seconds.
	 * @param   int            $interval       The minimum time between runs, in seconds.
	 * @param   \Closure|null  $clock          Returns the current time as a \DateTimeImmutable; default: now.
	 *
	 * @return  int|null  The number of images deleted; NULL when it did not run (too soon, or nothing stored).
	 * @since   3.0.0
	 */
	public static function purgeExpired(
		string $baseDir, int $maxAgeSeconds = 86400, int $interval = 3600, ?\Closure $clock = null
	): ?int
	{
		$clock ??= fn() => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$root    = rtrim($baseDir, '/\\') . '/' . self::FOLDER;

		if (trim($baseDir) === '' || !is_dir($root))
		{
			return null;
		}

		$now    = $clock()->getTimestamp();
		$marker = $root . '/' . self::GC_MARKER;

		clearstatcache(true, $marker);

		if (is_file($marker) && @filemtime($marker) > $now - max(0, $interval))
		{
			return null;
		}

		// Marked before the work, so that concurrent page loads do not all run it.
		@touch($marker, $now);

		$deleted = 0;

		foreach (new \DirectoryIterator($root) as $entry)
		{
			$name = $entry->getFilename();

			if ($entry->isDot() || !$entry->isDir() || !ctype_digit($name) || (int) $name <= 0)
			{
				continue;
			}

			$userDirectory = $entry->getPathname();
			$deleted       += (new self($baseDir, (int) $name, $clock))->gc($maxAgeSeconds);

			self::removeIfEmpty($userDirectory);
		}

		return $deleted;
	}

	/**
	 * Deletes all the stored images of a user, and their folder.
	 *
	 * @param   string  $baseDir  The base directory, normally the site's temporary directory.
	 * @param   int     $userId   The user.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public static function deleteUserFolder(string $baseDir, int $userId): void
	{
		if (trim($baseDir) === '' || $userId <= 0)
		{
			return;
		}

		$directory = rtrim($baseDir, '/\\') . '/' . self::FOLDER . '/' . $userId;

		if (!is_dir($directory) || is_link($directory))
		{
			return;
		}

		foreach (new \DirectoryIterator($directory) as $entry)
		{
			if ($entry->isFile() || $entry->isLink())
			{
				@unlink($entry->getPathname());
			}
		}

		@rmdir($directory);
	}

	/**
	 * Removes a user's folder when it holds nothing but its index.html file.
	 *
	 * @param   string  $directory  The folder.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private static function removeIfEmpty(string $directory): void
	{
		$entries = array_diff(scandir($directory) ?: ['?'], ['.', '..', 'index.html']);

		if ($entries !== [])
		{
			return;
		}

		@unlink($directory . '/index.html');
		@rmdir($directory);
	}

	/**
	 * Returns the directory which holds this user's images.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function userDirectory(): string
	{
		return $this->baseDir . '/' . self::FOLDER . '/' . $this->userId;
	}

	/**
	 * Creates the user's directory, with an empty index.html file in it and in its parent, if needed.
	 *
	 * @return  void
	 * @throws  \RuntimeException  When the directory cannot be created.
	 * @since   3.0.0
	 */
	private function ensureDirectory(): void
	{
		$directory = $this->userDirectory();

		if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))
		{
			throw new \RuntimeException('Cannot create the temporary image directory.');
		}

		foreach ([\dirname($directory), $directory] as $folder)
		{
			if (!is_file($folder . '/index.html'))
			{
				@file_put_contents($folder . '/index.html', '');
			}
		}
	}
}
