<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Search } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { useCommandPalette } from '@/composables/useCommandPalette';
import { visibleNavGroups } from '@/navigation/nav';

const { t } = useI18n();
const page = usePage();
const { open, toggle } = useCommandPalette();

const query = ref('');
const active = ref(0);
const inputRef = ref<HTMLInputElement | null>(null);

const entries = computed(() =>
    visibleNavGroups(page.props.flags).flatMap((g) =>
        g.items.map((i) => ({
            href: i.href,
            label: t(i.labelKey),
            group: t(g.labelKey),
        })),
    ),
);

const results = computed(() => {
    const q = query.value.trim().toLowerCase();

    return q
        ? entries.value.filter((e) =>
              `${e.label} ${e.group}`.toLowerCase().includes(q),
          )
        : entries.value;
});

watch([query, open], () => {
    active.value = 0;
});

watch(open, async (isOpen) => {
    if (isOpen) {
        query.value = '';
        await nextTick();
        inputRef.value?.focus();
    }
});

function go(index: number) {
    const target = results.value[index];

    if (!target) {
        return;
    }

    open.value = false;
    router.visit(target.href);
}

function onInputKey(e: KeyboardEvent) {
    if (e.isComposing || e.keyCode === 229) {
        return;
    }

    const n = results.value.length;

    if (e.key === 'ArrowDown') {
        e.preventDefault();
        active.value = n ? (active.value + 1) % n : 0;
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        active.value = n ? (active.value - 1 + n) % n : 0;
    } else if (e.key === 'Enter') {
        e.preventDefault();
        go(active.value);
    }
}

function onGlobalKey(e: KeyboardEvent) {
    if ((e.metaKey || e.ctrlKey) && e.key?.toLowerCase() === 'k') {
        e.preventDefault();
        toggle();
    }
}

onMounted(() => window.addEventListener('keydown', onGlobalKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onGlobalKey));
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            :show-close-button="false"
            class="top-[20%] translate-y-0 gap-0 p-0 pb-[env(safe-area-inset-bottom)] sm:max-w-lg"
        >
            <DialogTitle class="sr-only">{{ t('common.palette.title') }}</DialogTitle>
            <DialogDescription class="sr-only">
                {{ t('common.palette.description') }}
            </DialogDescription>
            <div class="flex items-center gap-2 border-b px-3">
                <Search class="size-4 shrink-0 opacity-60" aria-hidden="true" />
                <input
                    ref="inputRef"
                    v-model="query"
                    type="text"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="true"
                    aria-controls="command-palette-list"
                    :aria-activedescendant="results.length ? `cp-opt-${active}` : undefined"
                    :placeholder="t('common.palette.placeholder')"
                    class="h-11 w-full bg-transparent text-sm outline-none placeholder:text-muted-foreground"
                    @keydown="onInputKey"
                />
            </div>
            <ul
                id="command-palette-list"
                role="listbox"
                class="max-h-72 overflow-y-auto p-1"
            >
                <li
                    v-for="(r, i) in results"
                    :id="`cp-opt-${i}`"
                    :key="r.href"
                    role="option"
                    :aria-selected="i === active"
                    class="flex min-h-11 cursor-pointer items-center justify-between rounded-sm px-3 py-2 text-sm md:min-h-9"
                    :class="i === active ? 'bg-accent text-accent-foreground' : ''"
                    @mousemove="active = i"
                    @click="go(i)"
                >
                    <span>{{ r.label }}</span>
                    <span class="text-xs text-muted-foreground">{{ r.group }}</span>
                </li>
                <li
                    v-if="!results.length"
                    class="px-3 py-6 text-center text-sm text-muted-foreground"
                >
                    {{ t('common.palette.empty') }}
                </li>
            </ul>
        </DialogContent>
    </Dialog>
</template>
