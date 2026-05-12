<?php
/**
 * Populate Master User Location Table
 * 
 * Purpose:
 * Analyzes the ATTENDANCE_LOG to determine the "Home Branch" for each user
 * based on where they punch the most.
 * 
 * Logic:
 * 1. Load Device Locations from MASTER_DEVICES_LOC table.
 * 2. Query ATTENDANCE_LOG to count punches per User per Device.
 * 3. Aggregates counts by Location.
 * 4. Assigns the Location with the highest count as the User's Home Branch.
 * 5. Updates MASTER_USER_LOC table.
 */

require_once __DIR__ . '/../config.php';

// --- 1. Connect to Oracle ---
echo "Connecting to Oracle...\n";
$conn = getOracleConnection();
if (!$conn) {
    die("❌ Failed to connect to Oracle.\n");
}

// --- 2. Load Device Locations ---
echo "Loading Device Locations...\n";
$deviceLocMap = [];
$sqlDevices = "SELECT NAME, LOCATION FROM MASTER_DEVICES_LOC";
$stmt = oci_parse($conn, $sqlDevices);
oci_execute($stmt);
while ($row = oci_fetch_assoc($stmt)) {
    // Map DeviceName (Upper) -> Location
    $key = strtoupper(trim($row['NAME']));
    $deviceLocMap[$key] = trim($row['LOCATION']);
}
oci_free_statement($stmt);
echo "Loaded " . count($deviceLocMap) . " device locations.\n";

if (empty($deviceLocMap)) {
    die("❌ Error: No device locations found in MASTER_DEVICES_LOC. Please populate that table first.\n");
}

// --- 3. Analyze Attendance Log ---
echo "Analyzing Attendance Data (This may take a moment)...\n";

// Query aggregated counts directly in Oracle for speed if possible?
// But we need to join with our PHP map if the map logic is complex.
// Actually, it's better to fetch User, Device, Count grouped.
$sqlStats = "SELECT USER_ID, DEVICE_NAME, COUNT(*) as CNT 
             FROM ATTENDANCE_LOG 
             GROUP BY USER_ID, DEVICE_NAME";

$stmt = oci_parse($conn, $sqlStats);
oci_execute($stmt);

$userStats = []; // UserID -> [Location -> Count]

while ($row = oci_fetch_assoc($stmt)) {
    $userId = trim($row['USER_ID']);
    $deviceName = strtoupper(trim($row['DEVICE_NAME']));
    $count = (int)$row['CNT'];
    
    // Find Location for this device
    $location = $deviceLocMap[$deviceName] ?? 'UNKNOWN';
    
    if ($location === 'UNKNOWN') {
        // Fallback: Check if device name itself might be a hint? 
        // For now, track as Unknown.
    }
    
    if (!isset($userStats[$userId])) {
        $userStats[$userId] = [];
    }
    if (!isset($userStats[$userId][$location])) {
        $userStats[$userId][$location] = 0;
    }
    $userStats[$userId][$location] += $count;
}
oci_free_statement($stmt);

echo "Analyzed punch distribution for " . count($userStats) . " users.\n";

// --- 4. Determine Home Branch ---
echo "Determining Home Branch for each user...\n";

$userLocations = []; // UserID -> BestLocation

foreach ($userStats as $userId => $locCounts) {
    // Sort locations by count descending
    arsort($locCounts);
    
    // Get top location
    $bestLoc = key($locCounts);
    $bestCount = current($locCounts);
    
    // Optional: Logic for ties? Just take the first one (arsort preserves order/determinism usually)
    
    if ($bestLoc !== 'UNKNOWN') {
        $userLocations[$userId] = $bestLoc;
    } else {
        // If mostly unknown, see if there is a 2nd best?
        // Logic: specific requirements? For now, assign Unknown if all punches are unknown.
         $userLocations[$userId] = 'UNKNOWN-DEVICE';
    }
}

// --- 5. Update MASTER_USER_LOC ---
echo "Updating MASTER_USER_LOC table...\n";

// Prepare Merge/Insert SQL
// We use MERGE to update existing or insert new
$sqlMerge = "MERGE INTO MASTER_USER_LOC target
             USING (SELECT :user_id as USER_ID, :location as LOCATION FROM dual) source
             ON (target.USER_ID = source.USER_ID)
             WHEN MATCHED THEN
                 UPDATE SET target.LOCATION = source.LOCATION
             WHEN NOT MATCHED THEN
                 INSERT (USER_ID, LOCATION) VALUES (source.USER_ID, source.LOCATION)";

$stmt = oci_parse($conn, $sqlMerge);

$updated = 0;
$total = count($userLocations);
$batchSize = 1000;
$i = 0;

foreach ($userLocations as $userId => $location) {
    oci_bind_by_name($stmt, ':user_id', $userId);
    oci_bind_by_name($stmt, ':location', $location);
    
    oci_execute($stmt, OCI_NO_AUTO_COMMIT); // Batch commit
    $updated++;
    $i++;
    
    if ($i % $batchSize == 0) {
        oci_commit($conn);
        echo "   Processed $i / $total users...\n";
    }
}
oci_commit($conn); // Final commit

echo "Done.\n";
echo "✅ Successfully assigned locations for $updated users.\n";

// --- Report Summary ---
$locSummary = array_count_values($userLocations);
arsort($locSummary);
echo "\n--- User Distribution Summary ---\n";
foreach ($locSummary as $loc => $cnt) {
    echo "  - $loc: $cnt users\n";
}
echo "-------------------------------\n";

oci_free_statement($stmt);
oci_close($conn);
?>
