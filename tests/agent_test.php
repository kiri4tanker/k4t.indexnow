<?php

namespace Bitrix\Main {
	final class Loader
	{
		public static bool $iblockLoaded = false;

		public static function includeModule(string $id): bool
		{
			return self::$iblockLoaded = $id === 'iblock';
		}
	}
}

namespace K4t\Indexnow {
	final class Backfill
	{
		public static function processStep(): void
		{
			if (!\Bitrix\Main\Loader::$iblockLoaded) {
				throw new \RuntimeException('The backfill ran before loading iblock.');
			}
		}
	}

	final class Events
	{
		public static function ensureRegistered(): void {}
	}

	final class Config
	{
		public static function isActive(): bool
		{
			return true;
		}

		public static function getBatchSize(): int
		{
			return 1000;
		}
	}

	final class Queue
	{
		public static array $rows;
		public static array $accepted = [];
		public static array $failed = [];

		public static function getBatch(int $size): array
		{
			return self::$rows;
		}

		public static function acknowledge(array $ids): void
		{
			array_push(self::$accepted, ...$ids);
		}

		public static function fail(array $ids, string $error, ?int $delay, int $limit = 10000): void
		{
			self::$failed[] = [$ids, $error, $delay, $limit];
		}
	}

	final class History
	{
		public static function recordAccepted(array $rows, int $status): void {}

		public static function prune(): void {}
	}

	final class IndexnowClient
	{
		public const UNPROCESSABLE_STATUS = 422;
		public static array $requests = [];

		public function submit(string $siteId, array $urls): object
		{
			self::$requests[] = [$siteId, $urls];
			$status = match (true) {
				in_array('https://example.test/rejected', $urls, true) => 422,
				$siteId === 's2' => 429,
				$siteId === 's3' => 202,
				default => 200,
			};
			return new class($status) {
				public function __construct(private int $status) {}

				public function getData(): array
				{
					return ['status' => $this->status];
				}

				public function isSuccess(): bool
				{
					return $this->status === 200;
				}

				public function getErrorMessages(): array
				{
					return ['HTTP ' . $this->status];
				}
			};
		}
	}

	require dirname(__DIR__) . '/lib/agent.php';

	Queue::$rows = [
		['ID' => 1, 'URL' => 'https://example.test/rejected', 'SITE_ID' => 's1', 'BATCH_LIMIT' => 10000],
		['ID' => 2, 'URL' => 'https://example.test/accepted', 'SITE_ID' => 's1', 'BATCH_LIMIT' => 10000],
		['ID' => 3, 'URL' => 'https://other.test/page', 'SITE_ID' => 's2', 'BATCH_LIMIT' => 10000],
		['ID' => 4, 'URL' => 'https://pending.test/page', 'SITE_ID' => 's3', 'BATCH_LIMIT' => 10000],
	];
	Agent::run();
	if (Queue::$accepted !== [2] || Queue::$failed !== [
		[[1], 'HTTP 422', null, 1],
		[[3], 'HTTP 429', 1800, 10000],
		[[4], 'HTTP 202', 600, 10000],
	]) {
		throw new \RuntimeException('Unexpected acknowledgement, rejection or retry delay.');
	}

	$rejected = Queue::$rows[0];
	Queue::$rows = array_map(static fn(int $id): array => ['ID' => $id] + $rejected, range(1, 64));
	Queue::$failed = [];
	IndexnowClient::$requests = [];
	Agent::run();
	if (count(IndexnowClient::$requests) !== 9 || array_column(Queue::$failed, 3) !== [2, 2, 4, 8, 16]) {
		throw new \RuntimeException('A rejected batch must be split within the request budget and retried in smaller groups.');
	}

	echo "IndexNow agent retries OK\n";
}
