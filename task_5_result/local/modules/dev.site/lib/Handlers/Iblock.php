<?php

namespace Dev\Site\Handlers;

use Bitrix\Main\Loader;

class Iblock
{
    private static $writingLog = false;

    public static function onAfterAdd(&$fields)
    {
        self::writeLog($fields, true);
    }

    public static function onAfterUpdate(&$fields)
    {
        self::writeLog($fields, false);
    }

    /**
     * One LOG element per source element. An update refreshes the same log.
     * Reading the persisted source is important: Update may receive partial fields.
     */
    private static function writeLog(array $fields, $isNew)
    {
        if (self::$writingLog || empty($fields['ID'])) {
            return;
        }
        if (array_key_exists('RESULT', $fields) && !$fields['RESULT']) {
            return;
        }

        try {
            if (!Loader::includeModule('iblock')) {
                return;
            }
            $logId = self::getLogIblockId();
            if (!$logId) {
                return;
            }
            $source = \CIBlockElement::GetList([], [
                'ID' => (int) $fields['ID'],
                'CHECK_PERMISSIONS' => 'N',
            ], false, false, [
                'ID', 'IBLOCK_ID', 'IBLOCK_SECTION_ID', 'NAME', 'DATE_CREATE', 'TIMESTAMP_X',
            ])->Fetch();
            if (!$source || (int) $source['IBLOCK_ID'] === $logId) {
                return;
            }
            $iblock = \CIBlock::GetByID($source['IBLOCK_ID'])->Fetch();
            // Do not log any IBlock whose exact code is LOG.
            if (!$iblock || $iblock['CODE'] === 'LOG') {
                return;
            }

            self::$writingLog = true;
            try {
                $sectionId = self::getOrCreateLogSection($logId, $iblock);
                $sourceSectionId = (int) $source['IBLOCK_SECTION_ID'];
                if (!$sourceSectionId) {
                    // For elements with multiple bindings prefer the main section,
                    // otherwise deterministically select the first bound section.
                    $groups = \CIBlockElement::GetElementGroups($source['ID'], true, [
                        'ID', 'IBLOCK_ID',
                    ]);
                    $ids = [];
                    while ($group = $groups->Fetch()) {
                        if ((int) $group['IBLOCK_ID'] === (int) $source['IBLOCK_ID']) {
                            $ids[] = (int) $group['ID'];
                        }
                    }
                    if ($ids) {
                        sort($ids, SORT_NUMERIC);
                        $sourceSectionId = $ids[0];
                    }
                }

                $visited = [];
                $path = [$iblock['NAME']];
                if ($sourceSectionId) {
                    $path = array_merge($path, self::getSectionNamesRecursive(
                        $sourceSectionId,
                        (int) $source['IBLOCK_ID'],
                        $visited
                    ));
                }
                $path[] = $source['NAME'];
                $xmlId = 'dev_site_log_' . $source['IBLOCK_ID'] . '_' . $source['ID'];
                $existing = \CIBlockElement::GetList([], [
                    'IBLOCK_ID' => $logId,
                    '=XML_ID' => $xmlId,
                    'CHECK_PERMISSIONS' => 'N',
                ], false, ['nTopCount' => 1], ['ID'])->Fetch();
                $date = $isNew ? $source['DATE_CREATE'] : $source['TIMESTAMP_X'];
                $logFields = [
                    'IBLOCK_ID' => $logId,
                    'IBLOCK_SECTION_ID' => $sectionId,
                    'XML_ID' => $xmlId,
                    'NAME' => (string) $source['ID'],
                    'ACTIVE' => 'Y',
                    'ACTIVE_FROM' => $date ?: \ConvertTimeStamp(time(), 'FULL'),
                    'PREVIEW_TEXT' => implode(' -> ', $path),
                    'PREVIEW_TEXT_TYPE' => 'text',
                ];
                $element = new \CIBlockElement();
                if ($existing) {
                    $ok = $element->Update((int) $existing['ID'], $logFields);
                } else {
                    $ok = $element->Add($logFields);
                }
                if (!$ok) {
                    throw new \RuntimeException('Cannot save LOG element: ' . $element->LAST_ERROR);
                }
            } finally {
                self::$writingLog = false;
            }
        } catch (\Throwable $error) {
            // Logging errors must not break the operation on the source element.
            \AddMessage2Log($error->getMessage(), 'dev.site');
        }
    }

    public static function getLogIblockId()
    {
        $rs = \CIBlock::GetList(['ID' => 'ASC'], [
            '=CODE' => 'LOG',
            'CHECK_PERMISSIONS' => 'N',
        ]);
        while ($iblock = $rs->Fetch()) {
            if ($iblock['CODE'] === 'LOG') {
                return (int) $iblock['ID'];
            }
        }
        return 0;
    }

    private static function getOrCreateLogSection($logId, array $iblock)
    {
        $xmlId = 'dev_site_source_iblock_' . $iblock['ID'];
        $section = \CIBlockSection::GetList([], [
            'IBLOCK_ID' => $logId,
            '=XML_ID' => $xmlId,
            'CHECK_PERMISSIONS' => 'N',
        ], false, ['ID', 'NAME', 'CODE'])->Fetch();
        if (!$section) {
            // Allow reuse of a matching manually created root section.
            $section = \CIBlockSection::GetList(['ID' => 'ASC'], [
                'IBLOCK_ID' => $logId,
                'SECTION_ID' => false,
                '=NAME' => $iblock['NAME'],
                '=CODE' => (string) $iblock['CODE'],
                'CHECK_PERMISSIONS' => 'N',
            ], false, ['ID', 'NAME', 'CODE'])->Fetch();
        }
        $values = [
            'IBLOCK_ID' => $logId,
            'IBLOCK_SECTION_ID' => false,
            'ACTIVE' => 'Y',
            'NAME' => $iblock['NAME'],
            'CODE' => (string) $iblock['CODE'],
            'XML_ID' => $xmlId,
        ];
        $writer = new \CIBlockSection();
        if ($section) {
            if (!$writer->Update((int) $section['ID'], $values)) {
                throw new \RuntimeException('Cannot update LOG section: ' . $writer->LAST_ERROR);
            }
            return (int) $section['ID'];
        }
        $id = $writer->Add($values);
        if (!$id) {
            throw new \RuntimeException('Cannot create LOG section: ' . $writer->LAST_ERROR);
        }
        return (int) $id;
    }

    /** Recursion: first the parent chain, then the current section. */
    private static function getSectionNamesRecursive($sectionId, $iblockId, array &$visited)
    {
        if (!$sectionId || isset($visited[$sectionId])) {
            return [];
        }
        $visited[$sectionId] = true;
        $section = \CIBlockSection::GetByID($sectionId)->Fetch();
        if (!$section || (int) $section['IBLOCK_ID'] !== $iblockId) {
            return [];
        }
        $names = self::getSectionNamesRecursive(
            (int) $section['IBLOCK_SECTION_ID'], $iblockId, $visited
        );
        $names[] = $section['NAME'];
        return $names;
    }
}
