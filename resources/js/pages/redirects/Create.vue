<script setup>
import { Head, router } from '@statamic/cms/inertia';
import RedirectPublishForm from '../../components/redirects/PublishForm.vue';

const props = defineProps({
    blueprint: { type: Object, required: true },
    values: { type: Object, required: true },
    meta: { type: Object, required: true },
    submitUrl: { type: String, required: true },
});

const saved = (response) => {
    router.get(response.data.redirect);
};
</script>

<template>
    <Head :title="__('seo-pro::messages.create_redirect')" />

    <RedirectPublishForm
        :title="__('seo-pro::messages.create_redirect')"
        :blueprint
        :initial-values="values"
        :initial-meta="meta"
        :submit-url
        submit-method="post"
        :is-creating="true"
        @saved="saved"
    />
</template>
