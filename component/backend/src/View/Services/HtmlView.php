<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\View\Services;

defined('_JEXEC') || die;

use Akeeba\Component\AITiny\Administrator\Mixin\ViewListLimitFixTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ViewLoadAnyTemplateTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ViewSystemPluginExistsTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ViewTableUITrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ViewTaskBasedEventsTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\ViewToolbarTrait;
use Akeeba\Component\AITiny\Administrator\Model\ServicesModel;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\GenericDataException;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Pagination\Pagination;
use Joomla\CMS\Toolbar\Button\DropdownButton;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\Registry\Registry;

class HtmlView extends BaseHtmlView
{
	use ViewLoadAnyTemplateTrait;
	use ViewTaskBasedEventsTrait {
		ViewTaskBasedEventsTrait::display as displayWithEvents;
	}
	use ViewSystemPluginExistsTrait;
	use ViewTableUITrait;
	use ViewListLimitFixTrait;
	use ViewToolbarTrait;

	/**
	 * The search tools form.
	 *
	 * @var    Form
	 * @since  1.0.0
	 */
	public $filterForm;

	/**
	 * The active search filters.
	 *
	 * @var    array
	 * @since  1.0.0
	 */
	public $activeFilters = [];

	/**
	 * An array of items.
	 *
	 * @var    array
	 * @since  1.0.0
	 */
	protected $items = [];

	/**
	 * The pagination object.
	 *
	 * @var    Pagination
	 * @since  1.0.0
	 */
	protected $pagination;

	/**
	 * The model state.
	 *
	 * @var    Registry
	 * @since  1.0.0
	 */
	protected $state;

	/**
	 * Is this view an Empty State?
	 *
	 * @var   boolean
	 * @since 1.0.0
	 */
	private $isEmptyState = false;

	public function display($tpl = null)
	{
		/** @var ServicesModel $model */
		$model               = $this->getModel();

		$this->fixListLimitPastTotal($model);

		$this->items         = $model->getItems();
		$this->pagination    = $model->getPagination();
		$this->state         = $model->getState();
		$this->filterForm    = $model->getFilterForm();
		$this->activeFilters = $model->getActiveFilters();

		// Check for errors.
		if (method_exists($this->getModel(), 'getErrors'))
		{
			/** @noinspection PhpDeprecationInspection */
			$errors = $this->getModel()->getErrors();

			if (is_countable($errors) && count($errors))
			{
				throw new GenericDataException(implode("\n", $errors), 500);
			}
		}

		if (!\count($this->items) && $this->isEmptyState = $this->getModel()->getIsEmptyState())
		{
			$this->setLayout('emptystate');
		}

		$this->populateSystemPluginExists();

		$this->addToolbar();

		$this->displayWithEvents($tpl);
	}

	private function addToolbar()
	{
		$user = Factory::getApplication()->getIdentity();

		// Get the toolbar object instance
		$toolbar = $this->getToolbarCompat();

		ToolbarHelper::title(sprintf(Text::_('COM_AITINY_TITLE_SERVICES')), 'fa fa-robot');

		$canCreate    = $user->authorise('core.create', 'com_admintools');
		$canDelete    = $user->authorise('core.delete', 'com_admintools');
		$canEditState = $user->authorise('core.edit.state', 'com_admintools');

		if ($canCreate)
		{
			$toolbar->addNew('services.add');
		}

		if ($canDelete || $canEditState || $canCreate)
		{
			/** @var DropdownButton $dropdown */
			$dropdown = $toolbar->dropdownButton('status-group')
				->text('JTOOLBAR_CHANGE_STATUS')
				->toggleSplit(false)
				->icon('icon-ellipsis-h')
				->buttonClass('btn btn-action')
				->listCheck(true);

			$childBar = $dropdown->getChildToolbar();

			if ($canCreate)
			{
				$childBar->standardButton('copy', 'COM_AITINY_COMMON_LBL_COPY_LABEL')
					->icon('fa fa-copy')
					->task('services.copy')
					->listCheck(true);
			}

			if ($canDelete)
			{
				$childBar->delete('services.delete')
					->message('JGLOBAL_CONFIRM_DELETE')
					->listCheck(true);
			}

			ToolbarHelper::preferences('com_aitiny');
			//ToolbarHelper::help(null, false, 'https://www.akeeba.com/documentation/aitiny/SOMETHING.html');
		}
	}
}