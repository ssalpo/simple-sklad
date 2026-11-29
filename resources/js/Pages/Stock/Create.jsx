import { Link, useForm } from '@inertiajs/react';
import { Alert, Button, Card, Group, NumberInput, Select, Stack, Textarea, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import BarcodeScanner from '../../Components/BarcodeScanner';

export default function Create({ products }) {
    const { data, setData, post, processing, errors } = useForm({ product_id: '', type: 'receipt', quantity_change: 1, purchase_unit_cost: 0, purchase_currency: 'TJS', exchange_rate: 1, note: '' });
    const [scannerOpened, setScannerOpened] = useState(false);
    const [scanError, setScanError] = useState('');
    const selectBarcode = barcode => {
        setScannerOpened(false);
        const product = products.find(item => item.barcode === barcode);
        if (product) {
            setData('product_id', String(product.id));
            setScanError('');
        } else {
            setData('product_id', '');
            setScanError(`Товар со штрихкодом ${barcode} не найден. Проверьте штрихкод или выберите товар вручную.`);
        }
    };
    return <AppLayout title="Новое движение"><Stack gap="lg" maw={650}><Group justify="space-between"><Title order={2}>Новое движение</Title><Button component={Link} href="/stock-movements" variant="subtle">К складу</Button></Group><Card withBorder p="lg"><form onSubmit={event => { event.preventDefault(); post('/stock-movements'); }}><Stack>
        <Select label="Товар" placeholder="Название, артикул или штрихкод" searchable data={products.map(product => ({ value: String(product.id), label: `${product.name}${product.is_active ? '' : ' (архив)'} · ${product.sku} · ${product.barcode || 'без штрихкода'} · ${product.stock_quantity} ${product.unit}` }))} value={data.product_id || null} onChange={value => { setData('product_id', value || ''); setScanError(''); }} error={errors.product_id} />
        <Button type="button" variant="light" onClick={() => setScannerOpened(true)}>Сканировать штрихкод</Button>
        {scanError && <Alert color="orange" role="alert">{scanError}</Alert>}
        <Select label="Операция" data={[{ value: 'receipt', label: 'Приход' }, { value: 'return', label: 'Возврат' }, { value: 'adjustment', label: 'Корректировка' }]} value={data.type} onChange={value => setData('type', value)} error={errors.type} />
        <NumberInput label="Изменение количества" description="Для уменьшения остатка укажите отрицательное значение" decimalScale={3} value={data.quantity_change} onChange={value => setData('quantity_change', value)} error={errors.quantity_change || errors.items} />
        <Select label="Валюта закупки" data={['USD', 'TJS', 'CNY']} value={data.purchase_currency} onChange={value => setData({ ...data, purchase_currency: value, ...(value === 'TJS' ? { exchange_rate: 1 } : {}) })} error={errors.purchase_currency} />
        <NumberInput label={`Цена закупки, ${data.purchase_currency}`} min={0} decimalScale={2} value={data.purchase_unit_cost} onChange={value => setData('purchase_unit_cost', value)} error={errors.purchase_unit_cost} />
        <NumberInput label="Курс к TJS" min={0} decimalScale={4} disabled={data.purchase_currency === 'TJS'} value={data.exchange_rate} onChange={value => setData('exchange_rate', value)} error={errors.exchange_rate} />
        <Textarea label="Примечание" value={data.note} onChange={event => setData('note', event.currentTarget.value)} error={errors.note} />
        <Button type="submit" loading={processing}>Сохранить</Button>
    </Stack></form></Card><BarcodeScanner opened={scannerOpened} onClose={() => setScannerOpened(false)} onScan={selectBarcode} /></Stack></AppLayout>;
}
