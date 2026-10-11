<script setup lang="ts">
import axios from 'axios';
import { ScanBarcode, Wand2 } from 'lucide-vue-next';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BarcodeScanner from '@/components/BarcodeScanner.vue';
import { Input } from '@/components/ui/input';

const model = defineModel<string | null>({ default: '' });
const props = defineProps<{ placeholder?: string; disabled?: boolean; id?: string; generate?: 'ean13' | 'sku' }>();
const emit = defineEmits<{ scanned: [code: string]; enter: [code: string] }>();

const { t } = useI18n();
const open = ref(false);

async function generateCode() {
    const { data } = await axios.get(route('products.barcodes.generate'), { params: { type: props.generate } });
    model.value = data.code;
}

function onScan(code: string) {
    model.value = code;
    open.value = false;
    emit('scanned', code);
}
</script>

<template>
    <div class="relative">
        <Input
            :id="id"
            v-model="model"
            :placeholder="placeholder ?? t('common.barcode.placeholder')"
            :disabled="disabled"
            autocomplete="off"
            :class="generate ? 'pr-20' : 'pr-11'"
            @keydown.enter.prevent="emit('enter', model ?? '')"
        />
        <button
            v-if="generate"
            type="button"
            data-generate
            class="absolute inset-y-0 right-11 flex w-9 items-center justify-center text-muted-foreground hover:text-foreground"
            :aria-label="t('common.barcode.generate')"
            :title="t('common.barcode.generate')"
            :disabled="disabled"
            @click="generateCode"
        >
            <Wand2 class="size-4" />
        </button>
        <button
            type="button"
            class="absolute inset-y-0 right-0 flex w-11 items-center justify-center text-muted-foreground hover:text-foreground"
            :aria-label="t('common.barcode.scan')"
            :disabled="disabled"
            @click="open = true"
        >
            <ScanBarcode class="size-5" />
        </button>
        <BarcodeScanner :is-open="open" @scanned="onScan" @close="open = false" />
    </div>
</template>
