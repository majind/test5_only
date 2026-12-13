<?php

use Bitrix\Main\EventManager;
use Bitrix\Main\Loader;

if (Loader::includeModule('dev.site')) {
    $eventManager = EventManager::getInstance();
    $eventManager->addEventHandlerCompatible(
        'iblock',
        'OnAfterIBlockElementAdd',
        ['Dev\\Site\\Handlers\\Iblock', 'onAfterAdd']
    );
    $eventManager->addEventHandlerCompatible(
        'iblock',
        'OnAfterIBlockElementUpdate',
        ['Dev\\Site\\Handlers\\Iblock', 'onAfterUpdate']
    );
}
