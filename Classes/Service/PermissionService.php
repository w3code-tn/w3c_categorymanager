<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use W3code\W3cCategoryManager\Utility\BackendUserUtility;

/**
 * What the current backend user may do with categories. Used to explain refusals and to hide useless buttons:
 * the DataHandler enforces the permissions when writing.
 */
class PermissionService
{
    private const TABLE = 'sys_category';

    /**
     * @return array{edit: bool, hide: bool, translate: bool}
     */
    public function getPermissions(int $pid, int $language): array
    {
        $edit = $this->mayEdit($pid) && BackendUserUtility::getBackendUser()->checkLanguageAccess($language);

        return [
            'edit' => $edit,
            'hide' => $edit && $this->mayEditField('hidden'),
            // The form drops the language fields if the user has no access to them, creating a default language category
            'translate' => $this->mayEdit($pid)
                && $this->mayEditField('sys_language_uid')
                && $this->mayEditField('l10n_parent'),
        ];
    }

    public function mayHide(int $uid): bool
    {
        $record = BackendUtility::getRecord(self::TABLE, $uid, 'pid,sys_language_uid');

        return $record !== null && $this->getPermissions((int)$record['pid'], (int)$record['sys_language_uid'])['hide'];
    }

    public function mayEditField(string $field): bool
    {
        return !($GLOBALS['TCA'][self::TABLE]['columns'][$field]['exclude'] ?? false)
            || BackendUserUtility::getBackendUser()->check('non_exclude_fields', self::TABLE . ':' . $field);
    }

    private function mayEdit(int $pid): bool
    {
        $backendUser = BackendUserUtility::getBackendUser();
        if ($backendUser->isAdmin()) {
            return true;
        }
        $page = $pid > 0 ? BackendUtility::getRecord('pages', $pid) : null;

        return $page !== null
            && $backendUser->check('tables_modify', self::TABLE)
            && $backendUser->isInWebMount($pid) !== null
            && $backendUser->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }
}
