export type Option = {
    value: string;
    label: string;
};

export type OrganisationCourante = {
    id: number;
    nom: string;
    sigle: string | null;
    referentiel: 'syscohada' | 'sycebnl';
    referentiel_label: string;
    devise: string;
    role:
        | 'admin'
        | 'comptable'
        | 'aide_comptable'
        | 'auditeur'
        | 'lecteur'
        | 'client'
        | null;
};

export type OrganisationResume = {
    id: number;
    nom: string;
    sigle: string | null;
};

export type Organisation = {
    id: number;
    nom: string;
    sigle: string | null;
    forme_juridique: string | null;
    nif: string | null;
    rccm: string | null;
    adresse: string | null;
    ville: string | null;
    pays: string;
    telephone: string | null;
    email: string | null;
    referentiel: string;
    systeme: string;
    regime_fiscal: string | null;
    assujetti_tva: boolean;
    devise: string;
};

export type Exercice = {
    id: number;
    libelle: string;
    date_debut: string;
    date_fin: string;
    statut: 'ouvert' | 'cloture';
    statut_label: string;
    nombre_periodes: number;
};

export type Periode = {
    id: number;
    numero: number;
    date_debut: string;
    date_fin: string;
    statut: 'ouverte' | 'verrouillee';
    statut_label: string;
};

export type Pagine<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

/** Compte imputable transmis sous forme compacte : [id, numéro, libellé]. */
export type CompteCompact = [number, string, string];

export type JournalSaisie = {
    id: number;
    code: string;
    libelle: string;
    type: string;
    compte_id: number | null;
};

export type TiersSaisie = {
    id: number;
    code: string;
    nom: string;
    compte_id: number;
};

export type TaxeSaisie = {
    id: number;
    code: string;
    libelle: string;
    taux: number;
    exoneree: boolean;
    date_debut: string | null;
    date_fin: string | null;
    compte_collecte_id: number | null;
    compte_deductible_id: number | null;
};

export type ProjetSaisie = {
    id: number;
    code: string;
    intitule: string;
    lignes: { id: number; code: string; libelle: string }[];
};

export type PlanAnalytiqueSaisie = {
    id: number;
    code: string;
    intitule: string;
    sections: { id: number; code: string; intitule: string }[];
};

/** Part d'une ligne affectée à une section ; montant vide : toute la ligne. */
export type VentilationSaisie = { section_id: number; montant: string };

export type LigneSaisie = {
    /** Identifiant local de la ligne, et ligne HT dont dépend une TVA. */
    cle?: string;
    source?: string | null;
    compte_id: number | null;
    tiers_id: number | null;
    taxe_id?: number | null;
    base_taxe?: string;
    projet_id?: number | null;
    ligne_budgetaire_id?: number | null;
    ventilations?: VentilationSaisie[];
    libelle: string;
    debit: string;
    credit: string;
};

export type EcritureSaisie = {
    journal_id: number | null;
    date: string;
    reference: string;
    libelle: string;
    lignes: LigneSaisie[];
};

export type ExerciceOption = Option & { date_debut: string; date_fin: string };

export type FiltresPeriode = {
    exercice: number;
    du: string;
    au: string;
    brouillard: boolean;
};

export type Projet = {
    id: number;
    code: string;
    intitule: string;
    bailleur: string | null;
    convention: string | null;
    compte_tresorerie_id: number | null;
    date_debut: string;
    date_fin: string;
    actif: boolean;
};

export type TaxeVente = {
    id: number;
    code: string;
    libelle: string;
    taux: string;
};

export type LigneVenteSaisie = {
    designation: string;
    quantite: string;
    prix_unitaire: string;
    taxe_id: number | null;
    compte_id: number | null;
};

export type DocumentVenteSaisie = {
    tiers_id: number | null;
    date: string;
    date_echeance: string;
    objet: string;
    notes: string;
    lignes: LigneVenteSaisie[];
};
