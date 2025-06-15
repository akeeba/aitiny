<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Table\Exception;

use JetBrains\PhpStorm\Pure;
use Joomla\CMS\Language\Text;
use Throwable;

defined('_JEXEC') || die;

class ActionCannotLoadService extends \RuntimeException
{
	#[Pure] public function __construct(int $serviceId, int $code = 500, ?Throwable $previous = null)
	{
		parent::__construct(Text::sprintf('COM_AITINY_ACTION_ERROR_CANNOT_LOAD_SERVICE', $serviceId), $code, $previous);
	}

}