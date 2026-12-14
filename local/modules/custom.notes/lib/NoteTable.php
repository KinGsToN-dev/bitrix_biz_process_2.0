<?php
namespace Custom\Notes;

use Bitrix\Main\Entity;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\TextField;
use Bitrix\Main\Type\DateTime;

class NoteTable extends Entity\DataManager
{
    public static function getTableName()
    {
        return "b_custom_notes";
    }

    public static function getMap()
    {
        return [
            (new IntegerField("ID"))
                ->configurePrimary(true)
                ->configureAutocomplete(true),

            (new StringField("TITLE"))
                ->configureRequired(true)
                ->configureSize(255),

            (new TextField("BODY")),

            (new StringField("STATUS"))
                ->configureRequired(true)
                ->configureSize(32)
                ->configureDefaultValue("NEW"),

            (new IntegerField("CREATED_BY"))
                ->configureDefaultValue(0),

            (new DatetimeField("DATE_CREATE"))
                ->configureRequired(true)
                ->configureDefaultValue(static function () {
                    return new DateTime();
                }),

            (new DatetimeField("DATE_UPDATE")),
        ];
    }
}
