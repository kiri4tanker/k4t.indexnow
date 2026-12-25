<?php

namespace K4t\Indexnow;

use Bitrix\Main\Loader;

final class Agent
{
	private const NAME = '\\K4t\\Indexnow\\Agent::run();';
	private const INTERVAL = 600;
	private const SPLIT_REQUEST_LIMIT = 8;

	private function __construct()
	{
	}

	public static function install(): void
	{
		\CAgent::RemoveAgent(self::NAME, Config::MODULE_ID);
		\CAgent::AddAgent(self::NAME, Config::MODULE_ID, 'N', self::INTERVAL, '', 'Y', '', 100, false, true);
	}

	public static function uninstall(): void
	{
		\CAgent::RemoveAgent(self::NAME, Config::MODULE_ID);
	}

	/** @return array<string, mixed>|null */
	public static function getSchedule(): ?array
	{
		$result = \CAgent::GetList([], [
			'MODULE_ID' => Config::MODULE_ID,
			'NAME' => self::NAME,
		]);
		$row = $result->Fetch();

		return is_array($row) ? $row : null;
	}

	public static function ensureSchedule(): void
	{
		$schedule = self::getSchedule();
		if ($schedule === null || (int)$schedule['AGENT_INTERVAL'] !== self::INTERVAL) {
			self::install();
		}
	}

	public static function run(): string
	{
		Events::ensureRegistered();

		// Массовый обход — отдельная задача: он должен сохранять курсор,
		// даже когда отправка IndexNow временно выключена в настройках.
		if (Loader::includeModule('iblock')) {
			Backfill::processStep();
		} else {
			\AddMessage2Log('Для массового обхода IndexNow требуется модуль iblock.', Config::MODULE_ID);
		}

		if (!Config::isActive()) {
			return self::NAME;
		}

		$bySite = [];
		foreach (Queue::getBatch(Config::getBatchSize()) as $row) {
			$bySite[$row['SITE_ID']][$row['BATCH_LIMIT']][] = $row;
		}

		$client = new IndexnowClient();
		$remainingSplits = self::SPLIT_REQUEST_LIMIT;
		foreach ($bySite as $siteId => $groups) {
			foreach ($groups as $rows) {
				self::send($client, (string)$siteId, $rows, $remainingSplits);
			}
		}

		History::prune();
		return self::NAME;
	}

	/** @param array<int, array{ID:int, URL:string, SITE_ID:string, BATCH_LIMIT:int}> $rows */
	private static function send(IndexnowClient $client, string $siteId, array $rows, int &$remainingSplits): void
	{
		$result = $client->submit($siteId, array_column($rows, 'URL'));
		$ids = array_column($rows, 'ID');
		$status = (int)($result->getData()['status'] ?? 0);
		if ($result->isSuccess()) {
			History::recordAccepted($rows, $status);
			Queue::acknowledge($ids);
			return;
		}

		if ($status === IndexnowClient::UNPROCESSABLE_STATUS && count($rows) > 1 && $remainingSplits >= 2) {
			$remainingSplits -= 2;
			$middle = intdiv(count($rows), 2);
			self::send($client, $siteId, array_slice($rows, 0, $middle), $remainingSplits);
			self::send($client, $siteId, array_slice($rows, $middle), $remainingSplits);
			return;
		}

		$error = implode('; ', $result->getErrorMessages());
		if ($status === IndexnowClient::UNPROCESSABLE_STATUS) {
			Queue::fail($ids, $error, count($rows) === 1 ? null : self::INTERVAL, max(1, intdiv(count($rows), 2)));
			return;
		}

		$retryDelay = match ($status) {
			400, 403, 405 => 3600,
			429 => 1800,
			default => self::INTERVAL,
		};
		Queue::fail($ids, $error, $retryDelay);
	}
}
