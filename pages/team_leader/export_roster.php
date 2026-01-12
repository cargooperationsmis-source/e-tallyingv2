<?php
session_start();

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../../config/db.php';

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

$currentDate = new DateTime();
if ($currentDate->format('N') !== '1') {
    $currentDate->modify('last monday');
}

$weekStart = isset($_GET['week']) && $_GET['week'] !== '' ? $_GET['week'] : $currentDate->format('Y-m-d');

try {
    $weekDate = new DateTime($weekStart);
} catch (Exception $e) {
    $weekDate = clone $currentDate;
}

$dayDates = [];
foreach ($days as $index => $day) {
    $dateClone = clone $weekDate;
    if ($index > 0) {
        $dateClone->modify("+{$index} day");
    }
    $dayDates[$day] = $dateClone->format('d/m/Y');
}

$systemStmt = $pdo->prepare("SELECT id, username, role FROM users WHERE status = 'Active' AND role IN ('CFS Team Leader','Tally Clerk') ORDER BY FIELD(role,'CFS Team Leader','Tally Clerk'), username");
$systemStmt->execute();
$systemStaff = $systemStmt->fetchAll(PDO::FETCH_ASSOC);

try {
    $manualStmt = $pdo->query("SELECT id, name, position, group_key, default_zone, default_location FROM roster_manual_staff ORDER BY group_key, name");
    $manualStaff = $manualStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $manualStaff = [];
}

$manualGroupLabels = [
    'inventory' => 'INVENTORY & AUCTION',
    'forklift' => 'FORKLIFT DRIVERS',
    'reach' => 'REACH STACKER DRIVERS',
];

$groupedStaff = [];

$teamLeaders = array_values(array_filter($systemStaff, function ($row) {
    return $row['role'] === 'CFS Team Leader'; }));
if ($teamLeaders) {
    $groupedStaff[] = [
        'label' => 'TEAM LEADERS',
        'members' => array_map(function ($row) {
            return [
                'id' => (string) $row['id'],
                'name' => $row['username'],
                'role' => $row['role'],
                'type' => 'system',
                'default_zone' => '',
                'default_location' => ''
            ];
        }, $teamLeaders)
    ];
}

$tallyClerks = array_values(array_filter($systemStaff, function ($row) {
    return $row['role'] === 'Tally Clerk'; }));
if ($tallyClerks) {
    $groupedStaff[] = [
        'label' => 'TALLY CLERKS',
        'members' => array_map(function ($row) {
            return [
                'id' => (string) $row['id'],
                'name' => $row['username'],
                'role' => $row['role'],
                'type' => 'system',
                'default_zone' => '',
                'default_location' => ''
            ];
        }, $tallyClerks)
    ];
}

if ($manualStaff) {
    $manualByGroup = [];
    foreach ($manualStaff as $row) {
        $groupKey = strtolower($row['group_key'] ?? '');
        $manualByGroup[$groupKey][] = $row;
    }

    foreach ($manualByGroup as $groupKey => $members) {
        $label = $manualGroupLabels[$groupKey] ?? strtoupper($groupKey);
        $groupedStaff[] = [
            'label' => $label,
            'members' => array_map(function ($row) {
                return [
                    'id' => 'manual-' . $row['id'],
                    'name' => $row['name'],
                    'role' => $row['position'],
                    'type' => 'manual',
                    'default_zone' => $row['default_zone'] ?? '',
                    'default_location' => $row['default_location'] ?? ''
                ];
            }, $members)
        ];
    }
}

if (empty($groupedStaff)) {
    $_SESSION['error'] = 'No staff available for export.';
    header('Location: roster.php');
    exit();
}

$rosterStmt = $pdo->prepare('SELECT * FROM roster WHERE week_start_date = :week');
$rosterStmt->execute(['week' => $weekDate->format('Y-m-d')]);
$rosterRows = $rosterStmt->fetchAll(PDO::FETCH_ASSOC);

$rosterMap = [];
foreach ($rosterRows as $row) {
    $key = null;
    if (!empty($row['user_id'])) {
        $key = (string) $row['user_id'];
    } elseif (!empty($row['manual_staff_id'])) {
        $key = 'manual-' . $row['manual_staff_id'];
    }

    if ($key) {
        $rosterMap[$key][$row['day_name']] = [
            'shift' => $row['shift_status'],
            'zone' => $row['zone'] ?? null,
            'location' => $row['location'] ?? null,
        ];
    }
}

$shiftTimes = [
    'Day' => '08H00-16H00',
    'Night' => '16H00-23H00',
    'Off' => 'OFF',
    'Leave' => 'LEAVE',
];

$shiftColors = [
    'Day' => '#92d050',
    'Night' => '#9bc2e6',
    'Off' => '#f8cbad',
    'Leave' => '#ffd966',
    'default' => '#ffffff',
];

$hoursPerShift = [
    'Day' => 8,
    'Night' => 8,
    'Off' => 0,
    'Leave' => 0,
];

$filename = 'Roster_' . $weekDate->format('Ymd') . '.xls';

header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename=' . $filename);
header('Pragma: no-cache');
header('Expires: 0');

echo "<html><head><meta charset='UTF-8'><style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #333; padding: 6px; text-align: center; vertical-align: middle; }
        th { background-color: #1f4e78; color: #fff; font-weight: bold; }
        .staff-col { text-align: left; font-weight: bold; background-color: #d9d9d9; }
        .role-col { text-align: left; background-color: #f2f2f2; font-size: 11px; }
        .zone-col { text-align: left; background-color: #f9f9f9; font-size: 11px; }
        .total-col { background-color: #1f4e78; color: #fff; font-weight: bold; }
        .location { display: block; font-size: 10px; margin-top: 2px; }
    </style></head><body>";

echo '<table>';
echo '<tr>';
echo '<th rowspan="2">NAME</th>';
echo '<th rowspan="2">POSITION</th>';
echo '<th rowspan="2">ZONE/LOCATION</th>';
foreach ($days as $day) {
    echo '<th>' . htmlspecialchars($day) . '<br>' . htmlspecialchars($dayDates[$day] ?? '') . '</th>';
}
echo '<th rowspan="2">Total Hrs/week</th>';
echo '</tr>';

echo '<tr>';
foreach ($days as $day) {
    echo '<th>Shift</th>';
}
echo '</tr>';

foreach ($groupedStaff as $group) {
    echo '<tr>';
    echo '<td colspan="' . (count($days) + 2) . '" style="background-color:#ddebf7; font-weight:bold; text-transform:uppercase; text-align:left;">' . htmlspecialchars($group['label']) . '</td>';
    echo '<td class="total-col">&nbsp;</td>';
    echo '</tr>';

    foreach ($group['members'] as $member) {
        $memberId = $member['id'];
        $weeklyHours = 0;

        echo '<tr>';
        echo '<td class="staff-col">' . htmlspecialchars($member['name']) . '</td>';
        echo '<td class="role-col">' . htmlspecialchars($member['role']) . '</td>';

        $firstDayEntry = $rosterMap[$memberId][$days[0]] ?? null;
        $zoneLabel = $firstDayEntry['zone'] ?? $member['default_zone'];
        $locationLabel = $firstDayEntry['location'] ?? $member['default_location'];
        $zoneCell = trim(($zoneLabel ?? '') . ' ' . ($locationLabel ?? ''));
        echo '<td class="zone-col">' . htmlspecialchars($zoneCell) . '</td>';

        foreach ($days as $day) {
            $entry = $rosterMap[$memberId][$day] ?? null;
            $shift = $entry['shift'] ?? '';
            $displayShift = $shiftTimes[$shift] ?? '';
            $cellColor = $shiftColors[$shift] ?? $shiftColors['default'];
            $location = '';
            if ($shift === 'Day' || $shift === 'Night') {
                $location = $entry['location'] ?? '';
                $weeklyHours += $hoursPerShift[$shift] ?? 0;
            } else {
                $weeklyHours += $hoursPerShift[$shift] ?? 0;
            }

            echo '<td style="background-color:' . $cellColor . ';">';
            echo htmlspecialchars($displayShift);
            if ($location) {
                echo '<span class="location">' . htmlspecialchars($location) . '</span>';
            }
            echo '</td>';
        }

        echo '<td class="total-col">' . $weeklyHours . '</td>';
        echo '</tr>';
    }
}

echo '</table>';
echo '</body></html>';
exit;
