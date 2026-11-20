<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, CircleCheck, Gauge, Receipt, RefreshCw } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { login, register, studio } from '@/routes';

defineProps<{ canRegister?: boolean }>();

const outputTokens = [
    { quality: 'Low', square: 280, wide: 420 },
    { quality: 'Medium', square: '1,100', wide: '1,650' },
    { quality: 'High', square: '4,300', wide: '6,450' },
];
</script>

<template>
    <Head title="Images from a prompt, priced to the nanodollar" />

    <div class="min-h-screen bg-background text-foreground">
        <!-- nav -->
        <header class="sticky top-0 z-30 border-b border-border/60 bg-background/80 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-6">
                <Link href="/" class="flex items-center gap-2.5 text-[15px] font-medium">
                    <span class="grid size-8 place-items-center rounded-lg bg-foreground text-background"><AppLogoIcon class="size-[18px] fill-current" /></span>
                    Pixelforge Studio
                </Link>
                <nav class="flex items-center gap-1 text-sm">
                    <a href="#pricing" class="hidden rounded-md px-3 py-2 text-muted-foreground hover:text-foreground sm:block">How pricing works</a>
                    <template v-if="$page.props.auth.user">
                        <Link :href="studio()" class="rounded-md bg-foreground px-4 py-2 font-medium text-background">Open the studio</Link>
                    </template>
                    <template v-else>
                        <Link :href="login()" class="rounded-md px-3 py-2 text-muted-foreground hover:text-foreground">Log in</Link>
                        <Link :href="register()" class="rounded-md bg-foreground px-4 py-2 font-medium text-background">Get started</Link>
                    </template>
                </nav>
            </div>
        </header>

        <!-- hero -->
        <section class="relative overflow-hidden">
            <div
                class="pointer-events-none absolute inset-0 opacity-[0.5] [background-image:linear-gradient(to_right,var(--border)_1px,transparent_1px),linear-gradient(to_bottom,var(--border)_1px,transparent_1px)] [background-size:40px_40px] [mask-image:radial-gradient(ellipse_at_50%_0%,#000_20%,transparent_70%)]"
            />
            <div class="relative mx-auto grid max-w-6xl gap-14 px-6 pt-20 pb-24 lg:grid-cols-[minmax(0,1fr)_minmax(0,30rem)] lg:items-center lg:pt-28">
                <div class="grid gap-6">
                    <p class="w-fit rounded-full border px-3 py-1 text-xs text-muted-foreground">$2 of free credit when you sign up</p>
                    <h1 class="text-4xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-6xl">Images from a prompt, priced to the nanodollar.</h1>
                    <p class="max-w-xl text-lg text-muted-foreground text-pretty">
                        See what an image will cost before you make it. Pay only for the ones that succeed. Every charge is worked out from the real token
                        count, never guessed.
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <Link :href="$page.props.auth.user ? studio() : register()" class="inline-flex items-center gap-2 rounded-md bg-foreground px-5 py-3 text-sm font-medium text-background">
                            Start generating <ArrowRight class="size-4" />
                        </Link>
                        <a href="#pricing" class="rounded-md border px-5 py-3 text-sm font-medium hover:bg-accent">See how it's priced</a>
                    </div>
                </div>

                <!-- the product, drawn: a prompt, its price, the result -->
                <div class="relative">
                    <div class="absolute -inset-4 -z-10 rounded-3xl bg-gradient-to-b from-muted to-transparent" />
                    <div class="overflow-hidden rounded-2xl border bg-card shadow-[0_30px_80px_-30px_rgb(0_0_0/0.35)]">
                        <div class="flex items-center gap-1.5 border-b px-4 py-3">
                            <span class="size-2.5 rounded-full bg-muted-foreground/25" /><span class="size-2.5 rounded-full bg-muted-foreground/25" /><span class="size-2.5 rounded-full bg-muted-foreground/25" />
                            <span class="ml-3 text-xs text-muted-foreground">Studio</span>
                        </div>
                        <div class="grid gap-4 p-5">
                            <div class="rounded-lg border px-3 py-2.5 text-sm">A lighthouse on a cliff at dawn, oil painting<span class="ml-0.5 inline-block h-4 w-px translate-y-0.5 animate-pulse bg-foreground" /></div>
                            <div class="flex gap-1.5 text-xs">
                                <span class="rounded-md border bg-muted px-2.5 py-1 font-medium">Landscape</span>
                                <span class="rounded-md border bg-muted px-2.5 py-1 font-medium">High</span>
                                <span class="rounded-md border px-2.5 py-1 text-muted-foreground">1 reference</span>
                            </div>
                            <div class="grid aspect-[3/2] place-items-center rounded-lg bg-[repeating-linear-gradient(135deg,var(--muted)_0_12px,transparent_12px_24px)] text-xs text-muted-foreground">
                                <span class="rounded-full border bg-background px-3 py-1">Generating…</span>
                            </div>
                            <dl class="grid grid-cols-3 gap-3 rounded-lg bg-muted/70 p-3 text-xs">
                                <div><dt class="text-muted-foreground">Estimate</dt><dd class="mt-0.5 font-mono text-sm tabular-nums">$0.4025</dd></div>
                                <div><dt class="text-muted-foreground">At most</dt><dd class="mt-0.5 font-mono text-sm tabular-nums">$0.4572</dd></div>
                                <div><dt class="text-muted-foreground">Charged</dt><dd class="mt-0.5 font-mono text-sm font-medium tabular-nums">$0.381887500</dd></div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- three promises -->
        <section class="border-y bg-muted/30">
            <div class="mx-auto grid max-w-6xl gap-px overflow-hidden px-6 py-16 sm:grid-cols-3 sm:gap-10">
                <div class="grid content-start gap-3">
                    <Gauge class="size-5" />
                    <h2 class="font-semibold">The price before you generate</h2>
                    <p class="text-sm text-muted-foreground">A likely price and the most it can cost, updating as you type. No surprises on your balance.</p>
                </div>
                <div class="grid content-start gap-3">
                    <Receipt class="size-5" />
                    <h2 class="font-semibold">Pay only for success</h2>
                    <p class="text-sm text-muted-foreground">Failed images cost nothing. Every charge is recorded once, to nine decimal places, from the real token count.</p>
                </div>
                <div class="grid content-start gap-3">
                    <RefreshCw class="size-5" />
                    <h2 class="font-semibold">Live from start to finish</h2>
                    <p class="text-sm text-muted-foreground">Queued, generating, done. Your gallery updates on its own, and if something goes wrong it says what.</p>
                </div>
            </div>
        </section>

        <!-- pricing explained -->
        <section id="pricing" class="mx-auto grid max-w-6xl gap-12 px-6 py-24 lg:grid-cols-2">
            <div class="grid content-start gap-4">
                <h2 class="text-3xl font-semibold tracking-tight">How the price is worked out</h2>
                <p class="text-muted-foreground">
                    Each image is priced by the tokens it uses, at Pixelforge's published rates, plus 25%. Two parts are only known when the image
                    finishes, so before you generate you see a range, and afterwards the exact figure.
                </p>
                <ul class="mt-2 grid gap-3 text-sm">
                    <li class="flex gap-3"><CircleCheck class="mt-0.5 size-4 shrink-0" /><span><b class="font-medium">Your prompt:</b> about one token per 4 characters, within 15%.</span></li>
                    <li class="flex gap-3"><CircleCheck class="mt-0.5 size-4 shrink-0" /><span><b class="font-medium">Reference images:</b> 765 tokens each.</span></li>
                    <li class="flex gap-3"><CircleCheck class="mt-0.5 size-4 shrink-0" /><span><b class="font-medium">The image itself:</b> a fixed number of tokens for its size and quality.</span></li>
                    <li class="flex gap-3"><CircleCheck class="mt-0.5 size-4 shrink-0" /><span><b class="font-medium">Thinking:</b> the model reasons first, within a range set by quality.</span></li>
                </ul>
            </div>
            <div class="overflow-hidden rounded-2xl border">
                <table class="w-full text-sm">
                    <caption class="border-b bg-muted/40 px-4 py-3 text-left text-xs font-medium text-muted-foreground">Image tokens by size and quality</caption>
                    <thead class="text-left text-xs text-muted-foreground">
                        <tr class="border-b">
                            <th class="px-4 py-2.5 font-medium">Quality</th>
                            <th class="px-4 py-2.5 text-right font-medium">Square</th>
                            <th class="px-4 py-2.5 text-right font-medium">Landscape / portrait</th>
                        </tr>
                    </thead>
                    <tbody class="font-mono tabular-nums">
                        <tr v-for="r in outputTokens" :key="r.quality" class="border-b last:border-0">
                            <td class="px-4 py-3 font-sans">{{ r.quality }}</td>
                            <td class="px-4 py-3 text-right">{{ r.square }}</td>
                            <td class="px-4 py-3 text-right">{{ r.wide }}</td>
                        </tr>
                    </tbody>
                </table>
                <p class="border-t bg-muted/40 px-4 py-3 text-xs text-muted-foreground">
                    Example: a high-quality landscape with one reference image comes to about $0.40 before it runs, and is charged the exact amount after.
                </p>
            </div>
        </section>

        <!-- closing -->
        <section class="mx-auto max-w-6xl px-6 pb-24">
            <div class="grid justify-items-center gap-5 rounded-3xl bg-foreground px-6 py-16 text-center text-background">
                <h2 class="text-3xl font-semibold tracking-tight">Make your first image</h2>
                <p class="max-w-md text-background/70">Sign up and you start with $2 of credit, enough for dozens of images.</p>
                <Link :href="$page.props.auth.user ? studio() : register()" class="inline-flex items-center gap-2 rounded-md bg-background px-5 py-3 text-sm font-medium text-foreground">
                    Get started <ArrowRight class="size-4" />
                </Link>
            </div>
        </section>

        <footer class="border-t">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-6 py-6 text-xs text-muted-foreground">
                <span class="flex items-center gap-2"><AppLogoIcon class="size-4 fill-current" />Pixelforge Studio</span>
                <span>Images by the Pixelforge API. Credits are for demonstration; no payment is taken.</span>
            </div>
        </footer>
    </div>
</template>
