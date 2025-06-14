<?php
/*
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Library\AITypes\Messages;

\defined('_JEXEC') || die;

interface MessageInterface
{
	public function asPayloadArray(): array;
}