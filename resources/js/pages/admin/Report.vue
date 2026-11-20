<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { AlertTriangle, Check, ChevronRight, X } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import { exactUsd, usd } from '@/lib/money';
import { report } from '@/routes/admin';

type Row = { generations: number; charged: number; provider: number; profit: number };
type Day = Row & { day: string; pixelforge: number | null; users: (Row & { user_id: number; name: string })[] };

const props = defineProps<{
    start: string;
    end: string;
    days: Day[];
    users: (Row & { user_id: number; name: string; email: string })[];
    totals: Row & { pixelforge: number | null };
    usageError: string | null;
}>();

defineOptions({ layout: { breadcrumbs: [{ title: 'Admin report', href: report() }] } });

const range = ref({ start: props.start, end: props.end });
const apply = () => router.get(report().url, range.value, { preserveScroll: true });
const open = ref<Set<string>>(new Set());
const toggle = (day: string) => (open.value.has(day) ? open.value.delete(day) : open.value.add(day));
// our provider cost for a day should equal what Pixelforge billed this key for that day, to the nanodollar
const matches = (d: Day) => d.pixelforge !== null && d.pixelforge === d.provider;
</script>

<template>
    <Head title="Admin report" />

    <div class="mx-auto grid w-full max-w-6xl gap-5 p-4">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-lg font-semibold">Spend, provider cost and profit</h1>
                <p class="text-sm text-muted-foreground">
                    By the UTC day each generation completed, which is how Pixelforge bills, so each day can be checked against GET /v1/usage.
                </p>
            </div>
            <form class="flex items-end gap-2 text-sm" @submit.prevent="apply">
                <label class="grid gap-1">From<input v-model="range.start" type="date" class="h-9 rounded-md border bg-transparent px-2" /></label>
                <label class="grid gap-1">To<input v-model="range.end" type="date" class="h-9 rounded-md border bg-transparent px-2" /></label>
                <Button type="submit" variant="outline">Show</Button>
            </form>
        </div>

        <p v-if="usageError" class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
            <AlertTriangle class="size-4" />{{ usageError }}
        </p>

        <div class="grid gap-3 sm:grid-cols-4">
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Users were charged</p>
                <p class="text-xl font-semibold tabular-nums" :title="`$${exactUsd(totals.charged)}`">{{ usd(totals.charged) }}</p>
                <p class="text-xs text-muted-foreground">{{ totals.generations }} generations</p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Pixelforge charged us</p>
                <p class="text-xl font-semibold tabular-nums" :title="`$${exactUsd(totals.provider)}`">{{ usd(totals.provider) }}</p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Profit</p>
                <p class="text-xl font-semibold text-emerald-700 tabular-nums dark:text-emerald-400" :title="`$${exactUsd(totals.profit)}`">{{ usd(totals.profit) }}</p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Pixelforge's own figure</p>
                <p class="text-xl font-semibold tabular-nums">{{ totals.pixelforge === null ? '—' : usd(totals.pixelforge) }}</p>
                <p v-if="totals.pixelforge !== null" :class="['flex items-center gap-1 text-xs', totals.pixelforge === totals.provider ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700']">
                    <component :is="totals.pixelforge === totals.provider ? Check : X" class="size-3.5" />
                    {{ totals.pixelforge === totals.provider ? 'Matches our records exactly' : `Differs by $${exactUsd(totals.pixelforge - totals.provider)}` }}
                </p>
            </div>
        </div>

        <section class="overflow-x-auto rounded-xl border bg-card">
            <table class="w-full min-w-[40rem] text-sm">
                <thead class="border-b text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-2 font-medium">Day (UTC)</th>
                        <th class="px-3 py-2 text-right font-medium">Generations</th>
                        <th class="px-3 py-2 text-right font-medium">Charged</th>
                        <th class="px-3 py-2 text-right font-medium">Provider cost</th>
                        <th class="px-3 py-2 text-right font-medium">Profit</th>
                        <th class="px-3 py-2 text-right font-medium">Pixelforge billed</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="d in days" :key="d.day">
                        <tr :class="['border-b last:border-0', d.users.length ? 'cursor-pointer hover:bg-muted/50' : 'text-muted-foreground']" @click="d.users.length && toggle(d.day)">
                            <td class="px-3 py-2">
                                <span class="flex items-center gap-1">
                                    <ChevronRight v-if="d.users.length" :class="['size-3.5 transition-transform', open.has(d.day) && 'rotate-90']" />{{ d.day }}
                                </span>
                            </td>
                            <td class="px-3 py-2 text-right tabular-nums">{{ d.generations }}</td>
                            <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(d.charged)}`">{{ usd(d.charged) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(d.provider)}`">{{ usd(d.provider) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(d.profit)}`">{{ usd(d.profit) }}</td>
                            <td class="px-3 py-2 text-right tabular-nums">
                                <span v-if="d.pixelforge === null" class="text-muted-foreground">—</span>
                                <span v-else :class="['inline-flex items-center gap-1', matches(d) ? 'text-emerald-700 dark:text-emerald-400' : 'text-rose-700']" :title="`$${exactUsd(d.pixelforge)}`">
                                    <component :is="matches(d) ? Check : X" class="size-3.5" />{{ usd(d.pixelforge) }}
                                </span>
                            </td>
                        </tr>
                        <tr v-for="u in open.has(d.day) ? d.users : []" :key="`${d.day}-${u.user_id}`" class="border-b bg-muted/30 text-xs">
                            <td class="py-1.5 pr-3 pl-8">{{ u.name }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ u.generations }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ usd(u.charged) }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ usd(u.provider) }}</td>
                            <td class="px-3 py-1.5 text-right tabular-nums">{{ usd(u.profit) }}</td>
                            <td />
                        </tr>
                    </template>
                </tbody>
            </table>
        </section>

        <section class="overflow-x-auto rounded-xl border bg-card">
            <h2 class="border-b px-3 py-2 text-sm font-medium">By user, {{ start }} to {{ end }}</h2>
            <table class="w-full min-w-[36rem] text-sm">
                <thead class="border-b text-left text-xs text-muted-foreground">
                    <tr>
                        <th class="px-3 py-2 font-medium">User</th>
                        <th class="px-3 py-2 text-right font-medium">Generations</th>
                        <th class="px-3 py-2 text-right font-medium">Charged</th>
                        <th class="px-3 py-2 text-right font-medium">Provider cost</th>
                        <th class="px-3 py-2 text-right font-medium">Profit</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="u in users" :key="u.user_id" class="border-b last:border-0">
                        <td class="px-3 py-2">{{ u.name }} <span class="text-xs text-muted-foreground">{{ u.email }}</span></td>
                        <td class="px-3 py-2 text-right tabular-nums">{{ u.generations }}</td>
                        <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(u.charged)}`">{{ usd(u.charged) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(u.provider)}`">{{ usd(u.provider) }}</td>
                        <td class="px-3 py-2 text-right tabular-nums" :title="`$${exactUsd(u.profit)}`">{{ usd(u.profit) }}</td>
                    </tr>
                    <tr v-if="!users.length"><td colspan="5" class="px-3 py-6 text-center text-muted-foreground">No completed generations in this range.</td></tr>
                </tbody>
            </table>
        </section>
    </div>
</template>
