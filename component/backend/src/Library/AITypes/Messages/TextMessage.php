<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AITypes\Messages;

\defined('_JEXEC') || die;

class TextMessage extends AbstractMessage
{
	public function __construct(private string $message)
	{
		$this->setType('input_text');
	}

	public static function fromString(string $message): static
	{
		return new static($message);
	}

	public function asPayloadArray(): array
	{
		return [
			'role'    => $this->role->value,
			'content' => $this->getPayloadData(),
		];
	}

	protected function getPayloadKey(): string
	{
		return 'text';
	}

	protected function getPayloadData(): string
	{
		return $this->message;
	}

}