<?php

namespace K4t\Indexnow;

final class SiteResolver
{
	private function __construct()
	{
	}

	public static function getHost(string $siteId): ?string
	{
		$site = \CSite::GetByID($siteId)->Fetch();
		$host = trim((string)($site['SERVER_NAME'] ?? ''));
		$host = preg_replace('#^https?://#i', '', $host);
		$host = trim((string)$host, '/');

		return $host !== '' && preg_match('/^[a-z0-9.-]+(?::\d+)?$/i', $host) ? $host : null;
	}

	public static function makeUrl(string $siteId, string $path): ?string
	{
		$host = self::getHost($siteId);
		if ($host === null) {
			return null;
		}

		$path = trim($path);
		if ($path === '') {
			return null;
		}

		if (filter_var($path, FILTER_VALIDATE_URL)) {
			return strtok($path, '#');
		}

		return Config::getScheme() . '://' . $host . '/' . ltrim($path, '/');
	}
}
