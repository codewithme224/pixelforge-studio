<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

const name = usePage().props.name;

defineProps<{ title?: string; description?: string }>();
</script>

<template>
    <div class="grid min-h-dvh bg-background lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <!-- brand panel: neutral, quiet, says what the product does -->
        <aside class="relative hidden overflow-hidden bg-zinc-950 p-10 text-zinc-100 lg:flex lg:flex-col">
            <div
                class="pointer-events-none absolute inset-0 opacity-[0.07] [background-image:linear-gradient(to_right,#fff_1px,transparent_1px),linear-gradient(to_bottom,#fff_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_30%_40%,#000_30%,transparent_75%)]"
            />
            <Link :href="home()" class="relative flex items-center gap-2.5 text-[15px] font-medium">
                <span class="grid size-8 place-items-center rounded-lg bg-white text-zinc-950"><AppLogoIcon class="size-[18px] fill-current" /></span>
                {{ name }}
            </Link>

            <div class="relative my-auto grid max-w-md gap-8">
                <h2 class="text-[2rem] leading-tight font-semibold tracking-tight text-balance">Images from a prompt, priced to the nanodollar.</h2>

                <!-- a receipt, the kind the studio shows for every image -->
                <div class="rounded-xl border border-white/10 bg-white/[0.03] p-5 text-sm backdrop-blur-sm">
                    <div class="flex items-center justify-between text-xs text-zinc-400">
                        <span>Landscape · high · 1 reference</span>
                        <span class="inline-flex items-center gap-1.5"><span class="size-1.5 rounded-full bg-zinc-300" />Done</span>
                    </div>
                    <p class="mt-2 text-zinc-200">“A lighthouse on a cliff at dawn, oil painting”</p>
                    <dl class="mt-4 grid grid-cols-2 gap-3 border-t border-white/10 pt-4 font-mono text-[13px] tabular-nums">
                        <div>
                            <dt class="font-sans text-xs text-zinc-500">Estimated</dt>
                            <dd class="text-zinc-300">$0.4025</dd>
                        </div>
                        <div>
                            <dt class="font-sans text-xs text-zinc-500">Charged</dt>
                            <dd class="text-white">$0.381887500</dd>
                        </div>
                    </dl>
                </div>

                <ul class="grid gap-2 text-sm text-zinc-400">
                    <li>See the price before you generate.</li>
                    <li>Pay only for images that succeed.</li>
                    <li>New accounts start with $2 of credit.</li>
                </ul>
            </div>

            <p class="relative text-xs text-zinc-500">Built on the Pixelforge API.</p>
        </aside>

        <!-- the form -->
        <main class="flex items-center justify-center px-6 py-12">
            <div class="grid w-full max-w-[360px] gap-7">
                <Link :href="home()" class="flex items-center gap-2 text-sm font-medium lg:hidden">
                    <span class="grid size-8 place-items-center rounded-lg bg-primary text-primary-foreground"><AppLogoIcon class="size-[18px] fill-current" /></span>
                    {{ name }}
                </Link>
                <div class="grid gap-1.5">
                    <h1 v-if="title" class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
                    <p v-if="description" class="text-sm text-muted-foreground">{{ description }}</p>
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
