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

class ServiceCannotDeleteDefaultService extends \RuntimeException
{
	#[Pure] public function __construct(int $code = 500, ?Throwable $previous = null)
	{
		parent::__construct(Text::_('COM_AITINY_SERVICE_ERROR_CANNOT_DELETE_DEFAULT'), $code, $previous);
	}

}