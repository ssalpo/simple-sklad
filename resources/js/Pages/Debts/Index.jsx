import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { Alert, Badge, Box, Button, Card, Group, Modal, NumberInput, Select, SimpleGrid, Stack, Table, Text, Textarea, TextInput, Title } from '@mantine/core';
import AppLayout from '../../Layouts/AppLayout';

export default function Debts({ orders, totals, filters, paidOnly = false }) {
    const [selected, setSelected] = useState(null);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [values, setValues] = useState(filters);
    const { data, setData, post, processing, reset, errors, clearErrors } = useForm({ order_id: '', amount: 0, paid_at: '', note: '' });
    const activeFilterCount = ['search', 'currency', 'from', 'to'].filter(key => Boolean(filters[key])).length + (!paidOnly && filters.status !== 'active' ? 1 : 0);
    const update = (key, value) => setValues(current => ({ ...current, [key]: value || '' }));
    const apply = event => { event.preventDefault(); router.get(paidOnly ? '/paid-debts' : '/debt-payments', values, { preserveState: true }); };
    const clear = () => { const empty = { search: '', status: paidOnly ? 'paid' : 'active', currency: '', from: '', to: '' }; setValues(empty); router.get(paidOnly ? '/paid-debts' : '/debt-payments', empty, { preserveState: true }); };
    const open = order => {
        setSelected(order);
        clearErrors();
        const now = new Date();
        const today = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        setData({ order_id: String(order.id), amount: Number(order.debt_amount), paid_at: today, note: '' });
    };
    const submit = event => { event.preventDefault(); post('/debt-payments', { preserveScroll: true, onSuccess: () => { setSelected(null); reset(); } }); };

    return <AppLayout title="Долги"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>{paidOnly ? "Погашенные долги" : "Долги клиентов"}</Title><Text c="dimmed">{paidOnly ? "Найдите клиента и откройте историю его погашений по заявке" : "Контроль задолженности и история погашений"}</Text></div><Button component={Link} href={paidOnly ? "/debt-payments" : "/paid-debts"} variant="light">{paidOnly ? "К текущим долгам" : "Погашенные клиенты"}</Button></Group>
        {!paidOnly && <Group><Card withBorder><Text c="dimmed" size="sm">Общий долг TJS</Text><Title order={3}>{totals.TJS}</Title></Card><Card withBorder><Text c="dimmed" size="sm">Общий долг USD</Text><Title order={3}>{totals.USD}</Title></Card></Group>}
        <Card withBorder><Group hiddenFrom="sm" justify="space-between"><Button type="button" variant="light" aria-expanded={filtersOpen} aria-controls="debt-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? "Скрыть фильтры" : "Фильтры"}{activeFilterCount > 0 ? ` (${activeFilterCount})` : ""}</Button><Text c="dimmed" size="sm">Найдено: {orders.length}</Text></Group><Box id="debt-filters" display={{ base: filtersOpen ? "block" : "none", sm: "block" }} mt={{ base: filtersOpen ? "sm" : 0, sm: 0 }}><form onSubmit={apply}><Stack><SimpleGrid cols={{ base: 1, sm: 2, lg: 5 }}>
            <TextInput label="Поиск" placeholder="Клиент, телефон или заявка" value={values.search} onChange={event => update('search', event.currentTarget.value)} />
            {!paidOnly && <Select label="Состояние" data={[{ value: 'active', label: 'С долгом' }, { value: 'paid', label: 'Погашенные' }, { value: 'all', label: 'Все долги' }]} value={values.status} onChange={value => update('status', value)} allowDeselect={false} />}
            <Select label="Валюта" placeholder="Все" clearable data={['TJS', 'USD']} value={values.currency || null} onChange={value => update('currency', value)} />
            <TextInput type="date" label="Дата продажи с" max={values.to || undefined} value={values.from} onChange={event => update('from', event.currentTarget.value)} />
            <TextInput type="date" label="Дата продажи по" min={values.from || undefined} value={values.to} onChange={event => update('to', event.currentTarget.value)} />
        </SimpleGrid><Group><Button type="submit">Применить</Button><Button type="button" variant="subtle" onClick={clear}>Сбросить</Button><Text visibleFrom="sm" c="dimmed" size="sm">Найдено: {orders.length}</Text></Group></Stack></form></Box></Card>
        <Stack gap="sm" hiddenFrom="lg">{orders.map(order => <Card key={order.id} withBorder radius="md" p="sm"><Stack gap="xs">
            <Group justify="space-between" align="flex-start"><div><Text fw={600} style={{ overflowWrap: 'anywhere' }}>{order.client.name}</Text><Text size="xs" c="dimmed">{order.client.phone || 'Телефон не указан'}</Text></div><Badge color={Number(order.debt_amount) > 0 ? 'orange' : 'green'}>{order.debt_amount} {order.currency}</Badge></Group>
            <Group justify="space-between"><Text size="sm" c="dimmed">Продажа</Text><Text size="sm" fw={500} style={{ overflowWrap: 'anywhere' }}>{order.number}</Text></Group>
            <Group justify="space-between"><Text size="sm" c="dimmed">Дата продажи</Text><Text size="sm">{new Date(order.created_at).toLocaleDateString('ru-RU')}</Text></Group>
            <Group justify="space-between"><Text size="sm" c="dimmed">Погашения</Text><Text size="sm">{order.payments_count}</Text></Group>
            <Group gap="xs"><Button component={Link} href={`/debts/${order.id}`} variant="light" size="xs">История и детали</Button>{Number(order.debt_amount) > 0 && order.can_pay && <Button size="xs" onClick={() => open(order)}>Погасить</Button>}</Group>
        </Stack></Card>)}{orders.length === 0 && <Text c="dimmed" ta="center" py="xl">Записи не найдены. Измените фильтры.</Text>}</Stack>
        <Card visibleFrom="lg" withBorder p="lg"><Table.ScrollContainer minWidth={720}><Table verticalSpacing="sm"><Table.Thead><Table.Tr><Table.Th>Клиент</Table.Th><Table.Th>Продажа</Table.Th><Table.Th>Остаток</Table.Th><Table.Th>Дата продажи</Table.Th><Table.Th>Погашения</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{orders.map(order => <Table.Tr key={order.id}><Table.Td><Text fw={600}>{order.client.name}</Text><Text size="xs" c="dimmed">{order.client.phone || 'Телефон не указан'}</Text></Table.Td><Table.Td>{order.number}</Table.Td><Table.Td><Badge color={Number(order.debt_amount) > 0 ? 'orange' : 'green'}>{order.debt_amount} {order.currency}</Badge></Table.Td><Table.Td>{new Date(order.created_at).toLocaleDateString('ru-RU')}</Table.Td><Table.Td>{order.payments_count}</Table.Td><Table.Td><Group gap="xs"><Button component={Link} href={`/debts/${order.id}`} variant="light" size="xs">История и детали</Button>{Number(order.debt_amount) > 0 && order.can_pay && <Button size="xs" onClick={() => open(order)}>Погасить</Button>}</Group></Table.Td></Table.Tr>)}</Table.Tbody></Table></Table.ScrollContainer>{orders.length === 0 && <Text c="dimmed" ta="center" py="xl">Записи не найдены. Измените фильтры.</Text>}</Card>
    </Stack><Modal opened={Boolean(selected)} onClose={() => setSelected(null)} title="Погашение долга" centered><form onSubmit={submit}><Stack><Text>Клиент: {selected?.client.name}</Text>{Object.keys(errors).length > 0 && <Alert color="red">{Object.values(errors).map((error, index) => <Text key={index}>{error}</Text>)}</Alert>}<NumberInput label={`Сумма, ${selected?.currency ?? ''}`} min={0.01} max={Number(selected?.debt_amount)} decimalScale={2} value={data.amount} onChange={value => setData('amount', value)} error={errors.amount} required /><TextInput type="date" label="Дата оплаты" value={data.paid_at} onChange={event => setData('paid_at', event.currentTarget.value)} error={errors.paid_at} required /><Textarea label="Комментарий" value={data.note} onChange={event => setData('note', event.currentTarget.value)} error={errors.note} /><Button type="submit" loading={processing}>Подтвердить оплату</Button></Stack></form></Modal></AppLayout>;
}
