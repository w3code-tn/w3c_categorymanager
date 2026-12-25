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
        $result = [
            'success' => false,
            'message' => LocalizationUtility::translate('category.hide.notAllowed'),
        ];

        if ($uid > 0 && $this->permissionService->mayHide($uid)) {
            // The DataHandler enforces the permissions of the user
            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start(['sys_category' => [$uid => ['hidden' => $hidden]]], []);
            $dataHandler->process_datamap();

            if ((int)(BackendUtility::getRecord('sys_category', $uid, 'hidden')['hidden'] ?? -1) === $hidden) {
                $result = [
                    'success' => true,
                    'message' => LocalizationUtility::translate('category.success'),
                    'uid' => $uid,
                    'hidden' => $hidden,
                ];
            }
        }

        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));

        return $response;

    }

    /**
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     * @throws \JsonException
     */
    public function toggleExpandAction(ServerRequestInterface $request): ResponseInterface
    {
        $uid = (int)($request->getParsedBody()['uid'] ?? $request->getQueryParams()['uid'] ?? null);
        $expanded = (int)($request->getParsedBody()['state'] ?? $request->getQueryParams()['state'] ?? null);

        if ($uid > 0) {
            $backendUser = BackendUserUtility::getBackendUser();
            $expandedNodes = $backendUser->uc['w3c_categorymanager']['expandedNodes'] ?? [];

            if ($expanded) {
                if (!$expandedNodes || !in_array($uid, $expandedNodes)) {
                    $expandedNodes[] = $uid;
                }
            } else {
                if ($expandedNodes && in_array($uid, $expandedNodes)) {
                    $key = array_search($uid, $expandedNodes);
                    if ($key !== false) {
                        unset($expandedNodes[$key]);
                    }
                }
            }

            $backendUser->uc['w3c_categorymanager']['expandedNodes'] = $expandedNodes;
            $backendUser->writeUC();

            $result = [
                'success' => true,
                'uid' => $uid,
                'expanded' => $expanded,
            ];
        } else {
            $result = [
                'success' => false,
            ];
        }

        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));

        return $response;
    }

    public function moveAction(ServerRequestInterface $request): ResponseInterface
    {
        $cutUid = (int)$request->getParsedBody()['cutUid'];
        $targetUid = (int)$request->getParsedBody()['targetUid'];
        $pid = (int)$request->getParsedBody()['pid'];

        if ($cutUid > 0 && $targetUid >= 0) {

            $cmd = [];
            $cmd['sys_category'][$cutUid]['move'] = - $targetUid;
            if ($targetUid === 0) {
                $cmd['sys_category'][$cutUid]['move'] = $pid;
            }

            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start([], $cmd);
            $dataHandler->process_cmdmap();

            $result = [
                'success' => true,
                'uid' => $cutUid,
                'target' => $targetUid,
                'pid' => $pid,
            ];
        } else {
            $result = [
                'success' => false,
            ];
        }

        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
        $response->getBody()->write(json_encode($result, JSON_THROW_ON_ERROR));

        return $response;
    }

}
