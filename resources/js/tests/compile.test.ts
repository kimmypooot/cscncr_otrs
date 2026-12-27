/// <reference types="node" />
import { globSync, readFileSync } from 'node:fs';
import { expect, it } from 'vite-plus/test';
import { compileTemplate, parse } from 'vue/compiler-sfc';

/** The type check and the linter let a broken template through; the browser then shows nothing. */
it('can build every page', () => {
    const files = globSync('resources/js/**/*.vue');
    const broken = files.flatMap((filename) => {
        const { descriptor, errors } = parse(readFileSync(filename, 'utf8'), {
            filename,
        });
        const source = descriptor.template?.content;
        const found = source
            ? compileTemplate({ source, filename, id: 'x' }).errors
            : [];

        return [...errors, ...found].map(
            (error) =>
                `${filename}: ${typeof error === 'string' ? error : error.message}`,
        );
    });

    expect(files.length).toBeGreaterThan(100);
    expect(broken).toEqual([]);
}, 60_000);
