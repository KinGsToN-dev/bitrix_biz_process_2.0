<?php
namespace BpHub\Service;

use Bitrix\Main\Loader;

class TasksService
{
    private int $userId;
    private int $limit;

    public function __construct(int $userId, int $limit = 100)
    {
        $this->userId = $userId;
        $this->limit = max(1, $limit);
    }

    public function getPendingTasks(): array
    {
        $tasks = [];
        if (!Loader::includeModule('bizproc')) {
            return $tasks;
        }

        try {
            $dbTasks = \CBPTaskService::GetList(
                ['MODIFIED' => 'DESC'],
                [
                    'USER_ID' => $this->userId,
                    'STATUS' => \CBPTaskStatus::Running,
                ],
                false,
                ['nTopCount' => $this->limit],
                ['ID', 'WORKFLOW_ID', 'NAME', 'DESCRIPTION', 'MODIFIED', 'DOCUMENT_NAME']
            );

            while ($task = $dbTasks->Fetch()) {
                $taskId = (int)$task['ID'];
                $tasks[] = [
                    'ID' => $taskId,
                    'NAME' => (string)($task['NAME'] ?: 'Задание #' . $taskId),
                    'DOCUMENT_NAME' => (string)($task['DOCUMENT_NAME'] ?? ''),
                    'DESCRIPTION' => (string)($task['DESCRIPTION'] ?? ''),
                    'MODIFIED' => (string)($task['MODIFIED'] ?? ''),
                    'TASK_URL' => '/company/personal/bizproc/' . $taskId . '/',
                ];
            }
        } catch (\Throwable $e) {
            \AddMessage2Log('BpHub pending tasks error: ' . $e->getMessage(), 'bphub');
        }

        return $tasks;
    }
}