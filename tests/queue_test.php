<?php

namespace Bitrix\Main {
	final class Application
	{
		public static array $queries = [];

		public static function getConnection(): object
		{
			return new class {
				public function queryExecute(string $sql): void
				{
					Application::$queries[] = $sql;
				}
			};
		}
	}
}

namespace Bitrix\Main\DB {
	// supports the same placeholders as the Bitrix class
	final class SqlExpression
	{
		private array $args;

		public function __construct(private string $sql, mixed ...$args)
		{
			$this->args = $args;
		}

		public function compile(): string
		{
			$args = $this->args;
			$sql = preg_replace_callback('/\?([#sifv]?)/', static function (array $match) use (&$args): string {
				$value = array_shift($args);

				return match (true) {
					$value === null => 'NULL',
					$match[1] === 'i' => (string)(int)$value,
					$match[1] === 's' => "'" . addslashes($value) . "'",
					default => throw new \RuntimeException("Unexpected placeholder $match[0]."),
				};
			}, $this->sql);

			return $args === [] ? $sql : throw new \RuntimeException('Unused SQL arguments.');
		}
	}
}

namespace {
	require dirname(__DIR__) . '/lib/queue.php';

	\K4t\Indexnow\Queue::acknowledge([1, 2]);
	\K4t\Indexnow\Queue::fail([3, 4], 'HTTP 422', null, 1);
	[$delete, $update] = \Bitrix\Main\Application::$queries;
	if (!str_ends_with($delete, 'WHERE ID IN (1,2)')
		|| !str_contains($update, 'INTERVAL NULL SECOND')
		|| !str_ends_with($update, 'LEAST(BATCH_LIMIT, 1) WHERE ID IN (3,4)')) {
		throw new RuntimeException('Accepted and failed URLs must be updated by their IDs.');
	}

	echo "IndexNow queue updates OK\n";
}
