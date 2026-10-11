<script setup lang="ts">
import { useI18n } from "vue-i18n";

const props = defineProps<{
    form: any;
    groups: { id: number; name: string }[];
}>();
const { t } = useI18n();

function addAddress() {
    props.form.addresses.push({ address: "" });
}

function removeAddress(index: number) {
    if (props.form.addresses.length === 1) return;
    props.form.addresses.splice(index, 1);
}
</script>

<template>
    <div class="grid gap-4 md:grid-cols-2">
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

        <div>
            <label class="mb-1 block text-sm font-medium">{{ t("customers.group") }}</label>
            <select v-model="form.customer_group_id" class="w-full rounded-lg border p-2">
                <option :value="null">{{ t("customers.noGroup") }}</option>
                <option v-for="g in groups" :key="g.id" :value="g.id">{{ g.name }}</option>
            </select>
            <div v-if="form.errors.customer_group_id" class="mt-1 text-sm text-red-600">{{ form.errors.customer_group_id }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">{{ t("customers.type") }}</label>
            <select v-model="form.type" class="w-full rounded-lg border bg-background p-2">
                <option v-for="k in ['retail', 'wholesale', 'business']" :key="k" :value="k">{{ t(`customers.types.${k}`) }}</option>
            </select>
            <div v-if="form.errors.type" class="mt-1 text-sm text-red-600">{{ form.errors.type }}</div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium">{{ t("customers.email") }}</label>
            <input v-model="form.email" type="email" class="w-full rounded-lg border p-2" />
            <div v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</div>
        </div>

        <div class="md:col-span-2">
            <label class="mb-1 block text-sm font-medium">{{ t("customers.notes") }}</label>
            <textarea v-model="form.notes" rows="2" class="w-full rounded-lg border p-2"></textarea>
            <div v-if="form.errors.notes" class="mt-1 text-sm text-red-600">{{ form.errors.notes }}</div>
        </div>

        <div class="md:col-span-2">
            <div class="mb-2 flex items-center justify-between">
                <label class="block text-sm font-medium">Addresses</label>
                <button type="button" class="rounded-lg border px-3 py-1 text-sm" @click="addAddress">
                    Add Address
                </button>
            </div>

            <div class="space-y-2">
                <div v-for="(row, index) in form.addresses" :key="index" class="flex gap-2">
                    <input v-model="row.address" class="w-full rounded-lg border p-2" />
                    <button
                        type="button"
                        class="rounded-lg border px-3 py-2 text-red-600 disabled:opacity-50"
                        :disabled="form.addresses.length === 1"
                        @click="removeAddress(index)"
                    >
                        Remove
                    </button>
                </div>
            </div>

            <div v-if="form.errors.addresses" class="mt-1 text-sm text-red-600">{{ form.errors.addresses }}</div>
            <div
                v-for="(row, index) in form.addresses"
                :key="`error-${index}`"
                class="mt-1 text-sm text-red-600"
            >
                {{ form.errors[`addresses.${index}.address`] }}
            </div>
        </div>
    </div>
</template>
