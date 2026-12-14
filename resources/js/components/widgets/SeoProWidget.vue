<script setup>
import {
    Widget,
    Button,
    Badge,
    Description,
    Heading,
    HoverCard,
    Icon,
    Table,
    TableRows,
    TableRow,
    TableCell,
} from '@statamic/cms/ui';
import { DateFormatter } from '@statamic/cms';
import { Link } from '@statamic/cms/inertia';
import { computed, ref } from 'vue';
import ScoreRing from './ScoreRing.vue';

const props = defineProps({
    icon: String,
    title: String,
    reportsUrl: String,
    createUrl: String,
    showRules: Boolean,
    report: Object,
});

const truncated = ref({});

const generatedAt = computed(() => new Date(props.report.date * 1000));

const heading = computed(() => {
    return __('seo-pro::messages.widget.date', {
        date: DateFormatter.format(generatedAt.value, { dateStyle: 'long' }),
    });
});

const freshness = computed(() => {
    if (props.report.isStale) {
        const ago = DateFormatter.format(generatedAt.value, { relative: 'year' });

        return `${__('seo-pro::messages.widget.age_stale', { ago })} ${__('seo-pro::messages.widget.stale_detail')}`;
    }

    const generated = generatedText();

    if (props.report.changeCount === null) {
        return generated;
    }

    return `${generated} ${__n('seo-pro::messages.widget.changes', props.report.changeCount)}`;
});

const measureTruncation = (rule, event) => {
    truncated.value[rule.handle] = event.currentTarget.scrollWidth > event.currentTarget.clientWidth;
};

const badge = (rule) => {
    if (rule.pageCount === null) {
        return __('seo-pro::messages.widget.site_wide');
    }

    return __n('seo-pro::messages.widget.pages', rule.pageCount);
};

const generatedText = () => {
    const days = daysSince(generatedAt.value);
    const time = DateFormatter.format(generatedAt.value, 'time');

    if (days === 0) return __('seo-pro::messages.widget.fresh_today', { time });
    if (days === 1) return __('seo-pro::messages.widget.fresh_yesterday', { time });

    return __('seo-pro::messages.widget.age_days', { count: days });
};

const daysSince = (date) => {
    const startOfDay = (day) => new Date(day.getFullYear(), day.getMonth(), day.getDate());

    return Math.max(0, Math.round((startOfDay(new Date()) - startOfDay(date)) / 86_400_000));
};
</script>

<template>
    <Widget :title :href="reportsUrl" :icon>
        <template #actions>
            <Button :href="reportsUrl" size="sm" :text="__('seo-pro::messages.widget.view_reports')" />
        </template>

        <div
            class="px-4 pt-4 pb-3 text-sm flex flex-col gap-4"
            :class="{ '@2xl/widget:flex-row! @2xl/widget:items-center! @2xl/widget:gap-x-10!': report }"
        >
            <template v-if="report">
                <div class="@2xl/widget:hidden!">
                    <Heading class="normal-nums" :text="heading" />
                    <p
                        class="mt-0.5 text-xs text-pretty normal-nums text-gray-500 dark:text-gray-400"
                        v-text="freshness"
                    />
                </div>

                <div
                    class="flex items-center justify-center my-2 @2xl/widget:mt-0! @2xl/widget:mb-1! @2xl/widget:w-64! @2xl/widget:shrink-0!"
                    :class="{ '@2xl/widget:py-4!': !showRules }"
                >
                    <ScoreRing :score="report.score" :href="report.url" :compact="!showRules" />
                </div>

                <div
                    class="contents @2xl/widget:flex! @2xl/widget:flex-col! @2xl/widget:gap-4! @2xl/widget:flex-1! @2xl/widget:min-w-0!"
                >
                    <div class="hidden @2xl/widget:block!">
                        <Heading class="normal-nums" :text="heading" />
                        <p
                            class="mt-0.5 text-xs text-pretty normal-nums text-gray-500 dark:text-gray-400"
                            v-text="freshness"
                        />
                    </div>

                    <div v-if="showRules && (report.openRules.length || report.passedCount)">
                        <div class="flex items-center gap-1 mb-2">
                            <Heading
                                class="normal-nums ps-px"
                                :text="__n('seo-pro::messages.widget.rules_checked', report.ruleCount)"
                            />
                            <HoverCard side="bottom" :offset="8">
                                <template #trigger>
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        icon="info"
                                        icon-only
                                        class="-my-1"
                                        :aria-label="__('seo-pro::messages.widget.hint_aria')"
                                    />
                                </template>
                                <Description class="max-w-[20rem]">
                                    <p class="text-xs text-pretty" v-text="__('seo-pro::messages.widget.hint_body')" />
                                </Description>
                            </HoverCard>
                        </div>

                        <Table class="[&_table]:table-fixed border rounded-xl border-gray-200 dark:border-gray-700">
                            <TableRows>
                                <TableRow v-for="rule in report.openRules" :key="rule.handle" class="group/row">
                                    <TableCell
                                        class="py-2.5! group-first/row:rounded-t-xl group-last/row:rounded-b-xl"
                                        :class="{
                                            'group-hover/row:bg-gray-50 dark:group-hover/row:bg-gray-900!': rule.url,
                                        }"
                                    >
                                        <component
                                            :is="rule.url ? Link : 'div'"
                                            :href="rule.url"
                                            class="flex items-center gap-3 w-full px-2.5"
                                            :class="{ '-my-2.5 py-2.5': rule.url }"
                                        >
                                            <span class="flex flex-1 min-w-0 items-center gap-2">
                                                <Icon
                                                    v-if="rule.status === 'fail'"
                                                    name="x"
                                                    class="size-4 shrink-0 text-red-600 dark:text-red-400!"
                                                    aria-hidden="true"
                                                />
                                                <Icon
                                                    v-else
                                                    name="alert-warning-exclamation-mark"
                                                    class="size-4 shrink-0 text-amber-500 dark:text-amber-300!"
                                                    aria-hidden="true"
                                                />
                                                <span
                                                    class="sr-only"
                                                    v-text="`${__(`seo-pro::messages.rules.${rule.status}`)}:`"
                                                />
                                                <span
                                                    v-tooltip="truncated[rule.handle] ? rule.label : null"
                                                    class="truncate antialiased text-gray-900 dark:text-gray-200!"
                                                    @mouseenter="measureTruncation(rule, $event)"
                                                    v-text="rule.label"
                                                />
                                            </span>
                                            <Badge pill :text="badge(rule)" />
                                        </component>
                                    </TableCell>
                                </TableRow>

                                <TableRow v-if="report.passedCount" class="group/row">
                                    <TableCell
                                        class="py-2.5! group-first/row:rounded-t-xl group-last/row:rounded-b-xl group-hover/row:bg-gray-50 dark:group-hover/row:bg-gray-900!"
                                    >
                                        <Link
                                            v-if="report.openRules.length"
                                            :href="report.url"
                                            class="flex items-center gap-2 w-full px-2.5 -my-2.5 py-2.5"
                                        >
                                            <Icon
                                                name="checkmark"
                                                class="size-4 shrink-0 text-green-600 dark:text-green-400!"
                                                aria-hidden="true"
                                            />
                                            <span class="sr-only">{{ __('seo-pro::messages.rules.pass') }}:</span>
                                            <span
                                                class="truncate antialiased text-gray-900 dark:text-gray-200!"
                                                v-text="
                                                    __n('seo-pro::messages.widget.rules_passed', report.passedCount)
                                                "
                                            />
                                        </Link>
                                        <Link
                                            v-else
                                            :href="report.url"
                                            class="flex items-center gap-2 w-full px-2.5 -my-2.5 py-2.5 antialiased font-bold text-green-600! dark:text-green-400!"
                                        >
                                            <Icon name="checkmark" class="size-4 shrink-0" aria-hidden="true" />
                                            <span class="truncate" v-text="__('seo-pro::messages.widget.all_passed')" />
                                        </Link>
                                    </TableCell>
                                </TableRow>
                            </TableRows>
                        </Table>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <Button
                            variant="default"
                            size="sm"
                            :text="__('seo-pro::messages.view_report')"
                            :href="report.url"
                        />
                        <Button
                            v-if="report.isStale"
                            variant="ghost"
                            size="sm"
                            :text="__('seo-pro::messages.generate_report')"
                            :href="createUrl"
                        />
                    </div>
                </div>
            </template>

            <div v-else class="flex flex-col items-center gap-3 px-8 py-6 text-center">
                <p
                    class="max-w-sm text-pretty text-gray-600 dark:text-gray-300"
                    v-text="__('seo-pro::messages.report_no_results_text')"
                />
                <Button
                    variant="primary"
                    size="sm"
                    :href="createUrl"
                    :text="__('seo-pro::messages.generate_your_first_report')"
                />
            </div>
        </div>
    </Widget>
</template>
