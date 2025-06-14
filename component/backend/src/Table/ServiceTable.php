<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Table;

use Akeeba\Component\AITiny\Administrator\Library\ServiceType;
use Akeeba\Component\AITiny\Administrator\Mixin\TableColumnAliasTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\TableCreateModifyTrait;
use Akeeba\Component\AITiny\Administrator\Mixin\TriggerEventTrait;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceCannotDeleteDefaultService;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceEndpointInvalidScheme;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceInvalidType;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceNoAPIKey;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceNoEndpoint;
use Akeeba\Component\AITiny\Administrator\Table\Exception\ServiceNoType;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Event\DispatcherInterface;

defined('_JEXEC') || die;

/**
 * Table for AI service definitions
 *
 * @property  int    $id           Service ID.
 * @property  string $title        Human-readable title.
 * @property  string $type         Service type.
 * @property  string $endpoint     Custom endpoint URL.
 * @property  string $apikey       API key to authenticate to the service.
 * @property  string $created      Creation date/time stamp.
 * @property  int    $created_by   The ID of the user who created this record.
 * @property  string $modified     Modification date/time stamp.
 * @property  int    $modified_by  The ID of the user who last modified this record.
 *
 * @since  1.0.0
 */
#[\AllowDynamicProperties]
class ServiceTable extends AbstractTable
{
	use TriggerEventTrait;
	use TableColumnAliasTrait;
	use TableCreateModifyTrait;

	public function __construct(DatabaseDriver $db, DispatcherInterface $dispatcher = null)
	{
		parent::__construct('#__aitiny_services', 'id', $db, $dispatcher);

		$this->_trackAssets = false;
	}

	/**
	 * Returns the service type as a ServiceType enum object. Returns NULL if it's invalid.
	 *
	 * @return  ServiceType|null
	 * @since   1.0.0
	 */
	public function getType(): ?ServiceType
	{
		return ServiceType::tryFrom($this->type);
	}

	/**
	 * Set the service type from a null, string, or ServiceType enum value.
	 *
	 * @param   string|ServiceType|null  $type
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function setType(null|string|ServiceType $type): void
	{
		if ($type instanceof ServiceType)
		{
			$this->type = $type->value;

			return;
		}

		$this->type = trim(strtolower($type ?? ''));
	}

	/**
	 * Runs the necessary validation checks before storing table data.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	protected function onBeforeCheck(): void
	{
		// Check the service type
		$this->type        = trim(strtolower($this->type ?? ''));
		$validServiceTypes = array_map(fn($x) => $x->value, ServiceType::cases());

		if (empty($this->type))
		{
			throw new ServiceNoType();
		}

		if (!in_array($this->type, $validServiceTypes))
		{
			throw new ServiceInvalidType($this->type);
		}

		// If it's a Custom service, it needs a valid endpoint URL.
		if ($this->type === ServiceType::CUSTOM->value)
		{
			$this->endpoint = trim($this->endpoint ?? '');

			if (empty($this->endpoint))
			{
				throw new ServiceNoEndpoint();
			}

			$uri = Uri::getInstance($this->endpoint);

			if (!in_array($uri->getScheme(), ['http', 'https']))
			{
				throw new ServiceEndpointInvalidScheme();
			}
		}

		// If the title is empty, create a new one based on the service type
		$this->title = trim($this->title ?? '');

		if (empty($this->title))
		{
			$this->title = $this->getType()->getHumanReadableName();

			if ($this->getType() === ServiceType::CUSTOM)
			{
				$this->title .= sprintf(' (%s)', Uri::getInstance($this->endpoint)->getHost());
			}
		}

		// If it's anything other than a Custom service, it needs an API Key.
		if ($this->getType() !== ServiceType::CUSTOM)
		{
			$this->apikey = trim($this->apikey ?? '');

			if (empty($this->apikey))
			{
				throw new ServiceNoAPIKey();
			}
		}
	}

	protected function onBeforeDelete(?int &$pk)
	{
		$effectivePK = $pk ?? $this->id;

		if ($effectivePK == 1)
		{
			throw new ServiceCannotDeleteDefaultService();
		}
	}
}