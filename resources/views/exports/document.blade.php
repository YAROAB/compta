@php
    use App\Exports\Colonne;
    use App\Exports\Section;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $document->titre }}</title>
    <style>
        @page { margin: 28px 28px 40px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: {{ $document->paysage ? '7.5pt' : '8pt' }}; color: #1f2937; }
        .entete { width: 100%; border-bottom: 1.5px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 10px; }
        .entete td { vertical-align: top; }
        .organisation { font-size: 12pt; font-weight: bold; color: #1e3a8a; }
        .identification { font-size: 7pt; color: #4b5563; }
        .titre { font-size: 12pt; font-weight: bold; text-align: right; }
        .periode { text-align: right; color: #374151; }
        h2 { font-size: 9.5pt; margin: 12px 0 4px; color: #1e3a8a; }
        table.etat { width: 100%; border-collapse: collapse; }
        table.etat thead { display: table-header-group; }
        table.etat th { background: #dbe4f3; font-weight: bold; text-align: left; padding: 3px 4px; border-bottom: 1px solid #1e3a8a; }
        table.etat th.montant { text-align: right; }
        table.etat td { padding: 2px 4px; border-bottom: 0.5px solid #e5e7eb; }
        table.etat td.montant { text-align: right; white-space: nowrap; }
        table.etat td.date { white-space: nowrap; }
        table.etat tr.total td { font-weight: bold; border-top: 1px solid #6b7280; background: #f9fafb; }
        table.etat tr.intertitre td { font-weight: bold; background: #f3f4f6; padding-top: 4px; }
        tr { page-break-inside: avoid; }
        .vide { color: #6b7280; font-style: italic; padding: 8px 0; }
    </style>
</head>
<body>
    <table class="entete">
        <tr>
            <td>
                <div class="organisation">{{ $document->organisation->nom }}</div>
                @foreach ($document->identification() as $ligne)
                    <div class="identification">{{ $ligne }}</div>
                @endforeach
            </td>
            <td>
                <div class="titre">{{ $document->titre }}</div>
                <div class="periode">{{ $document->sousTitre }}</div>
            </td>
        </tr>
    </table>

    @foreach ($document->sections() as $section)
        @if (count($document->sections()) > 1)
            <h2 @if (! $loop->first) style="page-break-before: always" @endif>{{ $section->titre }}</h2>
        @endif

        <table class="etat">
            <thead>
                <tr>
                    @foreach ($section->colonnes as $colonne)
                        <th class="{{ $colonne->type }}">{{ $colonne->libelle }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section->lignes() as $ligne)
                    @if ($ligne['style'] === Section::INTERTITRE)
                        <tr class="intertitre"><td colspan="{{ count($section->colonnes) }}">{{ $ligne['cellules'][0] ?? '' }}</td></tr>
                    @else
                        <tr class="{{ $ligne['style'] }}">
                            @foreach ($section->colonnes as $i => $colonne)
                                @php($valeur = $ligne['cellules'][$i] ?? null)
                                <td class="{{ $colonne->type }}">
                                    @if ($colonne->type === Colonne::MONTANT)
                                        {{ is_int($valeur) ? $document->montant($valeur) : $valeur }}
                                    @elseif ($colonne->type === Colonne::DATE && is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur))
                                        {{ \Carbon\CarbonImmutable::parse(substr($valeur, 0, 10))->format('d/m/Y') }}
                                    @else
                                        {{ $valeur }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endif
                @empty
                    <tr><td class="vide" colspan="{{ count($section->colonnes) }}">Aucun mouvement sur la période.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endforeach
</body>
</html>
