<?php

namespace Joomla\Component\QuantumManager\Administrator\Filesystem;

/**
 * @package    quantummanager
 * @author     Dmitry Tsymbal <cymbal@delo-design.ru>
 * @copyright  Copyright © 2019 Delo Design & NorrNext. All rights reserved.
 * @license    GNU General Public License version 3 or later; see license.txt
 * @link       https://www.norrnext.com
 */

defined('_JEXEC') or die;

use enshrined\svgSanitize\Sanitizer;
use Exception;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\QuantumManager\Administrator\Helper\ImageHelper;
use Joomla\Component\QuantumManager\Administrator\Helper\QuantummanagerHelper;
use Joomla\Event\Event;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Joomla\Libraries\JInterventionimage\Manager;

use function array_merge;
use function closedir;
use function date;
use function defined;
use function exif_read_data;
use function filemtime;
use function function_exists;
use function getimagesize;
use function http_build_query;
use function in_array;
use function is_file;
use function is_writable;
use function json_encode;
use function opendir;
use function pathinfo;
use function preg_replace;
use function readdir;
use function rename;
use function stat;
use function str_replace;
use function explode;
use function file_exists;
use function realpath;
use function scandir;
use function is_array;
use function array_diff;
use function is_dir;
use function count;
use function filesize;
use function mb_strtolower;
use function array_pop;
use function implode;
use function mb_strlen;
use function mt_rand;
use function md5;
use function file_get_contents;
use function header;
use function strtolower;
use function urldecode;

class LocalFilesystem
{
	/** GDO PATCH: максимальная глубина дерева папок (3 = images/gallery/2026/10). */
	public const TREE_MAX_LEVEL = 3;

	public static function createDirectory(string $path, string $scope, string $name): string
	{
		QuantummanagerHelper::checkFileName($name);

		$actions = QuantummanagerHelper::getActions();
		if (!$actions->get('core.create'))
		{
			return json_encode(['fail']);
		}

		$path = JPATH_SITE . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($path, false, $scope);
		$lang = Factory::getApplication()->getLanguage();

		if (file_exists($path))
		{
			if (!(int) QuantummanagerHelper::getParamsComponentValue('translit', 0))
			{
				$nameForSafe = preg_replace('#[\-]{2,}#isu', '-', str_replace(' ', '-', $name));
				$nameForSafe = File::makeSafe($lang->transliterate($nameForSafe), ['#^\.#', '#\040#']);
			}
			else
			{
				$nameForSafe = $name;
			}

			QuantummanagerHelper::checkFileName($nameForSafe, $path);
			Folder::create($path . DIRECTORY_SEPARATOR . $nameForSafe);

			return json_encode(['ok']);
		}

		return json_encode(['fail']);
	}

	public static function getScopesDirectories(string $path, string $root, string $scopeSource = 'all'): string
	{
		$scopes      = QuantummanagerHelper::getAllScope();
		$directories = [];

		if ($scopeSource === 'all')
		{
			foreach ($scopes as $scope)
			{
				$path     = DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath('root', false, $scope->id);
				$pathArr  = explode(DIRECTORY_SEPARATOR, $path);
				$pathCurr = '';

				if (!file_exists(JPATH_ROOT . DIRECTORY_SEPARATOR . $path))
				{
					foreach ($pathArr as $iValue)
					{
						$pathCurr .= DIRECTORY_SEPARATOR . $iValue;
						if (!file_exists(JPATH_ROOT . DIRECTORY_SEPARATOR . $pathCurr))
						{
							Folder::create(JPATH_ROOT . DIRECTORY_SEPARATOR . $pathCurr);
						}
					}
				}

				$directories[] = static::showDir(JPATH_ROOT . DIRECTORY_SEPARATOR . $path, $root, $scope->title, $scope->id, true, true);
			}
		}
		else
		{
			foreach ($scopes as $scope)
			{
				if ($scope->id === $scopeSource)
				{
					$path          = JPATH_ROOT . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath('root', false, $scope->id);
					$directories[] = static::showDir($path, $root, $scope->title, $scope->id, true, true);
					break;
				}
			}
		}

		return json_encode([
			'directories' => $directories,
		], false, 1000);
	}

	protected static function showDir
	(
		string $dir,
		string $root = '',
		string $scopeTitle = '',
		string $scopeId = '',
		bool   $folderOnly = false,
		bool   $showRoot = false,
		int    $level = 0,
		string $ef = ''
	): array
	{

		if ($level == 0)
		{
			$dir = realpath($dir);
			$ef  = ($showRoot ? realpath($dir . DIRECTORY_SEPARATOR . '..') . DIRECTORY_SEPARATOR : $dir . DIRECTORY_SEPARATOR);
		}

		if (!file_exists($dir))
		{
			return [];
		}

		// GDO PATCH: ограничение глубины дерева папок (полный обход images/
		// с ~6300 папками занимал ~6 с). Глубже TREE_MAX_LEVEL папки в дереве
		// не показываются, но доступны через панель файлов справа.
		// При обновлении Quantum Manager правку нужно внести заново.
		if ($level > static::TREE_MAX_LEVEL)
		{
			return [];
		}

		if ($showRoot && $level == 0)
		{
			$subdir = static::showDir($dir, $root, $scopeTitle, $scopeId, $folderOnly, $showRoot, $level + 1, $ef);

			return [
				'path'     => $root,
				'title'    => $scopeTitle,
				'scopeid'  => $scopeId,
				'subpath'  => $subdir,
				'is_empty' => (int) static::dirIisEmpty($dir)
			];
		}

		$list = @scandir($dir);

		if (is_array($list))
		{
			$list = array_diff($list, ['.', '..']);
			if ($list)
			{
				$folders = [];

				foreach ($list as $name)
				{
					if (!is_link($dir . DIRECTORY_SEPARATOR . $name) && is_dir($dir . DIRECTORY_SEPARATOR . $name))
					{

						$folders[] = [
							'path'     => $name,
							'subpath'  => static::showDir($dir . DIRECTORY_SEPARATOR . $name, $root, $scopeTitle, $scopeId, $folderOnly, $showRoot, $level + 1, $ef),
							'is_empty' => (int) static::dirIisEmpty($dir . DIRECTORY_SEPARATOR . $name)
						];
					}
				}

				return $folders;

			}
		}

		return [];
	}

	public static function dirIisEmpty(string $dir): bool
	{
		$handle = @opendir($dir);

		while (false !== ($entry = @readdir($handle)))
		{
			if ($entry !== "." && $entry !== "..")
			{
				@closedir($handle);

				return true;
			}
		}

		@closedir($handle);

		return false;
	}

	public static function getDirectories(string $path, string $root): string
	{
		$path        = JPATH_ROOT . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($path);
		$directories = static::showDir($path, $root, '', true, true);

		return json_encode([
			'directories' => $directories
		]);
	}

	public static function getMetaFile(string $path, string $scope, string $file): string
	{
		if ($file !== '')
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$sourcePath = $path;
		$path       = QuantummanagerHelper::preparePath($path, false, $scope);

		$extended  = (int) QuantummanagerHelper::getParamsComponentValue('metafileextended', 0);
		$showPath  = (int) QuantummanagerHelper::getParamsComponentValue('metafileshowpath', 0);
		$directory = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;

		if ($file !== '')
		{
			QuantummanagerHelper::checkFileName($file, $directory);
		}

		$filePath  = $directory . DIRECTORY_SEPARATOR . $file;
		$meta      = [];

		if (file_exists($filePath))
		{

			if (is_file($filePath))
			{

				$splitFile = explode('.', $file);
				$exs       = mb_strtolower(array_pop($splitFile));

				$meta = [
					'preview' => [
						'link' => 'index.php?' . http_build_query([
								'option' => 'com_quantummanager',
								'task'   => 'quantumviewfiles.generatePreviewImage',
								'file'   => $file,
								'scope'  => $scope,
								'path'   => $sourcePath,
								'v'      => mt_rand(111111, 999999),
							]),
						'name' => implode('.', $splitFile) . '.' . $exs
					],
					'global'  => [],
					'find'    => [],
				];

				$stat = stat($filePath);

				if ($stat !== false)
				{
					if (isset($stat['mtime']))
					{
						$globalInfo[] = [
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_FILEDATETIME'),
							'value' => date(Text::_('DATE_FORMAT_LC5'), $stat['mtime'])
						];
					}

					if (isset($stat['size']) && (int) $stat['size'] > 0)
					{
						$globalInfo[] = [
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_FILESIZE'),
							'value' => QuantummanagerHelper::formatFileSize((int) $stat['size'])
						];
					}

				}

				if (in_array($exs, ['jpg', 'jpeg', 'png', 'gif', 'webp']))
				{

					list($width, $height, $type, $attr) = @getimagesize($filePath);

					if ($width > 0 && $height > 0)
					{
						$globalInfo[] = [
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_RESOLUTION'),
							'value' => $width . ' x ' . $height
						];
					}

				}

				if (in_array($exs, ['jpg', 'jpeg']))
				{
					try
					{
						if (function_exists('exif_read_data'))
						{
							$tmp = @exif_read_data($filePath);
							if (is_array($tmp))
							{
								foreach ($tmp as $key => $section)
								{
									if (is_array($section))
									{
										foreach ($section as $name => $val)
										{
											$meta['find'][] = [
												'key'   => $key . '.' . $name,
												'value' => $val
											];
										}
									}
									elseif (!in_array(mb_strtolower($key), [
										'filename',
										'filedatetime',
										'filesize',
										'filetype',
										'mimetype',
									]))
									{
										$meta['find'][] = [
											'key'   => $key,
											'value' => $section,
										];
									}
								}
							}
						}
					}
					catch (Exception $e)
					{
						echo $e->getMessage();
					}

				}

				$meta['global'] = array_merge($meta['global'], $globalInfo);

				if ($showPath)
				{
					$meta['global'] = array_merge($meta['global'], [
						[
							'key'   => '',
							'value' => JPATH_SITE . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $file
						]
					]);
				}

			}
			else
			{

				$splitDirectory = explode(DIRECTORY_SEPARATOR, $directory);
				$directoryName  = array_pop($splitDirectory);

				$meta = [
					'preview' => [
						'link' => 'index.php?' . http_build_query([
								'option' => 'com_quantummanager',
								'task'   => 'quantumviewfiles.generatePreviewImage',
								'file'   => $file,
								'scope'  => $scope,
								'path'   => $sourcePath,
								'v'      => mt_rand(111111, 999999),
							]),
						'name' => $showPath ? (DIRECTORY_SEPARATOR . $path) : $directoryName
					],
					'global'  => [],
					'find'    => [],
				];

				if ($extended)
				{
					$size           = static::getSizeDirectory($directory);
					$meta['global'] = [
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTDORECTORIES'),
							'value' => $size['directoriesCount']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTDORECTORIES_CURRENT'),
							'value' => $size['directoriesCountCurrent']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTFILES'),
							'value' => $size['filesCount']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTFILES_CURRENT'),
							'value' => $size['filesCountCurrent']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_FILESSIZE'),
							'value' => QuantummanagerHelper::formatFileSize($size['size'])
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_FILESSIZE_CURRENT'),
							'value' => QuantummanagerHelper::formatFileSize($size['sizeCurrent'])
						]
					];
				}
				else
				{
					$size           = static::getSizeDirectory($directory, -1);
					$meta['global'] = [
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_DIRECTORYNAME'),
							'value' => $directoryName
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTDORECTORIES_CURRENT'),
							'value' => $size['directoriesCount']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_COUNTFILES_CURRENT'),
							'value' => $size['filesCount']
						],
						[
							'key'   => Text::_('COM_QUANTUMMANAGER_METAINFO_FILESSIZE_CURRENT'),
							'value' => QuantummanagerHelper::formatFileSize($size['size'])
						]
					];
				}

				if ($showPath)
				{
					$meta['global'] = array_merge($meta['global'], [
						[
							'key'   => '',
							'value' => JPATH_SITE . DIRECTORY_SEPARATOR . $path
						]
					]);
				}

			}

		}

		if (defined('JSON_INVALID_UTF8_IGNORE'))
		{
			return json_encode($meta, JSON_INVALID_UTF8_IGNORE);
		}

		return json_encode($meta, 1048576);
	}

	protected static function getSizeDirectory(string $dir, int $level = 0): array
	{
		$directories      = Folder::folders($dir);
		$files            = Folder::files($dir, '');
		$directories      = array_values(array_filter($directories, static fn ($name) => !is_link($dir . DIRECTORY_SEPARATOR . $name)));
		$files            = array_values(array_filter($files, static fn ($name) => !is_link($dir . DIRECTORY_SEPARATOR . $name)));
		$size             = 0;
		$sizeCurrent      = 0;
		$filesCount       = count($files);
		$directoriesCount = count($directories);

		foreach ($files as $file)
		{
			$size        += @filesize($dir . DIRECTORY_SEPARATOR . $file);
			$sizeCurrent += @filesize($dir . DIRECTORY_SEPARATOR . $file);
		}

		if ($level === -1)
		{
			return [
				'size'             => $size,
				'directoriesCount' => count($directories),
				'filesCount'       => count($files)
			];
		}

		foreach ($directories as $directory)
		{
			$search           = static::getSizeDirectory($dir . DIRECTORY_SEPARATOR . $directory, $level + 1);
			$size             += $search['size'];
			$filesCount       += $search['filesCount'];
			$directoriesCount += $search['directoriesCount'];
		}

		if ($level === 0)
		{
			return [
				'size'                    => $size,
				'sizeCurrent'             => $sizeCurrent,
				'directoriesCount'        => $directoriesCount,
				'directoriesCountCurrent' => count($directories),
				'filesCount'              => $filesCount,
				'filesCountCurrent'       => count($files),
			];
		}
		else
		{
			return [
				'size'             => $size,
				'directoriesCount' => $directoriesCount,
				'filesCount'       => $filesCount
			];
		}
	}

	public static function getFiles(string $path, string $scopeName): string
	{
		$path = QuantummanagerHelper::preparePath($path, false, $scopeName);

		$directory = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;

		if (!file_exists($directory))
		{
			return json_encode([
				'error'   => '0',
				'message' => 'folder not create',
			]);
		}

		$filesOutput = [];
		$files       = Folder::files($directory);
		$directories = Folder::folders($directory);

		if (!file_exists(JPATH_ROOT . DIRECTORY_SEPARATOR . 'cache/com_quantummanager'))
		{
			Folder::create(JPATH_ROOT . DIRECTORY_SEPARATOR . 'cache/com_quantummanager');
		}

		foreach ($files as $file)
		{
			if (is_link($directory . DIRECTORY_SEPARATOR . $file))
			{
				continue;
			}

			$fileParse = explode('.', $file);

			if (count($fileParse) === 1)
			{
				continue;
			}

			$exs      = array_pop($fileParse);
			$fileDate = filemtime($directory . DIRECTORY_SEPARATOR . $file);
			$stat     = stat($directory . DIRECTORY_SEPARATOR . $file);

			if (($stat !== false) && isset($stat['mtime']))
			{
				$fileDate = $stat['mtime'];
			}

			$fileMeta = [
				'size'        => filesize($directory . DIRECTORY_SEPARATOR . $file),
				'is_writable' => (int) is_writable($directory . DIRECTORY_SEPARATOR . $file),
				'name'        => implode('.', $fileParse),
				'exs'         => $exs,
				'file'        => $file,
				'fileP'       => '',
				'dateC'       => $fileDate,
				'dateM'       => $fileDate,
			];

			if (in_array(strtolower($exs), ['jpg', 'png', 'jpeg', 'gif', 'webp', 'svg']))
			{
				$cache_file      = static::getPreviewImageFromFile('administrator/cache/com_quantummanager/' . $path . '/' . $file);
				$cache_file_full = Path::clean(JPATH_ROOT . DIRECTORY_SEPARATOR . $cache_file);

				if (file_exists($cache_file_full))
				{
					$fileMeta['fileP'] = Uri::root(false) . $cache_file;
				}
				else
				{
					$fileMeta['fileP'] = 'index.php?option=com_quantummanager&task=quantumviewfiles.generatePreviewImage&scope=' . $scopeName . '&file=' . $file;
				}
			}

			$filesOutput[] = $fileMeta;
		}

		$directoriesOutput = [];
		foreach ($directories as $value)
		{
			if (is_link($directory . DIRECTORY_SEPARATOR . $value))
			{
				continue;
			}

			$directoriesOutput[] = [
				'name'        => $value,
				'is_writable' => (int) is_writable($directory . DIRECTORY_SEPARATOR . $value),
				'is_empty'    => (int) static::dirIisEmpty($directory . DIRECTORY_SEPARATOR . $value)
			];
		}

		return json_encode([
			'files'       => $filesOutput,
			'directories' => $directoriesOutput
		]);

	}

	public static function getPreviewImageFromFile(string $file): string
	{
		$splitFile = explode('.', $file);
		$exs       = mb_strtolower(array_pop($splitFile));

		if ($exs === 'webp')
		{
			return implode('.', $splitFile) . '.jpg';
		}

		return $file;
	}

	public static function duplicate(string $path, string $scope, array $list = []): string
	{
		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$actions = QuantummanagerHelper::getActions();

		if (!$actions->get('core.edit'))
		{
			return json_encode(['fail']);
		}

		$lang         = Factory::getApplication()->getLanguage();
		$path_compile = JPATH_SITE . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($path, false, $scope);

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file, $path_compile);
		}

		$find_new_name = static function ($name, $count = 0, $is_file = true) use ($lang, $path_compile, &$find_new_name) {

			if ($is_file)
			{

				$nameSplit = explode('.', $name);
				$nameExs   = mb_strtolower(array_pop($nameSplit));

				$nameSplit = array_merge($nameSplit, [Text::sprintf('COM_QUANTUMMANAGER_QUANTUMVIEWFILES_DUPLICATE', (string) $count)]);

				if (!(int) QuantummanagerHelper::getParamsComponentValue('translit', 0))
				{
					$nameForSafe = preg_replace('#[\-]{2,}#isu', '-', str_replace(' ', '-', implode('_', $nameSplit)));
					$nameForSafe = File::makeSafe($lang->transliterate($nameForSafe), ['#^\.#', '#\040#']);
				}
				else
				{
					$nameForSafe = implode('.', $nameSplit);
				}

				$maxSizeFileName = (int) QuantummanagerHelper::getParamsComponentValue('maxsizefilename', 63);

				if (mb_strlen($nameForSafe) > $maxSizeFileName && $maxSizeFileName > 0)
				{
					$nameSafe = mb_substr($nameForSafe, 0, $maxSizeFileName) . '_p' . mt_rand(11111, 99999);
				}
				else
				{
					$nameSafe = $nameForSafe . ((int) QuantummanagerHelper::getParamsComponentValue('postfix', 0) ? ('_p' . mt_rand(11111, 99999)) : '');
				}

				if ((int) QuantummanagerHelper::getParamsComponentValue('hashname', 0))
				{
					$nameSafe = md5($nameSafe);
				}

				$nameSafe .= '.' . $nameExs;
			}
			else
			{
				$name .= Text::sprintf('COM_QUANTUMMANAGER_QUANTUMVIEWFILES_DUPLICATE', (string) $count);

				if (!(int) QuantummanagerHelper::getParamsComponentValue('translit', 0))
				{
					$nameSafe = File::makeSafe($lang->transliterate($name), ['#^\.#', '#\040#']);
				}
				else
				{
					$nameSafe = $name;
				}
			}

			QuantummanagerHelper::checkFileName($nameSafe, $path_compile);
			$check_file = $path_compile . DIRECTORY_SEPARATOR . $nameSafe;

			if (!file_exists($check_file))
			{
				return $nameSafe;
			}

			return $find_new_name($name, ($count + 1), $is_file);
		};


		if (file_exists($path_compile))
		{
			foreach ($list as $file)
			{
				$file_source = $path_compile . DIRECTORY_SEPARATOR . $file;

				if (!file_exists($file_source))
				{
					continue;
				}

				if (is_file($file_source))
				{
					$file_new = $find_new_name($file, 0, true);

					if ($file_source !== $file_new)
					{
						File::copy($file_source, $path_compile . DIRECTORY_SEPARATOR . $file_new);
					}
				}
				else
				{
					$file_new = $find_new_name($file, 0, false);

					if ($file_source !== $file_new)
					{
						Folder::copy($file_source, $path_compile . DIRECTORY_SEPARATOR . $file_new);
					}
				}
			}

			return json_encode(['ok']);
		}

		return json_encode(['fail']);

	}

	public static function paste(
		string $pathFrom,
		string $scopeFrom,
		string $pathTo,
		string $scopeTo,
		int    $cut = 0,
		array  $list = []
	): string
	{
		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$actions = QuantummanagerHelper::getActions();

		if (!$actions->get('core.edit'))
		{
			return json_encode(['fail']);
		}

		$pathFromCompile = JPATH_SITE . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($pathFrom, false, $scopeFrom);
		$pathToCompile   = JPATH_SITE . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($pathTo, false, $scopeTo);

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file, $pathFromCompile);
			QuantummanagerHelper::checkFileName($file, $pathToCompile);
		}

		if (file_exists($pathFromCompile) && file_exists($pathToCompile))
		{
			foreach ($list as $file)
			{
				if (file_exists($pathFromCompile . DIRECTORY_SEPARATOR . $file) && !file_exists($pathToCompile . DIRECTORY_SEPARATOR . $file))
				{
					if (is_file($pathFromCompile . DIRECTORY_SEPARATOR . $file))
					{
						if ($cut)
						{
							File::move($pathFromCompile . DIRECTORY_SEPARATOR . $file, $pathToCompile . DIRECTORY_SEPARATOR . $file);
						}
						else
						{
							File::copy($pathFromCompile . DIRECTORY_SEPARATOR . $file, $pathToCompile . DIRECTORY_SEPARATOR . $file);
						}
					}
					else
					{
						if ($cut)
						{
							Folder::move($pathFromCompile . DIRECTORY_SEPARATOR . $file, $pathToCompile . DIRECTORY_SEPARATOR . $file);
						}
						else
						{
							$rand            = 'copy_' . mt_rand(111111111, 999999999);
							$cache           = JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'com_quantummanager';
							$cache_copy      = JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'com_quantummanager' . DIRECTORY_SEPARATOR . 'copy';
							$cache_copy_copy = JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'com_quantummanager' . DIRECTORY_SEPARATOR . 'copy' . DIRECTORY_SEPARATOR . $rand;

							if (!file_exists($cache))
							{
								Folder::create($cache);
							}

							if (!file_exists($cache_copy))
							{
								Folder::create($cache_copy);
							}

							if (!file_exists($cache_copy_copy))
							{
								Folder::create($cache_copy_copy);
							}

							Folder::copy($pathFromCompile . DIRECTORY_SEPARATOR . $file, $cache_copy_copy, '', true);
							Folder::copy($cache_copy_copy, $pathToCompile . DIRECTORY_SEPARATOR . $file);
							Folder::delete($cache_copy_copy);

						}
					}

				}
			}

			return json_encode(['ok']);
		}

		return json_encode(['fail']);

	}

	public static function delete(string $scope, string $path = '', array $list = []): string
	{
		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$actions = QuantummanagerHelper::getActions();
		if (!$actions->get('core.delete'))
		{
			return json_encode(['fail']);
		}

		$path = JPATH_SITE . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($path, false, $scope);

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file, $path);
		}

		if (file_exists($path))
		{

			foreach ($list as $file)
			{

				if (file_exists($path . DIRECTORY_SEPARATOR . $file))
				{

					if (is_file($path . DIRECTORY_SEPARATOR . $file))
					{
						File::delete($path . DIRECTORY_SEPARATOR . $file);
					}
					else
					{
						Folder::delete($path . DIRECTORY_SEPARATOR . $file);
					}
				}

			}

			return json_encode(['ok']);
		}

		return json_encode(['fail']);
	}

	public static function converterSave(): string
	{

		$actions = QuantummanagerHelper::getActions();

		if (!$actions->get('core.edit'))
		{
			return json_encode(['fail']);
		}

		$output = [];
		$app    = Factory::getApplication();
		$data   = $app->getInput()->post->getArray();
		$files  = $app->getInput()->files->getArray();
		foreach ($files as $file)
		{

			if ($file['error'] == 4)
			{
				continue;
			}

			if ($file['error'])
			{

				switch ($file['error'])
				{
					case 1:
						$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_FILE_TO_LARGE_THAN_PHP_INI_ALLOWS');
						break;

					case 2:
						$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_FILE_TO_LARGE_THAN_HTML_FORM_ALLOWS');
						break;

					case 3:
						$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_PARTIAL_UPLOAD');
				}

			}
			else
			{
				if (!isset($data['name']) || !isset($data['exs']))
				{
					return json_encode(['fail']);
				}

				$nameForSafe      = QuantummanagerHelper::prepareFileName($data['name']);
				$nameExs          = QuantummanagerHelper::prepareFileExs($data['exs']);
				$uploadedFileName = $nameForSafe . '.' . $nameExs;

				if (in_array($nameExs, QuantummanagerHelper::$forbiddenExtensions))
				{
					$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_PARTIAL_UPLOAD');

					return $output['error'];
				}

				$path_source = QuantummanagerHelper::preparePathRoot($data['path'], $data['scope']);
				$path        = JPATH_ROOT . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($data['path'], false, $data['scope']);

				QuantummanagerHelper::checkFileName($uploadedFileName, $path);

				if (!QuantummanagerHelper::checkFile($uploadedFileName, $file['type']))
				{
					$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_UPLOAD_ACCESS') . ': ' . (empty($file['type']) ? Text::_('COM_QUANTUMMANAGER_EMPTY_MIMETYPE') : $file['type']);

					return json_encode($output);
				}

				if (!file_exists($path))
				{
					Folder::create($path);
				}

				$image = new ImageHelper();

				if (isset($data['source']) && !empty($data['source']))
				{
					$source = Path::clean(JPATH_ROOT . DIRECTORY_SEPARATOR . urldecode($data['source']));
					$scopeRoot = JPATH_ROOT . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath('root', false, $data['scope']);
					QuantummanagerHelper::checkPathWithinScope($source, $scopeRoot);

					if (file_exists($source))
					{
						$image->saveExif($source);
					}
				}

				$originalresize = (int) QuantummanagerHelper::getParamsComponentValue('originalresize', 0);

				if ($originalresize)
				{
					QuantummanagerHelper::checkFileName('_original', $path);
					QuantummanagerHelper::checkFileName($uploadedFileName, $path . DIRECTORY_SEPARATOR . '_original');
				}

				if (File::upload($file['tmp_name'], $path . DIRECTORY_SEPARATOR . $uploadedFileName))
				{
					QuantummanagerHelper::filterFile($path . DIRECTORY_SEPARATOR . $uploadedFileName);
					$output['name'] = $uploadedFileName;

					if ($originalresize)
					{
						if (file_exists($path . DIRECTORY_SEPARATOR . '_original' . DIRECTORY_SEPARATOR . $uploadedFileName))
						{
							File::delete($path . DIRECTORY_SEPARATOR . '_original' . DIRECTORY_SEPARATOR . $uploadedFileName);
							File::copy(
								$path . DIRECTORY_SEPARATOR . $uploadedFileName,
								$path . DIRECTORY_SEPARATOR . '_original' . DIRECTORY_SEPARATOR . $uploadedFileName
							);
						}
					}

					$image->afterUpload($path_source, $path . DIRECTORY_SEPARATOR . $uploadedFileName);

				}
			}
		}

		return json_encode($output);
	}

	public static function upload(): string
	{

		$actions = QuantummanagerHelper::getActions();

		if (!$actions->get('core.create'))
		{
			return json_encode(['fail']);
		}

		$output         = [];
		$app            = Factory::getApplication();
		$data           = $app->getInput()->post->getArray();
		$file           = $app->getInput()->files->get('file', null, 'raw');
		$contentcheck   = (int) QuantummanagerHelper::getParamsComponentValue('contentcheck', 1);
		$optionsForSafe = [
			'forbidden_extensions' => QuantummanagerHelper::$forbiddenExtensions,
		];

		if (!$contentcheck)
		{
			$optionsForSafe['php_ext_content_extensions'] = ['null'];
		}

		if ($file === null || !isset($file['name']))
		{
			$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_FILE_NOTFOUND');

			return json_encode($output);
		}

		if (!QuantummanagerHelper::isSafeFile($file, $optionsForSafe))
		{
			$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_PARTIAL_UPLOAD');

			return json_encode($output);
		}

		if ($file['error'] == 4)
		{
			$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_PARTIAL_UPLOAD');

			return json_encode($output);
		}

		if ($file['error'])
		{

			switch ($file['error'])
			{
				case 1:
					$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_FILE_TO_LARGE_THAN_PHP_INI_ALLOWS');
					break;

				case 2:
					$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_FILE_TO_LARGE_THAN_HTML_FORM_ALLOWS');
					break;

				case 3:
					$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_PARTIAL_UPLOAD');
			}
		}
		else
		{
			$nameSplit       = explode('.', $file['name']);
			$nameExs         = QuantummanagerHelper::prepareFileExs(array_pop($nameSplit));
			$nameForSafe     = QuantummanagerHelper::prepareFileName(implode('.', $nameSplit));
			$maxSizeFileName = (int) QuantummanagerHelper::getParamsComponentValue('maxsizefilename', 63);

			if (mb_strlen($nameForSafe) > $maxSizeFileName && $maxSizeFileName > 0)
			{
				$nameSafe = mb_substr($nameForSafe, 0, $maxSizeFileName) . '_p' . mt_rand(11111, 99999);
			}
			else
			{
				$nameSafe = $nameForSafe . ((int) QuantummanagerHelper::getParamsComponentValue('postfix', 0) ? ('_p' . mt_rand(11111, 99999)) : '');
			}

			if ((int) QuantummanagerHelper::getParamsComponentValue('hashname', 0))
			{
				$nameSafe = md5($nameSafe);
			}

			$uploadedFileName = $nameSafe . '.' . $nameExs;
			$type             = preg_replace("/\/.*?$/isu", '', $file['type']);
			$data['name']     = isset($data['name']) ? $data['name'] : '';
			$path_source      = QuantummanagerHelper::preparePathRoot($data['path'], $data['scope']);
			$path             = JPATH_ROOT . DIRECTORY_SEPARATOR . QuantummanagerHelper::preparePath($data['path'], false, $data['scope']);

			QuantummanagerHelper::checkFileName($uploadedFileName, $path);

			if (!QuantummanagerHelper::checkFile($file['name'], $file['type']))
			{
				$output['error'] = Text::_('COM_QUANTUMMANAGER_ERROR_UPLOAD_ACCESS') . ': ' . (empty($file['type']) ? Text::_('COM_QUANTUMMANAGER_EMPTY_MIMETYPE') : $file['type']);

				return json_encode($output);
			}

			if (!file_exists($path))
			{
				Folder::create($path);
			}

			if (File::upload($file['tmp_name'], $path . DIRECTORY_SEPARATOR . $uploadedFileName))
			{
				QuantummanagerHelper::filterFile($path . DIRECTORY_SEPARATOR . $uploadedFileName);

				$output['name'] = $uploadedFileName;

				if ($type === 'image')
				{
					$image = new ImageHelper;
					$image->afterUpload($path_source, $path . DIRECTORY_SEPARATOR . $uploadedFileName, ['rotateExif' => 1]);
				}

				Factory::getApplication()
					->getDispatcher()
					->dispatch(
						'onQuantumManagerAfterUpload',
						new Event('onQuantumManagerAfterUpload', [
							$path . DIRECTORY_SEPARATOR . $uploadedFileName,
							$path,
							$uploadedFileName,
							$data['scope'],
							$data['path']
						])
					);
			}

		}


		return json_encode($output);
	}

	public static function generatePreviewImage(string $path, string $scope, string $file): void
	{
		if ($file !== '')
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$app             = Factory::getApplication();
		$splitFile       = explode('.', $file);
		$exs             = mb_strtolower(array_pop($splitFile));
		$mediaIconsPath  = 'media/com_quantummanager/images/icons/';
		$siteUrl         = Uri::root();
		$path            = QuantummanagerHelper::preparePath($path, false, $scope);
		$componentParams = ComponentHelper::getParams('com_quantummanager');

		if ($file !== '')
		{
			QuantummanagerHelper::checkFileName($file, JPATH_ROOT . DIRECTORY_SEPARATOR . $path);
		}

		if (empty($file))
		{
			if (static::dirIisEmpty(JPATH_ROOT . DIRECTORY_SEPARATOR . $path))
			{
				$app->redirect($siteUrl . $mediaIconsPath . 'folder.svg');
			}
			else
			{
				$app->redirect($siteUrl . $mediaIconsPath . 'folder-empty.svg');
			}
		}

		if (in_array($exs, ['jpg', 'jpeg', 'png', 'gif']))
		{

			$directory   = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;
			$cacheSource = JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator/cache/com_quantummanager';
			$cache       = $cacheSource . DIRECTORY_SEPARATOR . $path;

			QuantummanagerHelper::checkPathWithinScope($cacheSource, JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache');
			QuantummanagerHelper::checkPathWithinScope($cache, $cacheSource);
			QuantummanagerHelper::checkFileName($file, $cache);

			if (!is_dir($cache))
			{
				Folder::create($cache);
			}

			$manager = Manager::getInstance();

			if (!file_exists($cache . DIRECTORY_SEPARATOR . $file))
			{
				$fileSize = filesize($directory . DIRECTORY_SEPARATOR . $file);
				if ($fileSize !== 0 && ($fileSize < ((QuantummanagerHelper::getMemoryLimit() * 1024 * 1024) / 2)))
				{
					$manager->read($directory . DIRECTORY_SEPARATOR . $file)
						->scale(null, 320)
						->save($cache . DIRECTORY_SEPARATOR . $file);
				}

			}

			$app->redirect($siteUrl . 'administrator/cache/com_quantummanager' . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $file . '?v=' . mt_rand(111111, 999999));
		}

		if ($exs === 'webp')
		{

			$directory   = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;
			$cacheSource = JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator/cache/com_quantummanager';
			$cache       = $cacheSource . DIRECTORY_SEPARATOR . $path;
			$newFile     = implode('.', $splitFile) . '.jpg';

			QuantummanagerHelper::checkPathWithinScope($cacheSource, JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache');
			QuantummanagerHelper::checkPathWithinScope($cache, $cacheSource);
			QuantummanagerHelper::checkFileName($newFile, $cache);

			if (!is_dir($cache))
			{
				Folder::create($cache);
			}

			$manager = Manager::getInstance();

			if (!file_exists($cache . DIRECTORY_SEPARATOR . $newFile))
			{
				$manager->read($directory . DIRECTORY_SEPARATOR . $file)
					->scale(null, 320)
					->toJpeg()
					->save($cache . DIRECTORY_SEPARATOR . $newFile);
			}

			$app->redirect($siteUrl . 'administrator/cache/com_quantummanager' . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $newFile . '?v=' . mt_rand(111111, 999999));
		}

		if ($exs === 'svg')
		{

			if (
				QuantummanagerHelper::isUserAdmin()
				&& !$componentParams->get('sanitizerpreviewadmin')
			)
			{
				$app->redirect($siteUrl . $path . DIRECTORY_SEPARATOR . $file);
			}

			$directory   = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;
			$cacheSource = JPATH_ROOT . DIRECTORY_SEPARATOR . 'administrator/cache/com_quantummanager';
			$cache       = $cacheSource . DIRECTORY_SEPARATOR . $path;
			$newFile     = implode('.', $splitFile) . '.svg';

			QuantummanagerHelper::checkPathWithinScope($cacheSource, JPATH_ADMINISTRATOR . DIRECTORY_SEPARATOR . 'cache');
			QuantummanagerHelper::checkPathWithinScope($cache, $cacheSource);
			QuantummanagerHelper::checkFileName($newFile, $cache);

			if (!is_dir($cache))
			{
				Folder::create($cache);
			}

			if (!file_exists($cache . DIRECTORY_SEPARATOR . $newFile))
			{
				$sanitizer = new Sanitizer();
				$isValid   = $sanitizer->sanitize(file_get_contents($directory . DIRECTORY_SEPARATOR . $file));

				if ($isValid)
				{
					touch($cache . DIRECTORY_SEPARATOR . $newFile);
					file_put_contents($cache . DIRECTORY_SEPARATOR . $newFile, $isValid);
					$app->redirect($siteUrl . 'administrator/cache/com_quantummanager' . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $newFile . '?v=' . mt_rand(111111, 999999));
				}
			}
			else
			{
				$app->redirect($siteUrl . 'administrator/cache/com_quantummanager' . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $newFile . '?v=' . mt_rand(111111, 999999));
			}
		}

		$mapFileColors = include implode(DIRECTORY_SEPARATOR, [JPATH_ROOT, 'administrator', 'components', 'com_quantummanager', 'layouts', 'mapfilescolors.php']);
		$colors        = $mapFileColors['default'];

		if (isset($mapFileColors[$exs]))
		{
			$colors = $mapFileColors[$exs];
		}

		$svg = '<?xml version="1.0" encoding="iso-8859-1"?>' . file_get_contents(JPATH_ROOT . DIRECTORY_SEPARATOR . '/media/com_quantummanager/images/icons/file.svg');
		$svg = str_replace(['data-fill-m=""', 'data-fill-t=""'], ['fill="' . $colors[0] . '"', 'fill="' . $colors[1] . '"'], $svg);
		$svg = str_replace('</g>', "<text x=\"150\" y=\"200\" fill=\"#FFFFFF\" style=\"font-size: 80px;text-anchor: middle;font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;\">" . $exs . "</text></g>", $svg);

		header('Content-type: image/svg+xml');
		echo $svg;

		$app->close();
	}

	public static function createPreview(string $path, string $scope, array $list, string $previewTitle): string
	{
		QuantummanagerHelper::requirePermission('core.edit');

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$path   = QuantummanagerHelper::preparePath($path, false, $scope);
		$image  = new ImageHelper();
		$output = [];

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file, JPATH_ROOT . DIRECTORY_SEPARATOR . $path);
			$pathFileFrom = JPATH_ROOT . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $file;

			$info = pathinfo($pathFileFrom);

			if (isset($info['extension']) && (!in_array(mb_strtolower($info['extension']), ['jpg', 'jpeg', 'png', 'webp'])))
			{
				continue;
			}

			$previewlist   = QuantummanagerHelper::getParamsComponentValue('previewslist', []);
			$previewSelect = [];
			foreach ($previewlist as $preview)
			{
				if ($preview->label === $previewTitle)
				{
					$previewSelect = (array) $preview;
				}
			}

			if (count($previewSelect) === 0 || (int) $previewSelect['width'] === 0 || (int) $previewSelect['height'] === 0)
			{
				return json_encode([]);
			}

			$splitName = explode('.', $file);
			$exs       = array_pop($splitName);

			$directory = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;

			if ((int) QuantummanagerHelper::getParamsComponentValue('previewsfolder', 1))
			{
				QuantummanagerHelper::checkFileName('_thumb', $directory);
				$previewDirectory = $directory . DIRECTORY_SEPARATOR . '_thumb';
				$fileName = implode('.', $splitName) . '_' . (int) $previewSelect['width'] . '_' . (int) $previewSelect['height'] . '.' . $exs;
			}
			else
			{
				$previewDirectory = $directory;
				$fileName = 'thumb_' . implode('.', $splitName) . '_' . (int) $previewSelect['width'] . '_' . (int) $previewSelect['height'] . '.' . $exs;
			}

			QuantummanagerHelper::checkFileName($fileName, $previewDirectory);

			if (!is_dir($previewDirectory))
			{
				Folder::create($previewDirectory);
			}

			$pathFileTo = $previewDirectory . DIRECTORY_SEPARATOR . $fileName;

			$output[] = ['name' => $fileName];

			if (File::copy($pathFileFrom, $pathFileTo))
			{
				if ($previewSelect['algorithm'] === 'fit')
				{
					$image->saveExif($pathFileTo);
					$image->fit($pathFileTo, (int) $previewSelect['width'], (int) $previewSelect['height']);
					$image->writeExif($pathFileTo);
				}

				if ($previewSelect['algorithm'] === 'resize')
				{
					$image->saveExif($pathFileTo);
					$image->fit($pathFileTo, (int) $previewSelect['width'], (int) $previewSelect['height']);
					$image->writeExif($pathFileTo);
				}
			}

		}

		return json_encode($output);
	}

	public static function renameFile(string $path, string $scope, string $file, string $name = ''): string
	{
		QuantummanagerHelper::requirePermission('core.edit');

		QuantummanagerHelper::checkFileName($file);
		QuantummanagerHelper::checkFileName($name);

		$path      = QuantummanagerHelper::preparePath($path, false, $scope);
		$splitFile = explode('.', $file);
		$exs       = QuantummanagerHelper::prepareFileExs(array_pop($splitFile));
		$nameSafe  = QuantummanagerHelper::prepareFileName($name);
		$output    = [
			'status' => 'fail'
		];

		$directory = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;
		if (in_array($exs, QuantummanagerHelper::$forbiddenExtensions) || !is_file($directory . DIRECTORY_SEPARATOR . $file))
		{
			return json_encode($output);
		}

		if (self::renameEntry($directory, $file, $nameSafe . '.' . $exs))
		{
			$output['status'] = 'ok';
		}

		return json_encode($output);
	}

	public static function renameDirectory(string $path, string $scope, string $oldName, string $name = ''): string
	{
		QuantummanagerHelper::requirePermission('core.edit');

		QuantummanagerHelper::checkFileName($oldName);
		QuantummanagerHelper::checkFileName($name);

		$path   = QuantummanagerHelper::preparePath($path, false, $scope);
		$output = [
			'status' => 'fail'
		];

		$lang = Factory::getApplication()->getLanguage();

		if (!(int) QuantummanagerHelper::getParamsComponentValue('translit', 0))
		{
			$nameSafe = File::makeSafe($lang->transliterate($name), ['#^\.#', '#\040#']);
		}
		else
		{
			$nameSafe = preg_replace("#[\"\'\%\<\>]#", '', strip_tags($name));
		}

		$directory = JPATH_ROOT . DIRECTORY_SEPARATOR . $path;
		if (!is_dir($directory . DIRECTORY_SEPARATOR . $oldName))
		{
			return json_encode($output);
		}

		if (self::renameEntry($directory, $oldName, $nameSafe))
		{
			$output['status'] = 'ok';
		}

		return json_encode($output);
	}

	private static function renameEntry(string $directory, string $source, string $target): bool
	{
		QuantummanagerHelper::checkFileName($source, $directory);
		QuantummanagerHelper::checkFileName($target, $directory);

		$destination = $directory . DIRECTORY_SEPARATOR . $target;

		if (file_exists($destination) || is_link($destination))
		{
			return false;
		}

		return rename($directory . DIRECTORY_SEPARATOR . $source, $destination);
	}

	public static function getImageForCrop(string $path, string $scope, string $file): string
	{
		QuantummanagerHelper::checkFileName($file);

		$path           = QuantummanagerHelper::preparePath($path, false, $scope);
		$originalResize = (int) QuantummanagerHelper::getParamsComponentValue('originalresize', 0);
		$output         = [];

		$nameSplit   = explode('.', $file);
		$nameExs     = QuantummanagerHelper::prepareFileExs(array_pop($nameSplit));
		$nameForSafe = QuantummanagerHelper::prepareFileName(implode('.', $nameSplit));

		QuantummanagerHelper::checkFileName($file, JPATH_ROOT . DIRECTORY_SEPARATOR . $path);

		if ($originalResize)
		{
			QuantummanagerHelper::checkFileName('_original', JPATH_ROOT . DIRECTORY_SEPARATOR . $path);
			QuantummanagerHelper::checkFileName($file, JPATH_ROOT . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . '_original');

			if (file_exists(JPATH_ROOT . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . '_original' . DIRECTORY_SEPARATOR . $file))
			{
				$output['path'] = $path . '/_original/' . $file;
			}
			else
			{
				$output['path'] = $path . '/' . implode('.', [$nameForSafe, $nameExs]);
			}
		}
		else
		{
			$output['path'] = $path . '/' . implode('.', [$nameForSafe, $nameExs]);
		}

		return json_encode($output);
	}

	public static function setWatermark(string $path, string $scope, array $list): void
	{
		QuantummanagerHelper::requirePermission('core.edit');

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file);
		}

		$path  = QuantummanagerHelper::preparePath($path, false, $scope);
		$image = new ImageHelper;

		foreach ($list as $file)
		{
			QuantummanagerHelper::checkFileName($file, JPATH_ROOT . DIRECTORY_SEPARATOR . $path);
			$pathFile = JPATH_ROOT . DIRECTORY_SEPARATOR . $path . DIRECTORY_SEPARATOR . $file;

			$info = pathinfo($pathFile);

			if (isset($info['extension']) && (!in_array(mb_strtolower($info['extension']), ['jpg', 'jpeg', 'png', 'webp'])))
			{
				continue;
			}

			$image->resizeWatermark($pathFile);
			$image->reloadCache($pathFile);
		}

	}

}
