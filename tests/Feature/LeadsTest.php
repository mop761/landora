<?php

namespace Tests\Feature;

use App\Models\Landing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de integración de la captura de leads: se envía el formulario de una landing
 * publicada, como lo haría un visitante, y se comprueba qué se guarda en la base de datos.
 */
class LeadsTest extends TestCase
{
    use RefreshDatabase;

    /** Landing con un formulario de nombre, email y casilla de consentimiento. */
    private function landingConFormulario(string $estado = 'published'): Landing
    {
        $formulario = [
            'type' => 'form',
            'fields' => [
                ['label' => 'Nombre', 'name' => 'nombre', 'type' => 'text', 'required' => true],
                ['label' => 'Email', 'name' => 'email', 'type' => 'email', 'required' => true],
                ['label' => 'Acepto la privacidad', 'name' => 'acepto', 'type' => 'checkbox', 'required' => true],
            ],
        ];

        return Landing::create([
            'user_id' => User::factory()->create()->id,
            'name' => 'Curso de diseño',
            'slug' => 'curso-de-diseno',
            'status' => $estado,
            'layout' => ['sections' => [['cols' => 1, 'elements' => [$formulario]]]],
        ]);
    }

    public function test_se_guarda_un_lead_valido_con_su_campana(): void
    {
        $landing = $this->landingConFormulario();

        $this->post('/' . $landing->slug, [
            'nombre' => 'Lucía Pérez',
            'email' => 'lucia@ejemplo.com',
            'acepto' => 'on',
            '_utm_source' => 'google',
            'campo_inventado' => 'esto no debe guardarse',
        ])->assertRedirect(route('landings.show', ['landing' => $landing->slug, 'ok' => 1]));

        $lead = $landing->leads()->first();
        $this->assertNotNull($lead);
        $this->assertSame('google', $lead->utm_source);
        // Solo se guardan los campos del formulario: el campo inventado se ignora.
        $this->assertSame(['nombre' => 'Lucía Pérez', 'email' => 'lucia@ejemplo.com', 'acepto' => 'on'], $lead->data);
    }

    public function test_un_lead_no_valido_no_se_guarda(): void
    {
        $landing = $this->landingConFormulario();

        $this->post('/' . $landing->slug, [
            'nombre' => 'Lucía Pérez',
            'email' => 'esto-no-es-un-email',
            // Sin marcar la casilla de consentimiento.
        ])->assertSessionHasErrors(['email', 'acepto']);

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_el_campo_trampa_descarta_el_envio(): void
    {
        $landing = $this->landingConFormulario();

        // Un robot rellena también el campo invisible "_web".
        $this->post('/' . $landing->slug, [
            'nombre' => 'Robot',
            'email' => 'robot@spam.com',
            'acepto' => 'on',
            '_web' => 'https://spam.example',
        ])->assertRedirect(route('landings.show', ['landing' => $landing->slug, 'ok' => 1]));

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_una_landing_en_borrador_no_acepta_leads(): void
    {
        $landing = $this->landingConFormulario('draft');

        $this->post('/' . $landing->slug, [
            'nombre' => 'Lucía Pérez',
            'email' => 'lucia@ejemplo.com',
            'acepto' => 'on',
        ])->assertNotFound();

        $this->assertDatabaseCount('leads', 0);
    }
}
