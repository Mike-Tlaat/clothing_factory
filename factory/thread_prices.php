<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
$factory_id = intval($_GET['factory_id'] ?? 0);
$back_url = $factory_id ? "factory_details.php?id=$factory_id" : "factories_index.php";
$self = "thread_prices.php" . ($factory_id ? "?factory_id=$factory_id&" : "?");
$general_url = "thread_prices.php";
$page_title = 'أسعار الخيط';
$specific_title = 'أسعار خيط المصنع';
$general_title = 'أسعار الخيط العامة';
$page_icon = 'fa-circle-notch';
$price_items = ['ألوان' => ['key'=>'thread_colors','unit'=>'kg'], 'أبيض وأسود' => ['key'=>'thread_black_white','unit'=>'kg'], 'بكرات مغلفة (شركات)' => ['key'=>'thread_wrapped_rolls','unit'=>'piece']];
require __DIR__ . '/material_prices_page.inc.php';
require_once __DIR__ . '/../footer.php';
