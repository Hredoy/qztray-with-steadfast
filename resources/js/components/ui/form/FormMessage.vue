<script setup lang="ts">
import { inject } from 'vue';
import { formItemKey } from './context';

const item = inject(formItemKey)!;
</script>

<template>
    <p v-if="item.error()" :id="`${item.id}-msg`" role="alert" class="text-destructive text-sm">{{ item.error() }}</p>
</template>
