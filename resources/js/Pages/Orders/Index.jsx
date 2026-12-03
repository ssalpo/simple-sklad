import OrderStatus from '../../Components/OrderStatus';
import BarcodeScanner from '../../Components/BarcodeScanner';
import { Link, router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { Alert, Checkbox, ActionIcon, Badge, Box, Button, Card, Divider, Grid, Group, Modal, NumberInput, Pagination, Select, SimpleGrid, Stack, Table, Text, Textarea, TextInput, Title } from '@mantine/core';
import { useEffect, useMemo, useState } from 'react';

function PickerIcon({ name }) {
    const paths = {
        scan: 'M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 9v6M11 9v6M14 9v6M17 9v6',
        add: 'M12 5v14M5 12h14',
        close: 'M6 6l12 12M18 6 6 18',
        delete: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
    };
    return <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[name]} /></svg>;
}

export default function Orders({ orders, clients, products, blockExpiredSales, inventoryToday }) {
    const [cart, setCart] = useState([]);
    const [barcode, setBarcode] = useState('');
    const [productPickerOpened, setProductPickerOpened] = useState(false);
    const [productSearch, setProductSearch] = useState('');
    const [selectedProductId, setSelectedProductId] = useState(null);
    const [selectedQuantity, setSelectedQuantity] = useState(1);
    const [scannerOpened, setScannerOpened] = useState(false);
    const [scanMessage, setScanMessage] = useState(null);
    const { data, setData, post, transform, reset, processing, errors, clearErrors } = useForm({ expired_sale_confirmed: false, client_id: '', paid_amount: 0, note: '', items: [] });
    useEffect(() => { setData('expired_sale_confirmed', false); }, [cart]);
    const batchPreview = item => {
        let remaining = Number(item.quantity) || 0;
        return (products.find(product => product.id === item.product_id)?.batches || []).flatMap(batch => {
            const quantity = Math.min(remaining, Number(batch.stock_quantity));
            remaining = Math.round((remaining - quantity) * 1000) / 1000;
            return quantity > 0 ? [{ ...batch, quantity, expired: batch.expires_at && batch.expires_at < inventoryToday }] : [];
        });
    };
    const hasExpired = cart.some(item => batchPreview(item).some(batch => batch.expired));
    const filteredProducts = useMemo(() => {
        const query = productSearch.trim().toLocaleLowerCase();
        return query ? products.filter(product => [product.name, product.sku, product.barcode].some(value => String(value || '').toLocaleLowerCase().includes(query))) : products;
    }, [products, productSearch]);
    const total = useMemo(() => cart.reduce((sum, item) => sum + Number(item.quantity) * Number(item.unit_price), 0), [cart]);
    const add = (productId, quantity = 1) => { const product = products.find(p => String(p.id) === String(productId)); if (!product || cart.some(i => i.product_id === product.id)) return; clearErrors(); setCart([...cart, { product_id: product.id, name: product.name, unit: product.unit, stock: Number(product.stock_quantity), quantity: Number(quantity), unit_price: Number(product.sale_price) }]); };
    const update = (index, key, value) => { clearErrors(`items.${index}.${key}`); setCart(cart.map((item, current) => current === index ? { ...item, [key]: value } : item)); };
    const scan = (scannedBarcode) => {
        const code = scannedBarcode.trim();
        if (!code) return;
        const product = products.find(item => item.barcode === code);
        const existing = product && cart.find(item => item.product_id === product.id);
        if (!product) {
            setScanMessage({ error: true, text: `Товар со штрихкодом ${code} не найден среди доступных остатков.` });
        } else if ((existing ? Number(existing.quantity) : 0) + 1 > Number(product.stock_quantity)) {
            setScanMessage({ error: true, text: `Недостаточно товара «${product.name}» на складе. В наличии: ${product.stock_quantity} ${product.unit}.` });
        } else {
            clearErrors();
            setCart(current => existing
                ? current.map(item => item.product_id === product.id ? { ...item, quantity: Math.round((Number(item.quantity) + 1) * 1000) / 1000 } : item)
                : [...current, { product_id: product.id, name: product.name, unit: product.unit, stock: Number(product.stock_quantity), quantity: 1, unit_price: Number(product.sale_price) }]);
            setScanMessage({ error: false, text: `Добавлен товар: ${product.name}` });
        }
        setBarcode('');
    };
    const submit = (event) => {
        event.preventDefault();
        transform(values => ({
            ...values,
            items: cart.map(({ product_id, quantity, unit_price }) => ({ product_id, quantity, unit_price })),
        }));
        post('/orders', {
            onSuccess: () => {
                reset();
                setCart([]);
                setBarcode('');
                setScanMessage(null);
                setProductSearch('');
                setSelectedProductId(null);
                setSelectedQuantity(1);
            },
        });
    };

    return <AppLayout title="Продажи"><Stack gap="lg"><div><Title order={2}>Продажи</Title><Text c="dimmed">Оформите выдачу товара, оплату или долг клиента</Text></div>
        <Card withBorder radius="md" p={{ base: 'sm', sm: 'md' }}>
            <form onSubmit={submit}>
                <Stack gap="sm">
                    <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="sm">
                        <Select searchable label="Клиент" placeholder="Выберите клиента" data={clients.map(c => ({ value: String(c.id), label: `${c.name}${c.phone ? ` · ${c.phone}` : ''}` }))} value={data.client_id} error={errors.client_id} onChange={value => { setData('client_id', value); clearErrors('client_id'); }} />
                        <Box visibleFrom="sm"><Select searchable label="Добавить товар" placeholder="Выберите товар из остатков" data={products.map(p => ({ value: String(p.id), label: `${p.name} · ${p.stock_quantity} ${p.unit} · ${p.sale_price} TJS · ближайший срок: ${p.batches?.[0]?.expires_at || 'не указан'}` }))} onChange={value => add(value)} value={null} error={errors.items} /></Box>
                        <Box hiddenFrom="sm"><Text size="sm" fw={500} mb={4}>Добавить товар</Text><Button type="button" variant="default" fullWidth onClick={() => setProductPickerOpened(true)}>Выбрать товары из остатков</Button>{errors.items && <Text size="xs" c="red" mt={4}>{errors.items}</Text>}</Box>
                    </SimpleGrid>
                    <TextInput label="Штрихкод" placeholder="Нажмите сюда и отсканируйте товар" description="Сканер должен передавать Enter после штрихкода. Повторное сканирование добавит одну единицу." value={barcode} onChange={event => setBarcode(event.currentTarget.value)} onKeyDown={event => { if (event.key === 'Enter') { event.preventDefault(); scan(barcode); } }} autoComplete="off" />
                    {scanMessage && <Text role="status" size="sm" c={scanMessage.error ? 'red' : 'green'}>{scanMessage.text}</Text>}
                    <Text size="xs" c="dimmed">Партии подбираются автоматически: сначала ближайший срок годности. Доступный остаток учитывает {blockExpiredSales ? 'запрет продажи просрочки' : 'просроченные партии'}.</Text><Divider label="Корзина" labelPosition="left" />
                    {cart.length ? cart.map((item, index) => <Card key={item.product_id} withBorder p="xs" radius="sm" bg={index % 2 === 0 ? 'blue.0' : 'gray.0'}>
                        <Grid gutter="xs" align="center">
                            <Grid.Col span={{ base: 12, md: 5 }}>
                                <Group justify="space-between" wrap="nowrap" align="flex-start">
                                    <div><Text fw={500} size="sm" style={{ overflowWrap: 'anywhere' }}>{item.name}</Text><Text size="xs" c="dimmed">В наличии: {item.stock} {item.unit}</Text>{errors[`items.${index}.product_id`] && <Text size="xs" c="red">{errors[`items.${index}.product_id`]}</Text>}</div>
                                    <ActionIcon hiddenFrom="md" type="button" color="red" variant="subtle" aria-label={`Удалить ${item.name}`} onClick={() => { clearErrors(); setCart(cart.filter((_, current) => current !== index)); }}>×</ActionIcon>
                                </Group>
                            </Grid.Col>
                            <Grid.Col span={{ base: 4, md: 2 }}><NumberInput size="xs" label="Количество" min={0.001} max={item.stock} decimalScale={3} value={item.quantity} error={errors[`items.${index}.quantity`]} onChange={value => update(index, 'quantity', value)} /></Grid.Col>
                            <Grid.Col span={{ base: 4, md: 2 }}><NumberInput size="xs" label="Цена" min={0} value={item.unit_price} error={errors[`items.${index}.unit_price`]} onChange={value => update(index, 'unit_price', value)} /></Grid.Col>
                            <Grid.Col span={{ base: 4, md: 2 }}><Text size="xs" fw={500}>Сумма</Text><Text fw={600} size="sm" mt={4}>{(Number(item.quantity) * Number(item.unit_price)).toFixed(2)} TJS</Text></Grid.Col>
                            <Grid.Col span={1} visibleFrom="md"><ActionIcon type="button" color="red" variant="subtle" aria-label={`Удалить ${item.name}`} onClick={() => { clearErrors(); setCart(cart.filter((_, current) => current !== index)); }}>×</ActionIcon></Grid.Col>
                        </Grid>
                        <Stack gap={3} mt="xs">{batchPreview(item).map(batch => <Text key={batch.id} size="xs" c={batch.expired ? 'red' : 'dimmed'} style={{ overflowWrap: 'anywhere' }}>{batch.display_number} · {batch.quantity} {item.unit} · годен до {batch.expires_at || 'не указан'}{batch.expired ? ' · ПРОСРОЧЕНО' : ''}</Text>)}</Stack>
                    </Card>) : <Text c="dimmed" size="sm" ta="center" py="xs">Добавьте товар, чтобы начать продажу.</Text>}
                    {hasExpired && <Alert color="red" title="В продаже есть просроченный товар"><Checkbox label="Подтверждаю продажу просроченных партий" checked={data.expired_sale_confirmed} onChange={event => setData('expired_sale_confirmed', event.currentTarget.checked)} error={errors.expired_sale_confirmed} /></Alert>}
                    {!hasExpired && errors.expired_sale_confirmed && <Alert color="red">{errors.expired_sale_confirmed} Обновите страницу, чтобы проверить актуальные партии.</Alert>}
                    <Textarea label="Комментарий" placeholder="Например, доставка завтра" minRows={2} value={data.note} error={errors.note} onChange={e => { setData('note', e.currentTarget.value); clearErrors('note'); }} />
                    <Divider />
                    <SimpleGrid cols={{ base: 1, sm: 2, md: 3 }} spacing="sm" verticalSpacing="xs">
                        <NumberInput label="Получено сейчас" min={0} max={total} value={data.paid_amount} error={errors.paid_amount} onChange={value => { setData('paid_amount', value); clearErrors('paid_amount'); }} />
                        <Group justify="space-between" align="center"><Text size="sm" c="dimmed">Сумма продажи</Text><Text fw={700}>{total.toFixed(2)} TJS</Text></Group>
                        <Group justify="space-between" align="center"><Text size="sm" c="orange">Остаток в долг</Text><Text fw={700} c="orange">{Math.max(0, total - Number(data.paid_amount || 0)).toFixed(2)} TJS</Text></Group>
                    </SimpleGrid>
                    <Button type="submit" disabled={!cart.length || !data.client_id || (hasExpired && !data.expired_sale_confirmed)} loading={processing}>Оформить продажу</Button>
                </Stack>
            </form>
        </Card>
        <Modal opened={productPickerOpened} onClose={() => { setProductPickerOpened(false); setProductSearch(''); setSelectedProductId(null); }} title="Выбор товаров" fullScreen hiddenFrom="sm" closeButtonProps={{ 'data-autofocus': true }}>
            <Stack gap="xs">
                <TextInput label="Поиск товара" placeholder="Название, артикул или штрихкод" value={productSearch} onChange={event => setProductSearch(event.currentTarget.value)} rightSectionWidth={48} rightSection={<ActionIcon type="button" size="lg" variant="subtle" aria-label="Сканировать штрихкод камерой" title="Сканировать штрихкод камерой" onClick={() => { setScanMessage(null); setScannerOpened(true); }}><PickerIcon name="scan" /></ActionIcon>} />
                {scanMessage && <Text role="status" size="sm" c={scanMessage.error ? 'red' : 'green'}>{scanMessage.text}</Text>}
                <Text size="xs" c="dimmed">Найдено: {filteredProducts.length} · значок справа — сканер</Text>
                {filteredProducts.map(product => {
                    const cartItem = cart.find(item => item.product_id === product.id);
                    const isAdded = Boolean(cartItem);
                    const isSelected = selectedProductId === product.id;
                    const quantity = Number(selectedQuantity);
                    const isQuantityValid = selectedQuantity !== '' && Number.isFinite(quantity) && quantity >= 0.001 && quantity <= Number(product.stock_quantity);
                    return <Card key={product.id} withBorder p="xs" radius="sm">
                        <Group justify="space-between" gap="xs" wrap="nowrap" align="center">
                            <div style={{ minWidth: 0 }}><Text fw={500} size="sm" style={{ overflowWrap: 'anywhere' }}>{product.name}</Text><Text size="xs" c="dimmed">Ближайший срок: {product.batches?.[0]?.expires_at || 'не указан'}</Text><Text size="xs" c="dimmed">Остаток: {product.stock_quantity} {product.unit} · <Text span fw={600} c="dark">{product.sale_price} TJS</Text></Text></div>
                            {isAdded ? <ActionIcon type="button" size="lg" color="red" variant="light" aria-label={`Удалить ${product.name} из корзины`} title="Удалить из корзины" onClick={() => { clearErrors(); setScanMessage(null); setCart(current => current.filter(item => item.product_id !== product.id)); }}><PickerIcon name="delete" /></ActionIcon> : <ActionIcon type="button" size="lg" variant={isSelected ? 'light' : 'filled'} aria-label={`${isSelected ? 'Отменить выбор' : 'Выбрать'} ${product.name}`} title={isSelected ? 'Отменить выбор' : 'Выбрать товар'} onClick={() => { setSelectedProductId(isSelected ? null : product.id); setSelectedQuantity(Math.min(1, Number(product.stock_quantity))); }}><PickerIcon name={isSelected ? 'close' : 'add'} /></ActionIcon>}
                        </Group>
                        {isAdded && <Group mt="xs" gap="xs" wrap="nowrap"><Text size="sm" fw={500}>В корзине, {product.unit}</Text><NumberInput size="sm" w={110} aria-label={`Количество в корзине: ${product.name}, ${product.unit}`} min={0.001} max={Number(product.stock_quantity)} decimalScale={3} value={cartItem.quantity} onChange={value => { clearErrors(); setCart(current => current.map(item => item.product_id === product.id ? { ...item, quantity: value } : item)); }} onBlur={() => { setCart(current => current.map(item => item.product_id === product.id ? { ...item, quantity: Math.min(Number(product.stock_quantity), Math.max(0.001, Number(item.quantity) || 0.001)) } : item)); }} /></Group>}
                        {isSelected && <Group mt="xs" gap="xs" align="flex-end" wrap="nowrap">
                            <NumberInput size="sm" label={`Количество, ${product.unit}`} min={0.001} max={Number(product.stock_quantity)} decimalScale={3} value={selectedQuantity} onChange={setSelectedQuantity} style={{ flex: 1, minWidth: 0 }} />
                            <Button type="button" size="sm" disabled={!isQuantityValid} onClick={() => { add(product.id, quantity); setSelectedProductId(null); }}>В корзину</Button>
                        </Group>}
                    </Card>;
                })}
                {!filteredProducts.length && <Text c="dimmed" size="sm" ta="center" py="md">Товары не найдены.</Text>}
                <Box style={{ position: 'sticky', bottom: 0, zIndex: 1, background: 'var(--mantine-color-body)', paddingTop: 'var(--mantine-spacing-sm)', paddingBottom: 'max(var(--mantine-spacing-sm), env(safe-area-inset-bottom))' }}>
                    <Button type="button" variant="default" fullWidth onClick={() => { setProductPickerOpened(false); setProductSearch(''); setSelectedProductId(null); }}>Готово · в корзине {cart.length}</Button>
                </Box>
            </Stack>
        </Modal>
        <BarcodeScanner opened={scannerOpened} onClose={() => setScannerOpened(false)} onScan={scannedBarcode => { setScannerOpened(false); scan(scannedBarcode); }} />
        <Card withBorder radius="md" p={{ base: 'sm', sm: 'lg' }}>
            <Group justify="space-between" mb="md"><Title order={4}>История продаж</Title><Badge variant="light">Всего: {orders.total}</Badge></Group>
            <Stack hiddenFrom="lg" gap="sm">
                {orders.data.map(order => <Card key={order.id} withBorder radius="md" p="sm"><Stack gap="xs">
                    <Group justify="space-between" align="flex-start"><Text component={Link} href={`/orders/${order.id}`} fw={700}>{order.number}</Text><OrderStatus status={order.status} /></Group>
                    <Text size="sm" c="dimmed">{new Date(order.created_at).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' })}</Text>
                    <Text size="sm" fw={500}>{order.client.name}</Text>
                    <Group justify="space-between"><Text size="sm" c="dimmed">Сумма</Text><Text size="sm" fw={600}>{order.total_amount} TJS</Text></Group>
                    <Group justify="space-between"><Text size="sm" c="dimmed">Оплата</Text><Text size="sm">{order.paid_amount} TJS</Text></Group>
                    <Group justify="space-between"><Text size="sm" c="dimmed">Долг</Text><Badge color={Number(order.debt_amount) ? 'orange' : 'green'} variant="light">{order.debt_amount} TJS</Badge></Group>
                    <Button component={Link} href={`/orders/${order.id}`} variant="light" size="xs">Открыть</Button>
                </Stack></Card>)}
            </Stack>
            <Box visibleFrom="lg"><Table.ScrollContainer minWidth={850}><Table verticalSpacing="sm"><Table.Thead><Table.Tr><Table.Th>№</Table.Th><Table.Th>Статус заявки</Table.Th><Table.Th>Клиент</Table.Th><Table.Th>Сумма</Table.Th><Table.Th>Оплата</Table.Th><Table.Th>Долг</Table.Th><Table.Th>Дата и время</Table.Th></Table.Tr></Table.Thead><Table.Tbody>{orders.data.map(order=><Table.Tr key={order.id}><Table.Td fw={600}><Link href={`/orders/${order.id}`}>{order.number}</Link></Table.Td><Table.Td><OrderStatus status={order.status} /></Table.Td><Table.Td>{order.client.name}</Table.Td><Table.Td>{order.total_amount} TJS</Table.Td><Table.Td>{order.paid_amount}</Table.Td><Table.Td><Badge color={Number(order.debt_amount) ? 'orange' : 'green'} variant="light">{order.debt_amount}</Badge></Table.Td><Table.Td>{new Date(order.created_at).toLocaleString('ru-RU', { dateStyle: 'short', timeStyle: 'short' })}</Table.Td></Table.Tr>)}</Table.Tbody></Table></Table.ScrollContainer></Box>
            {!orders.data.length && <Text c="dimmed" ta="center" py="lg">Продажи не найдены.</Text>}
            {orders.last_page > 1 && <Group justify="center" mt="lg"><Pagination total={orders.last_page} value={orders.current_page} onChange={page => router.get('/orders', { page }, { only: ['orders'], preserveState: true, preserveScroll: true })} siblings={0} boundaries={1} /></Group>}
        </Card></Stack></AppLayout>;
}
