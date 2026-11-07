<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Tests\Integration\Tests;

use Akeeba\Plugin\System\AITiny\Tests\Integration\AbstractE2ETestCase;
use Akeeba\Plugin\System\AITiny\Tests\Integration\Engine\Browser;

/**
 * Extension-specific information (extras) in AI prompts (gh-30): the generate handler's wiring.
 *
 * The Custom service points at docker/fixtures/echo-ai.php in its "all" mode, which replies with every user message it
 * received, so the test sees exactly what AITiny sent. No AI provider is called.
 *
 * Attachment tokens are issued by docker/scripts/sign-extras.php, with the AITiny code deployed on the site, as AITiny
 * does when it renders a page whose extras name a file.
 */
final class ExtrasTest extends AbstractE2ETestCase
{
	private const STUB = 'echo-ai.php';

	private const DIR = 'aitiny-e2e-extras';

	/** Where the php container, which runs AITiny, sees the site's root. */
	private const CONTAINER_ROOT = '/var/www/html';

	private string $stubPath;

	private string $dirPath;

	private string $marker;

	protected function setUp(): void
	{
		parent::setUp();

		$www            = self::config()['docker'] . '/www/';
		$this->stubPath = $www . self::STUB;
		$this->dirPath  = $www . self::DIR;
		$this->marker   = 'MARKER-' . bin2hex(random_bytes(8));

		copy(__DIR__ . '/../../docker/fixtures/' . self::STUB, $this->stubPath);

		if (!is_dir($this->dirPath))
		{
			mkdir($this->dirPath, 0755);
		}

		file_put_contents($this->dirPath . '/notes.txt', "Secret notes: {$this->marker}\n");
		chmod($this->dirPath . '/notes.txt', 0644);

		self::useEchoStub('all');
	}

	protected function tearDown(): void
	{
		self::useProvider('minimax');
		self::docker()->mergePluginParams(['proofread_include_extras' => 0]);

		@unlink($this->dirPath . '/notes.txt');
		@rmdir($this->dirPath);
		@unlink($this->stubPath);

		parent::tearDown();
	}

	public function testCustomSendsExtrasFirstWhenTheCheckboxIsTicked(): void
	{
		$reply = $this->generate('custom', 'USER PROMPT', $this->extras('EXTRA CONTENT'), true);
		$sent  = $this->sent($reply);

		$this->assertStringContainsString('E2E data', $sent, 'The extras title did not reach the AI service');
		$this->assertStringContainsString('EXTRA CONTENT', $sent, 'The extras content did not reach the AI service');
		$this->assertLessThan(
			strpos($sent, 'USER PROMPT'), strpos($sent, 'EXTRA CONTENT'), 'The extras must come before the user prompt'
		);
	}

	public function testCustomIgnoresExtrasWhenTheCheckboxIsNotTicked(): void
	{
		$sent = $this->sent($this->generate('custom', 'USER PROMPT', $this->extras('EXTRA CONTENT'), false));

		$this->assertStringContainsString('USER PROMPT', $sent, 'Control: the prompt did not reach the AI service');
		$this->assertStringNotContainsString('EXTRA CONTENT', $sent, 'Extras were sent although the checkbox was not ticked');
	}

	public function testPresetFollowsItsOptionNotTheBrowser(): void
	{
		self::docker()->mergePluginParams(['proofread_include_extras' => 0]);

		// The browser claims the user wants extras; the action's option says no.
		$sent = $this->sent($this->generate('proofread', 'USER PROMPT', $this->extras('EXTRA CONTENT'), true));

		$this->assertStringContainsString('USER PROMPT', $sent, 'Control: the prompt did not reach the AI service');
		$this->assertStringNotContainsString('EXTRA CONTENT', $sent, 'Extras were sent although the option is off');

		self::docker()->mergePluginParams(['proofread_include_extras' => 1]);

		$sent = $this->sent($this->generate('proofread', 'USER PROMPT', $this->extras('EXTRA CONTENT'), true));

		$this->assertStringContainsString('EXTRA CONTENT', $sent, 'Extras were not sent although the option is on');
	}

	public function testRawPathFromTheBrowserIsNotRead(): void
	{
		$extras = $this->extras('EXTRA CONTENT', [self::CONTAINER_ROOT . '/' . self::DIR . '/notes.txt']);
		$reply  = $this->generate('custom', 'USER PROMPT', $extras, true);
		$sent   = $this->sent($reply);

		$this->assertStringContainsString('EXTRA CONTENT', $sent, 'Control: the extras text did not reach the AI service');
		$this->assertStringNotContainsString($this->marker, $sent, 'A file named by the browser was sent to the AI service');
		$this->assertSame(
			['An attached file could not be verified, or its link has expired. Reload the page and try again.'],
			$reply['notices'],
			'The user was not told the attachment was left out'
		);
	}

	public function testTokenIssuedToAnotherUserIsRefused(): void
	{
		$token = self::docker()->signExtrasAttachment(
			self::config()['frontend']['username'], 'file', self::CONTAINER_ROOT . '/' . self::DIR . '/notes.txt'
		);
		$sent  = $this->sent($this->generate('custom', 'USER PROMPT', $this->extras('EXTRA CONTENT', [$token]), true));

		$this->assertStringNotContainsString($this->marker, $sent, 'A token issued to another user was accepted');
	}

	public function testSignedTextFileIsInlinedAndKept(): void
	{
		$reply = $this->generate('custom', 'USER PROMPT', $this->extras('EXTRA CONTENT', [$this->notesToken()]), true);

		$sent = $this->sent($reply);

		$this->assertStringContainsString('notes.txt', $sent, 'The inlined file is not named');
		$this->assertStringContainsString($this->marker, $sent, 'The signed text file was not inlined');
		$this->assertSame([], $reply['notices'], 'No notice is expected for an inlined text file');
		$this->assertFileExists($this->dirPath . '/notes.txt', 'A third-party file was deleted');
	}

	public function testSignedFileIsKeptWhenTheAiServiceFails(): void
	{
		self::useEchoStub('fail');

		$reply = $this->generate('custom', 'USER PROMPT', $this->extras('EXTRA CONTENT', [$this->notesToken()]), true);

		$this->assertFalse($reply['body']['success'] ?? null, 'Control: the simulated outage did not fail the request');
		$this->assertFileExists($this->dirPath . '/notes.txt', 'A third-party file was deleted after a failed request');
	}

	private static function useEchoStub(string $mode): void
	{
		// The web container serves the site to the php container, which runs AITiny, as http://web/.
		self::docker()->mergePluginParams(
			[
				'service'   => 'Custom',
				'endpoint'  => 'http://web/' . self::STUB . '/' . $mode . '/',
				'apikey'    => 'not-a-real-key',
				'model'     => 'echo',
				'stream'    => 0,
				'try_start' => 0,
			]
		);
	}

	private function notesToken(): string
	{
		return self::docker()->signExtrasAttachment(
			self::config()['admin']['username'], 'file', self::CONTAINER_ROOT . '/' . self::DIR . '/notes.txt'
		);
	}

	private function extras(string $content, array $attachments = []): string
	{
		return json_encode(
			[
				'com_e2e' => [
					'title'       => 'E2E data',
					'content'     => $content,
					'attachments' => array_map(fn(string $token) => ['name' => 'ignored', 'token' => $token], $attachments),
				],
			]
		);
	}

	/**
	 * POSTs to the generate task as the backend Super User.
	 *
	 * @return  array{body: array, notices: string[]}
	 */
	private function generate(string $useCase, string $prompt, string $extras, bool $includeExtras): array
	{
		$browser = self::adminBrowser();
		$page    = $browser->get('administrator/index.php');
		$fields  = [
			'useCase'                         => $useCase,
			'prompt'                          => [$prompt],
			'extras'                          => $extras,
			Browser::formToken($page['body']) => '1',
		];

		if ($includeExtras)
		{
			$fields['includeExtras'] = '1';
		}

		$response = $browser->post('administrator/' . self::AJAX . 'generate', $fields);
		$decoded  = json_decode($response['body'], true);

		$this->assertIsArray($decoded, "The generate task did not answer with com_ajax JSON (HTTP {$response['status']})");

		$header  = $response['headers']['x-aitiny-notices'] ?? '';
		$notices = $header === '' ? [] : json_decode(base64_decode($header), true);

		return ['body' => $decoded, 'notices' => is_array($notices) ? $notices : ['(undecodable notices header)']];
	}

	/**
	 * What the echo stub received: every user message.
	 */
	private function sent(array $reply): string
	{
		$this->assertTrue(
			$reply['body']['success'] ?? null, 'The generate request failed: ' . self::redactedMessage($reply['body'])
		);

		$data = $reply['body']['data'] ?? null;
		$sent = \is_array($data) ? implode("\n", $data) : $data;

		$this->assertIsString($sent, 'The generate reply carries no text');

		return $sent;
	}
}
