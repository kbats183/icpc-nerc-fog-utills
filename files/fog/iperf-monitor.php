<?php
$logFile = '/opt/iperf.log';

if (!file_exists($logFile)) {
    fwrite(STDERR, "File $logFile doesn't exist.\n");
    exit(1);
}

// Устанавливаем неограниченное время выполнения
set_time_limit(5);

$fp = fopen($logFile, 'r');
if (!$fp) {
    fwrite(STDERR, "Failed to open $logFile\n");
    exit(1);
}

// fseek($fp, 0, SEEK_END);

while (true) {
    $line = fgets($fp);
    if ($line !== false) {
        echo trim($line) . PHP_EOL;
        ob_flush();
        flush();
    } else {
        usleep(500000); // 0.5 sec
        clearstatcache(false, $logFile);
    }
}
?>
