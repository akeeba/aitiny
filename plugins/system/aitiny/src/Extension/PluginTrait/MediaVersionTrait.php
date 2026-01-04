<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

trait MediaVersionTrait
{
	/**
	 * The media version string for static files.
	 *
	 * @var   string|null
	 * @since 1.0.0
	 */
	private ?string $mediaVersionNumber = null;

	/**
	 * Get the static media files version string.
	 *
	 * @return  string
	 * @since   1.0.0
	 */
	private function getMediaVersionNumber(): string
	{
		if ($this->mediaVersionNumber !== null)
		{
			return $this->mediaVersionNumber;
		}

		$mediaPath = JPATH_SITE . '/media/plg_system_aitiny';
		$filePath  = $mediaPath . '/js/main.bundle.js';
		$fileMTime = @filemtime($filePath) ?: 0;
		$fileSize  = @filesize($filePath) ?: 0;
		$extMTime  = @filemtime(__FILE__) ?: 0;
		$extSize   = @filesize(__FILE__) ?: 0;

		return $this->mediaVersionNumber = md5(
			sprintf(
				"%d:%d:%d:%d:%s",
				$fileMTime,
				$fileSize,
				$extMTime,
				$extSize,
				$this->getApplication()->get('secret', '') ?: ''
			)
		);
	}
}