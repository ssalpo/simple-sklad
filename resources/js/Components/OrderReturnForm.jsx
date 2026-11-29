import { useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Card, Checkbox, Divider, Group, Modal, NumberInput, Stack, Text, Textarea, Title } from '@mantine/core';
import { useState } from 'react';
import OrderStatus from './OrderStatus';

export default function OrderReturnForm({ order }) {
    const [quantities, setQuantities] = useState({});
    const [selectedOperation, setSelectedOperation] = useState(null);
    const { auth } = usePage().props;
    const { data, setData, transform, post, errors, processing } = useForm({ reason: '', cancel: false, returns: [] });
    const reversal = useForm({ reason: '', money_confirmed: false });
    const isClosed = ['cancelled', 'returned'].includes(order.status);
    const movements = order.movements?.filter(movement => movement.type === 'return') || [];
    const groups = Object.values(movements.reduce((result, movement) => {
        const key = movement.return_operation_id || `legacy-${movement.id}`;
        (result[key] ||= []).push(movement);
        return result;
    }, {}));
    const reversedIds = new Set((order.movements || []).map(movement => movement.reversed_movement_id).filter(Boolean));
    const submit = cancel => {
        if (cancel && !window.confirm('Отменить продажу и вернуть все оставшиеся товары на склад?')) return;
        transform(values => ({ ...values, cancel, returns: order.items.filter(item => Number(quantities[item.id]) > 0).map(item => ({ item_id: item.id, quantity: quantities[item.id] })) }));
        post(`/orders/${order.id}/returns`, { preserveScroll: true, onSuccess: () => setQuantities({}) });
    };
    const submitReversal = event => {
        event.preventDefault();
        reversal.post(`/orders/${order.id}/returns/${selectedOperation}/reverse`, { preserveScroll: true, onSuccess: () => { setSelectedOperation(null); reversal.reset(); } });
    };

    return <Card withBorder radius="md" p="md"><Stack gap="md">
        <Group justify="space-between" align="flex-start"><div><Title order={4}>Возвраты и отмена</Title><Text size="sm" c="dimmed" mt={4}>Верните отдельные товары или отмените продажу целиком.</Text></div><OrderStatus status={order.status} /></Group>
        {Number(order.refund_due) > 0 && <Alert color="orange" title={`К возврату клиенту: ${Number(order.refund_due).toFixed(2)} ${order.currency}`}>Выдача денег автоматически не регистрируется.</Alert>}
        {Object.entries(errors).map(([key, error]) => <Alert color="red" key={key}>{error}</Alert>)}
        <Stack gap="xs">{order.items.map(item => {
            const available = Number(item.quantity) - Number(item.returned_quantity || 0);
            return <Card key={item.id} withBorder radius="md" p="sm"><Group justify="space-between" align="center" wrap="wrap"><div><Text size="sm" fw={600}>{item.product.name}</Text><Text size="xs" c="dimmed">Продано: {item.quantity} · Возвращено: {item.returned_quantity || 0} · Доступно: {available} {item.product.unit}</Text></div>{!isClosed && available > 0 && <NumberInput aria-label={`Количество для возврата: ${item.product.name}`} placeholder="Количество" min={0} max={available} decimalScale={3} value={quantities[item.id] ?? ''} onChange={value => setQuantities(current => ({ ...current, [item.id]: value }))} w={150} />}</Group></Card>;
        })}</Stack>
        {!isClosed && <><Textarea label="Причина возврата или отмены" placeholder="Укажите причину" value={data.reason} onChange={event => setData('reason', event.currentTarget.value)} autosize minRows={2} /><Group gap="xs"><Button loading={processing} onClick={() => submit(false)}>Оформить возврат</Button><Button color="red" variant="light" disabled={processing} onClick={() => submit(true)}>Отменить продажу целиком</Button></Group></>}
        <Divider />
        <div><Group justify="space-between" mb="xs"><Title order={5}>История возвратов</Title><Text size="xs" c="dimmed">{groups.length}</Text></Group>{groups.length ? <Stack gap="xs">{groups.map(group => {
            const movement = group[0];
            const reversed = group.some(row => reversedIds.has(row.id));
            return <Card key={movement.return_operation_id || movement.id} withBorder p="sm" radius="md"><Group justify="space-between" align="flex-start"><div><Text size="sm" fw={500}>{new Date(movement.created_at).toLocaleString('ru-RU')} · {movement.user?.name} {reversed && '· Отменён'}</Text><Text size="xs" c="dimmed">{group.map(row => `${row.product?.name || 'Товар'}: +${row.quantity_change}`).join(' · ')}</Text>{movement.note && <Text size="xs" c="dimmed">{movement.note}</Text>}{reversed && order.movements.filter(row => group.some(original => original.id === row.reversed_movement_id)).slice(0, 1).map(row => <Text key={row.id} size="xs" c="dimmed">{new Date(row.created_at).toLocaleString('ru-RU')} · {row.user?.name} · {row.note}</Text>)}</div>{auth.user?.is_admin && group.every(row => row.can_reverse) && <Button size="xs" variant="light" color="red" onClick={() => { reversal.reset(); reversal.clearErrors(); setSelectedOperation(movement.return_operation_id); }}>Отменить возврат</Button>}</Group></Card>;
        })}</Stack> : <Text size="sm" c="dimmed">Возвратов пока не было.</Text>}</div>
        <Modal opened={selectedOperation !== null} onClose={() => setSelectedOperation(null)} title="Отмена возврата" centered><form onSubmit={submitReversal}><Stack gap="sm"><Text size="sm">Товары будут списаны со склада, а сумма заявки и долг пересчитаны. Отмена доступна до конца дня по времени Душанбе.</Text>{Object.values(reversal.errors).map((error, index) => <Alert color="red" key={index}>{error}</Alert>)}<Textarea label="Причина отмены" required value={reversal.data.reason} onChange={event => reversal.setData('reason', event.currentTarget.value)} /><Checkbox label="Я проверил расчёты с клиентом и фактическую выдачу денег" required checked={reversal.data.money_confirmed} onChange={event => reversal.setData('money_confirmed', event.currentTarget.checked)} /><Button type="submit" color="red" loading={reversal.processing}>Подтвердить отмену</Button></Stack></form></Modal>
    </Stack></Card>;
}
