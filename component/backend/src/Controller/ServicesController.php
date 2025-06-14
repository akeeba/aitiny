<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Controller;

defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Mixin\ControllerCopyTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ControllerEventsTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ControllerRegisterTasksTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ControllerReusableModelsTrait;
use Joomla\CMS\MVC\Controller\AdminController;

class ServicesController extends AdminController
{
	use ControllerEventsTrait;
	use ControllerReusableModelsTrait;
	use ControllerRegisterTasksTrait;
	use ControllerCopyTrait;

	protected $text_prefix = 'COM_AITINY_SERVICES';

	public function getModel($name = 'Services', $prefix = 'Administrator', $config = [])
	{
		return parent::getModel($name, $prefix, $config);
	}
}