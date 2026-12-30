<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { computed, ref, watch } from "vue";
import { useI18n } from "vue-i18n";
import ProductSelect, { type LookupVariant } from "@/components/ProductSelect.vue";

const { t } = useI18n();
const props = defineProps<{
    form: any;
    customers: any[];
}>();

interface Line extends LookupVariant { qty: number; unit: number }
const lines = ref<Line[]>([]);

function addLine(v: LookupVariant) {
    const hit = lines.value.find((l) => l.variant_id === v.variant_id);
    if (hit) hit.qty++;
    else lines.value.push({ ...v, qty: 1, unit: v.price });
}

// cart -> product_list text (the stored field stays free text)
watch(lines, (ls) => {
    if (!ls.length) return;
    const text = ls.map((l) => `${l.variant_name ? `${l.name} (${l.variant_name})` : l.name} × ${l.qty} = ৳${l.qty * l.unit}`);
    text.push('', `মোট: ৳${ls.reduce((s, l) => s + l.qty * l.unit, 0)}`);
    props.form.product_list = text.join('\n');
}, { deep: true });

const total = computed(() => Number(props.form.paid || 0) + Number(props.form.due || 0));

function selectedCustomer() {
    return props.customers.find((customer) => Number(customer.id) === Number(props.form.customer_id));
}

watch(
    () => props.form.customer_id,
    () => {
        const customer = selectedCustomer();
        if (!customer) return;

        props.form.name = props.form.name || customer.name;
        props.form.phone = props.form.phone || customer.phone;
        props.form.address = props.form.address || customer.addresses?.[0]?.address || "";
    }
);
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">Customer</label>
            <select v-model="form.customer_id" class="w-full rounded-lg border bg-background p-2 text-foreground">
                <option value="">Find or create by phone</option>
                <option v-for="customer in customers" :key="customer.id" :value="customer.id">
                    {{ customer.name }} - {{ customer.phone }}
                </option>
            </select>
            <div v-if="form.errors.customer_id" class="mt-1 text-sm text-red-600">{{ form.errors.customer_id }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Name</label>
            <input v-model="form.name" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Phone</label>
            <input v-model="form.phone" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.phone" class="mt-1 text-sm text-red-600">{{ form.errors.phone }}</div>
        </div>

        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">Address</label>
            <input v-model="form.address" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.address" class="mt-1 text-sm text-red-600">{{ form.errors.address }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Thana</label>
            <input v-model="form.thana" maxlength="100" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.thana" class="mt-1 text-sm text-red-600">{{ form.errors.thana }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">District</label>
            <input v-model="form.district" maxlength="100" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.district" class="mt-1 text-sm text-red-600">{{ form.errors.district }}</div>
        </div>

        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">Product List</label>
            <ProductSelect mode="sale" allow-preorder @select="addLine" />
            <div v-for="(l, i) in lines" :key="l.variant_id" class="mt-2 flex items-center gap-2 text-sm">
                <ProductThumb :variant="l.variant_id" :size="32" />
                <span class="flex-1 truncate">{{ l.name }}<template v-if="l.variant_name"> ({{ l.variant_name }})</template></span>
                <input v-model.number="l.unit" type="number" min="0" class="w-20 rounded border p-1 text-right" />
                <input v-model.number="l.qty" type="number" min="1" class="w-16 rounded border p-1 text-center" />
                <button type="button" class="text-red-500" :aria-label="t('common.actions.remove')" @click="lines.splice(i, 1)">×</button>
            </div>
            <textarea v-model="form.product_list" rows="4" class="mt-2 w-full rounded-lg border p-2 text-sm" :placeholder="t('common.productSelect.manual')" />
            <div v-if="form.errors.product_list" class="mt-1 text-sm text-red-600">{{ form.errors.product_list }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Paid</label>
            <input v-model="form.paid" type="number" min="0" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.paid" class="mt-1 text-sm text-red-600">{{ form.errors.paid }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">Due</label>
            <input v-model="form.due" type="number" min="0" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.due" class="mt-1 text-sm text-red-600">{{ form.errors.due }}</div>
        </div>

        <div class="md:col-span-2 rounded-lg border p-3 text-sm">
            <span class="font-medium">Total:</span> {{ total.toFixed(2) }}
        </div>
    </div>
</template>
