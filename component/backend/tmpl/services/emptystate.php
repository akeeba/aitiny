<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\Layout\LayoutHelper;

$displayData = [
	'textPrefix' => 'COM_AITINY_SERVICES',
	'formURL'    => 'index.php?option=com_aitiny&view=services',
	//'helpURL'    => 'https://www.akeeba.com/documentation/aitiny/SOMETHING.html',
	'icon'       => 'fa fa-robot',
];

$user = Factory::getApplication()->getIdentity();

if ($user->authorise('core.create', 'com_aitiny'))
{
	$displayData['createURL'] = 'index.php?option=com_aitiny&task=service.add';
}

echo LayoutHelper::render('joomla.content.emptystate', $displayData);
