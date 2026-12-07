<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Los PDF y Excel se entregan en la misma respuesta: no queda ningún archivo
 * en una carpeta pública que alguien pueda abrir adivinando la dirección.
 */
class DirectDownloadTest extends TestCase
{
    use DatabaseTransactions;

    public function test_los_pdf_de_clientes_llegan_directo_con_su_nombre(): void
    {
        [$store, , $headers] = $this->context();
        $customer = $this->customer($store, 'María Pérez');
        $before = $this->savedFiles();

        $expected = [
            "customer-pdf-download/{$customer->id}" => 'Cliente-María Pérez.pdf',
            "customer-sales-pdf-download/{$customer->id}" => 'Ventas-María Pérez.pdf',
            "customer-quotations-pdf-download/{$customer->id}" => 'Cotizaciones-María Pérez.pdf',
            "customer-returns-pdf-download/{$customer->id}" => 'Devoluciones-María Pérez.pdf',
            "customer-payments-pdf-download/{$customer->id}" => 'Pagos-María Pérez.pdf',
            'best-customers-pdf-download' => 'Mejores-clientes.pdf',
            'sales-report-pdf' => 'Reporte-de-ventas.pdf',
        ];
        foreach ($expected as $endpoint => $filename) {
            $response = $this->withHeaders($headers)->get('/api/'.$endpoint)
                ->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Cache-Control', 'no-store, private');

            $disposition = $response->headers->get('Content-Disposition');
            $this->assertStringStartsWith('inline; filename=', $disposition, $endpoint);
            // Con tildes va también la versión UTF-8 para que el navegador las respete.
            $this->assertTrue(
                str_contains($disposition, "filename*=utf-8''".rawurlencode($filename)) || $disposition === 'inline; filename='.$filename,
                "{$endpoint}: {$disposition}"
            );
            $this->assertStringStartsWith('%PDF', $response->getContent(), $endpoint);
        }

        $this->assertSame($before, $this->savedFiles());
    }

    public function test_no_se_puede_pedir_el_pdf_de_un_cliente_de_otra_tienda(): void
    {
        [$otherStore] = $this->context();
        [, , $headers] = $this->context(); // El usuario que pide es el de esta tienda.
        $stranger = $this->customer($otherStore, 'Cliente ajeno');

        foreach (['customer-pdf-download', 'customer-sales-pdf-download', 'customer-payments-pdf-download'] as $endpoint) {
            $this->withHeaders($headers)->get("/api/{$endpoint}/{$stranger->id}")->assertForbidden();
        }
    }

    public function test_los_excel_llegan_directo_sin_quedar_guardados(): void
    {
        [, $warehouse, $headers] = $this->context();
        $before = $this->savedFiles();

        $expected = [
            'products-export-excel' => 'Productos.xlsx',
            "stock-report-excel?warehouse_id={$warehouse->id}" => 'Existencias.xlsx',
            "sales-report-excel?warehouse_id={$warehouse->id}" => 'Reporte-de-ventas.xlsx',
            "expense-report-excel?warehouse_id={$warehouse->id}" => 'Gastos.xlsx',
        ];
        foreach ($expected as $endpoint => $filename) {
            $response = $this->withHeaders($headers)->get('/api/'.$endpoint)
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private');

            $this->assertSame('attachment; filename='.$filename, $response->headers->get('Content-Disposition'), $endpoint);
            $file = $response->baseResponse->getFile()->getPathname();
            $this->assertStringStartsWith('PK', file_get_contents($file), $endpoint);
            @unlink($file);
        }

        $this->assertSame($before, $this->savedFiles());
    }

    private function savedFiles(): array
    {
        return array_merge(Storage::allFiles('pdf'), Storage::allFiles('excel'));
    }

    private function context(): array
    {
        $suffix = Str::lower(Str::random(10));
        $store = Store::create(['name' => "Descargas {$suffix}", 'slug' => "descargas-{$suffix}", 'is_active' => true]);
        $warehouse = Warehouse::create([
            'store_id' => $store->id,
            'name' => "Bodega {$suffix}",
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Manta',
            'email' => "warehouse-{$suffix}@example.test",
        ]);
        $user = User::create([
            'first_name' => 'Jhon',
            'last_name' => 'Prueba',
            'email' => "descargas-{$suffix}@example.test",
            'phone' => '0988888888',
            'password' => bcrypt('secret123'),
            'status' => true,
        ]);
        $user->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        foreach (['manage_reports', 'manage_customers', 'manage_sale', 'manage_product'] as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }
        Sanctum::actingAs($user, ['*']);

        return [$store, $warehouse, ['X-Store-Id' => (string) $store->id]];
    }

    private function customer(Store $store, string $name): Customer
    {
        return Customer::create([
            'store_id' => $store->id,
            'name' => $name,
            'email' => Str::uuid().'@example.test',
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Manta',
            'address' => 'Test',
        ]);
    }
}
