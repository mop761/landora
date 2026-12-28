<?php

namespace Tests\Unit;

use App\Support\LandingXml;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas de la exportación e importación en XML: lo que se exporta tiene que volver
 * exactamente igual al importarlo, y un archivo no válido se rechaza.
 */
class LandingXmlTest extends TestCase
{
    private function diseno(): array
    {
        return [
            'customCss' => '.titular { color: #1e3a8a; } /* < & > */',
            'sections' => [[
                'id' => 's1',
                'cols' => 2,
                'elements' => [
                    ['id' => 'e1', 'col' => 0, 'type' => 'heading', 'text' => 'Fórmate <ya> & "gratis"', 'size' => 38, 'linkUnderline' => false],
                    ['id' => 'e2', 'col' => 1, 'type' => 'form', 'formRadius' => null, 'fields' => [
                        ['label' => 'Email', 'name' => 'email', 'type' => 'email', 'required' => true],
                    ]],
                ],
            ]],
        ];
    }

    public function test_exportar_e_importar_devuelve_el_mismo_diseno(): void
    {
        $xml = LandingXml::exportar('Máster en Moda', $this->diseno());
        $datos = LandingXml::importar($xml);

        $this->assertSame('Máster en Moda', $datos['name']);
        // Mismos valores y mismos tipos (números, booleanos y nulos incluidos).
        $this->assertSame($this->diseno(), $datos['layout']);
    }

    public function test_el_xml_es_legible_y_escapa_los_caracteres_especiales(): void
    {
        $xml = LandingXml::exportar('Máster en Moda', $this->diseno());

        $this->assertStringContainsString('<landing version="1">', $xml);
        $this->assertStringContainsString('<cols type="int">2</cols>', $xml);
        $this->assertStringContainsString('<required type="bool">true</required>', $xml);
        $this->assertStringContainsString('Fórmate &lt;ya&gt; &amp; "gratis"', $xml);
    }

    public function test_se_rechaza_un_archivo_que_no_es_una_landing(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LandingXml::importar('<factura><total>100</total></factura>');
    }

    public function test_se_rechaza_un_xml_con_doctype(): void
    {
        $this->expectException(InvalidArgumentException::class);

        LandingXml::importar('<?xml version="1.0"?><!DOCTYPE landing [<!ENTITY a "x">]>'
            . '<landing><name>&a;</name><layout/></landing>');
    }
}
