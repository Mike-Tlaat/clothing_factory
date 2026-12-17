<?php

function calculateAttendanceHours(
    string $checkIn,
    ?string $checkOut,
    string $employeeType,
    float $workingHours,
    ?string $productionRequiredCheckIn,
    ?string $regularRequiredCheckIn
): array {
    $workingHours = max(0.1, $workingHours);
    $overtimeHours = 0.0;
    $lateHours = 0.0;

    $checkInClean = trim($checkIn);
    $checkOutClean = trim((string)$checkOut);

    // If checkIn is empty, return 0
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

    // Rule: If check_out is missing/empty, OR equals check_in (same time):
    // check_out becomes check_in, and full day hours are deducted (late_hours = working_hours)
    $hasCheckOut = false;
    $checkOut24 = $checkIn24;
    $checkOutTime = null;

    if ($checkOutClean !== '') {
        $outTs = strtotime($checkOutClean);
        if ($outTs) {
            $checkOutTime = new DateTime(date('Y-m-d H:i:s', $outTs));
            if ($checkOutTime < $checkInTime) {
                // Next day departure
                $checkOutTime->modify('+1 day');
            }
            // Check if check_out is really different from check_in
            $diffSeconds = $checkOutTime->getTimestamp() - $checkInTime->getTimestamp();
            if ($diffSeconds > 60) { // more than 1 minute difference
                $hasCheckOut = true;
                $checkOut24 = $checkOutTime->format('H:i:s');
            }
        }
    }

    if (!$hasCheckOut) {
        // وقت الحضور هو وقت الانصراف، ويتم خصم ساعات اليوم كاملة
        return [
            'check_in' => $checkIn24,
            'check_out' => $checkIn24,
            'overtime_hours' => 0.0,
            'late_hours' => round($workingHours, 2),
            'missing_checkout' => true
        ];
    }

    // Now calculate arrival delay and early checkout / overtime
    if ($employeeType === 'production') {
        if ($productionRequiredCheckIn) {
            $reqTs = strtotime($productionRequiredCheckIn);
            $requiredTime = new DateTime($checkInTime->format('Y-m-d ') . date('H:i:s', $reqTs));
            $scheduledEnd = (clone $requiredTime)->modify('+' . round($workingHours * 3600) . ' seconds');

            $arrivalDelay = 0.0;
            if ($checkInTime < $requiredTime) {
                // Early arrival shifts scheduled end earlier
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
                $overtimeHours = 0.0; // production does not get overtime from attendance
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
                // Early arrival shifts scheduled end earlier
                $earlyDiff = $requiredTime->getTimestamp() - $checkInTime->getTimestamp();
                $scheduledEnd->modify('-' . $earlyDiff . ' seconds');
            } elseif ($checkInTime > $requiredTime) {
                $d = ($checkInTime->getTimestamp() - $requiredTime->getTimestamp()) / 3600;
                $initialPenalty = 2.0 * $d; // 2x penalty for arrival delay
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

// Test cases
$cases = [
    'Case 1: No checkout (regular)' => ['08:00', '', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 1b: Checkout equals checkin' => ['08:00', '08:00', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 2: On time full shift (regular)' => ['08:00', '16:30', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 3: 1h late arrival (regular)' => ['09:00', '16:30', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 4: 1.5h early leave (regular)' => ['08:00', '15:00', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 5: 1h late arrival + 1h early leave (regular)' => ['09:00', '15:30', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 6: Early arrival 07:30 -> 16:00 (regular)' => ['07:30', '16:00', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 7: 1h late + 1h extra (regular)' => ['09:00', '17:30', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 8: 2h overtime (regular)' => ['08:00', '18:30', 'regular', 8.5, '08:00:00', '08:00:00'],
    'Case 9: No checkout (production)' => ['08:00', '', 'production', 8.5, '08:00:00', '08:00:00'],
    'Case 10: 1h late + 1h early leave (production)' => ['09:00', '15:30', 'production', 8.5, '08:00:00', '08:00:00'],
];

foreach ($cases as $label => $args) {
    $res = calculateAttendanceHours($args[0], $args[1], $args[2], $args[3], $args[4], $args[5]);
    echo "$label:\n";
    echo "  In: {$res['check_in']} | Out: {$res['check_out']} | Late: {$res['late_hours']} | Overtime: {$res['overtime_hours']} | MissingOut: " . ($res['missing_checkout'] ? 'YES' : 'NO') . "\n";
}
