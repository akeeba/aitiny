<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages;

\defined('_JEXEC') || die;

/**
 * Interface to a system or user message to send to the AI service.
 *
 * @since 1.0.0
 */
interface MessageInterface
{
	/**
	 * Returns this message as an associative array which can be used in a payload (will be converted to JSON).
	 *
	 * @return  array
	 * @since   1.0.0
	 */
	public function asPayloadArray(): array;
}