import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { AlertTriangle, BellRing, CalendarDays, ChevronLeft, ChevronRight, Clock, MapPin } from 'lucide-react';
import { BoutonExport } from '../components/CrudPage';
import { ErrorState, LoadingSpinner } from '../components/Feedback';
import { Button, Modal, PageHeader, StatusBadge } from '../components/Ui';
import { useApi } from '../hooks/useApi';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import api from '../lib/api';
import { formatDateTime, libelle } from '../lib/format';

const JOURS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
const pad = (n) => String(n).padStart(2, '0');
/** « 2027-01-18 » en heure locale (toISOString décalerait d'un jour). */
const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;

const TON_TYPE = {
  devoir: 'border-sky-200 bg-sky-50 text-sky-900',
  examen: 'border-indigo-200 bg-indigo-50 text-indigo-900',
  rattrapage: 'border-amber-200 bg-amber-50 text-amber-900',
};
const tonExamen = (e) => (e.conflits?.length ? 'border-red-300 bg-red-50 text-red-900'
  : TON_TYPE[e.session === 'rattrapage' ? 'rattrapage' : e.type] ?? TON_TYPE.examen);

const SOUS_TITRES = {
  administrateur: 'Tous les examens programmés. Une salle, une classe ou un enseignant déjà pris sur un créneau est refusé à la programmation.',
  enseignant: 'Les examens de vos modules.',
  jury: 'Les examens des filières de vos sessions de délibération.',
  etudiant: 'Vos examens du mois : date, heure et salle.',
};

/** Mois affiché : « ?mois=2027-01 » dans l'URL, sinon le mois courant. */
function useMois() {
  const [params, setParams] = useSearchParams();
  const valeur = params.get('mois');
  const debut = /^\d{4}-\d{2}$/.test(valeur ?? '')
    ? new Date(Number(valeur.slice(0, 4)), Number(valeur.slice(5, 7)) - 1, 1)
    : new Date(new Date().getFullYear(), new Date().getMonth(), 1);
  const aller = (d) => setParams({ mois: `${d.getFullYear()}-${pad(d.getMonth() + 1)}` }, { replace: true });
  return [debut, aller];
}

/** Semaines (lundi → dimanche) qui couvrent le mois. */
function grilleDuMois(debut) {
  const premier = new Date(debut);
  premier.setDate(1 - ((debut.getDay() + 6) % 7));
  const fin = new Date(debut.getFullYear(), debut.getMonth() + 1, 0);
  const jours = [];
  for (const d = new Date(premier); d <= fin || jours.length % 7; d.setDate(d.getDate() + 1)) {
    jours.push(new Date(d));
  }
  return jours;
}

function Pastille({ examen, onOuvrir }) {
  return (
    <button type="button" onClick={() => onOuvrir(examen)}
      className={`flex w-full items-start gap-1 rounded-md border px-1.5 py-1 text-left text-xs leading-tight transition hover:brightness-95 focus:outline-none focus:ring-2 focus:ring-indigo-300 ${tonExamen(examen)}`}>
      {examen.conflits?.length > 0 && <AlertTriangle className="mt-px h-3 w-3 shrink-0" aria-label="Conflit" />}
      <span className="min-w-0">
        <span className="font-semibold">{examen.heure_debut ?? '—'}</span>{' '}
        <span className="font-medium">{examen.code_module}</span>
        <span className="block truncate">{examen.salle ? `Salle ${examen.salle}` : libelle(examen.type)}</span>
      </span>
    </button>
  );
}

/** Administration : rappel immédiat aux étudiants d'un examen à venir. */
function BoutonRappel({ examen, onEnvoye }) {
  const toast = useToast();
  const [envoi, setEnvoi] = useState(false);
  const aVenir = examen.statut === 'programme' && examen.date_examen >= iso(new Date());
  if (!aVenir) return null;

  const envoyer = async () => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/examens/${examen.id}/rappel`);
      toast.success(data.message);
      onEnvoye(data.data.rappel_envoye_at);
    } catch (error) { toast.error(error.messageApi || 'Envoi impossible.'); }
    finally { setEnvoi(false); }
  };

  return (
    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-indigo-100 bg-indigo-50 p-3">
      <p className="text-indigo-900">
        {examen.rappel_envoye_at
          ? <>Rappel envoyé le {formatDateTime(examen.rappel_envoye_at)}.</>
          : <>Rappel automatique aux étudiants la veille au soir (cloche et e-mail).</>}
      </p>
      <Button variant="secondary" onClick={envoyer} disabled={envoi}>
        <BellRing className="h-4 w-4" /> {examen.rappel_envoye_at ? 'Renvoyer le rappel' : 'Envoyer le rappel maintenant'}
      </Button>
    </div>
  );
}

function DetailExamen({ examen, onClose, admin, onRappel }) {
  return (
    <Modal open={!!examen} onClose={onClose} title={examen?.module ?? 'Examen'} size="sm"
      footer={<Button variant="secondary" onClick={onClose}>Fermer</Button>}>
      {examen && (
        <div className="space-y-3 text-sm">
          <div className="flex flex-wrap gap-2">
            <StatusBadge value={examen.type}>{libelle(examen.type)}</StatusBadge>
            <StatusBadge value={examen.session}>Session {libelle(examen.session).toLowerCase()}</StatusBadge>
            <StatusBadge value={examen.statut} />
          </div>
          <dl className="grid grid-cols-[auto,1fr] gap-x-4 gap-y-2">
            <dt className="text-slate-500">Module</dt><dd className="text-slate-800">{examen.code_module} — {examen.module}</dd>
            <dt className="text-slate-500">Filière</dt><dd className="text-slate-800">{examen.filiere} · {examen.semestre}</dd>
            <dt className="text-slate-500">Date</dt><dd className="text-slate-800">{new Date(`${examen.date_examen}T00:00`).toLocaleDateString('fr-FR', { dateStyle: 'full' })}</dd>
            <dt className="text-slate-500">Horaire</dt><dd className="text-slate-800">{examen.heure_debut ? `${examen.heure_debut} → ${examen.heure_fin}` : 'Non précisé'}{examen.duree ? ` (${examen.duree} min)` : ''}</dd>
            <dt className="text-slate-500">Salle</dt><dd className="text-slate-800">{examen.salle || 'Non précisée'}</dd>
            {examen.enseignant && (<><dt className="text-slate-500">Enseignant</dt><dd className="text-slate-800">{examen.enseignant}</dd></>)}
            <dt className="text-slate-500">Coefficient</dt><dd className="text-slate-800">{examen.coefficient}</dd>
          </dl>
          {examen.conflits?.length > 0 && (
            <div className="rounded-lg border border-red-200 bg-red-50 p-3 text-red-800">
              <p className="flex items-center gap-2 font-semibold"><AlertTriangle className="h-4 w-4" /> Conflit d’agenda</p>
              <ul className="mt-1 list-disc space-y-1 pl-5">
                {examen.conflits.map((c, i) => <li key={i}>{c.message}</li>)}
              </ul>
            </div>
          )}
          {admin && <BoutonRappel examen={examen} onEnvoye={onRappel} />}
        </div>
      )}
    </Modal>
  );
}

export function AgendaPage() {
  const { user } = useAuth();
  const [debut, allerAuMois] = useMois();
  const [ouvert, setOuvert] = useState(null);
  const jours = useMemo(() => grilleDuMois(debut), [debut]);
  const { data, loading, error, reload } = useApi('/examens/agenda', { du: iso(jours[0]), au: iso(jours[jours.length - 1]) });

  const parJour = useMemo(() => (data?.examens ?? []).reduce((acc, e) => {
    (acc[e.date_examen] ??= []).push(e);
    return acc;
  }, {}), [data]);

  const decaler = (n) => allerAuMois(new Date(debut.getFullYear(), debut.getMonth() + n, 1));
  const aujourdHui = iso(new Date());
  const titreMois = debut.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' });
  const joursDuMois = jours.filter((d) => d.getMonth() === debut.getMonth() && parJour[iso(d)]);

  return (
    <>
      <PageHeader title="Agenda des examens" subtitle={SOUS_TITRES[user?.role]}
        actions={<BoutonExport url="/examens/agenda.ics" nom="examnote-examens.ics">Ajouter à mon agenda (.ics)</BoutonExport>} />

      <div className="rounded-xl border border-slate-200 bg-white shadow-card">
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3">
          <div className="flex items-center gap-2">
            <Button variant="secondary" onClick={() => decaler(-1)} aria-label="Mois précédent"><ChevronLeft className="h-4 w-4" /></Button>
            <Button variant="secondary" onClick={() => decaler(1)} aria-label="Mois suivant"><ChevronRight className="h-4 w-4" /></Button>
            <Button variant="secondary" onClick={() => allerAuMois(new Date())}>Aujourd’hui</Button>
          </div>
          <h2 className="text-lg font-semibold capitalize text-slate-800" aria-live="polite">{titreMois}</h2>
          <div className="flex flex-wrap items-center gap-3 text-xs text-slate-600">
            <span className="flex items-center gap-1"><span className="h-3 w-3 rounded border border-sky-200 bg-sky-50" /> Devoir</span>
            <span className="flex items-center gap-1"><span className="h-3 w-3 rounded border border-indigo-200 bg-indigo-50" /> Examen</span>
            <span className="flex items-center gap-1"><span className="h-3 w-3 rounded border border-amber-200 bg-amber-50" /> Rattrapage</span>
            {/* Les conflits sont refusés à la programmation : la légende n'apparaît que si la période en contient (données modifiées ailleurs). */}
            {data?.nombre_conflits > 0 && <span className="flex items-center gap-1"><span className="h-3 w-3 rounded border border-red-300 bg-red-50" /> Conflit</span>}
          </div>
        </div>

        {data?.nombre_conflits > 0 && (
          <p className="flex items-center gap-2 border-b border-red-100 bg-red-50 px-4 py-2 text-sm text-red-800">
            <AlertTriangle className="h-4 w-4 shrink-0" /> {data.nombre_conflits} examen{data.nombre_conflits > 1 ? 's' : ''} en conflit de salle, de groupe ou d’enseignant sur cette période.
          </p>
        )}

        {error ? <ErrorState message={error} onRetry={reload} /> : loading && !data ? <LoadingSpinner /> : (
          <>
            {/* Grand écran : grille mensuelle. */}
            <table className="hidden w-full table-fixed border-collapse md:table">
              <caption className="sr-only">Examens de {titreMois}</caption>
              <thead>
                <tr>{JOURS.map((j) => <th key={j} scope="col" className="border-b border-slate-100 py-2 text-xs font-medium uppercase tracking-wide text-slate-500">{j}</th>)}</tr>
              </thead>
              <tbody>
                {Array.from({ length: jours.length / 7 }, (_, s) => (
                  <tr key={s}>
                    {jours.slice(s * 7, s * 7 + 7).map((d) => {
                      const cle = iso(d);
                      const horsMois = d.getMonth() !== debut.getMonth();
                      return (
                        <td key={cle} className={`h-28 border border-slate-100 p-1.5 align-top ${horsMois ? 'bg-slate-50/70' : ''}`}>
                          <span className={`mb-1 inline-flex h-6 w-6 items-center justify-center rounded-full text-xs ${cle === aujourdHui ? 'bg-indigo-600 font-semibold text-white' : horsMois ? 'text-slate-500' : 'text-slate-700'}`}>{d.getDate()}</span>
                          <div className="space-y-1">
                            {(parJour[cle] ?? []).map((e) => <Pastille key={e.id} examen={e} onOuvrir={setOuvert} />)}
                          </div>
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>

            {/* Mobile : liste des jours qui ont des examens. */}
            <div className="divide-y divide-slate-100 md:hidden">
              {joursDuMois.length === 0 && <p className="flex items-center gap-2 px-4 py-6 text-sm text-slate-500"><CalendarDays className="h-4 w-4" /> Aucun examen ce mois-ci.</p>}
              {joursDuMois.map((d) => (
                <section key={iso(d)} className="px-4 py-3">
                  <h3 className="mb-2 text-sm font-semibold capitalize text-slate-700">{d.toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })}</h3>
                  <div className="space-y-2">
                    {parJour[iso(d)].map((e) => (
                      <button key={e.id} type="button" onClick={() => setOuvert(e)} className={`w-full rounded-lg border p-2 text-left text-sm ${tonExamen(e)}`}>
                        <span className="font-semibold">{e.code_module} — {e.module}</span>
                        <span className="mt-1 flex flex-wrap gap-3 text-xs">
                          <span className="flex items-center gap-1"><Clock className="h-3 w-3" /> {e.heure_debut ? `${e.heure_debut} → ${e.heure_fin}` : '—'}</span>
                          {e.salle && <span className="flex items-center gap-1"><MapPin className="h-3 w-3" /> {e.salle}</span>}
                          {e.conflits?.length > 0 && <span className="flex items-center gap-1 font-semibold"><AlertTriangle className="h-3 w-3" /> Conflit</span>}
                        </span>
                      </button>
                    ))}
                  </div>
                </section>
              ))}
            </div>
          </>
        )}
      </div>

      <DetailExamen examen={ouvert} onClose={() => setOuvert(null)} admin={user?.role === 'administrateur'}
        onRappel={(date) => { setOuvert((e) => ({ ...e, rappel_envoye_at: date })); reload(); }} />
    </>
  );
}
