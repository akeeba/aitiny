<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\Helper\PluginAccessLevel;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Throwable;

/**
 * Warns on AITiny's options page when the plugin's own Access (in the sidebar) is not Public.
 *
 * Reads the stored Access from the database, not from the form: the warning is about what is saved. Renders nothing at
 * all when the Access is Public, or cannot be read. The backend notice of AccessCheckTrait is not shown on this page.
 *
 * @since 3.0.0
 */
class AIAccessCheckField extends FormField
{
	/**
	 * The form field type.
	 *
	 * @var   string
	 * @since 3.0.0
	 */
	protected $type = 'AIAccessCheck';

	/**
	 * Hide the label when rendering the form field, like a note.
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	protected $hiddenLabel = true;

	/**
	 * Hide the description when rendering the form field.
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	protected $hiddenDescription = true;

	/**
	 * AITiny's stored Access, once read; FALSE before it is read.
	 *
	 * @var   array|null|false
	 * @since 3.0.0
	 */
	private array|null|false $stored = false;

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	public function renderField($options = [])
	{
		if (PluginAccessLevel::isPublic($this->getStoredAccess()['level'] ?? null))
		{
			return '';
		}

		$options['hiddenLabel']       = true;
		$options['hiddenDescription'] = true;

		return parent::renderField($options);
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function getLabel()
	{
		return '';
	}

	/**
	 * @inheritDoc
	 * @since 3.0.0
	 */
	protected function getInput()
	{
		$stored = $this->getStoredAccess();

		if (PluginAccessLevel::isPublic($stored['level'] ?? null))
		{
			return '';
		}

		$levelName = htmlspecialchars(PluginAccessLevel::levelName($stored), ENT_QUOTES, 'UTF-8');
		$message   = Text::sprintf('PLG_SYSTEM_AITINY_ACCESSCHECK_FIELD', '<strong>' . $levelName . '</strong>');
		$why       = Text::_('PLG_SYSTEM_AITINY_ACCESSCHECK_WHY');

		return <<< HTML
<div class="alert alert-warning aitiny-access-check" role="alert">
	<p class="mb-1">$message</p>
	<p class="mb-0">$why</p>
</div>
HTML;
	}

	/**
	 * Reads AITiny's stored Access, once.
	 *
	 * @return  array{level: int, title: string|null}|null  NULL when it cannot be read.
	 * @since   3.0.0
	 */
	private function getStoredAccess(): ?array
	{
		if ($this->stored !== false)
		{
			return $this->stored;
		}

		try
		{
			$this->stored = (new PluginAccessLevel(Factory::getContainer()->get(DatabaseInterface::class)))->read();
		}
		catch (Throwable)
		{
			$this->stored = null;
		}

		return $this->stored;
	}
}
