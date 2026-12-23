<?php
$dir = getenv('LAB_TEST_DIR');
return [
    'dsn'=>'sqlite:'.$dir.'/test.db','private'=>$dir.'/assets','public'=>$dir.'/www/play',
    'origin'=>getenv('LAB_TEST_URL'),'user'=>'tester','passwordHash'=>getenv('LAB_HASH'),
    'secret'=>getenv('LAB_SECRET'),'redirect'=>'https://chatgpt.com/connector_platform_oauth_redirect'
];
