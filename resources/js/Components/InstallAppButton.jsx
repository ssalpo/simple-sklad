import { useSyncExternalStore } from 'react';
import { ActionIcon, Button } from '@mantine/core';

let installPrompt = null;
const subscribers = new Set();
const notify = () => subscribers.forEach(callback => callback());

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    notify();
});

window.addEventListener('appinstalled', () => {
    installPrompt = null;
    notify();
});

function subscribe(callback) {
    subscribers.add(callback);
    return () => subscribers.delete(callback);
}

export default function InstallAppButton({ iconOnly = false }) {
    const canInstall = useSyncExternalStore(subscribe, () => installPrompt !== null, () => false);

    async function install() {
        const prompt = installPrompt;
        if (!prompt) return;
        installPrompt = null;
        notify();
        await prompt.prompt();
    }

    if (!canInstall) return null;

    if (iconOnly) {
        return <ActionIcon type="button" size="lg" variant="light" aria-label="Установить приложение" title="Установить приложение" onClick={install}>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 17v3h14v-3" /></svg>
        </ActionIcon>;
    }

    return <Button type="button" size="xs" variant="light" onClick={install}>Установить приложение</Button>;
}
