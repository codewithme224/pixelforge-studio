<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Sparkles } from '@lucide/vue';
import { login, register, studio } from '@/routes';

defineProps<{ canRegister?: boolean }>();
</script>

<template>
    <Head title="Welcome" />
    <main class="grid min-h-screen place-items-center bg-background p-6 text-foreground">
        <div class="grid max-w-lg justify-items-center gap-5 text-center">
            <span class="grid size-12 place-items-center rounded-xl bg-primary text-primary-foreground"><Sparkles class="size-6" /></span>
            <h1 class="text-3xl font-semibold tracking-tight">Pixelforge Studio</h1>
            <p class="text-muted-foreground">
                Turn a prompt into an image. You see what it will cost before you generate, pay only for images that succeed, and every
                charge is worked out to the nanodollar.
            </p>
            <div class="flex gap-2">
                <template v-if="$page.props.auth.user">
                    <Link :href="studio()" class="rounded-md bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">Open the studio</Link>
                </template>
                <template v-else>
                    <Link :href="register()" class="rounded-md bg-primary px-5 py-2.5 text-sm font-medium text-primary-foreground">Create an account ($2 free credit)</Link>
                    <Link :href="login()" class="rounded-md border px-5 py-2.5 text-sm font-medium">Log in</Link>
                </template>
            </div>
        </div>
    </main>
</template>
