import { Link, useForm, usePage } from '@inertiajs/react'
import type { FormEvent } from 'react'
import Alert from './components/Alert'
import AuthLayout from './components/AuthLayout'
import Button from './components/Button'
import Field from './components/Field'
import type { IdentifierField, PageErrors } from './components/types'
import { useTranslator } from './components/translate'

interface Props {
    identifier: IdentifierField
    loginUrl: string | null
    confirmation: { email: string; url: string } | null
    linkError: string | null
    status: string | null
    endpoints: { submit: string }
}

export default function MagicLink({ identifier, loginUrl, confirmation, linkError, status, endpoints }: Props) {
    const t = useTranslator()

    const { data, setData, post, processing, errors } = useForm({ login: '' })
    const confirmForm = useForm({})
    // Back here after confirming failed: the link was used up meanwhile, or expired.
    const pageErrors = usePage<{ errors: PageErrors }>().props.errors
    const error = linkError ?? pageErrors?.link

    function submit(event: FormEvent) {
        event.preventDefault()
        post(endpoints.submit)
    }

    function confirm(event: FormEvent) {
        event.preventDefault()

        if (confirmation) {
            confirmForm.post(confirmation.url)
        }
    }

    if (confirmation) {
        return (
            <AuthLayout title={t('Sign in with a link')} description={t('Sign in as :email?', { email: confirmation.email })} status={status}>
                <form onSubmit={confirm}>
                    <Button type="submit" full processing={confirmForm.processing}>
                        {t('Sign in')}
                    </Button>
                </form>
            </AuthLayout>
        )
    }

    return (
        <AuthLayout
            title={t('Sign in with a link')}
            description={t('We will e-mail you a link that signs you in, no password needed.')}
            status={status}
            footer={
                loginUrl && (
                    <Link href={loginUrl} className="font-medium text-zinc-900 underline underline-offset-4 hover:no-underline dark:text-zinc-100">
                        {t('Sign in with password')}
                    </Link>
                )
            }
        >
            {error && <Alert variant="error">{error}</Alert>}

            <form className="space-y-4" onSubmit={submit}>
                <Field
                    name="login"
                    label={identifier.label}
                    type={identifier.type}
                    autoComplete={identifier.autocomplete}
                    inputMode={identifier.inputmode}
                    placeholder={identifier.placeholder}
                    value={data.login}
                    onChange={(value) => setData('login', value)}
                    error={errors.login}
                    autoFocus
                />

                <Button type="submit" full processing={processing}>
                    {t('Send sign-in link')}
                </Button>
            </form>
        </AuthLayout>
    )
}
