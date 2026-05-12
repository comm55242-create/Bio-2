<?php
ini_set('memory_limit', '2G');
$mgrFile = "C:\\Users\\USER\\Workspaces\\htdocs\\bio-2\\automation\\ALL.csv";
$sysFile = "C:\\Users\\Administrator\\Desktop\\Attendance\\ATTENDANCE_RANGE_BADGES_2026-01-21_to_2026-02-20.csv";

echo "Loading Manager File...\n";
$mgrSet = [];
$h = fopen($mgrFile, "r");
fgetcsv($h); // skip
while ($r = fgetcsv($h)) {
    if (count($r) >= 4) {
        $uid = trim($r[0]);
        // The manager CSV date format is sometimes "01/21/2026 19:43:00" and oracle is "2026-01-21 19:43:00".
        // Let's normalize it to YYYY-MM-DD HH:MM:SS
        $dt = trim($r[2]);
        $ts = strtotime($dt);
        if ($ts) {
            $normDt = date('Y-m-d H:i:s', $ts);
            $mgrSet["{$uid}|{$normDt}"] = true;
        }
    }
}
fclose($h);
echo "Manager Unique Logs: " . count($mgrSet) . "\n";

echo "Loading Database File...\n";
$sysSet = [];
$h = fopen($sysFile, "r");
fgetcsv($h); // skip
while ($r = fgetcsv($h)) {
    if (count($r) >= 3) {
        $uid = trim($r[0]);
        $dt = trim($r[2]);
        $sysSet["{$uid}|{$dt}"] = true;
    }
}
fclose($h);
echo "Database Unique Logs: " . count($sysSet) . "\n";

$missing = 0;
foreach ($mgrSet as $key => $v) {
    if (!isset($sysSet[$key])) {
        $missing++;
        if ($missing <= 5) {
            echo "Missing: $key\n";
        }
    }
}

if ($missing == 0) {
    echo "\n✅ SUCCESS! Every single log in the manager's CSV exists natively inside the Oracle database output.\n";
} else {
    echo "\n❌ Found $missing logs in Manager CSV that couldn't be found in Database output.\n";
}
?>
