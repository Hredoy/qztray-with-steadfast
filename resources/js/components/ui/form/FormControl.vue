<script setup lang="ts">
import { inject } from 'vue';
import { formItemKey } from './context';

const item = inject(formItemKey)!;
</script>

<template>
    <!-- Exposes id / aria attrs to the slotted control: <FormControl v-slot="a"><Input v-bind="a" /></FormControl> -->
    <slot :id="item.id" :aria-invalid="item.error() ? true : undefined" :aria-describedby="`${item.id}-msg`" />
</template>
