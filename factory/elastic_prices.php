<?php
require_once __DIR__ . '/../header.php';
require_once __DIR__ . '/../config.php';
$factory_id = intval($_GET['factory_id'] ?? 0);
$back_url = $factory_id ? "factory_details.php?id=$factory_id" : "factories_index.php";
$self = "elastic_prices.php" . ($factory_id ? "?factory_id=$factory_id&" : "?");
$general_url = "elastic_prices.php";
$page_title = 'أسعار الأستك';
$specific_title = 'أسعار أستك المصنع';
$general_title = 'أسعار الأستك العامة';
$page_icon = 'fa-tags';
$price_items = ['استك (سعر الكيلو)' => ['key'=>'elastic_kg','unit'=>'kg']];
require __DIR__ . '/material_prices_page.inc.php';
require_once __DIR__ . '/../footer.php';
