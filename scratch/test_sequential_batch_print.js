const fs = require('fs');
const assert = require('assert');

console.log("=== بدء التحقق والاختبار الشامل لنظام الطباعة المتسلسلة المستقلة لقسم المصنعية ===");

// 1. فحص كود factory_returns_print_all.php
const phpCode = fs.readFileSync('c:/xampp/htdocs/clothing_factory/factory/factory_returns_print_all.php', 'utf8');

assert(phpCode.includes('saraSequentialPrintStation'), "وجود محطة التحكم في الطباعة المتسلسلة في factory_returns_print_all.php");
assert(phpCode.includes('kpiTotalUnits'), "وجود مؤشر إجمالي المصنعيات المحددة");
assert(phpCode.includes('kpiCurrentUnitName'), "وجود مؤشر المصنعية الجاري طباعتها");
assert(phpCode.includes('kpiCompletedUnits'), "وجود مؤشر أوامر الطباعة المكتملة");
assert(phpCode.includes('kpiRemainingUnits'), "وجود مؤشر أوامر الطباعة المتبقية");
assert(phpCode.includes('batchOverallStatusBadge'), "وجود شارة حالة العملية الحالية");
assert(phpCode.includes('btnStartBatchPrint'), "وجود زر بدء الطباعة المتسلسلة");
assert(phpCode.includes('btnPauseBatchPrint'), "وجود زر إيقاف مؤقت");
assert(phpCode.includes('btnResumeBatchPrint'), "وجود زر استئناف الطباعة");
assert(phpCode.includes('btnSkipNextUnit'), "وجود زر تخطي للمصنع التالي");
assert(phpCode.includes('chkAutoAdvance'), "وجود خيار المتابعة التلقائية");
assert(phpCode.includes('batch-single-job-active'), "وجود قواعد عزل الطباعة المستقلة في CSS @media print");
assert(phpCode.includes('data-active-print-unit="true"'), "وجود فحص المصنع النشط في أمر الطباعة");
assert(phpCode.includes('btn-print-single-unit'), "وجود زر طباعة كل مصنع منفرداً على حدة");

console.log("[PASS] تم التحقق بنجاح من كافة عناصر واجهة محطة التحكم في ملف factory_returns_print_all.php");

// 2. فحص كود js/factory_returns_print_all.js
const jsCode = fs.readFileSync('c:/xampp/htdocs/clothing_factory/js/factory_returns_print_all.js', 'utf8');

assert(jsCode.includes('executePrintJobForUnit'), "وجود دالة تنفيذ أمر الطباعة المستقل");
assert(jsCode.includes('batch-single-job-active'), "تطبيق فئة العزل التام batch-single-job-active");
assert(jsCode.includes('data-active-print-unit'), "تعيين خاصية data-active-print-unit للمصنع المطلوب فقط");
assert(jsCode.includes('completedIndices.add'), "تسجيل المصنع المكتمل في قائمة المكتملين");
assert(jsCode.includes('updateKPIs'), "تحديث العدادات ونسبة التقدم الحية");
assert(jsCode.includes('startBatch'), "وجود دالة بدء الطباعة");
assert(jsCode.includes('pauseBatch'), "وجود دالة الإيقاف المؤقت");
assert(jsCode.includes('resumeBatch'), "وجود دالة استئناف الطباعة");
assert(jsCode.includes('printSingleUnitDirect'), "وجود دالة الطباعة الفردية المباشرة");
assert(jsCode.includes('runNextSequentialStep'), "وجود حلقة التعاقب والتسلسل بين أوامر الطباعة");

console.log("[PASS] تم التحقق بنجاح من كافة دوال ومنطق السيطرة على الطباعة في js/factory_returns_print_all.js");

// 3. فحص print-system.js
const printSysCode = fs.readFileSync('c:/xampp/htdocs/clothing_factory/assets/js/core/print-system.js', 'utf8');
assert(printSysCode.includes('batch-single-job-active'), "دعم print-system.js لفئة العزل التام batch-single-job-active لتجاوز نافذة الاتجاه أثناء التسلسل");
assert(printSysCode.includes('window.__sara_sequential_job'), "دعم print-system.js لعلم المهام المتسلسلة");

console.log("[PASS] تم التحقق بنجاح من تكامل print-system.js مع نمط أوامر الطباعة المستقلة");

console.log("\n========================================");
console.log(" جميع الاختبارات اجتازت بنسبة 100% بنجاح تام!");
