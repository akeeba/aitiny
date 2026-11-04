<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Field\FieldTrait\AltGenTrait;

/**
 * JCE 2's `mediajce` field with AITiny's buttons.
 *
 * @see AITinyMediaJCE3Field for JCE 3.
 */
class AITinyMediaJCEField extends \JFormFieldMediaJce
{
	use AltGenTrait;

	/**
	 * The form field type.
	 *
	 * @var    string
	 * @since  1.6
	 */
	protected $type = 'AITinyMediaJCE';
}