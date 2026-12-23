<?php

namespace Tests\Feature;

use App\Models\Landing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pruebas de la validación del diseño al guardarlo (LayoutRules): el servidor solo acepta
 * diseños con la estructura que espera la aplicación.
 */
class DisenoTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Landing $landing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->landing = Landing::create([
            'user_id' => $this->user->id,
            'name' => 'Landing de prueba',
            'slug' => 'landing-de-prueba',
            'status' => 'draft',
        ]);
    }

    /** Diseño correcto, como lo envía el editor: una sección con un titular y un formulario. */
    private function disenoValido(): array
    {
        return [
            'customCss' => '.titular { letter-spacing: 1px; }',
            'sections' => [[
                'id' => 'a1b2c3',
                'cols' => 2,
                'ratio' => '3-2',
                'elements' => [
                    ['id' => 'x1', 'col' => 0, 'type' => 'heading', 'tag' => 'h1', 'text' => 'Hola', 'size' => 38],
                    ['id' => 'x2', 'col' => 1, 'type' => 'form', 'submitLabel' => 'Enviar', 'fields' => [
                        ['label' => 'Email', 'name' => 'email', 'type' => 'email', 'required' => true],
                        ['label' => 'Nuevo campo', 'name' => 'campo_k3j9xz', 'type' => 'text', 'required' => false],
                    ]],
                ],
            ]],
        ];
    }

    /** Envía un diseño como lo haría el editor (PUT con JSON). */
    private function guardar(array $layout)
    {
        return $this->actingAs($this->user)
            ->putJson(route('landings.layout', $this->landing), ['layout' => $layout]);
    }

    public function test_un_diseno_valido_se_guarda_completo(): void
    {
        $this->guardar($this->disenoValido())->assertOk();

        // Se guarda entero, también los datos que no se validan uno a uno (textos, tamaños, ids…).
        $this->assertSame($this->disenoValido(), $this->landing->fresh()->layout);
    }

    public function test_un_diseno_vacio_se_puede_guardar(): void
    {
        $this->guardar([])->assertOk();
    }

    public function test_no_se_acepta_un_tipo_de_elemento_que_no_existe(): void
    {
        $layout = $this->disenoValido();
        $layout['sections'][0]['elements'][0]['type'] = 'script';

        $this->guardar($layout)->assertStatus(422)
            ->assertJsonValidationErrors('layout.sections.0.elements.0.type');

        $this->assertNull($this->landing->fresh()->layout);
    }

    public function test_no_se_aceptan_columnas_imposibles(): void
    {
        $layout = $this->disenoValido();
        $layout['sections'][0]['cols'] = 7;
        $layout['sections'][0]['elements'][0]['col'] = 5;

        $this->guardar($layout)->assertStatus(422)
            ->assertJsonValidationErrors(['layout.sections.0.cols', 'layout.sections.0.elements.0.col']);
    }

    public function test_un_formulario_necesita_su_lista_de_campos(): void
    {
        $layout = $this->disenoValido();
        unset($layout['sections'][0]['elements'][1]['fields']);

        $this->guardar($layout)->assertStatus(422)
            ->assertJsonValidationErrors('layout.sections.0.elements.1.fields');
    }

    public function test_no_se_acepta_un_campo_con_nombre_o_tipo_raro(): void
    {
        $layout = $this->disenoValido();
        $layout['sections'][0]['elements'][1]['fields'][0]['name'] = '"><script>';
        $layout['sections'][0]['elements'][1]['fields'][1]['type'] = 'password';

        $this->guardar($layout)->assertStatus(422)->assertJsonValidationErrors([
            'layout.sections.0.elements.1.fields.0.name',
            'layout.sections.0.elements.1.fields.1.type',
        ]);
    }
}
