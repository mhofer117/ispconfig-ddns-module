<?php
require_once('../../lib/config.inc.php');
require_once('../../lib/app.inc.php');

/** @var app $app */
/** @var auth $auth */
$auth = $app->auth;

/******************************************
 * Begin Form configuration
 ******************************************/

$list_def_file = 'list/ddns_token.list.php';

/******************************************
 * End Form configuration
 ******************************************/

//* Check permissions for module
$auth->check_module_permissions('dns');

$app->uses('listform_actions');

// load custom config for PROXY_HOST variable
$default_config = array('PROXY_HOST' => '');
if (file_exists(dirname(__FILE__) . '/update.config.local.php')) {
    $config_local = include dirname(__FILE__) . '/update.config.local.php';
    $config = array_merge($default_config, $config_local);
} else {
    $config = $default_config;
}
$app->tpl->setVar('PROXY_HOST', $config['PROXY_HOST']);

$new_token = $_SESSION['ddns_new_token_once'] ?? null;
unset($_SESSION['ddns_new_token_once']);
$toCsv = function ($value) {
    return is_array($value) ? implode(',', array_map('strval', $value)) : (string)$value;
};
$app->tpl->setVar('new_token_once', 'n');
if (is_array($new_token) && isset($new_token['token'])
    && preg_match('/^[0-9a-f]{48}$/D', (string)$new_token['token']) === 1) {
    $app->tpl->setVar('new_token_once', 'y');
    $app->tpl->setVar('new_token_value', htmlspecialchars($new_token['token'], ENT_QUOTES, 'UTF-8'));
    $app->tpl->setVar('new_token_zones', htmlspecialchars($toCsv($new_token['zones'] ?? ''), ENT_QUOTES, 'UTF-8'));
    $app->tpl->setVar('new_token_types', htmlspecialchars($toCsv($new_token['types'] ?? ''), ENT_QUOTES, 'UTF-8'));
    $app->tpl->setVar('new_token_records', htmlspecialchars($toCsv($new_token['records'] ?? ''), ENT_QUOTES, 'UTF-8'));
}

// $app->listform_actions->SQLExtWhere = "dns_soa.access = 'REJECT'";
// $app->listform_actions->SQLOrderBy = 'ORDER BY dns_soa.origin';

$app->listform_actions->onLoad();


?>
