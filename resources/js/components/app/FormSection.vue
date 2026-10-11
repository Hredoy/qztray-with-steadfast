<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <section class="grid gap-4 py-6 md:grid-cols-3 md:gap-8">
        <div>
            <h2 class="text-sm leading-snug font-semibold">{{ title }}</h2>
            <p v-if="description" class="text-muted-foreground mt-1 text-sm leading-relaxed">{{ description }}</p>
        </div>
        <div class="grid gap-4 md:col-span-2"><slot /></div>
    </section>
</template>
