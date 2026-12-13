{{-- En-tête commun : sceau, établissement, titre du document et année universitaire. --}}
<table class="entete">
    <tr>
        <td class="sceau">EN</td>
        <td class="etab">
            <div class="nom">{{ config('app.etablissement') }}</div>
            <div class="sous">Gestion des notes et des examens · ExamNote</div>
        </td>
        <td class="titre-doc">
            <div class="titre">{{ $titre }}</div>
            <div class="annee">Année universitaire {{ $annee }}</div>
        </td>
    </tr>
</table>
<div class="filet"></div>
<div class="filet-fin"></div>
