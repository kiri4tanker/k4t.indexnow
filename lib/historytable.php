<?php

namespace K4t\Indexnow;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;

final class HistoryTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_k4t_indexnow_history';
	}

	public static function getMap(): array
	{
		return [
			(new IntegerField('ID'))
				->configurePrimary()
				->configureAutocomplete(),
			(new StringField('URL'))
				->configureRequired()
				->configureSize(2048)
				->addValidator(new LengthValidator(min: 1, max: 2048)),
			(new StringField('SITE_ID'))
				->configureRequired()
				->configureSize(50),
			(new IntegerField('HTTP_STATUS'))
				->configureRequired(),
			(new DatetimeField('SENT_AT'))
				->configureRequired()
				->configureDefaultValueNow(),
		];
	}
}
