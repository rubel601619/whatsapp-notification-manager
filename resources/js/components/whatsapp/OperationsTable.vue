<script setup lang="ts">
defineProps<{
    columns: string[];
    caption: string;
    empty: boolean;
    emptyLabel: string;
}>();
</script>

<template>
    <div class="overflow-x-auto rounded-xl border border-border">
        <table class="w-full text-left text-sm whitespace-nowrap">
            <caption class="sr-only">
                {{ caption }}
            </caption>
            <thead class="border-b bg-muted/50 text-xs text-muted-foreground">
                <tr>
                    <th
                        v-for="column in columns"
                        :key="column"
                        scope="col"
                        class="px-4 py-3 font-medium"
                    >
                        {{ column }}
                    </th>
                </tr>
            </thead>
            <tbody class="divide-y [&_td]:px-4 [&_td]:py-3">
                <tr v-if="empty">
                    <td
                        :colspan="columns.length"
                        class="text-center whitespace-normal text-muted-foreground"
                    >
                        {{ emptyLabel }}
                    </td>
                </tr>
                <slot v-else />
            </tbody>
        </table>
    </div>
</template>
