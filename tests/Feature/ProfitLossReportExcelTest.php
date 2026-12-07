<?php

namespace Tests\Feature;

use App\Exports\ProfitLossReportExport;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Excel de Pérdidas y ganancias: mismas cifras que la pantalla, en hojas
 * con el estilo de los demás informes.
 */
class ProfitLossReportExcelTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_resumen_es_un_estado_de_resultados_con_comparacion(): void
    {
        $book = $this->excel()->build();
        $this->assertSame(['Resumen', 'Productos', 'Categorías', 'Gastos', 'Evolución', 'Sucursales'], $book->getSheetNames());

        $sheet = $book->getSheetByName('Resumen');
        $this->assertSame('Tienda Excel · Pérdidas y ganancias', $sheet->getCell('A1')->getValue());
        $this->assertStringContainsString('Período: 01/12/2026 – 06/12/2026', $sheet->getCell('A2')->getValue());
        $this->assertStringContainsString('Comparado con: 25/11/2026 – 30/11/2026', $sheet->getCell('A2')->getValue());
        $this->assertSame('Ventas brutas', $sheet->getCell('A6')->getValue());
        $this->assertSame('Ventas netas', $sheet->getCell('A9')->getValue());
        $this->assertSame(2330.0, (float) $sheet->getCell('B9')->getValue());
        $this->assertEqualsWithDelta(0.1095, $sheet->getCell('D9')->getCalculatedValue(), 0.0001);
        $this->assertSame('Utilidad neta · margen 30,9 %', $sheet->getCell('A13')->getValue());
        $this->assertSame(720.0, (float) $sheet->getCell('B13')->getValue());
        $this->assertSame('Ventas realizadas', $sheet->getCell('A15')->getValue());
        $this->assertSame(96.0, (float) $sheet->getCell('A16')->getValue());
        $this->assertStringContainsString('3 de 120 líneas', $sheet->getCell('A18')->getValue());
    }

    public function test_si_el_periodo_anterior_no_tuvo_ventas_la_variacion_queda_en_blanco(): void
    {
        $report = $this->report();
        $report['comparison']['net_sales']['previous'] = 0;

        $sheet = $this->excel($report)->build()->getSheetByName('Resumen');
        $this->assertSame('—', $sheet->getCell('D9')->getCalculatedValue());
    }

    public function test_productos_y_categorias_con_total_y_margen(): void
    {
        $book = $this->excel()->build();

        $products = $book->getSheetByName('Productos');
        $this->assertSame(['Producto', 'Categoría', 'Cantidad', 'Ventas netas', 'Costo', 'Utilidad', 'Margen'], $products->rangeToArray('A5:G5')[0]);
        $this->assertSame('Cola 1 L', $products->getCell('A6')->getValue());
        $this->assertEqualsWithDelta(0.4, $products->getCell('G6')->getValue(), 0.0001);
        $this->assertSame('=SUM(F6:F7)', $products->getCell('F8')->getValue());
        $this->assertEqualsWithDelta(930.0, $products->getCell('F8')->getCalculatedValue(), 0.001);
        $this->assertEqualsWithDelta(930 / 2330, $products->getCell('G8')->getCalculatedValue(), 0.0001);
        $this->assertStringContainsString('[Red]', $products->getStyle('F6')->getNumberFormat()->getFormatCode());

        $expenses = $book->getSheetByName('Gastos');
        $this->assertEqualsWithDelta(150 / 210, $expenses->getCell('C6')->getCalculatedValue(), 0.0001);
        $this->assertEqualsWithDelta(210.0, $expenses->getCell('B8')->getCalculatedValue(), 0.001);
    }

    public function test_la_evolucion_mensual_usa_fechas_reales(): void
    {
        $report = $this->report();
        $report['trend'] = ['granularity' => 'monthly', 'labels' => ['2026-10', '2026-11'], 'net_sales' => [100, 200], 'gross_profit' => [40, 80], 'net_profit' => [-10, 30]];

        $sheet = $this->excel($report)->build()->getSheetByName('Evolución');
        $this->assertSame('Mes', $sheet->getCell('A5')->getValue());
        $this->assertSame('mmmm yyyy', $sheet->getStyle('A6')->getNumberFormat()->getFormatCode());
        $this->assertEqualsWithDelta(20.0, $sheet->getCell('D8')->getCalculatedValue(), 0.001);
    }

    public function test_sin_movimientos_muestra_avisos_y_sin_hoja_de_sucursales(): void
    {
        $report = $this->report();
        $report['product_profitability'] = $report['category_profitability'] = $report['expense_breakdown'] = [];
        $report['warehouse_profitability'] = [];
        $report['trend'] = ['granularity' => 'daily', 'labels' => []];

        $book = $this->excel($report)->build();
        $this->assertNotContains('Sucursales', $book->getSheetNames());
        $this->assertSame('No hay productos con movimiento en este período.', $book->getSheetByName('Productos')->getCell('A6')->getValue());
        $this->assertSame('No hay gastos registrados en este período.', $book->getSheetByName('Gastos')->getCell('A6')->getValue());
    }

    public function test_un_nombre_con_igual_no_se_vuelve_formula(): void
    {
        $report = $this->report();
        $report['product_profitability'][0]['name'] = '=HYPERLINK("http://x")';

        $cell = $this->excel($report)->build()->getSheetByName('Productos')->getCell('A6');
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
    }

    public function test_el_excel_llega_directo_sin_quedar_guardado(): void
    {
        $suffix = Str::lower(Str::random(10));
        $store = Store::create(['name' => "PyG {$suffix}", 'slug' => "pyg-{$suffix}", 'is_active' => true]);
        Warehouse::create([
            'store_id' => $store->id,
            'name' => "Bodega {$suffix}",
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Manta',
            'email' => "pyg-{$suffix}@example.test",
        ]);
        $user = User::create([
            'first_name' => 'Jhon',
            'last_name' => 'Prueba',
            'email' => Str::uuid().'@example.test',
            'phone' => '0999999990',
            'password' => bcrypt('secret123'),
            'status' => true,
        ]);
        $user->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_reports', 'guard_name' => 'web']));
        Sanctum::actingAs($user, ['*']);

        $before = Storage::allFiles('excel');
        $response = $this->withHeader('X-Store-Id', $store->id)
            ->getJson('/api/profit-loss-report-excel?start_date=2026-12-01&end_date=2026-12-06')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        // Llega el Excel en la respuesta, con su nombre, y no queda guardado en el servidor.
        $this->assertStringContainsString('attachment; filename=perdidas-ganancias-', $response->headers->get('Content-Disposition'));
        $file = $response->baseResponse->getFile()->getPathname();
        $this->assertStringStartsWith('PK', file_get_contents($file));
        @unlink($file);
        $this->assertSame($before, Storage::allFiles('excel'));
    }

    private function excel(?array $report = null): ProfitLossReportExport
    {
        return new ProfitLossReportExport($report ?? $this->report(), 'Tienda Excel', 'Jhon Prueba');
    }

    private function report(): array
    {
        return [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-06',
            'gross_sales' => 2480,
            'sales_returns' => 30,
            'taxes' => 120,
            'net_sales' => 2330,
            'cost_of_goods_sold' => 1400,
            'gross_profit' => 930,
            'gross_margin_percent' => 39.9,
            'expenses' => 210,
            'net_profit' => 720,
            'net_margin_percent' => 30.9,
            'transactions' => 96,
            'average_ticket' => 25.83,
            'outstanding_receivables' => 45,
            'purchases' => 900,
            'cost_quality' => ['estimated_lines' => 3, 'total_lines' => 120, 'status' => 'mixed'],
            'comparison' => [
                'start_date' => '2026-11-25',
                'end_date' => '2026-11-30',
                'net_sales' => ['current' => 2330, 'previous' => 2100, 'change' => 230, 'percent' => 11.0],
                'gross_profit' => ['current' => 930, 'previous' => 860, 'change' => 70, 'percent' => 8.1],
                'expenses' => ['current' => 210, 'previous' => 250, 'change' => -40, 'percent' => -16.0],
                'net_profit' => ['current' => 720, 'previous' => 610, 'change' => 110, 'percent' => 18.0],
            ],
            'trend' => ['granularity' => 'daily', 'labels' => ['2026-12-01', '2026-12-02'], 'net_sales' => [1000, 1330], 'gross_profit' => [400, 530], 'net_profit' => [350, 370]],
            'expense_breakdown' => [['name' => 'Arriendo', 'amount' => 150, 'percent' => 71.4], ['name' => 'Luz', 'amount' => 60, 'percent' => 28.6]],
            'product_profitability' => [
                ['product_id' => 1, 'name' => 'Cola 1 L', 'category' => 'Bebidas', 'quantity' => 100, 'revenue' => 1500, 'cost' => 900, 'profit' => 600, 'margin_percent' => 40.0],
                ['product_id' => 2, 'name' => 'Agua 500 ml', 'category' => 'Bebidas', 'quantity' => 200, 'revenue' => 830, 'cost' => 500, 'profit' => 330, 'margin_percent' => 39.8],
            ],
            'category_profitability' => [['name' => 'Bebidas', 'revenue' => 2330, 'cost' => 1400, 'profit' => 930, 'margin_percent' => 39.9]],
            'warehouse_profitability' => [
                ['warehouse_id' => 1, 'name' => 'Matriz', 'net_sales' => 1800, 'expenses' => 150, 'net_profit' => 600, 'margin_percent' => 33.3],
                ['warehouse_id' => 2, 'name' => 'Sucursal 2', 'net_sales' => 530, 'expenses' => 60, 'net_profit' => 120, 'margin_percent' => 22.6],
            ],
        ];
    }
}
