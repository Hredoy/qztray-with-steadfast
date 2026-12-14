<script setup lang="ts">
import { computed } from "vue";
import { useI18n } from "vue-i18n";

// The one visual both invoice pages share: where the order is, and what the courier last said.
const props = defineProps<{
    state: string; // confirmed | fulfilling | shipped | delivered | returned | cancelled | pre-order states
    pickup?: boolean;
    tracking?: string | null;
    large?: boolean;
}>();

const { t } = useI18n();

const steps = computed(() => (props.pickup ? ["confirmed", "fulfilling", "delivered"] : ["confirmed", "fulfilling", "shipped", "delivered"]));
const stopped = computed(() => ["returned", "cancelled"].includes(props.state));
// Pre-order states have no dot of their own: they sit at "confirmed".
const at = computed(() => Math.max(0, steps.value.indexOf(props.state)));
const label = (s: string) => (s === "delivered" && props.pickup ? t("fulfillment.show.stepPickedUp") : t(`fulfillment.status.${s}`));
// Courier statuses arrive as "order.paid", "in_transit", "In Transit": show them all as words.
const words = computed(() => (props.tracking ?? "").replace(/^order\./, "").replace(/[._-]+/g, " ").replace(/^./, (c) => c.toUpperCase()));
</script>

<template>
    <div :class="large ? 'w-full' : 'w-40'">
        <div role="img" :aria-label="label(state)" class="flex items-center">
            <template v-for="(s, i) in steps" :key="s">
                <span v-if="i" :class="['flex-1 rounded', large ? 'h-1' : 'h-0.5', !stopped && i <= at ? 'bg-primary' : 'bg-border']" />
                <span
                    :class="[
                        'shrink-0 rounded-full border-2',
                        large ? 'size-4' : 'size-2.5',
                        stopped ? 'border-destructive/50 bg-destructive/20' : i <= at ? 'border-primary bg-primary' : 'border-border bg-card',
                        !stopped && i === at && state !== 'delivered' ? 'ring-4 ring-primary/20' : '',
                    ]"
                />
            </template>
        </div>
        <div v-if="large" class="mt-2 flex justify-between text-xs text-muted-foreground">
            <span v-for="(s, i) in steps" :key="s" :class="!stopped && i === at ? 'font-semibold text-foreground' : ''">{{ label(s) }}</span>
        </div>
        <p :class="['mt-1.5 truncate text-xs', stopped ? 'text-destructive' : 'text-foreground']">
            <span class="font-medium">{{ label(state) }}</span>
            <span v-if="words && words.toLowerCase() !== state" class="text-muted-foreground">, {{ words }}</span>
        </p>
    </div>
</template>
