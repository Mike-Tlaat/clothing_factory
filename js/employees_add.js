/*
 * employees_add.php — منطق الصفحة (مستخرج تلقائيًا، بدون أي قيم PHP ديناميكية).
 */
(function () {
function toggleOvertimeField() {
    const employeeType = document.getElementById('employee_type').value;
    const overtimeField = document.getElementById('overtime_field');
    if (employeeType === 'production') {
        overtimeField.style.display = 'none';
        overtimeField.querySelector('input').value = '';
    } else {
        overtimeField.style.display = 'block';
        updateOvertimeRate();
    }
}

function updateOvertimeRate() {
    const workingHours = parseFloat(document.querySelector('input[name="working_hours"]').value);
    const dailySalary = parseFloat(document.querySelector('input[name="daily_salary"]').value);
    const overtimeInput = document.getElementById('overtime_hourly_rate');

    if (!workingHours || !dailySalary || workingHours <= 0 || dailySalary <= 0) {
        overtimeInput.value = '';
        return;
    }

    const baseHourly = dailySalary / workingHours;
    overtimeInput.value = (baseHourly * 1.5).toFixed(2);
}

// Run on page load to set initial state
document.addEventListener('DOMContentLoaded', () => {
    toggleOvertimeField();
    document.querySelector('input[name="working_hours"]').addEventListener('input', updateOvertimeRate);
    document.querySelector('input[name="daily_salary"]').addEventListener('input', updateOvertimeRate);
});

window.toggleOvertimeField = toggleOvertimeField;
})();
