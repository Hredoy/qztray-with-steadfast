<script setup lang="ts">
import { FileText, Film, Upload, X } from 'lucide-vue-next';
import { onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';

// Drag and drop, click or keyboard. The checks here only save a wasted upload: the server validates every file again.
const props = withDefaults(
    defineProps<{ accept: string; maxMb: number; label: string; multiple?: boolean; max?: number; disabled?: boolean; instant?: boolean; compact?: boolean }>(),
    { multiple: false, max: 8, disabled: false, instant: false, compact: false },
);
const emit = defineEmits<{ change: [files: File[]] }>();
const { t } = useI18n();

const items = ref<{ file: File; url: string | null }[]>([]);
const error = ref('');
const dragging = ref(false);

const types = props.accept.split(',').map((s) => s.trim().toLowerCase());
const allowed = (f: File) => types.some((a) => (a.startsWith('.') ? f.name.toLowerCase().endsWith(a) : f.type === a));
const hint = types.map((a) => a.split(/[./]/).pop()!.toUpperCase()).join(', ');
const size = (f: File) => (f.size < 1048576 ? `${Math.ceil(f.size / 1024)} KB` : `${(f.size / 1048576).toFixed(1)} MB`);

const release = (list: typeof items.value) => list.forEach((i) => i.url && URL.revokeObjectURL(i.url));
onBeforeUnmount(() => release(items.value));

function add(list: FileList | null | undefined) {
    if (props.disabled || !list?.length) return;
    error.value = '';
    const good = Array.from(list).filter((f) => {
        if (!allowed(f)) error.value = t('common.upload.badType', { name: f.name });
        else if (f.size > props.maxMb * 1048576) error.value = t('common.upload.tooBig', { name: f.name, mb: props.maxMb });
        else return true;
        return false;
    });
    if (!good.length) return;
    if (props.instant) return emit('change', props.multiple ? good : good.slice(0, 1));

    const fresh = good.map((file) => ({ file, url: file.type.startsWith('image/') ? URL.createObjectURL(file) : null }));
    if (!props.multiple) release(items.value);
    const next = props.multiple ? [...items.value, ...fresh] : fresh.slice(0, 1);
    if (next.length > props.max) {
        error.value = t('common.upload.tooMany', { max: props.max });
        release(next.splice(props.max));
    }
    items.value = next;
    emit('change', next.map((i) => i.file));
}
function pick(e: Event) {
    const input = e.target as HTMLInputElement;
    add(input.files);
    input.value = '';
}
function drop(e: DragEvent) {
    dragging.value = false;
    add(e.dataTransfer?.files);
}
function remove(i: number) {
    release(items.value.splice(i, 1));
    emit('change', items.value.map((x) => x.file));
}
</script>

<template>
    <div class="text-sm">
        <span class="mb-1 block font-medium" :class="compact && 'sr-only'">{{ label }}</span>
        <label
            class="focus-within:ring-ring flex cursor-pointer items-center justify-center gap-3 rounded-xl border-2 border-dashed text-center transition focus-within:ring-2"
            :class="[compact ? 'min-h-11 px-3 py-2' : 'min-h-28 flex-col p-4', dragging ? 'border-primary bg-primary/10' : 'border-input hover:border-primary/60 hover:bg-muted/50', disabled && 'pointer-events-none opacity-50']"
            @dragover.prevent="dragging = true"
            @dragleave="dragging = false"
            @drop.prevent="drop"
        >
            <input type="file" class="sr-only" :accept="accept" :multiple="multiple" :disabled="disabled" :aria-label="label" @change="pick" />
            <Upload class="text-primary shrink-0" :class="compact ? 'size-4' : 'size-7'" aria-hidden="true" />
            <span v-if="compact">{{ label }}</span>
            <span v-else>
                <span class="block">{{ t('common.upload.drop') }}</span>
                <span class="text-muted-foreground block text-xs">{{ t('common.upload.hint', { types: hint, mb: maxMb }) }}</span>
            </span>
        </label>
        <p v-if="error" class="text-destructive mt-1" role="alert">{{ error }}</p>
        <ul v-if="items.length" class="mt-2 flex flex-wrap gap-2">
            <li v-for="(item, i) in items" :key="item.file.name + i" class="bg-card flex w-full items-center gap-2 rounded-lg border p-2 sm:w-64">
                <img v-if="item.url" :src="item.url" alt="" class="size-14 shrink-0 rounded-md border object-cover" />
                <component :is="item.file.type.startsWith('video/') ? Film : FileText" v-else class="text-muted-foreground size-10 shrink-0" aria-hidden="true" />
                <span class="min-w-0 flex-1">
                    <span class="block truncate">{{ item.file.name }}</span>
                    <span class="text-muted-foreground block text-xs">{{ size(item.file) }}</span>
                </span>
                <button type="button" class="hover:bg-muted flex size-9 shrink-0 items-center justify-center rounded-md" :aria-label="t('common.upload.remove', { name: item.file.name })" @click="remove(i)">
                    <X class="size-4" aria-hidden="true" />
                </button>
            </li>
        </ul>
    </div>
</template>
