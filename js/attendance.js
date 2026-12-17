/*
 * حسابات ساعات الحضور (تأخير/أوفر تايم) — معاينة فورية في المتصفح فقط.
 * الحساب الرسمي والملزم يتم دائمًا في PHP على السيرفر وقت الحفظ (في
 * attendance_index.php وattendance_edit.php)، بنفس هذه المعادلة بالضبط؛
 * هذا الملف لعرض نفس الناتج للمستخدم فورًا قبل الإرسال.
 *
 * ملحوظة: كانت هناك معادلة أخرى أبسط ومختلفة في صفحة "إضافة حضور" (وفي
 * ميزة "تعديل جماعي" التي أُزيلت)، لكن تم توحيدهما على هذه المعادلة فقط
 * (معادلة "تعديل حضور") بناءً على طلب صريح.
 */
(function () {
    const REQUIRED = window.REQUIRED_CHECK_IN || { production: '', regular: '' };

    function calculateHoursDetailed(checkIn, checkOut, employeeType, workingHours) {
        let overtimeHours = 0;
        let lateHours = 0;
        workingHours = parseFloat(workingHours) || 8;
        if (!checkIn) return { overtimeHours: 0, lateHours: 0 };

        const checkInClean = (checkIn || '').trim();
        const checkOutClean = (checkOut || '').trim();

        const checkInTime = new Date(`1970-01-01T${checkInClean.length === 5 ? checkInClean + ':00' : checkInClean}`);

        // إذا لم يسجل الانصراف أو كان فارغاً:
        // وقت الحضور هو وقت الانصراف ويتم خصم ساعات اليوم كاملة
        let hasCheckOut = false;
        let checkOutTime = null;
        if (checkOutClean !== '') {
            checkOutTime = new Date(`1970-01-01T${checkOutClean.length === 5 ? checkOutClean + ':00' : checkOutClean}`);
            if (checkOutTime < checkInTime) {
                checkOutTime = new Date(`1970-01-02T${checkOutClean.length === 5 ? checkOutClean + ':00' : checkOutClean}`);
            }
            if ((checkOutTime - checkInTime) > 60000) {
                hasCheckOut = true;
            }
        }

        if (!hasCheckOut) {
            return { overtimeHours: 0, lateHours: workingHours };
        }

        if (employeeType === 'production') {
            if (REQUIRED.production) {
                const reqStr = REQUIRED.production.length === 5 ? REQUIRED.production + ':00' : REQUIRED.production;
                const requiredTime = new Date(`1970-01-01T${reqStr}`);
                let scheduledEnd = new Date(requiredTime.getTime() + workingHours * 3600000);
                let arrivalDelay = 0;

                if (checkInTime < requiredTime) {
                    const earlyArrival = (requiredTime - checkInTime) / 3600000;
                    scheduledEnd = new Date(scheduledEnd.getTime() - earlyArrival * 3600000);
                } else if (checkInTime > requiredTime) {
                    arrivalDelay = (checkInTime - requiredTime) / 3600000;
                }

                if (checkOutTime <= scheduledEnd) {
                    const earlyLeave = (scheduledEnd - checkOutTime) / 3600000;
                    lateHours = arrivalDelay + earlyLeave;
                    overtimeHours = 0;
                } else {
                    const extra = (checkOutTime - scheduledEnd) / 3600000;
                    lateHours = Math.max(0, arrivalDelay - extra);
                    overtimeHours = 0;
                }
                lateHours = Math.min(workingHours, lateHours);
            } else {
                const hoursWorked = (checkOutTime - checkInTime) / 3600000;
                if (hoursWorked < workingHours) {
                    lateHours = workingHours - hoursWorked;
                } else {
                    lateHours = 0;
                }
                overtimeHours = 0;
            }
        } else if (employeeType === 'regular') {
            if (REQUIRED.regular) {
                const reqStr = REQUIRED.regular.length === 5 ? REQUIRED.regular + ':00' : REQUIRED.regular;
                const requiredTime = new Date(`1970-01-01T${reqStr}`);
                let scheduledEnd = new Date(requiredTime.getTime() + workingHours * 3600000);

                if (checkInTime < requiredTime) {
                    const earlyArrival = (requiredTime - checkInTime) / 3600000;
                    scheduledEnd = new Date(scheduledEnd.getTime() - earlyArrival * 3600000);
                }

                let D = 0, initialPenalty = 0;
                if (checkInTime > requiredTime) {
                    D = (checkInTime - requiredTime) / 3600000;
                    initialPenalty = 2 * D;
                }

                if (checkOutTime <= scheduledEnd) {
                    const earlyLeave = (scheduledEnd - checkOutTime) / 3600000;
                    lateHours = initialPenalty + earlyLeave;
                    overtimeHours = 0;
                } else {
                    const extra = (checkOutTime - scheduledEnd) / 3600000;
                    const reducePenalty = Math.min(extra, D);
                    lateHours = initialPenalty - reducePenalty;
                    overtimeHours = Math.max(0, extra - D);
                }
            } else {
                const hoursWorked = (checkOutTime - checkInTime) / 3600000;
                if (hoursWorked < workingHours) {
                    lateHours = workingHours - hoursWorked;
                } else {
                    overtimeHours = hoursWorked - workingHours;
                }
            }
        }
        return { overtimeHours, lateHours };
    }

    window.AttendanceCalc = { detailed: calculateHoursDetailed };
})();
