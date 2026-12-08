<?php

namespace K4t\Indexnow;

use Bitrix\Main\Config\Option;

final class Config
{
	public const MODULE_ID = 'k4t.indexnow';

	private function __construct()
	{
	}

	public static function isActive(): bool
	{
		return Option::get(self::MODULE_ID, 'ACTIVE', 'N') === 'Y';
	}

	/** @return int[] */
	public static function getIblockIds(): array
	{
		$rawIds = explode(',', Option::get(self::MODULE_ID, 'IBLOCK_IDS', ''));
		$ids = array_map('intval', $rawIds);

		return array_values(array_unique(array_filter($ids)));
	}

	public static function isTrackedIblock(int $iblockId): bool
	{
		return in_array($iblockId, self::getIblockIds(), true);
	}

	public static function getBatchSize(): int
	{
		return min(10000, max(1, (int)Option::get(self::MODULE_ID, 'BATCH_SIZE', '1000')));
	}

	public static function getScheme(): string
	{
		$scheme = Option::get(self::MODULE_ID, 'SCHEME', 'https');

		return $scheme === 'http' ? 'http' : 'https';
	}
}
