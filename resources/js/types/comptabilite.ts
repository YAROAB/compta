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
