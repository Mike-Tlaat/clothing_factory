/*
 * صفحة إضافة حضور — ربط عناصر الفورم بحساب الساعات (window.AttendanceCalc)
 */
(function () {
function updateEmployeeType() {
    const select = document.getElementById('employee_id');
    const employeeTypeDisplay = document.getElementById('employee_type_display');
    const selectedOption = select.options[select.selectedIndex];
    const employeeType = selectedOption ? selectedOption.getAttribute('data-employee-type') : '';
    employeeTypeDisplay.value = employeeType === 'production' ? 'إنتاج' : employeeType === 'regular' ? 'عادي' : '';
    calculateHours();
}

function calculateHours() {
    const select = document.getElementById('employee_id');
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');
    const overtimeHoursInput = document.getElementById('overtime_hours');
    const lateHoursInput = document.getElementById('late_hours');
    const selectedOption = select.options[select.selectedIndex];
    const employeeType = selectedOption ? selectedOption.getAttribute('data-employee-type') : '';
    const workingHours = selectedOption ? parseFloat(selectedOption.getAttribute('data-working-hours') || 8) : 8;

    const result = window.AttendanceCalc.detailed(checkInInput.value, checkOutInput.value, employeeType, workingHours);
    overtimeHoursInput.value = result.overtimeHours.toFixed(2);
    lateHoursInput.value = result.lateHours.toFixed(2);
}

// Add event listeners to update hours when inputs change
document.getElementById('employee_id').addEventListener('change', calculateHours);
document.getElementById('check_in').addEventListener('input', calculateHours);
document.getElementById('check_out').addEventListener('input', calculateHours);

// Initial calculation if fields are pre-filled
document.addEventListener('DOMContentLoaded', calculateHours);

// فلترة القائمة المنسدلة للموظفين
document.getElementById('employee_search').addEventListener('input', function() {
    const searchValue = this.value.trim().toLowerCase();
    const select = document.getElementById('employee_id');
    const options = select.getElementsByTagName('option');

    for (let i = 0; i < options.length; i++) {
        const text = options[i].text.toLowerCase();
        const value = options[i].value;
        options[i].style.display = (value === '' || text.includes(searchValue)) ? '' : 'none';
    }
});

// فلترة التسجيلات في الجدول
document.getElementById('attendance_search').addEventListener('input', function() {
    const searchValue = this.value.trim().toLowerCase();
    const table = document.querySelector('table');
    const rows = table.getElementsByTagName('tr');

    for (let i = 1; i < rows.length; i++) {
        const cells = rows[i].getElementsByTagName('td');
        const name = cells[0] ? cells[0].textContent.toLowerCase() : '';
        const employeeId = cells[1] ? cells[1].textContent.toLowerCase() : '';
        const date = cells[2] ? cells[2].textContent.toLowerCase() : '';
        rows[i].style.display = (name.includes(searchValue) || employeeId.includes(searchValue) || date.includes(searchValue)) ? '' : 'none';
    }
});

window.updateEmployeeType = updateEmployeeType;
})();
