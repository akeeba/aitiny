<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Site\Dispatcher;

use Akeeba\Component\AITiny\Administrator\Dispatcher\Dispatcher as AdminDispatcher;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\Input\Input;

defined('_JEXEC') || die;

class Dispatcher extends AdminDispatcher
{
	public function __construct(CMSApplicationInterface $app, Input $input, MVCFactoryInterface $mvcFactory)
	{
		parent::__construct($app, $input, $mvcFactory);

		$this->commonMediaKeys   = [];
		$this->defaultController = 'nope';
	}

}