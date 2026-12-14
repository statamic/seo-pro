<script setup>
import { Widget, Button, Description } from '@statamic/cms/ui';
import { NumberFormatter } from '@statamic/cms';

defineProps({
    icon: String,
    reportsUrl: String,
    createUrl: String,
    report: Object,
});
</script>

<template>
    <Widget :title="__('SEO Pro')" :href="reportsUrl" :icon>
        <template #actions>
            <Button :href="reportsUrl" size="sm" :text="__('seo-pro::messages.view_reports')" />
        </template>

        <div v-if="report" class="flex flex-col items-center justify-center gap-4 px-4" style="min-height: 159px">
            <h2
                class="!text-4xl leading-tight font-light"
                :class="{
                    'text-red-500': report.score < 70,
                    'text-yellow-500': report.score > 70 && report.score < 90,
                    'text-green-500': report.score > 90,
                }"
            >
                {{ NumberFormatter.format(report.score / 100, 'percent') }}
            </h2>
            <Description :text="__('seo-pro::messages.latest_report_score')" />
        </div>

        <div v-else class="flex flex-col items-center justify-center gap-4 px-4" style="min-height: 159px">
            <Description :text="__('seo-pro::messages.report_no_results_text')" />
            <Button :href="createUrl" variant="primary" :text="__('seo-pro::messages.generate_your_first_report')" />
        </div>
    </Widget>
</template>
