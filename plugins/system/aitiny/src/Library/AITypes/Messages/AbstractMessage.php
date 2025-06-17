<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages;

\defined('_JEXEC') || die;

/**
 * Abstract class describing a message or prompt to be sent to the AI service.
 *
 * @since 1.0.0
 */
abstract class AbstractMessage implements MessageInterface, \JsonSerializable
{
	/**
	 * The type of the message
	 * @var   string
	 * @since 1.0.0
	 */
	protected string $type = '';

	/**
	 * The user role for this message.
	 *
	 * @var   RoleEnum
	 * @since 1.0.0
	 */
	protected RoleEnum $role = RoleEnum::USER;

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	public function asPayloadArray(): array
	{
		return [
			'role'    => $this->role->value,
			'content' => [
				[
					'type'                 => $this->type,
					$this->getPayloadKey() => $this->getPayloadData(),
				],

			],
		];
	}

	/**
	 * Set the role of this message.
	 *
	 * @param   RoleEnum  $role  The role to set.
	 *
	 * @return  $this  Self, for chaining.
	 * @since   1.0.0
	 */
	public function role(RoleEnum $role): static
	{
		$this->role = $role;

		return $this;
	}

	/**
	 * Implements the JsonSerializable interface, returning an associative array of data.
	 *
	 * @return  mixed
	 * @since   1.0.0
	 */
	public function jsonSerialize(): mixed
	{
		return $this->asPayloadArray();
	}

	/**
	 * Set the message type.
	 *
	 * @param   string  $type  The message to use.
	 *
	 * @return  void
	 * @since   1.0.0
	 * @internal
	 */
	protected function setType(string $type): void
	{
		$this->type = $type;
	}

	/**
	 * Returns the payload key. Used in the `content` object when converting to a payload array.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	abstract protected function getPayloadKey(): string;

	/**
	 * Returns the payload data. Used in the `content` object when converting to a payload array.
	 *
	 * @return  string|array
	 * @since   1.0.0
	 */
	abstract protected function getPayloadData(): string|array;
}