<?php
$f = "C:\\xampp\\htdocs\\Automation\\logs\\fast_dump_monitor.txt";
if (file_exists($f)) {
    $content = file_get_contents($f);
    $utf8 = mb_convert_encoding($content, 'UTF-8', 'UTF-16LE');
    echo "Log Output:\n" . $utf8 . "\n";
} else {
    echo "File not found\n";
}
?>
