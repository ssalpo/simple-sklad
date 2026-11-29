import { createInertiaApp, router } from '@inertiajs/react';
import { MantineProvider, createTheme } from '@mantine/core';
import { createRoot } from 'react-dom/client';

const theme = createTheme({
    primaryColor: 'indigo',
    fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif',
    headings: { fontFamily: 'Inter, ui-sans-serif, system-ui, sans-serif' },
});

createInertiaApp({
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.jsx', { eager: true });
        return pages[`./Pages/${name}.jsx`]?.default;
    },
    setup({ el, App, props }) {
        createRoot(el).render(
            <MantineProvider theme={theme} defaultColorScheme="light">
                <App {...props} />
            </MantineProvider>,
        );
    },
    title: (title) => (title ? `${title} — Учёт` : 'Учёт'),
});

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((error) => {
            console.error('Не удалось зарегистрировать service worker:', error);
        });
    });
}

router.on('networkError', (event) => {
    event.preventDefault();
    window.alert('Не удалось связаться с сервером. Проверьте подключение и повторите попытку.');
});
