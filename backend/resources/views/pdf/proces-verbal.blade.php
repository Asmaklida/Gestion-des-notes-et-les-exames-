<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Procès-verbal de délibération — ExamNote</title>
    @include('pdf._styles')
    <style>
        @page { margin: 30px 36px 46px 36px; }
        body { font-size: 9.5px; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; background: #eef2ff; }
        .meta td { padding: 5px 10px; border: none; }
        .meta .lib { color: #6b7280; font-size: 8.5px; text-transform: uppercase; letter-spacing: .5px; }
        .meta .val { font-weight: bold; font-size: 10.5px; color: #111827; }
        .chiffres { margin-top: 10px; }
        .chiffres td.case { width: 24%; border: 1px solid #e5e7eb; padding: 5px 10px; }
        .chiffres .n { font-size: 15px; font-weight: bold; }
        .chiffres .lib { color: #6b7280; font-size: 8.5px; text-transform: uppercase; letter-spacing: .5px; }
        .obs { color: #4b5563; font-size: 8.5px; }
        table.grille td { padding: 3.5px 7px; }
        .entete { margin-bottom: 8px; }
    </style>
</head>
<body>
@php
    $calcul = app(\App\Services\CalculMoyenneService::class);
    $seuilEliminatoire = config('academique.seuils.module_obligatoire', 5);
    $seuilAdmis = config('academique.seuils.admis', 10);
    $classeNote = fn ($v) => $v === null ? 'note-vide'
        : ((float) $v < $seuilEliminatoire ? 'note-rouge' : ((float) $v < $seuilAdmis ? 'note-ambre' : 'note-vert'));
    $badgeDecision = fn ($d) => match ($d) { 'admis' => 'b-admis', 'rattrapage' => 'b-rattrapage', 'ajourne' => 'b-ajourne', default => 'b-neutre' };
@endphp

{{-- Pied de page fixe : placé en tête du corps pour que DomPDF le répète sur chaque
     page ; il ne prend plus de place dans le flux, donc ne crée plus de page vide. --}}
<div class="pied">
    Session {{ mb_strtolower(config('academique.libelles_statut_session.'.$session->statut, $session->statut)) }}
    — généré le {{ now()->format('d/m/Y à H:i') }} par ExamNote.
    <span style="float: right;">Page <span class="page"></span></span>
</div>

@include('pdf._entete', ['titre' => 'Procès-verbal de délibération', 'annee' => $session->anneeUniversitaire->libelle])

<table class="meta">
    <tr>
        <td><div class="lib">Filière</div><div class="val">{{ $session->filiere->nom }}</div></td>
        <td><div class="lib">Semestre</div><div class="val">{{ $session->semestre->nom }}</div></td>
        <td><div class="lib">Date de délibération</div><div class="val">{{ $session->date_deliberation->format('d/m/Y') }}</div></td>
    </tr>
    <tr>
        <td colspan="3"><div class="lib">Membres du jury</div><div class="val">
            {{ $session->membres->map(fn($m) => $m->prenom.' '.$m->nom)->join(', ') ?: 'Non renseignés' }}
        </div></td>
    </tr>
</table>

<table class="grille">
    <thead>
    <tr>
        <th style="width: 10%;">Matricule</th><th>Nom et prénom</th>
        <th class="centre" style="width: 9%;">Moyenne /20</th><th style="width: 11%;">Mention</th>
        <th style="width: 17%;">Décision proposée</th><th style="width: 11%;">Décision finale</th><th>Observation</th>
    </tr>
    </thead>
    <tbody>
    @foreach($deliberations as $deliberation)
        @php
            $moyenne = $deliberation->moyenne_generale;
            $mention = $calcul->mention($moyenne, $deliberation->decision_finale ?? $deliberation->decision_proposee);
        @endphp
        <tr class="{{ $loop->even ? 'pair' : '' }}">
            <td>{{ $deliberation->etudiant->matricule }}</td>
            <td>{{ $deliberation->etudiant->nom_complet }}</td>
            <td class="centre note {{ $classeNote($moyenne) }}">{{ $moyenne !== null ? number_format($moyenne, 2) : 'Résultat incomplet' }}</td>
            <td>@if($mention !== 'Aucune mention')<span class="badge b-mention">{{ $mention }}</span>@else<span class="obs">{{ $mention }}</span>@endif</td>
            <td>
                @if($deliberation->decision_proposee)
                    <span class="badge {{ $badgeDecision($deliberation->decision_proposee) }}">{{ config('academique.decisions.'.$deliberation->decision_proposee) }}</span>
                @else — @endif
                @if(!empty($deliberation->resultat_snapshot['compensation']))
                    <span class="badge b-compensation">(par compensation)</span>
                @endif
            </td>
            <td>
                @if($deliberation->decision_finale)
                    <span class="badge {{ $badgeDecision($deliberation->decision_finale) }}">{{ config('academique.decisions.'.$deliberation->decision_finale) }}</span>
                @else — @endif
            </td>
            <td class="obs">{{ $deliberation->justification ?? $deliberation->observation ?? '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="cases chiffres">
    <tr>
        <td class="case"><div class="n">{{ $stats['total'] }}</div><div class="lib">Étudiants délibérés</div></td>
        <td class="ecart"></td>
        <td class="case"><div class="n note-vert">{{ $stats['admis'] }}</div><div class="lib">Admis</div></td>
        <td class="ecart"></td>
        <td class="case"><div class="n note-ambre">{{ $stats['rattrapage'] }}</div><div class="lib">Rattrapage</div></td>
        <td class="ecart"></td>
        <td class="case"><div class="n note-rouge">{{ $stats['ajourne'] }}</div><div class="lib">Ajournés</div></td>
    </tr>
</table>

<table class="cases signatures">
    <tr>
        <td class="case"><div class="role">Le président du jury</div>Signature</td>
        <td class="ecart"></td>
        <td class="case"><div class="role">Le responsable pédagogique</div>Signature</td>
        <td class="ecart"></td>
        <td class="case"><div class="role">Le directeur de l'établissement</div>Cachet et signature</td>
    </tr>
</table>

</body>
</html>
