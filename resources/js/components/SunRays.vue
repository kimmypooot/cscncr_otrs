<!-- The rays of the flag's sun. Decoration: colour and size come from the caller. -->
<template>
    <svg viewBox="-200 -200 400 400" aria-hidden="true">
        <g v-for="i in 8" :key="i" :transform="`rotate(${i * 45})`">
            <path d="M-13-62 -20-190 0-198 20-190 13-62Z" fill="currentColor" />
            <path
                d="M-25-58 -50-172 -34-177 -17-62ZM25-58 50-172 34-177 17-62Z"
                fill="currentColor"
                opacity=".55"
            />
        </g>
        <circle r="50" fill="currentColor" />
    </svg>
</template>
