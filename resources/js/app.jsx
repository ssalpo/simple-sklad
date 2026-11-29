import { createInertiaApp } from '@inertiajs/react';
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
