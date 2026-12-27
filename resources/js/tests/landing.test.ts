import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vite-plus/test';
import Edit from '@/pages/landing-page/Edit.vue';
import Landing from '@/pages/public/Landing.vue';
import type { LandingContent } from '@/types/landing';
import { render } from './render';

vi.mock('@inertiajs/vue3', async (original) => ({
    ...(await original<object>()),
    Head: { render: () => null },
}));

const content = (): LandingContent => ({
    hero: {
        welcome: 'Hello',
        title: 'Our title',
        text: 'Our text',
        photo: '/site-photos/hero.jpg',
    },
    steps: {
        heading: 'Four steps',
        text: 'All online',
        items: ['One', 'Two', 'Three', 'Four'].map((title) => ({
            title,
            text: title + ' text',
        })),
        video_heading: 'The video',
        video_text: 'First part.\n\nSecond part.',
    },
    links: {
        heading: 'Links',
        items: [
            { icon: 'file', title: 'A page', text: '', url: '/trainings' },
            { icon: 'form', title: 'A file', text: '', url: '/letter.pdf' },
            { icon: 'form', title: 'A site', text: '', url: 'https://a.ph' },
        ],
    },
    announcements: {
        heading: 'News',
        text: 'Read this.',
        photos: [{ src: '/site-photos/news.jpg', alt: 'The news' }],
    },
    about: {
        heading: 'About us',
        text: 'Who we are <b>now</b>',
        points: 'First point\n\nSecond point\n',
        photo: '/site-photos/about.jpg',
        alt: 'Our office',
    },
});

const landing = (changes: Partial<LandingContent> = {}) => {
    const app = createSSRApp({
        render: () =>
            h(Landing, {
                register: [],
                content: { ...content(), ...changes },
            }),
    });
    Object.assign(app.config.globalProperties, {
        $page: { props: { auth: { participant: null } } },
    });

    return renderToString(app);
};

it('shows what HRD wrote, as plain text', async () => {
    const html = await landing();

    for (const words of ['Hello', 'Our title', 'Four steps', 'The video']) {
        expect(html).toContain(words);
    }
    expect(html).toContain('/site-photos/hero.jpg');
    expect(html).toContain('/site-photos/about.jpg');
    expect(html).toContain('&lt;b&gt;now');
    expect(html).toMatch(/First part\.\s*<\/p>/);
    expect(html.match(/(First|Second) point/g)).toHaveLength(2);
});

it('opens only other sites and files in a new tab', async () => {
    const links = (await landing()).match(/<a [^>]*>/g) ?? [];
    const opens = (url: string) =>
        links.find((a) => a.includes(`href="${url}"`))?.includes('_blank');

    expect(opens('/trainings')).toBe(false);
    expect(opens('/letter.pdf')).toBe(true);
    expect(opens('https://a.ph')).toBe(true);
});

it('hides the announcements when there are no pictures', async () => {
    const html = await landing({
        announcements: { heading: 'News', text: 'Read this.', photos: [] },
    });

    expect(html).not.toContain('Read this.');
    expect(html).toContain('About us');
});

it('fills the form with what is saved, and offers the original only where changed', async () => {
    const html = await render(Edit, { content: content(), changed: ['hero'] });

    for (const words of ['Our title', '/site-photos/news.jpg', '/letter.pdf']) {
        expect(html).toContain(words);
    }
    expect(html.match(/Restore original/g)).toHaveLength(1);
    expect(html).not.toContain('Not saved yet');
});
