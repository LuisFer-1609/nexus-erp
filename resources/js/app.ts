import { createInertiaApp } from '@inertiajs/vue3';
import ElementPlus from 'element-plus';
import 'element-plus/dist/index.css';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import NexusLayout from '@/layouts/NexusLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

const appName = import.meta.env.VITE_APP_NAME || 'NexusERP';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('admin/'):
                return AdminLayout;
            case name === 'settings/Profile':
                return NexusLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return NexusLayout;
        }
    },
    withApp: (app) => {
        app.use(ElementPlus);
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#23C6C8',
    },
});

initializeTheme();
initializeFlashToast();
