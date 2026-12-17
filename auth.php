<?php
require_once __DIR__ . '/config.php';

if (!defined('ASSET_BASE')) {
    $rootDir = __DIR__;
    $currentDir = isset($_SERVER['SCRIPT_FILENAME']) ? dirname(realpath($_SERVER['SCRIPT_FILENAME']) ?: $_SERVER['SCRIPT_FILENAME']) : $rootDir;
    $relative = str_replace('\\', '/', substr($currentDir, strlen($rootDir)));
    $relative = trim($relative, '/');
    $depth = $relative === '' ? 0 : substr_count($relative, '/') + 1;
    define('ASSET_BASE', str_repeat('../', $depth));
}

if (!isset($_SESSION['user_id']) && basename($_SERVER['PHP_SELF']) !== 'index.php' && basename($_SERVER['PHP_SELF']) !== 'forgot_password.php') {
    header('Location: ' . ASSET_BASE . 'index.php');
    exit;
}
