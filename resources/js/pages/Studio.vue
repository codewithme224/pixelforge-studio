<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, CircleCheck, ImageOff, Loader2, Plus, RotateCw, Sparkles, Wallet, X } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { estimate as estimateFor } from '@/lib/estimate';
import type { Pricing } from '@/lib/estimate';
import { balance as balanceText, exactUsd, usd } from '@/lib/money';
import { studio } from '@/routes';
import { store as buyCredits } from '@/routes/credits';
import { store as generate } from '@/routes/generations';

type Generation = {
    id: number;
    status: 'pending' | 'queued' | 'processing' | 'succeeded' | 'failed';
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    estimate: number;
    estimate_max: number;
    charge: number | null;
    usage: Record<string, number> | null;
    error: string | null;
    image_url: string | null;
    image_expired: boolean;
    created_at: string;
    completed_at: string | null;
    retrying: boolean;
};
type Page<T> = { data: T[]; links: { url: string | null; label: string; active: boolean }[]; total: number; last_page: number };

const props = defineProps<{
    pricing: Pricing | null;
    generations: Page<Generation>;
    balance: number;
    sizes: string[];
    qualities: string[];
    stats: { images: number; spent: number; average: number; failed: number };
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Studio', href: studio() }] } });

// ---- the form, with its price worked out as you type ----
const form = useForm({ prompt: '', size: '1024x1024', quality: 'medium', reference_images: [] as string[] });
const estimate = computed(() =>
    props.pricing ? estimateFor(props.pricing, form.prompt, form.size, form.quality, form.reference_images.filter((u) => u.trim()).length) : null,
);
const balanceError = computed(() => (form.errors as Record<string, string | undefined>).balance);
const canAfford = computed(() => !estimate.value || props.balance >= estimate.value.max);
const submit = () =>
    form
        .transform((d) => ({ ...d, reference_images: d.reference_images.map((u) => u.trim()).filter(Boolean) }))
        .post(generate().url, { preserveScroll: true, onSuccess: () => form.reset('prompt', 'reference_images') });
const addReference = () => form.reference_images.length < 4 && form.reference_images.push('');
const sizeLabel: Record<string, string> = { '1024x1024': 'Square', '1536x1024': 'Landscape', '1024x1536': 'Portrait' };
const aspect: Record<string, string> = { '1024x1024': 'aspect-square', '1536x1024': 'aspect-[3/2]', '1024x1536': 'aspect-[2/3]' };

// ---- credits ----
const buying = ref<number | null>(null);
const buy = (dollars: number) => {
    buying.value = dollars;
    router.post(buyCredits().url, { dollars }, { preserveScroll: true, onFinish: () => (buying.value = null) });
};

// ---- live status: while anything is still running, check back every 2 seconds ----
const running = computed(() => props.generations.data.some((g) => !['succeeded', 'failed'].includes(g.status)));
let timer: ReturnType<typeof setInterval> | undefined;
watch(
    running,
    (on) => {
        clearInterval(timer);
        if (on) {
            timer = setInterval(() => router.reload({ only: ['generations', 'balance', 'stats'] }), 2000);
        }
    },
    { immediate: true },
);
onBeforeUnmount(() => clearInterval(timer));

const statusLabel = (g: Generation) =>
    ({
        pending: g.retrying ? 'Waiting for Pixelforge' : 'Sending',
        queued: 'Queued',
        processing: 'Generating',
        succeeded: 'Done',
        failed: 'Failed',
    })[g.status];
const statusTone = (g: Generation) =>
    ({
        pending: 'border bg-background/90 text-muted-foreground',
        queued: 'border bg-background/90 text-foreground',
        processing: 'border bg-background/90 text-foreground',
        succeeded: 'bg-foreground text-background',
        failed: 'bg-destructive text-white',
    })[g.status];
const tokenLine = (u: Record<string, number>) =>
    `${u.input_text_tokens} text · ${u.input_image_tokens} image · ${u.output_tokens} output · ${u.reasoning_tokens} reasoning tokens`;
</script>

<template>
    <Head title="Studio" />

    <div class="mx-auto grid w-full max-w-7xl gap-6 p-4 md:p-6 lg:grid-cols-[minmax(0,26rem)_minmax(0,1fr)] lg:items-start">
        <!-- header: credit and what you've made -->
        <header class="grid gap-4 lg:col-span-2">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-semibold tracking-tight">Studio</h1>
                    <p class="text-sm text-muted-foreground">Write a prompt, check the price, generate. You only pay for images that succeed.</p>
                </div>
            </div>
            <div class="grid overflow-hidden rounded-xl border bg-card sm:grid-cols-4">
                <div class="flex items-center justify-between gap-3 border-b p-4 sm:col-span-2 sm:border-r sm:border-b-0">
                    <div>
                        <p class="flex items-center gap-1.5 text-xs text-muted-foreground"><Wallet class="size-3.5" />Credit</p>
                        <p class="mt-1 text-2xl font-semibold tabular-nums" :title="`$${exactUsd(balance)}`">{{ balanceText(balance) }}</p>
                    </div>
                    <div class="grid justify-items-end gap-1.5">
                        <div class="flex gap-1.5">
                            <Button v-for="d in [5, 10, 25]" :key="d" variant="outline" size="sm" :disabled="buying !== null" @click="buy(d)">
                                <Loader2 v-if="buying === d" class="animate-spin" /><Plus v-else />${{ d }}
                            </Button>
                        </div>
                        <p class="text-[11px] text-muted-foreground">Demo top-up: no payment taken</p>
                    </div>
                </div>
                <div class="border-b p-4 sm:border-r sm:border-b-0">
                    <p class="text-xs text-muted-foreground">Images made</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.images }}</p>
                    <p class="text-[11px] text-muted-foreground">{{ stats.failed ? `${stats.failed} failed, not charged` : 'None failed' }}</p>
                </div>
                <div class="p-4">
                    <p class="text-xs text-muted-foreground">Spent</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums" :title="`$${exactUsd(stats.spent)}`">{{ usd(stats.spent) }}</p>
                    <p class="text-[11px] text-muted-foreground">{{ stats.images ? `About ${usd(stats.average)} an image` : 'Nothing yet' }}</p>
                </div>
            </div>
        </header>

        <!-- left: the form -->
        <div class="grid gap-4 lg:sticky lg:top-4">
            <form class="grid gap-4 rounded-xl border bg-card p-4" @submit.prevent="submit">
                <div class="grid gap-1.5">
                    <label for="prompt" class="text-sm font-medium">Prompt</label>
                    <textarea
                        id="prompt"
                        v-model="form.prompt"
                        rows="4"
                        maxlength="4000"
                        required
                        placeholder="A lighthouse on a cliff at dawn, oil painting"
                        class="min-h-24 rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <div class="flex justify-between text-xs text-muted-foreground">
                        <span>Try <code>[fail]</code>, <code>[slow]</code> or <code>[duplicate]</code> to test error handling.</span>
                        <span class="tabular-nums">{{ form.prompt.length }}/4000</span>
                    </div>
                    <InputError :message="form.errors.prompt" />
                </div>

                <div class="grid gap-1.5">
                    <span class="text-sm font-medium">Size</span>
                    <div class="grid grid-cols-3 gap-1.5">
                        <button
                            v-for="s in sizes"
                            :key="s"
                            type="button"
                            :class="['grid justify-items-center gap-1 rounded-md border px-2 py-2 text-xs', form.size === s ? 'border-primary bg-primary/5 font-medium' : 'hover:bg-accent']"
                            @click="form.size = s"
                        >
                            <span :class="['w-6 rounded-[3px] border-2 border-current', aspect[s]]" />
                            {{ sizeLabel[s] }}<span class="text-[10px] text-muted-foreground">{{ s.replace('x', '×') }}</span>
                        </button>
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <span class="text-sm font-medium">Quality</span>
                    <div class="grid grid-cols-3 gap-1.5">
                        <button
                            v-for="q in qualities"
                            :key="q"
                            type="button"
                            :class="['rounded-md border px-2 py-2 text-sm capitalize', form.quality === q ? 'border-primary bg-primary/5 font-medium' : 'hover:bg-accent']"
                            @click="form.quality = q"
                        >
                            {{ q }}
                        </button>
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium">Reference images <span class="font-normal text-muted-foreground">(optional, up to 4)</span></span>
                        <Button v-if="form.reference_images.length < 4" type="button" variant="ghost" size="sm" @click="addReference"><Plus />Add URL</Button>
                    </div>
                    <div v-for="(_, i) in form.reference_images" :key="i" class="flex gap-1.5">
                        <input
                            v-model="form.reference_images[i]"
                            type="url"
                            placeholder="https://example.com/style.png"
                            class="h-9 min-w-0 flex-1 rounded-md border bg-transparent px-3 text-sm shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        />
                        <Button type="button" variant="ghost" size="icon" aria-label="Remove" @click="form.reference_images.splice(i, 1)"><X /></Button>
                    </div>
                    <InputError v-for="(msg, key) in form.errors" v-show="String(key).startsWith('reference_images')" :key="key" :message="msg" />
                </div>

                <!-- the price, before submitting -->
                <div class="rounded-lg bg-muted/60 p-3 text-sm">
                    <template v-if="estimate">
                        <div class="flex items-baseline justify-between gap-2">
                            <span class="text-muted-foreground">Estimated cost</span>
                            <span class="text-lg font-semibold tabular-nums" :title="`$${exactUsd(estimate.likely)}`">{{ usd(estimate.likely) }}</span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Between {{ usd(estimate.min) }} and {{ usd(estimate.max) }}. The exact price is known when it finishes, and you only pay
                            for images that succeed. Up to {{ usd(estimate.max) }} is held from your credit while it runs.
                        </p>
                        <details class="mt-2 text-xs text-muted-foreground">
                            <summary class="cursor-pointer">How it's worked out</summary>
                            <ul class="mt-1.5 grid gap-0.5 tabular-nums">
                                <li>Prompt: {{ estimate.tokens.text[0] }}–{{ estimate.tokens.text[1] }} text tokens</li>
                                <li>Reference images: {{ estimate.tokens.image }} image tokens</li>
                                <li>Image: {{ estimate.tokens.output }} output tokens (exact for this size and quality)</li>
                                <li>Thinking: {{ estimate.tokens.reasoning[0] }}–{{ estimate.tokens.reasoning[1] }} reasoning tokens</li>
                                <li>Priced at Pixelforge's current rates, plus 25%.</li>
                            </ul>
                        </details>
                    </template>
                    <p v-else class="flex items-center gap-1.5 text-amber-700 dark:text-amber-300"><AlertTriangle class="size-4" />Pricing is unavailable right now, so you can't generate until it's back.</p>
                </div>

                <InputError :message="balanceError" />
                <p v-if="estimate && !canAfford && !balanceError" class="text-sm text-amber-700 dark:text-amber-300">
                    This can cost up to {{ usd(estimate.max) }} and you have {{ balanceText(balance) }}. Add credit to generate it.
                </p>

                <Button type="submit" size="lg" :disabled="form.processing || !estimate || !canAfford || !form.prompt.trim()">
                    <Loader2 v-if="form.processing" class="animate-spin" /><Sparkles v-else />Generate
                    <span v-if="estimate" class="font-normal opacity-80">· about {{ usd(estimate.likely) }}</span>
                </Button>
            </form>
        </div>

        <!-- right: history with live status -->
        <section class="grid gap-3">
            <div class="flex items-baseline justify-between">
                <h2 class="text-base font-semibold">Your images <span class="font-normal text-muted-foreground">· {{ generations.total }}</span></h2>
                <span v-if="running" class="flex items-center gap-1.5 text-xs text-muted-foreground"><RotateCw class="size-3.5 animate-spin" />Updating live</span>
            </div>

            <div v-if="!generations.data.length" class="grid place-items-center rounded-xl border border-dashed p-12 text-center text-sm text-muted-foreground">
                <Sparkles class="mb-2 size-6" />Nothing yet. Write a prompt to make your first image.
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <article v-for="g in generations.data" :key="g.id" class="overflow-hidden rounded-xl border bg-card">
                    <div :class="['relative grid place-items-center bg-muted', aspect[g.size]]">
                        <img v-if="g.status === 'succeeded' && g.image_url && !g.image_expired" :src="g.image_url" :alt="g.prompt" class="size-full object-cover" loading="lazy" />
                        <div v-else-if="g.status === 'succeeded'" class="grid justify-items-center gap-1 p-4 text-center text-xs text-muted-foreground">
                            <ImageOff class="size-5" />The image link expired (Pixelforge keeps images for 24 hours).
                        </div>
                        <div v-else-if="g.status === 'failed'" class="grid justify-items-center gap-1.5 p-4 text-center text-xs text-muted-foreground">
                            <AlertTriangle class="size-5" />{{ g.error }}
                        </div>
                        <div v-else class="grid size-full place-items-center bg-[repeating-linear-gradient(135deg,var(--muted)_0_12px,transparent_12px_24px)] text-xs text-muted-foreground">
                            <span class="flex items-center gap-1.5 rounded-full border bg-background px-3 py-1"><Loader2 class="size-3.5 animate-spin" />{{ statusLabel(g) }}…</span>
                        </div>
                        <span :class="['absolute top-2 left-2 rounded-full px-2 py-0.5 text-[11px] font-medium', statusTone(g)]">{{ statusLabel(g) }}</span>
                    </div>
                    <div class="grid gap-2 p-3 text-sm">
                        <p class="line-clamp-2" :title="g.prompt">{{ g.prompt }}</p>
                        <p class="text-xs text-muted-foreground capitalize">{{ sizeLabel[g.size] }} · {{ g.quality }}<template v-if="g.reference_images.length"> · {{ g.reference_images.length }} reference</template></p>
                        <dl class="grid grid-cols-2 gap-2 rounded-lg bg-muted/60 p-2 text-xs">
                            <div>
                                <dt class="text-muted-foreground">Estimated</dt>
                                <dd class="tabular-nums" :title="`Up to $${exactUsd(g.estimate_max)}`">{{ usd(g.estimate) }}</dd>
                            </div>
                            <div>
                                <dt class="text-muted-foreground">Actual</dt>
                                <dd class="font-medium tabular-nums">
                                    <span v-if="g.status === 'succeeded'" :title="`$${exactUsd(g.charge ?? 0)}`" class="flex items-center gap-1"><CircleCheck class="size-3.5" />{{ usd(g.charge) }}</span>
                                    <span v-else-if="g.status === 'failed'">$0 <span class="font-normal text-muted-foreground">(not charged)</span></span>
                                    <span v-else class="font-normal text-muted-foreground">when it finishes</span>
                                </dd>
                            </div>
                        </dl>
                        <p v-if="g.usage" class="text-[11px] text-muted-foreground tabular-nums">{{ tokenLine(g.usage) }}</p>
                    </div>
                </article>
            </div>

            <nav v-if="generations.last_page > 1" class="flex flex-wrap justify-center gap-1">
                <Link
                    v-for="l in generations.links"
                    :key="l.label"
                    :href="l.url ?? ''"
                    preserve-scroll
                    :class="['rounded-md border px-3 py-1 text-sm', l.active ? 'bg-primary text-primary-foreground' : 'hover:bg-accent', !l.url && 'pointer-events-none opacity-40']"
                    ><span v-html="l.label"
                /></Link>
            </nav>
        </section>
    </div>
</template>
