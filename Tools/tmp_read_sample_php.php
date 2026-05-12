<?php
$f = "C:\\Users\\USER\\Workspaces\\htdocs\\bio-2\\automation\\ALL.csv";
$h = fopen($f, "r");
echo "--- ALL.csv Sample Read ---\n";
$header = fgetcsv($h);
print_r($header);

echo "\n--- First 5 Rows ---\n";
$count = 0;
while (($row = fgetcsv($h)) !== false) {
    print_r($row);
    $count++;
    if ($count >= 5) break;
}
fclose($h);
?>
