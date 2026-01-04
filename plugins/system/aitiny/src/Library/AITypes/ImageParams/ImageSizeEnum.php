<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\ImageParams;

defined('_JEXEC') || die;

enum ImageSizeEnum: string
{
	case SMALL = 'small';

	case MEDIUM = 'medium';

	case LARGE = 'large';
}
