<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use W3code\W3cCategoryManager\Domain\Model\Category;
use W3code\W3cCategoryManager\Domain\Repository\CategoryRepository;
use W3code\W3cCategoryManager\Service\CategoryService;
use W3code\W3cCategoryManager\Tests\Functional\AbstractCategoryTestCase;

final class CategoryServiceTest extends AbstractCategoryTestCase
{
    private const SORTING = ['sortingBy' => 'sorting', 'direction' => 'ASC'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->logInAsAdmin();
    }

    #[Test]
    public function defaultLanguageTreeFollowsParentsAndSorting(): void
    {
        self::assertSame([
            'Fruits' => ['Pommes' => [], 'Agrumes' => ['Citrons' => []], 'Bananes' => []],
            'Légumes' => [],
            'Épices' => [],
            'Orpheline' => [],
        ], $this->getTree(0));
    }

    #[Test]
    public function translatedTreeKeepsUntranslatedParentAtItsPlace(): void
    {
        self::assertSame([
            'Fruit' => ['Apples' => [], 'Agrumes (untranslated)' => ['Lemons' => []], 'Bananas' => []],
            'Vegetables' => [],
        ], $this->getTree(1));
    }

    #[Test]
    public function untranslatedParentWithoutPrecedingSiblingComesFirst(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_category')
            ->update('sys_category', ['sorting' => 150], ['uid' => 3]);

        self::assertSame(['Agrumes (untranslated)', 'Apples', 'Bananas'], array_keys($this->getTree(1)['Fruit']));
    }

    #[Test]
    public function treeIsSortedByTitleIgnoringAccents(): void
    {
        $sorting = ['sortingBy' => 'title', 'direction' => 'ASC'];

        self::assertSame(['Agrumes (untranslated)', 'Apples', 'Bananas'], array_keys($this->getTree(1, $sorting)['Fruit']));
    }

    #[Test]
    public function expandedStateIsRestoredForTranslations(): void
    {
        $GLOBALS['BE_USER']->uc['w3c_categorymanager']['expandedNodes'] = [11, 3];
        $fruit = $this->get(CategoryService::class)->getCategories(2, 1, self::SORTING, [0, 1])[0];

        self::assertTrue($fruit->getExpanded());
        self::assertSame([false, true, false], array_map(static fn(Category $child): bool => $child->getExpanded(), $fruit->getChildren()));
    }

    #[Test]
    public function untranslatedLanguagesAndMissingParentsAreSet(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_category')->delete('sys_category', ['uid' => 11]);
        $fruits = $this->get(CategoryService::class)->getCategories(2, 0, self::SORTING, [0, 1])[0];
        [$apples, $citrus] = $fruits->getChildren();

        self::assertSame([1], $fruits->getUntranslatedLanguages());
        self::assertSame([], $apples->getUntranslatedLanguages());
        self::assertSame([], $fruits->getMissingParents());
        self::assertSame([1 => '« Fruits »'], $apples->getMissingParents());
        self::assertSame([1 => '« Fruits » › « Agrumes »'], $citrus->getChildren()[0]->getMissingParents());
    }

    #[Test]
    public function missingParentsAreTranslatedHidden(): void
    {
        self::assertSame([], $this->get(CategoryService::class)->translateMissingParents(4, 1));

        $translations = $this->get(CategoryRepository::class)->findTranslationUids(3);
        self::assertSame([1], array_keys($translations));
        self::assertSame('Agrumes', $this->getField($translations[1], 'title'));
        self::assertSame(1, (int)$this->getField($translations[1], 'hidden'));
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function parentsDataProvider(): iterable
    {
        yield 'top level' => [4, 0, true];
        yield 'other branch' => [4, 6, true];
        yield 'itself' => [1, 1, false];
        yield 'own descendant' => [1, 4, false];
        yield 'other page' => [4, 10, false];
        yield 'translation as parent' => [4, 16, false];
        yield 'moved translation' => [14, 6, false];
        yield 'unknown parent' => [4, 999, false];
        yield 'deleted parent' => [4, 8, false];
    }

    #[Test]
    #[DataProvider('parentsDataProvider')]
    public function parentIsValidated(int $uid, int $parent, bool $expected): void
    {
        self::assertSame($expected, $this->get(CategoryService::class)->isValidParent($uid, $parent));
    }

    #[Test]
    public function movingToAnotherParentAlsoMovesTranslations(): void
    {
        self::assertSame([], $this->get(CategoryService::class)->move(2, 6, 2, 6));

        self::assertSame(['Agrumes', 'Bananes'], array_keys($this->getTree(0)['Fruits']));
        self::assertSame(['Pommes' => []], $this->getTree(0)['Légumes']);
        self::assertSame(['Apples' => []], $this->getTree(1)['Vegetables']);
        self::assertSame(16, (int)$this->getField(12, 'parent'));
    }

    #[Test]
    public function movingToAnotherParentAlsoMovesHiddenTranslations(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_category')
            ->update('sys_category', ['hidden' => 1], ['uid' => 12]);

        self::assertSame([], $this->get(CategoryService::class)->move(2, 6, 2, 6));
        self::assertSame(16, (int)$this->getField(12, 'parent'));
    }

    #[Test]
    public function movingBelowUntranslatedParentKeepsTranslationInTree(): void
    {
        self::assertSame([], $this->get(CategoryService::class)->move(2, 7, 2, 7));

        self::assertSame(['Apples' => []], $this->getTree(1)['Épices (untranslated)']);
        self::assertSame(7, (int)$this->getField(12, 'parent'));
    }

    #[Test]
    public function movingWithoutParentOnlyChangesThePosition(): void
    {
        self::assertSame([], $this->get(CategoryService::class)->move(2, 5, 2));

        self::assertSame(['Agrumes', 'Bananes', 'Pommes'], array_keys($this->getTree(0)['Fruits']));
    }

    private function getTree(int $language, array $sorting = self::SORTING): array
    {
        return $this->toArray($this->get(CategoryService::class)->getCategories(2, $language, $sorting, [0, 1]));
    }

    /**
     * @param Category[] $categories
     */
    private function toArray(array $categories): array
    {
        $tree = [];
        foreach ($categories as $category) {
            $tree[$category->getTitle() . ($category->getTranslated() ? '' : ' (untranslated)')] = $this->toArray($category->getChildren());
        }

        return $tree;
    }
}
