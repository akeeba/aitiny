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
		// data:image/png;base64,iVBORw0KGgo… => image/png;base64,iVBORw0KGgo…
		$imageData = substr($this->imageURL, 5);
		[$mime, $imageData] = explode(';', $imageData, 2);
		[$encoding, $imageData] = explode(',', $imageData, 2);

		return [
			'type'       => $encoding,
			'media_type' => $mime,
			'data'       => $imageData,
		];
	}
}