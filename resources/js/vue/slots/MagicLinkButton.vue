<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { useTranslator } from '../components/translate'

const t = useTranslator()
const page = usePage<{ magicLinkUrl?: string | null }>()
const url = computed(() => page.props.magicLinkUrl)
</script>

<template>
    <div v-if="url" class="text-center text-sm">
        <Link :href="url" class="text-zinc-600 underline underline-offset-4 hover:no-underline dark:text-zinc-400">
            {{ t('E-mail me a sign-in link') }}
        </Link>
    </div>
</template>
