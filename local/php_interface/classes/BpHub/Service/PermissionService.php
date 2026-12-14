<?php
namespace BpHub\Service;

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Loader;

class PermissionService
{
    private int $userId;
    private bool $checkAddPermissions;

    public function __construct(int $userId, bool $checkAddPermissions = true)
    {
        $this->userId = $userId;
        $this->checkAddPermissions = $checkAddPermissions;
    }

    public function isCheckEnabled(): bool
    {
        return $this->checkAddPermissions;
    }

    public function canAddSmartProcess(int $entityTypeId): bool
    {
        if (!$this->checkAddPermissions) {
            return true;
        }
        if (!Loader::includeModule('crm')) {
            return false;
        }
        try {
            $userPermissions = Container::getInstance()->getUserPermissions();
            if (method_exists($userPermissions, 'entityType')) {
                return (bool)$userPermissions->entityType()->canAddItems($entityTypeId);
            }
        } catch (\Throwable $e) {
            \AddMessage2Log('BpHub PermissionService smart error: ' . $e->getMessage(), 'bphub');
        }
        return false;
    }

    public function canAddIblockElement(int $iblockId): bool
    {
        if (!$this->checkAddPermissions) {
            return true;
        }
        try {
            return (bool)\CIBlockSectionRights::UserHasRightTo($iblockId, 0, 'section_element_bind');
        } catch (\Throwable $e) {
            \AddMessage2Log('BpHub PermissionService iblock error: ' . $e->getMessage(), 'bphub');
        }
        return false;
    }
}