import { Link, router } from '@inertiajs/react';
import { Badge, Box, Button, Card, Group, Pagination, Select, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';

const empty = { user_id: '', from: '', to: '' };

export default function Activity({ logs, users, filters }) {
    const [values, setValues] = useState(filters);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const visit = query => router.get('/activity-log', query, { preserveState: true, preserveScroll: true, replace: true });
    const update = (key, value) => setValues({ ...values, [key]: value || '' });
    const active = [filters.user_id && `Пользователь: ${users.find(user => String(user.id) === String(filters.user_id))?.name || filters.user_id}`, filters.from && `С ${filters.from}`, filters.to && `По ${filters.to}`].filter(Boolean);
    const date = log => new Date(log.created_at.replace(' ', 'T') + 'Z').toLocaleString('ru-RU');
    return <AppLayout title="Журнал действий"><Stack gap="lg">
        <div><Title order={2}>Журнал действий</Title><Text c="dimmed">Найдено записей: {logs.total}</Text></div>
        <Card withBorder><Group hiddenFrom="sm" justify="space-between"><Button variant="light" aria-expanded={filtersOpen} aria-controls="activity-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}{active.length ? ` (${active.length})` : ''}</Button><Text size="sm">Найдено: {logs.total}</Text></Group>
            {active.length > 0 && <Group gap="xs" mt="sm">{active.map(item => <Badge key={item} variant="light">{item}</Badge>)}</Group>}
            <Box id="activity-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt="sm"><form onSubmit={event => { event.preventDefault(); visit(values); }}><Stack><SimpleGrid cols={{ base: 1, sm: 3 }}><Select label="Пользователь" clearable searchable data={users.map(user => ({ value: String(user.id), label: user.name }))} value={values.user_id ? String(values.user_id) : null} onChange={value => update('user_id', value)} /><TextInput type="date" label="С даты" max={values.to || undefined} value={values.from || ''} onChange={event => update('from', event.currentTarget.value)} /><TextInput type="date" label="По дату" min={values.from || undefined} value={values.to || ''} onChange={event => update('to', event.currentTarget.value)} /></SimpleGrid><Group><Button type="submit">Применить</Button><Button variant="subtle" onClick={() => { setValues(empty); visit(empty); }}>Сбросить</Button></Group></Stack></form></Box>
        </Card>
        <Stack hiddenFrom="md">{logs.data.map(log => <Card key={log.id} withBorder><Stack gap="xs"><Text fw={600}>{log.user_name}</Text><Text size="sm">{date(log)}</Text><Text size="sm">{log.method} {log.path}</Text><Text size="sm">Действие: {log.route_name || '—'} · HTTP {log.status}</Text><Button component={Link} href={`/activity-log/${log.id}`} variant="light" size="xs">Подробнее</Button></Stack></Card>)}</Stack>
        <Card withBorder visibleFrom="md"><Table><Table.Thead><Table.Tr><Table.Th>Дата</Table.Th><Table.Th>Пользователь</Table.Th><Table.Th>Действие</Table.Th><Table.Th>Адрес</Table.Th><Table.Th>HTTP</Table.Th><Table.Th>Подробности</Table.Th></Table.Tr></Table.Thead><Table.Tbody>{logs.data.map(log => <Table.Tr key={log.id}><Table.Td>{date(log)}</Table.Td><Table.Td>{log.user_name}</Table.Td><Table.Td>{log.route_name || '—'}</Table.Td><Table.Td>{log.method} {log.path}</Table.Td><Table.Td>{log.status}</Table.Td><Table.Td><Button component={Link} href={`/activity-log/${log.id}`} variant="subtle" size="xs">Подробнее</Button></Table.Td></Table.Tr>)}</Table.Tbody></Table></Card>
        {!logs.data.length && <Text c="dimmed" ta="center">Записи не найдены.</Text>}
        {logs.last_page > 1 && <Group justify="center"><Pagination total={logs.last_page} value={logs.current_page} onChange={page => visit({ ...filters, page })} /></Group>}
    </Stack></AppLayout>;
}
