<?php
$d = "2026-01-21";
$t = "1171";
$combo = "$d $t";
echo "Combo: $combo\n";
echo "Date: " . date("Y-m-d H:i:s", strtotime($combo)) . "\n";
?>
