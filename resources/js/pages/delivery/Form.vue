<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

// Public page: no account, no customer data. `state` is all the server tells it.
defineProps<{ state: 'form' | 'done' | 'invalid' }>();

const form = useForm({
    name: '',
    phone: '',
    address: '',
    thana: '',
    district: '',
    marketing_opt_in: false,
    website: '', // honeypot: people never see it
});

const submit = () => form.post(window.location.pathname);

const fields = [
    { key: 'name', label: 'Name / নাম', type: 'text', autocomplete: 'name' },
    { key: 'phone', label: 'Phone / ফোন', type: 'tel', autocomplete: 'tel' },
    { key: 'address', label: 'Address / ঠিকানা', type: 'text', autocomplete: 'street-address' },
    { key: 'thana', label: 'Thana / থানা', type: 'text', autocomplete: 'off' },
    { key: 'district', label: 'District / জেলা', type: 'text', autocomplete: 'off' },
] as const;
</script>

<template>
    <Head title="Delivery details" />
    <div class="flex min-h-svh items-center justify-center bg-background p-6">
        <div class="w-full max-w-sm space-y-6">
            <p v-if="state === 'invalid'" class="text-center text-sm">
                This link is no longer valid. Please ask us to send a new one.
            </p>
            <p v-else-if="state === 'done'" class="text-center text-sm">
                Thank you. We received your delivery details. / ধন্যবাদ, আমরা আপনার তথ্য পেয়েছি।
            </p>
            <form v-else class="space-y-4" @submit.prevent="submit">
                <h1 class="text-center text-xl font-medium">Delivery details / ডেলিভারির তথ্য</h1>
                <div v-for="f in fields" :key="f.key" class="grid gap-2">
                    <Label :for="f.key">{{ f.label }}</Label>
                    <Input :id="f.key" v-model="form[f.key]" :type="f.type" :autocomplete="f.autocomplete" required />
                    <p v-if="form.errors[f.key]" class="text-sm text-red-600">{{ form.errors[f.key] }}</p>
                </div>
                <div class="absolute -left-[9999px]" aria-hidden="true">
                    <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" />
                </div>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.marketing_opt_in" type="checkbox" class="mt-1" />
                    <span>I agree to receive offers and updates from this shop. (optional)</span>
                </label>
                <Button class="w-full" :disabled="form.processing">Send / পাঠান</Button>
            </form>
        </div>
    </div>
</template>
