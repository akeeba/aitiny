<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') or die;

use Akeeba\Component\AITiny\Administrator\Helper\UserFetcher;
use Joomla\CMS\Factory;

/**
 * A Joomla MVC Table trait to support automatic updates of created / modified user IDs and timestamps.
 *
 * @since  1.0.0
 */
trait TableCreateModifyTrait
{
	/**
	 * Determines whether the "created" timestamp should be updated.
	 *
	 * @since  1.0.0
	 */
	private bool $updateCreated = true;

	/**
	 * Indicates whether the "modified" timestamp should be updated.
	 *
	 * @since  1.0.0
	 */
	private bool $updateModified = true;

	/**
	 * Retrieves the value of the updateCreated property.
	 *
	 * @return  bool  The current value of updateCreated.
	 * @since   1.0.0
	 */
	public function getUpdateCreated(): bool
	{
		return $this->updateCreated;
	}

	/**
	 * Sets the value of the updateCreated property.
	 *
	 * @param   bool  $updateCreated  The new value to set for updateCreated.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function setUpdateCreated(bool $updateCreated): void
	{
		$this->updateCreated = $updateCreated;
	}

	/**
	 * Retrieves the value of the updateModified property.
	 *
	 * @return  bool  The current value of the updateModified property.
	 * @since   1.0.0
	 */
	public function getUpdateModified(): bool
	{
		return $this->updateModified;
	}

	/**
	 * Sets the value of the updateModified property.
	 *
	 * @param   bool  $updateModified  The new value to set for the updateModified property.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function setUpdateModified(bool $updateModified): void
	{
		$this->updateModified = $updateModified;
	}

	/**
	 * Handles actions that should occur before the object is stored in the database.
	 *
	 * This method updates the `created`, `created_by`, `modified`, and `modified_by` fields
	 * based on the provided conditions and whether the object is new or being updated.
	 *
	 * @param   bool  $updateNulls  Indicates whether null values should be updated in the database.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function onBeforeStore(bool $updateNulls = false)
	{
		$date = Factory::getDate()->toSql();
		$user = UserFetcher::getUser();

		// Set created date if not set.
		if ($this->updateCreated && $this->hasField('created') && !(int) $this->created)
		{
			$this->created = $date;
		}

		if ($this->updateModified && ($this->getId() > 0))
		{
			// Existing item
			if ($this->hasField('modified_by'))
			{
				$this->modified_by = $user->id;
			}

			if ($this->hasField('modified'))
			{
				$this->modified = $date;
			}
		}
		elseif ($this->updateCreated)
		{
			// Field created_by can be set by the user, so we don't touch it if it's set.
			if ($this->updateCreated && $this->hasField('created_by') && empty($this->created_by))
			{
				$this->created_by = $user->id;
			}
		}
	}
}