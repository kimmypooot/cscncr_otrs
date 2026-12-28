<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Guards against hand-written internal URLs in the front end.
 *
 * This application is served from a subdirectory (/otrs_v2/public), so a
 * literal href="/login" does NOT point at this app — it resolves against the
 * domain root and lands on the legacy site. That fails in two ways, and the
 * quieter one is worse:
 *
 *   /login, /trainings  -> 404 on the legacy site, obviously broken.
 *   /verify             -> 200, because the legacy app has a verification page
 *                          of its own. The link appears to work while sending
 *                          people to the wrong application.
 *
 * The fix is to use the Wayfinder-generated helpers, which carry the mount
 * prefix and stay correct if it ever changes. This test fails if a literal path
 * creeps back in.
 *
 * Links that genuinely target the legacy app are listed in ALLOWED below.
 */
class NoHardCodedPathsTest extends TestCase
{
    /**
     * Paths that really do belong to the legacy app at the domain root.
     * Anything added here is a deliberate cross-application link.
     */
    private const ALLOWED = [
        '/proof_payment',
    ];

    /** Route prefixes owned by this application. */
    private const APP_PATHS = [
        'login', 'logout', 'register', 'trainings', 'verify', 'documents',
        'dashboard', 'registration', 'settings',
        'programmes',
        'training-names',
        'collecting-officers',
        'backups',
        'certificates',
        'document-submission',
        'my-trainings',
        'collections',
        'hrd-calendar',
        'site-maintenance',
        'landing-page',
        'staff-passwords',
        'duplicate-accounts',
        'test-records',
    ];

    public function test_no_vue_file_hard_codes_an_internal_path(): void
    {
        $pattern = '#(?:href|action)\s*=\s*"(/(?:' . implode('|', self::APP_PATHS) . ')[^"]*)"'
            . '|(?:href|action)\s*=\s*[`\'](/(?:' . implode('|', self::APP_PATHS) . ')[^`\']*)[`\']'
            . '|\.(?:post|put|patch|delete|get|visit)\(\s*[`\'"](/(?:' . implode('|', self::APP_PATHS) . ')[^`\'"]*)[`\'"]#';

        $offenders = [];

        foreach ($this->frontendFiles() as $file) {
            $contents = $this->withoutComments((string) file_get_contents($file));

            if (! preg_match_all($pattern, $contents, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $path = array_values(array_filter(array_slice($match, 1), fn ($v) => $v !== ''))[0] ?? null;

                if ($path === null || in_array($path, self::ALLOWED, true)) {
                    continue;
                }

                $offenders[] = str_replace(base_path() . '/', '', $file) . ' -> ' . $path;
            }
        }

        $this->assertSame([], $offenders, implode("\n", array_merge(
            ['Use the generated route helpers instead of literal paths:'],
            $offenders,
        )));
    }

    /** The seal was a 404 on every public page: src="/assets/…" is the legacy site's root. */
    public function test_no_vue_file_hard_codes_an_asset_path(): void
    {
        foreach ($this->frontendFiles() as $file) {
            $this->assertDoesNotMatchRegularExpression('#\bsrc\s*=\s*"/#', (string) file_get_contents($file), $file);
        }
    }

    /**
     * Strip comments before scanning.
     *
     * Documentation that explains this very rule necessarily quotes the bad
     * pattern, and should not trip it.
     */
    private function withoutComments(string $contents): string
    {
        // /* block */ and <!-- html --> comments, then // line comments.
        $contents = preg_replace('#/\*.*?\*/#s', '', $contents) ?? $contents;
        $contents = preg_replace('#<!--.*?-->#s', '', $contents) ?? $contents;

        return preg_replace('#^\s*//.*$#m', '', $contents) ?? $contents;
    }

    /** @return iterable<string> */
    private function frontendFiles(): iterable
    {
        $root = resource_path('js');

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            $path = $file->getPathname();

            // The generated helpers legitimately contain the real paths, and
            // the shadcn component library is not ours to police.
            if (str_contains($path, '/routes/') || str_contains($path, '/actions/')
                || str_contains($path, '/components/ui/')) {
                continue;
            }

            if (in_array(pathinfo($path, PATHINFO_EXTENSION), ['vue', 'ts'], true)) {
                yield $path;
            }
        }
    }

    /** The browser tab icons: written "/favicon.ico", they would be the old site's. */
    public function test_the_icons_are_this_sites_own_files(): void
    {
        foreach (['app', 'maintenance'] as $view) {
            preg_match_all('/<link rel="(?:icon|apple-touch-icon)" href="([^"]+)"/', (string) file_get_contents(resource_path("views/{$view}.blade.php")), $links);

            $this->assertCount(4, $links[1], $view);
            foreach ($links[1] as $href) {
                $this->assertMatchesRegularExpression("/^\\{\\{ asset\\('[^']+'\\) \\}\\}$/", $href, $view);
                $this->assertFileExists(public_path(strtok(explode("'", $href)[1], '?')));
            }
        }
    }
}
