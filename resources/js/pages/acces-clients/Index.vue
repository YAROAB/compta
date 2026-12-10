<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { UserMinus } from '@lucide/vue';
import AccesClientController from '@/actions/App/Http/Controllers/Comptabilite/AccesClientController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/acces-clients';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Accès clients', href: index() }],
    },
});

defineProps<{
    clients: { id: number; nom: string; email: string }[];
}>();
</script>

<template>
    <Head title="Accès clients" />

    <div class="mx-auto grid w-full max-w-2xl gap-6 p-4">
        <Heading
            aide="acces-clients"
            title="Accès clients"
            description="Vos clients déposent leurs pièces depuis leur téléphone. Ils ne voient que leurs dépôts, jamais la comptabilité."
        />

        <Form
            v-bind="AccesClientController.store.form()"
            class="grid gap-4 rounded-xl border p-4"
            reset-on-success
            v-slot="{ errors, processing }"
        >
            <div class="grid gap-2">
                <Label for="nom">Nom</Label>
                <Input id="nom" name="nom" required />
                <InputError :message="errors.nom" />
            </div>
            <div class="grid gap-2">
                <Label for="email">Adresse e-mail</Label>
                <Input id="email" name="email" type="email" required />
                <InputError :message="errors.email" />
            </div>
            <div class="grid gap-2">
                <Label for="password">Mot de passe provisoire</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    autocomplete="new-password"
                />
                <p class="text-xs text-muted-foreground">
                    À transmettre au client, qui le changera dans ses
                    paramètres. Inutile s'il a déjà un compte.
                </p>
                <InputError :message="errors.password" />
            </div>
            <Button
                type="submit"
                class="w-full sm:w-auto"
                :disabled="processing"
            >
                Ouvrir l'accès
            </Button>
        </Form>

        <section class="grid gap-2">
            <h2 class="text-sm font-medium">Clients ayant accès</h2>
            <p v-if="!clients.length" class="text-sm text-muted-foreground">
                Aucun accès client pour l'instant.
            </p>
            <ul v-else class="divide-y rounded-xl border text-sm">
                <li
                    v-for="c in clients"
                    :key="c.id"
                    class="flex items-center justify-between gap-2 p-3"
                >
                    <div class="min-w-0">
                        <p class="truncate font-medium">{{ c.nom }}</p>
                        <p class="truncate text-muted-foreground">
                            {{ c.email }}
                        </p>
                    </div>
                    <Form
                        v-bind="AccesClientController.destroy.form(c.id)"
                        v-slot="{ processing }"
                    >
                        <Button
                            type="submit"
                            size="sm"
                            variant="ghost"
                            :disabled="processing"
                        >
                            <UserMinus />Retirer
                        </Button>
                    </Form>
                </li>
            </ul>
        </section>
    </div>
</template>
