<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/auth.php';

// Enforce super_admin or staff with 'reports.view' (or 'commissions.manage') permission
if (!has_permission('reports.view') && !has_permission('commissions.manage')) {
    require_permission('reports.view');
} else {
    require_role(['super_admin', 'staff']);
}

$pdo = db();

// Year filter (defaults to current year)
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
if ($selectedYear < 2020 || $selectedYear > 2100) {
    $selectedYear = (int)date('Y');
}

// Build 12-month report array (01..12)
$monthlyReport = [];
for ($m = 1; $m <= 12; $m++) {
    $ym = sprintf('%04d-%02d', $selectedYear, $m);
    $monthlyReport[$ym] = [
        'ym'                => $ym,
        'month_name'        => date('F Y', strtotime($ym . '-01')),
        'approved_payments' => 0,
        'revenue'           => 0.0,
        'direct_comm'       => 0.0,
        'upline_comm'       => 0.0,
        'total_comm'        => 0.0,
        'payouts_sent'      => 0.0,
        'net_retained'      => 0.0,
    ];
}

// 1. Approved Revenue per month
$revStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(COALESCE(reviewed_at, created_at), '%Y-%m') AS ym,
            COUNT(*) AS cnt,
            COALESCE(SUM(amount), 0) AS total
     FROM payments
     WHERE status = 'approved'
       AND YEAR(COALESCE(reviewed_at, created_at)) = :yr
     GROUP BY ym"
);
$revStmt->execute([':yr' => $selectedYear]);
foreach ($revStmt->fetchAll() as $r) {
    if (isset($monthlyReport[$r['ym']])) {
        $monthlyReport[$r['ym']]['approved_payments'] = (int)$r['cnt'];
        $monthlyReport[$r['ym']]['revenue']           = round((float)$r['total'], 2);
    }
}

// 2. Commissions earned per month (Direct vs Upline)
$commStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
            COALESCE(SUM(CASE WHEN type = 'direct' THEN amount ELSE 0 END), 0) AS direct_sum,
            COALESCE(SUM(CASE WHEN type = 'upline' THEN amount ELSE 0 END), 0) AS upline_sum,
            COALESCE(SUM(amount), 0) AS total_sum
     FROM commissions
     WHERE YEAR(created_at) = :yr
     GROUP BY ym"
);
$commStmt->execute([':yr' => $selectedYear]);
foreach ($commStmt->fetchAll() as $c) {
    if (isset($monthlyReport[$c['ym']])) {
        $monthlyReport[$c['ym']]['direct_comm'] = round((float)$c['direct_sum'], 2);
        $monthlyReport[$c['ym']]['upline_comm'] = round((float)$c['upline_sum'], 2);
        $monthlyReport[$c['ym']]['total_comm']  = round((float)$c['total_sum'], 2);
    }
}

// 3. Payouts disbursed per month
$payStmt = $pdo->prepare(
    "SELECT DATE_FORMAT(paid_date, '%Y-%m') AS ym,
            COALESCE(SUM(amount), 0) AS total
     FROM payouts
     WHERE YEAR(paid_date) = :yr
     GROUP BY ym"
);
$payStmt->execute([':yr' => $selectedYear]);
foreach ($payStmt->fetchAll() as $p) {
    if (isset($monthlyReport[$p['ym']])) {
        $monthlyReport[$p['ym']]['payouts_sent'] = round((float)$p['total'], 2);
    }
}

// Compute Net Retained and Grand Totals
$grandTotals = [
    'approved_payments' => 0,
    'revenue'           => 0.0,
    'direct_comm'       => 0.0,
    'upline_comm'       => 0.0,
    'total_comm'        => 0.0,
    'payouts_sent'      => 0.0,
    'net_retained'      => 0.0,
];

foreach ($monthlyReport as &$mRow) {
    $mRow['net_retained'] = round($mRow['revenue'] - $mRow['total_comm'], 2);
    $grandTotals['approved_payments'] += $mRow['approved_payments'];
    $grandTotals['revenue']           += $mRow['revenue'];
    $grandTotals['direct_comm']       += $mRow['direct_comm'];
    $grandTotals['upline_comm']       += $mRow['upline_comm'];
    $grandTotals['total_comm']        += $mRow['total_comm'];
    $grandTotals['payouts_sent']      += $mRow['payouts_sent'];
    $grandTotals['net_retained']      += $mRow['net_retained'];
}
unset($mRow);

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $filename = 'winora_financial_report_' . $selectedYear . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM for Excel compatibility
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'Month',
        'Approved Payments Count',
        'Approved Revenue (LKR)',
        'Direct Commissions (LKR)',
        'Upline Commissions (LKR)',
        'Total Commissions (LKR)',
        'Payouts Disbursed (LKR)',
        'Net Revenue After Commissions (LKR)',
    ]);

    foreach ($monthlyReport as $row) {
        fputcsv($out, [
            $row['month_name'],
            $row['approved_payments'],
            number_format($row['revenue'], 2, '.', ''),
            number_format($row['direct_comm'], 2, '.', ''),
            number_format($row['upline_comm'], 2, '.', ''),
            number_format($row['total_comm'], 2, '.', ''),
            number_format($row['payouts_sent'], 2, '.', ''),
            number_format($row['net_retained'], 2, '.', ''),
        ]);
    }

    fputcsv($out, [
        'TOTAL (' . $selectedYear . ')',
        $grandTotals['approved_payments'],
        number_format($grandTotals['revenue'], 2, '.', ''),
        number_format($grandTotals['direct_comm'], 2, '.', ''),
        number_format($grandTotals['upline_comm'], 2, '.', ''),
        number_format($grandTotals['total_comm'], 2, '.', ''),
        number_format($grandTotals['payouts_sent'], 2, '.', ''),
        number_format($grandTotals['net_retained'], 2, '.', ''),
    ]);

    fclose($out);
    exit;
}

$pageTitle  = 'Monthly Financial Reports';
$layoutRole = 'admin';
require_once dirname(__DIR__) . '/includes/layout/header.php';
?>

<div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Financial Reports (<?= $selectedYear ?>)</h3>
        <p class="text-muted small mb-0">Monthly breakdown of approved course revenue, advisor commissions, and payouts.</p>
    </div>
    <div class="d-flex gap-2">
        <form method="GET" action="" class="d-flex gap-2">
            <select name="year" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php for ($y = (int)date('Y') + 1; $y >= 2024; $y--): ?>
                    <option value="<?= $y ?>" <?= $selectedYear === $y ? 'selected' : '' ?>>Year <?= $y ?></option>
                <?php endfor; ?>
            </select>
        </form>
        <a href="?year=<?= $selectedYear ?>&export=csv" class="btn btn-sm btn-success">
            <i class="bi bi-file-earmark-spreadsheet me-1"></i> Export CSV
        </a>
    </div>
</div>

<div class="card shadow-sm border-0">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Month</th>
                        <th class="text-center">Approved Slips</th>
                        <th class="text-end">Approved Revenue</th>
                        <th class="text-end">Direct Comm.</th>
                        <th class="text-end">Upline Comm.</th>
                        <th class="text-end">Total Comm.</th>
                        <th class="text-end">Payouts Sent</th>
                        <th class="text-end pe-3">Net Retained</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($monthlyReport as $row): ?>
                        <tr>
                            <td class="ps-3 fw-semibold"><?= e_($row['month_name']) ?></td>
                            <td class="text-center"><?= (int)$row['approved_payments'] ?></td>
                            <td class="text-end text-success fw-semibold"><?= e_(format_lkr($row['revenue'])) ?></td>
                            <td class="text-end small"><?= e_(format_lkr($row['direct_comm'])) ?></td>
                            <td class="text-end small"><?= e_(format_lkr($row['upline_comm'])) ?></td>
                            <td class="text-end text-primary fw-semibold"><?= e_(format_lkr($row['total_comm'])) ?></td>
                            <td class="text-end small"><?= e_(format_lkr($row['payouts_sent'])) ?></td>
                            <td class="text-end pe-3 fw-bold <?= $row['net_retained'] >= 0 ? 'text-dark' : 'text-danger' ?>">
                                <?= e_(format_lkr($row['net_retained'])) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-dark fw-bold">
                    <tr>
                        <td class="ps-3">TOTAL (<?= $selectedYear ?>)</td>
                        <td class="text-center"><?= (int)$grandTotals['approved_payments'] ?></td>
                        <td class="text-end"><?= e_(format_lkr($grandTotals['revenue'])) ?></td>
                        <td class="text-end"><?= e_(format_lkr($grandTotals['direct_comm'])) ?></td>
                        <td class="text-end"><?= e_(format_lkr($grandTotals['upline_comm'])) ?></td>
                        <td class="text-end"><?= e_(format_lkr($grandTotals['total_comm'])) ?></td>
                        <td class="text-end"><?= e_(format_lkr($grandTotals['payouts_sent'])) ?></td>
                        <td class="text-end pe-3"><?= e_(format_lkr($grandTotals['net_retained'])) ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/layout/footer.php'; ?>