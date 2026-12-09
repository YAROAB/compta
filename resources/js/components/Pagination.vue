<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';

defineProps<{
    page: {
        current_page: number;
        last_page: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
}>();
</script>

<template>
    <div
        v-if="page.last_page > 1"
        class="flex items-center justify-between text-sm"
    >
        <Button
            as-child
            variant="outline"
            size="sm"
            :disabled="!page.prev_page_url"
        >
            <Link
                v-if="page.prev_page_url"
                :href="page.prev_page_url"
                preserve-scroll
            >
                Précédent
            </Link>
            <span v-else>Précédent</span>
        </Button>
        <span class="text-muted-foreground">
            Page {{ page.current_page }} sur {{ page.last_page }}
        </span>
        <Button
            as-child
            variant="outline"
            size="sm"
            :disabled="!page.next_page_url"
        >
            <Link
                v-if="page.next_page_url"
                :href="page.next_page_url"
                preserve-scroll
            >
                Suivant
            </Link>
            <span v-else>Suivant</span>
        </Button>
    </div>
</template>
