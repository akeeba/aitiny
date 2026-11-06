<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\ImageMessage as OpenAIImageMessage;

/**
 * An image message to send to the Anthropic AI API.
 *
 * We always convert the image to a PNG, resize it, and base64-encode it for consistency.
 *
 * @since 1.0.0
 * @link  https://docs.anthropic.com/en/api/messages-examples
 */
class ImageMessage extends OpenAIImageMessage
{
	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	public function __construct(string $imageURL, bool $isFile = false)
	{
		parent::__construct($imageURL, $isFile);

		$this->setType('image');
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function getPayloadKey(): string
	{
		return 'source';
	}

	/**
	 * @inheritDoc
	 * @since 1.0.0
	 */
	protected function getPayloadData(): string|array
	{
		// An image given by URL, which Anthropic fetches itself.
		if (preg_match('#^https?://#i', $this->imageURL))
		{
			return [
				'type' => 'url',
				'url'  => $this->imageURL,
			];
		}

		// data:image/png;base64,iVBORw0KGgo… Only the payload is copied, once: it can be tens of MiB.
		$commaPos = strpos($this->imageURL, ',');

		if ($commaPos === false || !str_starts_with($this->imageURL, 'data:'))
		{
			throw new \InvalidArgumentException('Invalid image data URI.');
		}

		[$mime, $encoding] = explode(';', substr($this->imageURL, 5, $commaPos - 5), 2) + [1 => 'base64'];

		return [
			'type'       => $encoding,
			'media_type' => $mime,
			'data'       => substr($this->imageURL, $commaPos + 1),
		];
	}
}