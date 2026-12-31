/**
 * Textes des infobulles d'aide affichées à côté du titre de chaque module :
 * le principe comptable, expliqué à un débutant, et l'origine des données.
 */
type Aide = { principe: string; source: string };

export const aides = {
    'tableau-de-bord': {
        principe:
            "Une vue d'ensemble de la santé de l'organisation : ce qu'elle a gagné, dépensé et ce qu'elle possède en trésorerie. On y repère une anomalie avant d'aller chercher le détail.",
        source: 'Tout est calculé à partir des écritures comptables. Rien ne se saisit ici.',
    },
    'journaux-saisie': {
        principe:
            "Chaque opération s'enregistre dans un journal (achats, ventes, banque, caisse, opérations diverses) et dans un mois. Ce tableau croise les deux : il montre où en est la saisie et sert de porte d'entrée, comme dans la plupart des logiciels comptables.",
        source: "Le nombre d'écritures saisies dans chaque journal pour chaque mois de l'exercice, brouillard compris. Le cadenas signale un mois verrouillé dans la gestion des exercices.",
    },
    ecritures: {
        principe:
            "Une écriture traduit un événement (achat, vente, paiement) en comptabilité. Elle a au moins deux lignes et le total des débits égale toujours le total des crédits : c'est la partie double. Tant qu'elle est au brouillard, elle se corrige ; une fois validée, elle est définitive et ne se corrige que par contre-passation.",
        source: "Ce que vous saisissez, ou ce que d'autres modules préparent au brouillard : factures, pièces lues, relevés, modèles, liquidation de TVA, clôture.",
    },
    ventes: {
        principe:
            "Un devis propose un prix, une facture le réclame. Émettre une facture crée une créance sur le client (compte 411), un produit (classe 7) et de la TVA à reverser à l'État.",
        source: "Les devis et factures que vous rédigez ici. À l'émission, l'écriture de vente est générée dans le journal des ventes.",
    },
    pieces: {
        principe:
            "Toute écriture doit s'appuyer sur une pièce justificative : facture, reçu, relevé. Cette liste est la corbeille des pièces reçues qui attendent d'être comptabilisées.",
        source: "Les pièces déposées par vous ou par vos clients depuis leur espace, tant qu'aucune écriture ne leur est rattachée.",
    },
    'saisie-piece': {
        principe:
            "L'application lit la pièce (texte du PDF ou reconnaissance de caractères sur une photo) et propose une écriture. C'est une proposition : vous restez responsable de la vérifier.",
        source: "Le fichier que vous déposez. Rien n'est enregistré avant que vous ayez validé la proposition.",
    },
    'grand-livre': {
        principe:
            "Le grand livre reprend toutes les écritures, classées compte par compte. Il répond à la question « que s'est-il passé sur ce compte ? » et donne son solde : débits moins crédits.",
        source: "Les lignes des écritures validées de la période choisie (et celles du brouillard si vous cochez l'option).",
    },
    balance: {
        principe:
            "La balance liste tous les comptes avec leurs totaux débit et crédit et leur solde. Le total des débits doit égaler celui des crédits : c'est le premier contrôle avant d'établir les états financiers.",
        source: "La somme des lignes d'écritures de chaque compte sur la période. C'est un résumé du grand livre.",
    },
    'recettes-depenses': {
        principe:
            "La vue la plus simple : l'argent entré et l'argent sorti. C'est l'état du système minimal de trésorerie, prévu pour les très petites entités. Recettes moins dépenses égale toujours la variation de la trésorerie.",
        source: 'Les écritures validées qui mouvementent la banque ou la caisse (classe 5), classées selon le compte de contrepartie.',
    },
    lettrage: {
        principe:
            "Interroger un compte, c'est afficher tous ses mouvements et son solde. Lettrer, c'est relier une facture à son règlement en leur donnant la même lettre : ce qui n'est pas lettré reste dû, c'est ainsi qu'on sait qui doit encore payer.",
        source: 'Les lignes validées du compte choisi, tous exercices confondus. Seuls les comptes déclarés lettrables dans le plan comptable (clients, fournisseurs…) se lettrent ; les lignes choisies doivent alors se solder : débits égaux aux crédits.',
    },
    'balance-agee': {
        principe:
            "Elle classe ce que les clients vous doivent, ou ce que vous devez aux fournisseurs, selon l'ancienneté. Plus une créance est vieille, plus le risque de ne pas être payé est grand.",
        source: "Les lignes validées non lettrées des comptes clients (41) ou fournisseurs (40) à la date d'arrêté, comptées depuis la date de la pièce.",
    },
    relance: {
        principe:
            "Relancer, c'est rappeler à un client les factures échues. Une relance régulière raccourcit les délais de paiement et protège la trésorerie.",
        source: "Les factures non lettrées de ce tiers à la date d'arrêté.",
    },
    'mobile-money': {
        principe:
            'Un compte mobile money se tient comme une banque : chaque opération du relevé doit se retrouver en comptabilité, avec sa contrepartie (vente, achat, frais).',
        source: "Le relevé exporté par l'opérateur, que vous importez. Les écritures sont créées au brouillard, à vérifier puis valider.",
    },
    rapprochement: {
        principe:
            "On compare le relevé de la banque avec le compte banque de la comptabilité. Les écarts s'expliquent : chèque pas encore encaissé, frais pas encore saisis. Un rapprochement juste prouve que le solde comptable est fiable.",
        source: "Le relevé bancaire que vous importez, d'un côté ; les lignes d'écritures du compte de banque, de l'autre.",
    },
    tresorerie: {
        principe:
            "Prévoir la trésorerie, c'est estimer l'argent disponible dans les mois à venir pour anticiper un manque. Une entreprise peut être rentable et manquer de trésorerie.",
        source: 'Le solde actuel de la banque et de la caisse (classe 5), les factures clients et fournisseurs non lettrées, et les abonnements (modèles récurrents) pas encore générés.',
    },
    budget: {
        principe:
            "Le budget est ce que l'on prévoit de dépenser et de gagner. Le comparer au réalisé montre les écarts et permet de corriger en cours d'année.",
        source: 'Le prévu est ce que vous saisissez ici, par compte et par mois. Le réalisé vient des écritures comptables.',
    },
    tva: {
        principe:
            "L'entreprise collecte la TVA sur ses ventes pour le compte de l'État et récupère celle payée sur ses achats. Chaque mois, elle reverse la différence ; si elle a payé plus qu'elle n'a collecté, elle garde un crédit à reporter.",
        source: 'Les écritures validées du mois : TVA facturée (comptes 443), TVA récupérable (comptes 445) et crédit antérieur (4449).',
    },
    declarations: {
        principe:
            "Chaque mois, l'entreprise déclare et paie ses impôts : TVA, retenues à la source, acompte d'impôt sur les bénéfices. Cette page prépare les montants à recopier sur la plateforme de la DGI.",
        source: "Les écritures validées du mois et les taux paramétrés (à confirmer). Rien n'est déposé ni comptabilisé ici.",
    },
    immobilisations: {
        principe:
            "Une immobilisation est un bien gardé plusieurs années : ordinateur, véhicule, logiciel. Son coût n'est pas une charge de l'année d'achat : il est réparti sur sa durée d'utilisation, c'est l'amortissement.",
        source: "Le registre des biens que vous tenez ici (valeur, date, durée). Le plan d'amortissement en est calculé et les dotations en découlent.",
    },
    etats: {
        principe:
            "Les états financiers résument l'année. Le bilan montre ce que l'organisation possède (actif) et ce qu'elle doit (passif) à une date. Le compte de résultat montre les produits et les charges de la période, donc le bénéfice ou la perte. Le tableau des flux explique la variation de la trésorerie.",
        source: 'Les soldes des comptes, issus des écritures, regroupés en rubriques par la table de passage du référentiel (SYSCOHADA ou SYCEBNL).',
    },
    notes: {
        principe:
            'Les notes annexes complètent le bilan et le compte de résultat : elles détaillent les chiffres et expliquent les méthodes comptables retenues.',
        source: 'Les tableaux sont calculés à partir des écritures ; les commentaires sont ceux que vous rédigez.',
    },
    projets: {
        principe:
            "Un projet financé par un bailleur a son propre budget. On suit ce qui a été dépensé sur chaque ligne budgétaire pour rendre compte de l'utilisation des fonds.",
        source: "Le budget que vous saisissez par projet, et les lignes d'écritures imputées au projet lors de la saisie.",
    },
    'plans-analytiques': {
        principe:
            "La comptabilité générale dit ce qui a été dépensé (le compte). La comptabilité analytique dit pour quoi ou pour qui : un service, une agence, une activité. Un plan analytique est une façon de découper l'organisation, ses sections sont les cases de ce découpage. C'est l'équivalent des plans et sections analytiques de Sage.",
        source: 'Les plans et les sections que vous créez ici. Ils sont ensuite proposés à la saisie sur les comptes de charges et de produits.',
    },
    'balance-analytique': {
        principe:
            'La balance analytique reprend les charges (débit) et les produits (crédit) de la période, section par section. Elle montre ce que coûte et ce que rapporte chaque service, agence ou activité. Le « non ventilé » est ce qui figure en comptabilité générale sans avoir été affecté à une section : le total reste donc égal à celui des classes 6 à 8 de la balance générale.',
        source: "La ventilation choisie sur chaque ligne d'écriture, à la saisie ou après coup depuis la fiche de l'écriture. Seules les écritures validées comptent, sauf si le brouillard est inclus.",
    },
    journaux: {
        principe:
            "Un journal regroupe les écritures de même nature : achats, ventes, banque, caisse, opérations diverses. Chaque écriture validée y reçoit un numéro qui se suit, sans trou, ce qui garantit qu'aucune n'a été retirée.",
        source: "Les journaux créés par défaut avec l'organisation et ceux que vous ajoutez.",
    },
    'plan-comptable': {
        principe:
            'Le plan comptable est la liste des comptes. Le premier chiffre donne la classe : 1 capitaux, 2 immobilisations, 3 stocks, 4 tiers, 5 trésorerie, 6 charges, 7 produits. Les classes 1 à 5 forment le bilan, les classes 6 et 7 le résultat.',
        source: "Le plan officiel du référentiel choisi pour l'organisation, que vous détaillez avec vos propres sous-comptes.",
    },
    tiers: {
        principe:
            "Un tiers est une personne ou une entreprise avec qui l'organisation a une dette ou une créance : client, fournisseur, salarié. Chacun est rattaché à un compte collectif (411 pour les clients, 401 pour les fournisseurs), ce qui permet de suivre son solde.",
        source: 'Les fiches que vous créez ici.',
    },
    exercices: {
        principe:
            "L'exercice est la période, en général douze mois, sur laquelle on mesure le résultat. Il est découpé en mois que l'on peut verrouiller une fois contrôlés. À la fin, on le clôture : plus rien ne s'y modifie.",
        source: 'Les exercices que vous créez ; leurs périodes mensuelles sont générées automatiquement.',
    },
    cloture: {
        principe:
            "Clôturer fige l'exercice. Les soldes du bilan (classes 1 à 5) sont reportés au premier jour de l'exercice suivant : ce sont les à-nouveaux. Les charges et produits repartent de zéro et leur différence devient le résultat net. Son affectation (réserves, dividendes, report) se décide ensuite.",
        source: "Les écritures validées de l'exercice. Les contrôles affichés doivent être levés avant de clôturer.",
    },
    imports: {
        principe:
            "Reprendre des données existantes évite de tout ressaisir quand on change d'outil. Un aperçu permet de contrôler le fichier avant tout enregistrement.",
        source: 'Votre fichier Excel ou CSV exporté par un autre logiciel : plan, tiers, balance, écritures (FEC compris) ou registre des immobilisations.',
    },
    organisations: {
        principe:
            'Chaque organisation (entreprise, association, projet) a sa propre comptabilité, étanche : ses comptes, ses journaux, ses exercices. Son référentiel détermine le plan de comptes et la forme des états financiers.',
        source: 'Les organisations dont vous êtes membre, avec le rôle qui vous y est donné.',
    },
    depot: {
        principe:
            "Votre comptable a besoin d'une pièce justificative pour chaque opération. Envoyez-les au fil de l'eau plutôt qu'en fin d'année : la comptabilité reste à jour.",
        source: 'Les photos et fichiers que vous envoyez depuis cet espace. Votre comptable les reçoit dans ses pièces à traiter.',
    },
    audit: {
        principe:
            "Une comptabilité doit pouvoir prouver qui a fait quoi et quand. La piste d'audit conserve cette trace et ne se modifie pas : c'est ce qui rend les comptes vérifiables.",
        source: 'Enregistrée automatiquement à chaque saisie, validation, modification, contre-passation ou import.',
    },
    'acces-clients': {
        principe:
            "Un accès client permet à une personne de déposer ses pièces sans jamais voir la comptabilité. C'est le partage des rôles : le client fournit les justificatifs, le comptable enregistre.",
        source: 'Les comptes clients que vous créez ici pour cette organisation.',
    },
    modeles: {
        principe:
            "Beaucoup d'écritures se répètent à l'identique : loyer, salaires, électricité. Un modèle évite de les ressaisir et réduit les erreurs. Un abonnement les prépare automatiquement à chaque période.",
        source: 'Les modèles que vous créez. Les écritures générées arrivent au brouillard, à vérifier puis valider.',
    },
    dossiers: {
        principe:
            'Pour qui suit plusieurs organisations, un cabinet par exemple, cette vue montre où le travail est en retard : saisie, brouillards à valider, échéances fiscales, rapprochements.',
        source: 'Des indicateurs calculés sur les écritures et les relevés de chacune de vos organisations.',
    },
} satisfies Record<string, Aide>;

export type AideCle = keyof typeof aides;
