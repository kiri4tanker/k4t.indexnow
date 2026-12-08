<?php

namespace K4t\Indexnow;

use Bitrix\Main\Config\Option;
use Bitrix\Main\SiteTable;

final class KeyManager
{
	private const OPTION_NAME = 'KEY';

	private function __construct()
	{
	}

	public static function ensure(string $siteId): ?string
	{
		$documentRoot = (string)SiteTable::getDocumentRoot($siteId);
		if (!is_dir($documentRoot)) {
			return null;
		}

		$key = Option::get(Config::MODULE_ID, self::OPTION_NAME, '');
		if ($key === '') {
			$key = bin2hex(random_bytes(16));
			Option::set(Config::MODULE_ID, self::OPTION_NAME, $key);
		} elseif (!preg_match('/\A[a-z0-9-]{8,128}\z/i', $key)) {
			return null;
		}

		$filePath = rtrim($documentRoot, '/\\') . '/' . $key . '.txt';
		if (is_file($filePath) && @file_get_contents($filePath, false, null, 0, strlen($key) + 1) === $key) {
			return $key;
		}
		if (is_link($filePath) || @file_put_contents($filePath, $key, LOCK_EX) !== strlen($key)) {
			return null;
		}

		return $key;
	}

	public static function getFileName(): string
	{
		$key = Option::get(Config::MODULE_ID, self::OPTION_NAME, '');

		return $key === '' ? '' : $key . '.txt';
	}
}
