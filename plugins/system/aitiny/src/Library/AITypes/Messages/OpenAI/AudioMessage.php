<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\AbstractMessage;
use InvalidArgumentException;
use RuntimeException;

/**
 * An audio message, returned as base64-encoded data for OpenAI-compatible services.
 *
 * @since  1.0.0
 */
class AudioMessage extends AbstractMessage
{
	/**
	 * Constructor for initializing the audio input object.
	 *
	 * @param   string       $audioData  The binary data or file path of the audio.
	 * @param   string|null  $format     The format of the audio. Defaults to 'wav'.
	 * @param   bool         $isFile     Specifies whether the $audioData is a file path. Defaults to false.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __construct(private string $audioData, private ?string $format = 'wav', bool $isFile = false)
	{
		$this->setType('input_audio');

		if ($isFile)
		{
			$this->format    ??= $this->getMIMEType($this->audioData);
			$this->audioData = $this->audioPathToBase64($this->audioData);
		}

		$this->format ??= 'wav';
	}

	/**
	 * Creates an instance given an audio file.
	 *
	 * @param   string  $file  The audio file to use for creating the instance.
	 *
	 * @return  static
	 * @since   1.0.0
	 */
	public static function fromFile(string $file): static
	{
		return new static($file, null, true);
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadKey(): string
	{
		return 'input_audio';
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadData(): string|array
	{
		return [
			'data'   => $this->audioData,
			'format' => $this->format,
		];
	}

	/**
	 * Convert an image file to a data-URI.
	 *
	 * @param   string  $path  Absolute path to the image file.
	 *
	 * @return  string  The data: URI (e.g. data:image/png;base64,iVBORw0KGgo…)
	 *
	 * @throws  InvalidArgumentException When the path is not a readable file
	 * @throws  RuntimeException         When the file cannot be read
	 * @since   1.0.0
	 */
	private function audioPathToBase64(string $path): string
	{
		// The file must exist, and be readable.
		if (!is_file($path) || !is_readable($path))
		{
			throw new InvalidArgumentException('Cannot read image file');
		}

		// Read and encode contents
		$contents = file_get_contents($path);

		if ($contents === false)
		{
			throw new RuntimeException('Cannot read image file');
		}

		return base64_encode($contents);
	}

	/**
	 * Detect the MIME type of the image file.
	 *
	 * @param   string  $path
	 *
	 * @return  false|string
	 * @since   1.0.0
	 */
	private function getMIMEType(string $path): string|false
	{
		// The file must exist and be readable.
		if (!is_file($path) || !is_readable($path))
		{
			throw new InvalidArgumentException('Cannot read image file');
		}

		// MIME type detection.
		$mime = 'application/octet-stream';

		if (function_exists('finfo_open') && function_exists('finfo_file') && defined('FILEINFO_MIME_TYPE'))
		{
			// Note: finfo_close() is deprecated since PHP 8.5. The finfo object is freed when it goes out of scope.
			$fi   = finfo_open(FILEINFO_MIME_TYPE);
			$mime = finfo_file($fi, $path) ?: $mime;

			return $mime;
		}

		// Fallback: guess from extension
		$map = [
			'mp3'  => 'audio/mpeg',
			'wav'  => 'audio/wav',
			'ogg'  => 'audio/ogg',
			'oga'  => 'audio/ogg',
			'm4a'  => 'audio/mp4',
			'flac' => 'audio/flac',
			'aac'  => 'audio/aac',
		];
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		return $map[$ext] ?? $mime;
	}
}