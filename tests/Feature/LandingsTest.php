<?php

namespace Tests\Feature;

use App\Models\Landing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de integración de las landings: hacen peticiones reales a la aplicación
 * (rutas, middleware, controladores) contra una base de datos de pruebas.
 *
 * RefreshDatabase crea las tablas antes de cada prueba y las vacía al terminar.
 * Se usa SQLite en memoria (configurado en phpunit.xml), así que no se toca la base de datos real.
 */
class LandingsTest extends TestCase
{
    use RefreshDatabase;

    /** Crea una landing de un usuario con los datos indicados. */
    private function landingDe(User $user, array $datos = []): Landing
    {
        return Landing::create(array_merge([
            'user_id' => $user->id,
            'name' => 'Máster en Moda',
            'slug' => 'master-en-moda',
            'status' => 'draft',
        ], $datos));
    }

    public function test_un_usuario_crea_una_landing_en_borrador(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('landings.store'), ['name' => 'Máster en Moda'])
            ->assertRedirect(route('landings.index'));

        $this->assertDatabaseHas('landings', [
            'user_id' => $user->id,
            'slug' => 'master-en-moda',
            'status' => 'draft',
        ]);
    }

    public function test_dos_landings_con_el_mismo_nombre_tienen_slugs_distintos(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('landings.store'), ['name' => 'Máster en Moda']);
        $this->actingAs($user)->post(route('landings.store'), ['name' => 'Máster en Moda']);

        $this->assertDatabaseHas('landings', ['slug' => 'master-en-moda']);
        $this->assertDatabaseHas('landings', ['slug' => 'master-en-moda-2']);
    }

    public function test_una_landing_en_borrador_no_es_publica(): void
    {
        $landing = $this->landingDe(User::factory()->create());

        $this->get('/' . $landing->slug)->assertNotFound();
    }

    public function test_el_propietario_publica_su_landing_y_se_puede_visitar(): void
    {
        $user = User::factory()->create();
        $landing = $this->landingDe($user);

        $this->actingAs($user)
            ->post(route('landings.publish', $landing))
            ->assertRedirect(route('landings.index'));

        $this->assertSame('published', $landing->fresh()->status);

        // Una landing publicada se ve en su dirección pública.
        $publicada = $this->landingDe($user, ['slug' => 'otra-landing', 'status' => 'published']);
        $this->get('/' . $publicada->slug)->assertOk();
    }

    public function test_un_editor_no_puede_tocar_las_landings_de_otro(): void
    {
        $propietario = User::factory()->create();
        $otro = User::factory()->create();
        $landing = $this->landingDe($propietario);

        $this->actingAs($otro);
        $this->get(route('landings.editor', $landing))->assertForbidden();
        $this->get(route('landings.settings', $landing))->assertForbidden();
        $this->get(route('landings.leads', $landing))->assertForbidden();
        $this->putJson(route('landings.layout', $landing), ['layout' => ['sections' => []]])->assertForbidden();
        $this->post(route('landings.publish', $landing))->assertForbidden();
        $this->delete(route('landings.destroy', $landing))->assertForbidden();

        // La landing sigue igual: ni se ha publicado, ni se ha cambiado su diseño, ni se ha borrado.
        $landing->refresh();
        $this->assertSame('draft', $landing->status);
        $this->assertNull($landing->layout);
    }

    public function test_no_se_puede_usar_un_slug_reservado(): void
    {
        $user = User::factory()->create();
        $landing = $this->landingDe($user);

        $this->actingAs($user)
            ->put(route('landings.settings.update', $landing), ['name' => 'Login', 'slug' => 'login'])
            ->assertSessionHasErrors('slug');

        $this->assertSame('master-en-moda', $landing->fresh()->slug);
    }
}
