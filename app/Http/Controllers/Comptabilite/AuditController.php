<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\ActionAudit;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\TraceAudit;
use App\Queries\IntegritePisteAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Piste d'audit : consultation seule, aucune route n'écrit.
 */
class AuditController extends Controller
{
    public function index(Request $request, IntegritePisteAudit $integrite): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('consulterAudit', $organisation);
        $filtres = $this->filtres($request);

        return Inertia::render('audit/Index', [
            'traces' => $this->requete($organisation, $filtres)
                ->orderByDesc('id')
                ->paginate(50)
                ->withQueryString()
                ->through(fn (TraceAudit $t) => [
                    'id' => $t->id,
                    'le' => $t->created_at->toIso8601String(),
                    'utilisateur' => $t->utilisateur,
                    'action' => $t->action->value,
                    'action_label' => $t->action->label(),
                    'famille' => $t->action->famille(),
                    'description' => $t->description,
                    'details' => $t->details,
                    'ip' => $t->ip,
                    'lien' => $t->objet_type === 'ecriture' && $t->action !== ActionAudit::EcritureSupprimee
                        ? route('ecritures.show', $t->objet_id)
                        : null,
                ]),
            'familles' => ActionAudit::familles(),
            'utilisateurs' => TraceAudit::where('organisation_id', $organisation->id)
                ->whereNotNull('user_id')
                ->distinct()
                ->orderBy('utilisateur')
                ->get(['user_id', 'utilisateur'])
                ->unique('user_id')
                ->map(fn (TraceAudit $t) => ['value' => (string) $t->user_id, 'label' => (string) $t->utilisateur])
                ->values(),
            'filtres' => $filtres,
            'integrite' => $integrite->handle($organisation),
        ]);
    }

    public function exporter(Request $request): StreamedResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('consulterAudit', $organisation);
        $requete = $this->requete($organisation, $this->filtres($request))->orderBy('id');

        return response()->streamDownload(function () use ($requete) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\u{FEFF}");
            fputcsv($sortie, ['N°', 'Date et heure', 'Utilisateur', 'Action', 'Description', 'Adresse IP', 'Détails', 'Empreinte'], ';');

            foreach ($requete->lazyById(500) as $t) {
                fputcsv($sortie, [
                    $t->id,
                    $t->created_at->toDateTimeString(),
                    $t->utilisateur,
                    $t->action->label(),
                    $t->description,
                    $t->ip,
                    $t->details ? json_encode($t->details, JSON_UNESCAPED_UNICODE) : '',
                    $t->empreinte,
                ], ';');
            }

            fclose($sortie);
        }, 'piste-audit-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{famille: string|null, utilisateur: int|null, du: string|null, au: string|null, q: string}
     */
    private function filtres(Request $request): array
    {
        $date = fn (string $cle) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($cle)) ? (string) $request->query($cle) : null;
        $famille = (string) $request->query('famille');

        return [
            'famille' => in_array($famille, array_column(ActionAudit::familles(), 'value'), true) ? $famille : null,
            'utilisateur' => (int) $request->query('utilisateur') ?: null,
            'du' => $date('du'),
            'au' => $date('au'),
            'q' => mb_substr(trim((string) $request->query('q', '')), 0, 100),
        ];
    }

    /**
     * @param  array{famille: string|null, utilisateur: int|null, du: string|null, au: string|null, q: string}  $filtres
     * @return Builder<TraceAudit>
     */
    private function requete(Organisation $organisation, array $filtres)
    {
        return TraceAudit::where('organisation_id', $organisation->id)
            ->when($filtres['famille'], fn ($q, $f) => $q->whereIn('action', ActionAudit::deLaFamille($f)))
            ->when($filtres['utilisateur'], fn ($q, $u) => $q->where('user_id', $u))
            ->when($filtres['du'], fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($filtres['au'], fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->when($filtres['q'] !== '', fn ($q) => $q->where('description', 'ilike', '%'.str_replace(['%', '_'], ['\%', '\_'], $filtres['q']).'%'));
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
