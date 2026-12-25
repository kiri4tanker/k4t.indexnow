<?php

namespace K4t\Indexnow;

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;
use Bitrix\Main\ORM\Query\Query;

final class Queue
{
	private const MAX_BATCH_SIZE = 10000;

	private function __construct()
	{
	}

	public static function ensureTable(): void
	{
		$pool = Application::getInstance()->getConnectionPool();
		$pool->useMasterOnly(true);
		try {
			$connection = Application::getConnection();
			if (!$connection->isTableExists(QueueTable::getTableName())) {
				$connection->queryExecute(
					'CREATE TABLE IF NOT EXISTS b_k4t_indexnow_queue ('
					. 'ID INT UNSIGNED NOT NULL AUTO_INCREMENT,'
					. 'URL VARCHAR(2048) NOT NULL,'
					. 'URL_HASH CHAR(64) NOT NULL,'
					. 'SITE_ID VARCHAR(50) NOT NULL,'
					. 'ATTEMPTS INT UNSIGNED NOT NULL DEFAULT 0,'
					. 'CREATED_AT DATETIME NOT NULL,'
					. 'UPDATED_AT DATETIME NOT NULL,'
					. 'NEXT_ATTEMPT_AT DATETIME NULL DEFAULT CURRENT_TIMESTAMP,'
					. 'BATCH_LIMIT SMALLINT UNSIGNED NOT NULL DEFAULT 10000,'
					. 'LAST_ERROR TEXT NULL,'
					. 'PRIMARY KEY (ID),'
					. 'UNIQUE KEY uq_k4t_indexnow_url (URL_HASH),'
					. 'KEY ix_k4t_indexnow_created (CREATED_AT),'
					. 'KEY ix_k4t_indexnow_next_attempt (NEXT_ATTEMPT_AT, ID),'
					. 'KEY ix_k4t_indexnow_batch (BATCH_LIMIT, NEXT_ATTEMPT_AT, ID)'
					. ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
				);
			}

			$checkColumn = "SHOW COLUMNS FROM b_k4t_indexnow_queue WHERE Field = 'NEXT_ATTEMPT_AT'";
			if ($connection->query($checkColumn)->fetch()) {
				return;
			}

			$lock = 'k4t.indexnow.queue.schema';
			if (!$connection->lock($lock, 10)) {
				throw new \RuntimeException('Не удалось заблокировать очередь IndexNow для обновления схемы.');
			}
			try {
				if (!$connection->query($checkColumn)->fetch()) {
					$connection->queryExecute(
						'ALTER TABLE b_k4t_indexnow_queue '
						. 'ADD NEXT_ATTEMPT_AT DATETIME NULL DEFAULT CURRENT_TIMESTAMP, '
						. 'ADD BATCH_LIMIT SMALLINT UNSIGNED NOT NULL DEFAULT 10000, '
						. 'ADD INDEX ix_k4t_indexnow_next_attempt (NEXT_ATTEMPT_AT, ID), '
						. 'ADD INDEX ix_k4t_indexnow_batch (BATCH_LIMIT, NEXT_ATTEMPT_AT, ID)'
					);
				}
			} finally {
				$connection->unlock($lock);
			}
		} finally {
			$pool->useMasterOnly(false);
		}
	}

	public static function dropTable(): void
	{
		Application::getConnection()->queryExecute('DROP TABLE IF EXISTS b_k4t_indexnow_queue');
	}

	public static function enqueue(string $url, string $siteId): void
	{
		if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || $siteId === '') {
			return;
		}

		$connection = Application::getConnection();
		// A repeated notification needs a new ID so an in-flight batch cannot acknowledge it.
		$query = new SqlExpression(
			'REPLACE INTO b_k4t_indexnow_queue (URL, URL_HASH, SITE_ID, CREATED_AT, UPDATED_AT) '
			. 'VALUES (?s, ?s, ?s, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
			$url,
			hash('sha256', $url),
			$siteId
		);
		$connection->queryExecute($query->compile());
	}

	/** @return array<int, array{ID:int, URL:string, SITE_ID:string, BATCH_LIMIT:int}> */
	public static function getBatch(int $limit): array
	{
		self::ensureTable();
		$limit = min(self::MAX_BATCH_SIZE, max(1, $limit));
		$query = self::readyQuery();
		if ($limit === 1) {
			$rows = $query->setLimit(1)->fetchAll();
		} else {
			// Leave room for regular notifications while a rejected batch is split across runs.
			$rows = [];
			$split = self::readyQuery()->where('BATCH_LIMIT', '<', self::MAX_BATCH_SIZE)->setLimit(1)->fetch();
			if ($split) {
				$rows = self::readyQuery()
					->where('SITE_ID', $split['SITE_ID'])
					->where('BATCH_LIMIT', $split['BATCH_LIMIT'])
					->setLimit(min((int)$split['BATCH_LIMIT'], intdiv($limit, 2)))
					->fetchAll();
			}
			$rows = array_merge($rows, $query->where('BATCH_LIMIT', self::MAX_BATCH_SIZE)
				->setLimit($limit - count($rows))
				->fetchAll());
		}

		return array_map(
			static fn(array $row): array => [
				'ID' => (int)$row['ID'],
				'URL' => (string)$row['URL'],
				'SITE_ID' => (string)$row['SITE_ID'],
				'BATCH_LIMIT' => (int)$row['BATCH_LIMIT'],
			],
			$rows
		);
	}

	private static function readyQuery(): Query
	{
		return QueueTable::query()
			->setSelect(['ID', 'URL', 'SITE_ID', 'BATCH_LIMIT'])
			->where('NEXT_ATTEMPT_AT', '<=', new SqlExpression('CURRENT_TIMESTAMP'))
			->setOrder(['NEXT_ATTEMPT_AT' => 'ASC', 'ID' => 'ASC']);
	}

	/** @return array{TOTAL:int, REJECTED:int, ERRORS:int, MAX_ATTEMPTS:int, OLDEST:string} */
	public static function getStatus(): array
	{
		self::ensureTable();
		$row = Application::getConnection()->query(
			"SELECT COUNT(NEXT_ATTEMPT_AT) AS TOTAL, SUM(NEXT_ATTEMPT_AT IS NULL) AS REJECTED, "
			. "SUM(CASE WHEN LAST_ERROR IS NOT NULL AND LAST_ERROR <> '' THEN 1 ELSE 0 END) AS ERRORS, "
			. 'MAX(ATTEMPTS) AS MAX_ATTEMPTS, MIN(IF(NEXT_ATTEMPT_AT IS NOT NULL, CREATED_AT, NULL)) AS OLDEST '
			. 'FROM b_k4t_indexnow_queue'
		)->fetch() ?: [];

		return [
			'TOTAL' => (int)($row['TOTAL'] ?? 0),
			'REJECTED' => (int)($row['REJECTED'] ?? 0),
			'ERRORS' => (int)($row['ERRORS'] ?? 0),
			'MAX_ATTEMPTS' => (int)($row['MAX_ATTEMPTS'] ?? 0),
			'OLDEST' => (string)($row['OLDEST'] ?? ''),
		];
	}

	/** @return array<int, array{URL:string, ATTEMPTS:int, LAST_ERROR:string, UPDATED_AT:string, NEXT_ATTEMPT_AT:?string}> */
	public static function getRecentErrors(int $limit = 10): array
	{
		self::ensureTable();
		$rows = QueueTable::query()
			->setSelect(['URL', 'ATTEMPTS', 'LAST_ERROR', 'UPDATED_AT', 'NEXT_ATTEMPT_AT'])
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
				'NEXT_ATTEMPT_AT' => isset($row['NEXT_ATTEMPT_AT']) ? (string)$row['NEXT_ATTEMPT_AT'] : null,
			],
			$rows
		);
	}

	/** @param int[] $ids */
	public static function acknowledge(array $ids): void
	{
		if ($ids === []) {
			return;
		}

		Application::getConnection()->queryExecute(
			'DELETE FROM b_k4t_indexnow_queue WHERE ID IN (' . implode(',', array_map('intval', $ids)) . ')'
		);
	}

	/** @param int[] $ids */
	public static function fail(array $ids, string $error, ?int $retryDelay, int $batchLimit = self::MAX_BATCH_SIZE): void
	{
		if ($ids === []) {
			return;
		}
		$error = function_exists('mb_substr') ? mb_substr($error, 0, 2000) : substr($error, 0, 2000);
		$query = new SqlExpression(
			'UPDATE b_k4t_indexnow_queue SET ATTEMPTS = ATTEMPTS + 1, UPDATED_AT = CURRENT_TIMESTAMP, '
			. 'LAST_ERROR = ?s, NEXT_ATTEMPT_AT = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL ?i SECOND), '
			. 'BATCH_LIMIT = LEAST(BATCH_LIMIT, ?i) WHERE ID IN (' . implode(',', array_map('intval', $ids)) . ')',
			$error,
			$retryDelay,
			$batchLimit
		);
		Application::getConnection()->queryExecute($query->compile());
	}
}
