<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Relevé de notes — ExamNote</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 11px; color: #1f2937; }
        .header { text-align: center; border-bottom: 2px solid #312e81; padding-bottom: 12px; margin-bottom: 18px; }
        .header h1 { margin: 0; font-size: 18px; color: #312e81; }
        .header p { margin: 4px 0 0; color: #6b7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; }
        th { background: #eef2ff; color: #312e81; }
        .info { width: 100%; }
        .info td { border: none; padding: 3px 0; }
        .total { font-weight: bold; background: #f8fafc; }
        .footer { margin-top: 30px; display: block; color: #6b7280; font-size: 9px; }
        .decision { font-size: 13px; font-weight: bold; color: #312e81; }
    </style>
</head>
<body>
<div class="header">
    <h1>{{ config('app.etablissement') }}</h1>
    <p>Relevé de notes — {{ $resultat['inscription']['annee_universitaire'] ?? '' }}</p>
    <p>Document généré par ExamNote le {{ now()->format('d/m/Y à H:i') }}</p>
</div>

@if($resultat['disponible'])
    <table class="info">
        <tr>
            <td><strong>Nom et prénom :</strong> {{ $resultat['donnees']['prenom'] }} {{ $resultat['donnees']['nom'] }}</td>
            <td><strong>Matricule :</strong> {{ $resultat['donnees']['matricule'] }}</td>
        </tr>
        <tr>
            <td><strong>Filière :</strong> {{ $resultat['inscription']['filiere'] }}</td>
            <td><strong>Semestre :</strong> {{ $resultat['inscription']['semestre'] }}</td>
        </tr>
    </table>

    <table>
        <thead>
        <tr>
            <th>Module</th><th>Code</th><th style="text-align:center">Coefficient</th>
            <th style="text-align:center">Moyenne /20</th>
        </tr>
        </thead>
        <tbody>
        @foreach($resultat['donnees']['modules'] as $module)
            <tr>
                <td>{{ $module['nom'] }}</td>
                <td>{{ $module['code'] }}</td>
                <td style="text-align:center">{{ $module['coefficient'] }}</td>
                <td style="text-align:center">{{ $module['moyenne'] ?? 'Résultat incomplet' }}</td>
            </tr>
        @endforeach
        <tr class="total">
            <td colspan="3">Moyenne générale pondérée</td>
            <td style="text-align:center">{{ $resultat['donnees']['moyenne_generale'] ?? 'Résultat incomplet' }}</td>
        </tr>
        </tbody>
    </table>

    <p>Mention : <strong>{{ $resultat['mention'] }}</strong></p>
    <p class="decision">Décision finale du jury : {{ $resultat['decision_finale'] ? config('academique.decisions.'.$resultat['decision_finale']) : 'En attente' }}</p>
    @if(!empty($resultat['compensation']))
        <p>Semestre validé par compensation avec le {{ $resultat['compensation']['semestre'] }}
            (moyenne {{ number_format($resultat['compensation']['moyenne_semestre'], 2) }}) :
            moyenne annuelle <strong>{{ number_format($resultat['compensation']['moyenne_annuelle'], 2) }} / 20</strong>.</p>
    @endif
    @if(!empty($resultat['annuel']))
        <p>Année universitaire {{ $resultat['annuel']['annee_universitaire'] }} —
            moyenne annuelle <strong>{{ number_format($resultat['annuel']['moyenne_annuelle'], 2) }} / 20</strong> :
            {{ match ($resultat['annuel']['mode']) {
                'normale' => 'année validée',
                'compensation' => 'année validée par compensation',
                'jury' => 'année validée par décision du jury',
                default => 'année non validée',
            } }}.</p>
    @endif
@else
    <p>{{ $resultat['message'] }}</p>
@endif

<span class="footer">Document officiel généré automatiquement — toute modification manuelle est sans valeur.</span>
</body>
</html>
