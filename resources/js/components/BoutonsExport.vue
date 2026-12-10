<script setup lang="ts">
import { FileSpreadsheet, FileText } from '@lucide/vue';
import { Button } from '@/components/ui/button';

/**
 * Téléchargement d'un état en Excel (.xlsx) et en PDF, avec l'en-tête de
 * l'organisation. Masqué à l'impression.
 */
defineProps<{
    excel: string;
    pdf: string;
}>();
</script>

<template>
    <div class="flex gap-2 print:hidden">
        <Button as-child variant="outline" size="sm">
            <a :href="excel" download><FileSpreadsheet />Excel</a>
        </Button>
        <Button as-child variant="outline" size="sm">
            <a :href="pdf" download><FileText />PDF</a>
        </Button>
    </div>
</template>
