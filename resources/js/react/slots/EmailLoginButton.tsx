import { Link, usePage } from "@inertiajs/react";
import { useTranslator } from "../components/useTranslator";

export default function EmailLoginButton() {
    const t = useTranslator();
    const { emailLoginUrl, emailLoginMode } = usePage<{
        emailLoginUrl?: string | null;
        emailLoginMode?: string;
    }>().props;

    if (!emailLoginUrl) {
        return null;
    }

    return (
        <div className="text-center text-sm">
            <Link
                href={emailLoginUrl}
                className="text-zinc-600 underline underline-offset-4 hover:no-underline dark:text-zinc-400"
            >
                {emailLoginMode === "code"
                    ? t("E-mail me a login code")
                    : t("E-mail me a login link")}
            </Link>
        </div>
    );
}
