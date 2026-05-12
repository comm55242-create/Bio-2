<?php
/**
 * Verification script for checksum consistency.
 */
require_once 'c:/Users/USER/Workspaces/htdocs/bio-2/automation/config.php';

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

echo "Testing checksum consistency across field variants and date formats:\n\n";

$c1 = generateRecordChecksum($p1);
$c2 = generateRecordChecksum($p2);

echo "P1 (ISO Full):      $c1\n";
echo "P2 (MM/DD/YY):      $c2\n";

if ($c1 === $c2) {
    echo "\n✅ Success! ISO and MM/DD/YY match correctly.\n";
} else {
    echo "\n❌ Mismatch detected between date formats!\n";
}
?>
