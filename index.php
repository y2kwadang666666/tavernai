<?php
/**
 * TavernAI 路由入口
 *
 * 作用：按 cookie `wb_lang`（cn | en，默认 cn）把请求分发到对应的页面文件。
 *
 * 为什么这里必须先加载 config.php：
 *   cn-page.php / en-page.php 的登录页副标题使用 APP_VERSION 常量（config.php:51 定义），
 *   而这两个页面文件自身不含任何 require。若入口不加载，PHP 会在渲染登录框之前抛出
 *   "Undefined constant APP_VERSION" 并终止，登录页只剩上半截（无输入框/按钮）。
 *   这正是 17ae8b3（"Align app & README version to 1.0.0"）引入的回归：
 *   该提交给页面加了版本号显示，却没有在调用链的任何位置建立这个依赖。
 *   本项目其余入口 api.php / install.php / import_cards.php / batch_translate.php
 *   都是同一模式（首部 require config.php），此处补齐即可，不改动任何原有逻辑。
 *   必须用 require_once：config.php 内含函数定义（_tavern_load_env / _tavern_cfg），
 *   重复 include 会触发 "Cannot redeclare"。
 *
 * 关联模块：
 *   config.php   —— 环境配置（DB_* / UPLOAD_DIR / APP_VERSION / 时区），本入口只消费常量
 *   cn-page.php  —— 中文界面，引用 APP_VERSION 显示版本号
 *   en-page.php  —— 英文界面，引用 APP_VERSION 显示版本号
 *   本入口不直接使用 DB_*；数据库连接由 api.php 在处理接口请求时按需建立。
 *
 * 不可破坏的行为：
 *   - wb_lang=en 必须路由到英文页，其余一律中文页
 *   - 任何情况下不得跳过 api.php 的鉴权（登录态校验仍在 api.php 内，Fail-Closed）
 */
require_once __DIR__ . '/config.php';

// 语言路由：cookie wb_lang = cn | en，默认 cn
$lang = (isset($_COOKIE['wb_lang']) && $_COOKIE['wb_lang'] === 'en') ? 'en' : 'cn';
if ($lang === 'en') {
    require __DIR__ . '/en-page.php';
} else {
    require __DIR__ . '/cn-page.php';
}
