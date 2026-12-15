<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { useTranslator } from "../components/useTranslator";

const t = useTranslator();
const page = usePage<{
    emailLoginUrl?: string | null;
    emailLoginMode?: string;
}>();
const url = computed(() => page.props.emailLoginUrl);
const code = computed(() => page.props.emailLoginMode === "code");
</script>

<template>
    <div v-if="url" class="text-center text-sm">
        <Link
            :href="url"
            class="text-zinc-600 underline underline-offset-4 hover:no-underline dark:text-zinc-400"
        >
            {{
                code ? t("E-mail me a login code") : t("E-mail me a login link")
            }}
        </Link>
    </div>
</template>
