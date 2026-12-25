<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Tests\Functional\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Core\Http\ServerRequest;
use W3code\W3cCategoryManager\Controller\AjaxModuleController;
use W3code\W3cCategoryManager\Domain\Repository\CategoryRepository;
use W3code\W3cCategoryManager\Tests\Functional\AbstractCategoryTestCase;

final class AjaxModuleControllerTest extends AbstractCategoryTestCase
{
    #[Test]
    public function editorTogglesVisibilityAndHistoryIsWritten(): void
    {
        $this->logInAsEditor();

        self::assertTrue($this->call('toggleHide', ['uid' => 1, 'hidden' => 1])['success']);
        self::assertSame(1, (int)$this->getField(1, 'hidden'));
        self::assertSame(0, (int)$this->getField(11, 'hidden'));
        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable('sys_history')
            ->count('uid', 'sys_history', ['tablename' => 'sys_category', 'recuid' => 1]));
    }

    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function deniedToggleDataProvider(): iterable
    {
        yield 'no access to the field' => [['non_exclude_fields' => ''], 1];
        yield 'no access to the table' => [['tables_modify' => ''], 1];
        yield 'page not in the mounts' => [['db_mountpoints' => '3'], 1];
        yield 'language not allowed' => [['allowed_languages' => '0'], 11];
        yield 'unknown category' => [[], 999];
    }

    #[Test]
    #[DataProvider('deniedToggleDataProvider')]
    public function visibilityIsNotChangedWithoutPermission(array $groupRights, int $uid): void
    {
        $this->logInAsEditor($groupRights);
        $result = $this->call('toggleHide', ['uid' => $uid, 'hidden' => 1]);

        self::assertFalse($result['success']);
        self::assertNotSame('', $result['message']);
        self::assertSame(0, (int)$this->getField($uid, 'hidden'));
    }

    #[Test]
    public function visibilityIsChangedWhenOnlyTheTranslationIsNotAllowed(): void
    {
        $this->logInAsEditor(['allowed_languages' => '0']);

        self::assertTrue($this->call('toggleHide', ['uid' => 1, 'hidden' => 1])['success']);
        self::assertSame(1, (int)$this->getField(1, 'hidden'));
        self::assertSame(0, (int)$this->getField(11, 'hidden'));
    }

    #[Test]
    public function editorMovesCategoryToAnotherParent(): void
    {
        $this->logInAsEditor();

        self::assertTrue($this->call('move', ['cutUid' => 2, 'targetUid' => 6, 'pid' => 2, 'parent' => 6])['success']);
        self::assertSame(6, (int)$this->getField(2, 'parent'));
    }

    #[Test]
    public function refusedMoveIsReported(): void
    {
        $this->logInAsEditor(['tables_modify' => '']);
        $result = $this->call('move', ['cutUid' => 2, 'targetUid' => 6, 'pid' => 2, 'parent' => 6]);

        self::assertFalse($result['success']);
        self::assertNotSame('', $result['message']);
        self::assertSame(1, (int)$this->getField(2, 'parent'));
        self::assertSame(200, (int)$this->getField(2, 'sorting'));
    }

    #[Test]
    public function categoryIsNotMovedBelowItsDescendant(): void
    {
        $this->logInAsAdmin();

        self::assertFalse($this->call('move', ['cutUid' => 1, 'targetUid' => 4, 'pid' => 2, 'parent' => 4])['success']);
        self::assertSame(0, (int)$this->getField(1, 'parent'));
        self::assertSame(100, (int)$this->getField(1, 'sorting'));
    }

    #[Test]
    public function parentsAreNotTranslatedWithoutAccessToHiddenField(): void
    {
        $this->logInAsEditor(['non_exclude_fields' => 'sys_category:sys_language_uid,sys_category:l10n_parent']);

        self::assertFalse($this->call('translateParents', ['uid' => 4, 'language' => 1])['success']);
        self::assertSame([], $this->get(CategoryRepository::class)->findTranslationUids(3));
    }

    #[Test]
    public function expandedStatesAreMerged(): void
    {
        $this->logInAsEditor();
        $GLOBALS['BE_USER']->uc['w3c_categorymanager']['expandedNodes'] = [1, 3];

        self::assertTrue($this->call('toggleExpand', ['states' => ['3' => '0', '6' => '1']])['success']);
        self::assertSame([1, 6], $GLOBALS['BE_USER']->uc['w3c_categorymanager']['expandedNodes']);
    }

    #[Test]
    public function moduleHasToBeGranted(): void
    {
        $this->logInAsEditor(['groupMods' => '']);

        self::assertFalse($this->get(ModuleProvider::class)->accessGranted('content_w3ccategorymanager', $GLOBALS['BE_USER']));
    }

    private function call(string $action, array $body): array
    {
        $request = (new ServerRequest('https://example.com/typo3/', 'POST'))->withParsedBody($body);
        $response = $this->get(AjaxModuleController::class)->{$action . 'Action'}($request);

        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
