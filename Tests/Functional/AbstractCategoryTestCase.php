<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Tests\Functional;

use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Default language tree of the fixture (page 2), * = not translated to English:
 *
 * Fruits (1)
 *   Pommes (2)
 *   Agrumes* (3)
 *     Citrons (4)
 *   Bananes (5)
 * Légumes (6)
 * Épices* (7)
 * Orpheline* (9), its parent is deleted
 */
abstract class AbstractCategoryTestCase extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = ['w3code/w3c-categorymanager'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Categories.csv');
        $this->get(SiteWriter::class)->write('main', [
            'rootPageId' => 1,
            'base' => '/',
            'languages' => [
                ['languageId' => 0, 'title' => 'Français', 'enabled' => true, 'base' => '/', 'locale' => 'fr_FR.UTF-8'],
                ['languageId' => 1, 'title' => 'English', 'enabled' => true, 'base' => '/en/', 'locale' => 'en_US.UTF-8'],
            ],
        ]);
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
    }

    protected function logInAsAdmin(): void
    {
        $this->logIn(1);
    }

    /**
     * @param array<string, string> $groupRights overrides the rights of the group
     */
    protected function logInAsEditor(array $groupRights = []): void
    {
        if ($groupRights !== []) {
            $this->getConnectionPool()->getConnectionForTable('be_groups')->update('be_groups', $groupRights, ['uid' => 1]);
        }
        $this->logIn(2);
    }

    protected function getField(int $uid, string $field): int|string|null
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_category');
        $queryBuilder->getRestrictions()->removeAll();
        $value = $queryBuilder->select($field)->from('sys_category')
            ->where($queryBuilder->expr()->eq('uid', $uid))
            ->executeQuery()
            ->fetchOne();

        return $value === false ? null : $value;
    }

    private function logIn(int $uid): void
    {
        $backendUser = $this->setUpBackendUser($uid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }
}
