<script setup lang="ts">
import ProductThumb from '@/components/app/ProductThumb.vue';
import { fixed } from '@/lib/img';
import FileDrop from '@/components/app/FileDrop.vue';
import ProductCard from '@/components/shop/ProductCard.vue';
import ShopLayout from '@/layouts/ShopLayout.vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

type Paged<T> = { data: T[]; prev_page_url: string | null; next_page_url: string | null };

const props = defineProps<{
    tab: 'orders' | 'payments' | 'favourites' | 'profile';
    account: { name: string; phone: string; address: string | null; thana: string | null; district: string | null; zone: string | null; avatar: string | null };
    orders?: Paged<{ id: number; number: string; date: string; total: number; status: string; stage: string | null; expired: boolean; pay_by: string | null; items: string; url: string; can_cancel: boolean }>;
    payments?: Paged<{ id: number; number: string; date: string; method: string; amount: number; status: string; trx_id: string | null }>;
    favourites?: any[];
}>();

const { t } = useI18n();
const page = usePage<any>();
const tabs = { orders: '/account', payments: '/account/payments', favourites: '/account/favourites', profile: '/account/profile' };
const paged = computed(() => props.orders ?? props.payments);
const claim = useForm({ link: '' });
const profile = useForm({ name: props.account.name, address: props.account.address ?? '', thana: props.account.thana ?? '', district: props.account.district ?? '', zone: props.account.zone ?? 'inside', avatar: null as File | null });
const password = useForm({ current_password: '', password: '', password_confirmation: '' });
const errors = computed(() => Object.values(page.props.errors as Record<string, string>));
const cancel = (id: number, number: string) => confirm(t('shop.account.cancelConfirm', { number })) && router.post(`/account/orders/${id}/cancel`, {}, { preserveScroll: true });
const stateOf = (o: NonNullable<typeof props.orders>['data'][number]) =>
    o.expired ? t('shop.order.expired') : o.pay_by ? t('shop.order.payWithin', { time: new Date(o.pay_by).toLocaleString() }) : o.stage ? t(`shop.order.stage.${o.stage}`) : t(`shop.order.status.${o.status}`);
const field = 'mt-1 min-h-11 w-full rounded-lg border border-input bg-background px-3 py-2';
const button = 'min-h-11 rounded-full bg-primary px-6 font-semibold text-primary-foreground disabled:opacity-50';
</script>

<template>
    <Head :title="t('shop.account.mine')" />
    <ShopLayout>
        <div class="mx-auto max-w-4xl space-y-4">
            <div class="flex flex-wrap items-center gap-3">
                <img v-if="account.avatar" v-bind="fixed(account.avatar, 56)" alt="" class="size-14 rounded-full border object-cover" />
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold break-words">{{ account.name }}</h1>
                    <p class="text-sm text-muted-foreground">{{ account.phone }}</p>
                </div>
                <Link href="/account/notifications" class="ml-auto inline-flex min-h-11 items-center rounded-full border px-4 text-sm">{{ t('notify.title') }}</Link>
                <button type="button" class="min-h-11 rounded-full border px-4 text-sm" @click="router.post('/account/logout')">{{ t('shop.account.logout') }}</button>
            </div>
            <nav class="flex gap-2 overflow-x-auto p-1" :aria-label="t('shop.account.mine')">
                <Link v-for="(href, key) in tabs" :key="key" :href="href" class="inline-flex min-h-11 shrink-0 items-center rounded-full border px-4 text-sm" :class="key === tab ? 'border-primary bg-primary text-primary-foreground' : ''" :aria-current="key === tab ? 'page' : undefined">{{ t(`shop.account.${key}`) }}</Link>
            </nav>
            <p v-if="page.props.flash?.success" role="status" class="rounded-lg bg-primary/10 p-3 text-sm">{{ page.props.flash.success }}</p>
            <p v-for="message in errors" :key="message" role="alert" class="text-sm text-destructive">{{ message }}</p>

            <template v-if="tab === 'orders'">
                <p v-if="!orders?.data.length" class="text-muted-foreground">{{ t('shop.account.noOrders') }}</p>
                <article v-for="o in orders?.data" :key="o.id" class="space-y-2 rounded-2xl border p-4 text-sm">
                    <div class="flex justify-between gap-2"><h2 class="font-semibold">{{ o.number }}</h2><span>{{ o.date }}</span></div>
                    <div class="flex flex-wrap gap-2"><ProductThumb v-for="v in o.variants" :key="v" :variant="v" :size="56" /></div>
                    <p class="break-words">{{ o.items }}</p>
                    <p class="font-medium">{{ stateOf(o) }}</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="mr-auto text-lg font-bold text-primary">৳{{ o.total }}</span>
                        <button v-if="o.can_cancel" type="button" class="min-h-11 px-2 text-destructive underline" @click="cancel(o.id, o.number)">{{ t('shop.account.cancel') }}</button>
                        <Link :href="o.url" class="inline-flex min-h-11 items-center rounded-full border border-primary px-4 text-primary">{{ t('shop.account.view') }}</Link>
                    </div>
                </article>
                <form class="space-y-2 rounded-2xl border p-4 text-sm" @submit.prevent="claim.post('/account/claim', { preserveScroll: true, onSuccess: () => claim.reset() })">
                    <h2 class="font-semibold">{{ t('shop.account.claimTitle') }}</h2>
                    <p>{{ t('shop.account.claimHelp') }}</p>
                    <label class="block">{{ t('shop.account.claimLink') }}<input v-model="claim.link" required maxlength="300" :class="field" /></label>
                    <button type="submit" :class="button" :disabled="claim.processing">{{ t('shop.account.claim') }}</button>
                </form>
            </template>

            <template v-else-if="tab === 'payments'">
                <p v-if="!payments?.data.length" class="text-muted-foreground">{{ t('shop.account.noPayments') }}</p>
                <ul v-else class="divide-y rounded-2xl border text-sm">
                    <li v-for="p in payments.data" :key="p.id" class="flex flex-wrap justify-between gap-2 p-3">
                        <span>{{ p.number }} · {{ p.date }} · {{ t(`shop.checkout.methods.${p.method}`) }}<template v-if="p.trx_id"> · {{ p.trx_id }}</template></span>
                        <span class="font-semibold">৳{{ p.amount }} · {{ t(`shop.account.sent.${p.status}`) }}</span>
                    </li>
                </ul>
            </template>

            <template v-else-if="tab === 'favourites'">
                <p v-if="!favourites?.length" class="text-muted-foreground">{{ t('shop.account.noFavourites') }}</p>
                <div v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"><ProductCard v-for="p in favourites" :key="p.id" :product="p" /></div>
            </template>

            <template v-else>
                <form class="space-y-3 rounded-2xl border p-4 text-sm" @submit.prevent="profile.post('/account/profile', { forceFormData: true, preserveScroll: true })">
                    <FileDrop accept="image/jpeg,image/png,image/webp" :max-mb="2" :label="t('shop.account.photo')" @change="profile.avatar = $event[0] ?? null" />
                    <label class="block">{{ t('shop.account.name') }}<input v-model="profile.name" required maxlength="120" :class="field" /></label>
                    <h2 class="font-semibold">{{ t('shop.account.delivery') }}</h2>
                    <label class="block">{{ t('shop.checkout.address') }}<input v-model="profile.address" maxlength="150" autocomplete="street-address" :class="field" /></label>
                    <label class="block">{{ t('shop.checkout.thana') }}<input v-model="profile.thana" maxlength="50" :class="field" /></label>
                    <label class="block">{{ t('shop.checkout.district') }}<input v-model="profile.district" maxlength="50" :class="field" /></label>
                    <label class="block">{{ t('shop.checkout.zone') }}
                        <select v-model="profile.zone" :class="field"><option value="inside">{{ t('shop.checkout.inside') }}</option><option value="outside">{{ t('shop.checkout.outside') }}</option></select>
                    </label>
                    <button type="submit" :class="button" :disabled="profile.processing">{{ t('shop.account.save') }}</button>
                </form>
                <form class="space-y-3 rounded-2xl border p-4 text-sm" @submit.prevent="password.put('/account/password', { preserveScroll: true, onFinish: () => password.reset() })">
                    <h2 class="font-semibold">{{ t('shop.account.changePassword') }}</h2>
                    <label class="block">{{ t('shop.account.currentPassword') }}<input v-model="password.current_password" type="password" required autocomplete="current-password" :class="field" /></label>
                    <label class="block">{{ t('shop.account.newPassword') }}<input v-model="password.password" type="password" required autocomplete="new-password" :class="field" /></label>
                    <label class="block">{{ t('shop.account.confirm') }}<input v-model="password.password_confirmation" type="password" required autocomplete="new-password" :class="field" /></label>
                    <button type="submit" :class="button" :disabled="password.processing">{{ t('shop.account.changePassword') }}</button>
                </form>
            </template>

            <nav v-if="paged && (paged.prev_page_url || paged.next_page_url)" class="flex justify-between">
                <Link v-if="paged.prev_page_url" :href="paged.prev_page_url" class="inline-flex min-h-11 items-center underline">{{ t('shop.account.prev') }}</Link>
                <Link v-if="paged.next_page_url" :href="paged.next_page_url" class="ml-auto inline-flex min-h-11 items-center underline">{{ t('shop.account.next') }}</Link>
            </nav>
        </div>
    </ShopLayout>
</template>
