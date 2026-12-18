<template>
    <Stack
        :open="modelValue !== null"
        size="half"
        inset
        :title="__('Preview Email')"
        icon="mail"
        @update:open="$event || close()"
    >
        <div class="flex h-full flex-col">
            <div class="space-y-3 border-b border-gray-300 px-6 py-4 dark:border-gray-700">
                <Description
                    :text="preview?.sample === false
                        ? __('statamic::messages.email_connection_preview_latest_instructions')
                        : __('statamic::messages.email_connection_preview_sample_instructions')"
                />
                <dl v-if="preview" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <template v-for="row in envelope" :key="row.label">
                        <dt class="text-gray-600 dark:text-gray-400">{{ row.label }}</dt>
                        <dd class="break-words text-gray-900 dark:text-gray-100">{{ row.value }}</dd>
                    </template>
                </dl>
            </div>
            <div v-if="loading" class="flex flex-1 items-center justify-center">
                <Icon name="loading" />
            </div>
            <ErrorMessage v-else-if="error" class="p-6">{{ error }}</ErrorMessage>
            <iframe
                v-else-if="preview?.format === 'html'"
                :srcdoc="preview.body"
                sandbox="allow-popups allow-popups-to-escape-sandbox"
                class="w-full flex-1 border-0 bg-white"
                :title="__('Preview Email')"
            />
            <pre
                v-else-if="preview"
                class="flex-1 overflow-auto whitespace-pre-wrap p-6 font-mono text-sm text-gray-900 dark:text-gray-100"
            >{{ preview.body }}</pre>
        </div>
    </Stack>
</template>

<script setup>
// Statamic 6.44+ only. Statamic's email preview, which addons can't import.
import { computed, getCurrentInstance, ref, watch } from 'vue'
import { Description, ErrorMessage, Icon, Stack } from '@statamic/cms/ui'

const props = defineProps({
    modelValue: { type: Object, default: null },
    url: String,
})

const emit = defineEmits(['update:modelValue'])

const { proxy } = getCurrentInstance()
const preview = ref(null)
const error = ref(null)
const loading = ref(false)

const envelope = computed(() => [
    { label: proxy.__('Subject'), value: preview.value?.subject },
    { label: proxy.__('From'), value: preview.value?.from.join(', ') },
    { label: proxy.__('To'), value: preview.value?.to.join(', ') },
    { label: proxy.__('Cc'), value: preview.value?.cc.join(', ') },
    { label: proxy.__('Bcc'), value: preview.value?.bcc.join(', ') },
    { label: proxy.__('Reply To'), value: preview.value?.reply_to.join(', ') },
    { label: proxy.__('Attachments'), value: preview.value?.attachments && proxy.__('statamic::messages.email_connection_preview_attachments') },
].filter((row) => row.value))

// Responses for an email that is no longer previewed are dropped.
let latestRequest = 0

const load = (email) => {
    const request = ++latestRequest

    preview.value = null
    error.value = null
    loading.value = true

    proxy.$axios.post(props.url, email)
        .then((response) => request === latestRequest && (preview.value = response.data))
        .catch((e) => request === latestRequest && (error.value = e.response?.data?.message ?? proxy.__('Something went wrong')))
        .finally(() => request === latestRequest && (loading.value = false))
}

const close = () => emit('update:modelValue', null)

watch(() => props.modelValue, (email) => email && load(email), { immediate: true })
</script>
