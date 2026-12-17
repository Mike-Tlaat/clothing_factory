<?php
/**
 * attendance_common.php
 * الدوال المشتركة لحسابات الحضور والانصراف، التأخير، الانصراف المبكر، والاستيراد من Excel.
 */

if (!function_exists('calculateAttendanceHours')) {
    /**
     * حساب ساعات الحضور والانصراف (التأخير والأوفرتايم) طبقاً لقواعد المصنع الرسمية:
     * 
     * 1. في حالة عدم تسجيل الانصراف (أو تركه فارغاً أو مساوياً لوقت الحضور):
     *    - وقت الانصراف يصبح هو نفسه وقت الحضور.
     *    - تسجيل اليوم كحضور (attendance_type = 'present').
     *    - خصم ساعات اليوم كاملة (late_hours = working_hours).
     *    - ساعات الأوفرتايم = 0.
     *    - الأثر المالي: يضاف يوم حضور في الأساسي ويخصم يوم كامل في التأخير،
     *      فلا يزيد الراتب ولا ينقص، كأنه غياب في الحسابات المالية.
     * 
     * 2. في حالة تسجيل الانصراف:
     *    - العمال العاديون (regular):
     *      - تأخير الحضور عن موعد الحضور الإجباري: يُحسب بضعف التأخير (2 * التأخير).
     *      - الحضور المبكر: يُقدم موعد نهاية الشفت بنفس المقدار.
     *      - الانصراف المبكر قبل نهاية الشفت: يُضاف بالكامل لساعات التأخير.
     *      - البقاء بعد نهاية الشفت: يعوض غرامة تأخير الحضور، وما زاد يُحسب أوفرتايم.
     *    - عمال الإنتاج (production):
     *      - تأخير الحضور عن موعد الحضور الإجباري: يُحسب بمقداره (1 * التأخير).
     *      - الحضور المبكر: يُقدم موعد نهاية الشفت بنفس المقدار.
     *      - الانصراف المبكر قبل نهاية الشفت: يُضاف بالكامل لساعات التأخير.
     *      - البقاء بعد نهاية الشفت: يعوض تأخير الحضور (ولا يوجد أوفرتايم لعمال الإنتاج).
     *      - الحد الأقصى لساعات التأخير هو ساعات عمل اليوم.
     */
    function calculateAttendanceHours(
        string $checkIn,
        ?string $checkOut,
        string $employeeType,
        float $workingHours,
        ?string $productionRequiredCheckIn,
        ?string $regularRequiredCheckIn
    ): array {
        $workingHours = max(0.1, (float)$workingHours);
        $checkInClean = trim($checkIn);
        $checkOutClean = trim((string)$checkOut);

        if ($checkInClean === '') {
            return [
                'check_in' => null,
                'check_out' => null,
                'overtime_hours' => 0.0,
                'late_hours' => 0.0,
                'missing_checkout' => false
            ];
        }

        $inTs = strtotime($checkInClean);
        if (!$inTs) {
            return [
                'check_in' => null,
                'check_out' => null,
                'overtime_hours' => 0.0,
                'late_hours' => 0.0,
                'missing_checkout' => false
            ];
        }

        $checkInTime = new DateTime(date('Y-m-d H:i:s', $inTs));
        $checkIn24 = $checkInTime->format('H:i:s');

        // فحص وقت الانصراف
        $hasCheckOut = false;
        $checkOut24 = $checkIn24;
        $checkOutTime = null;

        if ($checkOutClean !== '') {
            $outTs = strtotime($checkOutClean);
            if ($outTs) {
                $checkOutTime = new DateTime(date('Y-m-d H:i:s', $outTs));
                if ($checkOutTime < $checkInTime) {
                    $checkOutTime->modify('+1 day');
                }
                $diffSeconds = $checkOutTime->getTimestamp() - $checkInTime->getTimestamp();
                // إذا كان الفارق أكثر من 60 ثانية نعتبر الانصراف مسجلاً
                if ($diffSeconds > 60) {
                    $hasCheckOut = true;
                    $checkOut24 = $checkOutTime->format('H:i:s');
                }
            }
        }

        // إذا لم يسجل الانصراف أو كان مطابقاً للحضور:
        if (!$hasCheckOut) {
            return [
                'check_in' => $checkIn24,
                'check_out' => $checkIn24,
                'overtime_hours' => 0.0,
                'late_hours' => round($workingHours, 2),
                'missing_checkout' => true
            ];
        }

        $overtimeHours = 0.0;
        $lateHours = 0.0;

        if ($employeeType === 'production') {
            if ($productionRequiredCheckIn) {
                $reqTs = strtotime($productionRequiredCheckIn);
                $requiredTime = new DateTime($checkInTime->format('Y-m-d ') . date('H:i:s', $reqTs));
                $scheduledEnd = (clone $requiredTime)->modify('+' . round($workingHours * 3600) . ' seconds');

                $arrivalDelay = 0.0;
                if ($checkInTime < $requiredTime) {
                    $earlyDiff = $requiredTime->getTimestamp() - $checkInTime->getTimestamp();
                    $scheduledEnd->modify('-' . $earlyDiff . ' seconds');
                } elseif ($checkInTime > $requiredTime) {
                    $arrivalDelay = ($checkInTime->getTimestamp() - $requiredTime->getTimestamp()) / 3600;
                }

                if ($checkOutTime <= $scheduledEnd) {
                    $earlyLeave = ($scheduledEnd->getTimestamp() - $checkOutTime->getTimestamp()) / 3600;
                    $lateHours = $arrivalDelay + $earlyLeave;
                    $overtimeHours = 0.0;
                } else {
                    $extra = ($checkOutTime->getTimestamp() - $scheduledEnd->getTimestamp()) / 3600;
                    $lateHours = max(0.0, $arrivalDelay - $extra);
                    $overtimeHours = 0.0;
                }
                $lateHours = min($workingHours, $lateHours);
            } else {
                $worked = ($checkOutTime->getTimestamp() - $checkInTime->getTimestamp()) / 3600;
                if ($worked < $workingHours) {
                    $lateHours = $workingHours - $worked;
                } else {
                    $lateHours = 0.0;
                }
                $overtimeHours = 0.0;
            }
        } else { // regular employee
            if ($regularRequiredCheckIn) {
                $reqTs = strtotime($regularRequiredCheckIn);
                $requiredTime = new DateTime($checkInTime->format('Y-m-d ') . date('H:i:s', $reqTs));
                $scheduledEnd = (clone $requiredTime)->modify('+' . round($workingHours * 3600) . ' seconds');

                $d = 0.0;
                $initialPenalty = 0.0;
                if ($checkInTime < $requiredTime) {
                    $earlyDiff = $requiredTime->getTimestamp() - $checkInTime->getTimestamp();
                    $scheduledEnd->modify('-' . $earlyDiff . ' seconds');
                } elseif ($checkInTime > $requiredTime) {
                    $d = ($checkInTime->getTimestamp() - $requiredTime->getTimestamp()) / 3600;
                    $initialPenalty = 2.0 * $d; // ضعف التأخير
                }

                if ($checkOutTime <= $scheduledEnd) {
                    $earlyLeave = ($scheduledEnd->getTimestamp() - $checkOutTime->getTimestamp()) / 3600;
                    $lateHours = $initialPenalty + $earlyLeave;
                    $overtimeHours = 0.0;
                } else {
                    $extra = ($checkOutTime->getTimestamp() - $scheduledEnd->getTimestamp()) / 3600;
                    $reducePenalty = min($extra, $d);
                    $lateHours = $initialPenalty - $reducePenalty;
                    $overtimeHours = max(0.0, $extra - $d);
                }
            } else {
                $worked = ($checkOutTime->getTimestamp() - $checkInTime->getTimestamp()) / 3600;
                if ($worked < $workingHours) {
                    $lateHours = $workingHours - $worked;
                    $overtimeHours = 0.0;
                } else {
                    $lateHours = 0.0;
                    $overtimeHours = $worked - $workingHours;
                }
            }
        }

        return [
            'check_in' => $checkIn24,
            'check_out' => $checkOut24,
            'overtime_hours' => round($overtimeHours, 2),
            'late_hours' => round($lateHours, 2),
            'missing_checkout' => false
        ];
    }
}

if (!function_exists('parseExcelTimeValue')) {
    /**
     * تحويل أي قيمة وقت من Excel (نصية، رقمية، كسور، 12 ساعة) إلى صيغة HH:MM:SS
     */
    function parseExcelTimeValue($val): ?string {
        if ($val === null || $val === '') return null;
        $valStr = trim((string)$val);
        if ($valStr === '') return null;

        // الكسر العشري للوقت في Excel (بين 0 و 1)
        if (is_numeric($valStr) && (float)$valStr >= 0 && (float)$valStr < 1.0) {
            $totalSec = (int)round((float)$valStr * 86400);
            $h = floor($totalSec / 3600);
            $m = floor(($totalSec % 3600) / 60);
            $s = $totalSec % 60;
            return sprintf('%02d:%02d:%02d', $h, $m, $s);
        }

        // قراءة الوقت كنص قياسي (يدعم AM/PM و 24 ساعة)
        $ts = strtotime($valStr);
        if ($ts !== false) {
            return date('H:i:s', $ts);
        }

        // استخراج أرقام الساعات والدقائق
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', $valStr, $m)) {
            $h = (int)$m[1];
            $min = (int)$m[2];
            $s = isset($m[3]) ? (int)$m[3] : 0;
            return sprintf('%02d:%02d:%02d', $h, $min, $s);
        }

        return null;
    }
}

if (!function_exists('parseExcelDateValue')) {
    /**
     * تحويل أي تاريخ من Excel إلى صيغة Y-m-d
     */
    function parseExcelDateValue($date): ?string {
        if ($date === null || $date === '') return null;
        $dateStr = trim((string)$date);
        if ($dateStr === '') return null;

        // إذا كان رقم تسلسلي لتاريخ Excel
        if (is_numeric($dateStr) && (float)$dateStr > 30000) {
            try {
                if (class_exists('\\PhpOffice\\PhpSpreadsheet\\Shared\\Date')) {
                    $dto = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$dateStr);
                    return $dto->format('Y-m-d');
                }
            } catch (Exception $e) {
                // تجاوز
            }
        }

        // صيغ التواريخ النصية
        if (strpos($dateStr, '/') !== false) {
            $parts = explode('/', $dateStr);
            if (count($parts) === 3) {
                if (strlen($parts[0]) === 4) {
                    $dt = DateTime::createFromFormat('Y/m/d', $dateStr);
                } else {
                    $dt = DateTime::createFromFormat('d/m/Y', $dateStr);
                }
                if ($dt !== false) return $dt->format('Y-m-d');
            }
        } elseif (strpos($dateStr, '-') !== false) {
            $parts = explode('-', $dateStr);
            if (count($parts) === 3) {
                if (strlen($parts[0]) === 4) {
                    $dt = DateTime::createFromFormat('Y-m-d', $dateStr);
                } else {
                    $dt = DateTime::createFromFormat('d-m-Y', $dateStr);
                }
                if ($dt !== false) return $dt->format('Y-m-d');
            }
        }

        $ts = strtotime($dateStr);
        if ($ts !== false) {
            return date('Y-m-d', $ts);
        }

        return null;
    }
}

if (!function_exists('normalizeEmployeeId')) {
    /**
     * توحيد صيغة رقم الموظف (مثل 1 أو E1 إلى E0001)
     */
    function normalizeEmployeeId($empId): string {
        $clean = trim((string)$empId);
        if ($clean === '') return '';
        if (preg_match('/^\d+$/', $clean)) {
            return 'E' . str_pad($clean, 4, '0', STR_PAD_LEFT);
        }
        if (preg_match('/^E(\d+)$/i', $clean, $m)) {
            return 'E' . str_pad($m[1], 4, '0', STR_PAD_LEFT);
        }
        return strtoupper($clean);
    }
}
