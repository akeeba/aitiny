<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Library\Dream;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Library\AIService\AIServiceInterface;
use Akeeba\Plugin\System\AITiny\Library\Config\AIServiceConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Config\UseCaseConfiguration;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryDocument;
use Akeeba\Plugin\System\AITiny\Library\Memory\MemoryRepository;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\ConversationRepository;
use Joomla\Registry\Registry;

/**
 * Dream: updates users' memory files from their saved conversations.
 *
 * One step processes one user, with at most one AI call:
 *
 * 1. take the user's Dream lock;
 * 2. pick the new messages (after each conversation's watermark) of the user's conversations which have been idle
 *    for `dream_idle` minutes, up to MESSAGE_BUDGET messages, oldest conversations first;
 * 3. move each conversation's watermark to its newest picked message, BEFORE the AI call: a conversation is never
 *    processed twice, even when the call fails or the process dies;
 * 4. send the memory file and the picked messages, with CONTEXT_MESSAGES earlier messages of each conversation as
 *    context, to the AI with the fixed prompts of `dream.json`. Only the user's own messages may create or confirm
 *    entries; the assistant's replies are context only;
 * 5. keep the rewrite only when it passes MemoryDocument's checks (not empty, within the limit, not drastically
 *    shorter, every untagged line of the user kept word for word); otherwise keep the previous version;
 * 6. tag the lines Dream left untagged, drop expired lines (`dream_expiry` months), enforce the size limit, and save
 *    the result as a new version (source `dream`) when it changed. The save is a compare-and-swap: it only happens
 *    when the user may still use Dream, the picked conversations still exist, and the memory file is still the version
 *    the step read. Otherwise (the user edited, restored or deleted their memory file, or their data was erased, while
 *    the AI call ran) the rewrite is thrown away;
 * 7. release the lock, which records the time of the run.
 *
 * Nothing is kept between steps: the watermarks are the state.
 *
 * @since 2.2.0
 */
final class DreamProcessor
{
	/**
	 * The most new messages one step sends to the AI.
	 *
	 * @since 2.2.0
	 */
	public const MESSAGE_BUDGET = 30;

	/**
	 * How many earlier messages of each conversation are sent as context.
	 *
	 * @since 2.2.0
	 */
	public const CONTEXT_MESSAGES = 2;

	/**
	 * How long a step may hold the user's lock, in seconds, should it never release it.
	 *
	 * Longer than the slowest AI call can take: the AI services wait up to 600 seconds for a reply, and allow PHP 610
	 * (see OpenAIRequest). A lock which expired while its step still runs would let a second step for the same user
	 * start.
	 *
	 * @since 2.2.0
	 */
	public const LOCK_SECONDS = 900;

	/**
	 * The most characters of one user message sent to the AI.
	 *
	 * @since 2.2.0
	 */
	public const USER_MESSAGE_CHARS = 4000;

	/**
	 * The most characters of one assistant reply sent to the AI. Replies are context only, and can be very long.
	 *
	 * @since 2.2.0
	 */
	public const ASSISTANT_MESSAGE_CHARS = 1500;

	/**
	 * The marker which starts a message, or a conversation, in the AI's input.
	 *
	 * @since 2.2.0
	 */
	private const MARKER = '@@@';

	/**
	 * How many users with work nextUser() looks at first; it looks at more when they all have to be skipped.
	 *
	 * @since 2.2.0
	 */
	private const USER_CANDIDATES = 100;

	/**
	 * The most users with work nextUser() looks at.
	 *
	 * @since 2.2.0
	 */
	private const MAX_USER_CANDIDATES = 6400;

	/**
	 * The prompts of dream.json, once loaded.
	 *
	 * @var   array{system: string, user: string}|null
	 * @since 2.2.0
	 */
	private static ?array $prompts = null;

	/**
	 * Returns the current time.
	 *
	 * @var   \Closure
	 * @since 2.2.0
	 */
	private \Closure $clock;

	/**
	 * May Dream process a user's conversations? callable(int $userId): bool
	 *
	 * @var   \Closure
	 * @since 2.2.0
	 */
	private \Closure $canDream;

	/**
	 * Constructor.
	 *
	 * @param   ConversationRepository  $conversations  The conversations store.
	 * @param   MemoryRepository        $memory         The memory files store.
	 * @param   DreamStateRepository    $state          The per-user locks and last run times.
	 * @param   AIServiceInterface      $service        The AI service Dream uses (see createService()).
	 * @param   UseCaseConfiguration    $configuration  Dream's use case (see useCaseConfiguration()); the system
	 *                                                  prompt is always the one of dream.json.
	 * @param   Registry                $params         The plugin options (dream_idle, dream_expiry).
	 * @param   callable                $canDream       callable(int $userId): bool. May Dream process this user's
	 *                                                  conversations (SidecarAccess::useDream() of that user)?
	 * @param   \Closure|null           $clock          Returns the current time as a \DateTimeImmutable; default: now,
	 *                                                  in UTC.
	 *
	 * @since   2.2.0
	 */
	public function __construct(
		private ConversationRepository $conversations,
		private MemoryRepository $memory,
		private DreamStateRepository $state,
		private AIServiceInterface $service,
		private UseCaseConfiguration $configuration,
		private Registry $params,
		callable $canDream,
		?\Closure $clock = null
	)
	{
		$this->canDream = \Closure::fromCallable($canDream);
		$this->clock    = $clock ?? fn() => new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
	}

	/**
	 * Returns the name of the AI service Dream uses: `dream_service`, or the main service when it is empty.
	 *
	 * @param   Registry  $params  The plugin options.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function serviceName(Registry $params): string
	{
		return trim((string) $params->get('dream_service', '')) ?: (trim((string) $params->get('service', '')) ?: 'OpenAI');
	}

	/**
	 * Returns the model Dream uses.
	 *
	 * With the main service (empty `dream_service`): `dream_model`, else the main model, else the Custom tool's model.
	 * With a different service: `dream_model` only, because the main service's models mean nothing to it.
	 *
	 * @param   Registry  $params  The plugin options.
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	public static function model(Registry $params): string
	{
		$model = trim((string) $params->get('dream_model', ''));

		if ($model !== '' || trim((string) $params->get('dream_service', '')) !== '')
		{
			return $model;
		}

		return trim((string) $params->get('model', '')) ?: trim((string) $params->get('custom_model', ''));
	}

	/**
	 * Is Dream's AI service usable?
	 *
	 * A Dream service other than "Same as the main AI service" needs its own model (`dream_model`): the main service's
	 * models mean nothing to it. Without one, Dream does not run for anyone.
	 *
	 * @param   Registry  $params  The plugin options.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	public static function isConfigured(Registry $params): bool
	{
		return trim((string) $params->get('dream_service', '')) === ''
		       || trim((string) $params->get('dream_model', '')) !== '';
	}

	/**
	 * Returns the configuration of the AI service Dream uses.
	 *
	 * Empty `dream_service`: the main service's configuration and key, with Dream's model. Otherwise `dream_apikey`,
	 * `dream_endpoint` (Custom only) and `dream_model`; the token limit, temperature and top_p are the main ones.
	 *
	 * @param   Registry  $params  The plugin options.
	 *
	 * @return  AIServiceConfiguration
	 * @since   2.2.0
	 */
	public static function serviceConfiguration(Registry $params): AIServiceConfiguration
	{
		$service = trim((string) $params->get('dream_service', ''));

		if ($service === '')
		{
			$options          = AIServiceConfiguration::fromPlugin($params)->toArray();
			$options['model'] = self::model($params);

			return new AIServiceConfiguration($options);
		}

		return new AIServiceConfiguration(
			[
				'endpoint'              => strtolower($service) === 'custom' ? $params->get('dream_endpoint', '') : null,
				'apiKey'                => $params->get('dream_apikey', ''),
				'systemPrompt'          => '',
				'model'                 => self::model($params),
				'max_completion_tokens' => $params->get('max_completion_tokens', null),
				'temperature'           => $params->get('temperature', null),
				'top_p'                 => $params->get('top_p', null),
				'try_start'             => false,
			]
		);
	}

	/**
	 * Returns Dream's use case configuration: Dream's model, no tone, the main temperature and top_p.
	 *
	 * The system prompt is set by step(), from dream.json.
	 *
	 * @param   Registry  $params  The plugin options.
	 *
	 * @return  UseCaseConfiguration
	 * @since   2.2.0
	 */
	public static function useCaseConfiguration(Registry $params): UseCaseConfiguration
	{
		return new UseCaseConfiguration(
			[
				'show'                  => true,
				'model'                 => self::model($params),
				'systemPrompt'          => '',
				'overrideSystem'        => true,
				'tonePrompt'            => null,
				'max_completion_tokens' => null,
				'temperature'           => $params->get('temperature', null),
				'top_p'                 => $params->get('top_p', null),
				'accessLevel'           => null,
			]
		);
	}

	/**
	 * Runs one Dream step for a user: at most one AI call.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  DreamResult
	 * @throws  \RuntimeException  On database errors; the lock is released.
	 * @since   2.2.0
	 */
	public function step(int $userId): DreamResult
	{
		if ($userId <= 0 || !self::isConfigured($this->params) || !($this->canDream)($userId))
		{
			return new DreamResult(DreamResult::NOT_ALLOWED);
		}

		if (!$this->state->acquireLock($userId, self::LOCK_SECONDS))
		{
			return new DreamResult(DreamResult::LOCKED);
		}

		try
		{
			return $this->process($userId);
		}
		finally
		{
			$this->state->release($userId);
		}
	}

	/**
	 * Returns a user whose conversations Dream may process now.
	 *
	 * That is a user with new messages in idle conversations, who may use Dream, and whose lock is free. The user with
	 * the oldest such conversation comes first.
	 *
	 * @param   int[]  $skip  Users to pass over, e.g. those for whom a step made no progress.
	 *
	 * @return  int|null  NULL when there is no work left.
	 * @since   2.2.0
	 */
	public function nextUser(array $skip = []): ?int
	{
		if (!self::isConfigured($this->params))
		{
			return null;
		}

		$idleBefore = $this->idleBefore($this->now());
		$rejected   = array_fill_keys(array_map('intval', $skip), true);

		for ($limit = self::USER_CANDIDATES; ; $limit *= 4)
		{
			$users = $this->conversations->usersWithDirtyConversations($idleBefore, $limit);

			foreach ($users as $userId)
			{
				if (isset($rejected[$userId]))
				{
					continue;
				}

				if ($this->state->isLocked($userId) || !($this->canDream)($userId))
				{
					$rejected[$userId] = true;

					continue;
				}

				return $userId;
			}

			if (count($users) < $limit || $limit >= self::MAX_USER_CANDIDATES)
			{
				return null;
			}
		}
	}

	/**
	 * Runs the step of a user whose lock is held.
	 *
	 * @param   int  $userId  The user.
	 *
	 * @return  DreamResult
	 * @since   2.2.0
	 */
	private function process(int $userId): DreamResult
	{
		$now    = $this->now();
		$picked = $this->pick($userId, $now);

		if ($picked === [])
		{
			return new DreamResult(DreamResult::NOTHING);
		}

		// Mark the messages as processed BEFORE the AI call. Whatever happens next, they are never sent again.
		$count = 0;

		foreach ($picked as $item)
		{
			$count += count($item['messages']);

			$this->conversations->setWatermark($item['conversation']->id, end($item['messages'])->id);
		}

		// The version the rewrite is based on: it is saved only if this is still the current version (see save()).
		$original = $this->memory->current($userId);
		$previous = MemoryDocument::normalise((string) ($original?->content ?? ''));
		$month    = MemoryDocument::monthTag($now);
		$prompts  = self::prompts();
		$options  = $this->configuration->toArray();

		$options['systemPrompt']   = strtr($prompts['system'], ['{{MONTH}}' => $month]);
		$options['overrideSystem'] = true;
		$options['tonePrompt']     = null;

		$userPrompt = strtr(
			$prompts['user'],
			[
				'{{MONTH}}'         => $month,
				'{{MEMORY}}'        => $previous === '' ? '(none yet)' : $previous,
				'{{CONVERSATIONS}}' => $this->formatExcerpts($picked),
			]
		);

		try
		{
			$reply = $this->service->getChatCompletion(new UseCaseConfiguration($options), $userPrompt);
		}
		catch (\Throwable $e)
		{
			// The exception's message may quote the request; name its type only.
			return new DreamResult(DreamResult::FAILED, $count, get_class($e) . ' #' . $e->getCode());
		}

		$rewrite = $this->unwrap($reply);
		$reason  = '';

		if (!MemoryDocument::validateRewrite($previous, $rewrite))
		{
			$reason = 'empty, too long, or too short';
		}
		elseif (!MemoryDocument::untaggedLinesPreserved($previous, $rewrite))
		{
			$reason = "the user's own lines were changed";
		}

		$result = $previous;

		if ($reason === '')
		{
			$result = MemoryDocument::tagNewUntaggedLines($previous, $rewrite, $now);
			$result = MemoryDocument::clampFutureTags($result, $now);
		}

		$result = MemoryDocument::pruneExpired($result, $now, $this->expiryMonths());
		$result = MemoryDocument::enforceCap($result);

		$changed = $result !== '' && $result !== $previous;

		if ($changed && !$this->save($userId, $original?->id, $picked, $result))
		{
			return new DreamResult(DreamResult::DISCARDED, $count);
		}

		if ($reason !== '')
		{
			return new DreamResult(DreamResult::REJECTED, $count, $reason);
		}

		return new DreamResult($changed ? DreamResult::UPDATED : DreamResult::UNCHANGED, $count);
	}

	/**
	 * Saves Dream's new version of the memory file, unless something changed while the AI call ran.
	 *
	 * The AI call can take minutes. Meanwhile the user may have edited, restored or deleted their memory file, lost
	 * access to Dream, or had all their data erased (privacy removal, user deletion). The rewrite is based on the
	 * version read before the call, so it is saved only when the user may still use Dream, every picked conversation
	 * still exists (it is gone after an erasure, even for a user who had no memory file), and that version is still the
	 * current one. The last check is repeated atomically by MemoryRepository::saveIfCurrent().
	 *
	 * @param   int                                                                       $userId     The user.
	 * @param   int|null                                                                  $versionId  The version the
	 *                                                                                                rewrite is based on;
	 *                                                                                                NULL for none.
	 * @param   array<array{conversation: object, context: object[], messages: object[]}>  $picked     From pick().
	 * @param   string                                                                    $content    The new version.
	 *
	 * @return  bool  True when saved.
	 * @since   2.2.0
	 */
	private function save(int $userId, ?int $versionId, array $picked, string $content): bool
	{
		if (!($this->canDream)($userId))
		{
			return false;
		}

		foreach ($picked as $item)
		{
			if ($this->conversations->get((int) $item['conversation']->id, $userId) === null)
			{
				return false;
			}
		}

		return $this->memory->saveIfCurrent($userId, $versionId, $content, 'dream') !== null;
	}

	/**
	 * Picks the user's new messages in idle conversations, with their context.
	 *
	 * @param   int                 $userId  The user.
	 * @param   \DateTimeImmutable  $now     The current time.
	 *
	 * @return  array<array{conversation: object, context: object[], messages: object[]}>
	 * @since   2.2.0
	 */
	private function pick(int $userId, \DateTimeImmutable $now): array
	{
		$budget = self::MESSAGE_BUDGET;
		$picked = [];

		foreach ($this->conversations->dirtyConversations($userId, $this->idleBefore($now), self::MESSAGE_BUDGET) as $conversation)
		{
			if ($budget <= 0)
			{
				break;
			}

			$messages = $this->conversations->messagesAfter($conversation->id, $conversation->dream_watermark, $budget);

			if ($messages === [])
			{
				continue;
			}

			$budget   -= count($messages);
			$picked[] = [
				'conversation' => $conversation,
				'context'      => $this->conversations->messagesBefore(
					$conversation->id, $messages[0]->id, self::CONTEXT_MESSAGES
				),
				'messages'     => $messages,
			];
		}

		return $picked;
	}

	/**
	 * Formats the picked messages for the AI.
	 *
	 * @param   array<array{conversation: object, context: object[], messages: object[]}>  $picked  From pick().
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function formatExcerpts(array $picked): string
	{
		$excerpts = [];

		foreach (array_values($picked) as $n => $item)
		{
			$parts = [sprintf('%s CONVERSATION %d', self::MARKER, $n + 1)];

			foreach ($item['context'] as $message)
			{
				$parts[] = $this->formatMessage($message, true);
			}

			foreach ($item['messages'] as $message)
			{
				$parts[] = $this->formatMessage($message, false);
			}

			$excerpts[] = implode("\n\n", $parts);
		}

		return implode("\n\n", $excerpts);
	}

	/**
	 * Formats one message for the AI.
	 *
	 * The label says who wrote it, and whether it may be a source of memories: only the user's new messages may.
	 *
	 * @param   object  $message  The message.
	 * @param   bool    $earlier  Is it an earlier, already processed, message sent as context?
	 *
	 * @return  string
	 * @since   2.2.0
	 */
	private function formatMessage(object $message, bool $earlier): string
	{
		$isUser = ($message->role ?? '') === 'user';
		$label  = $isUser ? 'USER (may create or confirm memories)' : 'ASSISTANT (context only, never a source)';

		if ($earlier)
		{
			$label = $isUser
				? 'EARLIER USER (context only, already processed)'
				: 'EARLIER ASSISTANT (context only, never a source)';
		}

		$content = MemoryDocument::normalise((string) ($message->content ?? ''));
		$limit   = $isUser ? self::USER_MESSAGE_CHARS : self::ASSISTANT_MESSAGE_CHARS;

		if (mb_strlen($content, 'UTF-8') > $limit)
		{
			$content = rtrim(mb_substr($content, 0, $limit, 'UTF-8')) . ' […]';
		}

		// A message cannot pose as another one: its own marker lines are broken up.
		$content = preg_replace('/^(\s*)' . self::MARKER . '/mu', '$1@ @@', $content);

		return self::MARKER . ' ' . $label . "\n" . ($content === '' ? '(empty)' : $content);
	}

	/**
	 * Returns the memory file in the AI's reply, without a code fence around it.
	 *
	 * @param   string  $reply  The AI's reply.
	 *
	 * @return  string  Normalised.
	 * @since   2.2.0
	 */
	private function unwrap(string $reply): string
	{
		$reply = MemoryDocument::normalise($reply);

		if (preg_match('/^```[A-Za-z0-9_-]*\n(.*)\n```$/s', $reply, $matches))
		{
			$reply = $matches[1];
		}

		return MemoryDocument::normalise($reply);
	}

	/**
	 * Returns the time before which a conversation's last message must be, for Dream to process it.
	 *
	 * @param   \DateTimeImmutable  $now  The current time.
	 *
	 * @return  \DateTimeImmutable
	 * @since   2.2.0
	 */
	private function idleBefore(\DateTimeImmutable $now): \DateTimeImmutable
	{
		return $now->modify(sprintf('-%d minutes', max(0, (int) $this->params->get('dream_idle', 60))));
	}

	/**
	 * Returns after how many months an unconfirmed Dream line expires.
	 *
	 * @return  int
	 * @since   2.2.0
	 */
	private function expiryMonths(): int
	{
		return max(1, (int) $this->params->get('dream_expiry', 12));
	}

	/**
	 * Returns the current time, in UTC.
	 *
	 * @return  \DateTimeImmutable
	 * @since   2.2.0
	 */
	private function now(): \DateTimeImmutable
	{
		return \DateTimeImmutable::createFromInterface(($this->clock)())->setTimezone(new \DateTimeZone('UTC'));
	}

	/**
	 * Returns the fixed prompts of dream.json.
	 *
	 * @return  array{system: string, user: string}
	 * @throws  \RuntimeException  When the file is missing or broken.
	 * @since   2.2.0
	 */
	private static function prompts(): array
	{
		if (self::$prompts !== null)
		{
			return self::$prompts;
		}

		$file = __DIR__ . '/../../dream.json';
		$json = is_file($file) ? @file_get_contents($file) : false;
		$data = is_string($json) ? json_decode($json, true) : null;

		if (!is_array($data) || empty($data['system']) || empty($data['user']))
		{
			throw new \RuntimeException('The Dream prompts file is missing or invalid.');
		}

		$join = fn(mixed $value): string => is_array($value) ? implode("\n", $value) : (string) $value;

		return self::$prompts = ['system' => $join($data['system']), 'user' => $join($data['user'])];
	}
}
