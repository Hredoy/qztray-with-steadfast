<script setup lang="ts">
import { fixed } from '@/lib/img';
import FileDrop from '@/components/app/FileDrop.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CostField from '@/components/app/CostField.vue';
import CostHistory from '@/components/app/CostHistory.vue';
import BarcodeInput from '@/components/BarcodeInput.vue';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';

type Named = { id: number; name: string };
const props = defineProps<{
    product?: any;
    categories: Named[];
    brands: Named[];
    units: Named[];
    taxes: (Named & { rate: string })[];
    funders?: (Named & { is_owner: boolean })[];
    levels?: any[];
    movements?: any[];
    costHistory?: any[];
    media?: { photos: { id: number; url: string; product_variant_id: number | null; bg_status: string | null; has_original: boolean }[]; video: string | null };
}>();

const { t } = useI18n();
const pm = computed(() => usePage<any>().props.priceMatrix as { lists: Named[]; prices: { product_variant_id: number; price_list_id: number; price: string }[] } | null);
const priceOf = (vid: number, lid: number) => pm.value?.prices.find((x) => x.product_variant_id === vid && x.price_list_id === lid)?.price;
const p = props.product;
const form = reactive({
    name: p?.name ?? '',
    sku: p?.sku ?? '',
    description: p?.description ?? '',
    category_id: p?.category_id ?? null,
    brand_id: p?.brand_id ?? null,
    unit_id: p?.unit_id ?? null,
    tax_id: p?.tax_id ?? null,
    funder_id: p?.funder_id ?? null,
    status: p?.status ?? 'active',
    show_online: Boolean(p?.show_online),
    online_preorder: Boolean(p?.online_preorder),
    arrival_note: p?.arrival_note ?? '',
    type: p?.type ?? 'simple',
    sale_price: '',
    opening_stock: '',
    images: [] as File[],
    video: null as File | null,
});
const options = ref<{ name: string; values: string }[]>(
    (p?.options ?? []).map((o: any) => ({ name: o.name, values: o.values.map((v: any) => v.value).join(', ') })),
);
const rows = ref<any[]>(
    (p?.variants ?? []).map((v: any) => ({
        id: v.id,
        option_values: v.option_values,
        label: v.variant_name ?? t('products.defaultVariant'),
        is_active: v.is_active,
        sale_price: v.sale_price,
        last_cost: v.last_cost ?? v.cost_price,
        new_cost: null as number | string | null, // null = keep existing cost (CostField)
        reorder_level: v.reorder_level,
        sku: v.sku ?? '',
        barcode: v.barcode ?? '',
    })),
);
const bulk = reactive({ sale_price: '', cost_price: '', reorder_level: '' });
const errors = ref<Record<string, string>>({});
const processing = ref(false);
const isVariable = computed(() => form.type === 'variable');
const variantRows = computed(() => rows.value.filter((r) => r.option_values));

function applyBulk() {
    for (const r of variantRows.value) {
        for (const k of ['sale_price', 'cost_price', 'reorder_level'] as const) {
            if (bulk[k] !== '') r[k === 'cost_price' ? 'new_cost' : k] = bulk[k];
        }
    }
}

// New variable product: one opening-stock box per generated combination (option-wise).
const parsedOptions = computed(() =>
    options.value.filter((o) => o.name.trim()).map((o) => ({ name: o.name.trim(), values: [...new Set(o.values.split(',').map((v) => v.trim()).filter(Boolean))] })).filter((o) => o.values.length),
);
const combos = computed<Record<string, string>[]>(() => parsedOptions.value.reduce((acc: Record<string, string>[], o) => acc.flatMap((a) => o.values.map((v) => ({ ...a, [o.name]: v }))), [{}]));
const comboStock = reactive<Record<string, string>>({});
const comboKey = (c: Record<string, string>) => JSON.stringify(c);

const uploadVariant = ref('');
const visit = { preserveScroll: true, preserveState: true, onStart: () => (processing.value = true), onFinish: () => (processing.value = false), onError: (e: Record<string, string>) => (errors.value = e), onSuccess: () => (errors.value = {}) };
// Picking a file on a saved product uploads it straight away.
function addMedia(files: File[], kind: 'images' | 'video') {
    const data = kind === 'video' ? { video: files[0] } : { images: files, product_variant_id: uploadVariant.value || null };
    router.post(route(`products.${kind}.store`, p.id), data as never, { ...visit, forceFormData: true });
}
const assignImage = (id: number, e: Event) => router.put(route('products.images.assign', [p.id, id]), { product_variant_id: (e.target as HTMLSelectElement).value || null }, visit);
const removeImage = (id: number) => router.delete(route('products.images.destroy', [p.id, id]), visit);
const imageAction = (action: 'original' | 'clean', id: number) => router.post(route(`products.images.${action}`, [p.id, id]), {}, visit);
const removeVideo = () => router.delete(route('products.video.destroy', p.id), visit);
// Refresh while a background is still being removed.
const poll = setInterval(() => {
    if (props.media?.photos.some((i) => i.bg_status === 'pending') && !processing.value) router.reload({ only: ['media'] });
}, 5000);
onBeforeUnmount(() => clearInterval(poll));

function submit(force = false) {
    // FormData turns booleans into strings the server rejects, so send 1/0.
    const payload: Record<string, any> = { ...form, show_online: form.show_online ? 1 : 0, online_preorder: form.online_preorder ? 1 : 0, force_create: force };
    if (isVariable.value) {
        payload.options = options.value
            .filter((o) => o.name.trim())
            .map((o) => ({ name: o.name.trim(), values: [...new Set(o.values.split(',').map((v) => v.trim()).filter(Boolean))] }));
        payload.variants = !p
            ? parsedOptions.value.length ? combos.value.map((c) => ({ option_values: c, opening_stock: comboStock[comboKey(c)] || undefined })) : []
            : variantRows.value.map(({ label, last_cost, new_cost, ...r }) => (new_cost !== null && new_cost !== '' ? { ...r, cost_price: new_cost } : r));
        payload.defaults = { sale_price: bulk.sale_price || form.sale_price, cost_price: bulk.cost_price || undefined, reorder_level: bulk.reorder_level };
    }
    const opts = {
        forceFormData: true,
        onStart: () => (processing.value = true),
        onFinish: () => (processing.value = false),
        onError: (e: Record<string, string>) => (errors.value = e),
    };
    if (p) router.post(route('products.update', p.id), { ...payload, _method: 'put' }, opts);
    else router.post(route('products.store'), payload, opts);
}

const field = 'w-full rounded-lg border bg-background p-2 text-foreground';
const err = (k: string) => errors.value[k];
</script>

<template>
    <Tabs default-value="basics">
        <TabsList>
            <TabsTrigger value="basics">{{ t('products.tabs.basics') }}</TabsTrigger>
            <TabsTrigger value="variants">{{ t('products.tabs.variants') }}</TabsTrigger>
            <TabsTrigger value="pricing">{{ t('products.tabs.pricing') }}</TabsTrigger>
            <TabsTrigger v-if="p" value="inventory">{{ t('products.tabs.inventory') }}</TabsTrigger>
            <TabsTrigger value="images">{{ t('products.tabs.images') }}</TabsTrigger>
        </TabsList>

        <div v-if="err('duplicate')" class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">
            <p>{{ err('duplicate') }}</p>
            <button class="mt-2 rounded bg-amber-600 px-3 py-1 text-white" @click="submit(true)">{{ t('products.createAnyway') }}</button>
        </div>

        <TabsContent value="basics" class="mt-4 grid gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.name') }}</label>
                <input v-model="form.name" :class="field" />
                <div v-if="err('name')" class="mt-1 text-sm text-red-600">{{ err('name') }}</div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.sku') }}</label>
                <BarcodeInput v-model="form.sku" generate="sku" />
                <div v-if="err('sku')" class="mt-1 text-sm text-red-600">{{ err('sku') }}</div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.category') }}</label>
                <select v-model="form.category_id" :class="field">
                    <option :value="null">{{ t('products.none') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.brand') }}</label>
                <select v-model="form.brand_id" :class="field">
                    <option :value="null">{{ t('products.none') }}</option>
                    <option v-for="c in brands" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.unit') }}</label>
                <select v-model="form.unit_id" :class="field">
                    <option :value="null">{{ t('products.none') }}</option>
                    <option v-for="c in units" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.tax') }}</label>
                <select v-model="form.tax_id" :class="field">
                    <option :value="null">{{ t('products.none') }}</option>
                    <option v-for="c in taxes" :key="c.id" :value="c.id">{{ c.name }} ({{ c.rate }}%)</option>
                </select>
            </div>
            <div v-if="funders?.length">
                <label class="mb-1 block text-sm font-medium">{{ t('products.funder') }}</label>
                <select v-model="form.funder_id" :class="field">
                    <option :value="null">{{ t('products.none') }}</option>
                    <option v-for="c in funders" :key="c.id" :value="c.id">{{ c.name }}</option>
                </select>
                <div v-if="err('funder_id')" class="mt-1 text-sm text-red-600">{{ err('funder_id') }}</div>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.status') }}</label>
                <select v-model="form.status" :class="field">
                    <option value="active">{{ t('products.active') }}</option>
                    <option value="inactive">{{ t('products.inactive') }}</option>
                </select>
            </div>
            <fieldset class="space-y-2 rounded-lg border p-3 md:col-span-2">
                <legend class="px-1 text-sm font-medium">{{ t('products.onlineStore') }}</legend>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.show_online" type="checkbox" /> {{ t('products.showOnline') }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="form.online_preorder" type="checkbox" /> {{ t('products.allowOnlinePreorder') }}</label>
                <label v-if="form.online_preorder" class="block text-sm">
                    {{ t('products.arrivalNote') }}
                    <input v-model="form.arrival_note" type="text" maxlength="120" :class="field" class="mt-1" />
                </label>
            </fieldset>
            <div>
                <label class="mb-1 block text-sm font-medium">{{ t('products.type') }}</label>
                <select v-model="form.type" :class="field">
                    <option value="simple">{{ t('products.simple') }}</option>
                    <option value="variable">{{ t('products.variable') }}</option>
                </select>
            </div>
            <template v-if="!p && !isVariable">
                <div>
                    <label class="mb-1 block text-sm font-medium">{{ t('products.salePrice') }}</label>
                    <input v-model="form.sale_price" type="number" min="0" step="0.01" :class="field" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">{{ t('products.openingStock') }}</label>
                    <input v-model="form.opening_stock" type="number" min="0" step="1" :class="field" />
                    <p class="mt-1 text-xs text-muted-foreground">{{ t('products.openingStockHint') }}</p>
                </div>
            </template>
            <div class="md:col-span-2">
                <label class="mb-1 block text-sm font-medium">{{ t('products.description') }}</label>
                <textarea v-model="form.description" rows="3" :class="field"></textarea>
            </div>
        </TabsContent>

        <TabsContent value="variants" class="mt-4 space-y-4">
            <p v-if="!isVariable" class="text-sm text-muted-foreground">{{ t('products.simpleHint') }}</p>
            <template v-else>
                <div v-for="(o, i) in options" :key="i" class="flex flex-wrap gap-2">
                    <input v-model="o.name" :placeholder="t('products.optionName')" class="w-40 rounded-lg border bg-background p-2" />
                    <input v-model="o.values" :placeholder="t('products.optionValues')" class="min-w-60 flex-1 rounded-lg border bg-background p-2" />
                    <button type="button" class="rounded-lg border px-3" @click="options.splice(i, 1)">{{ t('products.remove') }}</button>
                </div>
                <button v-if="options.length < 3" type="button" class="rounded-lg border px-3 py-1.5 text-sm" @click="options.push({ name: '', values: '' })">
                    {{ t('products.addOption') }}
                </button>
                <p class="text-xs text-muted-foreground">{{ t('products.generateHint') }}</p>
                <div v-if="err('options')" class="text-sm text-red-600">{{ err('options') }}</div>

                <div class="flex flex-wrap items-end gap-2 rounded-lg border p-3">
                    <span class="text-sm font-medium">{{ t('products.bulk') }}</span>
                    <input v-model="bulk.sale_price" type="number" min="0" step="0.01" :placeholder="t('products.salePrice')" class="w-28 rounded border bg-background p-1.5 text-sm" />
                    <input v-if="p" v-model="bulk.cost_price" type="number" min="0" step="0.01" :placeholder="t('products.costPrice')" class="w-28 rounded border bg-background p-1.5 text-sm" />
                    <input v-model="bulk.reorder_level" type="number" min="0" :placeholder="t('products.reorderLevel')" class="w-28 rounded border bg-background p-1.5 text-sm" />
                    <button v-if="p" type="button" class="rounded bg-black px-3 py-1.5 text-sm text-white" @click="applyBulk">{{ t('products.applyAll') }}</button>
                    <span v-else class="text-xs text-muted-foreground">{{ t('products.bulkNew') }}</span>
                </div>

                <div v-if="!p && parsedOptions.length" class="space-y-2 rounded-lg border p-3">
                    <span class="text-sm font-medium">{{ t('products.openingStock') }}</span>
                    <div v-for="c in combos" :key="comboKey(c)" class="flex items-center gap-2">
                        <span class="min-w-40 text-sm">{{ Object.values(c).join(' / ') }}</span>
                        <input v-model="comboStock[comboKey(c)]" type="number" min="0" step="1" :aria-label="t('products.openingStock')" class="w-28 rounded border bg-background p-1.5 text-sm" />
                    </div>
                    <p class="text-xs text-muted-foreground">{{ t('products.openingStockHint') }}</p>
                </div>

                <div v-for="r in variantRows" :key="r.id" class="flex flex-wrap items-center gap-2 rounded-lg border p-2">
                    <label class="flex min-w-36 items-center gap-2 font-medium">
                        <input v-model="r.is_active" type="checkbox" :aria-label="t('products.enabled')" /> {{ r.label }}
                    </label>
                    <input v-model="r.sale_price" type="number" min="0" step="0.01" :aria-label="t('products.salePrice')" class="w-24 rounded border bg-background p-1.5 text-sm" />
                    <CostField v-if="p" v-model="r.new_cost" :last-cost="r.last_cost" />
                    <input v-model="r.reorder_level" type="number" min="0" :aria-label="t('products.reorderLevel')" class="w-20 rounded border bg-background p-1.5 text-sm" />
                    <div class="w-40"><BarcodeInput v-model="r.sku" :placeholder="t('products.sku')" /></div>
                    <div class="w-40"><BarcodeInput v-model="r.barcode" generate="ean13" :placeholder="t('products.barcode')" /></div>
                </div>
            </template>
        </TabsContent>

        <TabsContent value="pricing" class="mt-4 space-y-3 text-sm">
            <p v-if="!pm || !p" class="text-muted-foreground">{{ t('products.pricingSoon') }}</p>
            <template v-else>
                <p class="text-muted-foreground">{{ t('prices.hist.productPricing') }}</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left"><th class="p-1.5">{{ t('prices.variant') }}</th><th v-for="l in pm.lists" :key="l.id" class="p-1.5">{{ l.name }}</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="v in p.variants" :key="v.id" class="border-t">
                                <td class="p-1.5">{{ v.variant_name ?? t('products.defaultVariant') }}</td>
                                <td v-for="l in pm.lists" :key="l.id" class="p-1.5">{{ priceOf(v.id, l.id) ?? '—' }}</td>
                                <td class="p-1.5"><Link :href="route('prices.history', { variant: v.id })" class="underline">{{ t('prices.hist.viewHistory') }}</Link></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <Link :href="route('prices.index', { search: p.name })" class="underline">{{ t('prices.hist.openPrices') }}</Link>
            </template>
        </TabsContent>

        <TabsContent v-if="p" value="inventory" class="mt-4 space-y-4">
            <table class="w-full text-sm">
                <thead><tr class="text-left"><th>{{ t('products.variant') }}</th><th>{{ t('products.warehouse') }}</th><th>{{ t('products.onHand') }}</th><th>{{ t('products.reserved') }}</th></tr></thead>
                <tbody>
                    <tr v-for="l in levels" :key="`${l.product_variant_id}-${l.warehouse}`">
                        <td>{{ p.variants.find((v: any) => v.id === l.product_variant_id)?.variant_name ?? t('products.defaultVariant') }}</td>
                        <td>{{ l.warehouse }}</td><td>{{ l.on_hand }}</td><td>{{ l.reserved }}</td>
                    </tr>
                </tbody>
            </table>
            <h4 class="font-medium">{{ t('products.recentMovements') }}</h4>
            <table class="w-full text-sm">
                <thead><tr class="text-left"><th>{{ t('products.date') }}</th><th>{{ t('products.movementType') }}</th><th>{{ t('products.qty') }}</th><th>{{ t('products.onHandAfter') }}</th></tr></thead>
                <tbody>
                    <tr v-for="m in movements" :key="m.id"><td>{{ m.created_at }}</td><td>{{ m.type }}</td><td>{{ m.qty }}</td><td>{{ m.on_hand_after }}</td></tr>
                </tbody>
            </table>
            <CostHistory :rows="costHistory ?? []" />
        </TabsContent>

        <TabsContent value="images" class="mt-4 space-y-4">
            <p class="text-sm text-muted-foreground">{{ t('products.media.hint') }}</p>
            <template v-if="!p">
                <FileDrop multiple accept="image/jpeg,image/png,image/webp" :max-mb="10" :label="t('products.media.photos')" @change="form.images = $event" />
                <FileDrop accept="video/mp4" :max-mb="50" :label="t('products.media.video')" @change="form.video = $event[0] ?? null" />
            </template>
            <template v-else>
                <img v-if="p.image_path && !media?.photos.length" v-bind="fixed(`/storage/${p.image_path}`, 192)" alt="" class="h-32 rounded-lg border object-cover" />
                <div class="flex flex-wrap gap-3">
                    <figure v-for="im in media?.photos" :key="im.id" class="w-36 text-xs">
                        <img v-bind="fixed(im.url, 144)" alt="" class="h-36 w-36 rounded-lg border bg-white object-contain" />
                        <select :value="im.product_variant_id ?? ''" class="border-input mt-1 min-h-9 w-full rounded-md border bg-transparent px-2" :aria-label="t('products.media.variant')" @change="assignImage(im.id, $event)">
                            <option value="">{{ t('products.gallery.allVariants') }}</option>
                            <option v-for="r in rows" :key="r.id" :value="r.id">{{ r.label }}</option>
                        </select>
                        <p v-if="im.bg_status === 'pending'" role="status">{{ t('products.media.cleaning') }}</p>
                        <p v-if="im.bg_status === 'failed'" class="text-destructive">{{ t('products.media.failed') }}</p>
                        <div class="flex flex-wrap gap-2">
                            <button v-if="im.has_original" type="button" class="min-h-6 underline" @click="imageAction('original', im.id)">{{ t('products.media.useOriginal') }}</button>
                            <button v-if="im.bg_status !== 'pending' && im.bg_status !== 'done'" type="button" class="min-h-6 underline" @click="imageAction('clean', im.id)">{{ t('products.media.clean') }}</button>
                            <button type="button" class="min-h-6 text-destructive underline" @click="removeImage(im.id)">{{ t('products.gallery.remove') }}</button>
                        </div>
                    </figure>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <FileDrop multiple instant accept="image/jpeg,image/png,image/webp" :max-mb="10" :label="t('products.media.photos')" :disabled="processing" @change="addMedia($event, 'images')" />
                    <label class="block text-sm">{{ t('products.gallery.mapTo') }}
                        <select v-model="uploadVariant" :class="field">
                            <option value="">{{ t('products.gallery.allVariants') }}</option>
                            <option v-for="r in rows" :key="r.id" :value="r.id">{{ r.label }}</option>
                        </select>
                    </label>
                </div>
                <video v-if="media?.video" :src="media.video" controls preload="metadata" class="max-h-60 rounded-lg border"></video>
                <button v-if="media?.video" type="button" class="block text-sm text-destructive underline" @click="removeVideo">{{ t('products.media.removeVideo') }}</button>
                <FileDrop instant accept="video/mp4" :max-mb="50" :label="t('products.media.video')" :disabled="processing" @change="addMedia($event, 'video')" />
            </template>
            <p v-if="processing" role="status" class="text-sm">{{ t('products.media.uploading') }}</p>
            <div v-for="(message, key) in errors" :key="key" class="text-sm text-destructive">{{ /^(images|video)/.test(String(key)) ? message : '' }}</div>
        </TabsContent>
    </Tabs>

    <div class="mt-4 flex justify-end">
        <button class="rounded-lg bg-black px-4 py-2 text-white disabled:opacity-50" :disabled="processing" @click="submit(false)">
            {{ p ? t('products.update') : t('products.create') }}
        </button>
    </div>
</template>
