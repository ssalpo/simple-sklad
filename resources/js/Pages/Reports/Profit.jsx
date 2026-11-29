import { Link, router } from '@inertiajs/react';
import { Badge, Box, Button, Card, Group, Select, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import OrderStatus from '../../Components/OrderStatus';
import AppLayout from '../../Layouts/AppLayout';

const money = value => `${Number(value || 0).toLocaleString('ru-RU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} TJS`;

export default function Profit({ filters, summary, orders }) {
    const [values, setValues] = useState(filters);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const apply = event => { event.preventDefault(); router.get('/reports/profit', values, { preserveState: true, replace: true }); };
    const update = (key, value) => setValues(current => ({ ...current, [key]: value || '' }));
    const reset = () => router.get('/reports/profit', {}, { replace: true });
    const dateString = date => [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
    const period = type => {
        const today = new Date();
        const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        const end = new Date(start);
        if (type === 'week') start.setDate(start.getDate() - (start.getDay() + 6) % 7);
        if (type === 'month') start.setDate(1);
        if (type === 'previous') { start.setDate(1); start.setMonth(start.getMonth() - 1); end.setDate(0); }
        setValues(current => ({ ...current, from: dateString(start), to: dateString(end) }));
    };
    const applied = [filters.search && `Поиск: ${filters.search}`, filters.status && `Статус: ${filters.status === 'completed' ? 'Продана' : 'Частичный возврат'}`, filters.debt && `Долг: ${filters.debt === 'with_debt' ? 'Есть' : 'Нет'}`, filters.result && `Результат: ${{ profit: 'Прибыль', loss: 'Убыток', zero: 'Без прибыли' }[filters.result]}`].filter(Boolean);
    const cards = [['Прибыль', summary.profit, 'Выручка минус себестоимость'], ['Выручка', summary.revenue, 'С учётом возвратов'], ['Себестоимость', summary.cost, 'Проданные товары'], ['Долг', summary.debt, 'По продажам периода']];
    return <AppLayout title="Прибыль"><Stack gap="lg">
        <div><Title order={2}>Прибыль за период</Title><Text c="dimmed">Валовая прибыль по дате продажи, с учётом текущих возвратов. Расходы и фактическое поступление денег не учитываются.</Text></div>
        <Card withBorder><Group hiddenFrom="sm" justify="space-between"><Button type="button" variant="light" aria-expanded={filtersOpen} aria-controls="profit-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}</Button><Text size="sm" c="dimmed">Продаж: {summary.orders}</Text></Group><Text size="sm" c="dimmed" mt={{ base: 'xs', sm: 0 }}>Период: {filters.from} — {filters.to}{applied.length > 0 && ` · ${applied.join(' · ')}`}</Text><Box id="profit-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt="sm"><form onSubmit={apply}><Stack gap="sm"><Group gap="xs"><Text size="sm" c="dimmed">Период:</Text>{[['today', 'Сегодня'], ['week', 'Эта неделя'], ['month', 'Этот месяц'], ['previous', 'Прошлый месяц']].map(([value, label]) => <Button key={value} type="button" size="xs" variant="light" onClick={() => period(value)}>{label}</Button>)}</Group><SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}><TextInput type="date" label="С даты" required value={values.from} max={values.to} onChange={event => update('from', event.currentTarget.value)} /><TextInput type="date" label="По дату" required value={values.to} min={values.from} onChange={event => update('to', event.currentTarget.value)} /><TextInput label="Поиск" placeholder="Номер продажи или клиент" value={values.search} onChange={event => update('search', event.currentTarget.value)} /><Select label="Статус продажи" placeholder="Все" clearable data={[{ value: 'completed', label: 'Продана' }, { value: 'partially_returned', label: 'Частичный возврат' }]} value={values.status || null} onChange={value => update('status', value)} /><Select label="Долг" placeholder="Все" clearable data={[{ value: 'with_debt', label: 'С долгом' }, { value: 'without_debt', label: 'Без долга' }]} value={values.debt || null} onChange={value => update('debt', value)} /><Select label="Результат продажи" placeholder="Все" clearable data={[{ value: 'profit', label: 'С прибылью' }, { value: 'loss', label: 'С убытком' }, { value: 'zero', label: 'Без прибыли' }]} value={values.result || null} onChange={value => update('result', value)} /></SimpleGrid><Group><Button type="submit">Показать</Button><Button type="button" variant="subtle" onClick={reset}>Сбросить</Button><Text visibleFrom="sm" size="sm" c="dimmed">Продаж: {summary.orders}</Text></Group></Stack></form></Box></Card>
        <SimpleGrid cols={{ base: 1, xs: 2, lg: 4 }}>{cards.map(([label, value, hint]) => <Card withBorder radius="md" p="lg" key={label}><Text c="dimmed" size="sm">{label}</Text><Title order={3} mt="xs" c={label === 'Прибыль' && Number(value) < 0 ? 'red' : undefined}>{money(value)}</Title><Text size="xs" c="dimmed" mt="xs">{hint}</Text></Card>)}</SimpleGrid>
        <div><Title order={4}>Продажи за период</Title><Text size="sm" c="dimmed">Полностью возвращённые и отменённые продажи исключены.</Text></div>
        <Stack hiddenFrom="md" gap="sm">{orders.map(order => <Card withBorder key={order.id}><Stack gap="xs"><Group justify="space-between"><Text component={Link} href={`/orders/${order.id}`} fw={700}>{order.number}</Text><OrderStatus status={order.status} /></Group><Text size="sm" c="dimmed">{order.date}</Text>{[['Выручка', order.revenue], ['Себестоимость', order.cost], ['Прибыль', order.profit]].map(([label, value]) => <Group key={label} justify="space-between"><Text size="sm" c="dimmed">{label}</Text><Text size="sm" fw={label === 'Прибыль' ? 700 : 400}>{money(value)}</Text></Group>)}</Stack></Card>)}</Stack>
        <Card visibleFrom="md" withBorder><Table verticalSpacing="sm"><Table.Thead><Table.Tr><Table.Th>Продажа</Table.Th><Table.Th>Дата</Table.Th><Table.Th>Статус</Table.Th><Table.Th>Выручка</Table.Th><Table.Th>Себестоимость</Table.Th><Table.Th>Прибыль</Table.Th></Table.Tr></Table.Thead><Table.Tbody>{orders.map(order => <Table.Tr key={order.id}><Table.Td><Text component={Link} href={`/orders/${order.id}`}>{order.number}</Text></Table.Td><Table.Td>{order.date}</Table.Td><Table.Td><OrderStatus status={order.status} /></Table.Td><Table.Td>{money(order.revenue)}</Table.Td><Table.Td>{money(order.cost)}</Table.Td><Table.Td><Badge color={Number(order.profit) < 0 ? 'red' : 'green'} variant="light">{money(order.profit)}</Badge></Table.Td></Table.Tr>)}</Table.Tbody></Table></Card>
        {orders.length === 0 && <Text c="dimmed" ta="center" py="xl">По выбранным фильтрам продаж нет.</Text>}
    </Stack></AppLayout>;
}
