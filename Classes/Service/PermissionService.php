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
 * What the current backend user may do with categories
 */
class PermissionService
{
    private const TABLE = 'sys_category';

    public function mayHide(int $uid): bool
    {
        $record = BackendUtility::getRecord(self::TABLE, $uid, 'pid,sys_language_uid');
        if ($record === null) {
            return false;
        }

        $backendUser = BackendUserUtility::getBackendUser();
        if ($backendUser->isAdmin()) {
            return true;
        }

        $pid = (int)$record['pid'];
        $page = $pid > 0 ? BackendUtility::getRecord('pages', $pid) : null;

        return $page !== null
            && $backendUser->check('tables_modify', self::TABLE)
            && $backendUser->check('non_exclude_fields', self::TABLE . ':hidden')
            && $backendUser->checkLanguageAccess((int)$record['sys_language_uid'])
            && $backendUser->isInWebMount($pid) !== null
            && $backendUser->doesUserHaveAccess($page, Permission::CONTENT_EDIT);
    }
}
