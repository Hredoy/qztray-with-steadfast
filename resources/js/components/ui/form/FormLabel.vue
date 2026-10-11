<script setup lang="ts">
import { inject } from 'vue';
import { Label } from '@/components/ui/label';
import { formItemKey } from './context';

const item = inject(formItemKey)!;
</script>

<template>
    <Label :for="item.id" :class="item.error() ? 'text-destructive' : ''"><slot /></Label>
</template>
