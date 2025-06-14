<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Controller;

defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Mixin\ControllerEventsTrait;
use Joomla\CMS\MVC\Controller\FormController;

class ServiceController extends FormController
{
	use ControllerEventsTrait;

	protected $text_prefix = 'COM_AITINY_SERVICE';
}