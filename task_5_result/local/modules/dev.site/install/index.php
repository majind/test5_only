<?php

use Bitrix\Main\ModuleManager;

class dev_site extends CModule
{
    public $MODULE_ID = 'dev.site';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME = 'Тренировочный модуль';
    public $MODULE_DESCRIPTION = 'Задание 5: журнал изменений элементов и очистка старых логов.';
    public $PARTNER_NAME = 'dev';
    public $PARTNER_URI = '';

    public function __construct()
    {
        $arModuleVersion = [];
        include __DIR__ . '/version.php';
        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
    }

    public function DoInstall()
    {
        global $APPLICATION;
        if (!ModuleManager::isModuleInstalled('iblock')) {
            $APPLICATION->ThrowException('Для установки необходим модуль iblock.');
            return false;
        }
        ModuleManager::registerModule($this->MODULE_ID);
        return true;
    }

    public function DoUninstall()
    {
        CAgent::RemoveModuleAgents($this->MODULE_ID);
        ModuleManager::unRegisterModule($this->MODULE_ID);
        // LOG data and init.php are deliberately preserved.
        return true;
    }
}
