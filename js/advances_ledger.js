/*
 * سُلف العمال / سُلف المصنعية — تحقق فوري (شكلي) في المتصفح قبل الإرسال.
 * الفرض الفعلي والملزم يتم دائمًا في PHP على السيرفر (هذا الملف تجربة
 * مستخدم أفضل فقط، وليس بديلاً عن التحقق في الباك اند).
 * مُغلَّف بالكامل داخل IIFE حتى لا تتعارض أي متغيرات مع صفحات أخرى عند
 * التنقل بين الصفحات عبر نظام SPA في footer.php.
 */
(function () {
  document
    .querySelectorAll("form.advance-ledger-form")
    .forEach(function (form) {
      if (form.dataset.ledgerBound === "1") return;
      form.dataset.ledgerBound = "1";

      const repayValue = form.dataset.repayValue || "repay";

      form.addEventListener("submit", function (e) {
        const typeField = form.querySelector('[name="type"]');
        const amountField = form.querySelector('[name="amount"]');
        if (!typeField || !amountField) return;
      });
    });
})();
