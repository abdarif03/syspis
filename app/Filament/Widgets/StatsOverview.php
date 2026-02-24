<?php

namespace App\Filament\Widgets;

use App\Models\Product;
use App\Models\Sale;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $totalSales = Sale::where('status', 'completed')->sum('grand_total');
        $totalProfit = Sale::where('status', 'completed')->with('saleItems.product')->get()->sum(fn ($s) => $s->profit);
        $lowStockCount = Product::whereRaw('stock_quantity <= min_stock')->count();

        return [
            Stat::make('Total Penjualan', 'Rp ' . number_format($totalSales, 0, ',', '.'))
                ->description('Total penjualan selesai')
                ->icon('heroicon-o-currency-dollar')
                ->color('success'),
            Stat::make('Total Laba', 'Rp ' . number_format($totalProfit, 0, ',', '.'))
                ->description('Laba kotor dari penjualan')
                ->icon('heroicon-o-chart-bar')
                ->color('info'),
            Stat::make('Stok Rendah', (string) $lowStockCount)
                ->description('Produk perlu restock')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($lowStockCount > 0 ? 'danger' : 'gray'),
        ];
    }
}
