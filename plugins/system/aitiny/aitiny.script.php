<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

\defined('_JEXEC') || die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Installation script for the System - AITiny plugin.
 *
 * Prevents the plugin from being installed on unsupported Joomla! and PHP versions, migrates the saved plugin options,
 * and removes the files of earlier versions which this version no longer has.
 *
 * The version limits below are maintained by the build script; see extra.akcompat in composer.json.
 *
 * @since 2.0.2
 */
class PlgSystemAitinyInstallerScript
{
	/**
	 * The minimum Joomla! version required to install this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private string $minimumJoomla = '5.4.0';

	/**
	 * The first Joomla! version which is NOT supported by this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private string $maximumJoomla = '6.3';

	/**
	 * The minimum PHP version required to install this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private string $minimumPhp = '8.1.0';

	/**
	 * The first PHP version which is NOT supported by this plugin.
	 *
	 * @var   string
	 * @since 2.0.2
	 */
	private string $maximumPhp = '8.7';

	/**
	 * Plugin options renamed since an earlier version, as old name => new name.
	 *
	 * Up to 2.1.0 these six fields lacked the "max_" the code reads, so their values were ignored (gh-38).
	 *
	 * @var   array<string, string>
	 * @since 3.0.0
	 */
	private const RENAMED_PARAMS = [
		'friendly_completion_tokens'     => 'friendly_max_completion_tokens',
		'professional_completion_tokens' => 'professional_max_completion_tokens',
		'concise_completion_tokens'      => 'concise_max_completion_tokens',
		'custom_completion_tokens'       => 'custom_max_completion_tokens',
		'alt_completion_tokens'          => 'alt_max_completion_tokens',
		'metagen_completion_tokens'      => 'metagen_max_completion_tokens',
	];

	/**
	 * Plugin option values replaced since an earlier version, as option name => [old value => new value].
	 *
	 * Image models and services the providers retired are replaced with their successors (gh-46): Google shut down every
	 * Imagen model, so the Imagen service is replaced with Gemini, which takes the same API key. Up to 2.1.0 GPT Image 1.5
	 * was saved as gpt-image-1-5, which is not OpenAI's model ID (gh-41).
	 *
	 * @var   array<string, array<string, string>>
	 * @since 3.0.0
	 */
	private const RENAMED_VALUES = [
		'image_service' => ['Imagen' => 'Gemini'],
		'image_model'   => [
			// OpenAI
			'gpt-image-1-5'                 => 'gpt-image-2.5-sunburst',
			'gpt-image-1.5'                 => 'gpt-image-2.5-sunburst',
			'gpt-image-1'                   => 'gpt-image-2.5-sunburst',
			'gpt-image-1-mini'              => 'gpt-image-2.5-sunburst',
			'dall-e-2'                      => 'gpt-image-2.5-sunburst',
			'dall-e-3'                      => 'gpt-image-2.5-sunburst',
			// Google Gemini
			'gemini-3-pro-image-preview'    => 'gemini-3-pro-image',
			'gemini-2.5-flash-image'        => 'gemini-nano-banana-2.1',
			'gemini-3.1-flash-image'        => 'gemini-nano-banana-2.1',
			// Google Imagen
			'imagen-4.0-generate-001'       => 'gemini-nano-banana-2.1',
			'imagen-4.0-ultra-generate-001' => 'gemini-nano-banana-2.1',
			'imagen-4.0-fast-generate-001'  => 'gemini-nano-banana-2.1',
			'imagen-3.0-generate-002'       => 'gemini-nano-banana-2.1',
			// Black Forest Labs Flux
			'flux-pro'                      => 'flux-pro-1.1',
		],
	];

	/**
	 * Option values replaced on or after a given date, as option name => [old value => [new value, YYYY-MM-DD]].
	 *
	 * OpenAI shuts the model down some days after the migration date, leaving headroom for timezone differences
	 * (gh-46). GPT Image 2 is removed on 2027-02-10; the text model options the migration applies to are listed in
	 * MODEL_PARAMS.
	 *
	 * @var   array<string, array<string, array{0: string, 1: string}>>
	 * @since 3.0.0
	 */
	private const SCHEDULED_RENAMED_VALUES = [
		'image_model' => [
			'gpt-image-2' => ['gpt-image-2.6-sunburst', '2027-02-08'],
		],
	];

	/**
	 * Text models replaced on or after a given date, as old model => [new model, YYYY-MM-DD], applied to every text
	 * model option (MODEL_PARAMS and the custom actions) when the text service is OpenAI or a custom OpenAI-compatible
	 * endpoint.
	 *
	 * OpenAI removes gpt-5.4-nano on 2027-04-01 and recommends gpt-6-luna instead.
	 *
	 * @var   array<string, array{0: string, 1: string}>
	 * @since 3.0.0
	 */
	private const SCHEDULED_TEXT_MODELS = [
		'gpt-5.4-nano' => ['gpt-6-luna', '2027-03-29'],
	];

	/**
	 * Perplexity's Sonar models, as Sonar model => the Agent API effort level which replaces it (gh-46).
	 *
	 * Perplexity ended Sonar Chat Completions on 2026-09-27; its Agent API takes an effort level instead. sonar-reasoning,
	 * removed on 2025-12-15, gets the effort level of its replacement, sonar-reasoning-pro. Applied to the model options
	 * only when the text service is Perplexity.
	 *
	 * @var   array<string, string>
	 * @since 3.0.0
	 * @link  https://docs.perplexity.ai/docs/agent-api/migrate-from-sonar/overview
	 */
	private const PERPLEXITY_MODELS = [
		'sonar'               => 'fast',
		'sonar-pro'           => 'fast',
		'sonar-reasoning'     => 'low',
		'sonar-reasoning-pro' => 'low',
		'sonar-deep-research' => 'high',
	];

	/**
	 * The text model options: the global one, then each action's. Custom actions keep theirs in the customactions rows.
	 *
	 * @var   string[]
	 * @since 3.0.0
	 */
	private const MODEL_PARAMS = [
		'model', 'gen_model', 'proofread_model', 'friendly_model', 'professional_model', 'concise_model', 'custom_model',
		'alt_model', 'metagen_model',
	];

	/**
	 * The hidden option marking the saved Flux endpoint as chosen under the correct labels.
	 *
	 * Up to 2.1.0 the Flux endpoint options labelled "EU Single Cluster" and "USA Multi-cluster" saved each other's
	 * endpoint (gh-46). The installer cannot tell which version it updates from, so it sets this option on every install
	 * and update. Its form default is 0: options without it, or with 0, were saved by an affected version.
	 *
	 * @var   string
	 * @since 3.0.0
	 */
	private const FLUX_FIXED_PARAM = 'image_flux_endpoint_fixed';

	/**
	 * The Flux endpoints whose labels were swapped up to 2.1.0, as saved endpoint => the endpoint its label named.
	 *
	 * @var   array<string, string>
	 * @since 3.0.0
	 */
	private const SWAPPED_FLUX_ENDPOINTS = [
		'api.us.bfl.ai'  => 'api.eu1.bfl.ai',
		'api.eu1.bfl.ai' => 'api.us.bfl.ai',
	];

	/**
	 * Folders of earlier versions which this version no longer has, relative to the plugin's folder.
	 *
	 * Joomla does not remove them on update. The Imagen image service was removed in 3.0.0 (gh-46).
	 *
	 * @var   string[]
	 * @since 3.0.0
	 */
	private const OBSOLETE_FOLDERS = [
		'src/Library/ImageService/Imagen',
	];

	/**
	 * Runs before installation, update, or uninstallation of the plugin.
	 *
	 * @param   string            $type    Installation type: install, update, discover_install, or uninstall.
	 * @param   InstallerAdapter  $parent  The parent installer adapter.
	 *
	 * @return  boolean  False to abort the installation.
	 * @since   2.0.2
	 */
	public function preflight(string $type, InstallerAdapter $parent): bool
	{
		// Never block the removal of an already installed plugin.
		if ($type === 'uninstall')
		{
			return true;
		}

		if (version_compare(PHP_VERSION, $this->minimumPhp, 'lt'))
		{
			$this->enqueueMessage(
				sprintf(
					'AITiny requires PHP %s or later. You are currently using PHP %s. Please ask your host to upgrade PHP.',
					$this->minimumPhp,
					PHP_VERSION
				)
			);

			return false;
		}

		// Note: $maximumPhp holds the first PHP version which is NOT supported, hence the 'ge' comparison.
		if (!empty($this->maximumPhp) && version_compare(PHP_VERSION, $this->maximumPhp, 'ge'))
		{
			$this->enqueueMessage(
				sprintf(
					'AITiny supports PHP versions lower than %s. You are currently using PHP %s which has not been tested with it. The installation cannot proceed.',
					$this->maximumPhp,
					PHP_VERSION
				)
			);

			return false;
		}

		if (version_compare(JVERSION, $this->minimumJoomla, 'lt'))
		{
			$this->enqueueMessage(
				sprintf(
					'AITiny requires Joomla! %s or later. You are currently using Joomla! %s. Please update Joomla! before installing this plugin.',
					$this->minimumJoomla,
					JVERSION
				)
			);

			return false;
		}

		// Note: $maximumJoomla holds the first Joomla! version which is NOT supported, hence the 'ge' comparison.
		if (!empty($this->maximumJoomla) && version_compare(JVERSION, $this->maximumJoomla, 'ge'))
		{
			$this->enqueueMessage(
				sprintf(
					'AITiny supports Joomla! versions lower than %s. Your site is using Joomla! %s which has not been tested with it. The installation cannot proceed.',
					$this->maximumJoomla,
					JVERSION
				)
			);

			return false;
		}

		return true;
	}

	/**
	 * Runs after installation, update, or uninstallation of the plugin.
	 *
	 * @param   string            $type    Installation type: install, update, discover_install, or uninstall.
	 * @param   InstallerAdapter  $parent  The parent installer adapter.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	public function postflight(string $type, InstallerAdapter $parent): void
	{
		if (!in_array($type, ['install', 'discover_install', 'update'], true))
		{
			return;
		}

		if ($type === 'update')
		{
			try
			{
				$this->removeObsoleteFolders(JPATH_PLUGINS . '/system/aitiny');
			}
			catch (Throwable $e)
			{
				// Leftover files are not used by this version; failing to remove them must not abort the update.
			}
		}

		/**
		 * A failed migration must not abort the update. The plugin still reads the old option names and values, so the
		 * saved options keep working until they are saved again. A new install only gets the Flux endpoint marker.
		 */
		try
		{
			$this->migrateSavedParams();
		}
		catch (Throwable $e)
		{
			$this->enqueueMessage(
				'AITiny could not update its saved options. Please review the Model and Maximum completion tokens of each action, and the Image service and model, in the plugin options, and save them.',
				'warning'
			);
		}
	}

	/**
	 * Applies the option migrations (migrateParams, migrateFluxEndpoint) to the plugin's saved options in the database.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function migrateSavedParams(): void
	{
		/** @var \Joomla\Database\DatabaseDriver $db */
		$db      = Factory::getContainer()->get(DatabaseInterface::class);
		$extType = 'plugin';
		$folder  = 'system';
		$element = 'aitiny';
		$query   = $db->createQuery()
			->select($db->quoteName(['extension_id', 'params']))
			->from($db->quoteName('#__extensions'))
			->where(
				[
					$db->quoteName('type') . ' = :type',
					$db->quoteName('folder') . ' = :folder',
					$db->quoteName('element') . ' = :element',
				]
			)
			->bind(':type', $extType, ParameterType::STRING)
			->bind(':folder', $folder, ParameterType::STRING)
			->bind(':element', $element, ParameterType::STRING);
		$row     = $db->setQuery($query)->loadObject();

		if (empty($row))
		{
			return;
		}

		$params = json_decode($row->params ?: '{}', true);

		if (!is_array($params))
		{
			return;
		}

		$migrated = $this->migrateFluxEndpoint($this->migrateParams($params));

		if ($migrated === $params)
		{
			return;
		}

		$json  = json_encode($migrated);
		$id    = (int) $row->extension_id;
		$query = $db->createQuery()
			->update($db->quoteName('#__extensions'))
			->set($db->quoteName('params') . ' = :params')
			->where($db->quoteName('extension_id') . ' = :id')
			->bind(':params', $json, ParameterType::STRING)
			->bind(':id', $id, ParameterType::INTEGER);

		$db->setQuery($query)->execute();
	}

	/**
	 * Renames the options listed in RENAMED_PARAMS, and replaces the option values listed in RENAMED_VALUES and, for
	 * Perplexity, PERPLEXITY_MODELS. From the dates in SCHEDULED_RENAMED_VALUES and SCHEDULED_TEXT_MODELS onwards, the
	 * listed models are replaced too.
	 *
	 * A value already saved under the new name wins over the old one. Running it again changes nothing.
	 *
	 * @param   array        $params  The plugin options, as decoded from the database.
	 * @param   string|null  $today   The current date, YYYY-MM-DD. Injected by the unit tests; defaults to today.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function migrateParams(array $params, ?string $today = null): array
	{
		$today ??= date('Y-m-d');

		foreach (self::RENAMED_PARAMS as $oldName => $newName)
		{
			if (!array_key_exists($oldName, $params))
			{
				continue;
			}

			if (!isset($params[$newName]) || $params[$newName] === '')
			{
				$params[$newName] = $params[$oldName];
			}

			unset($params[$oldName]);
		}

		foreach (self::RENAMED_VALUES as $name => $replacements)
		{
			$value = $params[$name] ?? null;

			if (is_string($value) && isset($replacements[$value]))
			{
				$params[$name] = $replacements[$value];
			}
		}

		foreach (self::SCHEDULED_RENAMED_VALUES as $name => $replacements)
		{
			$value = $params[$name] ?? null;

			if (!is_string($value) || !isset($replacements[$value]) || $today < $replacements[$value][1])
			{
				continue;
			}

			$params[$name] = $replacements[$value][0];
		}

		if (in_array($params['service'] ?? null, ['OpenAI', 'Custom'], true))
		{
			$params = $this->migrateScheduledTextModels($params, $today);
		}

		if (($params['service'] ?? null) === 'Perplexity')
		{
			$params = $this->migratePerplexityModels($params);
		}

		return $params;
	}

	/**
	 * Replaces the text models listed in SCHEDULED_TEXT_MODELS in every text model option, once their migration date
	 * has passed.
	 *
	 * @param   array   $params  The plugin options, as decoded from the database.
	 * @param   string  $today   The current date, YYYY-MM-DD.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function migrateScheduledTextModels(array $params, string $today): array
	{
		$replace = fn($value) => is_string($value)
			&& isset(self::SCHEDULED_TEXT_MODELS[$value])
			&& $today >= self::SCHEDULED_TEXT_MODELS[$value][1]
			? self::SCHEDULED_TEXT_MODELS[$value][0]
			: $value;

		foreach (self::MODEL_PARAMS as $name)
		{
			if (array_key_exists($name, $params))
			{
				$params[$name] = $replace($params[$name]);
			}
		}

		foreach (is_array($params['customactions'] ?? null) ? $params['customactions'] : [] as $key => $action)
		{
			if (is_array($action) && array_key_exists('model', $action))
			{
				$params['customactions'][$key]['model'] = $replace($action['model']);
			}
		}

		return $params;
	}

	/**
	 * Corrects a Flux endpoint chosen under the labels swapped up to 2.1.0, then marks the options as corrected.
	 *
	 * Running it again changes nothing.
	 *
	 * @param   array  $params  The plugin options, as decoded from the database.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function migrateFluxEndpoint(array $params): array
	{
		if ((int) ($params[self::FLUX_FIXED_PARAM] ?? 0) === 1)
		{
			return $params;
		}

		$endpoint = $params['image_flux_endpoint'] ?? null;

		if (is_string($endpoint) && isset(self::SWAPPED_FLUX_ENDPOINTS[$endpoint]))
		{
			$params['image_flux_endpoint'] = self::SWAPPED_FLUX_ENDPOINTS[$endpoint];
		}

		$params[self::FLUX_FIXED_PARAM] = '1';

		return $params;
	}

	/**
	 * Deletes the folders listed in OBSOLETE_FOLDERS, with everything in them.
	 *
	 * @param   string  $pluginRoot  The plugin's folder.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function removeObsoleteFolders(string $pluginRoot): void
	{
		foreach (self::OBSOLETE_FOLDERS as $folder)
		{
			$path = rtrim($pluginRoot, '/') . '/' . $folder;

			if (!is_dir($path) || is_link($path))
			{
				continue;
			}

			$items = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);

			foreach ($items as $item)
			{
				$item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
			}

			@rmdir($path);
		}
	}

	/**
	 * Replaces the Perplexity Sonar models in every text model option with their Agent API effort levels.
	 *
	 * @param   array  $params  The plugin options, as decoded from the database.
	 *
	 * @return  array
	 * @since   3.0.0
	 */
	private function migratePerplexityModels(array $params): array
	{
		$replace = fn($value) => is_string($value) ? (self::PERPLEXITY_MODELS[$value] ?? $value) : $value;

		foreach (self::MODEL_PARAMS as $name)
		{
			if (array_key_exists($name, $params))
			{
				$params[$name] = $replace($params[$name]);
			}
		}

		foreach (is_array($params['customactions'] ?? null) ? $params['customactions'] : [] as $key => $action)
		{
			if (is_array($action) && array_key_exists('model', $action))
			{
				$params['customactions'][$key]['model'] = $replace($action['model']);
			}
		}

		return $params;
	}

	/**
	 * Displays a message to the user, if there is an application to display it with.
	 *
	 * @param   string  $message  The message to display.
	 * @param   string  $type     The message type: error, warning, notice, or message.
	 *
	 * @return  void
	 * @since   2.0.2
	 */
	private function enqueueMessage(string $message, string $type = 'error'): void
	{
		try
		{
			$app = Factory::getApplication();
		}
		catch (Throwable $e)
		{
			$app = null;
		}

		if ($app instanceof CMSApplicationInterface)
		{
			$app->enqueueMessage($message, $type);

			return;
		}

		echo $message . "\n";
	}
}
