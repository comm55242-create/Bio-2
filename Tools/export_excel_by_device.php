<?php
/**
 * Export Attendance Data to Excel with Multi-Sheet Per Device
 * 
 * Creates an Excel file where each device has its own sheet containing
 * all attendance records for that device.
 * 
 * Output: ATTENDANCE DD-MM-YYYY.xlsx
 */

ini_set('memory_limit', '2G');
set_time_limit(0);

require_once __DIR__ . '/../config.php';

// Check if PhpSpreadsheet is available
$usePhpSpreadsheet = false;
$vendorAutoload = __DIR__ . '/vendor/autoload.php';
if (file_exists($vendorAutoload)) {
    require_once $vendorAutoload;
    if (class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        $usePhpSpreadsheet = true;
    }
}

/**
 * Get attendance data from Oracle grouped by device
 */
function getAttendanceByDevice($startDate = null, $endDate = null) {
    $conn = getOracleConnection();
    if (!$conn) {
        writeLog("Cannot connect to Oracle for Excel export", 'ERROR');
        return [];
    }
    
    // Default: 21st of previous month to 18th of current month (payroll cycle)
    if (!$startDate) {
        $currentDay = (int)date('d');
        if ($currentDay >= 21) {
            // If today is 21st or later, start from 21st of THIS month
            $startDate = date('Y-m-21');
            $endDate = date('Y-m-19', strtotime('first day of next month')); // 19th of next month
        } else {
            // If today is before 21st, start from 21st of PREVIOUS month
            $startDate = date('Y-m-21', strtotime('first day of last month'));
            if ($currentDay <= 18) {
                // Still in active cycle - use today+1 to include today's data
                $endDate = date('Y-m-d', strtotime('+1 day'));
            } else {
                // Days 19-20 - cycle ended, cap at 19th (includes 18th)
                $endDate = date('Y-m-19');
            }
        }
    }
    if (!$endDate) {
        $endDate = date('Y-m-d', strtotime('+1 day'));
    }
    
    $sql = "SELECT USER_ID, NAME, 
                   TO_CHAR(CHECK_TIME, 'DD/MM/YYYY HH:MI AM') AS CHECK_TIME, 
                   DEVICE_NO, DEVICE_NAME
            FROM ATTENDANCE_LOG 
            WHERE CHECK_TIME >= TO_DATE(:start_date, 'YYYY-MM-DD')
              AND CHECK_TIME < TO_DATE(:end_date, 'YYYY-MM-DD') + 1
            ORDER BY DEVICE_NAME, USER_ID, CHECK_TIME";
    
    $stmt = oci_parse($conn, $sql);
    oci_bind_by_name($stmt, ':start_date', $startDate);
    oci_bind_by_name($stmt, ':end_date', $endDate);
    
    if (!@oci_execute($stmt)) {
        $e = oci_error($stmt);
        writeLog("Oracle query failed: " . $e['message'], 'ERROR');
        oci_close($conn);
        return [];
    }
    
    // Group by device
    $deviceData = [];
    while ($row = oci_fetch_assoc($stmt)) {
        $deviceName = $row['DEVICE_NAME'] ?: 'UNKNOWN';
        if (!isset($deviceData[$deviceName])) {
            $deviceData[$deviceName] = [];
        }
        $deviceData[$deviceName][] = [
            'USER_ID' => $row['USER_ID'],
            'NAME' => $row['NAME'],
            'CHECK_TIME' => $row['CHECK_TIME'],
            'DEVICE_NO' => $row['DEVICE_NO']
        ];
    }
    
    oci_free_statement($stmt);
    oci_close($conn);
    
    return $deviceData;
}

/**
 * Export to Excel using PhpSpreadsheet (requires composer package)
 * This is a placeholder - currently using XML format instead
 */
function exportWithPhpSpreadsheet($deviceData, $outputFile) {
    // PhpSpreadsheet not implemented - use XML format
    return false;
}

/**
 * Export to Excel XML format (no dependencies required)
 */
function exportWithXml($deviceData, $outputFile) {
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
    $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
    $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";
    
    // Styles
    $xml .= '<Styles>' . "\n";
    $xml .= '<Style ss:ID="Header">' . "\n";
    $xml .= '  <Font ss:Bold="1" ss:Color="#FFFFFF"/>' . "\n";
    $xml .= '  <Interior ss:Color="#4472C4" ss:Pattern="Solid"/>' . "\n";
    $xml .= '  <Alignment ss:Horizontal="Center"/>' . "\n";
    $xml .= '</Style>' . "\n";
    $xml .= '<Style ss:ID="DateTime">' . "\n";
    $xml .= '  <NumberFormat ss:Format="dd/mm/yyyy\ hh:mm:ss"/>' . "\n";
    $xml .= '</Style>' . "\n";
    $xml .= '</Styles>' . "\n";
    
    foreach ($deviceData as $deviceName => $records) {
        // Sanitize sheet name for XML
        $sheetName = htmlspecialchars(substr($deviceName, 0, 31), ENT_XML1, 'UTF-8');
        
        $xml .= '<Worksheet ss:Name="' . $sheetName . '">' . "\n";
        $xml .= '<Table>' . "\n";
        
        // Column widths
        $xml .= '<Column ss:Width="80"/>' . "\n";  // USER ID
        $xml .= '<Column ss:Width="120"/>' . "\n"; // NAME
        $xml .= '<Column ss:Width="150"/>' . "\n"; // DATE/TIME
        $xml .= '<Column ss:Width="80"/>' . "\n";  // DEVICE NO
        
        // Header row
        $xml .= '<Row>' . "\n";
        $xml .= '  <Cell ss:StyleID="Header"><Data ss:Type="String">USER ID</Data></Cell>' . "\n";
        $xml .= '  <Cell ss:StyleID="Header"><Data ss:Type="String">NAME</Data></Cell>' . "\n";
        $xml .= '  <Cell ss:StyleID="Header"><Data ss:Type="String">DATE/TIME</Data></Cell>' . "\n";
        $xml .= '  <Cell ss:StyleID="Header"><Data ss:Type="String">DEVICE NO</Data></Cell>' . "\n";
        $xml .= '</Row>' . "\n";
        
        // Data rows
        foreach ($records as $record) {
            $xml .= '<Row>' . "\n";
            $xml .= '  <Cell><Data ss:Type="String">' . htmlspecialchars($record['USER_ID'], ENT_XML1, 'UTF-8') . '</Data></Cell>' . "\n";
            $xml .= '  <Cell><Data ss:Type="String">' . htmlspecialchars($record['NAME'], ENT_XML1, 'UTF-8') . '</Data></Cell>' . "\n";
            $xml .= '  <Cell ss:StyleID="DateTime"><Data ss:Type="String">' . htmlspecialchars($record['CHECK_TIME'], ENT_XML1, 'UTF-8') . '</Data></Cell>' . "\n";
            $xml .= '  <Cell><Data ss:Type="String">' . htmlspecialchars($record['DEVICE_NO'], ENT_XML1, 'UTF-8') . '</Data></Cell>' . "\n";
            $xml .= '</Row>' . "\n";
        }
        
        $xml .= '</Table>' . "\n";
        $xml .= '</Worksheet>' . "\n";
    }
    
    $xml .= '</Workbook>';
    
    // Save as .xls (XML Spreadsheet format)
    $xlsFile = str_replace('.xlsx', '.xls', $outputFile);
    file_put_contents($xlsFile, $xml);
    
    return $xlsFile;
}

/**
 * Main export function
 */
function exportExcelByDevice($startDate = null, $endDate = null) {
    global $usePhpSpreadsheet;
    
    writeLog("Starting Excel export by device", 'INFO');
    
    // Get data from Oracle
    $deviceData = getAttendanceByDevice($startDate, $endDate);
    
    if (empty($deviceData)) {
        writeLog("No data to export", 'WARNING');
        return null;
    }
    
    $deviceCount = count($deviceData);
    $totalRecords = array_sum(array_map('count', $deviceData));
    writeLog("Found $totalRecords records across $deviceCount devices", 'INFO');
    
    // Output file
    $dateStr = date('d-m-Y');
    $outputFile = EXPORT_DIR . DIRECTORY_SEPARATOR . "ATTENDANCE {$dateStr}.xlsx";
    
    if ($usePhpSpreadsheet) {
        writeLog("Using PhpSpreadsheet for export", 'DEBUG');
        exportWithPhpSpreadsheet($deviceData, $outputFile);
    } else {
        writeLog("Using XML format for export (PhpSpreadsheet not available)", 'DEBUG');
        $outputFile = exportWithXml($deviceData, $outputFile);
    }
    
    writeLog("Excel export complete: $outputFile", 'INFO');
    return $outputFile;
}

// CLI execution
if (php_sapi_name() === 'cli' && basename(__FILE__) === basename($_SERVER['PHP_SELF'])) {
    echo "=== Excel Export by Device ===\n";
    
    $startDate = isset($argv[1]) ? $argv[1] : null;
    $endDate = isset($argv[2]) ? $argv[2] : null;
    
    $result = exportExcelByDevice($startDate, $endDate);
    
    if ($result) {
        echo "Export complete: $result\n";
    } else {
        echo "Export failed - check logs\n";
        exit(1);
    }
}
?>
