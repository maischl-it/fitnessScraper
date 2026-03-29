<?php

/**
 * Cron script - run once a day to collect the full daily utilization.
 *
 * Example crontab (daily at 23:00):
 *   0 23 * * * php /path/to/cron.php
 *
 * Or run manually: php cron.php
 */

require_once __DIR__ . '/src/Scraper.php';

$scraper = new App\Scraper();

try {
    $record = $scraper->scrapeAndStore();
    $slotCount = count($record['all_slots'] ?? []);
    $msg = sprintf(
        "[%s] Scraped %s: %d slots stored",
        $record['timestamp'],
        $record['date'],
        $slotCount
    );
    echo $msg . PHP_EOL;
    file_put_contents(__DIR__ . '/data/scraper.log', $msg . PHP_EOL, FILE_APPEND);
} catch (\Exception $e) {
    $msg = sprintf("[%s] ERROR: %s", date('c'), $e->getMessage());
    echo $msg . PHP_EOL;
    file_put_contents(__DIR__ . '/data/scraper.log', $msg . PHP_EOL, FILE_APPEND);
    exit(1);
}
