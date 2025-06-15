<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Table;

use Akeeba\Component\AITiny\Administrator\Mixin\TableColumnAliasTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\TableCreateModifyTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\TriggerEventTrait;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ActionCannotLoadService;
use Joomla\Database\DatabaseDriver;
use Joomla\Event\DispatcherInterface;
use Joomla\Registry\Registry;

defined('_JEXEC') || die;

/**
 * Table for editor action definitions
 *
 * @property  int      $id           Action ID.
 * @property  int      $service_id   The Service ID this is linked to.
 * @property  string   $title        Human-readable title.
 * @property  string   $description  A description of what this is supposed to do.
 * @property  int      $published    Is this service published?
 * @property  int      $predefined   Is this a predefined action?
 * @property  string   $icon         The FontAwesome icon we're going to use in the editor.
 * @property  string   $model        Which AI model we're going to be using?
 * @property  string   $prompt       The system prompt to use.
 * @property  int      $maxtokens    Maximum tokens ot use in the reply.
 * @property  float    $temperature  The model temperature.
 * @property  float    $top_p        The top_p value to pass to the model.
 * @property  Registry $params       Additional parameters for this definition.
 * @property  string   $created      Creation date/time stamp.
 * @property  int      $created_by   The ID of the user who created this record.
 * @property  string   $modified     Modification date/time stamp.
 * @property  int      $modified_by  The ID of the user who last modified this record.
 *
 * @since  1.0.0
 */
#[\AllowDynamicProperties]
class ActionTable extends AbstractTable
{
	use TriggerEventTrait;
	use TableColumnAliasTrait;
	use TableCreateModifyTrait;

	private ?ServiceTable $service = null;

	public function __construct(DatabaseDriver $db, DispatcherInterface $dispatcher = null)
	{
		parent::__construct('#__aitiny_actions', 'id', $db, $dispatcher);

		$this->_trackAssets = false;
	}

	public function getService(): ServiceTable
	{
		if (isset($this->service) && $this->service->id == $this->service_id)
		{
			return $this->service;
		}

		$this->service = new ServiceTable($this->getDbo(), $this->getDispatcher());

		if (!$this->service->load($this->service_id))
		{
			throw new ActionCannotLoadService($this->service_id);
		}

		return $this->service;
	}

	public function setService(?ServiceTable $service, bool $force = false): self
	{
		$this->service = $service;

		if ($force)
		{
			$this->service_id = empty($service) ? null : $service->id;

			return $this;
		}

		if (empty($service) && $this->service->id != $this->service_id)
		{
			throw new ActionInvalidService($service->id);
		}

		return $this;
	}

	protected function onBeforeReset(): void
	{
		$this->service = null;
	}

	/**
	 * Runs the necessary validation checks before storing table data.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	protected function onBeforeCheck(): void
	{
		// TODO
	}

	protected function onBeforeDelete(?int &$pk)
	{
		if (empty($pk))
		{
			$allowed = !$this->predefined;
		}
		else
		{
			$otherRecord = clone $this;

			$otherRecord->reset();
			$otherRecord->load($pk);

			$allowed = !$otherRecord->predefined;
		}

		if (!$allowed)
		{
			throw new ActionCannotDeletePredefined();
		}
	}
}