<?php

use W3code\W3cCategoryManager\Controller\AjaxModuleController;

return [
    'w3c_categorymanager_toggle_hide' => [
        'path' => '/module/W3cCategoryManager/ToggleHide',
        'methods' => ['POST'],
        'target' => AjaxModuleController::class . '::toggleHideAction',
        'inheritAccessFromModule' => 'content_w3ccategorymanager',
    ],
    'w3c_categorymanager_toggle_expand' => [
        'path' => '/module/W3cCategoryManager/ToggleExpand',
        'methods' => ['POST'],
        'target' => AjaxModuleController::class . '::toggleExpandAction',
        'inheritAccessFromModule' => 'content_w3ccategorymanager',
    ],
    'w3c_categorymanager_move' => [
        'path' => '/w3c/W3cCategoryManager/move',
        'methods' => ['POST'],
        'target' => AjaxModuleController::class . '::moveAction',
        'inheritAccessFromModule' => 'content_w3ccategorymanager',
    ],
    'w3c_categorymanager_translate_parents' => [
        'path' => '/module/W3cCategoryManager/TranslateParents',
        'methods' => ['POST'],
        'target' => AjaxModuleController::class . '::translateParentsAction',
        'inheritAccessFromModule' => 'content_w3ccategorymanager',
    ],
];
