<?php
/**
 * Export Multi-Sheet Excel (XML 2003 Format)
 * Usage: php export_multisheet_xml.php --import-csv "path/to/data.csv"
 * 
 * Separates attendance data into different worksheets based on Device Name.
 */

// Basic error handling
ini_set('display_errors', 1);
error_reporting(E_ALL);
ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/../config.php';

// Argument Parsing
$inputFile = null;
$skipArgs = false;
foreach ($argv as $arg) {
    if ($skipArgs) {
        $inputFile = $arg;
        $skipArgs = false;
        continue;
    }
    if ($arg === '--import-csv') {
        $skipArgs = true;
    }
}

if (!$inputFile || !file_exists($inputFile)) {
    die("Error: Please provide a valid CSV file using --import-csv.\n");
}

echo "Processing Multi-Sheet Export for: $inputFile\n";

// Read CSV Data
$handle = fopen($inputFile, 'r');
if (!$handle) die("Error opening CSV file.\n");

// Fix deprecation: Explicitly provide all args
$headers = fgetcsv($handle, 0, ',', '"', '\\'); // First row
if (!$headers) die("Error reading headers.\n");

// Map headers to indices
$headerMap = array_flip($headers); 
$idxDeviceName = $headerMap['Device Name'] ?? -1;

if ($idxDeviceName === -1) {
    die("Error: 'Device Name' column not found in CSV.\n");
}

$groupedData = [];

// Fix deprecation: Explicit args
while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
    // Basic validation
    if (count($row) < count($headers)) continue;
    
    $deviceName = $row[$idxDeviceName];
    if (empty($deviceName)) $deviceName = "Unknown";
    
    // Sanitize device name for Worksheet name (Excel limits: 31 chars, no [:/?*[])
    $safeName = preg_replace('/[:\/\?\*\[\]\\\]/', '_', $deviceName);
    $safeName = substr($safeName, 0, 31);
    
    $groupedData[$safeName][] = $row;
}
fclose($handle);

echo "Found " . count($groupedData) . " devices: " . implode(', ', array_keys($groupedData)) . "\n";

// Generate XML Content
$xml = '<?xml version="1.0"?>
<?mso-application progid="Excel.Sheet"?>
<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
 xmlns:o="urn:schemas-microsoft-com:office:office"
 xmlns:x="urn:schemas-microsoft-com:office:excel"
 xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
 <Styles>
  <Style ss:ID="Header">
   <Font ss:Bold="1"/>
   <Interior ss:Color="#C0C0C0" ss:Pattern="Solid"/>
  </Style>
 </Styles>';

foreach ($groupedData as $deviceName => $rows) {
    $xml .= "\n <Worksheet ss:Name=\"" . htmlspecialchars($deviceName) . "\">";
    $xml .= "\n  <Table>";
    
    // Header Row
    $xml .= "\n   <Row>";
    foreach ($headers as $col) {
        $xml .= "\n    <Cell ss:StyleID=\"Header\"><Data ss:Type=\"String\">" . htmlspecialchars($col) . "</Data></Cell>";
    }
    $xml .= "\n   </Row>";
    
    // Data Rows
    foreach ($rows as $row) {
        $xml .= "\n   <Row>";
        foreach ($row as $cell) {
            // Excel 2003 XML: default to String to avoid Type inference issues
            $xml .= "\n    <Cell><Data ss:Type=\"String\">" . htmlspecialchars($cell) . "</Data></Cell>";
        }
        $xml .= "\n   </Row>";
    }
    
    $xml .= "\n  </Table>";
    $xml .= "\n </Worksheet>";
}

$xml .= "\n</Workbook>";

// Output File Resolution (Handle Locks)
$dir = dirname($inputFile);
$baseName = basename($inputFile, '.csv') . " (Multi-Sheet)";
$ext = ".xls"; 
$outputFile = $dir . "\\" . $baseName . $ext;

// Locking Logic
$fpOut = false;
$attempts = 0;
while ($fpOut === false && $attempts < 10) {
    $fpOut = @fopen($outputFile, 'w');
    if ($fpOut === false) {
        $attempts++;
        $outputFile = $dir . "\\" . $baseName . "_v{$attempts}" . $ext;
    }
}

if ($fpOut === false) {
    die("Error: Could not create output file (Locked?).\n");
}

fwrite($fpOut, $xml);
fclose($fpOut);

echo "Exported to: $outputFile\n";
?>
