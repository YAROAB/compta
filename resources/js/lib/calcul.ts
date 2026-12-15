/**
 * Petit calcul saisi dans une case de montant : « 100000*1,19 »,
 * « 45000+12500 », « (2500+700)*3 », « 100000*19% ». Aucune exécution de
 * code : l'expression est lue caractère par caractère.
 */

/** Vrai si la saisie contient une opération, et pas seulement un nombre. */
export function estCalcul(saisie: string): boolean {
    return /[+*/x×÷()%]|.-/i.test(saisie.trim());
}

/**
 * Résultat en centimes, arrondi au centime, ou null si l'expression est
 * incomplète, illisible ou négative.
 */
export function calculer(saisie: string): number | null {
    const texte = saisie
        .replace(/[\s  ]/g, '')
        .replace(/[x×]/gi, '*')
        .replace(/÷/g, '/')
        .replace(/,/g, '.');
    let position = 0;

    const nombre = (): number | null => {
        const trouve = /^\d+(\.\d+)?/.exec(texte.slice(position));

        if (!trouve) {
            return null;
        }

        position += trouve[0].length;

        return Number(trouve[0]);
    };

    // facteur : nombre, parenthèse ou signe, suivi d'un éventuel « % ».
    const facteur = (): number | null => {
        let valeur: number | null;

        if (texte[position] === '-') {
            position++;
            const suite = facteur();
            valeur = suite === null ? null : -suite;
        } else if (texte[position] === '(') {
            position++;
            valeur = somme();

            if (texte[position] !== ')') {
                return null;
            }

            position++;
        } else {
            valeur = nombre();
        }

        while (valeur !== null && texte[position] === '%') {
            position++;
            valeur /= 100;
        }

        return valeur;
    };

    const produit = (): number | null => {
        let valeur = facteur();

        while (valeur !== null && /[*/]/.test(texte[position] ?? '')) {
            const operateur = texte[position++];
            const droite = facteur();

            if (droite === null || (operateur === '/' && droite === 0)) {
                return null;
            }

            valeur = operateur === '*' ? valeur * droite : valeur / droite;
        }

        return valeur;
    };

    function somme(): number | null {
        let valeur = produit();

        while (valeur !== null && /[+-]/.test(texte[position] ?? '')) {
            const operateur = texte[position++];
            const droite = produit();

            if (droite === null) {
                return null;
            }

            valeur = operateur === '+' ? valeur + droite : valeur - droite;
        }

        return valeur;
    }

    const resultat = somme();

    if (
        resultat === null ||
        position !== texte.length ||
        !Number.isFinite(resultat) ||
        resultat < 0
    ) {
        return null;
    }

    return Math.round(resultat * 100);
}
