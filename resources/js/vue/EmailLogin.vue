<script setup lang="ts">
import { router, useForm, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import Alert from "./components/Alert.vue";
import AuthLayout from "./components/AuthLayout.vue";
import Button from "./components/Button.vue";
import Field from "./components/Field.vue";
import IdentifierField from "./components/IdentifierField.vue";
import type { IdentifierField as IdentifierFieldMetadata } from "./components/types";
import TextLink from "./components/TextLink.vue";
import { useTranslator } from "./components/useTranslator";

const t = useTranslator();

const props = defineProps<{
    identifierField: IdentifierFieldMetadata;
    loginUrl: string | null;
    mode: "link" | "code" | "both";
    codeStep: boolean;
    confirmation: { email: string; url: string } | null;
    linkError: string | null;
    status: string | null;
    endpoints: { submit: string; code: string; "cancel-code": string };
}>();

const form = useForm({ identifier: "" });
const codeForm = useForm({ code: "" });
const confirmForm = useForm({});
// Back here after confirming failed: the link was used up meanwhile, or expired.
const page = usePage();
const error = computed(() => props.linkError ?? page.props.errors?.link);

function submit() {
    form.post(props.endpoints.submit);
}

function verifyCode() {
    codeForm.post(props.endpoints.code, {
        onFinish: () => codeForm.reset("code"),
    });
}

function cancelCode() {
    router.delete(props.endpoints["cancel-code"]);
}

function confirm() {
    if (props.confirmation) {
        confirmForm.post(props.confirmation.url);
    }
}
</script>

<template>
    <AuthLayout
        v-if="confirmation"
        :title="t('Log in with a link')"
        :description="t('Log in as :email?', { email: confirmation.email })"
        :status="status"
    >
        <form @submit.prevent="confirm">
            <Button type="submit" full :processing="confirmForm.processing">{{
                t("Log in")
            }}</Button>
        </form>
    </AuthLayout>

    <AuthLayout
        v-else-if="codeStep"
        :title="t('Enter the code')"
        :description="
            mode === 'both'
                ? t(
                      'Enter the 6-digit code we e-mailed you, or open the link in the e-mail.',
                  )
                : t('Enter the 6-digit code we e-mailed you.')
        "
        :status="status"
    >
        <form class="space-y-4" @submit.prevent="verifyCode">
            <Field
                v-model="codeForm.code"
                name="code"
                :label="t('Login code')"
                autocomplete="one-time-code"
                inputmode="numeric"
                :error="codeForm.errors.code"
                autofocus
            />

            <Button type="submit" full :processing="codeForm.processing">{{
                t("Log in")
            }}</Button>
            <Button variant="secondary" full @click="cancelCode">{{
                t("Use another login")
            }}</Button>
        </form>
    </AuthLayout>

    <AuthLayout
        v-else
        :title="
            mode === 'code' ? t('Log in with a code') : t('Log in with a link')
        "
        :description="
            mode === 'code'
                ? t(
                      'We will e-mail you a code that logs you in, no password needed.',
                  )
                : mode === 'both'
                  ? t(
                        'We will e-mail you a link and a code that log you in, no password needed.',
                    )
                  : t(
                        'We will e-mail you a link that logs you in, no password needed.',
                    )
        "
        :status="status"
    >
        <Alert v-if="error" variant="danger">{{ error }}</Alert>

        <form class="space-y-4" @submit.prevent="submit">
            <IdentifierField
                v-model="form.identifier"
                :field="identifierField"
                :error="form.errors.identifier"
                autofocus
            />

            <Button type="submit" full :processing="form.processing">{{
                mode === "code" ? t("Send login code") : t("Send login link")
            }}</Button>
        </form>

        <template v-if="loginUrl" #footer>
            <TextLink :href="loginUrl">
                {{ t("Log in with password") }}
            </TextLink>
        </template>
    </AuthLayout>
</template>
