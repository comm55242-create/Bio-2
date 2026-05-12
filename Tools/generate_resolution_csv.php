<?php
/**
 * generate_resolution_csv.php
 * 
 * Generates a CSV file (userid_resolution.csv) listing users who have
 * multiple UserIDs in Oracle.
 * 
 * It attempts to auto-select the "Correct" ID based on heuristics:
 * 1. ID contains parts of the Name (e.g. "8710" in "SBP8710")
 * 2. ID is Alphanumeric (often the badge)
 * 3. Fallback: Manual review required.
 */
require_once __DIR__ . '/../config.php';

$conn = getOracleConnection();
if (!$conn) die("DB Connection failed");

$csvFile = 'userid_resolution.csv';
$fp = fopen($csvFile, 'w');
// Header
fputcsv($fp, ['NAME', 'ID_1', 'COUNT_1', 'ID_2', 'COUNT_2', 'ID_3', 'COUNT_3', 'RECOMMENDED_ID', 'NOTES']);

echo "Scanning for UserID conflicts...\n";

// Get all UserIDs per Name
$sql = "SELECT NAME, USER_ID, COUNT(*) as CNT 
        FROM ATTENDANCE_LOG 
        GROUP BY NAME, USER_ID 
        ORDER BY NAME, CNT DESC";
$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

$data = [];
while ($row = oci_fetch_assoc($stmt)) {
    $name = $row['NAME'];
    if (!isset($data[$name])) $data[$name] = [];
    $data[$name][] = [
        'id' => $row['USER_ID'], 
        'count' => $row['CNT']
    ];
}

$startCount = 0;
foreach ($data as $name => $ids) {
    if (count($ids) < 2) continue; // No conflict
    $startCount++;

    $row = [$name];
    $candidates = [];
    
    // Flatten IDs into columns (up to 3)
    for ($i = 0; $i < 3; $i++) {
        if (isset($ids[$i])) {
            $row[] = $ids[$i]['id'];
            $row[] = $ids[$i]['count'];
            $candidates[] = $ids[$i]['id'];
        } else {
            $row[] = '';
            $row[] = '';
        }
    }

    // Heuristics
    $recommended = '';
    $notes = '';
    $scores = [];

    foreach ($candidates as $id) {
        $scores[$id] = 0;
        
        // Rule 1: ID is substring of Name (e.g. 8710 inside SBP8710)
        // Remove 'SBP' or non-digits for cleaner check?
        if (strpos($name, (string)$id) !== false) {
            $scores[$id] += 10;
        }

        // Rule 2: ID contains letters (Alphanumeric badge like 'WE053')
        if (preg_match('/[a-zA-Z]/', $id)) {
            $scores[$id] += 5;
        }

        // Rule 3: Length? 
        // If Name is SBP..., ID usually 5-6 digits.
        // If Name is WE..., ID often matches Name.
    }

    // Pick Winner
    arsort($scores);
    $bestId = array_key_first($scores);
    $bestScore = $scores[$bestId];

    if ($bestScore > 0) {
        $recommended = $bestId;
        $notes = "Auto-detected (Score: $bestScore)";
    } else {
        // Tie-breaker: Maybe the one with MORE records?
        // Actually, safer to leave blank if unsure.
        // But users want guidance.
        // Let's look at ID format. If one is typical DB ID (N digits) and other is not...
        $notes = "Manual Review Needed";
    }
    
    // Additional heuristics for specific verified cases
    if ($name === 'WE053') {
        // Known case: Name matches ID pattern, but IDs are 326813 and 885.
        // If 885 is badge... 
        // We leave it for user to decide.
        $notes .= " (Check WE053)";
    }

    $row[] = $recommended;
    $row[] = $notes;

    fputcsv($fp, $row);
}

fclose($fp);
echo "Found $startCount users with conflicts. Exported to $csvFile.\n";
echo "Please review column 'RECOMMENDED_ID' and correct if necessary.\n";
?>
