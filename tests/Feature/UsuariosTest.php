<?php

namespace Tests\Feature;

use App\Models\Landing;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de integración de la gestión de usuarios: permisos de la zona de administración
 * y borrado en cascada (ON DELETE CASCADE) al eliminar un usuario.
 */
class UsuariosTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_editor_no_puede_entrar_en_la_administracion(): void
    {
        $editor = User::factory()->create(['role' => 'editor']);

        $this->actingAs($editor)->get(route('admin'))->assertForbidden();
    }

    public function test_al_borrar_un_usuario_se_borran_sus_landings_y_sus_leads(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $editor = User::factory()->create(['role' => 'editor']);

        $landing = Landing::create([
            'user_id' => $editor->id,
            'name' => 'Landing del editor',
            'slug' => 'landing-del-editor',
            'status' => 'published',
        ]);
        Lead::create(['landing_id' => $landing->id, 'data' => ['email' => 'a@ejemplo.com']]);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $editor))
            ->assertRedirect(route('admin'));

        // Las claves foráneas con ON DELETE CASCADE borran todo en cadena.
        $this->assertDatabaseMissing('users', ['id' => $editor->id]);
        $this->assertDatabaseCount('landings', 0);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_un_administrador_no_puede_borrarse_a_si_mismo(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->delete(route('admin.users.destroy', $admin))
            ->assertSessionHasErrors('general');

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }
}
