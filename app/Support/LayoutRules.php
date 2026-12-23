<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Reglas para validar en el servidor la estructura del diseño (JSON) que envía el editor.
 *
 * El renderizador ya filtra cada dato al generar el HTML (seguridad a la salida). Estas reglas
 * añaden una comprobación a la entrada: que lo que se guarda tenga la forma que espera la
 * aplicación. Así no se puede guardar, por ejemplo con una petición manipulada, un diseño con
 * tipos de elemento que no existen, columnas imposibles o un formulario sin campos.
 *
 * El asterisco (*) de las claves significa "cada uno": "layout.sections.*.cols" es el número
 * de columnas de cada sección.
 */
class LayoutRules
{
    /** Tipos de elemento que sabe dibujar el editor y el renderizador. */
    public const ELEMENTOS = ['heading', 'text', 'button', 'image', 'video', 'form'];

    /** Tipos de campo del formulario. */
    public const CAMPOS = ['text', 'email', 'tel', 'select', 'pais', 'checkbox'];

    public static function reglas(): array
    {
        $seccion = 'layout.sections.*';
        $elemento = 'layout.sections.*.elements.*';
        $campo = 'layout.sections.*.elements.*.fields.*';

        return [
            // El diseño completo: puede venir vacío (landing nueva).
            'layout' => ['nullable', 'array'],
            'layout.customCss' => ['nullable', 'string', 'max:20000'],
            'layout.sections' => ['nullable', 'array', 'max:50'],

            // Cada sección: de 1 a 3 columnas y su lista de elementos.
            $seccion => ['array'],
            $seccion . '.cols' => ['required', 'integer', 'between:1,3'],
            $seccion . '.elements' => ['present', 'array', 'max:100'],

            // Cada elemento: un tipo conocido y la columna en la que va (0, 1 o 2).
            $elemento => ['array'],
            $elemento . '.type' => ['required', Rule::in(self::ELEMENTOS)],
            $elemento . '.col' => ['required', 'integer', 'between:0,2'],

            // Si el elemento es un formulario, tiene que traer su lista de campos.
            $elemento . '.fields' => ['required_if:' . $elemento . '.type,form', 'array', 'max:30'],

            // Cada campo: un nombre interno sencillo (letras, números, guion y guion bajo) y un tipo conocido.
            $campo => ['array'],
            $campo . '.name' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            $campo . '.type' => ['required', Rule::in(self::CAMPOS)],
            $campo . '.label' => ['nullable', 'string', 'max:191'],
            $campo . '.required' => ['nullable', 'boolean'],
        ];
    }

    /** Mensajes de error en español (se devuelven al editor si algo no encaja). */
    public const MENSAJES = [
        'layout' => 'El diseño no tiene un formato válido.',
        'layout.customCss' => 'El CSS personalizado no es válido o es demasiado largo.',
        'layout.sections' => 'La lista de secciones no es válida.',
        'layout.sections.*' => 'Hay una sección con un formato no válido.',
        'layout.sections.*.elements.*' => 'Hay un elemento con un formato no válido.',
        'layout.sections.*.elements.*.fields.*' => 'Hay un campo del formulario con un formato no válido.',
        'layout.sections.*.cols' => 'Cada sección debe tener entre 1 y 3 columnas.',
        'layout.sections.*.elements' => 'Cada sección debe tener una lista de elementos.',
        'layout.sections.*.elements.*.type' => 'Hay un elemento de un tipo que no existe.',
        'layout.sections.*.elements.*.col' => 'Hay un elemento en una columna que no existe.',
        'layout.sections.*.elements.*.fields' => 'Cada formulario debe tener su lista de campos.',
        'layout.sections.*.elements.*.fields.*.name' => 'Hay un campo del formulario con un nombre no válido.',
        'layout.sections.*.elements.*.fields.*.type' => 'Hay un campo del formulario de un tipo que no existe.',
        'layout.sections.*.elements.*.fields.*.label' => 'Hay un campo del formulario con una etiqueta no válida.',
        'layout.sections.*.elements.*.fields.*.required' => 'Hay un campo del formulario mal configurado.',
    ];
}
