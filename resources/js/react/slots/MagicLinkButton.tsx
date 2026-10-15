import { Link, usePage } from '@inertiajs/react'
import { useTranslator } from '../components/translate'

export default function MagicLinkButton() {
    const t = useTranslator()
    const { magicLinkUrl } = usePage<{ magicLinkUrl?: string | null }>().props

    if (!magicLinkUrl) {
        return null
    }

    return (
        <div className="text-center text-sm">
            <Link href={magicLinkUrl} className="text-zinc-600 underline underline-offset-4 hover:no-underline dark:text-zinc-400">
                {t('E-mail me a sign-in link')}
            </Link>
        </div>
    )
}
