import { expect, it } from 'vite-plus/test';
import NotificationBell from '@/components/NotificationBell.vue';
import { render } from './render';

it('says how many are new', async () => {
    const some = await render(NotificationBell, {
        bell: { unread: 3, items: [] },
    });

    expect(some).toContain('aria-label="Notifications, 3 new"');
    expect(some).toMatch(/>3<\/span>/);
});

it('shows no number when all are read', async () => {
    const none = await render(NotificationBell, {
        bell: { unread: 0, items: [] },
    });

    expect(none).toContain('aria-label="Notifications"');
    expect(none).not.toContain('bg-csc-red');
});
