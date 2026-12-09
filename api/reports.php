<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

try {
    $pdo = Database::pdo();
    Helpers::applyTimezone(Helpers::getSettings($pdo));
    Auth::requireRole(['admin']);

    $period = (string) ($_GET['period'] ?? 'harian');
    $today = date('Y-m-d');

    if ($period === 'custom') {
        $startDate = (string) ($_GET['start_date'] ?? $today);
        $endDate = (string) ($_GET['end_date'] ?? $today);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            Response::error('Format tanggal filter tidak valid (YYYY-MM-DD).', 422);
        }
        if ($startDate > $endDate) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }
    } else {
        $daysBack = match ($period) {
            'mingguan' => 6,
            'bulanan'  => 29,
            default    => 0,
        };
        $endDate = $today;
        $startDate = date('Y-m-d', strtotime("-{$daysBack} days"));
    }

    $stmt = $pdo->prepare(
        'SELECT * FROM orders WHERE order_date BETWEEN ? AND ? ORDER BY order_date DESC, id DESC'
    );
    $stmt->execute([$startDate, $endDate]);
    $allOrders = $stmt->fetchAll();

    $lunasOrders = [];
    $summary = [
        'total_orders'    => count($allOrders),
        'lunas_count'     => 0,
        'pending_count'   => 0,
        'ditolak_count'   => 0,
        'total_revenue'   => 0,
        'avg_order_value' => 0,
        'qris_count'      => 0,
        'tunai_count'     => 0,
        'qris_revenue'    => 0,
        'tunai_revenue'   => 0,
        'dinein_count'    => 0,
        'takeaway_count'  => 0,
    ];

    $dailyMap = [];
    foreach ($allOrders as $o) {
        $ps = (string) $o['payment_status'];
        if ($ps === 'Lunas') {
            $lunasOrders[] = $o;
            $tot = (int) $o['total'];
            $summary['lunas_count']++;
            $summary['total_revenue'] += $tot;

            if ($o['payment_method'] === 'QRIS') {
                $summary['qris_count']++;
                $summary['qris_revenue'] += $tot;
            } elseif ($o['payment_method'] === 'Tunai') {
                $summary['tunai_count']++;
                $summary['tunai_revenue'] += $tot;
            }

            if ($o['service_type'] === 'Dine-in') {
                $summary['dinein_count']++;
            } else {
                $summary['takeaway_count']++;
            }

            $d = (string) $o['order_date'];
            if (!isset($dailyMap[$d])) {
                $dailyMap[$d] = ['date' => $d, 'revenue' => 0, 'orders' => 0];
            }
            $dailyMap[$d]['revenue'] += $tot;
            $dailyMap[$d]['orders']++;
        } elseif ($ps === 'Ditolak') {
            $summary['ditolak_count']++;
        } else {
            $summary['pending_count']++;
        }
    }

    if ($summary['lunas_count'] > 0) {
        $summary['avg_order_value'] = (int) round($summary['total_revenue'] / $summary['lunas_count']);
    }

    $hydratedLunas = Helpers::hydrateOrders($pdo, $lunasOrders);

    // Hitung menu & add-on terlaris dari item transaksi lunas
    $menuAgg = [];
    $addonAgg = [];
    foreach ($hydratedLunas as $ord) {
        foreach ($ord['items'] as $it) {
            $mName = $it['menu_name'];
            if (!isset($menuAgg[$mName])) {
                $menuAgg[$mName] = ['name' => $mName, 'qty' => 0, 'revenue' => 0];
            }
            $menuAgg[$mName]['qty'] += (int) $it['quantity'];
            $menuAgg[$mName]['revenue'] += (int) $it['unit_price'] * (int) $it['quantity'];

            foreach ($it['addons'] as $ad) {
                $aName = $ad['addon_name'];
                if (!isset($addonAgg[$aName])) {
                    $addonAgg[$aName] = ['name' => $aName, 'qty' => 0, 'revenue' => 0];
                }
                $addonAgg[$aName]['qty'] += (int) $ad['quantity'];
                $addonAgg[$aName]['revenue'] += (int) $ad['line_total'];
            }
        }
    }

    $topMenus = array_values($menuAgg);
    usort($topMenus, static fn($a, $b) => $b['qty'] <=> $a['qty'] ?: $b['revenue'] <=> $a['revenue']);

    $topAddons = array_values($addonAgg);
    usort($topAddons, static fn($a, $b) => $b['qty'] <=> $a['qty'] ?: $b['revenue'] <=> $a['revenue']);

    // Bangun series harian yang kontinyu (maksimal 31 hari terakhir agar chart rapi)
    $dailySeries = [];
    $cursor = new DateTimeImmutable($startDate);
    $endDt = new DateTimeImmutable($endDate);
    $diffDays = (int) $cursor->diff($endDt)->format('%a');
    if ($diffDays > 30) {
        $cursor = $endDt->modify('-30 days');
    }
    while ($cursor <= $endDt) {
        $key = $cursor->format('Y-m-d');
        $dailySeries[] = $dailyMap[$key] ?? ['date' => $key, 'revenue' => 0, 'orders' => 0];
        $cursor = $cursor->modify('+1 day');
    }

    if (($_GET['format'] ?? '') === 'csv') {
        $filename = sprintf('laporan-seblak-teh-dewi-%s-%s.csv', $startDate, $endDate);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $out = fopen('php://output', 'wb');
        // UTF-8 BOM agar Excel langsung membaca karakter dengan benar
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Laporan Penjualan Seblak Teh Dewi', $startDate . ' s/d ' . $endDate]);
        fputcsv($out, ['Total Pesanan Lunas', $summary['lunas_count'], 'Total Pendapatan', $summary['total_revenue']]);
        fputcsv($out, []);
        fputcsv($out, [
            'Kode Pesanan',
            'Tanggal',
            'Jam Ambil',
            'Pelanggan',
            'Layanan',
            'Metode Bayar',
            'Status Dapur',
            'Rincian Item',
            'Total (Rp)',
        ]);
        foreach ($hydratedLunas as $ord) {
            $descParts = [];
            foreach ($ord['items'] as $it) {
                $adTxt = '';
                if (!empty($it['addons'])) {
                    $adList = array_map(static fn($a) => $a['addon_name'] . ($a['quantity'] > 1 ? ' x' . $a['quantity'] : ''), $it['addons']);
                    $adTxt = ' (+ ' . implode(', ', $adList) . ')';
                }
                $descParts[] = $it['quantity'] . 'x ' . $it['menu_name'] . $adTxt;
            }
            fputcsv($out, [
                $ord['order_code'],
                $ord['order_date'],
                $ord['pickup_time'],
                $ord['customer_name'],
                $ord['service_type'],
                $ord['payment_method'] ?? '-',
                $ord['kitchen_label'],
                implode('; ', $descParts),
                $ord['total'],
            ]);
        }
        fclose($out);
        exit;
    }

    Response::ok([
        'period'       => $period,
        'start_date'   => $startDate,
        'end_date'     => $endDate,
        'summary'      => $summary,
        'top_menus'    => $topMenus,
        'top_addons'   => $topAddons,
        'daily_series' => $dailySeries,
        'transactions' => $hydratedLunas,
    ]);
} catch (Throwable $e) {
    Response::error('Gagal membuat laporan: ' . $e->getMessage(), 500);
}
