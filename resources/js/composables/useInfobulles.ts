import type { Ref } from 'vue';
import { onMounted, ref } from 'vue';

const CLE = 'infobulles';

// Préférence partagée par toutes les pages, mémorisée sur l'appareil.
const actives = ref(true);

export function useInfobulles(): {
    actives: Ref<boolean>;
    activer: (valeur: boolean) => void;
} {
    // Lu après le montage : le rendu serveur ne connaît pas la préférence.
    onMounted(() => {
        actives.value = localStorage.getItem(CLE) !== '0';
    });

    function activer(valeur: boolean) {
        actives.value = valeur;
        localStorage.setItem(CLE, valeur ? '1' : '0');
    }

    return { actives, activer };
}
