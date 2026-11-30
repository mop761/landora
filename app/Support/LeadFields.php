<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Validación en el servidor de los envíos del formulario de una landing.
 *
 * Los campos del formulario no son fijos: los define el usuario en el editor y quedan
 * guardados en el JSON del diseño. Esta clase lee esos campos y construye las reglas de
 * validación de Laravel según el tipo de cada campo y si es obligatorio.
 * (El navegador ya avisa con el atributo "required", pero eso se puede saltar fácilmente.)
 */
class LeadFields
{
    /**
     * Reglas de validación para cada campo: ['nombre_del_campo' => [reglas...]].
     */
    public static function reglas(?array $layout): array
    {
        $reglas = [];

        foreach (self::campos($layout) as $campo) {
            $nombre = (string) $campo['name'];
            $tipo = $campo['type'] ?? 'text';
            $obligatorio = ! empty($campo['required']);

            // La casilla de consentimiento es un caso aparte: si es obligatoria,
            // tiene que llegar marcada ("accepted"); si no, puede no llegar.
            if ($tipo === 'checkbox') {
                if ($obligatorio) {
                    $reglas[$nombre] = ['accepted'];
                } else {
                    $reglas[$nombre] = ['nullable'];
                }
                continue;
            }

            // Primera regla: el campo es obligatorio o se puede dejar vacío.
            if ($obligatorio) {
                $reglasCampo = ['required'];
            } else {
                $reglasCampo = ['nullable'];
            }

            // Después se añaden las reglas propias de cada tipo de campo.
            if ($tipo === 'email') {
                $reglasCampo[] = 'email';
                $reglasCampo[] = 'max:191';
            } elseif ($tipo === 'tel') {
                $reglasCampo[] = 'string';
                $reglasCampo[] = 'max:30';
            } elseif ($tipo === 'select') {
                // Solo se acepta una de las opciones escritas en el editor.
                $reglasCampo[] = Rule::in(self::opciones($campo['options'] ?? ''));
            } elseif ($tipo === 'pais') {
                // Solo se acepta un país de la lista.
                $reglasCampo[] = Rule::in(Countries::options());
            } else {
                // Texto normal (y cualquier tipo desconocido).
                $reglasCampo[] = 'string';
                $reglasCampo[] = 'max:255';
            }

            $reglas[$nombre] = $reglasCampo;
        }

        return $reglas;
    }

    /**
     * Campos del formulario de la landing (cada landing tiene un único formulario).
     */
    public static function campos(?array $layout): array
    {
        $secciones = $layout['sections'] ?? [];

        foreach ($secciones as $seccion) {
            $elementos = $seccion['elements'] ?? [];

            foreach ($elementos as $el) {
                // Se salta todo lo que no sea un formulario con su lista de campos.
                if (! is_array($el)) {
                    continue;
                }
                if (($el['type'] ?? '') !== 'form') {
                    continue;
                }
                if (! is_array($el['fields'] ?? null)) {
                    continue;
                }

                // Formulario encontrado: se devuelven sus campos, quitando los que no
                // tienen nombre (sin nombre no se podría guardar su valor).
                $campos = [];
                foreach ($el['fields'] as $campo) {
                    if (is_array($campo) && ! empty($campo['name'])) {
                        $campos[] = $campo;
                    }
                }

                return $campos;
            }
        }

        // La landing no tiene formulario.
        return [];
    }

    /**
     * Nombre que se muestra en los mensajes de error: la etiqueta que ve el visitante
     * ("Teléfono") en lugar del nombre interno del campo ("telefono").
     */
    public static function etiquetas(?array $layout): array
    {
        $etiquetas = [];

        foreach (self::campos($layout) as $campo) {
            $nombre = (string) $campo['name'];
            $etiquetas[$nombre] = (string) ($campo['label'] ?? $nombre);
        }

        return $etiquetas;
    }

    /**
     * Opciones de un desplegable: el texto del editor, una opción por línea.
     * (Se separan igual que en LandingRenderer, para que coincida lo que se ve y lo que se valida.)
     */
    private static function opciones($texto): array
    {
        $opciones = [];
        $lineas = preg_split('/\r\n|\r|\n/', is_string($texto) ? $texto : '');

        foreach ($lineas as $linea) {
            $linea = trim($linea);
            if ($linea !== '') {
                $opciones[] = $linea;
            }
        }

        return $opciones;
    }
}
