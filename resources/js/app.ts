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
            case name.startsWith('public/') || name.startsWith('verify/'):
                return PublicLayout;
            case name.startsWith('participant/'):
                return ParticipantLayout;
            case name.startsWith('auth/'):
                return AuthLayout;
            // The attendance scanner fills the phone's screen, and codes are printed or shared on screen.
            // An error may come before there is a session to draw a menu from.
            case name === 'Error' ||
                name.startsWith('scan/') ||
                name === 'evaluations/Codes' ||
                name === 'participants/CheckInCode':
                return null;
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
        color: '#f6bd16',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
