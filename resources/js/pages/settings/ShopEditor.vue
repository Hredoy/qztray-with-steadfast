<script setup lang="ts">
import { sized } from '@/lib/img';
import FileDrop from '@/components/app/FileDrop.vue';
import FormSection from '@/components/app/FormSection.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ site: any; categories: { id: number; name: string }[] }>();
const { t } = useI18n();
const form = useForm<any>(JSON.parse(JSON.stringify(props.site)));
const errors = computed(() => form.errors as Record<string, string>);

const zones = ['home', 'product', 'checkout', 'order'];
const current = ref('home');
const custom = computed<any>(() => (current.value.startsWith('page:') ? form.pages[Number(current.value.slice(5))] : null));
const blocks = computed<any[]>(() => custom.value?.blocks ?? form[current.value] ?? []);
// Around checkout and friends only simple sections make sense.
const types = computed(() => (['product', 'checkout', 'order'].includes(current.value) ? ['banner', 'text', 'image'] : ['banner', 'categories', 'category_rows', 'products', 'text', 'image']));

function add(type: string) {
    blocks.value.push({ type, ...(type === 'banner' ? { slides: [] } : {}), ...(type.startsWith('products') ? { category: null, limit: 12 } : {}), ...(type === 'category_rows' ? { limit: 6 } : {}) });
}
function move(from: number, to: number) {
    if (to < 0 || to >= blocks.value.length || from === to) return;
    blocks.value.splice(to, 0, ...blocks.value.splice(from, 1));
}
const dragged = ref<number | null>(null);
function drop(to: number) {
    if (dragged.value !== null) move(dragged.value, to);
    dragged.value = null;
}

function addPage() {
    form.pages.push({ slug: `page-${form.pages.length + 1}`, title: t('shop.builder.newPage'), title_bn: '', blocks: [] });
    current.value = `page:${form.pages.length - 1}`;
}
function removePage() {
    const index = Number(current.value.slice(5));
    current.value = 'home';
    form.pages.splice(index, 1);
}

const uploading = ref(false);
const uploadError = ref(false);
async function upload([file]: File[], done: (url: string) => void) {
    uploading.value = true;
    uploadError.value = false;
    const body = new FormData();
    body.append('image', file);
    try {
        const response = await fetch('/settings/shop-editor/image', {
            method: 'POST',
            body,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' },
        });
        if (!response.ok) throw new Error();
        done((await response.json()).url);
    } catch {
        uploadError.value = true;
    } finally {
        uploading.value = false;
    }
}
const save = () => form.put('/settings/shop-editor', { preserveScroll: true });
const field = 'w-full rounded-lg border bg-background p-2';
</script>

<template>
    <Head :title="t('shop.builder.title')" />
    <AppLayout>
        <form class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4" @submit.prevent="save">
            <PageHeader :title="t('shop.builder.title')" :description="t('shop.builder.description')" />
            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="form.processing || uploading" class="h-11 sm:h-9">{{ t('common.actions.save') }}</Button>
                <a href="/" target="_blank" rel="noopener" class="text-sm underline">{{ t('shop.builder.view') }}</a>
                <span v-if="form.recentlySuccessful" role="status" class="text-sm">{{ t('shop.builder.saved') }}</span>
            </div>
            <div v-if="Object.keys(errors).length || uploadError" role="alert" class="text-destructive text-sm">
                <p v-if="uploadError">{{ t('shop.builder.uploadFailed') }}</p>
                <p v-for="(message, key) in errors" :key="key">{{ key }}: {{ message }}</p>
            </div>

            <FormSection :title="t('shop.builder.logo')">
                <label class="flex items-center gap-3 text-sm">{{ t('shop.builder.colour') }} <input v-model="form.color" type="color" class="h-10 w-16 rounded border" /></label>
                <div class="flex flex-wrap items-center gap-3 text-sm">
                    <img v-if="form.logo" :src="sized(form.logo, 192)" alt="" class="h-12 w-auto" />
                    <FileDrop instant compact accept="image/jpeg,image/png,image/webp" :max-mb="4" :label="t('shop.builder.logo')" @change="upload($event, (url) => (form.logo = url))" />
                    <Button v-if="form.logo" type="button" variant="outline" @click="form.logo = null">{{ t('shop.builder.removeLogo') }}</Button>
                </div>
            </FormSection>

            <div class="flex flex-wrap items-end gap-3">
                <label class="text-sm">
                    {{ t('shop.builder.where') }}
                    <select v-model="current" :class="field">
                        <option v-for="z in zones" :key="z" :value="z">{{ t(`shop.builder.pages.${z}`) }}</option>
                        <option v-for="(p, i) in form.pages" :key="i" :value="`page:${i}`">{{ p.title }}</option>
                    </select>
                </label>
                <Button type="button" variant="outline" @click="addPage">{{ t('shop.builder.newPage') }}</Button>
            </div>

            <div v-if="custom" class="grid gap-3 rounded-xl border p-4 sm:grid-cols-3">
                <label class="text-sm">{{ t('shop.builder.pageTitle') }} <Input v-model="custom.title" maxlength="80" /></label>
                <label class="text-sm">{{ t('shop.builder.titleBn') }} <Input v-model="custom.title_bn" maxlength="80" /></label>
                <label class="text-sm">{{ t('shop.builder.address') }} <Input v-model="custom.slug" maxlength="60" /></label>
                <Button type="button" variant="outline" class="text-destructive" @click="removePage">{{ t('shop.builder.removePage') }}</Button>
            </div>

            <p v-if="!blocks.length" class="text-muted-foreground py-6 text-center text-sm">{{ t('shop.builder.empty') }}</p>
            <ol class="flex flex-col gap-3">
                <li v-for="(b, i) in blocks" :key="i" class="bg-card rounded-xl border p-3" :class="b.hidden ? 'opacity-60' : ''" @dragover.prevent @drop.prevent="drop(i)">
                    <div class="flex flex-wrap items-center gap-2">
                        <span draggable="true" class="cursor-grab px-2 text-lg select-none" :title="t('shop.builder.move')" aria-hidden="true" @dragstart="dragged = i">⠿</span>
                        <strong class="mr-auto text-sm">{{ t(`shop.builder.types.${b.type}`) }}</strong>
                        <Button type="button" variant="outline" size="sm" :disabled="i === 0" :aria-label="t('shop.builder.up')" @click="move(i, i - 1)">↑</Button>
                        <Button type="button" variant="outline" size="sm" :disabled="i === blocks.length - 1" :aria-label="t('shop.builder.down')" @click="move(i, i + 1)">↓</Button>
                        <Button type="button" variant="outline" size="sm" @click="b.hidden = !b.hidden">{{ t(b.hidden ? 'shop.builder.show' : 'shop.builder.hide') }}</Button>
                        <Button type="button" variant="outline" size="sm" class="text-destructive" @click="blocks.splice(i, 1)">{{ t('shop.builder.remove') }}</Button>
                    </div>

                    <div class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <template v-if="['categories', 'products', 'text'].includes(b.type)">
                            <label>{{ t('shop.builder.heading') }} <Input v-model="b.title" maxlength="120" /></label>
                            <label>{{ t('shop.builder.headingBn') }} <Input v-model="b.title_bn" maxlength="120" /></label>
                        </template>
                        <template v-if="b.type === 'text'">
                            <label>{{ t('shop.builder.body') }} <textarea v-model="b.body" rows="4" maxlength="3000" :class="field"></textarea></label>
                            <label>{{ t('shop.builder.bodyBn') }} <textarea v-model="b.body_bn" rows="4" maxlength="3000" :class="field"></textarea></label>
                            <label>{{ t('shop.builder.button') }} <Input v-model="b.button" maxlength="40" /></label>
                            <label>{{ t('shop.builder.buttonBn') }} <Input v-model="b.button_bn" maxlength="40" /></label>
                        </template>
                        <label v-if="b.type === 'products'">
                            {{ t('shop.builder.category') }}
                            <select v-model="b.category" :class="field">
                                <option :value="null">{{ t('shop.builder.allCategories') }}</option>
                                <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
                            </select>
                        </label>
                        <label v-if="b.type === 'products' || b.type === 'category_rows'">{{ t('shop.builder.limit') }} <Input v-model="b.limit" type="number" min="1" max="24" /></label>
                        <template v-if="b.type === 'image'">
                            <div class="sm:col-span-2">
                                <img v-if="b.image" :src="sized(b.image, 640)" alt="" class="mb-2 max-h-40 rounded-lg" />
                                <FileDrop instant compact accept="image/jpeg,image/png,image/webp" :max-mb="4" :label="t('shop.builder.picture')" @change="upload($event, (url) => (b.image = url))" />
                            </div>
                            <label>{{ t('shop.builder.alt') }} <Input v-model="b.alt" maxlength="150" /></label>
                        </template>
                        <label v-if="b.type === 'image' || b.type === 'text'">{{ t('shop.builder.link') }} <Input v-model="b.link" maxlength="500" /></label>
                        <template v-if="b.type === 'banner'">
                            <div v-for="(s, n) in b.slides" :key="n" class="rounded-lg border p-2 sm:col-span-2">
                                <img :src="sized(s.image, 512)" alt="" class="mb-2 max-h-32 rounded" />
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <label>{{ t('shop.builder.link') }} <Input v-model="s.link" maxlength="500" /></label>
                                    <label>{{ t('shop.builder.alt') }} <Input v-model="s.alt" maxlength="150" /></label>
                                </div>
                                <Button type="button" variant="outline" size="sm" class="text-destructive mt-2" @click="b.slides.splice(n, 1)">{{ t('shop.builder.remove') }}</Button>
                            </div>
                            <FileDrop instant compact v-if="b.slides.length < 8" class="sm:col-span-2" accept="image/jpeg,image/png,image/webp" :max-mb="4" :label="t('shop.builder.addSlide')" @change="upload($event, (url) => b.slides.push({ image: url, link: '', alt: '' }))" />
                        </template>
                        <label v-if="types.length === 3" class="flex items-center gap-2 sm:col-span-2"><input v-model="b.below" type="checkbox" /> {{ t('shop.builder.below') }}</label>
                    </div>
                </li>
            </ol>

            <div class="flex flex-wrap gap-2">
                <span class="w-full text-sm font-medium">{{ t('shop.builder.add') }}</span>
                <Button v-for="type in types" :key="type" type="button" variant="outline" size="sm" @click="add(type)">+ {{ t(`shop.builder.types.${type}`) }}</Button>
            </div>
        </form>
    </AppLayout>
</template>
