<?php
/**
 * @package   AITiny
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Plugin\System\AITiny\Extension\PluginTrait;

defined('_JEXEC') || die;

use Akeeba\Plugin\System\AITiny\Extension\API\APIHandlerInterface;
use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\ApiApplication;
use Joomla\CMS\Document\Document;
use Joomla\CMS\Event\Application\AfterCompressEvent;
use Joomla\CMS\Event\Application\AfterInitialiseDocumentEvent;
use Joomla\CMS\Event\Application\AfterRespondEvent;
use Joomla\CMS\Event\Application\BeforeApiRouteEvent;
use Joomla\CMS\Event\Application\BeforeRespondEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Exception\RouteNotFoundException;
use Joomla\Router\Route;

trait APIRouteTrait
{
	/**
	 * Whether this request's onAfterInitialiseDocument has already been handled. See onAfterInitialiseDocument().
	 *
	 * @var   bool
	 * @since 3.0.0
	 */
	private bool $apiRequestHandled = false;

	/**
	 * Register custom API routes for the AITiny plugin.
	 *
	 * @param   BeforeApiRouteEvent  $event  The event object containing the application and router.
	 *
	 * @return  void
	 * @since   2.0.0
	 */
	public function onBeforeApiRoute(BeforeApiRouteEvent $event): void
	{
		$app = $event->getApplication();

		if (!$app instanceof ApiApplication)
		{
			return;
		}

		$router = $event->getRouter();

		$defaults = [
			'component' => 'com_aitiny',
			'public'    => false,
			'format'    => [
				'application/vnd.api+json',
			],
		];

		$routes = [
			new Route(
				['POST'],
				'v1/aitiny/generate',
				'api.generate',
				[],
				$defaults
			),
			new Route(
				['POST'],
				'v1/aitiny/image',
				'api.image',
				[],
				$defaults
			),
		];

		$router->addRoutes($routes);
	}

	/**
	 * Handles the AITiny plugin's API routes.
	 *
	 * This performs some fine trickery. It handles the onAfterInitialiseDocument event. This is the last event called
	 * by Joomla right before it calls ComponentHelper to render the component. However, we are using a component which
	 * does not really exist :p So, when we handle an event, we implement the rest of Joomla's core code (render the
	 * document, perform optional output GZip, respond) in our own code, then halt the PHP execution. For all intents
	 * and purposes, we are rendering the fake "API component" ourselves.
	 *
	 * @param   AfterInitialiseDocumentEvent  $event
	 *
	 * @return  void
	 * @throws \ReflectionException
	 * @since   2.0.0
	 */
	public function onAfterInitialiseDocument(AfterInitialiseDocumentEvent $event): void
	{
		// Ensure it's the API application
		$app = $event->getApplication();

		if (!$app instanceof ApiApplication)
		{
			return;
		}

		// Ensure it's a request we're meant to handle
		$input     = $app->getInput();
		$document  = $app->getDocument();
		$component = $input->get('option', 'com_invalid');
		$task      = $input->get('task', 'default');

		if ($component !== 'com_aitiny')
		{
			return;
		}

		/**
		 * Joomla's ExceptionHandler fires onAfterInitialiseDocument again while it renders an error, with the request
		 * still routed to com_aitiny. Handling it there throws a second exception inside the error page, which turns
		 * every error into a bare HTTP 500 page. So step aside when:
		 *
		 * - this request was already handled: our handler (or the access check) threw, and Joomla is rendering it;
		 * - there is no logged-in user: our routes are never public, so Joomla's login failed and it is rendering the
		 *   401 (or an earlier routing error).
		 */
		if ($this->apiRequestHandled || ($app->getIdentity()?->guest ?? true))
		{
			return;
		}

		$this->apiRequestHandled = true;

		$this->checkWebServicesAccess($app);

		// Find a handler
		$className = substr(APIHandlerInterface::class, 0, -19) . ucfirst($task);

		if (!class_exists($className) || in_array($task, ['APIHandlerInterface', 'AbstractHandler']))
		{
			throw new RouteNotFoundException;
		}

		// Ask the handler to handle the request
		$handler = new $className();

		try
		{
			$handler->handle($input, $document);
		}
		catch (\RuntimeException $e)
		{
			/**
			 * The AJAX handlers the API reuses refuse access with a RuntimeException coded 403. Joomla's JSON:API error
			 * renderer only knows its own exception types, and answers anything else with a generic 500. NotAllowed is
			 * its 403.
			 */
			if ($e->getCode() === 403 && !$e instanceof NotAllowed)
			{
				throw new NotAllowed($e->getMessage(), 403, $e);
			}

			throw $e;
		}

		// We will now implement the application response since we don't want Joomla to go through its normal routing.
		$refObj = new \ReflectionObject($app);

		// Render the application output.
		if ($document instanceof Document)
		{
			$refObj->getMethod('render')->invoke($app);
		}

		// If gzip compression is enabled in configuration and the server is compliant, compress the output.
		if ($app->get('gzip') && !\ini_get('zlib.output_compression') && \ini_get('output_handler') !== 'ob_gzhandler')
		{
			$refObj->getMethod('compress')->invoke($app);

			// Trigger the onAfterCompress event.
			$refObj->getMethod('dispatchEvent')->invoke(
				$app,
				'onAfterCompress',
				new AfterCompressEvent('onAfterCompress', ['subject' => $app])
			);
		}

		// Trigger the onBeforeRespond event.
		$refObj->getMethod('dispatchEvent')->invoke(
			$app,
			'onBeforeRespond',
			new BeforeRespondEvent('onBeforeRespond', ['subject' => $app])
		);

		// Send the application response.
		$refObj->getMethod('respond')->invoke($app);

		// Trigger the onAfterRespond event.
		$refObj->getMethod('dispatchEvent')->invoke(
			$app,
			'onAfterRespond',
			new AfterRespondEvent('onAfterRespond', ['subject' => $app])
		);

		// Close the app.
		$app->close();
	}

	/**
	 * Requires Joomla's "Access Web Services" (core.api) permission, on the Joomla versions which have it.
	 *
	 * Joomla 5.4.11 and 6.2.1 check core.api in ApiDispatcher::checkAccess(). That never runs for AITiny's routes:
	 * onAfterInitialiseDocument answers them before Joomla renders the (non-existent) com_aitiny component. So AITiny
	 * makes the same check here. There is no com_aitiny asset, so it is checked on the root asset: Global
	 * Configuration, Permissions, Access Web Services.
	 *
	 * ApiApplication::getActiveRoute() arrived together with core.api, so it tells whether Joomla has it; a version
	 * comparison would miss a backport, and Joomla 6.0.x and 6.1.x don't have it. Versions without it are not
	 * checked: there is no permission to grant there, so only Super Users would get through.
	 *
	 * @param   ApiApplication  $app  The API application.
	 *
	 * @return  void
	 * @throws  NotAllowed  When the user may not access Web Services. Joomla's JSON:API renderer answers with a 403.
	 * @since   3.0.0
	 */
	private function checkWebServicesAccess(ApiApplication $app): void
	{
		if (!method_exists($app, 'getActiveRoute'))
		{
			return;
		}

		if (!($app->getIdentity()?->authorise('core.api') ?? false))
		{
			throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
		}
	}
}
