<?php

namespace K4t\Indexnow;

use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;

final class IndexnowClient
{
	private const ENDPOINT = 'https://yandex.com/indexnow';
	public const UNPROCESSABLE_STATUS = 422;

	public function submit(string $siteId, array $urls): Result
	{
		$result = new Result();
		$host = SiteResolver::getHost($siteId);
		$key = $host === null ? null : KeyManager::ensure($siteId);

		if ($host === null || $key === null || $urls === []) {
			return $result->addError(new Error('Не удалось определить домен сайта или создать ключ IndexNow.'));
		}

		$http = new HttpClient([
			'socketTimeout' => 10,
			'streamTimeout' => 20,
		]);
		$http->setPrivateIp(false);
		$http->setHeader('Content-Type', 'application/json; charset=utf-8');

		$payload = Json::encode([
			'host' => $host,
			'key' => $key,
			'keyLocation' => Config::getScheme() . '://' . $host . '/' . $key . '.txt',
			'urlList' => array_values($urls),
		]);
		$response = $http->post(self::ENDPOINT, $payload);

		if ($response === false) {
			return $result->addError(new Error('Ошибка соединения с IndexNow: ' . implode('; ', $http->getError())));
		}

		$status = $http->getStatus();
		$result->setData(['status' => $status]);
		if ($status === 202) {
			return $result->addError(new Error('IndexNow вернул HTTP 202: ключ ожидает проверки. URL останутся в очереди для повторной отправки.'));
		}

		if (!self::isAcceptedStatus($status)) {
			return $result->addError(new Error('IndexNow вернул HTTP ' . $status . ': ' . self::shorten($response)));
		}

		return $result;
	}

	public static function isAcceptedStatus(int $status): bool
	{
		return $status === 200;
	}

	private static function shorten(string $value): string
	{
		return function_exists('mb_substr') ? mb_substr($value, 0, 500) : substr($value, 0, 500);
	}
}
