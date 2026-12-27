import { expect, it } from 'vite-plus/test';
import UploadProgress from '@/components/UploadProgress.vue';
import { render } from './render';

const at = (percentage: number) => ({ progress: { percentage } });

it('is not there before a file is sent', async () => {
    expect(await render(UploadProgress, { progress: null })).not.toContain(
        'progressbar',
    );
});

it('says how much of the file has been sent', async () => {
    const html = await render(UploadProgress, at(40));

    expect(html).toContain('role="progressbar"');
    expect(html).toContain('aria-valuenow="40"');
    expect(html).toContain('Uploading, 40%');
});

it('does not say it is finished while the server is still working', async () => {
    const html = await render(UploadProgress, at(100));

    expect(html).toContain('Almost done');
    expect(html).not.toContain('Uploading');
});
