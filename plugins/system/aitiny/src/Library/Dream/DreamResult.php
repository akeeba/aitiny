<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Dream;

\defined('_JEXEC') || die;

/**
 * The outcome of one Dream step for one user.
 *
 * It never carries the memory file, the messages, or the AI's reply: it may be logged.
 *
 * @since 3.0.0
 */
final class DreamResult
{
	/**
	 * Dream may not process this user's conversations.
	 *
	 * @since 3.0.0
	 */
	public const NOT_ALLOWED = 'not_allowed';

	/**
	 * Another process holds the user's Dream lock.
	 *
	 * @since 3.0.0
	 */
	public const LOCKED = 'locked';

	/**
	 * There were no new messages in idle conversations; no AI call was made.
	 *
	 * @since 3.0.0
	 */
	public const NOTHING = 'nothing';

	/**
	 * The memory file was updated.
	 *
	 * @since 3.0.0
	 */
	public const UPDATED = 'updated';

	/**
	 * The AI made no change to the memory file, and nothing expired.
	 *
	 * @since 3.0.0
	 */
	public const UNCHANGED = 'unchanged';

	/**
	 * The AI's rewrite broke a rule, and was thrown away. Expired lines may still have been dropped.
	 *
	 * @since 3.0.0
	 */
	public const REJECTED = 'rejected';

	/**
	 * The user's memory file changed, their data was deleted, or they may no longer use Dream, while the AI call ran:
	 * the rewrite was thrown away. The picked messages stay marked as processed.
	 *
	 * @since 3.0.0
	 */
	public const DISCARDED = 'discarded';

	/**
	 * The AI call failed.
	 *
	 * @since 3.0.0
	 */
	public const FAILED = 'failed';

	/**
	 * Constructor.
	 *
	 * @param   string  $status    One of the class constants.
	 * @param   int     $messages  How many new messages were picked, and are now marked as processed.
	 * @param   string  $reason    Why a rewrite was rejected, or the call failed. Never content.
	 *
	 * @since   3.0.0
	 */
	public function __construct(
		public string $status,
		public int $messages = 0,
		public string $reason = ''
	)
	{
	}

	/**
	 * Did this step mark any messages as processed?
	 *
	 * A step which did not cannot make progress for this user right now: the caller should move on to another user.
	 *
	 * @return  bool
	 * @since   3.0.0
	 */
	public function madeProgress(): bool
	{
		return $this->messages > 0;
	}

	/**
	 * A summary for log files, without any content.
	 *
	 * @return  string
	 * @since   3.0.0
	 */
	public function __toString(): string
	{
		return sprintf(
			'%s, %d message(s)%s', $this->status, $this->messages, $this->reason === '' ? '' : ' (' . $this->reason . ')'
		);
	}
}
