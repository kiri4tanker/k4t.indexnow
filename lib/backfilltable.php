<?php

namespace K4t\Indexnow;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\StringField;

final class BackfillTable extends DataManager
{
	public static function getTableName(): string
	{
		return 'b_k4t_indexnow_backfill';
	}

	public static function getMap(): array
	{
		return [
			(new IntegerField('IBLOCK_ID'))
				->configurePrimary(),
			(new IntegerField('ELEMENT_CURSOR'))
				->configureRequired()
				->configureDefaultValue(0),
			(new IntegerField('SECTION_CURSOR'))
				->configureRequired()
				->configureDefaultValue(0),
			(new StringField('ELEMENTS_DONE'))
				->configureRequired()
				->configureSize(1)
				->configureDefaultValue('N'),
			(new StringField('SECTIONS_DONE'))
				->configureRequired()
				->configureSize(1)
				->configureDefaultValue('N'),
			(new DatetimeField('UPDATED_AT'))
				->configureRequired()
				->configureDefaultValueNow(),
		];
	}
}
