<script setup>
import { Head, usePoll } from '@statamic/cms/inertia';
import { DateFormatter, NumberFormatter } from '@statamic/cms';
import {
    Header,
    Button,
    DocsCallout,
    Icon,
    Panel,
    Card,
    Description,
    Listing,
    Badge,
    DropdownItem,
    Heading,
} from '@statamic/cms/ui';
import StatusIcon from '../../components/reporting/StatusIcon.vue';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import PageDetailsModal from '../../components/reporting/PageDetailsModal.vue';

const props = defineProps({
    report: Object,
    createReportUrl: String,
    pagesUrl: String,
});

const selectedPage = ref(null);
const activeRule = ref(new URLSearchParams(window.location.search).get('rule'));

const isGenerating = computed(() => ['pending', 'generating'].includes(props.report.status));

const isCachedHeaderReady = computed(() => {
    return props.report.date && props.report.pages_crawled && props.report.score;
});

const scoreColor = computed(() => {
    if (props.report.score < 70) return 'red';
    if (props.report.score < 90) return 'amber';
    return 'green';
});

const additionalParameters = computed(() => {
    if (!activeRule.value) return {};

    return {
        rule: activeRule.value,
    };
});

const isRuleActive = (rule) => activeRule.value === rule.handle;

const selectRule = (rule) => {
    if (!rule.is_filterable) return;
    activeRule.value = activeRule.value === rule.handle ? null : rule.handle;
};

const formatRelativeDate = (value) => {
    const isToday = new Date(value * 1000) < new Date().setUTCHours(0, 0, 0, 0);

    return !isToday
        ? __('Today')
        : DateFormatter.format(value * 1000, {
              month: 'long',
              day: 'numeric',
              year: 'numeric',
          });
};

const actionablePageResults = (page) => {
    return page.results
        .filter((result) => result.status !== 'pass')
        .map((result) => result.actionable_pill)
        .filter((value, index, self) => self.indexOf(value) === index);
};

if (isGenerating.value) {
    const { start, stop } = usePoll(2000);

    watch(
        () => isGenerating.value,
        () => (isGenerating.value ? start() : stop()),
    );

    onBeforeUnmount(stop);
}

watch(activeRule, (rule) => {
    const url = new URL(window.location.href);

    rule ? url.searchParams.set('rule', rule) : url.searchParams.delete('rule');

    window.history.replaceState(window.history.state, '', url);
});
</script>

<template>
    <Head :title="__('seo-pro::messages.reports')" />

    <div class="max-w-5xl mx-auto">
        <Header :title="__('seo-pro::messages.reports')" icon="chart-monitoring-indicator">
            <Button variant="primary" :href="createReportUrl" :text="__('seo-pro::messages.generate_report')" />
        </Header>

        <Panel v-if="isCachedHeaderReady" :heading="__('seo-pro::messages.summary')">
            <Card class="flex flex-col gap-y-4">
                <div class="flex items-center justify-between">
                    <div>
                        <Description class="mb-1" :text="__('seo-pro::messages.generated')" />
                        <div class="text-lg">{{ formatRelativeDate(report.date) }}</div>
                    </div>
                    <div>
                        <Description class="mb-1" :text="__('seo-pro::messages.actionable_pages')" />
                        <div class="text-lg">{{ report.pages_actionable || 'N/A' }}</div>
                    </div>
                    <div>
                        <Description class="mb-1" :text="__('seo-pro::messages.total_pages_crawled')" />
                        <div class="text-lg">{{ report.pages_crawled }}</div>
                    </div>
                    <div>
                        <Description class="mb-1" :text="__('seo-pro::messages.site_score')" />
                        <div
                            class="text-lg"
                            :class="{
                                'text-red-600 dark:!text-red-400': scoreColor === 'red',
                                'text-amber-500 dark:!text-amber-300': scoreColor === 'amber',
                                'text-green-600 dark:!text-green-400': scoreColor === 'green',
                            }"
                            v-text="NumberFormatter.format(report.score / 100, 'percent')"
                        />
                    </div>
                </div>

                <div class="bg-gray-300 dark:bg-gray-700 h-4 w-full rounded-2xl mr-2">
                    <div
                        class="h-4 rounded-2xl"
                        :style="`width: ${report.score}%`"
                        :class="{
                            'bg-red-500': scoreColor === 'red',
                            'bg-amber-400 dark:!bg-amber-300': scoreColor === 'amber',
                            'bg-green-500': scoreColor === 'green',
                        }"
                    />
                </div>

                <table class="data-table">
                    <tbody>
                        <tr
                            v-for="item in report.results"
                            :key="item.handle"
                            :class="{
                                'cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800': item.is_filterable,
                                '[&+tr>td]:!border-t-ui-accent-bg': isRuleActive(item),
                            }"
                            @click="selectRule(item)"
                        >
                            <td
                                class="w-8 text-center text-pretty"
                                :class="{
                                    '!bg-ui-accent-bg/10 !border-y-ui-accent-bg !border-s-ui-accent-bg !shadow-[inset_3px_0_0_var(--color-ui-accent-bg)]':
                                        isRuleActive(item),
                                }"
                            >
                                <StatusIcon :status="item.status" />
                            </td>
                            <td
                                class="!pl-0"
                                :class="{
                                    '!bg-ui-accent-bg/10 !border-y-ui-accent-bg !border-e-ui-accent-bg !text-gray-800 dark:!text-gray-100':
                                        isRuleActive(item),
                                }"
                            >
                                <div class="flex flex-col sm:flex-row sm:items-baseline sm:justify-between gap-1">
                                    <span>{{ item.description }}</span>
                                    <span v-if="item.comment" class="sm:text-right text-pretty">
                                        <Description :text="item.comment" />
                                    </span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </Card>
        </Panel>

        <Panel v-if="isGenerating">
            <Card class="flex flex-col items-center justify-center py-12">
                <Icon class="mb-4 size-5" name="loading" />
                <Description :text="__('seo-pro::messages.report_is_being_generated')" />
            </Card>
        </Panel>

        <template v-else>
            <Heading class="mb-3" :text="__('seo-pro::messages.page_details')" />

            <Listing
                :url="pagesUrl"
                :additional-parameters
                :allow-search="false"
                :allow-presets="false"
                :allow-customizing-columns="false"
            >
                <template #cell-status="{ row: page }">
                    <div class="flex items-center whitespace-nowrap">
                        <StatusIcon :status="page.status" class="inline-block w-5" />
                        {{ __('seo-pro::messages.rules.' + page.status) }}
                    </div>
                </template>
                <template #cell-url="{ row: page }">
                    <a @click.prevent="selectedPage = page.id" v-text="page.url" />
                </template>
                <template #cell-actionable="{ row: page }">
                    <a @click.prevent="selectedPage = page.id" class="flex gap-x-2">
                        <Badge
                            v-for="badge in actionablePageResults(page)"
                            :key="`${page.id}_actionable_pill_${badge}`"
                            :text="badge"
                            pill
                        />
                    </a>

                    <PageDetailsModal v-if="selectedPage === page.id" :page @closed="selectedPage = null" />
                </template>
                <template #prepended-row-actions="{ row: page }">
                    <DropdownItem
                        v-if="page.url"
                        icon="eye"
                        target="_blank"
                        :href="page.url"
                        :text="__('seo-pro::messages.visit_url')"
                    />
                    <DropdownItem
                        v-if="page.edit_url"
                        icon="edit"
                        target="_blank"
                        :href="page.edit_url"
                        :text="__('Edit')"
                    />
                </template>
            </Listing>
        </template>

        <DocsCallout :topic="__('SEO Pro')" url="https://statamic.com/addons/statamic/seo-pro/docs" />
    </div>
</template>
