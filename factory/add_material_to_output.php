<?php
// تم إلغاء قسم "الخامات" نهائيًا من شاشة الخروج (لم يعد بندًا يمكن إضافته).
// هذا الملف أُبقي عليه فقط لإعادة توجيه أي رابط قديم بأمان، بدون أي فورم أو إمكانية تعديل جديدة.
require_once __DIR__ . '/../auth.php';
$factory_id = intval($_GET["factory_id"] ?? 0);
header("Location: factory_outputs.php?factory_id=" . $factory_id);
exit;
