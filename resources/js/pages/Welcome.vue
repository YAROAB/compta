<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BookOpenCheck, Building2, Smartphone } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const atouts = [
    {
        icon: BookOpenCheck,
        titre: 'Conforme OHADA',
        texte: 'SYSCOHADA révisé pour les entreprises, SYCEBNL pour les associations et ONG.',
    },
    {
        icon: Building2,
        titre: 'Plusieurs organisations',
        texte: 'Un cabinet ou un comptable gère toutes ses entités dans un seul compte.',
    },
    {
        icon: Smartphone,
        titre: 'Pensé pour le mobile',
        texte: 'Saisie rapide sur téléphone, installable comme une application.',
    },
];
</script>

<template>
    <Head title="Bienvenue" />

    <div class="flex min-h-svh flex-col bg-background text-foreground">
        <header class="flex items-center justify-between gap-4 p-4 sm:px-8">
            <div class="flex items-center gap-2 font-semibold">
                <AppLogoIcon class="size-7" />
                <span>{{ $page.props.name }}</span>
            </div>
            <nav class="flex gap-2">
                <Button v-if="$page.props.auth.user" as-child size="sm">
                    <Link :href="dashboard()">Tableau de bord</Link>
                </Button>
                <template v-else>
                    <Button as-child size="sm" variant="ghost">
                        <Link :href="login()">Se connecter</Link>
                    </Button>
                    <Button as-child size="sm">
                        <Link :href="register()">Créer un compte</Link>
                    </Button>
                </template>
            </nav>
        </header>

        <main
            class="mx-auto flex w-full max-w-4xl flex-1 flex-col justify-center gap-10 p-4 sm:p-8"
        >
            <section class="space-y-4">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    La comptabilité OHADA, simple et accessible partout.
                </h1>
                <p class="max-w-2xl text-muted-foreground">
                    Plan comptable, journaux, grand livre, balance, états
                    financiers et TVA, pour les entreprises, les associations,
                    les ONG et les projets de développement au Niger.
                </p>
            </section>

            <section class="grid gap-4 sm:grid-cols-3">
                <article
                    v-for="a in atouts"
                    :key="a.titre"
                    class="rounded-xl border p-4"
                >
                    <component :is="a.icon" class="mb-3 size-6 text-primary" />
                    <h2 class="font-medium">{{ a.titre }}</h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        {{ a.texte }}
                    </p>
                </article>
            </section>
        </main>
    </div>
</template>
