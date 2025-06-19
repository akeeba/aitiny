<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;

/**
 * A field to select an AI model.
 *
 * @since 1.0.0
 */
class AIModelField extends ListField
{
	private $modelOptions;

	/** @inheritDoc */
	protected function collectLayoutData(): array
	{
		$inSubForm = $this->element['insubform'] ?? null;
		$inSubForm = $inSubForm === null ? false : (string) $inSubForm;
		$inSubForm = in_array($inSubForm, ['true', '1', 'on', 'yes'], true);

		/**
		 * !!! DO NOT MOVE ME !!!
		 *
		 * While this code architecturally belongs to getOptions(), it has been moved here because we want to disable
		 * the field if we cannot retrieve any models. Disabling the fields works only if it's done before
		 * collectLayoutData is called, which happens right _before_ getOptions is called. Barring time-travel, we have
		 * to move the code into collectLayoutData().
		 */
		$this->modelOptions = parent::getOptions();
		$this->modelOptions = array_combine(
			array_map(fn($x) => $x->key, $this->modelOptions),
			array_map(fn($x) => $x->value, $this->modelOptions)
		);

		try
		{
			if ($inSubForm)
			{
				$params = Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
				$service = $params->get('service');
				$aiServiceFactory = new AIServiceFactory();
				$aiServiceConfig  = new AIServiceConfiguration(
					[
						'endpoint' => $params->get('endpoint'),
						'apiKey'   => $params->get('apikey'),
					]
				);
			}
			else
			{
				$service          = $this->form->getFieldset('basic')['jform_params_service']->value;
				$aiServiceFactory = new AIServiceFactory();
				$aiServiceConfig  = new AIServiceConfiguration(
					[
						'endpoint' => strtolower($service) === 'custom'
							? $this->form->getFieldset('basic')['jform_params_endpoint']->value
							: null,
						'apiKey'   => $this->form->getFieldset('basic')['jform_params_apikey']->value,
					]
				);
			}

			$aiService        = $aiServiceFactory->get($service, $aiServiceConfig);
			$models           = $aiService->getModels(withMeta: true);

			foreach ($models as $model)
			{
				$name   = $model['name'] ?? $model['id'];
				$id     = $model['id'] ?? $model['name'];
				$engine = $model['engine'] ?? '';
				$status = $model['status'] ?? '';

				if ($engine)
				{
					$name .= ' (' . $engine . ')';
				}

				if (in_array($status, ['downloaded', 'downloadable']))
				{
					$name .= ' [' . $status . ']';
				}

				$this->modelOptions[$id] = $name;
			}

			ksort($this->modelOptions);

			$inherit = $this->element['inherit'] ?? null;
			$inherit = $inherit === null ? false : (string) $inherit;
			$inherit = in_array($inherit, ['true', '1', 'on', 'yes'], true);

			if ($inherit)
			{
				$this->modelOptions = array_merge(
					['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_MODEL_OPT_INHERIT')],
					$this->modelOptions
				);
			}
			else
			{
				$this->modelOptions = array_merge(
					['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_MODEL_OPT_SELECT')],
					$this->modelOptions
				);
			}
		}
		catch (\Exception $e)
		{
			$message = $e->getMessage();

			if (defined('JDEBUG') && JDEBUG)
			{
				$message .= '<br/><pre>' . $e->getTraceAsString() . '</pre>';
			}

			Factory::getApplication()->enqueueMessage($message, 'error');

			$this->disabled     = true;
			$this->readonly     = true;
			$this->modelOptions = [
				'' => Text::_('PLG_SYSTEM_AITINY_FIELD_MODEL_NO_MODEL'),
			];
		}

		return parent::collectLayoutData();
	}

	/** @inheritDoc */
	protected function getOptions()
	{

		return $this->modelOptions;
	}

}