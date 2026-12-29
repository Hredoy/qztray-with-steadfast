<script setup lang="ts">
import { fixed } from '@/lib/img';
import { money, type Variant } from '@/lib/shop';
import { useI18n } from 'vue-i18n';

defineProps<{ variants: Variant[]; photos: { url: string; variant_id: number | null }[]; name: string }>();
const selected = defineModel<number>({ required: true });
const { t } = useI18n();
</script>

<template>
    <div v-if="variants.length > 1" class="flex flex-wrap gap-2">
        <button v-for="v in variants" :key="v.id" type="button" class="flex min-h-12 max-w-full items-center gap-2 rounded-2xl border px-3 py-1.5 text-left text-sm transition" :class="v.id === selected ? 'border-primary bg-primary/10 ring-1 ring-primary' : 'border-border hover:border-primary'" :aria-pressed="v.id === selected" @click="selected = v.id">
            <img v-if="photos.find((p) => p.variant_id === v.id)" v-bind="fixed(photos.find((p) => p.variant_id === v.id)!.url, 36)" alt="" class="size-9 shrink-0 rounded-lg object-cover" />
            <span class="min-w-0">
                <span class="block font-medium break-words">{{ v.name ?? name }}</span>
                <span class="block text-xs text-muted-foreground"><b class="text-primary">{{ money(v.price) }}</b> · {{ t(`shop.state.${v.state}`) }}</span>
            </span>
        </button>
    </div>
</template>
