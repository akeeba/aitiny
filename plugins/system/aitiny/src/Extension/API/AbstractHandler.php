<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\API;

use Joomla\CMS\Document\Document;
use Joomla\CMS\Factory;
use Joomla\CMS\Serializer\JoomlaSerializer;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Tobscure\JsonApi\AbstractSerializer;
use Tobscure\JsonApi\Resource;

defined('_JEXEC') || die;

abstract class AbstractHandler implements APIHandlerInterface
{
	/**
	 * Context for Joomla's onGetApiAttributes and onGetApiRelation events.
	 *
	 * @var   string
	 * @since 2.0.0
	 */
	protected string $type = 'plg_system_aitiny.default';

	/**
	 * The Joomla input object.
	 *
	 * @var   Input
	 * @since 2.0.0
	 */
	private Input $input;

	/**
	 * The Joomla document object.
	 *
	 * @var   Document
	 * @since 2.0.0
	 */
	private Document $document;

	/**
	 * The JSON API data serializer instance.
	 *
	 * @var   AbstractSerializer
	 * @since 2.0.0
	 */
	private AbstractSerializer $serializer;

	/**
	 * Constructor for the class.
	 *
	 * @param   AbstractSerializer|null  $serializer  Optional serializer instance. Defaults to new JoomlaSerializer.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function __construct(?AbstractSerializer $serializer = null)
	{
		$this->serializer = $serializer ?? new JoomlaSerializer($this->type);
	}

	/**
	 * @inheritDoc
	 * @since 2.0.0
	 */
	public function handle(Input $input, Document $document): void
	{
		$this->input    = $input;
		$this->document = $document;
	}

	/**
	 * Returns the value of the Joomla Input object.
	 *
	 * @return  Input
	 * @since   2.0.0
	 */
	protected function getInput(): Input
	{
		return $this->input;
	}

	/**
	 * Set the value of the Joomla Input object.
	 *
	 * @param   Input  $input
	 *
	 * @since   2.0.0
	 */
	protected function setInput(Input $input): void
	{
		$this->input = $input;
	}

	/**
	 * Returns the value of the Joomla Document object.
	 *
	 * @return  Document
	 * @since   2.0.0
	 */
	protected function getDocument(): Document
	{
		return $this->document;
	}

	/**
	 * Set the value of the Joomla Document object.
	 *
	 * @param   Document  $document
	 *
	 * @since   2.0.0
	 */
	protected function setDocument(Document $document): void
	{
		$this->document = $document;
	}

	/**
	 * Render a single item according to the JSON API specification.
	 *
	 * @param   object|array  $item                The item to render
	 * @param   array|null    $propertiesToRender  Which properties to render. NULL to render all.
	 *
	 * @return  string
	 * @since   2.0.0
	 */
	protected function renderItem(object|array $item, ?array $propertiesToRender = null)
	{
		if (is_array($item))
		{
			$item = (object) $item;
		}

		if (empty($propertiesToRender))
		{
			$propertiesToRender = get_object_vars($item);
		}

		$element = (new Resource($item, $this->serializer))
			->fields($propertiesToRender);

		$this->getDocument()->setData($element);
		$this->getDocument()->addLink('self', Uri::current());

		return $this->getDocument()->render();
	}

	/**
	 * Encode square brackets in the URI query, according to the JSON API specification.
	 *
	 * @param   string  $query  The URI query
	 *
	 * @return  string
	 * @since   2.0.0
	 */
	protected function queryEncode($query)
	{
		return str_replace(['[', ']'], ['%5B', '%5D'], $query);
	}

	protected function getPlugin()
	{
		return $this->getApplication()->bootPlugin('aitiny', 'system');
	}

	protected function getApplication()
	{
		return Factory::getApplication();
	}
}