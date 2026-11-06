<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceFactory;
use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Helper\DefaultConfig;
use Akeeba\Plugin\System\AITiny\Library\Helper\FileUpload;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\Helper\ToneOfVoice;
use Akeeba\Plugin\System\AITiny\Library\Memory\SiteInfo;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ChatPromptBuilder;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarAccess;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\SidecarInput;
use Joomla\CMS\Language\Text;
use RuntimeException;

/**
 * Handles the `sidecarAsk` AJAX task: the Ask tab of the AI overlay.
 *
 * Ops: `send` (store the user's message), `reply` (the AI's reply; streaming like the `proxy` task, or JSON),
 * `saveReply` (store a streamed reply), `title`, `options`, `setOptions`. See the design spec §11.
 *
 * @since 2.2.0
 */
class SidecarAsk extends AbstractHandler implements AjaxHandlerInterface
{
	use SidecarHandlerTrait;

	/**
	 * The ops of this task.
	 *
	 * @since 2.2.0
	 */
	private const OPS = ['send', 'reply', 'saveReply', 'title', 'options', 'setOptions'];

	/**
	 * The current user's access decisions.
	 *
	 * @var   SidecarAccess
	 * @since 2.2.0
	 */
	private SidecarAccess $access;

	/**
	 * @inheritDoc
	 * @since 2.2.0
	 */
	public function handle(): mixed
	{
		$this->access = $this->guard(fn(SidecarAccess $access) => $access->canUseOverlay() && $access->canAsk());
		$op           = $this->getOp(self::OPS);

		Logger::info('Handling AJAX method: sidecarAsk, op ' . $op);

		try
		{
			return match ($op)
			{
				'send'       => $this->send(),
				'reply'      => $this->reply(),
				'saveReply'  => $this->saveReply(),
				'title'      => $this->title(),
				'options'    => $this->options(),
				'setOptions' => $this->setOptions(),
			};
		}
		catch (\InvalidArgumentException)
		{
			$this->badRequest();
		}
	}

	/**
	 * Stores the user's message, creating the conversation when its ID is 0.
	 *
	 * @return  array{conversation_id: int, message_id: int}
	 * @since   2.2.0
	 */
	private function send(): array
	{
		$this->requireSaving();

		$input          = $this->getApplication()->getInput()->post;
		$conversationId = $input->getInt('conversation_id', 0);
		$message        = SidecarInput::message($input->getRaw('message'));
		$attachments    = SidecarInput::attachmentMetadata($input->getRaw('attachments'));
		$userId         = $this->getUserId();
		$repository     = $this->getSidecarPlugin()->getConversationRepository();

		if ($conversationId > 0)
		{
			if (!$repository->get($conversationId, $userId))
			{
				$this->notFound();
			}
		}
		else
		{
			$options = array_filter(
				[
					'model' => SidecarInput::model($input->getRaw('model')),
					'tone'  => SidecarInput::tone($input->getRaw('tone'), $this->toneKeys()),
				]
			);

			$conversationId = $repository->create(
				$userId, Text::_('PLG_SYSTEM_AITINY_SIDECAR_NEW_CONVERSATION'), $options
			);

			$params = $this->getPluginParams();

			$repository->enforceRetention(
				$userId,
				max(0, (int) $params->get('conversations_max_per_user', 100)),
				max(0, (int) $params->get('conversations_max_total', 0))
			);

			// Retention evicts the oldest conversations; the new one is the newest, unless every limit is tiny.
			if (!$repository->get($conversationId, $userId))
			{
				$this->notFound();
			}

			self::setCurrentConversation($this->getSession(), $conversationId);
		}

		try
		{
			$messageId = $repository->addMessage($conversationId, $userId, 'user', $message, $attachments);
		}
		catch (RuntimeException $e)
		{
			if ($e->getCode() === 404)
			{
				$this->notFound();
			}

			throw $e;
		}

		return ['conversation_id' => $conversationId, 'message_id' => $messageId];
	}

	/**
	 * Gets the AI's reply.
	 *
	 * Streaming (the plugin's Stream option): the service's SSE stream is proxied exactly like the `proxy` task, and
	 * the application closes; the client stores the reply with `saveReply`. Otherwise, returns the reply, stored when
	 * the conversation is saved.
	 *
	 * @return  array{reply: string, message_id: int|null}
	 * @since   2.2.0
	 */
	private function reply(): array
	{
		if (function_exists('set_time_limit'))
		{
			@set_time_limit(0);
		}

		if (function_exists('error_reporting'))
		{
			error_reporting(0);
		}

		$input          = $this->getApplication()->getInput()->post;
		$conversationId = $input->getInt('conversation_id', 0);
		$userId         = $this->getUserId();
		$repository     = $this->getSidecarPlugin()->getConversationRepository();
		$savedOptions   = [];
		$images         = [];

		if ($conversationId > 0)
		{
			$this->requireSaving();

			$conversation = $repository->get($conversationId, $userId);

			if (!$conversation)
			{
				$this->notFound();
			}

			$savedOptions        = $conversation->options;
			[$history, $message] = SidecarInput::splitStoredMessages($repository->messages($conversationId, $userId));
		}
		else
		{
			$history = SidecarInput::context($input->getRaw('context'));
			$message = $input->getRaw('message');

			// The editor's AI client (media/src/api.js) sends the message as prompt[].
			if ($message === null)
			{
				[$message, $images] = SidecarInput::splitPrompt($input->getRaw('prompt'));
			}

			$message = SidecarInput::message($message);
		}

		$model = SidecarInput::model($input->getRaw('model')) ?: SidecarInput::model($savedOptions['model'] ?? null);
		$tone  = SidecarInput::tone($input->getRaw('tone'), $this->toneKeys())
			?: $this->savedTone($savedOptions['tone'] ?? null);

		$service = $this->getService();
		$images  = array_merge($images, $this->getImages($service));

		// Memory file and site information.
		$memory   = null;
		$siteInfo = null;

		if ($this->access->useMemory())
		{
			$memoryRepository = $this->getSidecarPlugin()->getMemoryRepository();
			$memory           = $memoryRepository->current($userId)?->content;

			if ($memory === null)
			{
				$memory = $this->makeMemorySeed();

				$memoryRepository->save($userId, $memory, 'seed');
			}

			if ($this->access->sendSiteInfo())
			{
				$siteInfo = SiteInfo::describe($this->getSidecarPlugin()->getDatabase());
			}
		}

		// Attachments: the same flow as the `generate` and `proxy` tasks.
		$attachmentsInput = $this->getApplication()->getInput()->files->get('attachments', []);
		$attachments      = [];
		$embedded         = [];

		try
		{
			if (!empty($attachmentsInput))
			{
				$supportedMimeTypes = $service->getSupportedAttachmentMimeTypes();

				if (empty($supportedMimeTypes))
				{
					throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'), 403);
				}

				$attachments = FileUpload::handleUploadedFiles($attachmentsInput, $supportedMimeTypes);
				$embedded    = FileUpload::embedFilesAsDataUris($attachments);

				unset($attachmentsInput);

				// Temp files are no longer needed once embedded; clean up before the AI invocation.
				FileUpload::cleanupTempFiles($attachments);
				$attachments = [];
			}

			[$config, $prompt] = (new ChatPromptBuilder())->build(
				UseCaseConfiguration::fromPlugin('custom', $this->getPluginParams()),
				$tone === '' ? null : (ToneOfVoice::getPrompt($tone) ?? ''),
				$memory,
				$siteInfo,
				$history,
				$message,
				$images,
				$embedded,
				$model
			);

			// The prompt now holds the only references to the (potentially large) embedded data.
			unset($embedded, $images);

			if ($this->getPluginParams()->get('stream', 0) == 1)
			{
				Logger::info('Sending the AI overlay chat request and proxying the streaming results');

				// This never returns; it will close the application.
				$service->proxyChatCompletion($config, $prompt);
			}

			Logger::info('Sending the AI overlay chat request');

			$reply = $service->getChatCompletion($config, $prompt);
		}
		catch (\InvalidArgumentException $e)
		{
			throw $e;
		}
		catch (\Throwable $e)
		{
			// Never the message: the provider's error can quote the request, or part of the API key.
			Logger::critical(sprintf('AI overlay chat completion failed (%s #%d)', get_class($e), $e->getCode()));
			Logger::debug($e->getFile() . ':' . $e->getLine());

			throw $e;
		}
		finally
		{
			FileUpload::cleanupTempFiles($attachments);
		}

		$messageId = null;

		if ($conversationId > 0)
		{
			$messageId = $repository->addMessage($conversationId, $userId, 'assistant', $reply);
		}

		return ['reply' => $reply, 'message_id' => $messageId];
	}

	/**
	 * Stores a streamed reply. The conversation's newest message must be the user's.
	 *
	 * @return  array{message_id: int}
	 * @since   2.2.0
	 */
	private function saveReply(): array
	{
		$this->requireSaving();

		$input          = $this->getApplication()->getInput()->post;
		$conversationId = $input->getInt('conversation_id', 0);
		$content        = SidecarInput::message($input->getRaw('content'));
		$userId         = $this->getUserId();
		$repository     = $this->getSidecarPlugin()->getConversationRepository();

		if (!$repository->get($conversationId, $userId))
		{
			$this->notFound();
		}

		if ($repository->lastMessage($conversationId, $userId)?->role !== 'user')
		{
			$this->badRequest();
		}

		return ['message_id' => $repository->addMessage($conversationId, $userId, 'assistant', $content)];
	}

	/**
	 * Generates a title: of a saved conversation (which it renames), or of a message.
	 *
	 * @return  array{title: string}
	 * @since   2.2.0
	 */
	private function title(): array
	{
		$input          = $this->getApplication()->getInput()->post;
		$conversationId = $input->getInt('conversation_id', 0);
		$userId         = $this->getUserId();
		$repository     = $this->getSidecarPlugin()->getConversationRepository();
		$model          = SidecarInput::model($input->getRaw('model'));

		if ($conversationId > 0)
		{
			$this->requireSaving();

			$conversation = $repository->get($conversationId, $userId);

			if (!$conversation)
			{
				$this->notFound();
			}

			$model    = $model ?: SidecarInput::model($conversation->options['model'] ?? null);
			$messages = $repository->messages($conversationId, $userId);
		}
		else
		{
			$messages = [['role' => 'user', 'content' => SidecarInput::message($input->getRaw('message'))]];
			$reply    = $input->getRaw('reply');

			if (is_string($reply) && trim($reply) !== '')
			{
				$messages[] = ['role' => 'assistant', 'content' => $reply];
			}
		}

		[$config, $prompt] = (new ChatPromptBuilder())->buildTitle(
			UseCaseConfiguration::fromPlugin('custom', $this->getPluginParams()), $messages, $model
		);

		try
		{
			$title = SidecarInput::generatedTitle($this->getService()->getChatCompletion($config, $prompt));
		}
		catch (\Throwable $e)
		{
			Logger::warning(sprintf('AI overlay title generation failed (%s #%d)', get_class($e), $e->getCode()));

			$title = '';
		}

		if ($title === '')
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_TITLE'), 500);
		}

		if ($conversationId > 0)
		{
			$repository->rename($conversationId, $userId, $title);

			$title = $repository->get($conversationId, $userId)?->title ?? $title;
		}

		return ['title' => $title];
	}

	/**
	 * Returns the choices of the Options panel.
	 *
	 * @return  array{models: string[], tones: array<string, string>, defaultModel: string, defaultTone: string}
	 * @since   2.2.0
	 */
	private function options(): array
	{
		$params = $this->getPluginParams();
		$models = [];

		try
		{
			foreach ($this->getService()->getModels() as $model)
			{
				if (is_string($model) && $model !== '')
				{
					$models[] = $model;
				}
			}
		}
		catch (\Throwable $e)
		{
			Logger::warning(sprintf('AI overlay: fetching the models failed (%s #%d)', get_class($e), $e->getCode()));

			$models = [];
		}

		$useCase      = UseCaseConfiguration::fromPlugin('custom', $params);
		$defaultModel = (string) ($useCase->model ?: $params->get('model', ''));
		$defaultTone  = (string) $params->get('custom_tone', $params->get('tone', DefaultConfig::tone()));

		return [
			'models'       => array_values(array_unique($models)),
			'tones'        => $this->tones(),
			'defaultModel' => $defaultModel,
			'defaultTone'  => array_key_exists($defaultTone, $this->tones()) ? $defaultTone : '',
		];
	}

	/**
	 * Saves the model and tone of voice of a saved conversation. Empty values mean the defaults.
	 *
	 * @return  object  An empty object.
	 * @since   2.2.0
	 */
	private function setOptions(): object
	{
		$this->requireSaving();

		$input          = $this->getApplication()->getInput()->post;
		$conversationId = $input->getInt('conversation_id', 0);
		$options        = array_filter(
			[
				'model' => SidecarInput::model($input->getRaw('model')),
				'tone'  => SidecarInput::tone($input->getRaw('tone'), $this->toneKeys()),
			]
		);

		if (!$this->getSidecarPlugin()->getConversationRepository()->setOptions(
			$conversationId, $this->getUserId(), $options
		))
		{
			$this->notFound();
		}

		return new \stdClass();
	}

	/**
	 * Fails with HTTP 403 unless the user's conversations are saved.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function requireSaving(): void
	{
		if (!$this->access->saveConversations())
		{
			$this->forbidden();
		}
	}

	/**
	 * Returns the main AI service.
	 *
	 * @return  AIServiceInterface
	 * @since   2.2.0
	 */
	private function getService(): AIServiceInterface
	{
		$params = $this->getPluginParams();

		return (new AIServiceFactory())->get(
			$params->get('service', 'openai'), AIServiceConfiguration::fromPlugin($params)
		);
	}

	/**
	 * Returns the validated images of the request (`images[]`, data URIs), re-encoded.
	 *
	 * @param   AIServiceInterface  $service  The AI service, which must accept the images' types.
	 *
	 * @return  string[]  Data URIs.
	 * @since   2.2.0
	 */
	private function getImages(AIServiceInterface $service): array
	{
		$raw = $this->getApplication()->getInput()->post->getRaw('images', []);
		$raw = is_array($raw) ? array_values($raw) : [$raw];
		$raw = array_filter($raw, fn($image) => is_string($image) && $image !== '');

		if (empty($raw))
		{
			return [];
		}

		if (count($raw) > SidecarInput::MAX_IMAGES)
		{
			throw new RuntimeException(
				Text::sprintf('PLG_SYSTEM_AITINY_SIDECAR_ERR_TOO_MANY_IMAGES', SidecarInput::MAX_IMAGES), 400
			);
		}

		$supported = array_map('strtolower', $service->getSupportedAttachmentMimeTypes());
		$images    = [];

		foreach ($raw as $dataUri)
		{
			try
			{
				$blob = ImageOperations::validateDataUriImage($dataUri);
			}
			catch (RuntimeException)
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_ERR_INVALID_IMAGE'), 400);
			}

			$mime = strtolower(trim(explode(';', substr($dataUri, 5), 2)[0]));
			$mime = $mime === 'image/jpg' ? 'image/jpeg' : $mime;

			if (!in_array($mime, $supported, true))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_ERR_ATTACHMENT_NOT_SUPPORTED'), 403);
			}

			$images[] = 'data:' . $mime . ';base64,' . base64_encode($blob);

			unset($blob);
		}

		return $images;
	}

	/**
	 * Returns a tone of voice saved in a conversation's options, when it is still a known one.
	 *
	 * @param   mixed  $tone  The saved value.
	 *
	 * @return  string  Empty for none.
	 * @since   2.2.0
	 */
	private function savedTone(mixed $tone): string
	{
		return is_string($tone) && in_array($tone, $this->toneKeys(), true) ? $tone : '';
	}

	/**
	 * Returns the tones of voice the user can choose, as key => translated label.
	 *
	 * "Unchanged" is left out: it keeps the tone of a document, and a conversation has none.
	 *
	 * @return  array<string, string>
	 * @since   2.2.0
	 */
	private function tones(): array
	{
		$tones = ToneOfVoice::getVoicesOptions();

		unset($tones['unchanged']);

		return $tones;
	}

	/**
	 * Returns the keys of the tones of voice the user can choose.
	 *
	 * @return  string[]
	 * @since   2.2.0
	 */
	private function toneKeys(): array
	{
		return array_map('strval', array_keys($this->tones()));
	}
}
