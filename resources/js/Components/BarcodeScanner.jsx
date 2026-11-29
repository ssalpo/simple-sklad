import { useEffect, useRef, useState } from 'react';
import { BrowserMultiFormatReader } from '@zxing/browser';
import { Alert, Button, Modal, Stack, Text } from '@mantine/core';

function cameraErrorMessage(error) {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        return 'Камера доступна только при открытии приложения по HTTPS или на localhost. Проверьте адрес приложения.';
    }
    if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
        return 'Нет доступа к камере. Разрешите камеру для приложения в настройках браузера и устройства, затем попробуйте снова.';
    }
    if (error?.name === 'NotFoundError') {
        return 'Камера не найдена на устройстве.';
    }
    if (error?.name === 'NotReadableError') {
        return 'Не удалось запустить камеру. Закройте другие приложения, использующие камеру, и попробуйте снова.';
    }
    return 'Не удалось открыть камеру. Попробуйте снова или введите штрихкод вручную.';
}

export default function BarcodeScanner({ opened, onClose, onScan }) {
    const [video, setVideo] = useState(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const onScanRef = useRef(onScan);
    onScanRef.current = onScan;

    useEffect(() => {
        if (!opened || !video) return undefined;
        let controls;
        let cancelled = false;
        setError('');

        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setError(cameraErrorMessage());
            return undefined;
        }

        const reader = new BrowserMultiFormatReader();
        reader.decodeFromConstraints({ video: { facingMode: { ideal: 'environment' } }, audio: false }, video, (result) => {
            if (result && !cancelled) {
                cancelled = true;
                controls?.stop();
                onScanRef.current(result.getText());
            }
        }).then((scannerControls) => {
            controls = scannerControls;
            if (cancelled) controls.stop();
        }).catch((cameraError) => {
            if (!cancelled) setError(cameraErrorMessage(cameraError));
        });
        return () => { cancelled = true; controls?.stop(); };
    }, [opened, video, attempt]);

    return <Modal opened={opened} onClose={onClose} title="Сканирование штрихкода" centered fullScreen={false} size="md">
        <Stack>
            <Text size="sm" c="dimmed">Наведите камеру на штрихкод и удерживайте телефон неподвижно.</Text>
            {error && <Alert color="red">{error}</Alert>}
            <video ref={setVideo} autoPlay muted playsInline style={{ display: 'block', width: '100%', maxHeight: '55vh', background: '#111', borderRadius: 8, objectFit: 'contain' }} />
            {error && <Button variant="light" onClick={() => setAttempt(value => value + 1)}>Попробовать снова</Button>}
            <Button variant="default" onClick={onClose}>Закрыть</Button>
        </Stack>
    </Modal>;
}
