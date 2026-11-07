<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Field\FieldTrait\AltGenTrait;
use Joomla\Plugin\Fields\MediaJce\Field\MediajceField;

/**
 * JCE 3's `mediajce` field with AITiny's buttons.
 *
 * JCE 3 replaced JCE 2's global `JFormFieldMediaJce` class with a namespaced one. Its file declares the namespace as
 * `…\Mediajce\Field`, but the plugin manifest registers `…\MediaJce\` with the autoloader, and the autoloader's prefix
 * match is case-sensitive. The class must therefore be referenced with the manifest's spelling, as JCE does itself.
 *
 * @see AITinyMediaJCEField for JCE 2.
 */
class AITinyMediaJCE3Field extends MediajceField
{
	use AltGenTrait;

	/**
	 * The form field type.
	 *
	 * @var    string
	 * @since  3.0.0
	 */
	protected $type = 'AITinyMediaJCE3';
}
