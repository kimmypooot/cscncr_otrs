import type { Component } from 'vue';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

/** The HTML of one component, with text in its default slot. */
export const render = (component: Component, props = {}, slot = '') =>
    renderToString(
        createSSRApp({ render: () => h(component, props, () => slot) }),
    );
