<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Button from '@/components/ui/button/Button.vue';
import { contacts, messages, overview, templates } from '@/routes/whatsapp';

defineProps<{
    title: string;
    description: string;
    section: 'Overview' | 'Messages' | 'Contacts' | 'Templates';
}>();

const sections = [
    { label: 'Overview', href: overview() },
    { label: 'Messages', href: messages() },
    { label: 'Contacts', href: contacts() },
    { label: 'Templates', href: templates() },
];
</script>

<template>
    <Head :title="`${title} · WhatsApp`" />
    <div
        class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-8 sm:py-8"
    >
        <header>
            <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">
                {{ title }}
            </h1>
            <p class="mt-2 text-sm text-muted-foreground">{{ description }}</p>
        </header>
        <nav aria-label="WhatsApp" class="flex flex-wrap gap-1 border-b pb-3">
            <Button
                v-for="item in sections"
                :key="item.label"
                :variant="section === item.label ? 'secondary' : 'ghost'"
                as-child
            >
                <Link
                    :href="item.href"
                    :aria-current="section === item.label ? 'page' : undefined"
                >
                    {{ item.label }}
                </Link>
            </Button>
        </nav>
        <slot />
    </div>
</template>
