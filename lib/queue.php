<?php

namespace K4t\Indexnow;

use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;

final class Queue
{
	private function __construct()
	{
	}

	public static function ensureTable(): void
	{
		Application::getConnection()->queryExecute(
			'CREATE TABLE IF NOT EXISTS b_k4t_indexnow_queue ('
			. 'ID INT UNSIGNED NOT NULL AUTO_INCREMENT,'
			. 'URL VARCHAR(2048) NOT NULL,'
			. 'URL_HASH CHAR(64) NOT NULL,'
			. 'SITE_ID VARCHAR(50) NOT NULL,'
			. 'ATTEMPTS INT UNSIGNED NOT NULL DEFAULT 0,'
			. 'CREATED_AT DATETIME NOT NULL,'
			. 'UPDATED_AT DATETIME NOT NULL,'
			. 'LAST_ERROR TEXT NULL,'
			. 'PRIMARY KEY (ID),'
			. 'UNIQUE KEY uq_k4t_indexnow_url (URL_HASH),'
			. 'KEY ix_k4t_indexnow_created (CREATED_AT)'
			. ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
	}

	public static function dropTable(): void
	{
		Application::getConnection()->queryExecute('DROP TABLE IF EXISTS b_k4t_indexnow_queue');
	}

	public static function enqueue(string $url, string $siteId): void
	{
		if (!filter_var($url, FILTER_VALIDATE_URL) || $siteId === '') {
			return;
		}

		$connection = Application::getConnection();
		$sqlHelper = $connection->getSqlHelper();
		$now = $connection->getSqlHelper()->getCurrentDateTimeFunction();
		$urlHash = hash('sha256', $url);

		$connection->queryExecute(
			'INSERT INTO b_k4t_indexnow_queue (URL, URL_HASH, SITE_ID, ATTEMPTS, CREATED_AT, UPDATED_AT, LAST_ERROR) VALUES ('
			. "'" . $sqlHelper->forSql($url) . "', "
			. "'" . $sqlHelper->forSql($urlHash) . "', "
			. "'" . $sqlHelper->forSql($siteId) . "', 0, " . $now . ', ' . $now . ', NULL) '
			. 'ON DUPLICATE KEY UPDATE URL = VALUES(URL), SITE_ID = VALUES(SITE_ID), ATTEMPTS = 0, UPDATED_AT = VALUES(UPDATED_AT), LAST_ERROR = NULL'
		);
	}

	/** @return array<int, array{ID:int, URL:string, SITE_ID:string}> */
	public static function getBatch(int $limit): array
	{
		$limit = min(10000, max(1, $limit));
		$rows = QueueTable::query()
			->setSelect(['ID', 'URL', 'SITE_ID'])
			->setOrder(['CREATED_AT' => 'ASC', 'ID' => 'ASC'])
			->setLimit($limit)
			->fetchAll();

		return array_map(
			static fn(array $row): array => [
				'ID' => (int)$row['ID'],
				'URL' => (string)$row['URL'],
				'SITE_ID' => (string)$row['SITE_ID'],
			],
			$rows
		);
	}

	/** @return array{TOTAL:int, ERRORS:int, MAX_ATTEMPTS:int, OLDEST:string} */
	public static function getStatus(): array
	{
		self::ensureTable();
		$row = Application::getConnection()->query(
			"SELECT COUNT(*) AS TOTAL, "
			. "SUM(CASE WHEN LAST_ERROR IS NOT NULL AND LAST_ERROR <> '' THEN 1 ELSE 0 END) AS ERRORS, "
			. 'MAX(ATTEMPTS) AS MAX_ATTEMPTS, MIN(CREATED_AT) AS OLDEST '
			. 'FROM b_k4t_indexnow_queue'
		)->fetch() ?: [];

		return [
			'TOTAL' => (int)($row['TOTAL'] ?? 0),
			'ERRORS' => (int)($row['ERRORS'] ?? 0),
			'MAX_ATTEMPTS' => (int)($row['MAX_ATTEMPTS'] ?? 0),
			'OLDEST' => (string)($row['OLDEST'] ?? ''),
		];
	}

	/** @return array<int, array{URL:string, ATTEMPTS:int, LAST_ERROR:string, UPDATED_AT:string}> */
	public static function getRecentErrors(int $limit = 10): array
	{
		self::ensureTable();
		$rows = QueueTable::query()
			->setSelect(['URL', 'ATTEMPTS', 'LAST_ERROR', 'UPDATED_AT'])
			->whereNotNull('LAST_ERROR')
			->setOrder(['UPDATED_AT' => 'DESC'])
			->setLimit(min(20, max(1, $limit)))
			->fetchAll();

		return array_map(
			static fn(array $row): array => [
				'URL' => (string)$row['URL'],
				'ATTEMPTS' => (int)$row['ATTEMPTS'],
				'LAST_ERROR' => (string)$row['LAST_ERROR'],
				'UPDATED_AT' => (string)$row['UPDATED_AT'],
			],
			$rows
		);
	}

	/** @param int[] $ids */
	public static function acknowledge(array $ids): void
	{
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if ($ids === []) {
			return;
		}

		Application::getConnection()->queryExecute(
			'DELETE FROM b_k4t_indexnow_queue WHERE ID IN (' . implode(',', $ids) . ')'
		);
	}

	/** @param int[] $ids */
	public static function fail(array $ids, string $error): void
	{
		$error = function_exists('mb_substr') ? mb_substr($error, 0, 2000) : substr($error, 0, 2000);

		foreach ($ids as $id) {
			QueueTable::update((int)$id, [
				'ATTEMPTS' => new \Bitrix\Main\DB\SqlExpression('?# + 1', 'ATTEMPTS'),
				'UPDATED_AT' => new DateTime(),
				'LAST_ERROR' => $error,
			]);
		}
	}
}
