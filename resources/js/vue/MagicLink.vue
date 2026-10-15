<script setup lang="ts">
import { Link, useForm, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import Alert from './components/Alert.vue'
import AuthLayout from './components/AuthLayout.vue'
import Button from './components/Button.vue'
import Field from './components/Field.vue'
import type { IdentifierField, PageErrors } from './components/types'
import { useTranslator } from './components/translate'

const t = useTranslator()

const props = defineProps<{
    identifier: IdentifierField
    loginUrl: string | null
    confirmation: { email: string; url: string } | null
    linkError: string | null
    status: string | null
    endpoints: { submit: string }
}>()

const form = useForm({ login: '' })
const confirmForm = useForm({})
// Back here after confirming failed: the link was used up meanwhile, or expired.
const page = usePage<{ errors: PageErrors }>()
const error = computed(() => props.linkError ?? page.props.errors?.link)

function submit() {
    form.post(props.endpoints.submit)
}

function confirm() {
    if (props.confirmation) {
        confirmForm.post(props.confirmation.url)
    }
}
</script>

<template>
    <AuthLayout
        v-if="confirmation"
        :title="t('Sign in with a link')"
        :description="t('Sign in as :email?', { email: confirmation.email })"
        :status="status"
    >
        <form @submit.prevent="confirm">
            <Button type="submit" full :processing="confirmForm.processing">{{ t('Sign in') }}</Button>
        </form>
    </AuthLayout>

    <AuthLayout
        v-else
        :title="t('Sign in with a link')"
        :description="t('We will e-mail you a link that signs you in, no password needed.')"
        :status="status"
    >
        <Alert v-if="error" variant="error">{{ error }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <Field
                v-model="form.login"
                name="login"
                :label="identifier.label"
                :type="identifier.type"
                :autocomplete="identifier.autocomplete"
                :inputmode="identifier.inputmode"
                :placeholder="identifier.placeholder"
                :error="form.errors.login"
                autofocus
            />

            <Button type="submit" full :processing="form.processing">{{ t('Send sign-in link') }}</Button>
        </form>

        <template v-if="loginUrl" #footer>
            <Link
                :href="loginUrl"
                class="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100"
            >
                {{ t('Sign in with password') }}
            </Link>
        </template>
    </AuthLayout>
</template>
