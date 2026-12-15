<script setup>
import { Fieldtype } from '@statamic/cms';
import {
    PublishFieldsProvider as FieldsProvider,
    PublishFields,
    Panel,
    Card,
    injectPublishContext,
} from '@statamic/cms/ui';
import { computed } from 'vue';

const emit = defineEmits(Fieldtype.emits);
const props = defineProps(Fieldtype.props);
const { expose, isReadOnly } = Fieldtype.use(emit, props);
defineExpose(expose);

const { originValues, hiddenFields } = injectPublishContext();

const readOnly = computed(() => {
    // When localizing an entry AND "localizable" is disabled, make the fields read-only.
    if (originValues?.length > 0 && !props.config.localizable) {
        return true;
    }

    return isReadOnly.value;
});

const isSectionVisible = (section) => {
    return section.fields.some((field) => !hiddenFields.value[`seo.${field.handle}`]?.hidden);
};
</script>

<template>
    <div class="flex flex-col gap-8" :class="{ 'opacity-50': readOnly }">
        <Panel
            v-for="(section, index) in meta.sections"
            v-show="isSectionVisible(section)"
            :key="index"
            :heading="section.display"
            :subheading="section.instructions"
            class="mb-0!"
        >
            <Card>
                <FieldsProvider
                    :fields="section.fields"
                    :read-only="readOnly"
                    :field-path-prefix="`seo`"
                    :meta-path-prefix="`seo.meta`"
                >
                    <PublishFields />
                </FieldsProvider>
            </Card>
        </Panel>
    </div>
</template>
