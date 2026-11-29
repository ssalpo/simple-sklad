import { Link, router, usePage } from '@inertiajs/react';
import { Alert, Box, Button, Card, Group, Modal, Pagination, Select, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';

export default function Products({ products, filters }) {
    const [values, setValues] = useState(filters);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [pending, setPending] = useState(null);
    const { auth, errors } = usePage().props;
    const isAdmin = auth.user?.permissions?.includes('products.manage');
    const act = () => {
        const url = `/products/${pending.product.id}`;
        const options = { preserveScroll: true, onSuccess: () => setPending(null) };
        if (pending.action === 'delete') router.delete(url, options);
        else router.post(`${url}/${pending.action}`, {}, options);
    };
    const actions = (product) => {
        const deleted = Boolean(product.deleted_at);
        const archived = !product.is_active && !deleted;
        const hasHistory = product.has_movements || product.has_order_items;
        return <Group gap="xs">
            {!deleted && <Button component={Link} href={`/products/${product.id}/edit`} variant="light" size="xs">Редактировать</Button>}
            {isAdmin && (deleted || archived ? <Button variant="light" size="xs" onClick={() => setPending({ product, action: 'restore' })}>Восстановить</Button> : <Button variant="light" color={hasHistory ? 'orange' : 'red'} size="xs" onClick={() => setPending({ product, action: hasHistory ? 'archive' : 'delete' })}>{hasHistory ? 'В архив' : 'Удалить'}</Button>)}
        </Group>;
    };
    const apply = (event) => { event.preventDefault(); router.get('/products', values, { preserveState: true, replace: true }); };
    const reset = () => { const empty = { search: '', stock: '', status: 'active' }; setValues(empty); router.get('/products', empty, { preserveState: true, replace: true }); };
    const changePage = (page) => router.get('/products', { ...filters, page }, { preserveState: true, preserveScroll: true });
    const activeFilters = [filters.search && `Поиск: ${filters.search}`, filters.stock === 'available' && 'В наличии', filters.stock === 'empty' && 'Нет в наличии', filters.status === 'archived' && 'Архив', filters.status === 'deleted' && 'Удалённые'].filter(Boolean);
    return <AppLayout title="Номенклатура"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>Номенклатура</Title><Text c="dimmed">Товары, цены и остатки на складе</Text></div><Button component={Link} href="/products/create">Добавить товар</Button></Group>
        <Card withBorder radius="md">
            <Group justify="space-between" hiddenFrom="sm"><Button variant="light" aria-expanded={filtersOpen} aria-controls="product-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}</Button><Text size="sm" c="dimmed">Найдено: {products.total}</Text></Group>
            {activeFilters.length > 0 && <Text size="sm" c="dimmed" mt="xs">Применено: {activeFilters.join(' · ')}</Text>}
            <Box id="product-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt={{ base: filtersOpen ? 'sm' : 0, sm: 'sm' }}><form onSubmit={apply}><Stack gap="sm"><SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}><TextInput label="Поиск" placeholder="Название, артикул или штрихкод" value={values.search} onChange={(event) => setValues({ ...values, search: event.currentTarget.value })} /><Select label="Остаток" placeholder="Все товары" clearable data={[{ value: 'available', label: 'В наличии' }, { value: 'empty', label: 'Нет в наличии' }]} value={values.stock || null} onChange={(value) => setValues({ ...values, stock: value || '' })} /><Select label="Статус" data={[{ value: 'active', label: 'Активные' }, { value: 'archived', label: 'Архив' }, { value: 'deleted', label: 'Удалённые' }]} value={values.status} onChange={(value) => setValues({ ...values, status: value || 'active' })} /></SimpleGrid><Group><Button type="submit">Применить</Button><Button type="button" variant="subtle" onClick={reset}>Сбросить</Button><Text visibleFrom="sm" size="sm" c="dimmed">Найдено: {products.total}</Text></Group></Stack></form></Box>
        </Card>
        {errors.product && !pending && <Alert color="red">{errors.product}</Alert>}
        <Card withBorder radius="md" p={{ base: 'md', sm: 'lg' }}>
            <Group justify="space-between" mb="md"><Title order={4}>Товары</Title><Text size="sm" c="dimmed">Всего: {products.total}</Text></Group>
            {products.data.length === 0 ? <Text c="dimmed" ta="center" py="xl">Товары не найдены.</Text> : <>
                <Stack hiddenFrom="lg">{products.data.map((product) => <Card key={product.id} withBorder padding="md"><Stack gap="xs"><Text fw={600} style={{ overflowWrap: 'anywhere' }}>{product.name}</Text><Text size="sm">Артикул: {product.sku}</Text><Text size="sm">Штрихкод: {product.barcode || '—'}</Text><Text size="sm">Остаток: {product.stock_quantity} {product.unit}</Text><Text size="sm">Поставщик: {product.supplier_price} {product.supplier_currency} · Курс: {product.exchange_rate}</Text><Text size="sm">Себестоимость: {product.cost_price} TJS · Продажа: {product.sale_price} TJS</Text>{actions(product)}</Stack></Card>)}</Stack>
                <Table.ScrollContainer minWidth={1000} visibleFrom="lg"><Table><Table.Thead><Table.Tr><Table.Th>Артикул</Table.Th><Table.Th>Штрихкод</Table.Th><Table.Th>Товар</Table.Th><Table.Th>Остаток</Table.Th><Table.Th>Поставщик</Table.Th><Table.Th>Курс</Table.Th><Table.Th>Себестоимость TJS</Table.Th><Table.Th>Продажа TJS</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{products.data.map((product) => <Table.Tr key={product.id}><Table.Td>{product.sku}</Table.Td><Table.Td>{product.barcode || '—'}</Table.Td><Table.Td>{product.name}</Table.Td><Table.Td>{product.stock_quantity} {product.unit}</Table.Td><Table.Td>{product.supplier_price} {product.supplier_currency}</Table.Td><Table.Td>{product.exchange_rate}</Table.Td><Table.Td>{product.cost_price}</Table.Td><Table.Td>{product.sale_price}</Table.Td><Table.Td>{actions(product)}</Table.Td></Table.Tr>)}</Table.Tbody></Table></Table.ScrollContainer>
            </>}
            {products.last_page > 1 && <Group justify="center" mt="lg"><Pagination total={products.last_page} value={products.current_page} onChange={changePage} siblings={0} boundaries={1} /></Group>}
        </Card>
        <Modal opened={Boolean(pending)} onClose={() => setPending(null)} title={pending?.action === 'restore' ? 'Восстановить товар?' : pending?.action === 'archive' ? 'Переместить товар в архив?' : 'Удалить товар?'} centered>
            {pending && <Stack><Text>Товар: <b>{pending.product.name}</b> ({pending.product.sku})</Text>
                {pending.action !== 'restore' && Number(pending.product.stock_quantity) !== 0 && <Alert color="orange">Остаток: {pending.product.stock_quantity} {pending.product.unit}. Сначала скорректируйте остаток на складе.</Alert>}
                {pending.action === 'archive' && <Text size="sm">Товар останется в истории и будет недоступен для новых продаж.</Text>}
                {pending.action === 'delete' && <Text size="sm">Товар можно будет восстановить из списка удалённых.</Text>}
                {errors.product && <Alert color="red">{errors.product}</Alert>}
                <Group><Button color={pending.action === 'delete' ? 'red' : 'blue'} onClick={act} disabled={pending.action !== 'restore' && Number(pending.product.stock_quantity) !== 0}>Подтвердить</Button><Button variant="default" onClick={() => setPending(null)}>Отмена</Button></Group>
            </Stack>}
        </Modal>
    </Stack></AppLayout>;
}
