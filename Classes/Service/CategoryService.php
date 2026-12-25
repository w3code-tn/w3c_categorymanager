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
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use W3code\W3cCategoryManager\Domain\Model\Category;
use W3code\W3cCategoryManager\Domain\Repository\CategoryRepository;
use W3code\W3cCategoryManager\Utility\BackendUserUtility;

/**
 * Class CategoryService
 *
 * @author Mehdi Guermazi <mehdi.guermazi@w3code.tn>
 * @author Haythem Daoud <haythem.daoud@w3code.tn>
 */
class CategoryService
{
    protected CategoryRepository $categoryRepository;

    public function __construct(\W3code\W3cCategoryManager\Domain\Repository\CategoryRepository $categoryRepository)
    {
        $this->categoryRepository = $categoryRepository;
    }

    /**
     * @param int $pid
     * @param int $currentLanguage
     * @param array $sorting
     * @param int[] $languageIds languages the categories can be translated to
     * @return array
     */
    public function getCategories(int $pid, int $currentLanguage, array $sorting, array $languageIds = []): array
    {
        $rows = $this->findCategories($pid, $currentLanguage, $sorting);

        if ($currentLanguage <= 0) {
            $this->addMissingParents($rows, $languageIds);
            return $this->buildRecursiveCategoriesTree($rows);
        }

        $defaultRows = $this->findCategories($pid, 0, $sorting);
        $this->addMissingParents($defaultRows, [$currentLanguage]);

        return $this->buildTranslatedTree($defaultRows, $rows, $sorting);
    }

    /**
     * Translate all untranslated parents of a category, from top to bottom.
     * They are created hidden, since they still carry the title of the default language.
     *
     * @return string[] errors reported by the DataHandler
     */
    public function translateMissingParents(int $uid, int $language): array
    {
        $translated = $this->categoryRepository->findTranslatedUidsByLanguage()[$language] ?? [];
        $missing = [];
        $visited = [$uid => true];
        $parent = (int)(BackendUtility::getRecord('sys_category', $uid, 'parent')['parent'] ?? 0);
        while ($parent > 0 && !isset($visited[$parent])) {
            $visited[$parent] = true;
            if (!isset($translated[$parent])) {
                array_unshift($missing, $parent);
            }
            $parent = (int)(BackendUtility::getRecord('sys_category', $parent, 'parent')['parent'] ?? 0);
        }

        foreach ($missing as $parentUid) {
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start([], ['sys_category' => [$parentUid => ['localize' => $language]]]);
            $dataHandler->process_cmdmap();
            $translationUid = (int)($dataHandler->copyMappingArray_merged['sys_category'][$parentUid] ?? 0);
            if ($translationUid === 0 || $dataHandler->errorLog !== []) {
                return $dataHandler->errorLog ?: ['Category ' . $parentUid . ' could not be translated.'];
            }

            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start(['sys_category' => [$translationUid => ['hidden' => 1]]], []);
            $dataHandler->process_datamap();
            if ($dataHandler->errorLog !== []) {
                return $dataHandler->errorLog;
            }
        }

        return [];
    }

    /**
     * A category can be moved below any default language category of the same page, except itself and its descendants.
     *
     * @param int $parent 0 for the top level
     */
    public function isValidParent(int $uid, int $parent): bool
    {
        $category = BackendUtility::getRecord('sys_category', $uid, 'pid,sys_language_uid');
        if ($category === null || (int)$category['sys_language_uid'] > 0) {
            return false;
        }

        $visited = [];
        for ($current = $parent; $current > 0; $current = (int)$record['parent']) {
            $record = BackendUtility::getRecord('sys_category', $current, 'pid,sys_language_uid,parent');
            if ($current === $uid || isset($visited[$current]) || $record === null) {
                return false;
            }
            if ($current === $parent && ($record['pid'] !== $category['pid'] || (int)$record['sys_language_uid'] > 0)) {
                return false;
            }
            $visited[$current] = true;
        }

        return true;
    }

    /**
     * @param int $target uid of the category to place it after, 0 for the first position of the page
     * @param int|null $parent uid of the new parent, null to keep the current one
     * @return string[] errors reported by the DataHandler
     */
    public function move(int $uid, int $target, int $pid, ?int $parent = null): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], ['sys_category' => [$uid => ['move' => $target === 0 ? $pid : -$target]]]);
        $dataHandler->process_cmdmap();
        if ($parent === null || $dataHandler->errorLog !== []) {
            return $dataHandler->errorLog;
        }

        // Like the DataHandler does when localizing: point to the translated parent, if there is one
        $parentTranslations = $parent > 0 ? $this->categoryRepository->findTranslationUids($parent) : [];
        $data = [$uid => ['parent' => $parent]];
        foreach ($this->categoryRepository->findTranslationUids($uid) as $language => $translationUid) {
            $data[$translationUid] = ['parent' => $parentTranslations[$language] ?? $parent];
        }
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_category' => $data], []);
        $dataHandler->process_datamap();

        return $dataHandler->errorLog;
    }

    /**
     * @return Category[]
     */
    private function findCategories(int $pid, int $language, array $sorting): array
    {
        $categories = $this->categoryRepository->findBy(
            // criteria
            [
                'pid' => $pid,
                'sys_language_uid' => $language,
            ],
            // sorting
            [
                $sorting['sortingBy'] => $sorting['direction'],
            ]
        )->toArray();

        $parentUids = $this->categoryRepository->findParentUidsByPid($pid);
        foreach ($categories as $category) {
            $category->setParentUid($parentUids[$category->getLocalizedUid()] ?? 0);
        }

        return $categories;
    }

    /**
     * @param Category[] $categories categories of the default language
     * @param int[] $languageIds
     */
    private function addMissingParents(array $categories, array $languageIds): void
    {
        $translated = $this->categoryRepository->findTranslatedUidsByLanguage();
        $byUid = [];
        foreach ($categories as $category) {
            $byUid[$category->getUid()] = $category;
        }

        foreach ($categories as $category) {
            $missing = [];
            $visited = [$category->getUid() => true];
            $parent = $byUid[$category->getParentUid()] ?? null;
            while ($parent !== null && !isset($visited[$parent->getUid()])) {
                $visited[$parent->getUid()] = true;
                foreach ($languageIds as $languageId) {
                    if ($languageId > 0 && !isset($translated[$languageId][$parent->getUid()])) {
                        $missing[$languageId] = '« ' . $parent->getTitle() . ' »'
                            . (isset($missing[$languageId]) ? ' › ' . $missing[$languageId] : '');
                    }
                }
                $parent = $byUid[$parent->getParentUid()] ?? null;
            }
            $category->setMissingParents($missing);
            $category->setUntranslatedLanguages(array_values(array_filter(
                $languageIds,
                static fn(int $languageId): bool => $languageId > 0 && !isset($translated[$languageId][$category->getUid()])
            )));
        }
    }

    /**
     * Build the tree of a translation. The hierarchy is the one of the default language, whatever the "parent" field
     * of the translations points to. Untranslated categories are kept only if they have translated descendants.
     *
     * @param Category[] $defaultCategories
     * @param Category[] $translations
     * @return Category[]
     */
    private function buildTranslatedTree(array $defaultCategories, array $translations, array $sorting): array
    {
        $expandedNodes = BackendUserUtility::getBackendUser()->uc['w3c_categorymanager']['expandedNodes'] ?? [];

        $nodes = [];
        $parents = [];
        foreach ($defaultCategories as $category) {
            $category->setTranslated(false);
            $nodes[$category->getUid()] = $category;
            $parents[$category->getUid()] = $category->getParentUid();
        }
        $keep = [];
        $ranks = [];
        foreach ($translations as $rank => $translation) {
            $ranks[$translation->getLocalizedUid()] = $rank;
            // Extbase exposes the uid of the default language record, or the own uid without translation parent
            $uid = $translation->getUid();
            $nodes[$uid] = $translation;
            $parents[$uid] ??= $translation->getParentUid();
            for ($current = $uid; $current > 0 && !isset($keep[$current]); $current = $parents[$current] ?? 0) {
                $keep[$current] = true;
            }
        }

        $childrenByParent = [];
        foreach (array_intersect_key($nodes, $keep) as $uid => $node) {
            $node->setExpanded(in_array($node->getLocalizedUid(), $expandedNodes, true));
            $parent = $parents[$uid];
            $childrenByParent[isset($nodes[$parent]) ? $parent : 0][] = $node;
        }

        foreach ($childrenByParent as $parent => $children) {
            $children = $this->sortSiblings($children, $ranks, $sorting);
            $childrenByParent[$parent] = $children;
            if ($parent > 0) {
                $nodes[$parent]->setChildren($children);
            }
        }

        return $childrenByParent[0] ?? [];
    }

    /**
     * The "sorting" values of translations are not comparable with those of the default language. So untranslated
     * categories are placed right after the sibling preceding them in the default language.
     *
     * @param Category[] $siblings untranslated and translated categories, in the order of the default language
     * @param array<int, int> $ranks order of the translations, indexed by record uid
     * @return Category[]
     */
    private function sortSiblings(array $siblings, array $ranks, array $sorting): array
    {
        if ($sorting['sortingBy'] === 'title') {
            $collator = new \Collator('root');
            $direction = $sorting['direction'] === 'DESC' ? -1 : 1;
            usort($siblings, static fn(Category $a, Category $b): int => $direction * (int)$collator->compare($a->getTitle(), $b->getTitle()));
            return $siblings;
        }

        $sorted = array_values(array_filter($siblings, static fn(Category $category): bool => $category->getTranslated()));
        usort($sorted, static fn(Category $a, Category $b): int => $ranks[$a->getLocalizedUid()] <=> $ranks[$b->getLocalizedUid()]);

        $previous = null;
        foreach ($siblings as $category) {
            if (!$category->getTranslated()) {
                $position = $previous === null ? 0 : (int)array_search($previous, $sorted, true) + 1;
                array_splice($sorted, $position, 0, [$category]);
            }
            $previous = $category;
        }

        return $sorted;
    }

    /**
     * @param Category[] $categories
     * @return Category[]
     */
    private function buildRecursiveCategoriesTree(array $categories): array
    {
        $expandedNodes = BackendUserUtility::getBackendUser()->uc['w3c_categorymanager']['expandedNodes'] ?? [];

        $childrenByParent = [];
        foreach ($categories as $category) {
            $category->setExpanded(in_array($category->getUid(), $expandedNodes, true));
            $childrenByParent[$category->getParentUid()][] = $category;
        }
        foreach ($categories as $category) {
            $category->setChildren($childrenByParent[$category->getUid()] ?? []);
        }

        return $childrenByParent[0] ?? [];
    }
}
