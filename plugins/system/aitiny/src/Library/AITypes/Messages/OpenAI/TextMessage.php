<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\OpenAI;

use Akeeba\Plugin\System\AITiny\Library\AITypes\Messages\AbstractMessage;

\defined('_JEXEC') || die;

/**
 * A text message to send to the OpenAI-compatible service.
 *
 * This is the most common message type of them all. All prompts and text user data are of this type.
 *
 * @since 1.0.0
 */
class TextMessage extends AbstractMessage
{
	/**
	 * Constructor.
	 *
	 * @param   string  $message  The message to initialise the object with.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __construct(protected readonly string $message)
	{
		$this->setType('input_text');
	}

	/**
	 * Creates an instance of the class from the given string.
	 *
	 * @param   string  $message  The string to create the instance with.
	 *
	 * @return  static  Returns a new instance of the class.
	 * @since   1.0.0
	 */
	public static function fromString(string $message): static
	{
		return new static($message);
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	public function asPayloadArray(): array
	{
		return [
			'role'    => $this->role->value,
			'content' => $this->getPayloadData(),
		];
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadKey(): string
	{
		return 'text';
	}

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getPayloadData(): string
	{
		return $this->message;
	}
}