<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import BusinessSettingLayout from '@/layouts/settings/BusinessSettingLayout.vue';

type SteadfastCreds = {
    is_enabled: boolean;
    base_url: string;
    api_key: string;
    secret_key: string;
    store_name: string;
    store_id: string;
};

type PathaoCreds = {
    is_enabled: boolean;
    base_url: string;
    client_id: string;
    client_secret: string;
    username: string;
    password: string;
    store_id: string;
    store_name: string;
    webhook_secret: string;
};

type CarrybeeCreds = {
    is_enabled: boolean;
    base_url: string;
    client_id: string;
    client_secret: string;
    client_context: string;
    store_id: string;
    store_name: string;
    webhook_secret: string;
};

type WhatsappCreds = {
    is_enabled: boolean;
    access_token: string;
    phone_number_id: string;
    business_account_id: string;
    app_secret: string;
    verify_token: string;
};

type MetaCreds = {
    is_enabled: boolean;
    page_access_token: string;
    page_id: string;
    instagram_account_id: string;
    app_secret: string;
    verify_token: string;
};

const props = defineProps<{
    whatsappCloud: WhatsappCreds;
    whatsappWebhookUrl: string;
    metaPages: MetaCreds;
    metaWebhookUrl: string;
    steadfast: SteadfastCreds;
    pathaoCourier: PathaoCreds;
    carrybee: CarrybeeCreds;
    status?: string;
}>();

const steadfastForm = useForm({
    is_enabled: props.steadfast.is_enabled,
    base_url: props.steadfast.base_url,
    api_key: props.steadfast.api_key,
    secret_key: props.steadfast.secret_key,
    store_name: props.steadfast.store_name,
    store_id: props.steadfast.store_id,
});

function submitSteadfast() {
    steadfastForm.put(route('business-settings.integrations.steadfast'));
}

const pathaoForm = useForm({
    is_enabled: props.pathaoCourier.is_enabled,
    base_url: props.pathaoCourier.base_url,
    client_id: props.pathaoCourier.client_id,
    client_secret: props.pathaoCourier.client_secret,
    username: props.pathaoCourier.username,
    password: props.pathaoCourier.password,
    store_id: props.pathaoCourier.store_id,
    store_name: props.pathaoCourier.store_name,
    webhook_secret: props.pathaoCourier.webhook_secret,
});

function submitPathao() {
    pathaoForm.put(route('business-settings.integrations.pathao-courier'));
}

const webhookUrl = `${window.location.origin}/api/webhooks/pathao`;

const carrybeeForm = useForm({
    is_enabled: props.carrybee.is_enabled,
    base_url: props.carrybee.base_url,
    client_id: props.carrybee.client_id,
    client_secret: props.carrybee.client_secret,
    client_context: props.carrybee.client_context,
    store_id: props.carrybee.store_id,
    store_name: props.carrybee.store_name,
    webhook_secret: props.carrybee.webhook_secret,
});

function submitCarrybee() {
    carrybeeForm.put(route('business-settings.integrations.carrybee'));
}

const whatsappForm = useForm({ ...props.whatsappCloud });
const whatsappFields = [
    { key: 'access_token', label: 'Access token (system user, permanent)', secret: true },
    { key: 'phone_number_id', label: 'Phone number ID', secret: false },
    { key: 'business_account_id', label: 'WhatsApp Business account ID', secret: false },
    { key: 'app_secret', label: 'App secret', secret: true },
    { key: 'verify_token', label: 'Webhook verify token (any long random text you choose)', secret: true },
] as const;

function submitWhatsapp() {
    whatsappForm.put(route('business-settings.integrations.whatsapp'));
}

function testWhatsapp() {
    router.post(route('business-settings.integrations.whatsapp.test'), {}, { preserveScroll: true });
}

const metaForm = useForm({ ...props.metaPages });
const metaFields = [
    { key: 'page_access_token', label: 'Page access token (long-lived)', secret: true },
    { key: 'page_id', label: 'Facebook Page ID', secret: false },
    { key: 'instagram_account_id', label: 'Instagram account ID (optional, turns on Instagram messages)', secret: false },
    { key: 'app_secret', label: 'App secret', secret: true },
    { key: 'verify_token', label: 'Webhook verify token (any long random text you choose)', secret: true },
] as const;

function submitMeta() {
    metaForm.put(route('business-settings.integrations.meta'));
}

function testMeta() {
    router.post(route('business-settings.integrations.meta.test'), {}, { preserveScroll: true });
}

const carrybeeWebhookUrl = `${window.location.origin}/api/webhooks/carrybee`;
</script>

<template>
    <AppLayout>
        <Head title="Integrations" />

        <BusinessSettingLayout>
            <div class="flex flex-col space-y-12">
                <!-- Steadfast -->
                <div class="flex flex-col space-y-6">
                    <Heading
                        variant="small"
                        title="Steadfast Courier"
                        description="Credentials used to book Steadfast orders and check delivery status"
                    />

                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="steadfast_enabled"
                            :checked="steadfastForm.is_enabled"
                            @update:checked="(v: boolean) => (steadfastForm.is_enabled = v)"
                        />
                        <Label for="steadfast_enabled">Enabled</Label>
                    </div>

                    <div class="grid gap-2">
                        <Label>Base URL</Label>
                        <Input v-model="steadfastForm.base_url" placeholder="https://portal.steadfast.com.bd/api/v1" />
                        <InputError :message="steadfastForm.errors.base_url" />
                    </div>

                    <div class="grid gap-2">
                        <Label>API Key</Label>
                        <Input v-model="steadfastForm.api_key" placeholder="Leave unchanged to keep current key" autocomplete="off" />
                        <InputError :message="steadfastForm.errors.api_key" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Secret Key</Label>
                        <Input v-model="steadfastForm.secret_key" type="password" placeholder="Leave unchanged to keep current key" autocomplete="off" />
                        <InputError :message="steadfastForm.errors.secret_key" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store Name (printed on packaging slip)</Label>
                        <Input v-model="steadfastForm.store_name" placeholder="Happy Pixel" />
                        <InputError :message="steadfastForm.errors.store_name" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store ID (printed on packaging slip)</Label>
                        <Input v-model="steadfastForm.store_id" placeholder="1669042" />
                        <InputError :message="steadfastForm.errors.store_id" />
                    </div>

                    <div class="flex items-center gap-4">
                        <Button @click="submitSteadfast" :disabled="steadfastForm.processing">Save</Button>
                        <p v-if="steadfastForm.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
                        <p v-if="status === 'steadfast-updated'" class="text-sm text-green-600">Settings updated.</p>
                    </div>
                </div>

                <!-- Pathao Courier -->
                <div class="flex flex-col space-y-6 border-t pt-12">
                    <Heading
                        variant="small"
                        title="Pathao Courier"
                        description="Merchant API credentials used to book Pathao orders and receive delivery webhooks"
                    />

                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="pathao_enabled"
                            :checked="pathaoForm.is_enabled"
                            @update:checked="(v: boolean) => (pathaoForm.is_enabled = v)"
                        />
                        <Label for="pathao_enabled">Enabled</Label>
                    </div>

                    <div class="grid gap-2">
                        <Label>Base URL</Label>
                        <Input v-model="pathaoForm.base_url" placeholder="https://courier-api-sandbox.pathao.com" />
                        <InputError :message="pathaoForm.errors.base_url" />
                        <p class="text-xs text-muted-foreground">Use the sandbox URL for testing, switch to the live URL Pathao gives you when going live.</p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Client ID</Label>
                        <Input v-model="pathaoForm.client_id" autocomplete="off" />
                        <InputError :message="pathaoForm.errors.client_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Client Secret</Label>
                        <Input v-model="pathaoForm.client_secret" type="password" placeholder="Leave unchanged to keep current secret" autocomplete="off" />
                        <InputError :message="pathaoForm.errors.client_secret" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Merchant Username (email)</Label>
                        <Input v-model="pathaoForm.username" autocomplete="off" />
                        <InputError :message="pathaoForm.errors.username" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Merchant Password</Label>
                        <Input v-model="pathaoForm.password" type="password" placeholder="Leave unchanged to keep current password" autocomplete="off" />
                        <InputError :message="pathaoForm.errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store ID</Label>
                        <Input v-model="pathaoForm.store_id" placeholder="Store ID from your Pathao Merchant Panel" />
                        <InputError :message="pathaoForm.errors.store_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store Name (printed on packaging slip)</Label>
                        <Input v-model="pathaoForm.store_name" placeholder="Store name from your Pathao Merchant Panel" />
                        <InputError :message="pathaoForm.errors.store_name" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Webhook Secret</Label>
                        <Input v-model="pathaoForm.webhook_secret" type="password" placeholder="Secret shown when creating a webhook in the Merchant Panel" autocomplete="off" />
                        <InputError :message="pathaoForm.errors.webhook_secret" />
                    </div>

                    <div class="grid gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                        <span class="font-medium">Webhook URL to register with Pathao</span>
                        <code class="break-all text-xs">{{ webhookUrl }}</code>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button @click="submitPathao" :disabled="pathaoForm.processing">Save</Button>
                        <p v-if="pathaoForm.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
                        <p v-if="status === 'pathao-courier-updated'" class="text-sm text-green-600">Settings updated.</p>
                    </div>
                </div>

                <!-- Carrybee Courier -->
                <div class="flex flex-col space-y-6 border-t pt-12">
                    <Heading
                        variant="small"
                        title="Carrybee Courier"
                        description="Merchant API credentials used to book Carrybee orders and receive delivery webhooks"
                    />

                    <div class="flex items-center gap-2">
                        <Checkbox
                            id="carrybee_enabled"
                            :checked="carrybeeForm.is_enabled"
                            @update:checked="(v: boolean) => (carrybeeForm.is_enabled = v)"
                        />
                        <Label for="carrybee_enabled">Enabled</Label>
                    </div>

                    <div class="grid gap-2">
                        <Label>Base URL</Label>
                        <Input v-model="carrybeeForm.base_url" placeholder="https://sandbox.carrybee.com" />
                        <InputError :message="carrybeeForm.errors.base_url" />
                        <p class="text-xs text-muted-foreground">Use the sandbox URL for testing, switch to https://developers.carrybee.com when going live.</p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Client ID</Label>
                        <Input v-model="carrybeeForm.client_id" autocomplete="off" />
                        <InputError :message="carrybeeForm.errors.client_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Client Secret</Label>
                        <Input v-model="carrybeeForm.client_secret" type="password" placeholder="Leave unchanged to keep current secret" autocomplete="off" />
                        <InputError :message="carrybeeForm.errors.client_secret" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Client Context</Label>
                        <Input v-model="carrybeeForm.client_context" type="password" placeholder="Leave unchanged to keep current value" autocomplete="off" />
                        <InputError :message="carrybeeForm.errors.client_context" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store ID</Label>
                        <Input v-model="carrybeeForm.store_id" placeholder="Store ID from your Carrybee Merchant Panel" />
                        <InputError :message="carrybeeForm.errors.store_id" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Store Name (printed on packaging slip)</Label>
                        <Input v-model="carrybeeForm.store_name" placeholder="Store name from your Carrybee Merchant Panel" />
                        <InputError :message="carrybeeForm.errors.store_name" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Webhook Secret</Label>
                        <Input v-model="carrybeeForm.webhook_secret" type="password" placeholder="Secret shown when registering the webhook in the Merchant Panel" autocomplete="off" />
                        <InputError :message="carrybeeForm.errors.webhook_secret" />
                    </div>

                    <div class="grid gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                        <span class="font-medium">Webhook URL to register with Carrybee</span>
                        <code class="break-all text-xs">{{ carrybeeWebhookUrl }}</code>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button @click="submitCarrybee" :disabled="carrybeeForm.processing">Save</Button>
                        <p v-if="carrybeeForm.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
                        <p v-if="status === 'carrybee-updated'" class="text-sm text-green-600">Settings updated.</p>
                    </div>
                </div>

                <!-- WhatsApp Cloud API -->
                <div class="flex flex-col space-y-6 border-t pt-12">
                    <Heading
                        variant="small"
                        title="WhatsApp Cloud API"
                        description="Receive and reply to WhatsApp messages in the Inbox"
                    />

                    <div class="flex items-center gap-2">
                        <Checkbox id="whatsapp_enabled" v-model="whatsappForm.is_enabled" />
                        <Label for="whatsapp_enabled">Enabled</Label>
                    </div>

                    <div v-for="field in whatsappFields" :key="field.key" class="grid gap-2">
                        <Label :for="`whatsapp_${field.key}`">{{ field.label }}</Label>
                        <Input
                            :id="`whatsapp_${field.key}`"
                            v-model="whatsappForm[field.key]"
                            :type="field.secret ? 'password' : 'text'"
                            autocomplete="off"
                        />
                        <InputError :message="whatsappForm.errors[field.key]" />
                    </div>

                    <div class="grid gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                        <span class="font-medium">Webhook callback URL to enter in the Meta app</span>
                        <code class="break-all text-xs">{{ whatsappWebhookUrl }}</code>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button @click="submitWhatsapp" :disabled="whatsappForm.processing">Save</Button>
                        <Button variant="outline" @click="testWhatsapp">Test connection</Button>
                        <p v-if="whatsappForm.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
                    </div>
                </div>

                <!-- Facebook & Instagram -->
                <div class="flex flex-col space-y-6 border-t pt-12">
                    <Heading
                        variant="small"
                        title="Facebook & Instagram"
                        description="Receive and reply to Messenger and Instagram messages in the Inbox"
                    />

                    <div class="flex items-center gap-2">
                        <Checkbox id="meta_enabled" v-model="metaForm.is_enabled" />
                        <Label for="meta_enabled">Enabled</Label>
                    </div>

                    <div v-for="field in metaFields" :key="field.key" class="grid gap-2">
                        <Label :for="`meta_${field.key}`">{{ field.label }}</Label>
                        <Input
                            :id="`meta_${field.key}`"
                            v-model="metaForm[field.key]"
                            :type="field.secret ? 'password' : 'text'"
                            autocomplete="off"
                        />
                        <InputError :message="metaForm.errors[field.key]" />
                    </div>

                    <div class="grid gap-2 rounded-lg border bg-muted/40 p-3 text-sm">
                        <span class="font-medium">Webhook callback URL to enter in the Meta app</span>
                        <code class="break-all text-xs">{{ metaWebhookUrl }}</code>
                    </div>

                    <div class="flex items-center gap-4">
                        <Button @click="submitMeta" :disabled="metaForm.processing">Save</Button>
                        <Button variant="outline" @click="testMeta">Test connection</Button>
                        <p v-if="metaForm.recentlySuccessful" class="text-sm text-green-600">Saved.</p>
                    </div>
                </div>
            </div>
        </BusinessSettingLayout>
    </AppLayout>
</template>
