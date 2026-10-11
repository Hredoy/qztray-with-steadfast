<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import ProductSelect, { type LookupVariant } from '@/components/ProductSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/AppLayout.vue';

interface Opt { id: number; name: string }
interface Promo {
    id: number; name: string; code: string | null; kind: string; value_type: string; value: string | number; buy_qty: number | null; get_qty: number | null;
    min_qty: number | null; min_order_amount: string | number | null; max_discount: string | number | null; scope: string;
    starts_at: string | null; ends_at: string | null; usage_limit: number | null; per_customer_limit: number | null; priority: number; stackable: boolean; active: boolean;
    targets: { product: number[]; category: number[]; brand: number[] }; target_products: Opt[];
}
const props = defineProps<{ promotion: Promo | null; categories: Opt[]; brands: Opt[] }>();
const { t } = useI18n();

const p = props.promotion;
const form = useForm({
    name: p?.name ?? '',
    code: p?.code ?? '',
    kind: p?.kind ?? 'line',
    value_type: p?.value_type ?? 'percent',
    value: p?.value ?? '',
    buy_qty: p?.buy_qty ?? '',
    get_qty: p?.get_qty ?? '',
    min_qty: p?.min_qty ?? '',
    min_order_amount: p?.min_order_amount ?? '',
    max_discount: p?.max_discount ?? '',
    scope: p?.scope ?? 'all',
    targets: { product: [...(p?.targets.product ?? [])], category: [...(p?.targets.category ?? [])], brand: [...(p?.targets.brand ?? [])] },
    starts_at: p?.starts_at ?? '',
    ends_at: p?.ends_at ?? '',
    usage_limit: p?.usage_limit ?? '',
    per_customer_limit: p?.per_customer_limit ?? '',
    priority: p?.priority ?? 100,
    stackable: p?.stackable ?? true,
    active: p?.active ?? true,
});

const steps = ['basics', 'offer', 'targets', 'rules'] as const;
const step = ref<number>(0);
const products = ref<Opt[]>([...(p?.target_products ?? [])]);
const usesTargets = computed(() => ['line', 'bxgy'].includes(form.kind));
const needsValue = computed(() => ['line', 'order'].includes(form.kind));
const visibleSteps = computed(() => steps.filter((s) => s !== 'targets' || usesTargets.value));

function addProduct(v: LookupVariant) {
    if (!form.targets.product.includes(v.product_id)) {
        form.targets.product.push(v.product_id);
        products.value.push({ id: v.product_id, name: v.name });
    }
}
function removeProduct(id: number) {
    form.targets.product = form.targets.product.filter((x) => x !== id);
    products.value = products.value.filter((x) => x.id !== id);
}
function toggleTarget(type: 'category' | 'brand', id: number, on: boolean) {
    const list = form.targets[type];
    form.targets[type] = on ? [...new Set([...list, id])] : list.filter((x) => x !== id);
}

const current = computed(() => visibleSteps.value[Math.min(step.value, visibleSteps.value.length - 1)]);
const last = computed(() => step.value >= visibleSteps.value.length - 1);
function save() {
    const url = p ? route('promotions.update', p.id) : route('promotions.store');
    form.transform((d) => ({ ...d, code: d.code || null, starts_at: d.starts_at || null, ends_at: d.ends_at || null })).submit(p ? 'put' : 'post', url);
}
</script>

<template>
    <Head :title="p ? t('promotions.editTitle') : t('promotions.new')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-3xl flex-col gap-4 p-4">
            <PageHeader :title="p ? t('promotions.editTitle') : t('promotions.new')" :description="t('promotions.formDescription')">
                <template #actions><Button variant="outline" as-child><Link :href="route('promotions.index')">{{ t('promotions.back') }}</Link></Button></template>
            </PageHeader>

            <ol class="flex flex-wrap gap-2 text-sm" role="tablist">
                <li v-for="(s, i) in visibleSteps" :key="s">
                    <button type="button" role="tab" :aria-selected="current === s" class="h-9 rounded-md border px-3" :class="current === s ? 'bg-primary text-primary-foreground' : ''" @click="step = i">{{ i + 1 }}. {{ t(`promotions.steps.${s}`) }}</button>
                </li>
            </ol>

            <form @submit.prevent="save">
                <FormSection v-show="current === 'basics'" :title="t('promotions.steps.basics')">
                    <label class="grid gap-1 text-sm">{{ t('promotions.name') }}<Input v-model="form.name" /></label>
                    <p v-if="form.errors.name" class="text-destructive text-sm">{{ form.errors.name }}</p>
                    <label class="grid gap-1 text-sm">{{ t('promotions.kind') }}
                        <select v-model="form.kind" class="bg-background h-11 rounded-md border px-2 sm:h-9">
                            <option v-for="k in ['line', 'bxgy', 'order', 'free_delivery']" :key="k" :value="k">{{ t(`promotions.kinds.${k}`) }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm">{{ t('promotions.code') }}<Input v-model="form.code" class="font-mono uppercase" :placeholder="t('promotions.codeHint')" /></label>
                    <p v-if="form.errors.code" class="text-destructive text-sm">{{ form.errors.code }}</p>
                    <label class="flex items-center gap-3 text-sm"><Switch v-model="form.active" />{{ t('promotions.activeLabel') }}</label>
                </FormSection>

                <FormSection v-show="current === 'offer'" :title="t('promotions.steps.offer')">
                    <template v-if="needsValue || form.kind === 'bxgy'">
                        <div v-if="form.kind !== 'bxgy'" class="flex gap-2">
                            <select v-model="form.value_type" class="bg-background h-11 rounded-md border px-2 sm:h-9" :aria-label="t('promotions.valueType')">
                                <option value="percent">%</option><option value="fixed">৳</option>
                            </select>
                            <Input v-model="form.value" type="number" min="0" step="0.01" :aria-label="t('promotions.value')" />
                        </div>
                        <p v-if="form.kind === 'line' && form.value_type === 'fixed'" class="text-muted-foreground text-xs">{{ t('promotions.fixedPerUnit') }}</p>
                    </template>
                    <template v-if="form.kind === 'bxgy'">
                        <div class="grid grid-cols-3 gap-2">
                            <label class="grid gap-1 text-sm">{{ t('promotions.buyQty') }}<Input v-model="form.buy_qty" type="number" min="1" /></label>
                            <label class="grid gap-1 text-sm">{{ t('promotions.getQty') }}<Input v-model="form.get_qty" type="number" min="1" /></label>
                            <label class="grid gap-1 text-sm">{{ t('promotions.getPercent') }}<Input v-model="form.value" type="number" min="0" max="100" step="1" placeholder="100" /></label>
                        </div>
                        <p class="text-muted-foreground text-xs">{{ t('promotions.bxgyHint') }}</p>
                    </template>
                    <p v-if="form.kind === 'free_delivery'" class="text-muted-foreground text-sm">{{ t('promotions.freeDeliveryHint') }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        <label v-if="form.kind === 'line'" class="grid gap-1 text-sm">{{ t('promotions.minQty') }}<Input v-model="form.min_qty" type="number" min="1" /></label>
                        <label class="grid gap-1 text-sm">{{ t('promotions.minOrder') }}<Input v-model="form.min_order_amount" type="number" min="0" step="0.01" /></label>
                        <label v-if="form.kind !== 'free_delivery'" class="grid gap-1 text-sm">{{ t('promotions.maxDiscount') }}<Input v-model="form.max_discount" type="number" min="0" step="0.01" /></label>
                    </div>
                    <p v-for="k in ['value', 'buy_qty', 'get_qty', 'value_type']" :key="k" v-show="form.errors[k]" class="text-destructive text-sm">{{ form.errors[k] }}</p>
                </FormSection>

                <FormSection v-if="usesTargets" v-show="current === 'targets'" :title="t('promotions.steps.targets')">
                    <label class="grid gap-1 text-sm">{{ t('promotions.scope') }}
                        <select v-model="form.scope" class="bg-background h-11 rounded-md border px-2 sm:h-9">
                            <option v-for="s in ['all', 'product', 'category', 'brand']" :key="s" :value="s">{{ t(`promotions.scopes.${s}`) }}</option>
                        </select>
                    </label>
                    <div v-if="form.scope === 'product'" class="grid gap-2">
                        <ProductSelect mode="any" @select="addProduct" />
                        <ul class="flex flex-wrap gap-2">
                            <li v-for="x in products" :key="x.id" class="bg-muted flex items-center gap-1 rounded-full border px-3 py-1 text-sm">{{ x.name }}<button type="button" :aria-label="t('promotions.remove')" @click="removeProduct(x.id)">✕</button></li>
                        </ul>
                    </div>
                    <fieldset v-if="form.scope === 'category'" class="grid gap-1 text-sm sm:grid-cols-2">
                        <label v-for="c in categories" :key="c.id" class="flex items-center gap-2"><input type="checkbox" class="size-4" :checked="form.targets.category.includes(c.id)" @change="toggleTarget('category', c.id, ($event.target as HTMLInputElement).checked)" />{{ c.name }}</label>
                    </fieldset>
                    <fieldset v-if="form.scope === 'brand'" class="grid gap-1 text-sm sm:grid-cols-2">
                        <label v-for="b in brands" :key="b.id" class="flex items-center gap-2"><input type="checkbox" class="size-4" :checked="form.targets.brand.includes(b.id)" @change="toggleTarget('brand', b.id, ($event.target as HTMLInputElement).checked)" />{{ b.name }}</label>
                    </fieldset>
                    <p v-if="form.errors.scope || form.errors['targets']" class="text-destructive text-sm">{{ form.errors.scope ?? form.errors['targets'] }}</p>
                </FormSection>

                <FormSection v-show="current === 'rules'" :title="t('promotions.steps.rules')">
                    <div class="grid grid-cols-2 gap-2">
                        <label class="grid gap-1 text-sm">{{ t('promotions.startsAt') }}<Input v-model="form.starts_at" type="datetime-local" /></label>
                        <label class="grid gap-1 text-sm">{{ t('promotions.endsAt') }}<Input v-model="form.ends_at" type="datetime-local" /></label>
                        <label class="grid gap-1 text-sm">{{ t('promotions.usageLimit') }}<Input v-model="form.usage_limit" type="number" min="1" /></label>
                        <label class="grid gap-1 text-sm">{{ t('promotions.perCustomerLimit') }}<Input v-model="form.per_customer_limit" type="number" min="1" /></label>
                        <label class="grid gap-1 text-sm">{{ t('promotions.priority') }}<Input v-model="form.priority" type="number" /></label>
                    </div>
                    <p v-if="form.errors.ends_at" class="text-destructive text-sm">{{ form.errors.ends_at }}</p>
                    <label class="flex items-center gap-3 text-sm"><Switch v-model="form.stackable" />{{ form.stackable ? t('promotions.stackable') : t('promotions.alone') }}</label>
                    <p class="text-muted-foreground text-xs">{{ t('promotions.priorityHint') }}</p>
                </FormSection>

                <div class="mt-4 flex justify-between gap-2">
                    <Button type="button" variant="outline" :disabled="step === 0" @click="step = Math.max(0, step - 1)">{{ t('promotions.prev') }}</Button>
                    <div class="flex gap-2">
                        <Button v-if="!last" type="button" @click="step = step + 1">{{ t('promotions.next') }}</Button>
                        <Button type="submit" :variant="last ? 'default' : 'outline'" :disabled="form.processing">{{ t('common.actions.save') }}</Button>
                    </div>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
