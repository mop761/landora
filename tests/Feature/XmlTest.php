<?php

namespace Tests\Feature;

use App\Models\Landing;
use App\Models\User;
use App\Support\LandingXml;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Pruebas de integración de la exportación e importación de landings en XML.
 */
class XmlTest extends TestCase
{
    use RefreshDatabase;

    private function diseno(string $tipo = 'heading'): array
    {
        return ['sections' => [[
            'cols' => 1,
            'elements' => [['col' => 0, 'type' => $tipo, 'text' => 'Hola']],
        ]]];
    }

    public function test_el_propietario_descarga_su_landing_en_xml(): void
    {
        $user = User::factory()->create();
        $landing = Landing::create([
            'user_id' => $user->id, 'name' => 'Máster en Moda', 'slug' => 'master-en-moda',
            'status' => 'draft', 'layout' => $this->diseno(),
        ]);

        $respuesta = $this->actingAs($user)->get(route('landings.export', $landing))->assertOk();

        $respuesta->assertHeader('Content-Disposition', 'attachment; filename="master-en-moda.xml"');
        $this->assertStringContainsString('<name>Máster en Moda</name>', $respuesta->getContent());
    }

    public function test_nadie_puede_descargar_la_landing_de_otro(): void
    {
        $landing = Landing::create([
            'user_id' => User::factory()->create()->id, 'name' => 'Ajena', 'slug' => 'ajena', 'status' => 'draft',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('landings.export', $landing))
            ->assertForbidden();
    }

    public function test_importar_un_xml_crea_una_landing_en_borrador(): void
    {
        $user = User::factory()->create();
        $archivo = UploadedFile::fake()->createWithContent('landing.xml', LandingXml::exportar('Curso de diseño', $this->diseno()));

        $this->actingAs($user)
            ->post(route('landings.import'), ['xml' => $archivo])
            ->assertRedirect(route('landings.index'));

        $landing = Landing::where('user_id', $user->id)->first();
        $this->assertSame('curso-de-diseno', $landing->slug);
        $this->assertSame('draft', $landing->status);
        $this->assertSame($this->diseno(), $landing->layout);
    }

    public function test_no_se_importa_un_diseno_con_estructura_no_valida(): void
    {
        $user = User::factory()->create();
        // XML bien formado, pero con un tipo de elemento que no existe.
        $archivo = UploadedFile::fake()->createWithContent('landing.xml', LandingXml::exportar('Trampa', $this->diseno('script')));

        $this->actingAs($user)
            ->post(route('landings.import'), ['xml' => $archivo])
            ->assertSessionHasErrors('xml');

        $this->assertDatabaseCount('landings', 0);
    }
}
