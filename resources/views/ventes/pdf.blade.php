@php
    /** @var \App\Models\DocumentVente $document */
    $facture = $document->estFacture();
    $titre = $facture ? 'FACTURE' : 'DEVIS';
    $brouillon = $facture && $document->numero === null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $document->intitule() }}</title>
    <style>
        @page { margin: 18mm 15mm 20mm 15mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1f2937; }
        h1 { font-size: 20pt; margin: 0; letter-spacing: 1px; }
        table { width: 100%; border-collapse: collapse; }
        .entete td { vertical-align: top; }
        .muted { color: #6b7280; }
        .droite { text-align: right; }
        .bloc { border: 1px solid #d1d5db; border-radius: 4px; padding: 8px 10px; }
        .lignes { margin-top: 18px; }
        .lignes th { background: #f3f4f6; border-bottom: 1px solid #9ca3af; padding: 6px; font-size: 8.5pt; text-align: left; }
        .lignes td { border-bottom: 1px solid #e5e7eb; padding: 6px; vertical-align: top; }
        .totaux { width: 45%; margin-left: 55%; margin-top: 12px; }
        .totaux td { padding: 4px 6px; }
        .totaux .ttc td { font-weight: bold; font-size: 11pt; border-top: 1.5px solid #1f2937; }
        .lettres { margin-top: 16px; font-style: italic; }
        .brouillon { position: fixed; top: 40%; left: 10%; font-size: 70pt; color: #e5e7eb; transform: rotate(-30deg); z-index: -1; }
        .pied { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; text-align: center; color: #6b7280; }
    </style>
</head>
<body>
    @if ($brouillon)
        <div class="brouillon">BROUILLON</div>
    @endif

    <table class="entete">
        <tr>
            <td style="width: 55%">
                <strong style="font-size: 12pt">{{ $organisation->nom }}</strong><br>
                @if ($organisation->forme_juridique){{ $organisation->forme_juridique }}<br>@endif
                @if ($organisation->adresse){{ $organisation->adresse }}<br>@endif
                {{ $organisation->ville }}{{ $organisation->ville ? ', ' : '' }}{{ $organisation->pays === 'NE' ? 'Niger' : $organisation->pays }}<br>
                @if ($organisation->telephone)Tél. {{ $organisation->telephone }}<br>@endif
                @if ($organisation->email){{ $organisation->email }}<br>@endif
                <span class="muted">
                    @if ($organisation->nif)NIF {{ $organisation->nif }}@endif
                    @if ($organisation->rccm) · RCCM {{ $organisation->rccm }}@endif
                </span>
            </td>
            <td class="droite">
                <h1>{{ $titre }}</h1>
                <div style="font-size: 11pt; margin-top: 4px">N° {{ $document->numero ?? '(brouillon)' }}</div>
                <div class="muted" style="margin-top: 4px">Date : {{ $document->date->format('d/m/Y') }}</div>
                @if ($document->date_echeance)
                    <div class="muted">{{ $facture ? 'Échéance' : 'Valable jusqu\'au' }} : {{ $document->date_echeance->format('d/m/Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 18px">
        <tr>
            <td style="width: 55%">
                @if ($document->objet)
                    <strong>Objet :</strong> {{ $document->objet }}
                @endif
            </td>
            <td class="bloc">
                <span class="muted" style="font-size: 8pt">{{ $facture ? 'FACTURÉ À' : 'CLIENT' }}</span><br>
                <strong>{{ $document->tiers->nom }}</strong><br>
                @if ($document->tiers->adresse){{ $document->tiers->adresse }}<br>@endif
                @if ($document->tiers->ville){{ $document->tiers->ville }}<br>@endif
                @if ($document->tiers->nif)NIF {{ $document->tiers->nif }}<br>@endif
                @if ($document->tiers->rccm)RCCM {{ $document->tiers->rccm }}@endif
            </td>
        </tr>
    </table>

    <table class="lignes">
        <thead>
            <tr>
                <th>Désignation</th>
                <th class="droite" style="width: 10%">Qté</th>
                <th class="droite" style="width: 16%">P.U. HT</th>
                @if (count($tva))<th style="width: 9%">TVA</th>@endif
                <th class="droite" style="width: 17%">Montant HT</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($document->lignes as $ligne)
                <tr>
                    <td>{{ $ligne->designation }}</td>
                    <td class="droite">{{ $quantite($ligne->quantite) }}</td>
                    <td class="droite">{{ $montant($ligne->prix_unitaire) }}</td>
                    @if (count($tva))<td>{{ $ligne->taxe?->code }}</td>@endif
                    <td class="droite">{{ $montant($ligne->montant_ht) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totaux">
        <tr><td>Total HT</td><td class="droite">{{ $montant($document->total_ht) }}</td></tr>
        @foreach ($tva as $t)
            <tr><td class="muted">{{ $t['libelle'] }} sur {{ $montant($t['base']) }}</td><td class="droite">{{ $montant($t['montant']) }}</td></tr>
        @endforeach
        <tr class="ttc"><td>Total TTC ({{ $organisation->devise === 'XOF' ? 'FCFA' : $organisation->devise }})</td><td class="droite">{{ $montant($document->total_ttc) }}</td></tr>
    </table>

    <p class="lettres">
        Arrêté{{ $facture ? 'e' : '' }} {{ $facture ? 'la présente facture' : 'le présent devis' }} à la somme de
        <strong>{{ $enLettres }}</strong> toutes taxes comprises.
    </p>

    @if ($document->notes)
        <div class="bloc" style="margin-top: 12px; white-space: pre-line">{{ $document->notes }}</div>
    @endif

    <div class="pied">
        {{ $organisation->nom }}@if ($organisation->nif) · NIF {{ $organisation->nif }}@endif @if ($organisation->rccm) · RCCM {{ $organisation->rccm }}@endif
    </div>
</body>
</html>
