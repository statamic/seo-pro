<script setup>
import { Link, Head } from '@statamic/cms/inertia';
import { Header, CardPanel, Heading, Subheading, DocsCallout, Icon } from '@statamic/cms/ui';

defineProps({
    icon: String,
    canViewReports: Boolean,
    canViewRedirects: Boolean,
    canViewBrokenLinks: Boolean,
    canEditSiteDefaults: Boolean,
    canEditSectionDefaults: Boolean,
});
</script>

<template>
    <Head :title="__('SEO Pro')" />

    <div class="max-w-5xl mx-auto">
        <Header :title="__('SEO Pro')" :icon />

        <CardPanel>
            <div class="flex flex-wrap starting-style-transition-children">
                <Link
                    v-if="canViewReports"
                    :href="cp_url('seo-pro/reports')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="chart-monitoring-indicator" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.reports')" />
                        <Subheading v-text="__('seo-pro::messages.seo_reports_description')" />
                    </div>
                </Link>

                <Link
                    v-if="canViewRedirects"
                    :href="cp_url('seo-pro/redirects')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="moved" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.redirects')" />
                        <Subheading v-text="__('seo-pro::messages.redirects_description')" />
                    </div>
                </Link>

                <Link
                    v-if="canViewRedirects"
                    :href="cp_url('seo-pro/errors')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="warning-diamond" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.errors')" />
                        <Subheading v-text="__('seo-pro::messages.errors_description')" />
                    </div>
                </Link>

                <Link
                    v-if="canViewBrokenLinks"
                    :href="cp_url('seo-pro/broken-links')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="external-link" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.broken_links')" />
                        <Subheading v-text="__('seo-pro::messages.broken_links_description')" />
                    </div>
                </Link>

                <Link
                    v-if="canEditSiteDefaults"
                    :href="cp_url('seo-pro/site-defaults/edit')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="earth" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.site_defaults')" />
                        <Subheading v-text="__('seo-pro::messages.site_defaults_description')" />
                    </div>
                </Link>

                <Link
                    v-if="canEditSectionDefaults"
                    :href="cp_url('seo-pro/section-defaults')"
                    class="group w-full items-start rounded-md border border-transparent p-4 hover:bg-gray-100 dark:hover:bg-gray-800 md:flex lg:w-1/2"
                >
                    <Icon name="folder" class="size-6 text-gray-400 mt-1 mb-2 me-4" />
                    <div class="mb-4 flex-1 md:mb-0 md:me-6">
                        <Heading size="lg" :text="__('seo-pro::messages.section_defaults')" />
                        <Subheading v-text="__('seo-pro::messages.section_defaults_description')" />
                    </div>
                </Link>
            </div>
        </CardPanel>

        <DocsCallout :topic="__('SEO Pro')" url="https://statamic.com/addons/statamic/seo-pro/docs" />
    </div>
</template>
