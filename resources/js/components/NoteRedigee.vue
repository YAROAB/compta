<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/etats/notes';

const props = defineProps<{
    exercice: number;
    code: string;
    aide: string | null;
    contenu: string;
    peutRediger: boolean;
}>();

const edition = ref(false);
const form = useForm({ contenu: props.contenu });

function enregistrer() {
    form.put(update({ exercice: props.exercice, code: props.code }).url, {
        preserveScroll: true,
        onSuccess: () => (edition.value = false),
    });
}

function annuler() {
    form.reset();
    form.clearErrors();
    edition.value = false;
}
</script>

<template>
    <form
        v-if="edition"
        class="grid gap-2 print:hidden"
        @submit.prevent="enregistrer"
    >
        <textarea
            v-model="form.contenu"
            :aria-label="`Note ${code}`"
            :placeholder="aide ?? ''"
            rows="6"
            class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
        />
        <InputError :message="form.errors.contenu" />
        <div class="flex justify-end gap-2">
            <Button type="button" variant="ghost" size="sm" @click="annuler">
                Annuler
            </Button>
            <Button type="submit" size="sm" :disabled="form.processing">
                Enregistrer
            </Button>
        </div>
    </form>
    <template v-else>
        <p v-if="contenu" class="text-sm whitespace-pre-line">{{ contenu }}</p>
        <p v-else class="text-sm text-muted-foreground italic">
            {{ aide ?? 'Néant.' }}
        </p>
        <div v-if="peutRediger" class="flex justify-end print:hidden">
            <Button variant="outline" size="sm" @click="edition = true">
                {{ contenu ? 'Modifier' : 'Rédiger' }}
            </Button>
        </div>
    </template>
</template>
