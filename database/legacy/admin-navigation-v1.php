<?php

// Historical catalog identities used during conversion to persisted navigation metadata.
return [
    'retired_controllers' => ['appstorecontroller', 'developercontroller', 'viewpluginscontroller'],
    'retired_identities' => [
        'plugins', 'moduleplugin', 'app-store', 'appstore', 'appdetail', 'appstorenew', 'appinner',
        'appleaderboard', 'applist', 'myapp', 'installprogress', 'developer', 'customerdeveloperlist',
        'applicationlist', 'applicationdetail', 'appchecklist', 'commentlist', 'hotapp', 'highlyrecommended',
    ],
    'retired_paths' => [
        'plugins', 'addons', 'behavior', 'module-plugin', 'app_store', 'app-store', 'app-store/app-list',
        'app-detail', 'app-inner', 'app-leaderboard', 'app-list', 'my-app', 'install-progress',
        'customer-developer', 'application-list', 'application-detail', 'appcheck-list', 'comment-list',
        'hot-app', 'highly-recommended', 'customer-view/developer', 'credit-setting',
    ],
    'retired_links' => [
        'www.doopre.com', 'market.idcsmart.com',
    ],
    'feedback_links' => [
        'market.idcsmart.com/shop#/demand',
        'market.idcsmart.com/shop#/discussion',
        'market.idcsmart.com/shop#/bug-list',
    ],
    'presentation' => array_fill_keys([
        'set', 'config', 'settings', 'resources', 'help', 'helpcenter', 'help-center',
        'app\\admin\\controller\\reportscontroller',
    ], 'dropdown') + array_fill_keys(['client', 'order', 'financial'], 'sidebar'),
    'credit_history_path' => 'credit-management',
    'resource_controller' => 'app\\admin\\controller\\upperreachescontroller',
    'audiences' => ['app\\admin\\controller\\agentintegrationcontroller::index' => 'super_admin'],
];
