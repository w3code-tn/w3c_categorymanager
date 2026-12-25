<?php

declare(strict_types=1);

/*
 * This file is part of the "w3c_categorymanager" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace W3code\W3cCategoryManager\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;
use W3code\W3cCategoryManager\Service\CategoryService;
use W3code\W3cCategoryManager\Service\PermissionService;
use W3code\W3cCategoryManager\Utility\BackendUserUtility;
use W3code\W3cCategoryManager\Utility\LocalizationUtility;

/**
 * Class AjaxModuleController
 *
 * @author Mehdi Guermazi <mehdi.guermazi@w3code.tn>
 * @author Haythem Daoud <haythem.daoud@w3code.tn>
 */
#[AsController]
class AjaxModuleController extends ActionController
{
    public function __construct(
        protected CategoryService $categoryService,
        protected PermissionService $permissionService
    ) {}

    /**
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     * @throws \JsonException
     */
    public function toggleHideAction(ServerRequestInterface $request): ResponseInterface
    {
        $uid = (int)($request->getParsedBody()['uid'] ?? 0);
        $hidden = (int)(bool)($request->getParsedBody()['hidden'] ?? false);

        // The DataHandler silently ignores fields the user has no access to
        if ($uid <= 0 || !$this->permissionService->mayHide($uid)) {
            return $this->createResult([LocalizationUtility::translate('category.hide.notAllowed')]);
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_category' => [$uid => ['hidden' => $hidden]]], []);
        $dataHandler->process_datamap();

        // Errors may only concern translations the user has no access to, so rely on the stored value
        $isStored = (int)(BackendUtility::getRecord('sys_category', $uid, 'hidden')['hidden'] ?? -1) === $hidden;

        return $this->createResult($isStored ? [] : ($dataHandler->errorLog ?: [LocalizationUtility::translate('category.hide.notAllowed')]), [
            'message' => LocalizationUtility::translate('category.success'),
            'uid' => $uid,
            'hidden' => $hidden,
        ]);
    }

    /**
     * Store the expanded state (0 or 1) of one or more categories, indexed by uid.
     *
     * @throws \JsonException
     */
    public function toggleExpandAction(ServerRequestInterface $request): ResponseInterface
    {
        $states = $request->getParsedBody()['states'] ?? null;
        if (!is_array($states)) {
            return $this->createResult(['Invalid parameters.']);
        }

        $backendUser = BackendUserUtility::getBackendUser();
        $expandedNodes = array_fill_keys($backendUser->uc['w3c_categorymanager']['expandedNodes'] ?? [], true);
        foreach ($states as $uid => $expanded) {
            if ($expanded) {
                $expandedNodes[(int)$uid] = true;
            } else {
                unset($expandedNodes[(int)$uid]);
            }
        }

        $backendUser->uc['w3c_categorymanager']['expandedNodes'] = array_keys($expandedNodes);
        $backendUser->writeUC();

        return $this->createResult([]);
    }

    /**
     * Create the missing translations of all parents of a category.
     *
     * @throws \JsonException
     */
    public function translateParentsAction(ServerRequestInterface $request): ResponseInterface
    {
        $uid = (int)($request->getParsedBody()['uid'] ?? 0);
        $language = (int)($request->getParsedBody()['language'] ?? 0);

        if ($uid <= 0 || $language <= 0) {
            $errors = ['Invalid parameters.'];
        } elseif (!$this->permissionService->mayEditField('hidden')) {
            // Without this right the parents would be published with the title of the default language
            $errors = [LocalizationUtility::translate('category.translateParents.hiddenNotAllowed')];
        } else {
            $errors = $this->categoryService->translateMissingParents($uid, $language);
        }

        return $this->createResult($errors);
    }

    /**
     * @throws \JsonException
     */
    public function moveAction(ServerRequestInterface $request): ResponseInterface
    {
        $cutUid = (int)($request->getParsedBody()['cutUid'] ?? 0);
        $targetUid = (int)($request->getParsedBody()['targetUid'] ?? 0);
        $pid = (int)($request->getParsedBody()['pid'] ?? 0);

        if ($cutUid <= 0 || $targetUid < 0) {
            return $this->createResult(['Invalid parameters.']);
        }

        // Without "parent" the category only changes its position
        $parent = $request->getParsedBody()['parent'] ?? null;
        if ($parent !== null && !$this->categoryService->isValidParent($cutUid, (int)$parent)) {
            return $this->createResult([LocalizationUtility::translate('category.move.invalidParent')]);
        }

        $errors = $this->categoryService->move($cutUid, $targetUid, $pid, $parent === null ? null : (int)$parent);

        return $this->createResult($errors, [
            'uid' => $cutUid,
            'target' => $targetUid,
            'pid' => $pid,
        ]);
    }

    /**
     * @param string[] $errors
     * @param array<string, mixed> $data returned on success
     * @throws \JsonException
     */
    private function createResult(array $errors, array $data = []): ResponseInterface
    {
        $result = $errors === []
            ? ['success' => true] + $data
            : ['success' => false, 'message' => implode("\n", array_unique($errors))];

        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));

        return $response;
    }
}
