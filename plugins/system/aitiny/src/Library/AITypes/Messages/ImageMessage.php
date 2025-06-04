<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages;

use Joomla\CMS\Image\Image;
use Joomla\Filesystem\Buffer;

\defined('_JEXEC') || die;

class ImageMessage extends AbstractMessage
{
	private const MAX_WIDTH = 1024;

	private const MAX_HEIGHT = 1024;

	public function __construct(private string $imageURL, bool $isFile = false)
	{
//		$this->setType('input_image');
		$this->setType('image_url');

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
		return ['url' => $this->imageURL];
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

		// Resize the image if it is too large.
		$image  = new Image($path);
		$width  = $image->getWidth();
		$height = $image->getHeight();

		if ($width > self::MAX_WIDTH || $height > self::MAX_HEIGHT)
		{
			$scaleFactor = min(
				min(1.0, self::MAX_WIDTH / $width),
				min(1.0, self::MAX_HEIGHT / $height)
			);

			$image->resize(
				(int) floor($width * $scaleFactor),
				(int) floor($height * $scaleFactor)
			);
		}

		// Save the rescaled image to a temporary file (if it's small enough it will remain in memory).
		$memHandle = fopen('php://temp', 'r+');
		$image->toFile($memHandle, IMAGETYPE_PNG, ['quality' => 9]);
		unset($image);

		// Read and encode contents
		rewind($memHandle);
		$contents = stream_get_contents($memHandle);
		fclose($memHandle);

		if (empty($contents))
		{
			throw new \RuntimeException('Cannot read image file');
		}

		return 'data:image/png;base64,' . base64_encode($contents);
	}
}