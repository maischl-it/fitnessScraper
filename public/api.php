<?php

/**
 * Simple API endpoint for the dashboard.
 *
 * Routes:
 *   ?action=scrape       - Trigger a scrape now
 *   ?action=current      - Get current utilization (live from API)
 *   ?action=analytics    - Get aggregated analytics
 *   ?action=history      - Get raw historical data
 *   ?action=export_csv   - Download CSV export
 *   ?action=studio_info  - Get studio information
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

header('Content-Type: application/json');

require_once __DIR__ . '/../src/Scraper.php';

$scraper = new App\Scraper();
$action = $_GET['action'] ?? 'current';
$from = $_GET['from'] ?? null;
$to = $_GET['to'] ?? null;

try {
    switch ($action) {
        case 'scrape':
            $record = $scraper->scrapeAndStore();
            echo json_encode(['status' => 'ok', 'data' => $record]);
            break;

        case 'current':
            $data = $scraper->fetchUtilization();
            echo json_encode(['status' => 'ok', 'data' => $data]);
            break;

        case 'analytics':
            $analytics = $scraper->getAnalytics($from, $to);
            echo json_encode(['status' => 'ok', 'data' => $analytics]);
            break;

        case 'history':
            $history = $scraper->loadHistory($from, $to);
            echo json_encode(['status' => 'ok', 'data' => $history]);
            break;

        case 'export_csv':
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="fitness_data.csv"');
            echo $scraper->exportCsv($from, $to);
            break;

        case 'studio_info':
            $info = $scraper->fetchStudioInfo();
            echo json_encode(['status' => 'ok', 'data' => $info]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Unknown action: ' . $action]);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
    ]);
}
