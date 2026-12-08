<?php

namespace K4t\Indexnow;

use Bitrix\Main\Application;
use Bitrix\Main\DB\SqlExpression;

final class History
{
	private const RECENT_LIMIT = 100;
	private const PRUNE_LIMIT = 20000;

	private function __construct()
	{
	}

	public static function ensureTable(): void
	{
		$connection = Application::getConnection();
		if ($connection->isTableExists(HistoryTable::getTableName())) {
			return;
		}

		$connection->queryExecute(
			'CREATE TABLE IF NOT EXISTS b_k4t_indexnow_history ('
			. 'ID INT UNSIGNED NOT NULL AUTO_INCREMENT,'
			. 'URL VARCHAR(2048) NOT NULL,'
			. 'SITE_ID VARCHAR(50) NOT NULL,'
			. 'HTTP_STATUS INT UNSIGNED NOT NULL,'
			. 'SENT_AT DATETIME NOT NULL,'
			. 'PRIMARY KEY (ID),'
			. 'KEY ix_k4t_indexnow_sent_at (SENT_AT)'
			. ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
		);
	}

	public static function dropTable(): void
	{
		Application::getConnection()->queryExecute('DROP TABLE IF EXISTS b_k4t_indexnow_history');
	}

	/** @param array<int, array{URL:string, SITE_ID:string}> $rows */
	public static function recordAccepted(array $rows, int $httpStatus): void
	{
		self::ensureTable();
		$historyRows = [];
		foreach ($rows as $row) {
			$url = (string)($row['URL'] ?? '');
			$siteId = (string)($row['SITE_ID'] ?? '');
			if ($url === '' || $siteId === '') {
				continue;
			}

			$historyRows[] = [
				'URL' => $url,
				'SITE_ID' => $siteId,
				'HTTP_STATUS' => $httpStatus,
			];
		}

		if ($historyRows === []) {
			return;
		}

		$result = HistoryTable::addMulti($historyRows, true);
		if (!$result->isSuccess()) {
			throw new \RuntimeException('Не удалось сохранить журнал отправки IndexNow: ' . implode('; ', array_map(
				static fn(\Bitrix\Main\Error $error): string => $error->getMessage(),
				$result->getErrors()
			)));
		}
	}

	public static function prune(): void
	{
		self::ensureTable();
		$connection = Application::getConnection();
		$oldestRetained = $connection->query(
			'SELECT ID FROM b_k4t_indexnow_history ORDER BY ID DESC',
			self::RECENT_LIMIT - 1,
			1
		)->fetch();
		if ($oldestRetained) {
			$query = new SqlExpression(
				'DELETE FROM b_k4t_indexnow_history WHERE ID < ?i ORDER BY ID LIMIT ?i',
				(int)$oldestRetained['ID'],
				self::PRUNE_LIMIT
			);
			$connection->queryExecute($query->compile());
		}
	}

	/** @return array<int, array{URL:string, SITE_ID:string, HTTP_STATUS:int, SENT_AT:string}> */
	public static function getRecentAccepted(): array
	{
		self::ensureTable();
		$rows = HistoryTable::query()
			->setSelect(['URL', 'SITE_ID', 'HTTP_STATUS', 'SENT_AT'])
			->setOrder(['ID' => 'DESC'])
			->setLimit(self::RECENT_LIMIT)
			->fetchAll();

		return array_map(
			static fn(array $row): array => [
				'URL' => (string)$row['URL'],
				'SITE_ID' => (string)$row['SITE_ID'],
				'HTTP_STATUS' => (int)$row['HTTP_STATUS'],
				'SENT_AT' => (string)$row['SENT_AT'],
			],
			$rows
		);
	}
}
