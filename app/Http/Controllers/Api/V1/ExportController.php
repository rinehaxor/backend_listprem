<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Income;
use App\Models\Expense;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Rap2hpoutre\FastExcel\FastExcel;

class ExportController extends Controller
{
    /**
     * GET /api/v1/incomes/export?bulan=4&tahun=2026
     * Export pemasukan ke Excel
     */
    public function incomes(Request $request)
    {
        $bulan = $request->get('bulan', Carbon::now()->month);
        $tahun = $request->get('tahun', Carbon::now()->year);

        $query = Income::query()
            ->whereMonth('tanggal', $bulan)
            ->whereYear('tanggal', $tahun)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc');

        $incomes = $query->get()->map(function ($item, $index) {
            return [
                'No'          => $index + 1,
                'Tanggal'     => $item->tanggal ? Carbon::parse($item->tanggal)->format('d/m/Y') : '-',
                'Aplikasi'    => $item->aplikasi,
                'Jenis'       => $item->jenis,
                'Laba (Rp)'   => $item->laba,
                'Source'      => $item->source,
                'Diinput Oleh'=> $item->source_user ?? '-',
                'Dibuat'      => $item->created_at ? $item->created_at->format('d/m/Y H:i') : '-',
            ];
        });

        $bulanNames = [
            1=>'Januari', 2=>'Februari', 3=>'Maret', 4=>'April',
            5=>'Mei', 6=>'Juni', 7=>'Juli', 8=>'Agustus',
            9=>'September', 10=>'Oktober', 11=>'November', 12=>'Desember',
        ];

        $filename = 'Pemasukan_' . ($bulanNames[(int)$bulan] ?? $bulan) . '_' . $tahun . '.xlsx';

        return (new FastExcel($incomes))->download($filename);
    }

    /**
     * GET /api/v1/expenses/export?bulan=4&tahun=2026
     * Export pengeluaran ke Excel
     */
    public function expenses(Request $request)
    {
        $bulan = $request->get('bulan', Carbon::now()->month);
        $tahun = $request->get('tahun', Carbon::now()->year);

        $query = Expense::query()
            ->whereMonth('tanggal', $bulan)
            ->whereYear('tanggal', $tahun)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc');

        $expenses = $query->get()->map(function ($item, $index) {
            return [
                'No'           => $index + 1,
                'Tanggal'      => $item->tanggal ? Carbon::parse($item->tanggal)->format('d/m/Y') : '-',
                'Kategori'     => $item->kategori,
                'Keterangan'   => $item->keterangan,
                'Nominal (Rp)' => $item->nominal,
                'Source'       => $item->source,
                'Diinput Oleh' => $item->source_user ?? '-',
                'Dibuat'       => $item->created_at ? $item->created_at->format('d/m/Y H:i') : '-',
            ];
        });

        $bulanNames = [
            1=>'Januari', 2=>'Februari', 3=>'Maret', 4=>'April',
            5=>'Mei', 6=>'Juni', 7=>'Juli', 8=>'Agustus',
            9=>'September', 10=>'Oktober', 11=>'November', 12=>'Desember',
        ];

        $filename = 'Pengeluaran_' . ($bulanNames[(int)$bulan] ?? $bulan) . '_' . $tahun . '.xlsx';

        return (new FastExcel($expenses))->download($filename);
    }
}
