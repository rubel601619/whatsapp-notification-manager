<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Button from '@/components/ui/button/Button.vue';

defineProps<{
    previous: string | null;
    next: string | null;
    page: number;
}>();
</script>

<template>
    <nav
        v-if="previous || next"
        aria-label="Pagination"
        class="flex flex-wrap items-center justify-end gap-2"
    >
        <span class="mr-1 text-sm text-muted-foreground">Page {{ page }}</span>
        <Button v-if="previous" variant="outline" size="sm" as-child>
            <Link :href="previous" preserve-scroll>Previous</Link>
        </Button>
        <Button v-if="next" variant="outline" size="sm" as-child>
            <Link :href="next" preserve-scroll>Next</Link>
        </Button>
    </nav>
</template>
