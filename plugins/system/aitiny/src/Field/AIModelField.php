<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;

/**
 * A field to select an AI model.
 *
 * @since 1.0.0
 */
class AIModelField extends ListField
{
	/**
	 * The attributes naming the plugin options the models come from, with the main service's options as defaults.
	 *
	 * A field with its own service (e.g. Dream's model: servicefield="dream_service") lists that service's models. When
	 * its service option is empty ("Same as the main AI service") it uses the main service, endpoint and API key.
	 *
	 * @since 2.2.0
	 */
	private const SOURCE_FIELDS = [
		'servicefield'  => 'service',
		'endpointfield' => 'endpoint',
		'apikeyfield'   => 'apikey',
	];

	private $modelOptions;

	/** @inheritDoc */
	protected function collectLayoutData(): array
	{
		if (!PluginHelper::isEnabled('system', 'aitiny'))
		{
			$this->modelOptions = !empty($this->value) ? [
				$this->value => $this->value
			] : [];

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

			return array_merge(
				parent::collectLayoutData(),
				[
					'class' => 'disabled',
				]
			);
		}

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

		$source = $inSubForm ? null : $this->getServiceSource();

		try
		{
			if ($inSubForm)
			{
				$params           = Factory::getApplication()->bootPlugin('aitiny', 'system')->params;
				$service          = $params?->get('service');
				$aiServiceFactory = new AIServiceFactory();
				$aiServiceConfig  = new AIServiceConfiguration(
					[
						'endpoint' => $params?->get('endpoint'),
						'apiKey'   => $params?->get('apikey'),
					]
				);
			}
			else
			{
				$service          = $source['service'];
				$aiServiceFactory = new AIServiceFactory();
				$aiServiceConfig  = new AIServiceConfiguration(
					[
						'endpoint' => $source['endpoint'],
						'apiKey'   => $source['apikey'],
					]
				);
			}

			$aiService = $aiServiceFactory?->get($service, $aiServiceConfig);
			$models    = $aiService?->getModels(withMeta: true) ?? [];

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

			// Keep a stored model the service no longer lists (or a typed one, e.g. Dream's model was free text):
			// without its option the browser would select the first one, and saving would lose it.
			if (is_scalar($this->value) && (string) $this->value !== ''
			    && !array_key_exists((string) $this->value, $this->modelOptions))
			{
				$this->modelOptions[(string) $this->value] = (string) $this->value;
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
			// A field with its own service (only Dream's so far, hence the message's wording): keep it usable. A disabled field is not submitted, so saving
			// the plugin would lose its value; and an unconfigured service is not an error worth a message.
			if ($source !== null && $source['own'])
			{
				if ($source['configured'])
				{
					Factory::getApplication()->enqueueMessage(
						Text::sprintf('PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_OWN_SERVICE', $source['service'], $e->getMessage()),
						'warning'
					);
				}

				$this->modelOptions = array_merge(
					['' => Text::_('PLG_SYSTEM_AITINY_CONFIG_MODEL_OPT_INHERIT')],
					!empty($this->value) ? [$this->value => $this->value] : []
				);

				return parent::collectLayoutData();
			}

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

	/**
	 * @inheritDoc
	 * @since   1.0.0
	 */
	protected function getInput()
	{
		Factory::getApplication()->getLanguage()->load('plg_system_aitiny', JPATH_ADMINISTRATOR);

		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_LOADING');
		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_CANNOT_LOAD');
		Text::script('PLG_SYSTEM_AITINY_FIELD_MODEL_ERR_NO_RESPONSE');

		$input    = parent::getInput();
		$text     = Text::_('PLG_SYSTEM_AITINY_FIELD_MODEL_RELOAD');
		$disabled = PluginHelper::isEnabled('system', 'aitiny') ? '' : 'disabled="disabled"';
		$data     = '';

		// Where the Reload button reads the service, endpoint and API key from (model_field.js).
		foreach (self::SOURCE_FIELDS as $attribute => $default)
		{
			$data .= sprintf(
				' data-%s="%s"',
				$attribute,
				htmlspecialchars($this->getSourceFieldName($attribute), ENT_QUOTES, 'UTF-8')
			);
		}

		return <<< HTML
<div class="input-group">
	$input
	<button class="btn btn-info aitinybtn-modelreload" type="button" $disabled $data>
		<span class="fas fa-fw fa-refresh" aria-hidden="true"></span>
		$text
	</button>
</div>


HTML;

	}

	/** @inheritDoc */
	protected function getOptions()
	{
		$this->loadJavaScript();

		return $this->modelOptions;
	}

	/**
	 * Returns the AI service the models are listed from, as configured in the form.
	 *
	 * @return  array{service: string, endpoint: ?string, apikey: string, own: bool, configured: bool}
	 *          `own`: the field's own service is used, not the main one; `configured`: it has an API key or endpoint.
	 * @since   2.2.0
	 */
	private function getServiceSource(): array
	{
		$own     = $this->getSourceFieldName('servicefield') !== self::SOURCE_FIELDS['servicefield'];
		$service = trim($this->getParamValue($this->getSourceFieldName('servicefield')));

		if ($own && $service === '')
		{
			$own = false;
		}

		$fields = $own
			? array_combine(array_keys(self::SOURCE_FIELDS), array_map($this->getSourceFieldName(...), array_keys(self::SOURCE_FIELDS)))
			: self::SOURCE_FIELDS;

		$service  = $own ? $service : trim($this->getParamValue($fields['servicefield']));
		$isCustom = strtolower($service) === 'custom';
		$endpoint = $isCustom ? $this->getParamValue($fields['endpointfield']) : null;
		$apiKey   = $this->getParamValue($fields['apikeyfield']);

		return [
			'service'    => $service,
			'endpoint'   => $endpoint,
			'apikey'     => $apiKey,
			'own'        => $own,
			'configured' => $apiKey !== '' || ($isCustom && !empty($endpoint)),
		];
	}

	/**
	 * Returns the name of the plugin option a source attribute (SOURCE_FIELDS) points to.
	 *
	 * @param   string  $attribute  servicefield, endpointfield or apikeyfield.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function getSourceFieldName(string $attribute): string
	{
		$name = trim((string) ($this->element[$attribute] ?? ''));

		return $name !== '' ? $name : self::SOURCE_FIELDS[$attribute];
	}

	/**
	 * Returns the value of a plugin option in the form being edited, or that option's default.
	 *
	 * @param   string  $name  The option name, in the `params` group.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function getParamValue(string $name): string
	{
		$default = (string) $this->form->getFieldAttribute($name, 'default', '', 'params');
		$value   = $this->form->getValue($name, 'params', $default);

		return is_scalar($value) ? (string) $value : '';
	}

	/**
	 * Load the JavaScript necessary for this field to work properly.
	 *
	 * @return  void
	 * @throws \Exception
	 * @since   1.0.0
	 */
	private function loadJavaScript()
	{
		/** @var HtmlDocument $document */
		$document    = Factory::getApplication()->getDocument();
		$wam         = $document->getWebAssetManager();
		$wamRegistry = $wam->getRegistry();

		if (!$wamRegistry->exists('script', 'plg_system_aitiny.model_field'))
		{
			$wamRegistry->addExtensionRegistryFile('plg_system_aitiny');
		}

		if (!$wam->isAssetActive('script', 'plg_system_aitiny.model_field'))
		{
			$wam->useScript('plg_system_aitiny.model_field');
		}
	}
}