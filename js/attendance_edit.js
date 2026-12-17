/*
 * صفحة تعديل حضور — ربط عناصر الفورم بحساب الساعات (window.AttendanceCalc)
 */
(function () {
function calculateHours() {
    const employeeIdInput = document.getElementById('employee_id');
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');
    const overtimeHoursInput = document.getElementById('overtime_hours');
    const lateHoursInput = document.getElementById('late_hours');
    const overtimeHoursHidden = document.getElementById('overtime_hours_hidden');
    const lateHoursHidden = document.getElementById('late_hours_hidden');
    const employeeType = employeeIdInput.getAttribute('data-employee-type');
    const workingHours = parseFloat(employeeIdInput.getAttribute('data-working-hours') || 8);

    const result = window.AttendanceCalc.detailed(checkInInput.value, checkOutInput.value, employeeType, workingHours);
    overtimeHoursInput.value = result.overtimeHours.toFixed(2);
    lateHoursInput.value = result.lateHours.toFixed(2);
    overtimeHoursHidden.value = result.overtimeHours.toFixed(2);
    lateHoursHidden.value = result.lateHours.toFixed(2);
}

document.getElementById('check_in').addEventListener('input', calculateHours);
document.getElementById('check_out').addEventListener('input', calculateHours);
document.addEventListener('DOMContentLoaded', calculateHours);

})();
