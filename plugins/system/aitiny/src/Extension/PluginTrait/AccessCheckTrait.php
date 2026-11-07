<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\PluginAccessLevel;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Throwable;

/**
 * Warns in the backend when AITiny's own plugin Access is not Public.
 *
 * With any other Access, Joomla does not load AITiny for guests, and the CLI, Scheduled Tasks and the Joomla API load
 * plugins as a guest: AITiny's CLI commands, Dream, its API endpoints and the clean-up of users deleted from the CLI
 * silently stop working. See PluginAccessLevel.
 *
 * @since 3.0.0
 */
trait AccessCheckTrait
{
	/**
	 * Has this request already decided about the notice?
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	private bool $hasCheckedPluginAccess = false;

	/**
	 * Enqueues a warning on backend HTML pages when AITiny's Access is not Public.
	 *
	 * Shown to users who can use any AITiny feature, or can edit plugins; the latter also get a button which sets the
	 * Access to Public. Not on AITiny's own plugin edit page, where the AIAccessCheck field shows the warning. The
	 * stored Access is read at most once per request, and only for a user who could see the notice.
	 *
	 * Called from onBeforeRender. Never throws.
	 *
	 * @return  void
	 * @since   3.0.0
	 */
	private function warnAboutPluginAccess(): void
	{
		if ($this->hasCheckedPluginAccess)
		{
			return;
		}

		$this->hasCheckedPluginAccess = true;

		try
		{
			// Backend, HTML document, not tmpl=component, a logged-in user: the same pages as the AI overlay.
			if (!$this->isSidecarPage())
			{
				return;
			}

			$app      = $this->getApplication();
			$input    = $app->getInput();
			$plugin   = PluginHelper::getPlugin($this->_type, $this->_name);
			$pluginId = is_object($plugin) ? (int) ($plugin->id ?? 0) : 0;

			if (
				PluginAccessLevel::isOwnEditPage(
					$input->getCmd('option', ''), $input->getCmd('view', ''), $input->getInt('extension_id', 0),
					$pluginId
				)
			)
			{
				return;
			}

			$canEditPlugins = (bool) $app->getIdentity()->authorise('core.edit', 'com_plugins');

			// Cheapest first: the permission check spares the feature checks, and both spare the database query.
			if (!$canEditPlugins && !$this->canUseAnyAITinyFeature())
			{
				return;
			}

			$stored = (new PluginAccessLevel($this->getDatabase()))->read();
			$notice = PluginAccessLevel::noticeFor($stored['level'] ?? null, true, $canEditPlugins);

			if ($notice === null)
			{
				return;
			}

			$this->loadLanguage();

			$app->enqueueMessage($this->getPluginAccessNotice($stored, $notice), 'warning');
		}
		catch (Throwable)
		{
			// A failed check must never break a backend page.
		}
	}

	/**
	 * Can the current user use any of AITiny's features?
	 *
	 * Any of: a built-in action (USE_CASES), alt text, meta generation, image generation, an enabled custom action, or
	 * the AI overlay (ignoring the user's own "Use the AI overlay" preference). Each with the same check as the feature
	 * itself. A feature whose configuration cannot be read counts as unavailable.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	private function canUseAnyAITinyFeature(): bool
	{
		$checks = [];

		foreach ([...self::USE_CASES, 'alt', 'metagen'] as $useCase)
		{
			$checks[] = function () use ($useCase): bool {
				$config = UseCaseConfiguration::fromPlugin($useCase, $this->params);

				return $config->show && $this->isAllowedAccessLevel($config->accessLevel);
			};
		}

		$checks[] = fn(): bool => $this->params->get('image_show', 1)
		                          && $this->isAllowedAccessLevel($this->params->get('image_accesslevel', '6'));
		$checks[] = fn(): bool => !empty($this->getUsableCustomActions());
		$checks[] = fn(): bool => $this->getSidecarAccess()->overlayFeatureAllowed();

		foreach ($checks as $check)
		{
			try
			{
				if ($check())
				{
					return true;
				}
			}
			catch (Throwable)
			{
				// Broken options for this feature: it is not available, but another one may be.
			}
		}

		return false;
	}

	/**
	 * Returns the HTML of the Access warning.
	 *
	 * @param   array{level: int, title: string|null}  $stored  AITiny's stored Access.
	 * @param   string                                 $notice  PluginAccessLevel::NOTICE_FIX or NOTICE_ASK.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	private function getPluginAccessNotice(array $stored, string $notice): string
	{
		$levelName = htmlspecialchars(PluginAccessLevel::levelName($stored), ENT_QUOTES, 'UTF-8');
		$html      = '<p>' . Text::sprintf('PLG_SYSTEM_AITINY_ACCESSCHECK_NOTICE', '<strong>' . $levelName . '</strong>')
		             . ' ' . Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_WHY') . '</p>';

		if ($notice !== PluginAccessLevel::NOTICE_FIX)
		{
			return $html . '<p>' . Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_ASK_ADMIN') . '</p>';
		}

		$url = PluginAccessLevel::fixUrl(Session::getFormToken(), Uri::getInstance()->toString());

		return $html . '<p><a class="btn btn-primary btn-sm" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
		       . Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_BTN_FIX') . '</a></p>';
	}
}
