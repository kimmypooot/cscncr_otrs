<script setup lang="ts">
import { computed, useId } from 'vue';
import type { Flow, FlowStep } from '@/lib/help-flows';

/** A swimlane flowchart: one column per person, time going down. Narrow spaces and screen readers get the same steps as a list. */
const props = defineProps<{ flow: Flow }>();

const LANE = 214;
const ROW = 112;
const HEAD = 44;
const BOX = { w: 168, h: 64 };
const DIAMOND = { w: 186, h: 88 };
/** How far a line running beside a lane keeps from its border. */
const GUTTER = 9;

const marker = useId();
const rows = computed(
    () => Math.max(...props.flow.steps.map((step) => step.row)) + 1,
);
const width = computed(() => props.flow.lanes.length * LANE);
const height = computed(() => HEAD + rows.value * ROW);

const size = (step: FlowStep) => (step.kind === 'decision' ? DIAMOND : BOX);
const x = (step: FlowStep) => step.lane * LANE + LANE / 2;
const y = (step: FlowStep) => HEAD + step.row * ROW + ROW / 2;
const find = (id: string) => props.flow.steps.find((step) => step.id === id)!;
const number = (id: string) =>
    props.flow.steps.findIndex((step) => step.id === id) + 1;

const clear = (lane: number, from: number, to: number) =>
    !props.flow.steps.some(
        (step) => step.lane === lane && step.row > from && step.row < to,
    );

function route(a: FlowStep, b: FlowStep) {
    const side = b.lane < a.lane ? -1 : 1;
    const out = x(a) + (side * size(a).w) / 2;
    const top = y(b) - size(b).h / 2;
    const bottom = y(a) + size(a).h / 2;

    if (a.row === b.row) {
        return `M${out} ${y(a)}H${x(b) - (side * size(b).w) / 2}`;
    }

    if (a.lane === b.lane && b.row > a.row && clear(a.lane, a.row, b.row)) {
        return `M${x(a)} ${bottom}V${top}`;
    }

    // A decision leaves by its side, so its two answers do not start as one line.
    if (a.kind === 'decision' && a.lane !== b.lane && b.row > a.row) {
        return `M${out} ${y(a)}H${x(b)}V${top}`;
    }

    if (b.row === a.row + 1) {
        return `M${x(a)} ${bottom}V${y(a) + ROW / 2}H${x(b)}V${top}`;
    }

    // Back up, or past other steps: along the border of the lane.
    const beside = x(a) + side * (LANE / 2 - GUTTER);

    if (a.lane === b.lane) {
        return `M${out} ${y(a)}H${beside}V${y(b)}H${x(b) + size(b).w / 2}`;
    }

    const arrive = x(b) - side * (LANE / 2 - GUTTER);
    const gap = y(b) + (b.row > a.row ? -1 : 1) * (ROW / 2 + 10);

    return `M${out} ${y(a)}H${beside}V${gap}H${arrive}V${y(b)}H${x(b) - (side * size(b).w) / 2}`;
}

const lines = computed(() =>
    props.flow.links.map(([from, to, label]) => {
        const a = find(from);
        const b = find(to);
        const down =
            a.lane === b.lane && b.row > a.row && clear(a.lane, a.row, b.row);
        const side = b.lane < a.lane ? -1 : 1;

        return {
            key: from + to,
            path: route(a, b),
            label,
            x: down ? x(a) + 8 : x(a) + side * (size(a).w / 2 + 4),
            y: down ? y(a) + size(a).h / 2 + 14 : y(a) - 7,
            anchor: down || side > 0 ? 'start' : 'end',
        };
    }),
);

/** Where a step leads, in words, when that is not simply the next one. */
const outcomes = (id: string) =>
    props.flow.links
        .filter(
            ([from, to, label]) =>
                from === id && (label || number(to) !== number(id) + 1),
        )
        .map(([, to, label]) =>
            label
                ? `If ${label.toLowerCase()}, go to step ${number(to)}.`
                : `Then go to step ${number(to)}.`,
        );
</script>

<template>
    <figure class="@container">
        <svg
            aria-hidden="true"
            :viewBox="`0 0 ${width} ${height}`"
            class="mx-auto hidden w-full @4xl:block"
            :style="{ maxWidth: `${width * 1.15}px` }"
        >
            <defs>
                <marker
                    :id="marker"
                    viewBox="0 0 10 10"
                    refX="9"
                    refY="5"
                    markerWidth="7"
                    markerHeight="7"
                    orient="auto"
                >
                    <path d="M0 0 10 5 0 10z" class="fill-muted-foreground" />
                </marker>
            </defs>

            <g v-for="(lane, i) in flow.lanes" :key="lane">
                <rect
                    :x="i * LANE"
                    y="0"
                    :width="LANE"
                    :height="height"
                    class="stroke-border"
                    :class="i % 2 ? 'fill-card' : 'fill-muted/50'"
                />
                <rect
                    :x="i * LANE"
                    y="0"
                    :width="LANE"
                    :height="HEAD"
                    class="fill-accent stroke-border"
                />
                <text
                    :x="i * LANE + LANE / 2"
                    :y="HEAD / 2 + 5"
                    text-anchor="middle"
                    class="fill-accent-foreground text-[14px] font-bold"
                >
                    {{ lane }}
                </text>
            </g>

            <path
                v-for="line in lines"
                :key="line.key"
                :d="line.path"
                fill="none"
                stroke-width="1.5"
                class="stroke-muted-foreground"
                :marker-end="`url(#${marker})`"
            />

            <g v-for="(step, i) in flow.steps" :key="step.id">
                <polygon
                    v-if="step.kind === 'decision'"
                    :points="`${x(step)},${y(step) - DIAMOND.h / 2} ${x(step) + DIAMOND.w / 2},${y(step)} ${x(step)},${y(step) + DIAMOND.h / 2} ${x(step) - DIAMOND.w / 2},${y(step)}`"
                    stroke-width="1.5"
                    class="fill-warning stroke-warning-foreground"
                />
                <rect
                    v-else
                    :x="x(step) - BOX.w / 2"
                    :y="y(step) - BOX.h / 2"
                    :width="BOX.w"
                    :height="BOX.h"
                    :rx="step.kind ? BOX.h / 2 : 8"
                    stroke-width="1.5"
                    :class="
                        step.kind
                            ? 'fill-primary stroke-primary'
                            : 'fill-background stroke-primary'
                    "
                />
                <foreignObject
                    :x="x(step) - (step.kind === 'decision' ? 56 : 78)"
                    :y="y(step) - BOX.h / 2"
                    :width="step.kind === 'decision' ? 112 : 156"
                    :height="BOX.h"
                >
                    <div
                        class="flex h-full items-center justify-center text-center text-[12px] leading-tight font-medium"
                        :class="
                            step.kind === 'decision'
                                ? 'text-warning-foreground'
                                : step.kind
                                  ? 'text-primary-foreground'
                                  : 'text-foreground'
                        "
                    >
                        {{ i + 1 }}. {{ step.text }}
                    </div>
                </foreignObject>
            </g>

            <template v-for="line in lines" :key="line.key">
                <text
                    v-if="line.label"
                    :x="line.x"
                    :y="line.y"
                    :text-anchor="line.anchor"
                    class="fill-foreground stroke-card stroke-4 text-[13px] font-bold [paint-order:stroke]"
                >
                    {{ line.label }}
                </text>
            </template>
        </svg>

        <ol class="space-y-3 @4xl:sr-only">
            <li
                v-for="(step, i) in flow.steps"
                :key="step.id"
                class="flex gap-3 rounded-lg border p-3"
            >
                <span class="font-bold text-primary">{{ i + 1 }}</span>
                <span>
                    <b class="block text-sm text-muted-foreground">{{
                        flow.lanes[step.lane]
                    }}</b>
                    {{ step.text }}
                    <span
                        v-for="outcome in outcomes(step.id)"
                        :key="outcome"
                        class="block text-sm"
                        >{{ outcome }}</span
                    >
                </span>
            </li>
        </ol>
    </figure>
</template>
