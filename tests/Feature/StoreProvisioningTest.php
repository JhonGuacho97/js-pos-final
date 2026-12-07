<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\CatalogSetting;
use App\Models\Customer;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Una tienda nueva nace con su bodega, su «Consumidor final», su caja y
 * sus ajustes: nunca usa la bodega ni el cliente de otra tienda.
 */
class StoreProvisioningTest extends TestCase
{
    use DatabaseTransactions;

    public function test_la_tienda_nueva_nace_con_bodega_cliente_caja_y_ajustes_propios(): void
    {
        [$parent, $parentWarehouse, $user] = $this->context();
        Setting::create(['store_id' => $parent->id, 'key' => 'date_format', 'value' => 'd/m/Y']);
        Setting::create(['store_id' => $parent->id, 'key' => 'sale_code', 'value' => 'VE']);

        $id = $this->withHeaders(['X-Store-Id' => (string) $parent->id])
            ->postJson('/api/stores', ['name' => 'JD Store '.Str::random(5)])
            ->assertCreated()
            ->json('data.id');
        $store = Store::findOrFail($id);

        $warehouse = Warehouse::where('store_id', $store->id)->sole();
        $customer = Customer::where('store_id', $store->id)->sole();
        $this->assertSame('Bodega principal', $warehouse->name);
        $this->assertTrue((bool) $customer->es_consumidor_final);
        $this->assertTrue(CashRegister::where('store_id', $store->id)->where('warehouse_id', $warehouse->id)->exists());
        $this->assertFalse((bool) CatalogSetting::where('store_id', $store->id)->sole()->is_enabled);

        $settings = Setting::where('store_id', $store->id)->pluck('value', 'key');
        $this->assertSame((string) $warehouse->id, $settings['default_warehouse']);
        $this->assertSame((string) $customer->id, $settings['default_customer']);
        $this->assertSame($store->name, $settings['company_name']);
        $this->assertSame('d/m/Y', $settings['date_format']);
        $this->assertSame('VE', $settings['sale_code']);
        $this->assertNotEquals($parentWarehouse->id, (int) $settings['default_warehouse']);

        // Quien la creó ya puede entrar y el POS abre con la bodega nueva.
        $this->assertTrue($user->stores()->whereKey($store->id)->exists());
        $this->withHeaders(['X-Store-Id' => (string) $store->id])->getJson('/api/config')
            ->assertOk()
            ->assertJsonPath('data.default_warehouse_id', $warehouse->id);
    }

    public function test_si_la_bodega_por_defecto_es_de_otra_tienda_se_usa_la_propia(): void
    {
        [$parent, $parentWarehouse] = $this->context();
        [$store, $ownWarehouse] = $this->secondStore();
        Setting::create(['store_id' => $store->id, 'key' => 'default_warehouse', 'value' => (string) $parentWarehouse->id]);

        $headers = ['X-Store-Id' => (string) $store->id];
        $this->withHeaders($headers)->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('data.attributes.default_warehouse', $ownWarehouse->id);
        $this->withHeaders($headers)->getJson('/api/config')
            ->assertOk()
            ->assertJsonPath('data.default_warehouse_id', $ownWarehouse->id);
    }

    public function test_ajustes_no_acepta_bodega_ni_cliente_de_otra_tienda(): void
    {
        [$parent, $parentWarehouse] = $this->context();
        [$store, $ownWarehouse] = $this->secondStore();
        $foreignCustomer = $this->customer($parent);
        $headers = ['X-Store-Id' => (string) $store->id];

        $this->withHeaders($headers)->postJson('/api/settings', ['company_name' => 'JD STORE', 'default_warehouse' => $parentWarehouse->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La bodega por defecto debe ser una bodega activa de esta tienda.');
        $this->withHeaders($headers)->postJson('/api/settings', ['company_name' => 'JD STORE', 'default_customer' => $foreignCustomer->id])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El cliente por defecto debe ser un cliente de esta tienda.');

        $this->withHeaders($headers)->postJson('/api/settings', ['company_name' => 'JD STORE', 'default_warehouse' => $ownWarehouse->id])
            ->assertOk();
        $this->assertSame((string) $ownWarehouse->id, Setting::where('store_id', $store->id)->where('key', 'default_warehouse')->value('value'));
    }

    private function context(): array
    {
        $suffix = Str::lower(Str::random(10));
        $store = Store::create(['name' => "Padre {$suffix}", 'slug' => "padre-{$suffix}", 'is_active' => true]);
        $warehouse = $this->warehouse($store, 'Jhon Sport');
        $user = User::create([
            'first_name' => 'Jhon',
            'last_name' => 'Prueba',
            'email' => "tiendas-{$suffix}@example.test",
            'phone' => '0988888888',
            'password' => bcrypt('secret123'),
            'status' => true,
        ]);
        $user->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        $role = Role::create(['name' => "admin-{$suffix}", 'display_name' => 'Administrador', 'guard_name' => 'web']);
        $role->syncPermissions(collect(['manage_stores', 'manage_setting'])
            ->map(fn ($name) => Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'])));
        $user->assignRole($role);
        Sanctum::actingAs($user, ['*']);
        $this->user = $user;

        return [$store, $warehouse, $user];
    }

    private User $user;

    /** Segunda tienda del mismo usuario, con su propia bodega. */
    private function secondStore(): array
    {
        $suffix = Str::lower(Str::random(10));
        $store = Store::create(['name' => "Hija {$suffix}", 'slug' => "hija-{$suffix}", 'is_active' => true]);
        $warehouse = $this->warehouse($store, 'Bodega Secundaria');
        $this->user->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        $role = Role::create(['name' => "admin-{$suffix}", 'display_name' => 'Administrador', 'guard_name' => 'web']);
        $role->syncPermissions([Permission::firstOrCreate(['name' => 'manage_setting', 'guard_name' => 'web'])]);
        $this->user->assignRole($role);

        return [$store, $warehouse];
    }

    private function warehouse(Store $store, string $name): Warehouse
    {
        return Warehouse::create([
            'store_id' => $store->id,
            'name' => $name.' '.Str::random(4),
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Jama',
            'email' => Str::uuid().'@example.test',
        ]);
    }

    private function customer(Store $store): Customer
    {
        return Customer::create([
            'store_id' => $store->id,
            'name' => 'Cliente padre',
            'email' => Str::uuid().'@example.test',
            'phone' => '0999999999',
            'country' => 'Ecuador',
            'city' => 'Jama',
            'address' => 'Test',
        ]);
    }
}
