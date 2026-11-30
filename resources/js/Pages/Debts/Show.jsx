import { useState } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import DebtPaymentForm from '../../Components/DebtPaymentForm';
import { Alert, Button, Card, Group, Modal, SimpleGrid, Stack, Table, Text, Title } from '@mantine/core';

export default function Show({ order, canCancelPayment, canOpenOrder, canPay }) {
    const [selected, setSelected] = useState(null);
    const [processing, setProcessing] = useState(false);
    const { errors } = usePage().props;
    const repayments = order.payments.reduce((sum, payment) => sum + Number(payment.amount), 0);
    const cancelPayment = () => router.delete(`/debt-payments/${selected.id}`, {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onSuccess: () => setSelected(null),
    });

    return <AppLayout title="Карточка долга"><Stack>
        <Group justify="space-between"><div><Title order={2}>Долг по заявке {order.number}</Title><Text>{order.client.name} · {order.client.phone}</Text></div><Group><Button component={Link} href="/paid-debts" variant="light">Погашенные клиенты</Button>{canOpenOrder && <Button component={Link} href={`/orders/${order.id}`}>Открыть заявку</Button>}</Group></Group>
        <SimpleGrid cols={{ base: 1, sm: 3 }}>{[['Сумма заявки', order.total_amount], ['Оплачено', order.paid_amount], ['Остаток долга', order.debt_amount]].map(([label, value]) => <Card withBorder key={label}><Text c="dimmed">{label}</Text><Title order={3}>{value} {order.currency}</Title></Card>)}</SimpleGrid>
        {Number(order.refund_due) > 0 && <Alert color="orange">К возврату клиенту: {order.refund_due} {order.currency}</Alert>}
        {errors.payment && <Alert color="red">{errors.payment}</Alert>}
        {Number(order.debt_amount) > 0 && <DebtPaymentForm order={order} canPay={canPay} />}
        <Card withBorder><Title order={4}>История погашений</Title><Text c="dimmed" my="sm">Оплата при оформлении: {(Number(order.paid_amount) - repayments).toFixed(2)} {order.currency}</Text><Stack gap="sm" hiddenFrom="sm">{order.payments.map(payment => <Card key={payment.id} withBorder p="sm"><Stack gap="xs"><Group justify="space-between"><Text fw={600}>{payment.amount} {payment.currency}</Text><Text size="sm" c="dimmed">{new Date(payment.paid_at).toLocaleDateString('ru-RU')}</Text></Group><Text size="sm">Принял: {payment.receiver.name}</Text><Text size="sm" style={{ overflowWrap: 'anywhere' }}>Примечание: {payment.note || '—'}</Text>{canCancelPayment && <Button variant="subtle" color="red" size="xs" onClick={() => setSelected(payment)}>Отменить платёж</Button>}</Stack></Card>)}</Stack><Table.ScrollContainer visibleFrom="sm" minWidth={650}><Table><Table.Thead><Table.Tr><Table.Th>Дата</Table.Th><Table.Th>Сумма</Table.Th><Table.Th>Принял</Table.Th><Table.Th>Примечание</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{order.payments.map(payment => <Table.Tr key={payment.id}><Table.Td>{new Date(payment.paid_at).toLocaleDateString('ru-RU')}</Table.Td><Table.Td>{payment.amount} {payment.currency}</Table.Td><Table.Td>{payment.receiver.name}</Table.Td><Table.Td>{payment.note || '—'}</Table.Td><Table.Td>{canCancelPayment && <Button variant="subtle" color="red" size="xs" onClick={() => setSelected(payment)}>Отменить платёж</Button>}</Table.Td></Table.Tr>)}</Table.Tbody></Table></Table.ScrollContainer>{!order.payments.length && <Text py="md" c="dimmed">Погашений ещё нет.</Text>}</Card>
    </Stack><Modal opened={Boolean(selected)} onClose={() => setSelected(null)} title="Отменить погашение?" centered><Stack>{errors.payment && <Alert color="red">{errors.payment}</Alert>}<Text>Платёж {selected?.amount} {selected?.currency} будет удалён из истории. Оплаченная сумма, остаток долга и сумма возврата клиенту будут пересчитаны.</Text><Group justify="flex-end"><Button variant="default" onClick={() => setSelected(null)}>Назад</Button><Button color="red" loading={processing} onClick={cancelPayment}>Отменить платёж</Button></Group></Stack></Modal></AppLayout>;
}
