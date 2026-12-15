import { router, useForm, usePage } from "@inertiajs/react";
import type { FormEvent } from "react";
import Alert from "./components/Alert";
import AuthLayout from "./components/AuthLayout";
import Button from "./components/Button";
import Field from "./components/Field";
import IdentifierField from "./components/IdentifierField";
import type { IdentifierField as IdentifierFieldMetadata } from "./components/types";
import TextLink from "./components/TextLink";
import { useTranslator } from "./components/useTranslator";

interface Props {
    identifierField: IdentifierFieldMetadata;
    loginUrl: string | null;
    mode: "link" | "code" | "both";
    codeStep: boolean;
    confirmation: { email: string; url: string } | null;
    linkError: string | null;
    status: string | null;
    endpoints: { submit: string; code: string; "cancel-code": string };
}

export default function EmailLogin({
    identifierField,
    loginUrl,
    mode,
    codeStep,
    confirmation,
    linkError,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();

    const { data, setData, post, processing, errors } = useForm({
        identifier: "",
    });
    const codeForm = useForm({ code: "" });
    const confirmForm = useForm({});
    // Back here after confirming failed: the link was used up meanwhile, or expired.
    const pageErrors = usePage().props.errors;
    const error = linkError ?? pageErrors?.link;

    function submit(event: FormEvent) {
        event.preventDefault();
        post(endpoints.submit);
    }

    function verifyCode(event: FormEvent) {
        event.preventDefault();
        codeForm.post(endpoints.code, {
            onFinish: () => codeForm.reset("code"),
        });
    }

    function cancelCode() {
        router.delete(endpoints["cancel-code"]);
    }

    function confirm(event: FormEvent) {
        event.preventDefault();

        if (confirmation) {
            confirmForm.post(confirmation.url);
        }
    }

    if (confirmation) {
        return (
            <AuthLayout
                title={t("Log in with a link")}
                description={t("Log in as :email?", {
                    email: confirmation.email,
                })}
                status={status}
            >
                <form onSubmit={confirm}>
                    <Button
                        type="submit"
                        full
                        processing={confirmForm.processing}
                    >
                        {t("Log in")}
                    </Button>
                </form>
            </AuthLayout>
        );
    }

    if (codeStep) {
        return (
            <AuthLayout
                title={t("Enter the code")}
                description={
                    mode === "both"
                        ? t(
                              "Enter the 6-digit code we e-mailed you, or open the link in the e-mail.",
                          )
                        : t("Enter the 6-digit code we e-mailed you.")
                }
                status={status}
            >
                <form className="space-y-4" onSubmit={verifyCode}>
                    <Field
                        name="code"
                        label={t("Login code")}
                        autoComplete="one-time-code"
                        inputMode="numeric"
                        value={codeForm.data.code}
                        onChange={(value) => codeForm.setData("code", value)}
                        error={codeForm.errors.code}
                        autoFocus
                    />

                    <Button type="submit" full processing={codeForm.processing}>
                        {t("Log in")}
                    </Button>
                    <Button variant="secondary" full onClick={cancelCode}>
                        {t("Use another login")}
                    </Button>
                </form>
            </AuthLayout>
        );
    }

    const description = {
        link: t(
            "We will e-mail you a link that logs you in, no password needed.",
        ),
        code: t(
            "We will e-mail you a code that logs you in, no password needed.",
        ),
        both: t(
            "We will e-mail you a link and a code that log you in, no password needed.",
        ),
    }[mode];

    return (
        <AuthLayout
            title={
                mode === "code"
                    ? t("Log in with a code")
                    : t("Log in with a link")
            }
            description={description}
            status={status}
            footer={
                loginUrl && (
                    <TextLink href={loginUrl}>
                        {t("Log in with password")}
                    </TextLink>
                )
            }
        >
            {error && <Alert variant="danger">{error}</Alert>}

            <form className="space-y-4" onSubmit={submit}>
                <IdentifierField
                    field={identifierField}
                    value={data.identifier}
                    onChange={(value) => setData("identifier", value)}
                    error={errors.identifier}
                    autoFocus
                />

                <Button type="submit" full processing={processing}>
                    {mode === "code"
                        ? t("Send login code")
                        : t("Send login link")}
                </Button>
            </form>
        </AuthLayout>
    );
}
