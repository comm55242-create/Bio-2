<?php
/**
 * export_range_by_machine_v3.php
 * 
 * Fetches attendance data from Oracle and splits it into individual CSV files per machine.
 * Follows the exact "Pipeline CSV" format requested by the Manager.
 * 
 * Destination: C:\Users\Administrator\Desktop\Attendance\Machines
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '2G');

// 1. Parse Dates (Support CLI)
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-21', strtotime('first day of last month'));
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

echo "============================================\n";
echo " ORACLE MACHINE EXPORT V3 (STANDARDIZED)    \n";
echo " Range: $startDate to $endDate             \n";
echo " Destination: C:\\Users\\Administrator\\Desktop\\Attendance\\Machines\n";
echo "============================================\n\n";

// --- STEP 1: CONNECT TO ORACLE ---
echo "1. Connecting to Oracle... ";
$conn = getOracleConnection();
if (!$conn) die("Failed.\n");
echo "OK.\n";

// --- STEP 2: PREPARE FOLDERS ---
$machinesDir = 'C:\\Users\\Administrator\\Desktop\\Attendance\\Machines';
if (!is_dir($machinesDir)) {
    mkdir($machinesDir, 0777, true);
}

// --- STEP 3: FETCH DATA FROM ATTENDANCE_DATA ---
echo "2. Querying ATTENDANCE_DATA for logs... ";
$sql = "
    SELECT 
        BADGENUMBER, 
        NAME, 
        TO_CHAR(CHECKTIME, 'YYYY-MM-DD HH24:MI:SS') as FORMATTED_DATE,
        MACHINENUMBER, 
        MACHINEALIAS
    FROM ATTENDANCE_DATA 
    WHERE CHECKTIME >= TO_DATE(:StartDate, 'YYYY-MM-DD') 
      AND CHECKTIME < TO_DATE(:EndDate, 'YYYY-MM-DD') + 1
    ORDER BY MACHINEALIAS ASC, CHECKTIME ASC
";

$stmtOracle = oci_parse($conn, $sql);
oci_bind_by_name($stmtOracle, ":StartDate", $startDate);
oci_bind_by_name($stmtOracle, ":EndDate", $endDate);
oci_execute($stmtOracle);
echo "OK.\n";

// --- STEP 4: PROCESS AND SPLIT ---
echo "3. Processing records and generating CSVs...\n";
$handles = [];
$counts = [];
$total = 0;

while ($row = oci_fetch_assoc($stmtOracle)) {
    $devName = strtoupper(trim($row['MACHINEALIAS'] ?: 'Unknown'));
    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $devName);
    
    // Create handle if new device encountered
    if (!isset($handles[$safeName])) {
        $filepath = $machinesDir . DIRECTORY_SEPARATOR . "ATTENDANCE_{$safeName}_{$startDate}_to_{$endDate}.csv";
        $handles[$safeName] = fopen($filepath, 'w');
        
        // Literal Header precisely as requested
        // Format: "USER ID",Name,Date/Time,"Device No.","Device Name"
        fwrite($handles[$safeName], '"USER ID",Name,Date/Time,"Device No.","Device Name"' . "\r\n");
        $counts[$safeName] = 0;
    }
    
    if ($handles[$safeName]) {
        // 1. Format Strings
        $badge = strtoupper(trim($row['BADGENUMBER']));
        $name  = strtoupper(trim($row['NAME']));
        
        // 2. Format Date: 3/21/2026 7:59 (no leading zeros)
        $dateTs = strtotime($row['FORMATTED_DATE']);
        $dateStr = date('n/j/Y G:i', $dateTs);
        
        // 3. Compose Row (Pipeline Format)
        // badge,NAME,"dateStr",machineNum,machineAlias\r\n
        $line = sprintf(
            "%s,%s,\"%s\",%s,%s\r\n",
            $badge,
            $name,
            $dateStr,
            $row['MACHINENUMBER'],
            $row['MACHINEALIAS']
        );
        
        fwrite($handles[$safeName], $line);
        $counts[$safeName]++;
        $total++;
    }
    
    if ($total % 10000 == 0) echo ".";
}

// Close all handles
foreach ($handles as $h) {
    if ($h) fclose($h);
}

oci_free_statement($stmtOracle);
oci_close($conn);

echo "\n\n✅ Export Complete!\n";
echo "   Total Records: " . number_format($total) . "\n";
echo "   Files Created: " . count($handles) . "\n";
echo "   Location:      $machinesDir\n\n";

echo "--- DEVICE BREAKDOWN --\n";
arsort($counts);
foreach ($counts as $dev => $c) {
    echo str_pad($dev, 25) . " : " . number_format($c) . " records\n";
}
echo "-----------------------\n";
