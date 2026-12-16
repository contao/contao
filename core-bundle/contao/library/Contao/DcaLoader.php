<?php

/*
 * This file is part of Contao.
 *
 * (c) Leo Feyer
 *
 * @license LGPL-3.0-or-later
 */

namespace Contao;

use Contao\CoreBundle\Config\Dumper\FileCombiner;
use Contao\CoreBundle\Config\Loader\PhpFileLoader;
use Symfony\Component\Config\ConfigCacheInterface;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Config\Resource\SelfCheckingResourceChecker;
use Symfony\Component\Config\ResourceCheckerConfigCache;
use Symfony\Component\DependencyInjection\Config\ContainerParametersResource;
use Symfony\Component\DependencyInjection\Config\ContainerParametersResourceChecker;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\Request;

/**
 * Loads a set of DCA files
 *
 * The class loads the DCA files of a certain table and stores a combined
 * version in the cache directory.
 *
 * Usage:
 *
 *     $dca = new DcaLoader('tl_user');
 *     $dca->load();
 */
class DcaLoader extends Controller
{
	/**
	 * @var array
	 */
	protected static $arrLoaded = array();

	/**
	 * @var array<string, true>
	 */
	protected static $freshPaths = array();

	/**
	 * @var \WeakMap<Request, array{array, array}>
	 */
	protected static \WeakMap $dcaByRequest;

	protected static Request $nullRequest;

	protected static Request|null $lastRequest = null;

	/**
	 * Table name
	 * @var string
	 */
	protected $strTable;

	/**
	 * Store the table name
	 *
	 * @param string $strTable The table name
	 *
	 * @throws \Exception If $strTable is empty
	 */
	public function __construct($strTable)
	{
		if (!$strTable)
		{
			throw new \Exception('The table name must not be empty');
		}

		if (Validator::isInsecurePath($strTable))
		{
			throw new \InvalidArgumentException('The table name contains invalid characters');
		}

		parent::__construct();

		$this->strTable = $strTable;
	}

	public static function reset(): void
	{
		self::$lastRequest = null;
		self::$dcaByRequest = new \WeakMap();
		self::$arrLoaded = array();
		self::$freshPaths = array();

		unset($GLOBALS['TL_DCA']);
	}

	/**
	 * DCA loading depends on the current request. Switching the request sets or
	 * resets the global DCA array and makes it possible to (re)load a DCA.
	 *
	 * @internal
	 */
	public static function switchToCurrentRequest(Request|null $request = null): void
	{
		$request ??= System::getContainer()->get('request_stack')->getCurrentRequest();

		if (self::$lastRequest === $request)
		{
			return;
		}

		self::$nullRequest ??= new Request();
		self::$dcaByRequest ??= new \WeakMap();
		self::$dcaByRequest->offsetSet(self::$lastRequest ?? self::$nullRequest, array($GLOBALS['TL_DCA'] ?? array(), self::$arrLoaded ?? array()));

		self::$lastRequest = $request;
		$request ??= self::$nullRequest;

		if (self::$dcaByRequest->offsetExists($request))
		{
			[$GLOBALS['TL_DCA'], self::$arrLoaded] = self::$dcaByRequest->offsetGet($request);
			self::$dcaByRequest->offsetUnset($request);
		}
		else
		{
			self::$arrLoaded = array();
			unset($GLOBALS['TL_DCA']);
		}
	}

	/**
	 * Load a set of DCA files
	 */
	public function load()
	{
		self::switchToCurrentRequest();

		// Return if the data has already been loaded
		if (isset(static::$arrLoaded['dcaFiles'][$this->strTable]))
		{
			// Throw the original exception if the first load failed
			if (static::$arrLoaded['dcaFiles'][$this->strTable] instanceof \Throwable)
			{
				throw static::$arrLoaded['dcaFiles'][$this->strTable];
			}

			return;
		}

		static::$arrLoaded['dcaFiles'][$this->strTable] = true; // see #6145

		try
		{
			$this->loadDcaFiles();
		}
		catch (\Throwable $e)
		{
			static::$arrLoaded['dcaFiles'][$this->strTable] = $e;

			throw $e;
		}

		if (!isset($GLOBALS['TL_DCA'][$this->strTable]))
		{
			trigger_deprecation('contao/core-bundle', '5.0', 'Loading a non-existent DCA "%s" is deprecated and will no longer work in Contao 7.', $this->strTable);
		}
	}

	/**
	 * Load the DCA files
	 */
	private function loadDcaFiles()
	{
		$container = System::getContainer();
		$cachePath = Path::join($container->getParameter('kernel.build_dir'), 'contao/dca', $this->strTable . '.php');
		$debug = $container->getParameter('kernel.debug');
		$checkers = array();

		if ($debug && !isset(self::$freshPaths[$cachePath]))
		{
			$checkers = array(new ContainerParametersResourceChecker($container), new SelfCheckingResourceChecker());
		}

		// Try to load from cache
		$cache = new ResourceCheckerConfigCache($cachePath, $checkers);
		$fresh = $cache->isFresh();

		if ($fresh || $this->buildCache($cache, $debug))
		{
			self::$freshPaths[$cachePath] = true;

			try
			{
				include $cachePath;
			}
			catch (\Throwable $e)
			{
				if (!$fresh)
				{
					new Filesystem()->remove($cachePath);
				}

				throw $e;
			}
		}

		// HOOK: allow loading custom settings
		if (isset($GLOBALS['TL_HOOKS']['loadDataContainer']) && \is_array($GLOBALS['TL_HOOKS']['loadDataContainer']))
		{
			foreach ($GLOBALS['TL_HOOKS']['loadDataContainer'] as $callback)
			{
				System::importStatic($callback[0])->{$callback[1]}($this->strTable);
			}
		}
	}

	private function buildCache(ConfigCacheInterface $cache, bool $debug): bool
	{
		$container = System::getContainer();
		$name = $this->strTable . '.php';

		try
		{
			$files = $container->get('contao.resource_locator')->locate('dca/' . $name, null, false);
		}
		catch (\InvalidArgumentException)
		{
			return false;
		}

		$combiner = new FileCombiner(new PhpFileLoader());
		$content = $combiner->combine($files, $cache->getPath(), 'namespaced');
		$cache->write($content, $debug ? $this->getResources($files) : null);

		return true;
	}

	private function getResources(array $files): array
	{
		$paths = System::getContainer()->getParameter('contao.resources_paths');
		$resources = array_map(static fn ($file) => new FileResource($file), $files);

		// The order of resource paths determines which DCA overrides take precedence
		$resources[] = new ContainerParametersResource(array('contao.resources_paths' => $paths));

		// Also invalidate the cache when a new DCA override is added
		foreach ((array) $paths as $path)
		{
			$file = Path::join($path, 'dca', $this->strTable . '.php');

			if (!file_exists($file))
			{
				$resources[] = new FileExistenceResource($file);
			}
		}

		return $resources;
	}
}
