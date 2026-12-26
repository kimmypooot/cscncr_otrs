import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import ParticipantLayout from '@/layouts/ParticipantLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // The public site: its own masthead and footer, never the
            // authenticated sidebar.
            case name.startsWith('public/'):
                return PublicLayout;
            // The verification result pages are reached by scanning a QR on a
            // printed Order/Memo, so they stand alone. They must not be wrapped
            // in the authenticated sidebar layout the default branch would hand
            // them.
            case name === 'verify/Show' || name === 'verify/NotFound':
                return null;
            // verify/Landing, by contrast, is an ordinary page reached from the
            // masthead, so it keeps the masthead — bare, it would be a dead end
            // with no way back into the site.
            case name.startsWith('verify/'):
                return PublicLayout;
            case name.startsWith('participant/'):
                return ParticipantLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
