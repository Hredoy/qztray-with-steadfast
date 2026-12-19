<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ShieldCheck } from 'lucide-vue-next';
import { computed, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import EmptyState from '@/components/app/EmptyState.vue';
import PageHeader from '@/components/app/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/AppLayout.vue';

interface UserRow { id: number; name: string; email: string; department_id: number | null; designation_id: number | null; role_ids: number[]; is_super: boolean }
interface RoleRow { id: number; name: string; label: string | null; users_count: number; locked: boolean; permissions: string[] }
interface Opt { id: number; name: string; users_count: number }
const props = defineProps<{
    users: UserRow[]; roles: RoleRow[]; departments: Opt[]; designations: Opt[];
    catalogue: Record<string, { name: string; label: string }[]>; canGrantSuper: boolean; superRoleId: number;
}>();
const { t, te } = useI18n();

// ---- users: add a person, or edit one's roles / department / designation, in one dialog ----
const userDialog = ref(false);
const editing = ref<UserRow | null>(null);
const userForm = useForm({ name: '', email: '', password: '', password_confirmation: '', role_ids: [] as number[], department_id: null as number | null, designation_id: null as number | null });
function newUser() {
    editing.value = null;
    userForm.reset();
    userForm.clearErrors();
    userDialog.value = true;
}
function editUser(u: UserRow) {
    userForm.reset();
    editing.value = u;
    userDialog.value = true;
    userForm.role_ids = [...u.role_ids];
    userForm.department_id = u.department_id;
    userForm.designation_id = u.designation_id;
    userForm.clearErrors();
}
const toggleRole = (id: number, on: boolean) => { userForm.role_ids = on ? [...new Set([...userForm.role_ids, id])] : userForm.role_ids.filter((x) => x !== id); };
function saveUser() {
    const url = editing.value ? route('settings.access.users.update', editing.value.id) : route('settings.access.users.store');
    userForm.post(url, { preserveScroll: true, onSuccess: () => { userDialog.value = false; userForm.reset(); } });
}
const roleLabel = (r: RoleRow) => r.label || r.name;
const rolesOf = (u: UserRow) => props.roles.filter((r) => u.role_ids.includes(r.id));

// ---- roles ----
const roleDialog = ref(false);
const editingRole = ref<RoleRow | null>(null);
const roleForm = useForm({ name: '', label: '', permissions: [] as string[] });
function newRole() { editingRole.value = null; roleForm.reset(); roleForm.clearErrors(); roleDialog.value = true; }
function editRole(r: RoleRow) { editingRole.value = r; roleForm.name = r.name; roleForm.label = r.label ?? ''; roleForm.permissions = [...r.permissions]; roleForm.clearErrors(); roleDialog.value = true; }
const togglePerm = (p: string, on: boolean) => { roleForm.permissions = on ? [...new Set([...roleForm.permissions, p])] : roleForm.permissions.filter((x) => x !== p); };
const toggleGroup = (g: string, on: boolean) => { const names = props.catalogue[g].map((p) => p.name); roleForm.permissions = on ? [...new Set([...roleForm.permissions, ...names])] : roleForm.permissions.filter((x) => !names.includes(x)); };
const groupAll = (g: string) => props.catalogue[g].every((p) => roleForm.permissions.includes(p.name));
function saveRole() {
    const opts = { preserveScroll: true, onSuccess: () => (roleDialog.value = false) };
    editingRole.value ? roleForm.put(route('settings.access.roles.update', editingRole.value.id), opts) : roleForm.post(route('settings.access.roles.store'), opts);
}
function deleteRole(r: RoleRow) {
    if (confirm(t('access.confirmDeleteRole', { name: roleLabel(r), n: r.users_count }))) router.delete(route('settings.access.roles.destroy', r.id), { preserveScroll: true });
}
const permLabel = (name: string, fallback: string) => (te(`access.perms.${name.replace('.', '_')}`) ? t(`access.perms.${name.replace('.', '_')}`) : fallback);

// ---- departments / designations ----
const newName = reactive<Record<string, string>>({ departments: '', designations: '' });
const lookupError = ref<string | null>(null);
function addLookup(kind: 'departments' | 'designations') {
    if (!newName[kind].trim()) return;
    router.post(route('settings.access.lookups.store', kind), { name: newName[kind] }, { preserveScroll: true, onSuccess: () => { newName[kind] = ''; lookupError.value = null; }, onError: (e) => (lookupError.value = e.name ?? null) });
}
function renameLookup(kind: 'departments' | 'designations', o: Opt) {
    const name = prompt(t('access.rename'), o.name);
    if (name && name.trim() && name !== o.name) router.put(route('settings.access.lookups.update', [kind, o.id]), { name }, { preserveScroll: true });
}
function removeLookup(kind: 'departments' | 'designations', o: Opt) {
    if (confirm(t('access.confirmDeleteLookup', { name: o.name, n: o.users_count }))) router.delete(route('settings.access.lookups.destroy', [kind, o.id]), { preserveScroll: true });
}
const lookups = computed(() => [['departments', props.departments], ['designations', props.designations]] as const);
const select = 'bg-background h-11 w-full rounded-md border px-2 text-sm sm:h-9';
</script>

<template>
    <Head :title="t('access.title')" />
    <AppLayout>
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-4 p-4">
            <PageHeader :title="t('access.title')" :description="t('access.description')" />

            <Tabs default-value="users">
                <TabsList class="flex w-full flex-wrap justify-start">
                    <TabsTrigger value="users">{{ t('access.users') }} ({{ users.length }})</TabsTrigger>
                    <TabsTrigger value="roles">{{ t('access.roles') }} ({{ roles.length }})</TabsTrigger>
                    <TabsTrigger value="org">{{ t('access.organisation') }}</TabsTrigger>
                </TabsList>

                <TabsContent value="users" class="mt-4 flex flex-col gap-3">
                    <div class="flex justify-end"><Button size="sm" @click="newUser">{{ t('access.addUser') }}</Button></div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead><tr class="text-muted-foreground text-left"><th class="p-2">{{ t('access.person') }}</th><th class="p-2">{{ t('access.rolesCol') }}</th><th class="p-2">{{ t('access.department') }}</th><th class="p-2">{{ t('access.designation') }}</th><th class="p-2"></th></tr></thead>
                            <tbody>
                                <tr v-for="u in users" :key="u.id" class="border-t align-top">
                                    <td class="p-2"><p class="font-medium">{{ u.name }}</p><p class="text-muted-foreground text-xs">{{ u.email }}</p></td>
                                    <td class="p-2"><span v-if="!rolesOf(u).length" class="text-muted-foreground">{{ t('access.noRole') }}</span><span v-for="r in rolesOf(u)" :key="r.id" class="mr-1 mb-1 inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"><ShieldCheck v-if="r.locked" class="size-3" aria-hidden="true" />{{ roleLabel(r) }}</span></td>
                                    <td class="p-2">{{ departments.find((d) => d.id === u.department_id)?.name ?? '—' }}</td>
                                    <td class="p-2">{{ designations.find((d) => d.id === u.designation_id)?.name ?? '—' }}</td>
                                    <td class="p-2 text-right"><Button size="sm" variant="outline" @click="editUser(u)">{{ t('access.edit') }}</Button></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </TabsContent>

                <TabsContent value="roles" class="mt-4 flex flex-col gap-3">
                    <div class="flex justify-end"><Button size="sm" @click="newRole">{{ t('access.newRole') }}</Button></div>
                    <EmptyState v-if="!roles.length" :title="t('access.noRoles')" />
                    <div v-for="r in roles" :key="r.id" class="rounded-xl border p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div><p class="flex items-center gap-1 font-medium"><ShieldCheck v-if="r.locked" class="size-4" aria-hidden="true" />{{ roleLabel(r) }} <span class="text-muted-foreground font-mono text-xs">{{ r.name }}</span></p><p class="text-muted-foreground text-xs">{{ t('access.peopleCount', { n: r.users_count }) }}</p></div>
                            <div v-if="!r.locked" class="flex gap-2"><Button size="sm" variant="outline" @click="editRole(r)">{{ t('access.edit') }}</Button><Button size="sm" variant="outline" class="text-destructive" @click="deleteRole(r)">{{ t('access.delete') }}</Button></div>
                        </div>
                        <p v-if="r.locked" class="text-muted-foreground mt-2 text-sm">{{ t('access.superNote') }}</p>
                        <ul v-else class="mt-2 flex flex-wrap gap-1">
                            <li v-if="!r.permissions.length" class="text-muted-foreground text-sm">{{ t('access.noPerms') }}</li>
                            <li v-for="p in r.permissions" :key="p" class="bg-muted rounded-full px-2 py-0.5 font-mono text-xs">{{ p }}</li>
                        </ul>
                    </div>
                </TabsContent>

                <TabsContent value="org" class="mt-4 grid gap-4 sm:grid-cols-2">
                    <section v-for="[kind, rows] in lookups" :key="kind" class="rounded-xl border p-3">
                        <h2 class="mb-2 text-sm font-semibold">{{ t(`access.${kind}`) }}</h2>
                        <ul class="mb-3 grid gap-1">
                            <li v-if="!rows.length" class="text-muted-foreground text-sm">{{ t('access.none') }}</li>
                            <li v-for="o in rows" :key="o.id" class="flex items-center justify-between gap-2 text-sm"><span>{{ o.name }} <span class="text-muted-foreground text-xs">({{ o.users_count }})</span></span>
                                <span class="flex gap-1"><Button size="sm" variant="ghost" @click="renameLookup(kind, o)">{{ t('access.rename') }}</Button><Button size="sm" variant="ghost" class="text-destructive" @click="removeLookup(kind, o)">{{ t('access.delete') }}</Button></span></li>
                        </ul>
                        <form class="flex gap-2" @submit.prevent="addLookup(kind)"><Input v-model="newName[kind]" class="h-11 sm:h-9" :placeholder="t('access.addPlaceholder')" :aria-label="t(`access.${kind}`)" /><Button type="submit" size="sm" class="h-11 sm:h-9">{{ t('access.add') }}</Button></form>
                    </section>
                    <p v-if="lookupError" class="text-destructive text-sm sm:col-span-2">{{ lookupError }}</p>
                </TabsContent>
            </Tabs>
        </div>

        <!-- Add or edit a person -->
        <Dialog :open="userDialog" @update:open="(o: boolean) => (userDialog = o)">
            <DialogContent class="max-h-[90vh] overflow-y-auto">
                <DialogHeader><DialogTitle>{{ editing ? editing.name : t('access.addUser') }}</DialogTitle></DialogHeader>
                <template v-if="!editing">
                    <label class="grid gap-1 text-sm">{{ t('access.name') }}<Input v-model="userForm.name" autocomplete="off" /><span v-if="userForm.errors.name" class="text-destructive">{{ userForm.errors.name }}</span></label>
                    <label class="grid gap-1 text-sm">{{ t('access.email') }}<Input v-model="userForm.email" type="email" autocomplete="off" /><span v-if="userForm.errors.email" class="text-destructive">{{ userForm.errors.email }}</span></label>
                    <label class="grid gap-1 text-sm">{{ t('access.password') }}<Input v-model="userForm.password" type="password" autocomplete="new-password" /><span v-if="userForm.errors.password" class="text-destructive">{{ userForm.errors.password }}</span></label>
                    <label class="grid gap-1 text-sm">{{ t('access.confirmPassword') }}<Input v-model="userForm.password_confirmation" type="password" autocomplete="new-password" /></label>
                </template>
                <fieldset class="grid gap-1 text-sm">
                    <legend class="mb-1 font-medium">{{ t('access.rolesCol') }}</legend>
                    <label v-for="r in roles" :key="r.id" class="flex items-center gap-2" :class="r.id === superRoleId && !canGrantSuper ? 'opacity-50' : ''">
                        <input type="checkbox" class="size-4" :checked="userForm.role_ids.includes(r.id)" :disabled="r.id === superRoleId && !canGrantSuper" @change="toggleRole(r.id, ($event.target as HTMLInputElement).checked)" />{{ roleLabel(r) }}
                    </label>
                    <p v-if="userForm.errors.roles" class="text-destructive">{{ userForm.errors.roles }}</p>
                </fieldset>
                <label class="grid gap-1 text-sm">{{ t('access.department') }}<select v-model="userForm.department_id" :class="select"><option :value="null">—</option><option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
                <label class="grid gap-1 text-sm">{{ t('access.designation') }}<select v-model="userForm.designation_id" :class="select"><option :value="null">—</option><option v-for="d in designations" :key="d.id" :value="d.id">{{ d.name }}</option></select></label>
                <DialogFooter><Button variant="outline" @click="userDialog = false">{{ t('fulfillment.close') }}</Button><Button :disabled="userForm.processing" @click="saveUser">{{ t('common.actions.save') }}</Button></DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Edit a role -->
        <Dialog :open="roleDialog" @update:open="(o: boolean) => (roleDialog = o)">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader><DialogTitle>{{ editingRole ? t('access.editRole') : t('access.newRole') }}</DialogTitle></DialogHeader>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-sm">{{ t('access.roleName') }}<Input v-model="roleForm.name" class="font-mono" placeholder="stock_clerk" /><span v-if="roleForm.errors.name" class="text-destructive">{{ roleForm.errors.name }}</span></label>
                    <label class="grid gap-1 text-sm">{{ t('access.roleLabel') }}<Input v-model="roleForm.label" placeholder="Stock clerk" /></label>
                </div>
                <div class="grid gap-3">
                    <fieldset v-for="(perms, g) in catalogue" :key="g" class="rounded-lg border p-3">
                        <legend class="px-1 text-sm font-semibold"><label class="flex items-center gap-2"><input type="checkbox" class="size-4" :checked="groupAll(String(g))" @change="toggleGroup(String(g), ($event.target as HTMLInputElement).checked)" />{{ te(`access.groups.${g}`) ? t(`access.groups.${g}`) : g }}</label></legend>
                        <label v-for="p in perms" :key="p.name" class="flex items-start gap-2 py-0.5 text-sm"><input type="checkbox" class="mt-0.5 size-4" :checked="roleForm.permissions.includes(p.name)" @change="togglePerm(p.name, ($event.target as HTMLInputElement).checked)" /><span>{{ permLabel(p.name, p.label) }} <span class="text-muted-foreground font-mono text-xs">{{ p.name }}</span></span></label>
                    </fieldset>
                    <p v-if="roleForm.errors.permissions || roleForm.errors.role" class="text-destructive text-sm">{{ roleForm.errors.permissions ?? roleForm.errors.role }}</p>
                </div>
                <DialogFooter><Button variant="outline" @click="roleDialog = false">{{ t('fulfillment.close') }}</Button><Button :disabled="roleForm.processing" @click="saveRole">{{ t('common.actions.save') }}</Button></DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
