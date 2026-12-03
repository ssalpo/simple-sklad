import OrderReturnForm from '../../Components/OrderReturnForm';
import DebtPaymentForm from '../../Components/DebtPaymentForm';
import OrderStatus from '../../Components/OrderStatus';
import AppLayout from '../../Layouts/AppLayout';
import { Button, Card, Divider, Group, SimpleGrid, Stack, Table, Text, Title } from '@mantine/core';

export default function Show({ order, canPay }) {
    const currency = order.currency || 'TJS';
    const money = value => `${Number(value).toFixed(2)} ${currency}`;

    return (
        <AppLayout title={`Заявка ${order.number}`}>
            <Stack gap="md">
                <Group justify="space-between" align="flex-start">
                    <div>
                        <Group gap="sm"><Title order={2}>{order.number}</Title><OrderStatus status={order.status} /></Group>
                        <Text c="dimmed" size="sm" mt={4}>Продажа · {new Date(order.created_at).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' })}{order.creator?.name ? ` · ${order.creator.name}` : ''}</Text>
                    </div>
                    <Button component="a" href={`/orders/${order.id}/print`} target="_blank" variant="light">Печать заявки</Button>
                </Group>

                <Card withBorder radius="md" p="md">
                    <SimpleGrid cols={{ base: 2, md: 4 }} spacing="md">
                        <div><Text c="dimmed" size="xs">Клиент</Text><Text fw={600}>{order.client.name}</Text><Text size="xs" c="dimmed">{order.client.phone || 'Телефон не указан'}</Text></div>
                        <div><Text c="dimmed" size="xs">Итого по заявке</Text><Text fw={700}>{money(order.total_amount)}</Text></div>
                        <div><Text c="dimmed" size="xs">Оплачено</Text><Text fw={700} c="green">{money(order.paid_amount)}</Text></div>
                        <div><Text c="dimmed" size="xs">Долг</Text><Text fw={700} c={Number(order.debt_amount) > 0 ? 'orange' : 'green'}>{money(order.debt_amount)}</Text></div>
                    </SimpleGrid>
                </Card>

                <Card withBorder radius="md" p="md">
                    <Group justify="space-between" mb="sm"><Title order={4}>Товары</Title><Text size="sm" c="dimmed">Позиций: {order.items.length}</Text></Group>
                    <Stack gap="xs" hiddenFrom="sm">
                        {order.items.map(item => <Card key={item.id} withBorder p="sm" radius="md"><Stack gap={4}>
                            <Group justify="space-between" align="flex-start"><div><Text fw={600}>{item.product.name}</Text><Text size="xs" c="dimmed">{item.product.sku}</Text></div><Text fw={700}>{money(item.line_total)}</Text></Group>
                            <Text size="sm" c="dimmed">{item.quantity} {item.product.unit} × {money(item.unit_price)}</Text>
                            <Text size="xs" c="dimmed">Себестоимость: {money(item.unit_cost)}{Number(item.returned_quantity) > 0 ? ` · Возвращено: ${item.returned_quantity} ${item.product.unit}` : ''}</Text>
                        </Stack></Card>)}
                    </Stack>
                    <Table visibleFrom="sm" verticalSpacing="sm"><Table.Thead><Table.Tr><Table.Th>Товар</Table.Th><Table.Th>Кол-во</Table.Th><Table.Th>Цена</Table.Th><Table.Th>Себестоимость</Table.Th><Table.Th>Сумма</Table.Th></Table.Tr></Table.Thead><Table.Tbody>{order.items.map(item => <Table.Tr key={item.id}><Table.Td><Text fw={600} size="sm">{item.product.name}</Text><Text size="xs" c="dimmed">{item.product.sku}{Number(item.returned_quantity) > 0 ? ` · Возвращено: ${item.returned_quantity} ${item.product.unit}` : ''}</Text></Table.Td><Table.Td>{item.quantity} {item.product.unit}</Table.Td><Table.Td>{money(item.unit_price)}</Table.Td><Table.Td>{money(item.unit_cost)}</Table.Td><Table.Td fw={600}>{money(item.line_total)}</Table.Td></Table.Tr>)}</Table.Tbody></Table>
                    <Divider my="sm" /><Group justify="space-between"><Text c="dimmed" size="sm">Итого по заявке</Text><Text fw={700} size="lg">{money(order.total_amount)}</Text></Group>
                </Card>
                <Card withBorder><Stack gap="sm"><Title order={4}>Выданные партии</Title>{order.items.map(item => <div key={item.id}><Text fw={600} size="sm">{item.product.name}</Text>{(item.batch_allocations || []).map(allocation => <Text key={allocation.id} size="sm" style={{ overflowWrap: 'anywhere' }}>{allocation.batch.display_number} · годен до {allocation.batch.expires_at || 'не указан'} · {allocation.quantity} {item.product.unit} · возвращено {allocation.returned_quantity} · себестоимость {allocation.unit_cost} TJS</Text>)}</div>)}</Stack></Card>
                <OrderReturnForm order={order} />
                <DebtPaymentForm order={order} canPay={canPay} />
                <Card withBorder radius="md" p="md"><Group justify="space-between" mb="sm"><Title order={4}>История оплат</Title><Text size="sm" c="dimmed">{order.payments.length}</Text></Group><Stack gap="sm">{order.payments.length ? order.payments.map(payment => <Group key={payment.id} justify="space-between" align="flex-start"><div><Text fw={600} size="sm">{money(payment.amount)}</Text><Text size="xs" c="dimmed">{payment.receiver.name} · {new Date(payment.paid_at).toLocaleDateString('ru-RU')}</Text></div>{payment.note && <Text size="sm" c="dimmed">{payment.note}</Text>}</Group>) : <Text size="sm" c="dimmed">По этой заявке ещё не было оплат.</Text>}</Stack></Card>
            </Stack>
        </AppLayout>
    );
}
