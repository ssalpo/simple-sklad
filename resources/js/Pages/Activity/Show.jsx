import { Link } from '@inertiajs/react';
import { Button, Card, Group, SimpleGrid, Stack, Text, Title } from '@mantine/core';
import AppLayout from '../../Layouts/AppLayout';

const subjectNames = { Product: 'Товар', Order: 'Продажа', Client: 'Клиент', DebtPayment: 'Платёж', StockMovement: 'Движение склада', Activity: 'Запись журнала', User: 'Пользователь' };

export default function ActivityShow({ activity }) {
    const fields = [
        ['Пользователь', activity.user_name || '—'],
        ['ID пользователя', activity.user_id ?? '—'],
        ['Дата и время', activity.created_at ? new Date(activity.created_at).toLocaleString('ru-RU') : '—'],
        ['Действие', activity.route_name || '—'],
        ['Метод', activity.method || '—'],
        ['Адрес', activity.path || '—'],
        ['HTTP-статус', activity.status ?? '—'],
        ['Объект', activity.subject_type ? `${subjectNames[activity.subject_type] || activity.subject_type} #${activity.subject_id}` : 'Не указан'],
    ];
    return <AppLayout title="Журнал действий"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>Действие #{activity.id}</Title><Text c="dimmed">Подробности записи журнала</Text></div><Button component={Link} href="/activity-log" variant="light">К журналу</Button></Group>
        <Card withBorder p="lg"><SimpleGrid cols={{ base: 1, sm: 2 }} spacing="lg">{fields.map(([label, value]) => <div key={label}><Text size="sm" c="dimmed">{label}</Text><Text style={{ overflowWrap: 'anywhere' }}>{value}</Text></div>)}</SimpleGrid></Card>
        <Text size="sm" c="dimmed">HTTP-статус показывает ответ сервера. Содержимое форм и изменения полей в этой записи не сохраняются.</Text>
    </Stack></AppLayout>;
}
