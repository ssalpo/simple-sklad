import { Link, useForm } from '@inertiajs/react';
import { Alert, Button, Card, Group, NumberInput, Select, Stack, Switch, Text, Textarea, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import BarcodeScanner from '../../Components/BarcodeScanner';

export default function Create({ products, initialProductId, initialBatchId }) {
    const { data, setData, post, processing, errors } = useForm({ product_id: initialProductId ? String(initialProductId) : '', product_batch_id: initialBatchId ? String(initialBatchId) : '', type: initialBatchId ? 'adjustment' : 'receipt', quantity_change: 1, purchase_unit_cost: 0, purchase_currency: 'TJS', exchange_rate: 1, note: '', generate_manufacturer_number: true, manufacturer_number: '', received_at: '', manufactured_at: '', expires_at: '' });
    const product = products.find(item => String(item.id) === String(data.product_id));
    const batch = product?.batches?.find(item => String(item.id) === String(data.product_batch_id));
    const [scannerOpened, setScannerOpened] = useState(false);
    const [scanError, setScanError] = useState('');
    const selectBarcode = barcode => {
        setScannerOpened(false);
        const product = products.find(item => item.barcode === barcode);
        if (product) {
            setData(current => ({ ...current, product_id: String(product.id), product_batch_id: '' }));
            setScanError('');
        } else {
            setData('product_id', '');
            setScanError(`Товар со штрихкодом ${barcode} не найден. Проверьте штрихкод или выберите товар вручную.`);
        }
    };
    return <AppLayout title="Новое движение"><Stack gap="lg" maw={650}><Group justify="space-between"><Title order={2}>Новое движение</Title><Button component={Link} href="/stock-movements" variant="subtle">К складу</Button></Group><Card withBorder p="lg"><form onSubmit={event => { event.preventDefault(); post('/stock-movements'); }}><Stack>
        <Select label="Товар" placeholder="Название, артикул или штрихкод" searchable data={products.map(product => ({ value: String(product.id), label: `${product.name}${product.is_active ? '' : ' (архив)'} · ${product.sku} · ${product.barcode || 'без штрихкода'} · ${product.stock_quantity} ${product.unit}` }))} value={data.product_id || null} onChange={value => { setData(current => ({ ...current, product_id: value || '', product_batch_id: '' })); setScanError(''); }} error={errors.product_id} />
        <Button type="button" variant="light" onClick={() => setScannerOpened(true)}>Сканировать штрихкод</Button>
        {scanError && <Alert color="orange" role="alert">{scanError}</Alert>}
        <Select label="Операция" data={[{ value: 'receipt', label: 'Приход' }, { value: 'return', label: 'Возврат' }, { value: 'adjustment', label: 'Корректировка' }, { value: 'writeoff', label: 'Списание (брак / просрочка)' }]} value={data.type} onChange={value => setData(current => ({ ...current, type: value, quantity_change: value === 'writeoff' ? -Math.abs(Number(current.quantity_change) || 1) : Math.abs(Number(current.quantity_change) || 1) }))} error={errors.type} />
        {data.type !== 'receipt' && <><Select label="Партия" required searchable placeholder="Выберите партию товара" data={(product?.batches || []).map(batch => ({ value: String(batch.id), label: `${batch.manufacturer_number || batch.display_number} · годен до ${batch.expires_at || 'не указан'} · остаток ${batch.stock_quantity}` }))} value={data.product_batch_id || null} onChange={value => setData('product_batch_id', value || '')} error={errors.product_batch_id} />{batch && <Text size="sm" c="dimmed">Себестоимость партии: {batch.unit_cost} TJS. Возврат по продаже оформляется в самой заявке.</Text>}</>}
        {data.type === 'receipt' && <><Switch label="Сгенерировать номер партии автоматически" description="Если номера на упаковке нет, программа присвоит учётный номер вида LOT-000123 при сохранении." checked={data.generate_manufacturer_number} onChange={event => setData('generate_manufacturer_number', event.currentTarget.checked)} error={errors.generate_manufacturer_number} />{!data.generate_manufacturer_number && <TextInput label="Номер партии производителя" description="Необязательно. Укажите номер с упаковки или документов." value={data.manufacturer_number} onChange={event => setData('manufacturer_number', event.currentTarget.value)} error={errors.manufacturer_number} />}<TextInput type="date" label="Дата поступления" description="Если не указана, используется сегодня по времени Душанбе" value={data.received_at} onChange={event => setData('received_at', event.currentTarget.value)} error={errors.received_at} /><TextInput type="date" label="Дата производства" value={data.manufactured_at} onChange={event => setData('manufactured_at', event.currentTarget.value)} error={errors.manufactured_at} /><TextInput type="date" label="Годен до" required={product?.tracks_expiry} description="Включительно, до конца дня по времени Душанбе" value={data.expires_at} onChange={event => setData('expires_at', event.currentTarget.value)} error={errors.expires_at} /></>}
        <NumberInput label="Изменение количества" description="Для уменьшения остатка укажите отрицательное значение" decimalScale={3} value={data.quantity_change} onChange={value => setData('quantity_change', value)} error={errors.quantity_change || errors.items} />
        {data.type === 'receipt' && <><Select label="Валюта закупки" data={['USD', 'TJS', 'CNY']} value={data.purchase_currency} onChange={value => setData({ ...data, purchase_currency: value, ...(value === 'TJS' ? { exchange_rate: 1 } : {}) })} error={errors.purchase_currency} />
        <NumberInput label={`Цена закупки, ${data.purchase_currency}`} min={0} decimalScale={2} value={data.purchase_unit_cost} onChange={value => setData('purchase_unit_cost', value)} error={errors.purchase_unit_cost} />
        <NumberInput label="Курс к TJS" min={0} decimalScale={4} disabled={data.purchase_currency === 'TJS'} value={data.exchange_rate} onChange={value => setData('exchange_rate', value)} error={errors.exchange_rate} /></>}
        <Textarea label={data.type === 'writeoff' ? 'Причина списания' : 'Примечание'} required={data.type === 'writeoff'} value={data.note} onChange={event => setData('note', event.currentTarget.value)} error={errors.note} />
        <Button type="submit" loading={processing}>Сохранить</Button>
    </Stack></form></Card><BarcodeScanner opened={scannerOpened} onClose={() => setScannerOpened(false)} onScan={selectBarcode} /></Stack></AppLayout>;
}
