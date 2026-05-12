<?php
/**
 * Verification script for checksum consistency.
 */
require_once __DIR__ . '/config.php';

$p1 = [
    'USER_ID' => '1048003',
    'CHECK_TIME' => '2026-04-17 21:07:50',
    'DEVICE_NO' => '1103'
];

$p2 = [
    'badge' => '1048003',
    'date' => '04/17/26 21:07:50',
    'deviceNo' => '1103'
];

$p3 = [
    'USERID' => '1048003',
    'CheckTime' => '2026-04-17 21:07',
    'MachineNumber' => '1103'
];

echo "Testing checksum consistency across field variants and date formats:\n\n";

$c1 = generateRecordChecksum($p1);
$c2 = generateRecordChecksum($p2);
$c3 = generateRecordChecksum($p3);

echo "P1 (ISO Full):      $c1\n";
echo "P2 (MM/DD/YY):      $c2\n";
echo "P3 (ISO No Sec):    $c3\n";

if ($c1 === $c2) {
    echo "\n✅ Success! ISO and MM/DD/YY match correctly.\n";
} else {
    echo "\n❌ Mismatch detected between date formats!\n";
}

if ($c1 !== $c3) {
     echo "ℹ️  P3 is different (expected) because seconds were missing in input.\n";
}

echo "\nNormalized Dates:\n";
echo "P1: " . normalizeAttendanceDate($p1['CHECK_TIME']) . "\n";
echo "P2: " . normalizeAttendanceDate($p2['date']) . "\n";
echo "P3: " . normalizeAttendanceDate($p3['CheckTime']) . "\n";
?>
