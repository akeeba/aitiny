<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Model;

use Akeeba\Component\AITiny\Administrator\Mixin\LegacyObjectTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ModelCopyTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ModelGetItemTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\RunPluginsTrait;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormFactoryInterface;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\AdminModel;

defined('_JEXEC') || die;

class ServiceModel extends AdminModel
{
	use ModelCopyTrait;
	use RunPluginsTrait;
	use LegacyObjectTrait;
	use ModelGetItemTrait;

	public function __construct($config = [], MVCFactoryInterface $factory = null, FormFactoryInterface $formFactory = null)
	{
		parent::__construct($config, $factory, $formFactory);

		$this->_parent_table = '';
	}

	/**
	 * @inheritDoc
	 */
	public function getForm($data = [], $loadData = true)
	{
		$form = $this->loadForm(
			'com_aitiny.service',
			'service',
			[
				'control'   => 'jform',
				'load_data' => $loadData,
			]
		) ?: false;

		if (empty($form))
		{
			return false;
		}

		return $form;
	}

	protected function loadFormData()
	{
		/** @var CMSApplication $app */
		$app  = Factory::getApplication();
		$data = $app->getUserState('com_aitiny.edit.service.data', []);
		$pk   = (int) $this->getState($this->getName() . '.id');
		$item = ($pk ? (object) $this->normalizePossibleCMSObject($this->getItem()) : false) ?: [];
		$data = $data ?: $item;

		$this->preprocessData('com_aitiny.service', $data);

		return $data;
	}

	protected function preprocessForm(Form $form, $data, $group = 'content')
	{
		parent::preprocessForm($form, $data, $group);

		// TODO Populate the models list
	}
}