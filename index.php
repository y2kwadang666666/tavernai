<?php
// 语言路由：cookie wb_lang = cn | en，默认 cn
$lang = (isset($_COOKIE['wb_lang']) && $_COOKIE['wb_lang'] === 'en') ? 'en' : 'cn';
if ($lang === 'en') {
    require __DIR__ . '/en-page.php';
} else {
    require __DIR__ . '/cn-page.php';
}
