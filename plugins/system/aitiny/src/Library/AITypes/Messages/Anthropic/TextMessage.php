<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\Anthropic;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI\TextMessage as OpenAITextMessage;

/**
 * A text message to send to the Anthropic AI service.
 *
 * This is the most common message type of them all. All prompts and text user data are of this type.
 *
 * @since 1.0.0
 * @link  https://docs.anthropic.com/en/api/messages-examples
 */
class TextMessage extends OpenAITextMessage
{
	/**
	 * Constructor.
	 *
	 * @param   string  $message  The message to initialise the object with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __construct(string $message)
	{
		parent::__construct($message);

		$this->setType('text');
	}
}