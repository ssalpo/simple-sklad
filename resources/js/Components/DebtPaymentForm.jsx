import { useForm, usePage } from '@inertiajs/react';
import { Alert, Button, Card, NumberInput, Stack, Text, Textarea, TextInput, Title } from '@mantine/core';

export default function DebtPaymentForm({ order }) {
    const { auth } = usePage().props;
    const { data, setData, post, errors, processing, reset } = useForm({ order_id: order.id, amount: '', paid_at: new Date().toLocaleDateString('en-CA'), note: '' });
    if (Number(order.debt_amount) <= 0 || !(auth.user?.permissions.includes('debts'))) return null;
    return <Card withBorder p="lg"><Title order={4} mb="md">Погасить долг</Title><form onSubmit={event => { event.preventDefault(); post('/debt-payments', { preserveScroll: true, onSuccess: () => reset('amount', 'note') }); }}><Stack>{Object.keys(errors).length > 0 && <Alert color="red">{Object.entries(errors).map(([key, value]) => <Text key={key}>{value}</Text>)}</Alert>}<NumberInput label={`Сумма оплаты (${order.currency})`} min={0.01} max={Number(order.debt_amount)} decimalScale={2} value={data.amount} onChange={value => setData('amount', value)} error={errors.amount} required /><TextInput type="date" label="Дата оплаты" value={data.paid_at} onChange={event => setData('paid_at', event.currentTarget.value)} required /><Textarea label="Примечание" value={data.note} onChange={event => setData('note', event.currentTarget.value)} /><Button type="submit" loading={processing}>Подтвердить погашение</Button></Stack></form></Card>;
}
