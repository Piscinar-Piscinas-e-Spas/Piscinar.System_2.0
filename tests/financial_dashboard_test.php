<?php
// Run: C:\xampp\php\php.exe tests/financial_dashboard_test.php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../src/bootstrap.php';

function check($ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}

$service = new App\Services\FinancialDashboardService();
$timezone = new DateTimeZone('America/Sao_Paulo');
$sources = ['vendas', 'servicos', 'compras', 'despesas'];
$series = [];
foreach ($sources as $index => $source) {
    $series[$source] = [
        2025 => array_fill(1, 12, 100.0 * ($index + 1)),
        2026 => array_fill(1, 12, 200.0 * ($index + 1)),
    ];
}

foreach ([1, 11, 12] as $month) {
    $today = new DateTimeImmutable(sprintf('2026-%02d-09', $month), $timezone);
    $withFuture = $series;
    foreach ($sources as $source) {
        $withFuture[$source][2027] = [1 => 999999.0, 6 => 2310.0];
        for ($futureMonth = $month + 1; $futureMonth <= 12; $futureMonth++) {
            $withFuture[$source][2026][$futureMonth] = 888888.0;
        }
    }

    foreach ([['vendas'], $sources] as $selected) {
        $expected = $service->buildAnalysis($series, $selected, $today);
        $actual = $service->buildAnalysis($withFuture, $selected, $today);
        check($actual === $expected, 'Future data must not affect any dashboard metric');
        check($actual['years'] === [2026, 2025], 'Future years must not create columns');
        foreach ($actual['rows'] as $row) {
            check(($row['values'][0]['value'] === null) === ($row['month'] > $month), 'Only future months in current year are blank');
            check($row['values'][1]['value'] !== null, 'Previous year stays complete');
        }
    }
}

$november = $service->buildAnalysis($series, ['vendas'], new DateTimeImmutable('2026-11-09', $timezone));
check($november['year_totals'][2026] === 2200.0, 'Current year total stops at November');
check($november['rows'][10]['month_average'] === 100.0, 'Incomplete current month excluded from historical average');
check($november['current_month_total'] === 200.0, 'Current month remains visible');

$series['vendas'][2027] = [1 => 400.0, 2 => 900.0];
$january = $service->buildAnalysis($series, ['vendas'], new DateTimeImmutable('2027-01-01', $timezone));
check($january['years'] === [2027, 2026, 2025], 'New year appears when it starts');
check($january['year_totals'][2027] === 400.0, 'New year total includes January only');
check($january['year_totals'][2026] === 2400.0, 'Previous December becomes historical');
$empty = $service->buildAnalysis(['vendas' => [2027 => [1 => 400.0]]], ['vendas'], new DateTimeImmutable('2026-11-09', $timezone));
check($empty['years'] === [] && $empty['heat_max'] === 0.0, 'Future-only data leaves no columns or heat values');

echo "OK: future years/months, totals, averages, source filters, empty history and year rollover.\n";
