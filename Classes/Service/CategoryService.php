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
            return $this->buildRecursiveCategoriesTree($rows, $currentLanguage);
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
     * @return Category[]
     */
    private function findCategories(int $pid, int $language, array $sorting): array
    {
        return $this->categoryRepository->findBy(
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
            $parent = $byUid[$category->getParent()?->getUid()] ?? null;
            while ($parent !== null && !isset($visited[$parent->getUid()])) {
                $visited[$parent->getUid()] = true;
                foreach ($languageIds as $languageId) {
                    if ($languageId > 0 && !isset($translated[$languageId][$parent->getUid()])) {
                        $missing[$languageId] = '« ' . $parent->getTitle() . ' »'
                            . (isset($missing[$languageId]) ? ' › ' . $missing[$languageId] : '');
                    }
                }
                $parent = $byUid[$parent->getParent()?->getUid()] ?? null;
            }
            $category->setMissingParents($missing);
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
            $parents[$category->getUid()] = (int)$category->getParent()?->getUid();
        }
        $keep = [];
        $ranks = [];
        foreach ($translations as $rank => $translation) {
            $ranks[$translation->getLocalizedUid()] = $rank;
            // Extbase exposes the uid of the default language record, or the own uid without translation parent
            $uid = $translation->getUid();
            $nodes[$uid] = $translation;
            $parents[$uid] ??= (int)$translation->getParent()?->getUid();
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
     * @param array $categories
     * @param int $language
     * @return array
     */
    private function buildRecursiveCategoriesTree(array $categories, int $language): array
    {
        $backendUser = BackendUserUtility::getBackendUser();
        $expandedNodes = $backendUser->uc['w3c_categorymanager']['expandedNodes'] ?? [];

        $tree = [];
        foreach ($categories as $category) {
            $parent = $category->getParent()?->getUid();

            if (empty($parent)) {
                $tree[] = $this->buildTreeNode($categories, $category, $expandedNodes, $language);
            }
        }

        return $tree;
    }

    /**
     * @param array $categories
     * @param Category $category
     * @param array $expandedNodes
     * @param int $language
     * @return Category
     */
    private function buildTreeNode(array $categories, Category $category, array $expandedNodes, int $language): Category
    {
        $category->setExpanded(in_array($category->getUid(), $expandedNodes, true));

        $children = [];
        foreach ($categories as $child) {
            $parent = $child->getParent()?->getUid();

            if ($parent === $category->getUid()) {
                $children[] = $this->buildTreeNode($categories, $child, $expandedNodes, $language);
            }
        }

        $category->setChildren($children);

        return $category;
    }
}
