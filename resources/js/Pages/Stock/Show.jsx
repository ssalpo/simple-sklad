import { Link } from '@inertiajs/react';
import { Badge, Button, Card, Group, SimpleGrid, Stack, Text, Title } from '@mantine/core';
import AppLayout from '../../Layouts/AppLayout';

const labels = { receipt: 'Приход', return: 'Возврат', adjustment: 'Корректировка', order: 'Продажа', writeoff: 'Списание' };

export default function Show({ movement, order, reversal }) {
    const product = movement.product;
    const quantity = Number(movement.quantity_change);
    return <AppLayout title={`Движение №${movement.id}`}><Stack gap="md">
        <Group justify="space-between" align="flex-start"><div><Title order={2}>Движение №{movement.id}</Title><Text c="dimmed" size="sm">{new Date(movement.created_at).toLocaleString('ru-RU')}</Text></div><Button component={Link} href="/stock-movements" variant="subtle">К истории движений</Button></Group>
        <Card withBorder p="lg"><Stack><Group justify="space-between"><Title order={4}>Операция</Title><Badge variant="light">{labels[movement.type] || movement.type}</Badge></Group><SimpleGrid cols={{ base: 1, sm: 2, md: 3 }}>
            <div><Text size="sm" c="dimmed">Изменение остатка</Text><Text fw={700} size="lg" c={quantity > 0 ? 'green' : 'red'}>{quantity > 0 ? '+' : ''}{movement.quantity_change} {product?.unit}</Text></div>
            <div><Text size="sm" c="dimmed">Пользователь</Text><Text>{movement.user?.name || 'Не указан'}</Text></div>
            <div><Text size="sm" c="dimmed">Заявка</Text>{order ? (order.can_view ? <Text component={Link} href={`/orders/${order.id}`} c="blue">{order.number}</Text> : <Text>{order.number}</Text>) : <Text>{movement.order_id ? `Заявка №${movement.order_id} недоступна` : 'Не связана с заявкой'}</Text>}</div>
        </SimpleGrid><div><Text size="sm" c="dimmed">Комментарий / причина</Text><Text style={{ whiteSpace: 'pre-wrap' }}>{movement.note || 'Не указана'}</Text></div>
        {movement.reversed_movement_id && <Text size="sm">Отмена движения: <Text component={Link} href={`/stock-movements/${movement.reversed_movement_id}`} c="blue">№{movement.reversed_movement_id}</Text></Text>}
        {reversal && <Text size="sm">Движение отменено: <Text component={Link} href={`/stock-movements/${reversal.id}`} c="blue">движение №{reversal.id}</Text></Text>}
        </Stack></Card>
        {movement.batch && <Card withBorder><Stack gap="xs"><Title order={4}>Партия</Title><Text style={{ overflowWrap: 'anywhere' }}>{movement.batch.display_number}</Text><Text size="sm">Номер производителя: {movement.batch.manufacturer_number || '—'} · Годен до: {movement.batch.expires_at || 'не указан'}</Text><Button component={Link} href={`/product-batches/${movement.batch.id}`} variant="light">Открыть партию</Button></Stack></Card>}
        <Card withBorder p="lg"><Stack><Title order={4}>Товар</Title><SimpleGrid cols={{ base: 1, sm: 2, md: 3 }}><div><Text size="sm" c="dimmed">Название</Text><Text fw={600}>{product?.name || 'Товар удалён'}{product && !product.is_active ? ' (архив)' : ''}</Text></div><div><Text size="sm" c="dimmed">Артикул</Text><Text>{product?.sku || '—'}</Text></div><div><Text size="sm" c="dimmed">Штрихкод</Text><Text>{product?.barcode || '—'}</Text></div></SimpleGrid></Stack></Card>
        {(movement.purchase_unit_cost != null || movement.exchange_rate != null || movement.unit_cost != null) && <Card withBorder p="lg"><Stack><Title order={4}>Себестоимость движения</Title><SimpleGrid cols={{ base: 1, sm: 3 }}>{movement.purchase_unit_cost != null && <div><Text size="sm" c="dimmed">Цена за единицу, {movement.purchase_currency}</Text><Text>{movement.purchase_unit_cost}</Text></div>}{movement.exchange_rate != null && <div><Text size="sm" c="dimmed">Курс</Text><Text>{movement.exchange_rate}</Text></div>}{movement.unit_cost != null && <div><Text size="sm" c="dimmed">Цена за единицу, TJS</Text><Text>{movement.unit_cost}</Text></div>}</SimpleGrid></Stack></Card>}
    </Stack></AppLayout>;
}
