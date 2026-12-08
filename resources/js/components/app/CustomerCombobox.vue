<script setup lang="ts">
import { Check, ChevronsUpDown } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';

type Customer = { id: number; name: string; phone?: string | null };

const props = defineProps<{ modelValue: number | null; customers: Customer[]; walkInLabel: string; searchPlaceholder?: string; emptyText?: string; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [id: number | null]; change: [id: number | null] }>();

const open = ref(false);
const selected = computed(() => props.customers.find((c) => c.id === props.modelValue));
const label = (c: Customer) => (c.phone ? `${c.name} - ${c.phone}` : c.name);

function choose(id: number | null) {
    emit('update:modelValue', id);
    emit('change', id);
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button type="button" role="combobox" :aria-expanded="open" :disabled="disabled" class="flex disabled:cursor-not-allowed disabled:opacity-60 w-full items-center justify-between rounded-lg border bg-background p-2 text-left text-foreground">
                <span class="truncate">{{ selected ? label(selected) : walkInLabel }}</span>
                <ChevronsUpDown class="ml-2 size-4 shrink-0 opacity-50" />
            </button>
        </PopoverTrigger>
        <PopoverContent class="w-(--reka-popover-trigger-width) p-0" align="start">
            <Command>
                <CommandInput :placeholder="searchPlaceholder ?? 'Search name or phone...'" />
                <CommandList>
                    <CommandEmpty>{{ emptyText ?? 'No customer found.' }}</CommandEmpty>
                    <CommandGroup>
                        <CommandItem :value="'walkin'" :label="walkInLabel" @select="choose(null)">
                            <Check class="size-4" :class="modelValue === null ? 'opacity-100' : 'opacity-0'" />
                            {{ walkInLabel }}
                        </CommandItem>
                        <CommandItem v-for="c in customers" :key="c.id" :value="c.id" :label="label(c)" @select="choose(c.id)">
                            <Check class="size-4" :class="modelValue === c.id ? 'opacity-100' : 'opacity-0'" />
                            <span class="truncate">{{ label(c) }}</span>
                        </CommandItem>
                    </CommandGroup>
                </CommandList>
            </Command>
        </PopoverContent>
    </Popover>
</template>
