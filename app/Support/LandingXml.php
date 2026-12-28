<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Exporta e importa landings en XML (lógica propia del proyecto).
 *
 * El diseño de una landing es un árbol: secciones → elementos → campos. En XML se escribe
 * con etiquetas anidadas que se llaman igual que las claves del JSON. Como XML solo guarda
 * texto, los valores que no son texto llevan un atributo "type" para recuperarlos igual
 * al importar. Por ejemplo:
 *
 *   <landing version="1">
 *     <name>Máster en Moda</name>
 *     <layout>
 *       <customCss>.titular { color: #1e3a8a; }</customCss>
 *       <sections type="list">
 *         <section>
 *           <cols type="int">1</cols>
 *           <elements type="list">
 *             <element>
 *               <type>heading</type>
 *               <text>Fórmate con nosotros</text>
 *               <size type="int">38</size>
 *             </element>
 *           </elements>
 *         </section>
 *       </sections>
 *     </layout>
 *   </landing>
 */
class LandingXml
{
    /** Versión del formato, por si en el futuro cambia. */
    public const VERSION = '1';

    /** Nombre de cada elemento dentro de una lista (el resto de listas usan <item>). */
    private const SINGULAR = ['sections' => 'section', 'elements' => 'element', 'fields' => 'field'];

    /** Nombre de etiqueta válido en XML: empieza por letra o guion bajo. */
    private const NOMBRE_VALIDO = '/^[A-Za-z_][A-Za-z0-9_-]*$/';

    /* ------------------------------------------------------------------ */
    /*  Exportar: array PHP → XML                                          */
    /* ------------------------------------------------------------------ */

    public static function exportar(string $nombre, ?array $layout): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;   // con sangría, para que se pueda leer

        $raiz = $doc->createElement('landing');
        $raiz->setAttribute('version', self::VERSION);
        $doc->appendChild($raiz);

        $raiz->appendChild(self::etiqueta($doc, 'name', $nombre));
        $raiz->appendChild(self::etiqueta($doc, 'layout', $layout ?? []));

        return $doc->saveXML();
    }

    /** Convierte un valor en una etiqueta XML. Si es un array, se llama a sí misma para cada hijo. */
    private static function etiqueta(DOMDocument $doc, string $nombre, $valor): DOMElement
    {
        $el = $doc->createElement($nombre);

        if (is_array($valor) && array_is_list($valor)) {
            // Lista: un hijo por cada elemento (<section>, <element>, <field> o <item>).
            $el->setAttribute('type', 'list');
            $nombreHijo = self::SINGULAR[$nombre] ?? 'item';
            foreach ($valor as $hijo) {
                $el->appendChild(self::etiqueta($doc, $nombreHijo, $hijo));
            }
        } elseif (is_array($valor)) {
            // Objeto: un hijo por cada clave, con el nombre de la clave.
            foreach ($valor as $clave => $hijo) {
                // Las claves del editor siempre son nombres válidos; cualquier otra se ignora.
                if (is_string($clave) && preg_match(self::NOMBRE_VALIDO, $clave)) {
                    $el->appendChild(self::etiqueta($doc, $clave, $hijo));
                }
            }
        } elseif (is_bool($valor)) {
            $el->setAttribute('type', 'bool');
            $el->textContent = $valor ? 'true' : 'false';
        } elseif (is_int($valor)) {
            $el->setAttribute('type', 'int');
            $el->textContent = (string) $valor;
        } elseif (is_float($valor)) {
            $el->setAttribute('type', 'float');
            $el->textContent = (string) $valor;
        } elseif ($valor === null) {
            $el->setAttribute('type', 'null');
        } else {
            // Texto: textContent escapa por sí solo los caracteres especiales (<, >, &…).
            $el->textContent = (string) $valor;
        }

        return $el;
    }

    /* ------------------------------------------------------------------ */
    /*  Importar: XML → array PHP                                          */
    /* ------------------------------------------------------------------ */

    /**
     * Lee un XML exportado por Landora y devuelve ['name' => ..., 'layout' => [...]].
     * Si el archivo no es válido, lanza una excepción con un mensaje para el usuario.
     */
    public static function importar(string $xml): array
    {
        $doc = new DOMDocument();

        // Los errores de lectura se recogen en silencio para dar un mensaje propio.
        // LIBXML_NONET: no se descarga nada de internet mientras se lee el archivo.
        $previo = libxml_use_internal_errors(true);
        $leido = $doc->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        if (! $leido || ! $doc->documentElement || $doc->documentElement->tagName !== 'landing') {
            throw new InvalidArgumentException('El archivo no es un XML de landing de Landora.');
        }

        // Un DOCTYPE permitiría declarar entidades (ataques XXE o "billion laughs").
        // Landora nunca lo genera, así que si aparece se rechaza el archivo.
        if ($doc->doctype !== null) {
            throw new InvalidArgumentException('El archivo no puede incluir un DOCTYPE.');
        }

        $raiz = $doc->documentElement;
        $nombre = self::hijo($raiz, 'name');
        $layout = self::hijo($raiz, 'layout');

        if ($nombre === null || trim($nombre->textContent) === '' || $layout === null) {
            throw new InvalidArgumentException('Al XML le falta el nombre o el diseño de la landing.');
        }

        $diseno = self::valor($layout);
        if (! is_array($diseno)) {
            throw new InvalidArgumentException('El diseño de la landing no tiene un formato válido.');
        }

        return [
            'name' => mb_substr(trim($nombre->textContent), 0, 191),
            'layout' => $diseno,
        ];
    }

    /** Convierte una etiqueta en su valor PHP, usando el atributo "type". Se llama a sí misma para los hijos. */
    private static function valor(DOMElement $el)
    {
        $tipo = $el->getAttribute('type');

        if ($tipo === 'list') {
            $lista = [];
            foreach (self::hijos($el) as $hijo) {
                $lista[] = self::valor($hijo);
            }

            return $lista;
        }
        if ($tipo === 'int') {
            return (int) $el->textContent;
        }
        if ($tipo === 'float') {
            return (float) $el->textContent;
        }
        if ($tipo === 'bool') {
            return $el->textContent === 'true';
        }
        if ($tipo === 'null') {
            return null;
        }

        // Sin tipo: si tiene etiquetas hijas es un objeto; si no, es texto.
        $hijos = self::hijos($el);
        if ($hijos === []) {
            return $el->textContent;
        }

        $objeto = [];
        foreach ($hijos as $hijo) {
            $objeto[$hijo->tagName] = self::valor($hijo);
        }

        return $objeto;
    }

    /** Etiquetas hijas de un elemento (sin los saltos de línea y espacios que hay entre ellas). */
    private static function hijos(DOMElement $el): array
    {
        $hijos = [];
        foreach ($el->childNodes as $nodo) {
            if ($nodo instanceof DOMElement) {
                $hijos[] = $nodo;
            }
        }

        return $hijos;
    }

    /** Primera etiqueta hija con ese nombre, o null si no hay. */
    private static function hijo(DOMElement $el, string $nombre): ?DOMElement
    {
        foreach (self::hijos($el) as $hijo) {
            if ($hijo->tagName === $nombre) {
                return $hijo;
            }
        }

        return null;
    }
}
