<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Bases importadas guardaban Árabe como idioma predeterminado y los
 * usuarios nuevos entraban en árabe. La migración lo pasa a Español.
 */
class DefaultLanguageSpanishTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_idioma_heredado_en_arabe_pasa_a_espanol_y_el_usuario_nuevo_entra_en_espanol(): void
    {
        $arabic = Language::firstOrCreate(['iso_code' => 'ar'], ['name' => 'Arabic']);
        $spanish = Language::firstOrCreate(['iso_code' => 'sp'], ['name' => 'Spanish']);
        $english = Language::firstOrCreate(['iso_code' => 'en'], ['name' => 'English']);

        $suffix = Str::lower(Str::random(8));
        $store = Store::create(['name' => "Idioma {$suffix}", 'slug' => "idioma-{$suffix}", 'is_active' => true]);
        $other = Store::create(['name' => "Ingles {$suffix}", 'slug' => "ingles-{$suffix}", 'is_active' => true]);
        Setting::updateOrCreate(['store_id' => $store->id, 'key' => 'default_language'], ['value' => (string) $arabic->id]);
        Setting::updateOrCreate(['store_id' => $other->id, 'key' => 'default_language'], ['value' => (string) $english->id]);

        $migration = require database_path('migrations/2026_12_07_130000_default_language_arabic_to_spanish.php');
        $migration->up();

        $this->assertSame((string) $spanish->id, Setting::where('store_id', $store->id)->where('key', 'default_language')->value('value'));
        // Un idioma elegido que no es el árabe heredado no se toca.
        $this->assertSame((string) $english->id, Setting::where('store_id', $other->id)->where('key', 'default_language')->value('value'));

        $admin = User::create([
            'first_name' => 'Jhon', 'last_name' => 'Prueba', 'email' => "idioma-{$suffix}@example.test",
            'phone' => '0988888888', 'password' => bcrypt('secret123'), 'status' => true,
        ]);
        $admin->stores()->attach($store->id);
        setPermissionsTeamId($store->id);
        Permission::firstOrCreate(['name' => 'manage_users', 'guard_name' => 'web']);
        $role = Role::create(['name' => "admin-{$suffix}", 'display_name' => 'Administrador', 'guard_name' => 'web']);
        $role->syncPermissions(Permission::all());
        $admin->assignRole($role);
        Sanctum::actingAs($admin, ['*']);

        $id = $this->withHeaders(['X-Store-Id' => (string) $store->id])->postJson('/api/users', [
            'first_name' => 'Ana', 'last_name' => 'Vendedora', 'email' => "ana-{$suffix}@example.test",
            'phone' => '0999999999', 'password' => 'secret123', 'confirm_password' => 'secret123',
            'role_id' => $role->id, 'store_ids' => [$store->id],
        ])->assertCreated()->json('data.id');

        $this->assertSame('sp', User::findOrFail($id)->language);
    }
}
