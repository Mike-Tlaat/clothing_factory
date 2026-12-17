/*
 * صفحة الإجازات المدفوعة — تحديد الكل/مسح، فلترة بحث، تأكيد الحذف.
 */
(function () {
  document.addEventListener("DOMContentLoaded", function () {
    const selectAllBtn = document.getElementById("select_all_btn");
    const clearAllBtn = document.getElementById("clear_all_btn");
    const employeeSearchInput = document.getElementById("employee_search");
    const employeeItems = document.querySelectorAll(".employee-item");

    const selectAllLeavesBtn = document.getElementById("select_all_leaves_btn");
    const clearAllLeavesBtn = document.getElementById("clear_all_leaves_btn");
    const leaveCheckboxes = () => document.querySelectorAll(".leave-checkbox");
    const singleLeaveIdInput = document.getElementById("single_leave_id");

    const fromDateInput = document.getElementById("from_date");
    const toDateInput = document.getElementById("to_date");

    function getVisibleEmployeeCheckboxes() {
      const checkboxes = [];
      employeeItems.forEach(function (item) {
        const isVisible = item.style.display !== "none";
        const checkbox = item.querySelector('input[type="checkbox"]');
        if (checkbox && isVisible && !checkbox.disabled) {
          checkboxes.push(checkbox);
        }
      });
      return checkboxes;
    }

    selectAllBtn.addEventListener("click", function () {
      getVisibleEmployeeCheckboxes().forEach(function (checkbox) {
        checkbox.checked = true;
      });
    });

    clearAllBtn.addEventListener("click", function () {
      document
        .querySelectorAll('input[name="employee_ids[]"]')
        .forEach(function (checkbox) {
          checkbox.checked = false;
        });
    });

    if (employeeSearchInput) {
      employeeSearchInput.addEventListener("input", function () {
        const query = employeeSearchInput.value.trim().toLowerCase();
        employeeItems.forEach(function (item) {
          const text = item.textContent.toLowerCase();
          item.style.display = text.includes(query) ? "" : "none";
        });
      });
    }

    if (selectAllLeavesBtn) {
      selectAllLeavesBtn.addEventListener("click", function () {
        leaveCheckboxes().forEach(function (checkbox) {
          checkbox.checked = true;
        });
      });
    }

    if (clearAllLeavesBtn) {
      clearAllLeavesBtn.addEventListener("click", function () {
        leaveCheckboxes().forEach(function (checkbox) {
          checkbox.checked = false;
        });
      });
    }

    document.querySelectorAll(".delete-single-btn").forEach(function (btn) {
      btn.addEventListener("click", function (event) {
        const leaveId = btn.getAttribute("data-leave-id");
        singleLeaveIdInput.value = leaveId;
      });
    });

    const bulkDeleteForm = document.querySelector(
      'form input[name="action"][value="bulk_delete_paid_leave"]',
    )?.form;
    if (bulkDeleteForm) {
      bulkDeleteForm.addEventListener("submit", function (event) {
        event.preventDefault();
        const selected = document.querySelectorAll(
          ".leave-checkbox:checked",
        ).length;
        if (selected === 0) {
          alert("اختر سجل واحد على الأقل للحذف.");
          return;
        }
        window
          .showConfirmDialog({
            title: "تأكيد الحذف الجماعي",
            message:
              "هل تريد حذف كل السجلات المحددة؟ لا يمكن التراجع عن هذا الإجراء.",
            type: "danger",
            confirmText: "حذف السجلات",
            confirmIcon: "fa-trash-alt",
          })
          .then(function (confirmed) {
            if (!confirmed) return;
            bulkDeleteForm.dataset.confirmedBypass = "1";
            bulkDeleteForm.requestSubmit();
          });
      });
    }

    if (fromDateInput && toDateInput) {
      fromDateInput.addEventListener("change", function () {
        if (toDateInput.value && fromDateInput.value > toDateInput.value) {
          toDateInput.value = fromDateInput.value;
        }
      });
    }
  });

  function confirmBulkDelete() {
    return false;
  }

  window.confirmBulkDelete = confirmBulkDelete;
})();
