<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\AjaxHandler;

\defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\AITiny;
use Akeeba\Plugin\System\AITiny\Extension\Helper\Logger;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageConversion;
use Akeeba\Plugin\System\AITiny\Library\Helper\ImageOperations;
use Akeeba\Plugin\System\AITiny\Library\Sidecar\TempImageStore;
use Joomla\CMS\Language\Text;
use Joomla\Filesystem\File;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use RuntimeException;

/**
 * Handles the `sidecarImage` AJAX task: the Image tab of the AI overlay.
 *
 * Operations (POST `op`):
 *
 * - `generate`  Generates an image into a temporary file. Returns `{token, preview}`.
 * - `save`      Writes a generated image to the Media Manager. Returns `{media, url, mediaFieldUri}`.
 * - `discard`   Deletes a generated image. Returns `{}`.
 *
 * Generated images are kept in the site's temporary directory (see TempImageStore) until saved, discarded, or 24 hours
 * old. Their tokens are recorded in the user's session; a token which is not in the session is treated as not found.
 *
 * @since  2.2.0
 */
class SidecarImage extends AbstractHandler implements AjaxHandlerInterface
{
	use ImageGenerationTrait;

	/**
	 * The operations this handler accepts.
	 *
	 * @since 2.2.0
	 */
	private const OPERATIONS = ['generate', 'save', 'discard'];

	/**
	 * The session key holding the tokens of this session's generated images, as `[token => user ID]`.
	 *
	 * @since 2.2.0
	 */
	private const SESSION_KEY = 'plg_system_aitiny.sidecar.images';

	/**
	 * How many tokens the session remembers. The oldest ones are forgotten first.
	 *
	 * @since 2.2.0
	 */
	private const MAX_SESSION_TOKENS = 50;

	/**
	 * How long, in seconds, a generated image is kept if it is neither saved nor discarded.
	 *
	 * @since 2.2.0
	 */
	private const MAX_AGE = 86400;

	/**
	 * The longest file name (without the extension) we use when saving an image.
	 *
	 * @since 2.2.0
	 */
	private const MAX_FILENAME_LENGTH = 100;

	/**
	 * The temporary image store of the current user, once created.
	 *
	 * @var   TempImageStore|null
	 * @since 2.2.0
	 */
	private ?TempImageStore $store = null;

	/**
	 * Handles the request.
	 *
	 * @return  mixed
	 * @throws  \Throwable
	 * @since   2.2.0
	 */
	public function handle(): mixed
	{
		Logger::info('Handling AJAX method: sidecarImage');

		$this->guard();

		$op = $this->getInput()->getCmd('op', '');

		if (!in_array($op, self::OPERATIONS, true))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_INVALID_OP'), 400);
		}

		Logger::info('sidecarImage: ' . $op);

		return match ($op)
		{
			'generate' => $this->opGenerate(),
			'save'     => $this->opSave(),
			'discard'  => $this->opDiscard(),
		};
	}

	/**
	 * Generates an image into a temporary file.
	 *
	 * Input: `prompt`, `style`, `size`, `aspect_ratio`, and optionally one of `reference_token` (a previously
	 * generated image), `reference_image` (data URI) or `reference_image_path` (path, Media URI or URL).
	 *
	 * @return  array{token: string, preview: string}
	 * @throws  \Throwable
	 * @since   2.2.0
	 */
	private function opGenerate(): array
	{
		$store = $this->getStore();

		$store->gc(self::MAX_AGE);

		$input       = $this->getInput();
		$prompt      = $input->getRaw('prompt', '');
		$prompt      = is_string($prompt) ? trim($prompt) : '';
		$style       = $input->getCmd('style', null);
		$size        = $input->getCmd('size', null);
		$aspectRatio = $input->getString('aspect_ratio', null);

		if ($prompt === '')
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NO_PROMPT'), 400);
		}

		$referenceImage = $this->getReferenceImage($input);

		$this->prepareForImageGeneration();

		$pluginParams = $this->getPluginParams() ?? new Registry();

		try
		{
			$service   = $this->createImageService($pluginParams, $style, $size, $aspectRatio);
			$format    = $this->getImageFormat($pluginParams);
			$imageData = $this->generateImageData($service, $prompt, $referenceImage);
			$imageData = ImageConversion::convertToImageFormat($imageData, $format);
			$token     = $store->put($imageData, $format);
		}
		catch (\Throwable $e)
		{
			// Only the type: the message may quote the AI service's reply.
			Logger::critical(sprintf('sidecarImage generate failed (%s, code %d)', get_class($e), $e->getCode()));

			throw $e;
		}

		$this->rememberToken($token);

		return [
			'token'   => $token,
			'preview' => 'data:' . TempImageStore::EXTENSIONS[$format] . ';base64,' . base64_encode($imageData),
		];
	}

	/**
	 * Writes a generated image to the Media Manager, in the configured image folder, and deletes the temporary file.
	 *
	 * Input: `token`, and optionally `filename` (without extension; the generated image's format is kept). An
	 * existing file is never overwritten: a numeric suffix is added instead.
	 *
	 * @return  array{media: string, url: string|null, mediaFieldUri: string}
	 * @throws  \Throwable
	 * @since   2.2.0
	 */
	private function opSave(): array
	{
		$token = $this->getRequestToken('token');
		$path  = $this->getTokenPath($token);
		$data  = @file_get_contents($path);

		if ($data === false || $data === '')
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NOT_FOUND'), 404);
		}

		$extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
		$name      = $this->makeFileName($this->getInput()->getString('filename', '')) ?: $token;

		try
		{
			$mediaUri = $this->getFreeMediaUri($name, $extension);
			$media    = ImageOperations::saveImage($data, $mediaUri);
			$links    = $this->getMediaLinks($media);
		}
		catch (\Throwable $e)
		{
			Logger::critical(sprintf('sidecarImage save failed (%s, code %d)', get_class($e), $e->getCode()));

			throw $e;
		}

		$this->getStore()->delete($token);
		$this->forgetToken($token);

		return [
			'media'         => $media,
			'url'           => $links['url'],
			'mediaFieldUri' => $links['mediaFieldUri'],
		];
	}

	/**
	 * Deletes a generated image.
	 *
	 * Input: `token`.
	 *
	 * @return  object  An empty object.
	 * @since   2.2.0
	 */
	private function opDiscard(): object
	{
		$token = $this->getRequestToken('token');

		if (!$this->isKnownToken($token))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NOT_FOUND'), 404);
		}

		// The file may already be gone (expired); discarding it is still a success.
		$this->getStore()->delete($token);
		$this->forgetToken($token);

		return new \stdClass();
	}

	/**
	 * Checks the request and the user's access: POST, anti-CSRF token, administrator application, logged-in user,
	 * and the user may use the overlay and generate images.
	 *
	 * @return  void
	 * @throws  RuntimeException  403 when any check fails.
	 * @since   2.2.0
	 */
	private function guard(): void
	{
		$app = $this->getApplication();

		if (
			strtoupper($app->getInput()->getMethod()) !== 'POST'
			|| !$app->checkToken('post')
		)
		{
			Logger::critical('sidecarImage: not a POST request, or no anti-CSRF token in the POST data');

			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$user   = $app->getIdentity();
		$plugin = $this->getPlugin();

		if (
			!$app->isClient('administrator')
			|| $user === null
			|| $user->guest
			|| (int) $user->id <= 0
			|| !$plugin instanceof AITiny
		)
		{
			throw new RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}

		$access = $plugin->getSidecarAccess();

		if (!$access->canUseOverlay() || !$access->canImage())
		{
			Logger::alert('sidecarImage: the user may not use the Image tab of the AI overlay');

			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_ACCESS_LEVEL'), 403);
		}
	}

	/**
	 * Returns the POST data of the request.
	 *
	 * @return  Input
	 * @since   2.2.0
	 */
	private function getInput(): Input
	{
		return $this->getApplication()->getInput()->post;
	}

	/**
	 * Returns the reference image of a `generate` request: a previously generated image, a data URI, or a path.
	 *
	 * @param   Input  $input  The POST data.
	 *
	 * @return  string  The raw image data; empty for none.
	 * @throws  RuntimeException  400 for an invalid reference image, 404 for an unknown token.
	 * @since   2.2.0
	 */
	private function getReferenceImage(Input $input): string
	{
		$token = $input->getString('reference_token', '');

		if ($token !== '')
		{
			$data = @file_get_contents($this->getTokenPath($token));

			if ($data === false || !ImageOperations::isValidImage($data))
			{
				throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_REFERENCE_IMAGE'), 400);
			}

			return $data;
		}

		$dataUri = $input->getRaw('reference_image', '');
		$path    = $input->getRaw('reference_image_path', '');
		$dataUri = is_string($dataUri) ? trim($dataUri) : '';
		$path    = is_string($path) ? trim($path) : '';

		// Raw image data is accepted by the `image` task (for the API application); here it must be a data URI.
		if ($dataUri !== '' && !str_starts_with($dataUri, 'data:'))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_LIB_ERR_INVALID_REFERENCE_IMAGE'), 400);
		}

		try
		{
			$referenceImage = $this->resolveReferenceImage($dataUri, $path);
		}
		catch (RuntimeException $e)
		{
			throw new RuntimeException($e->getMessage(), 400, $e);
		}

		return is_string($referenceImage) ? $referenceImage : '';
	}

	/**
	 * Returns a well-formed image token from the request.
	 *
	 * @param   string  $key  The request key.
	 *
	 * @return  string
	 * @throws  RuntimeException  404 when the token is missing or malformed.
	 * @since   2.2.0
	 */
	private function getRequestToken(string $key): string
	{
		$token = $this->getInput()->getString($key, '');

		if (!TempImageStore::isValidToken($token))
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NOT_FOUND'), 404);
		}

		return $token;
	}

	/**
	 * Returns the temporary file of a token which belongs to this session and user.
	 *
	 * @param   string  $token  The token.
	 *
	 * @return  string
	 * @throws  RuntimeException  404 when the token is unknown, not ours, or its file is gone.
	 * @since   2.2.0
	 */
	private function getTokenPath(string $token): string
	{
		$path = $this->isKnownToken($token) ? $this->getStore()->path($token) : null;

		if ($path === null)
		{
			throw new RuntimeException(Text::_('PLG_SYSTEM_AITINY_SIDECAR_IMAGE_ERR_NOT_FOUND'), 404);
		}

		return $path;
	}

	/**
	 * Returns the current user's temporary image store, in the site's temporary directory.
	 *
	 * @return  TempImageStore
	 * @since   2.2.0
	 */
	private function getStore(): TempImageStore
	{
		if ($this->store !== null)
		{
			return $this->store;
		}

		$app     = $this->getApplication();
		$baseDir = $app->get('tmp_path') ?: (JPATH_ROOT . '/tmp');

		return $this->store = new TempImageStore($baseDir, (int) $app->getIdentity()->id);
	}

	/**
	 * Returns the tokens recorded in the session, as `[token => user ID]`.
	 *
	 * @return  array<string, int>
	 * @since   2.2.0
	 */
	private function getSessionTokens(): array
	{
		$tokens = $this->getApplication()->getSession()->get(self::SESSION_KEY, []);

		return is_array($tokens) ? $tokens : [];
	}

	/**
	 * Does the token belong to this session and the current user?
	 *
	 * @param   string  $token  The token.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private function isKnownToken(string $token): bool
	{
		$tokens = $this->getSessionTokens();

		return isset($tokens[$token])
		       && (int) $tokens[$token] === (int) $this->getApplication()->getIdentity()->id;
	}

	/**
	 * Records a token in the session.
	 *
	 * @param   string  $token  The token.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function rememberToken(string $token): void
	{
		$tokens         = $this->getSessionTokens();
		$tokens[$token] = (int) $this->getApplication()->getIdentity()->id;
		$tokens         = array_slice($tokens, -self::MAX_SESSION_TOKENS, null, true);

		$this->getApplication()->getSession()->set(self::SESSION_KEY, $tokens);
	}

	/**
	 * Removes a token from the session.
	 *
	 * @param   string  $token  The token.
	 *
	 * @return  void
	 * @since   2.2.0
	 */
	private function forgetToken(string $token): void
	{
		$tokens = $this->getSessionTokens();

		unset($tokens[$token]);

		$this->getApplication()->getSession()->set(self::SESSION_KEY, $tokens);
	}

	/**
	 * Turns the user-supplied file name into a safe one, without extension.
	 *
	 * @param   string  $fileName  The file name the user typed; may be empty.
	 *
	 * @return  string  The safe file name; empty when nothing usable is left.
	 * @since   2.2.0
	 */
	private function makeFileName(string $fileName): string
	{
		// No folders: only the last path segment counts.
		$fileName = basename(str_replace('\\', '/', trim($fileName)));
		$fileName = preg_replace('/\.(png|jpe?g|webp|gif|bmp)$/i', '', $fileName) ?? '';
		$fileName = File::makeSafe($fileName);
		$fileName = preg_replace('/\s+/', '-', $fileName) ?? '';
		$fileName = substr($fileName, 0, self::MAX_FILENAME_LENGTH);

		return trim($fileName, '.-_ ');
	}

	/**
	 * Returns the Media URI of a file in the configured image folder which does not exist yet.
	 *
	 * @param   string  $name       The file name, without extension.
	 * @param   string  $extension  The file extension.
	 *
	 * @return  string
	 * @throws  \Exception
	 * @since   2.2.0
	 */
	private function getFreeMediaUri(string $name, string $extension): string
	{
		for ($i = 1; $i <= 100; $i++)
		{
			$mediaUri = ImageOperations::makeMediaURI($name . ($i > 1 ? '-' . $i : '') . '.' . $extension);

			if (!$this->mediaFileExists($mediaUri))
			{
				return $mediaUri;
			}
		}

		return ImageOperations::makeMediaURI($name . '-' . bin2hex(random_bytes(8)) . '.' . $extension);
	}

	/**
	 * Does a file exist at this Media URI?
	 *
	 * @param   string  $mediaUri  The Media URI.
	 *
	 * @return  bool
	 * @since   2.2.0
	 */
	private function mediaFileExists(string $mediaUri): bool
	{
		try
		{
			$mph      = ImageOperations::getMediaProviderHelper();
			$pathInfo = $mph->splitMediaPath($mediaUri);

			$mph->getAdapter($pathInfo['adapter'])->getFile($pathInfo['path']);

			return true;
		}
		catch (\Throwable)
		{
			// Not found, or the adapter can't tell; saving reports any real problem.
			return false;
		}
	}
}
