import { Link, router } from '@inertiajs/react';
import { Badge, Box, Button, Card, Group, Modal, Pagination, Select, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';

export default function Clients({ clients, filters }) {
    const [values, setValues] = useState(filters);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [pending, setPending] = useState(null);
    const apply = (event) => { event.preventDefault(); router.get('/clients', values, { preserveState: true, replace: true }); };
    const reset = () => { const empty = { search: '', status: 'active', orders: '' }; setValues(empty); router.get('/clients', empty, { preserveState: true, replace: true }); };
    const act = () => {
        const options = { preserveScroll: true, onSuccess: () => setPending(null) };
        if (pending.deleted_at) router.post(`/clients/${pending.id}/restore`, {}, options);
        else router.delete(`/clients/${pending.id}`, options);
    };
    const actions = (client) => <Group gap="xs">{!client.deleted_at && <Button component={Link} href={`/clients/${client.id}/edit`} size="xs" variant="light">Редактировать</Button>}<Button size="xs" variant="light" color={client.deleted_at ? 'blue' : 'red'} onClick={() => setPending(client)}>{client.deleted_at ? 'Восстановить' : 'Удалить'}</Button></Group>;
    const date = (value) => value ? new Date(value).toLocaleDateString('ru-RU') : '—';
    const activeFilters = [filters.search && `Поиск: ${filters.search}`, filters.status === 'deleted' && 'Удалённые', filters.orders === 'with' && 'Есть продажи', filters.orders === 'without' && 'Без продаж'].filter(Boolean);

    return <AppLayout title="Клиенты"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>Клиенты</Title><Text c="dimmed">Контакты и история работы с покупателями</Text></div><Button component={Link} href="/clients/create">Добавить клиента</Button></Group>
        <Card withBorder radius="md">
            <Group hiddenFrom="sm" justify="space-between"><Button variant="light" aria-expanded={filtersOpen} aria-controls="client-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}</Button><Text size="sm" c="dimmed">Найдено: {clients.total}</Text></Group>
            {activeFilters.length > 0 && <Text size="sm" c="dimmed" mt="xs">Применено: {activeFilters.join(' · ')}</Text>}
            <Box id="client-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt={{ base: filtersOpen ? 'sm' : 0, sm: 'sm' }}><form onSubmit={apply}><Stack gap="sm"><SimpleGrid cols={{ base: 1, sm: 3 }}>
                <TextInput label="Поиск" placeholder="Имя, компания или телефон" value={values.search} onChange={(event) => setValues({ ...values, search: event.currentTarget.value })} />
                <Select label="Статус" data={[{ value: 'active', label: 'Действующие' }, { value: 'deleted', label: 'Удалённые' }]} value={values.status} onChange={(value) => setValues({ ...values, status: value || 'active' })} />
                <Select label="Продажи" placeholder="Все клиенты" clearable data={[{ value: 'with', label: 'Есть продажи' }, { value: 'without', label: 'Без продаж' }]} value={values.orders || null} onChange={(value) => setValues({ ...values, orders: value || '' })} />
            </SimpleGrid><Group><Button type="submit">Применить</Button><Button type="button" variant="subtle" onClick={reset}>Сбросить</Button><Text visibleFrom="sm" size="sm" c="dimmed">Найдено: {clients.total}</Text></Group></Stack></form></Box>
        </Card>
        <Card withBorder radius="md" p={{ base: 'md', sm: 'lg' }}><Group justify="space-between" mb="md"><Title order={4}>Список клиентов</Title><Badge variant="light">{clients.total}</Badge></Group>
            {clients.data.length === 0 ? <Text c="dimmed" ta="center" py="xl">Клиенты не найдены. Измените фильтры или добавьте клиента.</Text> : <>
                <Stack hiddenFrom="lg">{clients.data.map((client) => <Card key={client.id} withBorder p="md"><Stack gap="xs"><Text fw={600} style={{ overflowWrap: 'anywhere' }}>{client.name}</Text><Text size="sm">Телефон: {client.phone || 'не указан'}</Text><Text size="sm">Продаж: {client.orders_count} · Последняя: {date(client.orders_max_created_at)}</Text><Text size="sm">Добавлен: {date(client.created_at)}</Text>{client.note && <Text size="sm" style={{ overflowWrap: 'anywhere' }}>Примечание: {client.note}</Text>}{actions(client)}</Stack></Card>)}</Stack>
                <Table visibleFrom="lg" verticalSpacing="sm"><Table.Thead><Table.Tr><Table.Th>Клиент</Table.Th><Table.Th>Телефон</Table.Th><Table.Th>Продаж</Table.Th><Table.Th>Последняя продажа</Table.Th><Table.Th>Добавлен</Table.Th><Table.Th>Примечание</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{clients.data.map((client) => <Table.Tr key={client.id}><Table.Td fw={600}>{client.name}</Table.Td><Table.Td>{client.phone || '—'}</Table.Td><Table.Td>{client.orders_count}</Table.Td><Table.Td>{date(client.orders_max_created_at)}</Table.Td><Table.Td>{date(client.created_at)}</Table.Td><Table.Td style={{ overflowWrap: 'anywhere', maxWidth: 240 }}>{client.note || '—'}</Table.Td><Table.Td>{actions(client)}</Table.Td></Table.Tr>)}</Table.Tbody></Table>
            </>}
            {clients.last_page > 1 && <Group justify="center" mt="lg"><Pagination total={clients.last_page} value={clients.current_page} onChange={(page) => router.get('/clients', { ...filters, page }, { preserveState: true, preserveScroll: true })} siblings={0} boundaries={1} /></Group>}
        </Card>
        <Modal opened={Boolean(pending)} onClose={() => setPending(null)} title={pending?.deleted_at ? 'Восстановить клиента?' : 'Удалить клиента?'} centered><Stack><Text>{pending?.name}</Text><Text size="sm">{pending?.deleted_at ? 'Клиент снова появится в списке.' : 'Клиент исчезнет из списка и выбора для новых продаж. История сохранится, клиента можно восстановить.'}</Text><Group><Button color={pending?.deleted_at ? 'blue' : 'red'} onClick={act}>Подтвердить</Button><Button variant="default" onClick={() => setPending(null)}>Отмена</Button></Group></Stack></Modal>
    </Stack></AppLayout>;
}
