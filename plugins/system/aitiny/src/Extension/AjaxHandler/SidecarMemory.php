<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;

/**
 * Handles the `sidecarMemory` AJAX task, used by the memory file controls of the user's own profile.
 *
 * Op `seed`: returns a fresh seed of the current user's memory file, without saving it. Allowed when the user may use
 * the memory file, or already has one (so they can reset it after losing access).
 *
 * @since 2.2.0
 */
class SidecarMemory extends AbstractHandler implements AjaxHandlerInterface
{
	use SidecarHandlerTrait;

	/**
	 * The ops of this task.
	 *
	 * @since 2.2.0
	 */
	private const OPS = ['seed'];

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function handle(): mixed
	{
		$this->guard(
			function (SidecarAccess $access): bool {
				if ($access->useMemory())
				{
					return true;
				}

				$memory = $this->getSidecarPlugin()->getMemoryRepository()->current($access->getUser()->id);

				return $memory !== null;
			}
		);

		$op = $this->getOp(self::OPS);

		Logger::info('Handling AJAX method: sidecarMemory, op ' . $op);

		return ['content' => $this->makeMemorySeed()];
	}
}
