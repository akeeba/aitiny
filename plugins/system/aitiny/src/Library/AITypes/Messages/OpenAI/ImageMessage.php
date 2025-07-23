<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\AbstractMessage;
use Joomla\CMS\Factory;
use Joomla\CMS\Image\Image;
use Joomla\Registry\Registry;

\defined('_JEXEC') || die;

/**
 * A message containing an image, as an OpenAI-compatible service base64-encoded data URI of a PNG file.
 *
 * @since  1.0.0
 */
class ImageMessage extends AbstractMessage
{
	/**
	 * Constructor method.
	 *
	 * @param   string  $imageURL  The URL of the image or the file path.
	 * @param   bool    $isFile    Determines if the provided imageURL is a file path. Defaults to false.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __construct(protected string $imageURL, bool $isFile = false)
	{
		$this->setType('image_url');

		if ($isFile)
		{
			$this->imageURL = $this->imagePathToDataUri($this->imageURL);
		}
	}

	/**
	 * Create an instance given a data URL.
	 *
	 * @param   string  $imageURL  The image data URL.
	 *
	 * @return  static
	 * @since   1.0.0
	 */
	public static function fromURL(string $imageURL): static
	{
		return new static($imageURL, false);
	}

	/**
	 * Create an instance given the absolute path to a file.
	 *
	 * @param   string  $file  The image file path.
	 *
	 * @return  static
	 * @since   1.0.0
	 */
	public static function fromFile(string $file): static
	{
		return new static($file, true);
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadKey(): string
	{
		return 'image_url';
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadData(): string|array
	{
		return ['url' => $this->imageURL];
	}

	/**
	 * Get the plugin parameters
	 *
	 * @return  Registry|null The plugin parameters
	 * @since   1.0.0
	 */
	private function getPluginParams(): ?Registry
	{
		try
		{
			return Factory::getApplication()->bootPlugin('aitiny', 'system')->getParams();
		}
		catch (\Exception $e)
		{
			return null;
		}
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
	protected function imagePathToDataUri(string $path): string
	{
		// The file must exist and be readable.
		if (!is_file($path) || !is_readable($path))
		{
			throw new \InvalidArgumentException('Cannot read image file');
		}

		// Get the maximum size from plugin parameters
		$params  = $this->getPluginParams();
		$maxSize = $params?->get('alt_maxsize', 768) ?? 768;

		// Resize the image if it is too large.
		$image  = new Image($path);
		$width  = $image->getWidth();
		$height = $image->getHeight();

		if ($width > $maxSize || $height > $maxSize)
		{
			$scaleFactor = min(
				min(1.0, $maxSize / $width),
				min(1.0, $maxSize / $height)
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