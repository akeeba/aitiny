<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Mixin;

defined('_JEXEC') || die;

/**
 * A Joomla MVC Controller trait to make getModel and getView act like Singleton, not factories.
 *
 * @since   1.0.0
 */
trait ControllerReusableModelsTrait
{
	/**
	 * The internal cache of created model objects.
	 *
	 * @var   array
	 * @since 1.0.0
	 */
	static public array $_models = [];

	/** @inheritDoc */
	public function getModel($name = '', $prefix = '', $config = [])
	{
		if (empty($name))
		{
			$name = ucfirst(
				$this->app->isClient('site') ? $this->default_view : $this->input->get('view', $this->default_view)
			);
		}

		$prefix = ucfirst($prefix ?: $this->app->getName());

		$hash = hash('md5', strtolower($name . $prefix));

		if (isset(self::$_models[$hash]))
		{
			return self::$_models[$hash];
		}

		self::$_models[$hash] = parent::getModel($name, $prefix, $config);

		return self::$_models[$hash];
	}

	/** @inheritDoc */
	public function getView($name = '', $type = '', $prefix = '', $config = [])
	{
		$document = $this->app->getDocument();

		if (empty($name))
		{
			$name = $this->input->get('view', $this->default_view);
		}

		if (empty($type))
		{
			$type = $document->getType();
		}

		if (empty($config))
		{
			$viewLayout = $this->input->get('layout', 'default', 'string');
			$config     = ['base_path' => $this->basePath, 'layout' => $viewLayout];
		}

		$hadView = isset(self::$views)
		           && isset(self::$views[$name])
		           && isset(self::$views[$name][$type])
		           && isset(self::$views[$name][$type][$prefix])
		           && !empty(self::$views[$name][$type][$prefix]);

		$view = parent::getView($name, $type, $prefix, $config);

		if (!$hadView)
		{
			// Get/Create the model
			$side = $this->app->isClient('site') ? 'Site' : 'Administrator';

			if ($model = $this->getModel($name, $side, ['base_path' => $this->basePath]))
			{
				// Push the model into the view (as default)
				$view->setModel($model, true);
			}

			$view->document = $document;
		}

		return $view;
	}
}