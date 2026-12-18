<template>
    <Label :text="__('Emails')" class="mb-2" />
    <ConnectionList
        :model-value="modelValue"
        :errors="errors"
        :defaults="defaults"
        :blueprint="blueprint"
        :meta="meta"
        name="email-connection"
        :add-label="__('Add Email')"
        :description="__('statamic::messages.email_connection_instructions')"
        :delete-heading="__('Delete Email')"
        :delete-description="__('statamic::messages.email_connection_delete_confirmation')"
        :always-label="__('Always send')"
        :if-label="__('Send if...')"
        @update:model-value="$emit('update:modelValue', $event)"
    >
        <template #header="{ item: email, collapsed }">
            <div class="me-1 flex w-full min-w-0 items-center justify-between gap-2">
                <div class="flex min-w-0 items-center gap-1.75">
                    <Badge size="lg" pill color="white" class="shrink-0 gap-1 px-3 text-gray-950">
                        <Icon name="mail-sign-at" class="me-1 size-3.5 text-blue-600 opacity-100! dark:text-blue-400" aria-hidden="true" />
                        <span class="st-text-trim-optical-cap">
                            {{ email.to?.length ? __('Message sent to :email', { email: recipients(email.to) }) : __('New Email') }}
                        </span>
                    </Badge>
                    <!-- ConnectionSummary has several root nodes, so v-show needs a wrapper. -->
                    <div v-show="collapsed" class="flex min-w-0 items-center gap-1.75 overflow-hidden whitespace-nowrap">
                        <ConnectionSummary :conditions="email.conditions" :fallback="subject(email.subject)" />
                    </div>
                </div>
                <Button icon="eye" size="xs" :text="__('Preview')" @click.stop="previewing = email" />
            </div>
        </template>
    </ConnectionList>
    <EmailPreview v-model="previewing" :url="previewUrl" />
</template>

<script setup>
// Statamic 6.44+ only. Statamic's email-connector component, except that the summary
// of a collapsed email shows the translatable subject in the selected site's language
// instead of printing the stored list of translations.
import { getCurrentInstance, ref } from 'vue'
import { ConnectionList, ConnectionSummary } from '@statamic/cms'
import { config } from '@statamic/cms/api'
import { usePage } from '@statamic/cms/inertia'
import { Badge, Button, Icon, Label } from '@statamic/cms/ui'
import EmailPreview from './EmailPreview.vue'

defineProps({
    form: Object,
    modelValue: { type: Array, default: () => [] },
    errors: { type: Object, default: () => ({}) },
    blueprint: Object,
    meta: { type: Object, default: () => ({}) },
    defaults: Object,
    previewUrl: String,
})

defineEmits(['update:modelValue'])

const { proxy } = getCurrentInstance()
const suggestableFields = usePage().props.suggestableFields ?? []
const previewing = ref(null)

const recipients = (to) => [to].flat().map((recipient) => {
    if (! recipient.startsWith('field:')) {
        return recipient
    }

    const handle = recipient.replace('field:', '')
    const field = suggestableFields.find((field) => field.handle === handle)

    return proxy.__(field?.config?.display ?? handle)
}).join(', ')

// [{ handle, value }] per site, or a plain string from Statamic's own connector.
const subject = (value) => {
    if (! Array.isArray(value)) {
        return value || null
    }

    const filled = value.filter((item) => item?.value)
    const site = config.get('selectedSite')

    return (filled.find((item) => item.handle === site) ?? filled[0])?.value ?? null
}
</script>
