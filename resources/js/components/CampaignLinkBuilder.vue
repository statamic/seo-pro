<script setup>
import { Button, Description, Heading, Icon, Input, InputGroup, InputGroupPrepend } from '@statamic/cms/ui';
import { computed, reactive } from 'vue';

const props = defineProps({ action: Object });

const parameters = [
    { handle: 'source', key: 'utm_source', icon: 'globe-world-wide-web' },
    { handle: 'medium', key: 'utm_medium', icon: 'layout-grid' },
    { handle: 'campaign', key: 'utm_campaign', icon: 'megaphone' },
    { handle: 'content', key: 'utm_content', icon: 'media-image-picture-gallery' },
    { handle: 'term', key: 'utm_term', icon: 'magnifying-glass' },
    { handle: 'ref', key: 'ref', icon: 'link' },
];

const values = reactive(Object.fromEntries(parameters.map(({ handle }) => [handle, ''])));

const url = computed(() => {
    const url = new URL(props.action.url);

    parameters.forEach(({ handle, key }) => {
        const value = values[handle].trim().toLowerCase().replace(/\s+/g, '-');

        if (value) url.searchParams.set(key, value);
    });

    return url.toString();
});

const canCopy = typeof navigator.clipboard?.writeText === 'function';

const copy = () => {
    navigator.clipboard
        .writeText(url.value)
        .then(() => Statamic.$toast.success(__('Copied to clipboard')))
        .catch(() => Statamic.$toast.error(__('Unable to copy to clipboard')));
};
</script>

<template>
    <div class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <Heading :text="__('seo-pro::messages.campaign_link.share')" />
            <div
                class="flex items-start gap-3 rounded-lg border border-gray-300 bg-gray-50 py-2 ps-3 pe-2 dark:border-gray-700 dark:bg-gray-900"
            >
                <div class="min-w-0 flex-1 self-center font-mono text-xs break-all" v-text="url" />
                <Button v-if="canCopy" size="sm" icon="clipboard" :text="__('Copy')" class="shrink-0" @click="copy" />
            </div>
        </div>

        <div class="flex flex-col gap-2">
            <Heading :text="__('seo-pro::messages.campaign_link.parameters')" />
            <InputGroup v-for="{ handle, icon } in parameters" :key="handle">
                <InputGroupPrepend class="w-32 shrink-0 justify-start">
                    <label :for="`campaign-link-${handle}`" class="flex items-center gap-2">
                        <Icon :name="icon" class="size-4 shrink-0" />
                        {{ __(`seo-pro::messages.campaign_link.${handle}`) }}
                    </label>
                </InputGroupPrepend>
                <Input
                    :id="`campaign-link-${handle}`"
                    v-model="values[handle]"
                    :placeholder="__(`seo-pro::messages.campaign_link.${handle}_placeholder`)"
                    :focus="handle === 'source'"
                    autocomplete="off"
                />
            </InputGroup>
            <Description :text="__('seo-pro::messages.campaign_link.hint')" />
        </div>
    </div>
</template>
