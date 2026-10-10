<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import {
    CalendarCell,
    CalendarCellTrigger,
    CalendarGrid,
    CalendarGridBody,
    CalendarGridHead,
    CalendarGridRow,
    CalendarHeadCell,
    CalendarHeader,
    CalendarHeading,
    CalendarNext,
    CalendarPrev,
    CalendarRoot,
    useForwardPropsEmits,
    type CalendarRootEmits,
    type CalendarRootProps,
} from 'reka-ui';
import { computed, type HTMLAttributes } from 'vue';
import { useI18n } from 'vue-i18n';
import { cn } from '@/lib/utils';

const { t } = useI18n();
const props = defineProps<CalendarRootProps & { class?: HTMLAttributes['class'] }>();
const emits = defineEmits<CalendarRootEmits>();
const forwarded = useForwardPropsEmits(
    computed(() => {
        const { class: _c, ...rest } = props;
        return rest;
    }),
    emits,
);
const nav =
    'inline-flex size-11 items-center justify-center rounded-md hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:size-9';
const cell =
    'hover:bg-accent focus-visible:ring-ring data-[selected]:bg-primary data-[selected]:text-primary-foreground data-[today]:border-primary inline-flex size-10 items-center justify-center rounded-md border border-transparent text-sm focus-visible:ring-2 focus-visible:outline-none data-[disabled]:opacity-40 data-[outside-view]:opacity-40 data-[unavailable]:line-through sm:size-9';
</script>

<template>
    <CalendarRoot v-slot="{ grid, weekDays }" v-bind="forwarded" :class="cn('p-3', props.class)">
        <CalendarHeader class="flex items-center justify-between">
            <CalendarPrev :class="nav" :aria-label="t('ui.calendar.prev')"><ChevronLeft class="size-4" /></CalendarPrev>
            <CalendarHeading class="text-sm font-medium" />
            <CalendarNext :class="nav" :aria-label="t('ui.calendar.next')"><ChevronRight class="size-4" /></CalendarNext>
        </CalendarHeader>
        <CalendarGrid v-for="month in grid" :key="month.value.toString()" class="mt-3 w-full border-collapse">
            <CalendarGridHead>
                <CalendarGridRow class="flex">
                    <CalendarHeadCell v-for="day in weekDays" :key="day" class="text-muted-foreground w-10 text-xs font-normal sm:w-9">
                        {{ day }}
                    </CalendarHeadCell>
                </CalendarGridRow>
            </CalendarGridHead>
            <CalendarGridBody>
                <CalendarGridRow v-for="(week, i) in month.rows" :key="`w${i}`" class="mt-1 flex w-full">
                    <CalendarCell v-for="day in week" :key="day.toString()" :date="day" class="p-0">
                        <CalendarCellTrigger :day="day" :month="month.value" :class="cell" />
                    </CalendarCell>
                </CalendarGridRow>
            </CalendarGridBody>
        </CalendarGrid>
    </CalendarRoot>
</template>
