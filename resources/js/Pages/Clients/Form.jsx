import { Link, useForm } from '@inertiajs/react';
import { Button, Card, Group, Stack, TextInput, Textarea, Title } from '@mantine/core';
import AppLayout from '../../Layouts/AppLayout';

export default function ClientForm({ client = null }) {
    const { data, setData, post, put, processing, errors } = useForm({ name: client?.name ?? '', phone: client?.phone ?? '', note: client?.note ?? '' });
    const submit = (event) => { event.preventDefault(); if (client) put(`/clients/${client.id}`); else post('/clients'); };

    return <AppLayout title="Клиенты"><Stack gap="lg"><Card withBorder radius="md" p={{ base: 'md', sm: 'lg' }} w="100%" maw={760}>
        <Title order={3} mb="md">{client ? 'Редактирование клиента' : 'Новый клиент'}</Title>
        <form onSubmit={submit}><Stack>
            <TextInput label="Имя или компания" placeholder="Например, ООО «Навруз»" required value={data.name} error={errors.name} onChange={(event) => setData('name', event.currentTarget.value)} />
            <TextInput label="Телефон" placeholder="+992…" value={data.phone} error={errors.phone} onChange={(event) => setData('phone', event.currentTarget.value)} />
            <Textarea label="Примечание" placeholder="Адрес, условия оплаты" value={data.note} error={errors.note} onChange={(event) => setData('note', event.currentTarget.value)} />
            <Group><Button type="submit" loading={processing}>{client ? 'Сохранить изменения' : 'Добавить клиента'}</Button><Button component={Link} href="/clients" variant="default">Отмена</Button></Group>
        </Stack></form>
    </Card></Stack></AppLayout>;
}
