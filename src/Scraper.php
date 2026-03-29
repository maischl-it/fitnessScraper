<?php

namespace App;

class Scraper
{
    private const API_BASE = 'https://dein.ai-fitness.de/nox/public/v1/studios';
    private const TENANT_HEADER = 'x-tenant: bestfit';
    private const DEFAULT_STUDIO_ID = '1411606360'; // Weiden

    private string $studioId;
    private string $dataDir;

    public function __construct(string $studioId = self::DEFAULT_STUDIO_ID, string $dataDir = __DIR__ . '/../data')
    {
        $this->studioId = $studioId;
        $this->dataDir = $dataDir;

        if (!is_dir($this->dataDir)) {
            mkdir($this->dataDir, 0755, true);
        }
    }

    /**
     * Fetch current utilization data from the API.
     */
    private function httpGet(string $url): string
    {
        $context = stream_context_create([
            'http' => [
                'header' => self::TENANT_HEADER . "\r\nAccept: application/json",
                'timeout' => 15,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            throw new \RuntimeException("Failed to fetch: $url");
        }

        return $response;
    }

    public function fetchUtilization(): array
    {
        $url = self::API_BASE . '/' . $this->studioId . '/utilization';
        $response = $this->httpGet($url);

        $data = json_decode($response, true);
        if (!is_array($data) || !isset($data['items'])) {
            throw new \RuntimeException('Unexpected API response structure - missing "items" key');
        }

        return $data;
    }

    /**
     * Fetch studio info.
     */
    public function fetchStudioInfo(): array
    {
        $url = self::API_BASE . '/' . $this->studioId;

        try {
            $response = $this->httpGet($url);
            return json_decode($response, true) ?? ['name' => 'AI Fitness Weiden', 'id' => $this->studioId];
        } catch (\Exception $e) {
            return ['name' => 'AI Fitness Weiden', 'id' => $this->studioId];
        }
    }

    /**
     * Scrape and store a data point. Returns the stored record.
     */
    public function scrapeAndStore(): array
    {
        $data = $this->fetchUtilization();
        $timestamp = date('c');
        $dateKey = date('Y-m-d');

        $record = [
            'timestamp' => $timestamp,
            'date' => $dateKey,
            'all_slots' => $data['items'],
            'studio_hours' => [
                'open' => $data['startTime'] ?? null,
                'close' => $data['endTime'] ?? null,
            ],
        ];

        $file = $this->dataDir . '/' . $dateKey . '.json';
        file_put_contents($file, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $record;
    }

    /**
     * Load all historical data, optionally filtered by date range.
     */
    public function loadHistory(?string $from = null, ?string $to = null): array
    {
        $files = glob($this->dataDir . '/*.json');
        sort($files);

        $allRecords = [];
        foreach ($files as $file) {
            $dateKey = basename($file, '.json');
            if ($from && $dateKey < $from) continue;
            if ($to && $dateKey > $to) continue;

            $content = file_get_contents($file);
            $record = json_decode($content, true);
            if (is_array($record) && isset($record['date'])) {
                $allRecords[] = $record;
            }
        }

        return $allRecords;
    }

    /**
     * Get aggregated analytics: average occupancy by hour, peak/off-peak.
     */
    public function getAnalytics(?string $from = null, ?string $to = null): array
    {
        $records = $this->loadHistory($from, $to);

        if (empty($records)) {
            return [
                'hourly_avg' => [],
                'weekly_avg' => [],
                'peak_hours' => [],
                'offpeak_hours' => [],
                'daily_trend' => [],
                'total_days' => 0,
                'date_range' => ['from' => $from, 'to' => $to],
            ];
        }

        $dayNames = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        // Aggregate by weekday + hour across all days
        $weekdayHourly = []; // weekday => hour => [percentages]
        $hourlyData = [];    // hour => [percentages]
        $dailyAvg = [];

        foreach ($records as $record) {
            if (!isset($record['date'], $record['all_slots'])) continue;

            $weekday = date('N', strtotime($record['date'])); // 1=Monday, 7=Sunday
            $dayName = $dayNames[$weekday - 1];
            $date = $record['date'];
            $daySum = 0;

            foreach ($record['all_slots'] as $slot) {
                $hour = (int) substr($slot['startTime'], 0, 2);
                $pct = $slot['percentage'];

                $weekdayHourly[$dayName][$hour][] = $pct;
                $hourlyData[$hour][] = $pct;
                $daySum += $pct;
            }

            $slotCount = count($record['all_slots']);
            if ($slotCount > 0) {
                $dailyAvg[] = [
                    'date' => $date,
                    'weekday' => $dayName,
                    'avg_percentage' => round($daySum / $slotCount, 1),
                ];
            }
        }

        // Overall hourly averages
        $hourlyAvg = [];
        foreach ($hourlyData as $hour => $percentages) {
            $hourlyAvg[$hour] = round(array_sum($percentages) / count($percentages), 1);
        }
        ksort($hourlyAvg);

        // Per-weekday hourly averages
        $weeklyAvg = [];
        foreach ($dayNames as $dayName) {
            if (!isset($weekdayHourly[$dayName])) continue;
            $hours = $weekdayHourly[$dayName];
            ksort($hours);
            $dayData = [];
            foreach ($hours as $hour => $percentages) {
                $dayData[$hour] = round(array_sum($percentages) / count($percentages), 1);
            }
            $weeklyAvg[$dayName] = $dayData;
        }

        // Peak and off-peak across all data
        $avgValues = array_values($hourlyAvg);
        $overallAvg = !empty($avgValues) ? array_sum($avgValues) / count($avgValues) : 0;
        $threshold = $overallAvg * 1.2;

        $peakHours = [];
        $offpeakHours = [];
        foreach ($hourlyAvg as $hour => $avg) {
            if ($avg >= $threshold) {
                $peakHours[] = ['hour' => $hour, 'avg_percentage' => $avg];
            } else {
                $offpeakHours[] = ['hour' => $hour, 'avg_percentage' => $avg];
            }
        }

        usort($peakHours, fn($a, $b) => $b['avg_percentage'] <=> $a['avg_percentage']);
        usort($offpeakHours, fn($a, $b) => $a['avg_percentage'] <=> $b['avg_percentage']);

        usort($dailyAvg, fn($a, $b) => $a['date'] <=> $b['date']);

        return [
            'hourly_avg' => $hourlyAvg,
            'weekly_avg' => $weeklyAvg,
            'peak_hours' => $peakHours,
            'offpeak_hours' => $offpeakHours,
            'daily_trend' => $dailyAvg,
            'overall_avg' => round($overallAvg, 1),
            'total_days' => count($records),
            'date_range' => [
                'from' => $from ?? ($records[0]['date'] ?? null),
                'to' => $to ?? (end($records)['date'] ?? null),
            ],
        ];
    }

    /**
     * Export data as CSV string.
     */
    public function exportCsv(?string $from = null, ?string $to = null): string
    {
        $records = $this->loadHistory($from, $to);

        $lines = ["timestamp,date,hour,percentage,level"];
        foreach ($records as $record) {
            if (!isset($record['all_slots'])) continue;
            foreach ($record['all_slots'] as $slot) {
                $lines[] = implode(',', [
                    $record['timestamp'],
                    $record['date'],
                    (int) substr($slot['startTime'], 0, 2),
                    $slot['percentage'],
                    $slot['level'] ?? '',
                ]);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public function getDataDir(): string
    {
        return $this->dataDir;
    }
}
