<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Procès-verbal de délibération — ExamNote</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #1f2937; }
        .header { text-align: center; border-bottom: 2px solid #312e81; padding-bottom: 10px; margin-bottom: 15px; }
        .header h1 { margin: 0; font-size: 17px; color: #312e81; }
        .meta { width: 100%; margin-bottom: 12px; }
        .meta td { padding: 3px 6px; border: 1px solid #e5e7eb; }
        table.resultats { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 5px; text-align: left; }
        th { background: #eef2ff; color: #312e81; }
        .stats td { border: none; font-weight: bold; padding: 5px 15px 5px 0; }
        @page { margin: 32px 36px 44px 36px; }
        .signatures { margin-top: 25px; width: 100%; page-break-inside: avoid; }
        .signatures td { width: 33%; text-align: center; border: none; height: 60px; vertical-align: top; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 9px; color: #6b7280; }
    </style>
</head>
<body>
{{-- Pied de page fixe : placé en tête du corps pour que DomPDF le répète sur chaque
     page ; il ne prend plus de place dans le flux, donc ne crée plus de page vide. --}}
<div class="footer">
    Session {{ mb_strtolower(config('academique.libelles_statut_session.'.$session->statut, $session->statut)) }}
    — généré le {{ now()->format('d/m/Y à H:i') }} par ExamNote.
</div>

<div class="header">
    <h1>{{ config('app.etablissement') }}</h1>
    <p>Procès-verbal de délibération — {{ $session->anneeUniversitaire->libelle }}</p>
</div>

<table class="meta">
    <tr>
        <td><strong>Filière :</strong> {{ $session->filiere->nom }}</td>
        <td><strong>Semestre :</strong> {{ $session->semestre->nom }}</td>
        <td><strong>Date :</strong> {{ $session->date_deliberation->format('d/m/Y') }}</td>
    </tr>
    <tr>
        <td colspan="3"><strong>Membres du jury :</strong>
            {{ $session->membres->map(fn($m) => $m->prenom.' '.$m->nom)->join(', ') ?: 'Non renseignés' }}
        </td>
    </tr>
</table>

<table class="resultats">
    <thead>
    <tr>
        <th>Matricule</th><th>Nom et prénom</th><th>Moyenne /20</th><th>Mention</th>
        <th>Décision proposée</th><th>Décision finale</th><th>Observation</th>
    </tr>
    </thead>
    <tbody>
    @foreach($deliberations as $deliberation)
        <tr>
            <td>{{ $deliberation->etudiant->matricule }}</td>
            <td>{{ $deliberation->etudiant->nom_complet }}</td>
            <td>{{ $deliberation->moyenne_generale !== null ? number_format($deliberation->moyenne_generale, 2) : 'Résultat incomplet' }}</td>
            <td>
                @php
                    $mention = app(\App\Services\CalculMoyenneService::class)->mention($deliberation->moyenne_generale, $deliberation->decision_finale ?? $deliberation->decision_proposee);
                @endphp
                {{ $mention }}
            </td>
            <td>{{ $deliberation->decision_proposee ? config('academique.decisions.'.$deliberation->decision_proposee) : '—' }}{{ !empty($deliberation->resultat_snapshot['compensation']) ? ' (par compensation)' : '' }}</td>
            <td>{{ $deliberation->decision_finale ? config('academique.decisions.'.$deliberation->decision_finale) : '—' }}</td>
            <td>{{ $deliberation->justification ?? $deliberation->observation ?? '' }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

<table class="stats">
    <tr>
        <td>Étudiants délibérés : {{ $stats['total'] }}</td>
        <td>Admis : {{ $stats['admis'] }}</td>
        <td>Rattrapage : {{ $stats['rattrapage'] }}</td>
        <td>Ajournés : {{ $stats['ajourne'] }}</td>
    </tr>
</table>

<table class="signatures">
    <tr>
        <td>Le président du jury<br><br><em>Signature</em></td>
        <td>Le responsable pédagogique<br><br><em>Signature</em></td>
        <td>Le directeur de l'établissement<br><br><em>Signature</em></td>
    </tr>
</table>

</body>
</html>
