<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\AITiny\Administrator\Service\Html;

defined('_JEXEC') || die;

use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\DatabaseInterface;

/**
 * HTML Helper service for AITiny
 *
 * @since  1.0.0
 */
final class AITiny implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * Public constructor
	 *
	 * @param   DatabaseInterface  $db  The application's database driver object
	 *
	 * @since   1.0.0
	 */
	public function __construct(DatabaseInterface $db)
	{
		$this->setDatabase($db);
	}
}