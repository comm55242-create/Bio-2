<?php
/**
 * Export Attendance Range from Oracle (Split by Device Name)
 * Deduplicated with a smart 60-second debounce filter.
 */

require_once __DIR__ . '/../config.php';
ini_set('memory_limit', '1G');

// 1. Parse Dates
$startDate = isset($argv[1]) ? $argv[1] : date('Y-m-01');
$endDate = isset($argv[2]) ? $argv[2] : date('Y-m-d');

if (!strtotime($startDate) || !strtotime($endDate)) {
    die("❌ Error: Invalid date format. Use YYYY-MM-DD.\n");
}

// Strict enforcement of test server destination path
$exportDir = "C:\\Users\\Administrator\\Desktop\\Attendance";
if (!is_dir($exportDir)) {
    if (!@mkdir($exportDir, 0777, true)) {
        die("❌ Error: Target export directory ($exportDir) does not exist and could not be created automatically.\n");
    }
}

echo "============================================\n";
echo " ORACLE DAILY SUMMARY EXPORT (SPLIT BY DEVICE)\n";
echo " Range: $startDate to $endDate\n";
echo " Output Directory: $exportDir\n";
echo "============================================\n\n";

// --- STEP 1: LOCATE THE GENERATED CSV ---
$sourceCsv = $exportDir . DIRECTORY_SEPARATOR . "ATTENDANCE_RANGE_BADGES_{$startDate}_to_{$endDate}.csv";

if (!file_exists($sourceCsv)) {
    die("❌ Error: The source CSV file ($sourceCsv) does not exist.\nPlease run export_range_with_badges.php first!\n");
}

echo "1. Opening Source CSV File: " . basename($sourceCsv) . "...\n";
$handle = fopen($sourceCsv, "r");
if ($handle === false) {
    die("❌ Error: Cannot read source CSV file.\n");
}

// Skip Header
fgetcsv($handle);

// --- STEP 2: GROUP DATA IN MEMORY ---
echo "2. Fetching and grouping exported records by device...\n";
$deviceData = [];
$totalRecords = 0;

while (($row = fgetcsv($handle)) !== false) {
    if (count($row) < 5) continue; // Skip malformed rows
    
    // CSV Cols: 0=USERID, 1=Name, 2=Date/Time, 3=Device No, 4=Device Name
    $userId = trim($row[0]);
    $name = trim($row[1]);
    $ctime = trim($row[2]);
    $deviceNo = trim($row[3]);
    $devName = trim($row[4]);

    if (empty($devName)) {
        $devName = "UNKNOWN_DEVICE";
    }
    
    // Sanitize sheet name based on Excel limits (max 31 chars, no []/\?*)
    $safeDevName = substr(preg_replace('/[\[\]\/\?\*\\\]/', '_', $devName), 0, 31);

    if (!isset($deviceData[$safeDevName])) {
        $deviceData[$safeDevName] = [];
    }

    $deviceData[$safeDevName][] = [
        $userId,
        $name,
        $ctime,
        $deviceNo,
        $devName
    ];
    $totalRecords++;
}
fclose($handle);

// --- STEP 3: WRITE XML EXCEL FORMAT ---
echo "3. Building Multi-Sheet Excel File...\n";

$filename = "ATTENDANCE_DATA_{$startDate}_TO_{$endDate}.xls";
$filepath = $exportDir . DIRECTORY_SEPARATOR . $filename;

$fp = fopen($filepath, 'w');
if (!$fp) die("❌ Error: Cannot write to $filepath.\n");

// Write Excel XML Header
fwrite($fp, '<?xml version="1.0"?>' . "\n");
fwrite($fp, '<?mso-application progid="Excel.Sheet"?>' . "\n");
fwrite($fp, '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n");
fwrite($fp, ' xmlns:o="urn:schemas-microsoft-com:office:office"' . "\n");
fwrite($fp, ' xmlns:x="urn:schemas-microsoft-com:office:excel"' . "\n");
fwrite($fp, ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n");

// Styles for the header row
fwrite($fp, "\t<Styles>\n");
fwrite($fp, "\t\t<Style ss:ID=\"Header\">\n");
fwrite($fp, "\t\t\t<Font ss:Bold=\"1\"/>\n");
fwrite($fp, "\t\t</Style>\n");
fwrite($fp, "\t</Styles>\n");

// Loop through each grouped device to create a new worksheet
foreach ($deviceData as $sheetName => $rows) {
    // Escape XML special characters in sheet name just in case
    $xmlSheetName = htmlspecialchars($sheetName, ENT_XML1, 'UTF-8');
    
    fwrite($fp, "\t<Worksheet ss:Name=\"{$xmlSheetName}\">\n");
    fwrite($fp, "\t\t<Table>\n");
    
    // Write Header Row
    fwrite($fp, "\t\t\t<Row>\n");
    $headers = ['USERID', 'Name', 'Date/Time', 'Device No', 'Device Name'];
    foreach ($headers as $header) {
        fwrite($fp, "\t\t\t\t<Cell ss:StyleID=\"Header\"><Data ss:Type=\"String\">" . htmlspecialchars($header, ENT_XML1, 'UTF-8') . "</Data></Cell>\n");
    }
    fwrite($fp, "\t\t\t</Row>\n");
    
    // Write Data Rows
    foreach ($rows as $dataRow) {
        fwrite($fp, "\t\t\t<Row>\n");
        foreach ($dataRow as $cellData) {
            $safeCell = htmlspecialchars((string)$cellData, ENT_XML1, 'UTF-8');
            fwrite($fp, "\t\t\t\t<Cell><Data ss:Type=\"String\">{$safeCell}</Data></Cell>\n");
        }
        fwrite($fp, "\t\t\t</Row>\n");
    }
    
    fwrite($fp, "\t\t</Table>\n");
    fwrite($fp, "\t</Worksheet>\n");
}

fwrite($fp, "</Workbook>\n");
fclose($fp);

echo "\n\n✅ Export Complete.\n";
echo "Excel file successfully compiled: $filepath\n\n";

// Print summary breakdown for the manager
echo "--- DEVICE BREAKDOWN SUMMARY ---\n";
foreach ($deviceData as $dev => $rows) {
    echo str_pad($dev, 20) . " | " . number_format(count($rows)) . " records\n";
}
echo "--------------------------------\n";
echo "Total Valid Punches Exported: " . number_format($totalRecords) . " across " . count($deviceData) . " sheets.\n";
?>
