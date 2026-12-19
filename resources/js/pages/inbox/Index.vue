<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { ArrowLeft, Paperclip } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/AppLayout.vue';

type Conversation = {
    id: number;
    channel: string;
    supports_templates: boolean;
    name: string | null;
    phone: string | null;
    unread_count: number;
    last_message_at: string | null;
    window_open: boolean;
    lead_status: string | null;
    lead_note: string | null;
    followup_at: string | null;
    marketing_opt_in: boolean;
    marketing_opt_in_source: string | null;
    customer: { id: number; name: string } | null;
    preview: string;
};
type Message = {
    id: number;
    direction: 'in' | 'out';
    type: string;
    body: string | null;
    status: string;
    error: string | null;
    has_media: boolean;
    media_name: string | null;
    sent_at: string | null;
};
type Template = { name: string; language: string; body: string };

const api = '/inbox/data';
const leadStatuses = ['new', 'interested', 'won', 'lost'];
const channelNames: Record<string, string> = { whatsapp: 'WhatsApp', messenger: 'Messenger', instagram: 'Instagram' };
const channelColours: Record<string, string> = { whatsapp: 'bg-green-100 text-green-800', messenger: 'bg-blue-100 text-blue-800', instagram: 'bg-pink-100 text-pink-800' };
const channelName = (key: string) => channelNames[key] ?? key;
const ticks: Record<string, string> = { sending: 'Sending…', sent: '✓', delivered: '✓✓', read: '✓✓ Read', failed: 'Failed' };

const chats = ref<Conversation[]>([]);
const page = ref(1);
const lastPage = ref(1);
const unreadOnly = ref(false);
const dueOnly = ref(false);
const leadFilter = ref('');
const search = ref('');
const channelFilter = ref('');
// Channels seen so far: the filter row stays put once a channel is chosen and the list narrows.
const seenChannels = ref<string[]>([]);

const selectedId = ref<number | null>(null);
const chat = ref<Conversation | null>(null);
const messages = ref<Message[]>([]);
const hasOlder = ref(false);
const thread = ref<HTMLElement>();
const showDetails = ref(false);

const text = ref('');
const file = ref<File | null>(null);
const fileInput = ref<HTMLInputElement>();
const templates = ref<Template[] | null>(null);
const templateIndex = ref(0);
const busy = ref(false);
const error = ref('');
const offline = ref(false);
const leadStatus = ref('');
const followupAt = ref('');
const leadNote = ref('');

const template = computed(() => templates.value?.[templateIndex.value]);
const title = (c: Conversation) => c.name || c.phone || 'Unknown';
const time = (iso: string | null) => (iso ? new Date(iso).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' }) : '');
const mediaUrl = (m: Message) => `${api}/messages/${m.id}/media`;

function problem(e: unknown): string {
    return axios.isAxiosError(e) ? (e.response?.data?.message ?? 'Could not reach the server.') : 'Something went wrong.';
}

async function loadChats(pageNumber = 1) {
    const filters = `${unreadOnly.value}|${dueOnly.value}|${leadFilter.value}|${search.value}|${channelFilter.value}`;
    const { data } = await axios.get(`${api}/conversations`, {
        params: {
            page: pageNumber,
            unread: unreadOnly.value ? 1 : undefined,
            followup: dueOnly.value ? 'due' : undefined,
            lead_status: leadFilter.value || undefined,
            search: search.value || undefined,
            channel: channelFilter.value || undefined,
        },
    });
    if (filters !== `${unreadOnly.value}|${dueOnly.value}|${leadFilter.value}|${search.value}|${channelFilter.value}`) return;

    for (const c of data.data as Conversation[]) if (!seenChannels.value.includes(c.channel)) seenChannels.value.push(c.channel);

    const ids = new Set<number>(data.data.map((c: Conversation) => c.id));
    if (pageNumber === 1) {
        // Keep the pages loaded with "Load more" underneath the refreshed first page.
        chats.value = page.value > 1 ? [...data.data, ...chats.value.filter((c) => !ids.has(c.id))] : data.data;
    } else {
        chats.value = [...chats.value.filter((c) => !ids.has(c.id)), ...data.data];
        page.value = pageNumber;
    }
    lastPage.value = data.last_page;
}

function merge(incoming: Message[]) {
    const byId = new Map(messages.value.map((m) => [m.id, m]));
    incoming.forEach((m) => byId.set(m.id, m));
    messages.value = [...byId.values()].sort((a, b) => (a.sent_at ?? '').localeCompare(b.sent_at ?? '') || a.id - b.id);
}

async function scrollToEnd() {
    await nextTick();
    if (thread.value) thread.value.scrollTop = thread.value.scrollHeight;
}

async function loadThread(before?: number) {
    const id = selectedId.value;
    if (!id) return;
    const el = thread.value;
    const atEnd = !el || el.scrollHeight - el.scrollTop - el.clientHeight < 80;
    const last = messages.value.at(-1)?.id;

    const { data } = await axios.get(`${api}/conversations/${id}`, { params: { before } });
    if (selectedId.value !== id) return;

    const first = !chat.value;
    chat.value = data.conversation;
    if (first) {
        leadStatus.value = data.conversation.lead_status ?? '';
        leadNote.value = data.conversation.lead_note ?? '';
        followupAt.value = data.conversation.followup_at ?? '';
    }
    if (first || before) hasOlder.value = data.messages.length === 50;
    merge(data.messages);
    if (first || (!before && atEnd && messages.value.at(-1)?.id !== last)) await scrollToEnd();
}

async function open(c: Conversation) {
    selectedId.value = c.id;
    chat.value = null;
    messages.value = [];
    text.value = '';
    clearFile();
    error.value = '';
    showDetails.value = false;
    linkName.value = linkPhone.value = '';
    try {
        await loadThread();
        if (c.unread_count) {
            c.unread_count = 0;
            router.reload({ only: ['inboxUnread'] });
        }
    } catch (e) {
        error.value = problem(e);
    }
}

async function refresh() {
    try {
        await Promise.all([loadChats(), loadThread()]);
        offline.value = false;
    } catch {
        offline.value = true;
    }
}

let timer: number | undefined;
let stopped = false;
async function poll() {
    if (!document.hidden) await refresh();
    if (!stopped) timer = window.setTimeout(poll, 5000);
}
onMounted(poll);
onBeforeUnmount(() => {
    stopped = true;
    window.clearTimeout(timer);
});

watch([unreadOnly, dueOnly, leadFilter, search, channelFilter], () => {
    page.value = 1;
    chats.value = [];
    loadChats().catch(() => (offline.value = true));
});

watch(
    () => chat.value?.window_open,
    async (isOpen) => {
        if (isOpen !== false || templates.value || !chat.value?.supports_templates) return;
        try {
            templates.value = (await axios.get(`${api}/templates`)).data.data;
        } catch (e) {
            error.value = problem(e);
        }
    },
);

/** Runs one action on the open chat; typed text stays put when it fails. */
async function act(run: (id: number) => Promise<void>) {
    const id = selectedId.value;
    if (!id || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await run(id);
    } catch (e) {
        error.value = problem(e);
    } finally {
        busy.value = false;
    }
}

function clearFile() {
    file.value = null;
    if (fileInput.value) fileInput.value.value = '';
}

async function sent(id: number, message: Message) {
    if (selectedId.value !== id) return;
    merge([message]);
    await scrollToEnd();
}

const send = () =>
    act(async (id) => {
        if (!text.value.trim() && !file.value) return;
        const form = new FormData();
        if (text.value.trim()) form.append('text', text.value);
        if (file.value) form.append('file', file.value);
        const { data } = await axios.post(`${api}/conversations/${id}/messages`, form);
        if (selectedId.value === id) {
            text.value = '';
            clearFile();
        }
        await sent(id, data.message);
    });

const sendTemplate = () =>
    act(async (id) => {
        if (!template.value) return;
        const { name, language } = template.value;
        const { data } = await axios.post(`${api}/conversations/${id}/template`, { name, language });
        await sent(id, data.message);
    });

const retry = (m: Message) =>
    act(async (id) => {
        const { data } = await axios.post(`${api}/messages/${m.id}/retry`);
        await sent(id, data.message);
    });

const saveLead = () =>
    act(async (id) => {
        const { data } = await axios.put(`${api}/conversations/${id}/lead`, {
            lead_status: leadStatus.value || null,
            lead_note: leadNote.value || null,
            followup_at: followupAt.value || null,
        });
        if (selectedId.value === id) chat.value = data.conversation;
    });

const setMarketing = (optIn: boolean) =>
    act(async (id) => {
        const { data } = await axios.put(`${api}/conversations/${id}/marketing`, { opt_in: optIn });
        if (selectedId.value === id) chat.value = data.conversation;
    });

// Local date as Y-m-d, compared as text with the server's Y-m-d.
const isDue = (c: Conversation) => !!c.followup_at && c.followup_at <= new Date().toLocaleDateString('en-CA');

// Same rule as the server: only non-WhatsApp chats without a number ask for one.
const needsPhone = (c: Conversation | null) => !!c && c.channel !== 'whatsapp' && !c.phone;
const linkPhone = ref('');
const linkName = ref('');
const createCustomer = () =>
    act(async (id) => {
        // Chats without a number (Messenger, Instagram) need one typed in.
        const body = needsPhone(chat.value) ? { name: linkName.value || chat.value?.name || '', phone: linkPhone.value } : {};
        const { data } = await axios.post(`${api}/conversations/${id}/customer`, body);
        if (selectedId.value === id) chat.value = data.conversation;
    });

const selectClass = 'border-input bg-background h-9 rounded-md border px-2 text-sm';
</script>

<template>
    <AppLayout :breadcrumbs="[{ title: 'Inbox', href: '/inbox' }]">
        <Head title="Inbox" />

        <div class="relative flex h-[calc(100dvh-6rem)] min-h-0 overflow-hidden">
            <!-- Chat list -->
            <aside class="w-full flex-col border-r md:flex md:w-80" :class="selectedId ? 'hidden' : 'flex'">
                <div class="space-y-2 border-b p-3">
                    <Input v-model="search" placeholder="Search name or number" aria-label="Search chats" />
                    <div class="flex items-center gap-2 text-sm">
                        <label class="flex items-center gap-1"><input v-model="unreadOnly" type="checkbox" /> Unread</label>
                        <label class="flex items-center gap-1"><input v-model="dueOnly" type="checkbox" /> Due</label>
                        <select v-model="leadFilter" :class="[selectClass, 'ml-auto capitalize']" aria-label="Lead status">
                            <option value="">All chats</option>
                            <option v-for="s in leadStatuses" :key="s" :value="s">{{ s }}</option>
                        </select>
                    </div>
                    <div v-if="seenChannels.length > 1" class="flex flex-wrap gap-1 text-xs" role="group" aria-label="Channel">
                        <button
                            v-for="k in ['', ...seenChannels]"
                            :key="k"
                            type="button"
                            class="rounded-full border px-2 py-0.5"
                            :class="{ 'bg-primary text-primary-foreground': channelFilter === k }"
                            :aria-pressed="channelFilter === k"
                            @click="channelFilter = k"
                        >
                            {{ k ? channelName(k) : 'All channels' }}
                        </button>
                    </div>
                    <p v-if="offline" class="text-destructive text-xs" role="status">Not updating. Check the connection or reload the page.</p>
                </div>
                <ul class="min-h-0 flex-1 overflow-y-auto">
                    <li v-for="c in chats" :key="c.id">
                        <button type="button" class="hover:bg-muted w-full border-b px-3 py-2 text-left" :class="{ 'bg-muted': c.id === selectedId }" @click="open(c)">
                            <span class="flex items-center gap-2">
                                <span class="truncate font-medium">{{ title(c) }}</span>
                                <span class="rounded px-1 text-xs" :class="channelColours[c.channel]">{{ channelName(c.channel) }}</span>
                                <span v-if="c.lead_status" class="bg-secondary rounded px-1 text-xs capitalize">{{ c.lead_status }}</span>
                                <span v-if="isDue(c)" class="bg-destructive text-destructive-foreground rounded px-1 text-xs">Due</span>
                                <span v-if="c.unread_count" class="bg-primary text-primary-foreground ml-auto rounded-full px-2 text-xs">{{ c.unread_count }}</span>
                            </span>
                            <span class="text-muted-foreground block truncate text-sm">{{ c.preview }}</span>
                            <span class="text-muted-foreground block text-xs">{{ time(c.last_message_at) }}</span>
                        </button>
                    </li>
                    <li v-if="!chats.length" class="text-muted-foreground p-4 text-sm">No chats.</li>
                    <li v-if="page < lastPage" class="p-2"><Button variant="ghost" class="w-full" @click="loadChats(page + 1)">Load more</Button></li>
                </ul>
            </aside>

            <!-- Thread -->
            <section class="min-w-0 flex-1 flex-col md:flex" :class="selectedId ? 'flex' : 'hidden'">
                <p v-if="!chat" class="text-muted-foreground m-auto text-sm">{{ error || (selectedId ? 'Loading…' : 'Select a chat.') }}</p>
                <template v-else>
                    <header class="flex items-center gap-2 border-b p-3">
                        <Button variant="ghost" size="icon" class="md:hidden" aria-label="Back to chats" @click="selectedId = null"><ArrowLeft class="size-4" /></Button>
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ title(chat) }}</p>
                            <p class="text-muted-foreground text-xs">
                                <span class="mr-1 rounded px-1" :class="channelColours[chat.channel]">{{ channelName(chat.channel) }}</span>{{ chat.phone }}
                            </p>
                        </div>
                        <Button variant="outline" size="sm" class="ml-auto xl:hidden" @click="showDetails = !showDetails">{{ showDetails ? 'Chat' : 'Lead' }}</Button>
                    </header>

                    <div ref="thread" class="min-h-0 flex-1 space-y-2 overflow-y-auto p-3">
                        <Button v-if="hasOlder" variant="ghost" size="sm" class="w-full" @click="loadThread(messages[0]?.id)">Load older messages</Button>
                        <div v-for="m in messages" :key="m.id" class="flex" :class="m.direction === 'out' ? 'justify-end' : 'justify-start'">
                            <div class="max-w-[80%] rounded-lg px-3 py-2 text-sm" :class="m.direction === 'out' ? 'bg-primary/10' : 'bg-muted'">
                                <template v-if="m.has_media">
                                    <a v-if="m.type === 'image'" :href="mediaUrl(m)" target="_blank" rel="noopener"><img :src="mediaUrl(m)" alt="Photo" class="max-h-64 rounded" /></a>
                                    <audio v-else-if="m.type === 'audio'" :src="mediaUrl(m)" controls class="max-w-full" />
                                    <video v-else-if="m.type === 'video'" :src="mediaUrl(m)" controls class="max-h-64 rounded" />
                                    <a v-else :href="mediaUrl(m)" target="_blank" rel="noopener" class="underline">{{ m.media_name || 'Open file' }}</a>
                                </template>
                                <p v-else-if="['image', 'audio', 'video', 'document'].includes(m.type)" class="text-muted-foreground italic">{{ m.media_name || m.type }} (not downloaded yet)</p>
                                <p v-if="m.body" class="whitespace-pre-wrap break-words">{{ m.body }}</p>
                                <p class="text-muted-foreground mt-1 text-right text-xs">
                                    {{ time(m.sent_at) }}<span v-if="m.direction === 'out'"> · {{ ticks[m.status] }}</span>
                                </p>
                                <p v-if="m.status === 'failed'" class="text-destructive text-xs">
                                    {{ m.error }} <button type="button" class="font-medium underline" :disabled="busy" @click="retry(m)">Retry</button>
                                </p>
                            </div>
                        </div>
                    </div>

                    <footer class="space-y-2 border-t p-3">
                        <p v-if="error" class="text-destructive text-sm" role="alert">{{ error }}</p>
                        <form v-if="chat.window_open" class="space-y-2" @submit.prevent="send">
                            <p v-if="file" class="text-sm">{{ file.name }} <button type="button" class="underline" @click="clearFile">Remove</button></p>
                            <div class="flex items-end gap-2">
                                <input ref="fileInput" type="file" class="hidden" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx,.xls,.xlsx,.txt" @change="file = ($event.target as HTMLInputElement).files?.[0] ?? null" />
                                <Button type="button" variant="outline" size="icon" aria-label="Attach a file" @click="fileInput?.click()"><Paperclip class="size-4" /></Button>
                                <textarea
                                    v-model="text"
                                    rows="2"
                                    maxlength="4096"
                                    aria-label="Message"
                                    placeholder="Type a reply"
                                    class="border-input bg-background min-w-0 flex-1 resize-none rounded-md border px-3 py-2 text-sm"
                                    @keydown.enter.exact="(e) => !e.isComposing && (e.preventDefault(), send())"
                                />
                                <Button type="submit" :disabled="busy || (!text.trim() && !file)">Send</Button>
                            </div>
                        </form>
                        <p v-else-if="!chat.supports_templates" class="text-muted-foreground text-sm">
                            The reply window has closed. You can answer when the customer writes again.
                        </p>
                        <div v-else class="space-y-2 text-sm">
                            <p class="text-muted-foreground">More than 24 hours since the customer wrote, so only an approved template can be sent.</p>
                            <div v-if="templates?.length" class="flex flex-wrap items-center gap-2">
                                <select v-model="templateIndex" :class="selectClass" aria-label="Template">
                                    <option v-for="(t, i) in templates" :key="t.name + t.language" :value="i">{{ t.name }} ({{ t.language }})</option>
                                </select>
                                <Button :disabled="busy" @click="sendTemplate">Send template</Button>
                                <p class="basis-full">{{ template?.body }}</p>
                            </div>
                            <p v-else-if="templates">No approved templates without variables. Add one in WhatsApp Manager.</p>
                        </div>
                    </footer>
                </template>
            </section>

            <!-- Lead and customer -->
            <aside v-if="chat" class="bg-background space-y-3 overflow-y-auto border-l p-3 xl:static xl:block xl:w-64" :class="showDetails ? 'absolute inset-x-0 top-16 bottom-0 z-10 md:left-80' : 'hidden'">
                <div>
                    <p class="text-sm font-medium">Customer</p>
                    <a v-if="chat.customer" href="/customers" class="text-sm underline">{{ chat.customer.name }}</a>
                    <div v-else class="space-y-2">
                        <template v-if="needsPhone(chat)">
                            <Input v-model="linkName" placeholder="Name" aria-label="Customer name" />
                            <Input v-model="linkPhone" type="tel" placeholder="Phone, e.g. 01712345678" aria-label="Customer phone" />
                        </template>
                        <Button variant="outline" size="sm" :disabled="busy" @click="createCustomer">{{ needsPhone(chat) ? 'Link customer' : 'Create customer' }}</Button>
                    </div>
                </div>
                <label class="block text-sm font-medium">
                    Lead
                    <select v-model="leadStatus" :class="[selectClass, 'mt-1 w-full capitalize']">
                        <option value="">Not a lead</option>
                        <option v-for="s in leadStatuses" :key="s" :value="s">{{ s }}</option>
                    </select>
                </label>
                <label class="block text-sm font-medium">
                    Follow-up date
                    <Input v-model="followupAt" type="date" class="mt-1" />
                </label>
                <label class="block text-sm font-medium">
                    Note
                    <textarea v-model="leadNote" rows="4" maxlength="2000" class="border-input bg-background mt-1 w-full rounded-md border px-3 py-2 text-sm font-normal" />
                </label>
                <Button size="sm" :disabled="busy" @click="saveLead">Save lead</Button>
                <label class="flex items-start gap-2 text-sm font-medium">
                    <input type="checkbox" class="mt-1" :checked="chat.marketing_opt_in" :disabled="busy" @change="setMarketing(($event.target as HTMLInputElement).checked)" />
                    <span>
                        Customer agreed to receive offers
                        <span v-if="chat.marketing_opt_in" class="text-muted-foreground block text-xs font-normal">{{ chat.marketing_opt_in_source === 'delivery_form' ? 'via delivery form' : 'recorded by staff' }}</span>
                        <span class="text-muted-foreground block text-xs font-normal">Recording only. Nothing is sent automatically.</span>
                    </span>
                </label>
            </aside>
        </div>
    </AppLayout>
</template>
