import { useSyncExternalStore } from 'react';
import { Button } from '@mantine/core';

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

export default function InstallAppButton() {
    const canInstall = useSyncExternalStore(subscribe, () => installPrompt !== null, () => false);

    async function install() {
        const prompt = installPrompt;
        if (!prompt) return;
        installPrompt = null;
        notify();
        await prompt.prompt();
    }

    return canInstall ? <Button type="button" size="xs" variant="light" onClick={install}>Установить приложение</Button> : null;
}
