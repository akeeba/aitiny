<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages;

\defined('_JEXEC') || die;

class ImageMessage extends AbstractMessage
{
	public function __construct(private string $imageURL, bool $isFile = false)
	{
		$this->setType('input_image');

		if ($isFile)
		{
			$this->imageURL = $this->imagePathToDataUri($this->imageURL);
		}
	}

	public static function fromURL(string $imageURL): static
	{
		return new static($imageURL, false);
	}

	public static function fromFile(string $file): static
	{
		return new static($file, true);
	}

	protected function getPayloadKey(): string
	{
		return 'image_url';
	}

	protected function getPayloadData(): string|array
	{
		return $this->imageURL;
	}

	/**
	 * Convert an image file to a data-URI.
	 *
	 * @param   string  $path  Absolute path to the image file.
	 *
	 * @return  string  The data: URI (e.g. data:image/png;base64,iVBORw0KGgo…)
	 *
	 * @throws  \InvalidArgumentException When the path is not a readable file
	 * @throws  \RuntimeException         When the file cannot be read
	 * @since   1.0.0
	 */
	private function imagePathToDataUri(string $path): string
	{
		// The file must exist, and be readable.
		if (!is_file($path) || !is_readable($path))
		{
			throw new \InvalidArgumentException('Cannot read image file');
		}

		// MIME type detection.
		$mime = $this->getMIMEType($path);

		// Read and encode contents
		$contents = file_get_contents($path);

		if ($contents === false)
		{
			throw new \RuntimeException('Cannot read image file');
		}

		return 'data:' . $mime . ';base64,' . base64_encode($contents);
	}

	/**
	 * Detect the MIME type of an image file.
	 *
	 * @param   string  $path
	 *
	 * @return  false|string
	 * @since   1.0.0
	 */
	private function getMIMEType(string $path): string|false
	{
		// The file must exist, and be readable.
		if (!is_file($path) || !is_readable($path))
		{
			throw new \InvalidArgumentException('Cannot read image file');
		}

		// MIME type detection.
		$mime = 'application/octet-stream';

		if (function_exists('finfo_open') && function_exists('finfo_file') && function_exists('finfo_close')
		    && defined(
			    'FILEINFO_MIME_TYPE'
		    ))
		{
			$fi   = finfo_open(FILEINFO_MIME_TYPE);
			$mime = finfo_file($fi, $path) ?: $mime;

			finfo_close($fi);

			return $mime;
		}

		// Fallback: guess from extension
		$map = [
			'png'  => 'image/png',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'gif'  => 'image/gif',
			'webp' => 'image/webp',
			'svg'  => 'image/svg+xml',
		];
		$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

		return $map[$ext] ?? $mime;
	}
}