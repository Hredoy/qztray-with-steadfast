<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import {
    Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/components/ui/dialog';

const { t } = useI18n();
const open = defineModel<boolean>('open', { default: false });
withDefaults(
    defineProps<{ title: string; description?: string; confirmLabel?: string; destructive?: boolean; loading?: boolean }>(),
    { destructive: false, loading: false },
);
const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>{{ description }}</DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <Button variant="outline" class="h-11 sm:h-9" @click="open = false">{{ t('ui.confirm.cancel') }}</Button>
                <Button :variant="destructive ? 'destructive' : 'default'" :disabled="loading" class="h-11 sm:h-9" @click="emit('confirm')">
                    {{ confirmLabel ?? t('ui.confirm.confirm') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
