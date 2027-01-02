<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { visibleNavGroups } from '@/navigation/nav';

const { t } = useI18n();
const { isCurrentUrl } = useCurrentUrl();
const page = usePage();
// The inbox is not an env flag: it appears once a channel is connected and the user may use it.
const groups = computed(() => visibleNavGroups({ ...page.props.flags, inbox: page.props.inbox === true, webOrders: page.props.webOrders === true, campaigns: page.props.campaigns === true, payroll: page.props.payroll === true }));
const badges = computed<Record<string, number>>(() => ({ '/inbox': Number(page.props.inboxUnread ?? 0), '/web-orders': Number(page.props.webOrdersPending ?? 0), '/notifications': Number(page.props.notificationsUnread ?? 0) }));
</script>

<template>
    <template v-for="group in groups" :key="group.id">
        <SidebarGroup v-if="!group.collapsible" class="px-2 py-0">
            <SidebarGroupLabel>{{ t(group.labelKey) }}</SidebarGroupLabel>
            <SidebarMenu>
                <SidebarMenuItem v-for="item in group.items" :key="item.href">
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(item.href)"
                        :tooltip="t(item.labelKey)"
                    >
                        <Link :href="item.href">
                            <component :is="item.icon" v-if="item.icon" />
                            <span>{{ t(item.labelKey) }}</span>
                            <span v-if="badges[item.href]" class="bg-primary text-primary-foreground ml-auto rounded-full px-2 text-xs">{{ badges[item.href] }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>

        <SidebarGroup v-else class="px-2 py-0">
            <SidebarMenu>
                <Collapsible
                    as-child
                    :default-open="group.items.some((i) => isCurrentUrl(i.href))"
                    class="group/collapsible"
                >
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton :tooltip="t(group.labelKey)">
                                <component :is="group.icon" v-if="group.icon" />
                                <span>{{ t(group.labelKey) }}</span>
                                <ChevronRight
                                    class="ml-auto transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub>
                                <SidebarMenuSubItem
                                    v-for="item in group.items"
                                    :key="item.href"
                                >
                                    <SidebarMenuSubButton
                                        as-child
                                        :is-active="isCurrentUrl(item.href)"
                                    >
                                        <Link :href="item.href">
                                            <span>{{ t(item.labelKey) }}</span>
                                            <span v-if="badges[item.href]" class="bg-primary text-primary-foreground ml-auto rounded-full px-2 text-xs">{{ badges[item.href] }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>
            </SidebarMenu>
        </SidebarGroup>
    </template>
</template>
