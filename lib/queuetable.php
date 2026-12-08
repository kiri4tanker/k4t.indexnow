<?php

namespace K4t\Indexnow;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;

final class QueueTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_k4t_indexnow_queue';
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
			(new StringField('URL_HASH'))
				->configureRequired()
				->configureSize(64),
			(new StringField('SITE_ID'))
				->configureRequired()
				->configureSize(50),
			(new IntegerField('ATTEMPTS'))
				->configureRequired()
				->configureDefaultValue(0),
			(new DatetimeField('CREATED_AT'))
				->configureRequired()
				->configureDefaultValueNow(),
			(new DatetimeField('UPDATED_AT'))
				->configureRequired()
				->configureDefaultValueNow(),
			(new DatetimeField('NEXT_ATTEMPT_AT'))
				->configureNullable(),
			(new IntegerField('BATCH_LIMIT'))
				->configureRequired()
				->configureDefaultValue(10000),
			(new TextField('LAST_ERROR'))
				->configureNullable(),
		];
	}
}
