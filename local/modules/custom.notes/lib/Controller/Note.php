<?php
namespace Custom\Notes\Controller;

use Bitrix\Main\Engine\ActionFilter;
use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\CurrentUser;
use Bitrix\Main\Error;
use Custom\Notes\NoteRepository;

class Note extends Controller
{
    public function configureActions(): array
    {
        return [
            "create" => [
                "prefilters" => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
            "update" => [
                "prefilters" => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
            "updateStatus" => [
                "prefilters" => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
            "delete" => [
                "prefilters" => [
                    new ActionFilter\Authentication(),
                    new ActionFilter\HttpMethod([ActionFilter\HttpMethod::METHOD_POST]),
                    new ActionFilter\Csrf(),
                ],
            ],
        ];
    }

    public function createAction(string $title, string $body = "", string $status = "NEW"): array
    {
        $userId = (int)CurrentUser::get()->getId();
        $res = NoteRepository::create([
            "TITLE" => $title,
            "BODY" => $body,
            "STATUS" => $status,
        ], $userId);

        if (!$res["ok"]) {
            $this->addError(new Error($res["error"]));
            return [];
        }

        $note = NoteRepository::getById((int)$res["id"]);
        return ["item" => $note];
    }

    public function updateAction(int $id, string $title, string $body = "", string $status = "NEW"): array
    {
        $res = NoteRepository::update($id, [
            "TITLE" => $title,
            "BODY" => $body,
            "STATUS" => $status,
        ]);

        if (!$res["ok"]) {
            $this->addError(new Error($res["error"]));
            return [];
        }

        $note = NoteRepository::getById($id);
        return ["item" => $note];
    }

    public function updateStatusAction(int $id, string $status): array
    {
        $res = NoteRepository::update($id, ["STATUS" => $status]);
        if (!$res["ok"]) {
            $this->addError(new Error($res["error"]));
            return [];
        }

        $note = NoteRepository::getById($id);
        return ["item" => $note];
    }

    public function deleteAction(int $id): array
    {
        $res = NoteRepository::delete($id);
        if (!$res["ok"]) {
            $this->addError(new Error($res["error"]));
            return [];
        }

        return ["deletedId" => $id];
    }
}
