import { useForm } from '@inertiajs/react';
import InstallAppButton from '../../Components/InstallAppButton';
import { Button, Paper, PasswordInput, Select, Stack, Text, Title } from '@mantine/core';

export default function Login({ users }) {
    const { data, setData, post, processing, errors } = useForm({ user_id: '', password: '' });

    return <Paper maw={420} mx="auto" mt="20vh" p="xl" shadow="sm" radius="md"><Title order={2}>Учёт</Title><Text c="dimmed" mb="lg">Войдите в систему</Text><form onSubmit={(e) => { e.preventDefault(); post('/login'); }}><Stack><Select label="Пользователь" placeholder="Выберите пользователя" data={users.map((user) => ({ value: String(user.id), label: user.name }))} value={data.user_id || null} error={errors.user_id} onChange={(value) => setData('user_id', value ?? '')} searchable /><PasswordInput label="Пароль" value={data.password} error={errors.password} onChange={(e) => setData('password', e.currentTarget.value)} /><Button type="submit" loading={processing}>Войти</Button></Stack></form><div style={{ marginTop: 16 }}><InstallAppButton /></div></Paper>;
}
