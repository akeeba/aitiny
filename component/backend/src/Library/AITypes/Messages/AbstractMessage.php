<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AITypes\Messages;

\defined('_JEXEC') || die;

abstract class AbstractMessage implements MessageInterface, \JsonSerializable
{
	protected string $type = '';

	protected RoleEnum $role = RoleEnum::USER;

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

	public function role(RoleEnum $role): static
	{
		$this->role = $role;

		return $this;
	}

	public function jsonSerialize(): mixed
	{
		return $this->asPayloadArray();
	}

	protected function setType(string $type): void
	{
		$this->type = $type;
	}

	abstract protected function getPayloadKey(): string;

	abstract protected function getPayloadData(): string|array;
}