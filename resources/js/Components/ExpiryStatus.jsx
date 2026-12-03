import { Badge, Stack, Text } from '@mantine/core';

export const expiryLabels = { expired: 'Просрочено', critical: 'Критический срок: 0–7 дней', soon: 'Скоро истекает: 8–30 дней', healthy: 'Более 30 дней', undated: 'Без срока годности', attention: 'Требуют внимания' };
export const formatDate = value => value ? new Date(`${value.slice(0, 10)}T00:00:00`).toLocaleDateString('ru-RU') : '—';

export default function ExpiryStatus({ batch }) {
    const color = { expired: 'red', critical: 'orange', soon: 'yellow', healthy: 'green', undated: 'gray' }[batch.expiry_status] || 'gray';
    const label = { expired: 'Просрочено', critical: 'Истекает', soon: 'Истекает', healthy: 'В норме', undated: 'Без срока' }[batch.expiry_status] || 'Без срока';
    const days = batch.days_remaining;
    const detail = days == null ? null : days < 0 ? `Просрочено на ${Math.abs(days)} дн.` : days === 0 ? 'Истекает сегодня' : `Осталось ${days} дн.`;

    return <Stack gap={4} align="flex-start">
        <Badge size="sm" radius="sm" color={color} variant="light" tt="none" fw={600}>{label}</Badge>
        {detail && <Text size="xs" c={batch.expiry_status === 'expired' || batch.expiry_status === 'critical' ? color : 'dimmed'} lh={1.4}>{detail}</Text>}
    </Stack>;
}
