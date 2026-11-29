import { useEffect, useRef, useState } from 'react';
import { BrowserMultiFormatReader } from '@zxing/browser';
import { Alert, Button, Modal, Stack, Text } from '@mantine/core';

export default function BarcodeScanner({ opened, onClose, onScan }) {
    const videoRef = useRef(null);
    const onScanRef = useRef(onScan);
    const [error, setError] = useState('');
    onScanRef.current = onScan;

    useEffect(() => {
        if (!opened) return undefined;
        let controls;
        let cancelled = false;
        setError('');
        const reader = new BrowserMultiFormatReader();
        reader.decodeFromConstraints({ video: { facingMode: { ideal: 'environment' } }, audio: false }, videoRef.current, (result) => {
            if (result && !cancelled) {
                cancelled = true;
                controls?.stop();
                onScanRef.current(result.getText());
            }
        }).then((scannerControls) => {
            controls = scannerControls;
            if (cancelled) controls.stop();
        }).catch(() => {
            if (!cancelled) setError('Не удалось открыть камеру. Проверьте разрешение и используйте HTTPS или localhost. Штрихкод можно ввести вручную.');
        });
        return () => { cancelled = true; controls?.stop(); };
    }, [opened]);

    return <Modal opened={opened} onClose={onClose} title="Сканирование штрихкода" centered fullScreen={false} size="md">
        <Stack>
            <Text size="sm" c="dimmed">Наведите камеру на штрихкод и удерживайте телефон неподвижно.</Text>
            {error && <Alert color="red">{error}</Alert>}
            <video ref={videoRef} muted playsInline style={{ display: 'block', width: '100%', maxHeight: '55vh', background: '#111', borderRadius: 8, objectFit: 'contain' }} />
            <Button variant="default" onClick={onClose}>Закрыть</Button>
        </Stack>
    </Modal>;
}

