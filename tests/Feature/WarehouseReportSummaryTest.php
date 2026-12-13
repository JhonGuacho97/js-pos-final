<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Tarjetas del Informe de almacén: cantidad y monto de cada movimiento,
 * con el rango de fechas del encabezado y solo de la tienda activa.
 */
class WarehouseReportSummaryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_resumen_trae_montos_respeta_fechas_y_tienda(): void
    {
        [$store, $warehouse, $customer] = $this->tienda();
        $this->venta($warehouse, $customer, 30, now()->toDateString());
        $this->venta($warehouse, $customer, 20, now()->subDays(40)->toDateString());
        $category = ExpenseCategory::create(['store_id' => $store->id, 'name' => 'Luz '.Str::random(5)]);
        Expense::create([
            'date' => now()->toDateString(),
            'warehouse_id' => $warehouse->id,
            'expense_category_id' => $category->id,
            'amount' => 5.5,
            'reference_code' => 'EX_'.Str::upper(Str::random(8)),
            'title' => 'Luz',
        ]);

        // Otra tienda: no debe sumar.
        [, $otraBodega, $otroCliente] = $this->tienda();
        $this->venta($otraBodega, $otroCliente, 100, now()->toDateString());

        Sanctum::actingAs($this->usuario($store), ['*']);
        $headers = ['X-Store-Id' => (string) $store->id];

        $this->withHeaders($headers)->getJson('/api/warehouse-report')
            ->assertOk()
            ->assertJsonPath('data.sale_count', 2)
            ->assertJsonPath('data.sale_total', 50)
            ->assertJsonPath('data.expense_count', 1)
            ->assertJsonPath('data.expense_total', 5.5)
            ->assertJsonPath('data.purchase_count', 0);

        $hoy = now()->toDateString();
        $this->withHeaders($headers)
            ->getJson("/api/warehouse-report?warehouse_id={$warehouse->id}&start_date={$hoy}&end_date={$hoy}")
            ->assertOk()
            ->assertJsonPath('data.sale_count', 1)
            ->assertJsonPath('data.sale_total', 30);

        $this->withHeaders($headers)
            ->getJson('/api/warehouse-report?start_date=ayer&end_date=hoy')
            ->assertStatus(422);
    }

    private function tienda(): array
    {
        $suffix = Str::upper(Str::random(8));
        $store = Store::create(['name' => "Informe {$suffix}", 'slug' => 'informe-'.Str::lower($suffix), 'is_active' => true]);
        $warehouse = Warehouse::create([
            'store_id' => $store->id,
            'name' => "Bodega {$suffix}",
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Manta',
            'email' => 'bodega-'.Str::lower($suffix).'@example.test',
        ]);
        $customer = Customer::create([
            'store_id' => $store->id,
            'name' => "Cliente {$suffix}",
            'email' => 'cliente-'.Str::lower($suffix).'@example.test',
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Manta',
            'address' => 'Centro',
        ]);

        return [$store, $warehouse, $customer];
    }

    private function venta(Warehouse $warehouse, Customer $customer, float $total, string $date): Sale
    {
        return Sale::create([
            'date' => $date,
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => $total,
            'paid_amount' => $total,
            'received_amount' => $total,
            'payment_type' => Sale::CASH,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'reference_code' => 'SA_'.Str::upper(Str::random(8)),
        ]);
    }

    private function usuario(Store $store): User
    {
        $suffix = Str::lower(Str::random(8));
        $user = User::create([
            'first_name' => 'Admin',
            'last_name' => $suffix,
            'email' => "informe-{$suffix}@example.test",
            'phone' => '0988888888',
            'password' => bcrypt('secret123'),
            'status' => true,
        ]);
        $user->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        $role = Role::create(['store_id' => $store->id, 'name' => "rol-{$suffix}", 'display_name' => 'Rol', 'guard_name' => 'web']);
        $role->syncPermissions([Permission::firstOrCreate(['name' => 'manage_reports', 'guard_name' => 'web'])]);
        $user->assignRole($role);

        return $user;
    }
}
