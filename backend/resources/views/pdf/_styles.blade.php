{{-- Charte commune des documents officiels (relevé, procès-verbal). DomPDF : CSS 2.1, pas de flexbox. --}}
<style>
    body { font-family: DejaVu Sans, Arial, sans-serif; color: #1f2937; margin: 0; }
    .entete { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .entete td { border: none; padding: 0; vertical-align: middle; }
    .entete td.sceau { width: 44px; height: 44px; background: #312e81; color: #fff; text-align: center;
             font-weight: bold; font-size: 16px; vertical-align: middle; border-radius: 8px; }
    .etab { padding-left: 12px !important; }
    .etab .nom { font-size: 15px; font-weight: bold; color: #312e81; }
    .etab .sous { font-size: 9px; color: #6b7280; letter-spacing: 1px; text-transform: uppercase; }
    .titre-doc { text-align: right; }
    .titre-doc .titre { font-size: 16px; font-weight: bold; color: #111827; }
    .titre-doc .annee { font-size: 10px; color: #4f46e5; font-weight: bold; }
    .filet { height: 3px; background: #312e81; margin: 0 0 3px; }
    .filet-fin { height: 1px; background: #a5b4fc; margin: 0 0 16px; }

    table.grille { width: 100%; border-collapse: collapse; }
    table.grille th { background: #312e81; color: #fff; font-weight: bold; padding: 6px 7px;
                      text-align: left; border: 1px solid #312e81; }
    table.grille td { border-bottom: 1px solid #e5e7eb; padding: 5px 7px; }
    table.grille tr.pair td { background: #f8fafc; }
    .centre { text-align: center !important; }
    .droite { text-align: right !important; }

    .note { font-weight: bold; }
    .note-rouge { color: #b91c1c; }
    .note-ambre { color: #b45309; }
    .note-vert { color: #047857; }
    .note-vide { color: #9ca3af; font-weight: normal; font-style: italic; }

    .badge { display: inline-block; padding: 2px 8px; border-radius: 9px; font-size: 9px; font-weight: bold; }
    .b-admis { background: #d1fae5; color: #065f46; }
    .b-rattrapage { background: #fef3c7; color: #92400e; }
    .b-ajourne { background: #fee2e2; color: #991b1b; }
    .b-neutre { background: #e5e7eb; color: #374151; }
    .b-mention { background: #e0e7ff; color: #3730a3; }
    .b-compensation { background: #ede9fe; color: #5b21b6; }

    .cases { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .cases td.ecart { width: 10px; border: none !important; padding: 0 !important; }
    .signatures { margin-top: 16px; }
    .signatures td.case { border: 1px dashed #a5b4fc; height: 58px;
                     vertical-align: top; text-align: center; padding: 6px; font-size: 9px; color: #4b5563; }
    .signatures .role { font-weight: bold; color: #312e81; font-size: 10px; }
    .pied { position: fixed; bottom: -30px; left: 0; right: 0; font-size: 8px; color: #6b7280;
            border-top: 1px solid #e5e7eb; padding-top: 4px; }
    .pied .page:after { content: counter(page); }
</style>
