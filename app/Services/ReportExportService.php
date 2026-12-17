<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportService
{
    public function streamReport(array $reportData, string $format): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('Outlet Bakery')
            ->setTitle('Laporan Penjualan Outlet Bakery');

        // Sheet 1: Ringkasan Penjualan
        $summarySheet = $spreadsheet->getActiveSheet();
        $summarySheet->setTitle('Ringkasan');

        $summaryRows = [
            ['LAPORAN PENJUALAN OUTLET BAKERY'],
            ['Periode', $reportData['period_label']],
            ['Tanggal Cetak', now()->format('d/m/Y H:i') . ' WIB'],
            [],
            ['Metrik', 'Nilai'],
            ['Total Pendapatan', $reportData['summary']['period_revenue']],
            ['Jumlah Transaksi', $reportData['summary']['total_transactions']],
            ['Total Item Terjual', $reportData['summary']['items_sold']],
            ['Rata-rata Nilai Transaksi', $reportData['summary']['average_per_transaction']],
            [],
            ['Produk Terlaris', 'Kategori', 'Qty Terjual', 'Pendapatan (Rp)'],
        ];

        foreach ($reportData['top_products'] as $top) {
            $summaryRows[] = [
                $top['name'],
                $top['category'],
                $top['sold_qty'],
                $top['revenue'],
            ];
        }

        $summaryRows[] = [];
        $summaryRows[] = ['Bahan Baku', 'Stok Saat Ini', 'Kapasitas', 'Satuan', 'Status'];
        foreach ($reportData['inventori'] as $inv) {
            $summaryRows[] = [
                $inv['name'],
                $inv['stock'],
                $inv['capacity'],
                $inv['unit'],
                $inv['stock'] <= $inv['min_stock'] ? 'Hampir habis' : 'Aman',
            ];
        }

        $summarySheet->fromArray($summaryRows, null, 'A1');
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $summarySheet->getStyle('A5:B5')->getFont()->setBold(true);
        $summarySheet->getStyle('A11:D11')->getFont()->setBold(true);

        foreach (range('A', 'E') as $col) {
            $summarySheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Sheet 2: Detail Transaksi
        $txSheet = $spreadsheet->createSheet();
        $txSheet->setTitle('Detail Transaksi');
        $txHeader = [
            'Kode Order',
            'Tanggal',
            'Pelanggan',
            'Sumber',
            'Metode Terima',
            'Jam Ambil/Antar',
            'Metode Bayar',
            'Status Pembayaran',
            'Status Pesanan',
            'Item',
            'Total (Rp)',
        ];
        $txRows = [$txHeader];

        foreach ($reportData['orders'] as $order) {
            $txRows[] = [
                $order['order_code'],
                \Carbon\Carbon::parse($order['created_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                $order['customer_name'],
                $order['source'] === 'store' ? 'Kasir Toko' : 'Online',
                $order['receive_method'] === 'delivery' ? 'Antar Kurir' : 'Ambil di Toko',
                $order['time_slot'] ?? '-',
                $order['payment_method'],
                strtoupper($order['payment_status']),
                strtoupper($order['status']),
                $order['items_summary'],
                $order['total'],
            ];
        }

        $txSheet->fromArray($txRows, null, 'A1');
        $txSheet->getStyle('A1:K1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1D2A1F'],
            ],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);

        foreach (range('A', 'K') as $col) {
            $txSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $filenameBase = 'laporan-outlet-bakery-' . now()->format('Ymd-His');

        if ($format === 'csv') {
            return new StreamedResponse(function () use ($spreadsheet) {
                $spreadsheet->setActiveSheetIndex(1);
                $writer = new Csv($spreadsheet);
                $writer->setUseBOM(true);
                $writer->setDelimiter(',');
                $writer->save('php://output');
            }, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filenameBase . '.csv"',
                'Cache-Control' => 'max-age=0',
            ]);
        }

        return new StreamedResponse(function () use ($spreadsheet) {
            $spreadsheet->setActiveSheetIndex(0);
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $filenameBase . '.xlsx"',
            'Cache-Control' => 'max-age=0',
        ]);
    }
}
