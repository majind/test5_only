<?php

namespace Dev\Site\Agents;

use Bitrix\Main\Loader;
use Dev\Site\Handlers\Iblock as LogHandler;

class Iblock
{
    /** Keep the 10 latest events globally, not 10 per section. */
    public static function clearOldLogs()
    {
        $nextCall = '\\Dev\\Site\\Agents\\Iblock::clearOldLogs();';
        try {
            if (!Loader::includeModule('iblock')) {
                return $nextCall;
            }
            $logId = LogHandler::getLogIblockId();
            if (!$logId) {
                return $nextCall;
            }
            $result = \CIBlockElement::GetList([
                'ACTIVE_FROM' => 'DESC',
                'ID' => 'DESC',
            ], [
                'IBLOCK_ID' => $logId,
                'CHECK_PERMISSIONS' => 'N',
            ], false, false, ['ID', 'IBLOCK_ID', 'ACTIVE_FROM']);
            $position = 0;
            $deleteIds = [];
            while ($element = $result->Fetch()) {
                $position++;
                if ($position > 10) {
                    $deleteIds[] = (int) $element['ID'];
                }
            }
            foreach ($deleteIds as $id) {
                if (!\CIBlockElement::Delete($id)) {
                    \AddMessage2Log('Cannot delete LOG element ID ' . $id, 'dev.site');
                }
            }
        } catch (\Throwable $error) {
            \AddMessage2Log($error->getMessage(), 'dev.site');
        }
        // Bitrix uses the returned string to schedule the next invocation.
        return $nextCall;
    }
}
