import { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { ActionIcon, Button, Card, Group, NumberInput, Select, SimpleGrid, Stack, Switch, TextInput, Title } from '@mantine/core';
import AppLayout from '../../Layouts/AppLayout';
import BarcodeScanner from '../../Components/BarcodeScanner';


export default function ProductForm({ product = null }) {
    const { data, setData, post, put, processing, errors, clearErrors } = useForm({ tracks_expiry: product?.tracks_expiry ?? false, sku: product?.sku ?? '', barcode: product?.barcode ?? '', name: product?.name ?? '', unit: product?.unit ?? 'шт', supplier_price: product?.supplier_price ?? 0, supplier_currency: product?.supplier_currency ?? 'TJS', exchange_rate: product?.exchange_rate ?? 1, cost_price: product?.cost_price ?? 0, sale_price: product?.sale_price ?? 0 });
    const [scannerOpened, setScannerOpened] = useState(false);
    const setRate = (value) => setData({ ...data, exchange_rate: value, cost_price: Number(data.supplier_price || 0) * Number(value || 0) });
    const setSupplier = (value) => setData({ ...data, supplier_price: value, cost_price: Number(value || 0) * Number(data.exchange_rate || 0) });
    const submit = (event) => { event.preventDefault(); if (product) put(`/products/${product.id}`); else post('/products'); };

    return <AppLayout title="Номенклатура"><Stack gap="lg">
        <Card withBorder radius="md" p={{ base: 'md', sm: 'lg' }} w="100%" maw={760}>
            <Title order={4} mb="md">{product ? 'Редактирование товара' : 'Новый товар'}</Title>
            <form onSubmit={submit}><Stack>
                <SimpleGrid cols={{ base: 1, sm: 2 }}>
                    <TextInput label="Артикул" required value={data.sku} error={errors.sku} onChange={(event) => setData('sku', event.currentTarget.value)} />
                    <TextInput label="Название" required value={data.name} error={errors.name} onChange={(event) => setData('name', event.currentTarget.value)} />
                    <TextInput label="Единица измерения" required value={data.unit} error={errors.unit} onChange={(event) => setData('unit', event.currentTarget.value)} />
                </SimpleGrid>
                <Switch label="Учитывать срок годности" description="При каждом новом приходе срок годности партии обязателен." checked={data.tracks_expiry} onChange={event => setData('tracks_expiry', event.currentTarget.checked)} error={errors.tracks_expiry} />
                <TextInput
                    label="Штрихкод"
                    description="Введите вручную или отсканируйте камерой"
                    value={data.barcode}
                    error={errors.barcode}
                    onChange={(event) => setData('barcode', event.currentTarget.value)}
                    rightSectionWidth={44}
                    rightSection={<ActionIcon type="button" variant="subtle" size="lg" aria-label="Сканировать штрихкод" title="Сканировать штрихкод" onClick={() => setScannerOpened(true)}>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 9v6M11 9v6M14 9v6M17 9v6" /></svg>
                    </ActionIcon>}
                />
                <SimpleGrid cols={{ base: 1, sm: 2 }}>
                    <Select label="Валюта закупки" data={['USD', 'TJS', 'CNY']} value={data.supplier_currency} error={errors.supplier_currency} onChange={value => setData({ ...data, supplier_currency: value, ...(value === 'TJS' ? { exchange_rate: 1, cost_price: Number(data.supplier_price || 0) } : {}) })} />
                    <NumberInput label={`Цена поставщика, ${data.supplier_currency}`} min={0} decimalScale={2} value={data.supplier_price} error={errors.supplier_price} onChange={setSupplier} />
                    <NumberInput label="Курс к TJS" disabled={data.supplier_currency === 'TJS'} min={0} decimalScale={4} value={data.exchange_rate} error={errors.exchange_rate} onChange={setRate} />
                    <NumberInput label="Себестоимость, TJS" min={0} decimalScale={2} value={data.cost_price} error={errors.cost_price} onChange={(value) => setData('cost_price', value)} />
                    <NumberInput label="Цена продажи, TJS" min={0} decimalScale={2} value={data.sale_price} error={errors.sale_price} onChange={(value) => setData('sale_price', value)} />
                </SimpleGrid>
                <Group><Button type="submit" loading={processing}>{product ? 'Сохранить изменения' : 'Добавить товар'}</Button><Button component={Link} href="/products" variant="default">Отмена</Button></Group>
            </Stack></form>
        </Card>
        <BarcodeScanner opened={scannerOpened} onClose={() => setScannerOpened(false)} onScan={(barcode) => { setData('barcode', barcode); clearErrors('barcode'); setScannerOpened(false); }} />
    </Stack></AppLayout>;
}
