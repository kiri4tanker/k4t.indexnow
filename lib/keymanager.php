<?php

namespace K4t\Indexnow;

use Bitrix\Main\Config\Option;

final class KeyManager
{
	private const OPTION_NAME = 'KEY';

	private function __construct()
	{
	}

	public static function ensure(): ?string
	{
		$key = Option::get(Config::MODULE_ID, self::OPTION_NAME, '');
		$documentRoot = rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/');

		if ($documentRoot === '') {
			return null;
		}

		if ($key === '') {
			try {
				$key = bin2hex(random_bytes(16));
			} catch (\Throwable $exception) {
				return null;
			}
		}

		$filePath = $documentRoot . '/' . $key . '.txt';
		if (!is_file($filePath) && file_put_contents($filePath, $key, LOCK_EX) === false) {
			return null;
		}

		Option::set(Config::MODULE_ID, self::OPTION_NAME, $key);

		return $key;
	}

	public static function getFileName(): string
	{
		$key = Option::get(Config::MODULE_ID, self::OPTION_NAME, '');

		return $key === '' ? '' : $key . '.txt';
	}
}
