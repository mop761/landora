<?php

namespace App\Http\Controllers;

use App\Models\Landing;
use App\Models\Lead;
use App\Support\LandingRenderer;
use App\Support\LandingXml;
use App\Support\LayoutRules;
use App\Support\LeadFields;
use App\Support\Slugs;
use App\Support\VisitTracker;
use App\Support\WebhookSender;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class LandingController extends Controller
{
    /**
     * Lista las landings del usuario autenticado (con el número de leads de cada una).
     */
    public function index()
    {
        $landings = Landing::where('user_id', auth()->id())
            ->withCount('leads')
            ->latest()
            ->get();

        return view('landings.index', compact('landings'));
    }

    /**
     * Crea una nueva landing.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
        ]);

        // Se genera un slug libre. Si justo a la vez otra petición se queda con el mismo,
        // el índice UNIQUE de la base de datos rechaza el insert: se reintenta (máx. 3 veces).
        for ($intento = 1; ; $intento++) {
            try {
                Landing::create([
                    'user_id' => auth()->id(),
                    'name' => $data['name'],
                    'slug' => Slugs::unico($data['name']),
                    'status' => 'draft',
                ]);
                break;
            } catch (QueryException $e) {
                if (! Slugs::esDuplicado($e) || $intento >= 3) {
                    throw $e;
                }
            }
        }

        return redirect()->route('landings.index')->with('ok', 'Landing creada correctamente.');
    }

    /**
     * Muestra el editor visual de una landing.
     */
    public function edit(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        return view('landings.editor', compact('landing'));
    }

    /**
     * Guarda el diseño (layout JSON) de la landing. Lo llama el editor por AJAX.
     */
    public function updateLayout(Request $request, Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        // Se comprueba la estructura del diseño antes de guardarlo (LayoutRules): secciones,
        // columnas, tipos de elemento y campos del formulario. Si algo no encaja, Laravel
        // responde con un error 422 y no se guarda nada.
        $request->validate(LayoutRules::reglas(), LayoutRules::MENSAJES);

        // Se guarda el diseño completo. (validate() devolvería solo los datos que tienen
        // una regla, y se perderían textos, colores, tamaños… que no se validan uno a uno.)
        $landing->update(['layout' => $request->input('layout') ?? []]);

        return response()->json(['ok' => true]);
    }

    /**
     * Ajustes de la landing: nombre y slug.
     */
    public function settings(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        return view('landings.settings', compact('landing'));
    }

    /**
     * Guarda el nombre y el slug. El slug se normaliza ("Máster Moda" -> "master-moda") y se
     * comprueba que tenga formato válido, que no lo use otra landing y que no esté reservado.
     */
    public function updateSettings(Request $request, Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        $request->merge(['slug' => Str::slug((string) $request->input('slug'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'slug' => [
                'required', 'string', 'max:191', 'regex:' . Slugs::FORMATO,
                Rule::unique('landings', 'slug')->ignore($landing->id),
                Rule::notIn(Slugs::RESERVADOS),
            ],
        ], [
            'slug.required' => 'El slug no puede quedar vacío: usa letras, números o guiones.',
            'slug.regex' => 'El slug solo puede tener letras minúsculas, números y guiones.',
            'slug.unique' => 'Ya existe otra landing con ese slug. Elige otro.',
            'slug.not_in' => 'Ese slug está reservado por la aplicación (por ejemplo /login). Elige otro.',
        ]);

        $landing->name = $data['name'];
        $landing->slug = $data['slug'];

        try {
            $landing->save();
        } catch (QueryException $e) {
            // Otra petición ha ocupado el slug entre la comprobación y el guardado.
            if (! Slugs::esDuplicado($e)) {
                throw $e;
            }

            return back()->withInput()->withErrors(['slug' => 'Ese slug acaba de ocuparse. Prueba con otro.']);
        }

        return redirect()->route('landings.settings', $landing)
            ->with('ok', 'Ajustes guardados. Dirección pública: /' . $landing->slug);
    }

    /**
     * Publica o despublica una landing (alterna su estado). Solo su propietario.
     */
    public function togglePublish(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        $landing->update([
            'status' => $landing->status === 'published' ? 'draft' : 'published',
        ]);

        $mensaje = $landing->status === 'published'
            ? 'Landing publicada. Ya es visible en su URL pública.'
            : 'Landing pasada a borrador. Ya no es visible en público.';

        return redirect()->route('landings.index')->with('ok', $mensaje);
    }

    /**
     * Página pública de la landing (la ve cualquiera, sin login).
     * Solo son públicas las landings publicadas; el propietario puede además
     * previsualizar las suyas en borrador.
     */
    public function show(Request $request, Landing $landing)
    {
        $esPropietario = auth()->check() && auth()->id() === $landing->user_id;
        abort_unless($landing->status === 'published' || $esPropietario, 404);

        // Se cuenta la visita para la analítica. No cuentan las del propietario (previsualizar)
        // ni la recarga que se produce tras enviar el formulario (?ok=1).
        if ($landing->status === 'published' && ! $esPropietario && ! $request->query('ok')) {
            VisitTracker::record($request, $landing);
        }

        // Si la visita llega desde una campaña (?utm_source=...), se guardan las UTM
        // en campos ocultos del formulario para saber de dónde viene cada lead.
        $utm = [];
        foreach (['source', 'medium', 'campaign'] as $clave) {
            $valor = $request->query('utm_' . $clave);
            if (is_string($valor) && $valor !== '') {
                $utm[$clave] = mb_substr($valor, 0, 100);
            }
        }

        $context = [
            'action' => route('landings.lead', $landing),
            'csrf' => csrf_token(),
            'utm' => $utm,
        ];

        $html = LandingRenderer::render($landing->layout, $context);
        $customCss = LandingRenderer::customCss($landing->layout);

        return view('landings.public', compact('landing', 'html', 'customCss'));
    }

    /** Mensajes de error de la validación de leads (se muestran al visitante). */
    private const MENSAJES_LEAD = [
        'required' => 'El campo «:attribute» es obligatorio.',
        'accepted' => 'Debes marcar «:attribute».',
        'email' => 'El campo «:attribute» debe ser un email válido.',
        'in' => 'El valor elegido en «:attribute» no es válido.',
        'max' => 'El campo «:attribute» es demasiado largo.',
        'string' => 'El campo «:attribute» no es válido.',
    ];

    /**
     * Guarda un lead enviado desde el formulario público de una landing.
     */
    public function storeLead(Request $request, Landing $landing)
    {
        // Solo se capturan leads en landings publicadas.
        abort_unless($landing->status === 'published', 404);

        // Antispam "honeypot": el formulario lleva un campo invisible (_web). Una persona
        // no lo ve y lo deja vacío; muchos robots rellenan todo. Si llega relleno, se
        // descarta sin guardar y sin dar pistas (se muestra el mismo "gracias").
        if ($request->filled('_web')) {
            return redirect()->route('landings.show', ['landing' => $landing->slug, 'ok' => 1]);
        }

        // Validación en el servidor según los campos definidos en el editor (LeadFields).
        // Si algo no cumple, Laravel vuelve a la landing con los errores.
        // Solo se quedan los campos del formulario: cualquier otro dato enviado se ignora.
        $data = $request->validate(
            LeadFields::reglas($landing->layout),
            self::MENSAJES_LEAD,
            LeadFields::etiquetas($landing->layout)
        );

        // Si no llega ningún dato, no creamos un lead vacío.
        if (! array_filter($data, fn ($v) => $v !== null && $v !== '')) {
            return redirect()->route('landings.show', $landing->slug);
        }

        $lead = Lead::create([
            'landing_id' => $landing->id,
            'data' => $data,
            'utm_source' => $this->texto($request->input('_utm_source')),
            'utm_medium' => $this->texto($request->input('_utm_medium')),
            'utm_campaign' => $this->texto($request->input('_utm_campaign')),
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        // Si la landing tiene webhook, se le envía el lead. El envío nunca rompe la
        // captura: si falla, queda registrado y se puede reintentar desde el panel.
        if ($landing->webhook_url) {
            WebhookSender::send($landing, $lead, WebhookSender::leadPayload($lead), 'lead.created');
        }

        // Volvemos a la landing con una marca para mostrar el mensaje de gracias.
        return redirect()->route('landings.show', ['landing' => $landing->slug, 'ok' => 1]);
    }

    /**
     * Muestra los leads capturados por una landing (solo su propietario).
     */
    public function leads(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        $leads = $landing->leads()->with('latestDelivery')->latest()->get();

        return view('landings.leads', compact('landing', 'leads'));
    }

    /**
     * Elimina un lead (solo el propietario de su landing). Permite atender la petición de
     * una persona que pide que se borren sus datos. Sus envíos al webhook se borran con él
     * (clave foránea con ON DELETE CASCADE).
     */
    public function destroyLead(Lead $lead)
    {
        $landing = $lead->landing;
        abort_unless($landing->user_id === auth()->id(), 403);

        $lead->delete();

        return redirect()->route('landings.leads', $landing)->with('ok', 'Lead eliminado.');
    }

    /**
     * Descarga el diseño de la landing en un archivo XML (solo su propietario).
     */
    public function exportXml(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        $xml = LandingXml::exportar($landing->name, $landing->layout);

        // "attachment" hace que el navegador lo descargue como archivo en vez de mostrarlo.
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $landing->slug . '.xml"',
        ]);
    }

    /**
     * Crea una landing nueva (en borrador) a partir de un archivo XML exportado por Landora.
     */
    public function importXml(Request $request)
    {
        $request->validate([
            'xml' => ['required', 'file', 'extensions:xml', 'max:1024'],
        ], [
            'xml.required' => 'Elige un archivo XML para importar.',
            'xml.extensions' => 'El archivo tiene que ser .xml.',
            'xml.max' => 'El archivo no puede ocupar más de 1 MB.',
        ]);

        try {
            $datos = LandingXml::importar((string) file_get_contents($request->file('xml')->getRealPath()));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['xml' => $e->getMessage()]);
        }

        // El diseño importado pasa por las mismas reglas que al guardarlo desde el editor.
        $validador = Validator::make(['layout' => $datos['layout']], LayoutRules::reglas(), LayoutRules::MENSAJES);
        if ($validador->fails()) {
            return back()->withErrors(['xml' => $validador->errors()->first()]);
        }

        try {
            Landing::create([
                'user_id' => auth()->id(),
                'name' => $datos['name'],
                'slug' => Slugs::unico($datos['name']),
                'status' => 'draft',
                'layout' => $datos['layout'],
            ]);
        } catch (QueryException $e) {
            // Otra petición ha ocupado el slug justo a la vez: se pide repetir.
            if (! Slugs::esDuplicado($e)) {
                throw $e;
            }

            return back()->withErrors(['xml' => 'No se pudo crear la landing. Inténtalo de nuevo.']);
        }

        return redirect()->route('landings.index')->with('ok', 'Landing importada en borrador: ' . $datos['name']);
    }

    /**
     * Elimina una landing (solo su propietario).
     */
    public function destroy(Landing $landing)
    {
        abort_unless($landing->user_id === auth()->id(), 403);

        $landing->delete();

        return redirect()->route('landings.index')->with('ok', 'Landing eliminada.');
    }

    /**
     * Devuelve un texto corto y limpio (máx. 100 caracteres) o null si no es texto.
     */
    private function texto($valor): ?string
    {
        return (is_string($valor) && trim($valor) !== '') ? mb_substr(trim($valor), 0, 100) : null;
    }
}
