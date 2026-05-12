<?php
$f = "C:\\xampp\\htdocs\\Automation\\logs\\fast_dump_test_final_4.txt";
if (file_exists($f)) {
    // Read UTF-16 and convert to UTF-8
    $content = file_get_contents($f);
    $utf8 = mb_convert_encoding($content, 'UTF-8', 'UTF-16LE');
    echo "Log Output:\n" . $utf8 . "\n";
} else {
    echo "File not found\n";
}
?>
