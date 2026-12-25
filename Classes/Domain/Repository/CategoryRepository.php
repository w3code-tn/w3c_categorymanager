<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Domain\Repository;

use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Persistence\Generic\Typo3QuerySettings;
use TYPO3\CMS\Extbase\Persistence\Repository;

/**
 * Class CategoryRepository
 *
 * @author Mehdi Guermazi <mehdi.guermazi@w3code.tn>
 * @author Haythem Daoud <haythem.daoud@w3code.tn>
 */
class CategoryRepository extends Repository
{
    /**
     * @var array<int, array<int, true>>|null
     */
    private ?array $translatedUids = null;

    public function initializeObject(): void
    {
        $querySettings = GeneralUtility::makeInstance(Typo3QuerySettings::class);
        $querySettings->setRespectStoragePage(false);
        $querySettings->setRespectSysLanguage(false);
        $querySettings->setIgnoreEnableFields(true);
        // Records are listed in their own language: overlays would only add two queries per translation
        $querySettings->setLanguageAspect(new LanguageAspect(0, 0, LanguageAspect::OVERLAYS_OFF));
        $this->setDefaultQuerySettings($querySettings);
    }

    /**
     * Uids of the default language categories having a translation, indexed by language id.
     * Loaded once per request.
     *
     * @return array<int, array<int, true>>
     */
    public function findTranslatedUidsByLanguage(): array
    {
        if ($this->translatedUids !== null) {
            return $this->translatedUids;
        }

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('sys_category');
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $rows = $queryBuilder
            ->select('l10n_parent', 'sys_language_uid')
            ->from('sys_category')
            ->where(
                $queryBuilder->expr()->gt('sys_language_uid', 0),
                $queryBuilder->expr()->gt('l10n_parent', 0)
            )
            ->executeQuery();

        $translated = [];
        while ($row = $rows->fetchAssociative()) {
            $translated[(int)$row['sys_language_uid']][(int)$row['l10n_parent']] = true;
        }

        return $this->translatedUids = $translated;
    }

    /**
     * Uids of the translations of a category, indexed by language id.
     *
     * @return array<int, int>
     */
    public function findTranslationUids(int $uid): array
    {
        // Hidden translations have to be found too
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('sys_category');
        $queryBuilder->getRestrictions()->removeAll()->add(GeneralUtility::makeInstance(DeletedRestriction::class));
        $rows = $queryBuilder
            ->select('sys_language_uid', 'uid')
            ->from('sys_category')
            ->where($queryBuilder->expr()->eq('l10n_parent', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAllKeyValue();

        return array_map(intval(...), $rows);
    }

    /**
     * Uid of the default language parent of all categories of a page (all languages), indexed by record uid.
     * It is 0 for categories without parent or whose parent is deleted.
     *
     * @return array<int, int>
     */
    public function findParentUidsByPid(int $pid): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable('sys_category');
        $queryBuilder->getRestrictions()->removeAll();
        $rows = $queryBuilder
            ->select('category.uid', 'parent.uid AS parent_uid', 'parent.l10n_parent AS parent_l10n_parent')
            ->from('sys_category', 'category')
            ->leftJoin(
                'category',
                'sys_category',
                'parent',
                (string)$queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq('parent.uid', $queryBuilder->quoteIdentifier('category.parent')),
                    $queryBuilder->expr()->eq('parent.deleted', 0)
                )
            )
            ->where(
                $queryBuilder->expr()->eq('category.pid', $queryBuilder->createNamedParameter($pid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('category.deleted', 0)
            )
            ->executeQuery();

        $parents = [];
        while ($row = $rows->fetchAssociative()) {
            $parents[(int)$row['uid']] = (int)$row['parent_l10n_parent'] ?: (int)$row['parent_uid'];
        }

        return $parents;
    }
}
