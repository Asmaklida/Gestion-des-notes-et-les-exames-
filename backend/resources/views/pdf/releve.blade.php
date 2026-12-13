<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Relevé de notes — ExamNote</title>
    @include('pdf._styles')
    <style>
        @page { margin: 34px 40px 50px 40px; }
        body { font-size: 10.5px; }
        .identite { width: 100%; border-collapse: collapse; margin-bottom: 14px; background: #eef2ff; }
        .identite td { padding: 6px 10px; border: none; }
        .identite .lib { color: #6b7280; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; }
        .identite .val { font-weight: bold; font-size: 11px; color: #111827; }
        .synthese { margin: 14px 0 4px; }
        .synthese td.case { width: 32%; border: 1px solid #e5e7eb; padding: 9px 10px; vertical-align: top; }
        .synthese .lib { color: #6b7280; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 4px; }
        .synthese .grand { font-size: 20px; font-weight: bold; }
        .synthese .badge { font-size: 11px; padding: 3px 10px; }
        .encart { border-left: 3px solid #7c3aed; background: #f5f3ff; padding: 7px 10px; margin-top: 10px; }
        .encart.annee { border-left-color: #4f46e5; background: #eef2ff; }
        .encart.rectif { border-left-color: #d97706; background: #fffbeb; }
        .legende { font-size: 8.5px; color: #6b7280; margin-top: 5px; }
        .total td { font-weight: bold; background: #eef2ff !important; border-top: 2px solid #312e81; }
    </style>
</head>
<body>
@php
    $seuilEliminatoire = config('academique.seuils.module_obligatoire', 5);
    $seuilAdmis = config('academique.seuils.admis', 10);
    $classeNote = fn ($v) => $v === null ? 'note-vide'
        : ((float) $v < $seuilEliminatoire ? 'note-rouge' : ((float) $v < $seuilAdmis ? 'note-ambre' : 'note-vert'));
    $badgeDecision = fn ($d) => match ($d) { 'admis' => 'b-admis', 'rattrapage' => 'b-rattrapage', 'ajourne' => 'b-ajourne', default => 'b-neutre' };
@endphp

<div class="pied">
    Document officiel généré par ExamNote le {{ now()->format('d/m/Y à H:i') }} — toute modification manuelle le rend sans valeur.
    <span style="float: right;">Page <span class="page"></span></span>
</div>

@include('pdf._entete', ['titre' => 'Relevé de notes', 'annee' => $resultat['inscription']['annee_universitaire'] ?? ''])

@if($resultat['disponible'])
    @php
        $donnees = $resultat['donnees'];
        $moyenne = $donnees['moyenne_generale'];
        $decision = $resultat['decision_finale'];
    @endphp
    <table class="identite">
        <tr>
            <td><div class="lib">Nom et prénom</div><div class="val">{{ $donnees['prenom'] }} {{ $donnees['nom'] }}</div></td>
            <td><div class="lib">Matricule</div><div class="val">{{ $donnees['matricule'] }}</div></td>
        </tr>
        <tr>
            <td><div class="lib">Filière</div><div class="val">{{ $resultat['inscription']['filiere'] }}</div></td>
            <td><div class="lib">Semestre</div><div class="val">{{ $resultat['inscription']['semestre'] }}</div></td>
        </tr>
    </table>

    <table class="grille">
        <thead>
        <tr>
            <th style="width: 14%;">Code</th><th>Module</th>
            <th class="centre" style="width: 14%;">Coefficient</th>
            <th class="centre" style="width: 18%;">Moyenne /20</th>
        </tr>
        </thead>
        <tbody>
        @foreach($donnees['modules'] as $module)
            <tr class="{{ $loop->even ? 'pair' : '' }}">
                <td>{{ $module['code'] }}</td>
                <td>{{ $module['nom'] }}</td>
                <td class="centre">{{ $module['coefficient'] }}</td>
                <td class="centre note {{ $classeNote($module['moyenne']) }}">
                    {{ $module['moyenne'] !== null ? number_format($module['moyenne'], 2) : 'Incomplet' }}
                </td>
            </tr>
        @endforeach
        <tr class="total">
            <td colspan="3">Moyenne générale pondérée</td>
            <td class="centre note {{ $classeNote($moyenne) }}">{{ $moyenne !== null ? number_format($moyenne, 2) : 'Résultat incomplet' }}</td>
        </tr>
        </tbody>
    </table>
    <div class="legende">
        <span class="note-vert">■</span> moyenne ≥ {{ $seuilAdmis }} &nbsp;
        <span class="note-ambre">■</span> entre {{ $seuilEliminatoire }} et {{ $seuilAdmis }} &nbsp;
        <span class="note-rouge">■</span> sous la note éliminatoire ({{ $seuilEliminatoire }})
    </div>

    <table class="cases synthese">
        <tr>
            <td class="case">
                <div class="lib">Moyenne générale</div>
                <div class="grand {{ $classeNote($moyenne) }}">{{ $moyenne !== null ? number_format($moyenne, 2) : '—' }}<span style="font-size: 11px; color: #6b7280;"> / 20</span></div>
            </td>
            <td class="ecart"></td>
            <td class="case">
                <div class="lib">Mention</div>
                <span class="badge {{ $resultat['mention'] === 'Aucune mention' ? 'b-neutre' : 'b-mention' }}">{{ $resultat['mention'] }}</span>
            </td>
            <td class="ecart"></td>
            <td class="case">
                <div class="lib">Décision finale du jury</div>
                <span class="badge {{ $badgeDecision($decision) }}">{{ $decision ? config('academique.decisions.'.$decision) : 'En attente' }}</span>
                @if(!empty($resultat['compensation']))
                    <span class="badge b-compensation">par compensation</span>
                @endif
            </td>
        </tr>
    </table>

    @if(!empty($resultat['compensation']))
        <div class="encart">Semestre validé par compensation avec le {{ $resultat['compensation']['semestre'] }}
            (moyenne {{ number_format($resultat['compensation']['moyenne_semestre'], 2) }}) :
            moyenne annuelle <strong>{{ number_format($resultat['compensation']['moyenne_annuelle'], 2) }} / 20</strong>.</div>
    @endif
    @if(!empty($resultat['annuel']))
        <div class="encart annee">Année universitaire {{ $resultat['annuel']['annee_universitaire'] }} —
            moyenne annuelle <strong>{{ number_format($resultat['annuel']['moyenne_annuelle'], 2) }} / 20</strong> :
            {{ match ($resultat['annuel']['mode']) {
                'normale' => 'année validée',
                'compensation' => 'année validée par compensation',
                'jury' => 'année validée par décision du jury',
                default => 'année non validée',
            } }}.</div>
    @endif
    @foreach($resultat['rectifications'] ?? [] as $r)
        <div class="encart rectif">Résultat rectifié le {{ \Illuminate\Support\Carbon::parse($r['le'])->format('d/m/Y') }}
            après une réclamation acceptée : moyenne {{ $r['ancienne_moyenne'] !== null ? number_format($r['ancienne_moyenne'], 2) : '—' }}
            → <strong>{{ $r['nouvelle_moyenne'] !== null ? number_format($r['nouvelle_moyenne'], 2) : '—' }}</strong>@if($r['ancienne_decision'] !== $r['nouvelle_decision']),
            décision {{ config('academique.decisions.'.$r['ancienne_decision'], '—') }} → <strong>{{ config('academique.decisions.'.$r['nouvelle_decision'], '—') }}</strong>@endif.</div>
    @endforeach

    <table class="cases signatures">
        <tr>
            <td style="width: 55%; border: none;"></td>
            <td class="case"><div class="role">Le directeur de l'établissement</div>Cachet et signature</td>
        </tr>
    </table>
@else
    <p>{{ $resultat['message'] }}</p>
@endif
</body>
</html>
