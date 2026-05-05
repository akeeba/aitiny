<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Helper;

use Joomla\CMS\Filter\InputFilter;
use Joomla\Filesystem\File as JoomlaFile;
use RuntimeException;

defined('_JEXEC') || die;

/**
 * Helper class for handling file uploads safely.
 *
 * @since  2.1.0
 */
abstract class FileUpload
{
	/**
	 * Parse a PHP INI size shorthand string into bytes.
	 *
	 * Handles K/k (kilobytes), M/m (megabytes), G/g (gigabytes) suffixes.
	 * A value of -1 (unlimited) returns PHP_INT_MAX.
	 *
	 * @param   string  $value  The INI size string to parse (e.g. '32M', '512K', '-1').
	 *
	 * @return  int  The size in bytes.
	 * @since   2.1.0
	 */
	private static function parseIniBytes(string $value): int
	{
		$value = trim($value);

		if ($value === '-1')
		{
			return PHP_INT_MAX;
		}

		$suffix = strtolower(substr($value, -1));
		$num    = (int) $value;

		return match ($suffix)
		{
			'k' => $num * 1024,
			'm' => $num * 1048576,
			'g' => $num * 1073741824,
			default => $num,
		};
	}

	/**
	 * Returns the effective maximum upload size in bytes, constrained by the given ceiling and PHP INI settings.
	 *
	 * @param   int  $ceiling  The application-level maximum upload size in bytes.
	 *
	 * @return  int  The binding upload size limit in bytes.
	 * @since   2.1.0
	 */
	public static function resolveMaxUploadBytes(int $ceiling): int
	{
		return min(
			$ceiling,
			self::parseIniBytes((string) ini_get('upload_max_filesize')),
			self::parseIniBytes((string) ini_get('post_max_size')),
		);
	}

	/**
	 * Validates and moves uploaded files to a temporary directory.
	 *
	 * Receives a Joomla-normalised file array from Input\Files::get() and processes each entry.
	 * Performs upload error checking, size enforcement, MIME type validation, and safe file movement.
	 * On partial failure, any already-saved temp files are cleaned up before re-throwing.
	 *
	 * @param   array   $files             Joomla-normalised file array (array of associative arrays with name,
	 *                                     tmp_name, error, size, type keys).
	 * @param   string  $tmpDir            Absolute path to the temporary directory for saved files.
	 * @param   int     $maxBytes          Maximum allowed upload size in bytes (per-file and aggregate).
	 * @param   array   $allowedMimeTypes  List of permitted MIME type strings (e.g. ['application/pdf']).
	 *
	 * @return  array  Absolute paths of the saved temporary files.
	 * @throws  RuntimeException  If any file fails validation, size, MIME, or upload checks.
	 * @since   2.1.0
	 */
	public static function handleUploadedFiles(array $files, string $tmpDir, int $maxBytes, array $allowedMimeTypes): array
	{
		$saved     = [];
		$totalSize = 0;

		try
		{
			foreach ($files as $file)
			{
				// 1. Check upload error status.
				if ($file['error'] !== UPLOAD_ERR_OK)
				{
					throw new RuntimeException(
						sprintf('File upload error code %d for file "%s".', $file['error'], $file['name'])
					);
				}

				// 2. Check per-file and aggregate size limits.
				$totalSize += $file['size'];

				if ($file['size'] > $maxBytes)
				{
					throw new RuntimeException(
						sprintf('File "%s" exceeds the maximum allowed upload size.', $file['name'])
					);
				}

				if ($totalSize > $maxBytes)
				{
					throw new RuntimeException('Total uploaded file size exceeds the maximum allowed limit.');
				}

				// 3. Run Joomla's safe file check.
				if (!InputFilter::isSafeFile($file))
				{
					throw new RuntimeException(
						sprintf('File "%s" failed the safe file check.', $file['name'])
					);
				}

				// 4. Detect actual MIME type from file contents.
				$finfo = finfo_open(FILEINFO_MIME_TYPE);
				$mime  = finfo_file($finfo, $file['tmp_name']);
				finfo_close($finfo);

				if (!in_array($mime, $allowedMimeTypes, true))
				{
					throw new RuntimeException(
						sprintf('File "%s" has disallowed MIME type "%s".', $file['name'], $mime)
					);
				}

				// 5. Create a temporary destination path.
				$dest = tempnam($tmpDir, 'atn_');

				if ($dest === false)
				{
					throw new RuntimeException(
						sprintf('Could not create a temporary file in "%s".', $tmpDir)
					);
				}

				// 6. Move the uploaded file to the destination.
				if (!JoomlaFile::upload($file['tmp_name'], $dest))
				{
					throw new RuntimeException(
						sprintf('Could not move uploaded file "%s" to temporary storage.', $file['name'])
					);
				}

				$saved[] = $dest;
			}
		}
		catch (RuntimeException $e)
		{
			self::cleanupTempFiles($saved);

			throw $e;
		}

		return $saved;
	}

	/**
	 * Converts an array of temp file paths to base64-encoded data URIs.
	 *
	 * @param   array  $tempFilePaths  Absolute paths to temporary files.
	 *
	 * @return  array  Data URI strings (e.g. 'data:application/pdf;base64,JVBERi0…').
	 * @since   2.1.0
	 */
	public static function embedFilesAsDataUris(array $tempFilePaths): array
	{
		$dataUris = [];

		foreach ($tempFilePaths as $path)
		{
			$finfo    = finfo_open(FILEINFO_MIME_TYPE);
			$mime     = finfo_file($finfo, $path);
			finfo_close($finfo);

			$contents   = file_get_contents($path);
			$dataUris[] = sprintf('data:%s;base64,%s', $mime, base64_encode($contents));
		}

		return $dataUris;
	}

	/**
	 * Deletes a list of temporary files, silently ignoring any errors.
	 *
	 * @param   array  $tempFilePaths  Absolute paths to temporary files to delete.
	 *
	 * @return  void
	 * @since   2.1.0
	 */
	public static function cleanupTempFiles(array $tempFilePaths): void
	{
		foreach ($tempFilePaths as $path)
		{
			try
			{
				JoomlaFile::delete($path);
			}
			catch (\Throwable)
			{
				// Intentionally ignore all errors during cleanup.
			}
		}
	}
}
