<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2025 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\AITypes\Messages;

\defined('_JEXEC') || die;

/**
 * The Role of a chat completion message.
 *
 * @since  1.0.0
 * @link   https://platform.openai.com/docs/api-reference/chat/create
 */
enum RoleEnum: string
{
	/**
	 * Developer-provided instructions that the model should follow, regardless of messages sent by the user.
	 *
	 * With OpenAI's o1 models and newer, `developer` messages replace the previous `system` messages.
	 *
	 * @since 1.0.0
	 */
	case DEVELOPER = 'developer';

	/**
	 * Developer-provided instructions that the model should follow, regardless of messages sent by the user.
	 *
	 * With OpenAI's o1 models and newer, use `developer` messages for this purpose instead.
	 *
	 * @since 1.0.0
	 */
	case SYSTEM = 'system';

	/**
	 * Messages sent by an end user, containing prompts or additional context information.
	 *
	 * @since 1.0.0
	 */
	case USER = 'user';

	/**
	 * Messages sent by the model in response to user messages.
	 *
	 * @since 1.0.0
	 */
	case ASSISTANT = 'assistant';

	/**
	 * Response provided by an external tool called by the model.
	 *
	 * @since 1.0.0
	 */
	case TOOL = 'tool';

	/**
	 * Function message.
	 *
	 * @deprecated
	 * @since 1.0.0
	 */
	case FUNCTION = 'function';
}
