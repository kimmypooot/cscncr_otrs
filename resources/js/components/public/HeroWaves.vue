<template>
    <svg
        class="hero-waves"
        viewBox="0 24 150 28"
        preserveAspectRatio="none"
        aria-hidden="true"
    >
        <defs>
            <path
                id="wave-path"
                d="M-160 44c30 0 58-18 88-18s 58 18 88 18 58-18 88-18 58 18 88 18 v44h-352z"
            />
        </defs>
        <use href="#wave-path" x="50" y="3" fill="rgb(255 255 255 / .1)" />
        <use href="#wave-path" x="50" y="0" fill="rgb(255 255 255 / .2)" />
        <use href="#wave-path" x="50" y="9" fill="var(--color-wash)" />
    </svg>
</template>
