<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Perplexity;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\ImageMessage as OpenAIImageMessage;

\defined('_JEXEC') || die;

/**
 * An image message to send to Perplexity's Agent API, as an input_image content part with a data URI.
 *
 * @since 2.2.0
 * @link  https://docs.perplexity.ai/docs/agent-api/migrate-from-sonar/how-to
 */
class ImageMessage extends OpenAIImageMessage
{
	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function __construct(string $imageURL, bool $isFile = false)
	{
		parent::__construct($imageURL, $isFile);

		$this->setType('input_image');
	}

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	protected function getPayloadData(): string|array
	{
		return $this->imageURL;
	}
}
