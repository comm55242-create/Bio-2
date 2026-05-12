<?php
$ip = '192.168.0.231';
$ports = [80, 443, 4370, 5005, 8080];
foreach ($ports as $port) {
    echo "Checking $ip:$port ... ";
    $s = @fsockopen($ip, $port, $errno, $errstr, 1);
    if ($s) {
        echo "OPEN\n";
        fclose($s);
    } else {
        echo "CLOSED ($errstr)\n";
    }
}
