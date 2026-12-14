<?php
namespace Custom\Notes;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Type\DateTime;

class NoteRepository
{
    public const ALLOWED_STATUSES = ["NEW", "WORK", "DONE"];

    public static function getList(array $params = []): array
    {
        $limit = (int)($params["limit"] ?? Option::get("custom.notes", "page_size", 20));
        if ($limit <= 0) {
            $limit = 20;
        }

        $queryParams = [
            "select" => $params["select"] ?? ["ID", "TITLE", "BODY", "STATUS", "CREATED_BY", "DATE_CREATE", "DATE_UPDATE"],
            "order"  => $params["order"] ?? ["ID" => "DESC"],
            "limit"  => $limit,
        ];

        if (!empty($params["filter"]) && is_array($params["filter"])) {
            $queryParams["filter"] = $params["filter"];
        }

        $result = NoteTable::getList($queryParams);
        return $result->fetchAll();
    }

    public static function getById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $row = NoteTable::getByPrimary($id)->fetch();
        return $row ?: null;
    }

    public static function create(array $data, int $userId = 0): array
    {
        $title = trim((string)($data["TITLE"] ?? ""));
        if ($title === "") {
            return ["ok" => false, "error" => "Заголовок обязателен"];
        }

        $defaultStatus = Option::get("custom.notes", "default_status", "NEW");
        $status = strtoupper(trim((string)($data["STATUS"] ?? $defaultStatus)));
        if (!in_array($status, self::ALLOWED_STATUSES, true)) {
            $status = "NEW";
        }

        $addResult = NoteTable::add([
            "TITLE"       => $title,
            "BODY"        => (string)($data["BODY"] ?? ""),
            "STATUS"      => $status,
            "CREATED_BY"  => $userId,
            "DATE_CREATE" => new DateTime(),
        ]);

        if (!$addResult->isSuccess()) {
            return ["ok" => false, "error" => implode("; ", $addResult->getErrorMessages())];
        }

        return ["ok" => true, "id" => (int)$addResult->getId()];
    }

    public static function update(int $id, array $data): array
    {
        if ($id <= 0) {
            return ["ok" => false, "error" => "Некорректный ID"];
        }

        $fields = ["DATE_UPDATE" => new DateTime()];

        if (array_key_exists("TITLE", $data)) {
            $title = trim((string)$data["TITLE"]);
            if ($title === "") {
                return ["ok" => false, "error" => "Заголовок не может быть пустым"];
            }
            $fields["TITLE"] = $title;
        }

        if (array_key_exists("BODY", $data)) {
            $fields["BODY"] = (string)$data["BODY"];
        }

        if (array_key_exists("STATUS", $data)) {
            $status = strtoupper(trim((string)$data["STATUS"]));
            if (!in_array($status, self::ALLOWED_STATUSES, true)) {
                return ["ok" => false, "error" => "Недопустимый статус"];
            }
            $fields["STATUS"] = $status;
        }

        $updResult = NoteTable::update($id, $fields);
        if (!$updResult->isSuccess()) {
            return ["ok" => false, "error" => implode("; ", $updResult->getErrorMessages())];
        }

        return ["ok" => true, "id" => $id];
    }

    public static function delete(int $id): array
    {
        if ($id <= 0) {
            return ["ok" => false, "error" => "Некорректный ID"];
        }

        $delResult = NoteTable::delete($id);
        if (!$delResult->isSuccess()) {
            return ["ok" => false, "error" => implode("; ", $delResult->getErrorMessages())];
        }

        return ["ok" => true, "id" => $id];
    }
}
