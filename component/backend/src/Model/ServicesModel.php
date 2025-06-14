<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Model;

defined('_JEXEC') || die;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\MVC\Model\ListModel;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;

class ServicesModel extends ListModel
{
	public function __construct($config = [], ?MVCFactoryInterface $factory = null)
	{
		$config['filter_fields'] ??= [];
		$config['filter_fields'] = $config['filter_fields']
			?: [
				'search',
			];

		parent::__construct($config, $factory);
	}

	protected function populateState($ordering = 'id', $direction = 'desc')
	{
		$app = Factory::getApplication();

		// If we're under CLI there's nothing to populate
		if ($app->isClient('cli'))
		{
			return;
		}

		$search = $app->getUserStateFromRequest($this->context . 'filter.search', 'filter_search', '', 'string');
		$this->setState('filter.search', $search);

		parent::populateState($ordering, $direction);
	}

	protected function getStoreId($id = '')
	{
		$id .= ':' . $this->getState('filter.search');

		return parent::getStoreId($id);
	}

	protected function getListQuery()
	{
		/** @var DatabaseDriver $db */
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select('*')
			->from('#__aitiny_services');

		$search = trim($this->getState('filter.search') ?: '');

		if (!empty($search))
		{
			if (str_starts_with($search, 'id:'))
			{
				$id = (int) substr($search, 3);
				$query->where($db->quoteName('id') . ' = :id')
					->bind(':id', $id, ParameterType::INTEGER);
			}
			elseif (str_starts_with($search, 'endpoint:'))
			{
				$endpoint = trim(substr($search, 9));

				if (!str_starts_with($endpoint, '%') && !str_ends_with($endpoint, '%'))
				{
					$endpoint = '%' . $endpoint . '%';
				}

				$query->where($db->quoteName('endpoint') . ' LIKE :endpoint')
					->bind(':endpoint', $endpoint, ParameterType::STRING);
			}
			elseif (str_starts_with($search, 'apikey:'))
			{
				$apiKey = trim(substr($search, 7));

				if (!str_starts_with($apiKey, '%') && !str_ends_with($apiKey, '%'))
				{
					$apiKey = '%' . $apiKey . '%';
				}

				$query->where($db->quoteName('apikey') . ' LIKE :apikey')
					->bind(':apikey', $apiKey, ParameterType::STRING);
			}
			else
			{
				$search = '%' . $search . '%';

				$query->where($db->quoteName('title') . ' LIKE :title')
					->bind(':title', $apiKey, ParameterType::STRING);
			}
		}

		// List ordering clause
		$orderCol  = $this->state->get('list.ordering', 'id');
		$orderDirn = $this->state->get('list.direction', 'desc');
		$ordering  = $db->escape($orderCol) . ' ' . $db->escape($orderDirn);

		$query->order($ordering);

		return $query;
	}


}