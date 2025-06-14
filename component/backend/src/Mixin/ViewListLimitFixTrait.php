<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

use Joomla\CMS\MVC\Model\ListModel;

/**
 * A Joomla MVC View trait to fix division by zero errors when you delete all elements on the last page.
 *
 * @since 1.0.0
 */
trait ViewListLimitFixTrait
{
	/**
	 * Adjusts the list's starting point to ensure it does not exceed the total number of items.
	 *
	 * If the starting point is beyond the total number of items, the method recalculates the
	 * starting index based on the total items and limit per page.
	 *
	 * @param   ListModel      $model     The list model containing state information such as start and limit.
	 * @param   callable|null  $getTotal  An optional callback to retrieve the total number of items.
	 *                                    If not provided, the method uses the model's getTotal method.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function fixListLimitPastTotal(ListModel $model, ?callable $getTotal = null): void
	{
		$start = $model->getState('list.start');
		$limit = $model->getState('list.limit', 10);
		$total = call_user_func($getTotal ?? fn() => $model->getTotal());

		if ($start >= $total)
		{
			$pages = $limit > 0 ? ceil($total / $limit) : 1;
			$start = max(0, $limit * ($pages - 1));

			$model->setState('list.start', $start);
		}
	}
}