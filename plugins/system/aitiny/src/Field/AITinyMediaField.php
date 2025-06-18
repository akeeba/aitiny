<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Field;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Field\FieldTrait\AltGenTrait;
use Joomla\CMS\Form\Field\MediaField;

class AITinyMediaField extends MediaField
{
	use AltGenTrait;

	/**
	 * The form field type.
	 *
	 * @var    string
	 * @since  1.6
	 */
	protected $type = 'AITinyMedia';
}