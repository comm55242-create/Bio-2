<?php
/**
 * device_list_backend.php
 * Returns the device list (no pinging) for immediate display.
 */

header('Content-Type: application/json');

$devices = [];
require_once __DIR__ . '/config.php';

$conn = getOracleConnection();
if (!$conn) {
    echo json_encode(['error' => 'Database Connection Failed']);
    exit;
}

$devices = [];
$sql = "SELECT DEVICE_NO as ID, NAME, IP_ADDRESS as IP, 'Unknown' as LOCATION 
        FROM DEVICES 
        ORDER BY NAME ASC";

$stmt = oci_parse($conn, $sql);
oci_execute($stmt);

while (($row = oci_fetch_array($stmt, OCI_ASSOC + OCI_RETURN_NULLS)) !== false) {
    $devices[] = [
        'id'   => $row['ID'],
        'name' => $row['NAME'],
        'ip'   => $row['IP'],
        'location' => $row['LOCATION']
    ];
}

oci_free_statement($stmt);
oci_close($conn);

echo json_encode([
    'total'   => count($devices),
    'devices' => $devices
]);
