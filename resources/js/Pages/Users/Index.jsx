import { router, useForm } from '@inertiajs/react';
import { Badge, Box, Button, Card, Checkbox, Group, Modal, Pagination, PasswordInput, Select, SimpleGrid, Stack, Switch, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';

const labels = { administrator: 'Администратор', manager: 'Менеджер', warehouse: 'Кладовщик', applicant: 'Заявщик' };
const emptyFilters = { search: '', role: '', status: '' };
const roleName = value => labels[value] || value;

function UserForm({ user, onClose, roles, pages }) {
    const { data, setData, post, put, processing, errors } = useForm({ name: user?.name || '', email: user?.email || '', password: '', role: user?.role || 'applicant', is_active: user?.is_active ?? true, page_permissions: user?.page_permissions || [] });
    const submit = event => {
        event.preventDefault();
        const options = { onSuccess: onClose, preserveScroll: true };
        user ? put(`/users/${user.id}`, options) : post('/users', options);
    };
    return <form onSubmit={submit}><Stack>
        <TextInput label="Имя" required value={data.name} error={errors.name} onChange={event => setData('name', event.currentTarget.value)} />
        <TextInput label="Электронная почта" type="email" required value={data.email} error={errors.email} onChange={event => setData('email', event.currentTarget.value)} />
        <PasswordInput label={user ? 'Новый пароль' : 'Пароль'} description={user ? 'Оставьте пустым, чтобы сохранить текущий пароль' : 'Не менее 8 символов'} required={!user} value={data.password} error={errors.password} onChange={event => setData('password', event.currentTarget.value)} />
        <Select label="Роль" required data={roles} value={data.role} error={errors.role} onChange={value => setData('role', value)} />
        <Switch label="Учётная запись активна" checked={data.is_active} error={errors.is_active} onChange={event => setData('is_active', event.currentTarget.checked)} />
        {data.role === 'administrator' ? <Text size="sm" c="dimmed">Администратор имеет доступ ко всем разделам и управлению пользователями.</Text> : <Checkbox.Group label="Доступ к разделам" description="Дополнительные права сверх прав роли" value={data.page_permissions} onChange={value => setData('page_permissions', value)} error={errors.page_permissions || errors['page_permissions.0']}><SimpleGrid cols={{ base: 1, xs: 2 }} mt="xs">{pages.map(page => <Checkbox key={page.value} value={page.value} label={page.label} />)}</SimpleGrid></Checkbox.Group>}
        <Group justify="flex-end"><Button variant="subtle" onClick={onClose}>Отмена</Button><Button type="submit" loading={processing}>Сохранить</Button></Group>
    </Stack></form>;
}

export default function Index({ users, filters, roles: roleNames, permissions }) {
    const roles = roleNames.map(value => ({ value, label: roleName(value) }));
    const pages = Object.entries(permissions).map(([value, label]) => ({ value, label }));
    const [values, setValues] = useState(filters);
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [opened, setOpened] = useState(false);
    const visit = query => router.get('/users', query, { preserveState: true, preserveScroll: true, replace: true });
    const active = [filters.search && `Поиск: ${filters.search}`, filters.role && `Роль: ${roleName(filters.role)}`, filters.status && `Статус: ${filters.status === 'active' ? 'Активен' : 'Отключён'}`].filter(Boolean);
    const edit = user => { setEditing(user); setOpened(true); };
    return <AppLayout title="Пользователи"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>Пользователи</Title><Text c="dimmed">Найдено: {users.total}</Text></div><Button onClick={() => edit(null)}>Добавить пользователя</Button></Group>
        <Card withBorder><Group hiddenFrom="sm" justify="space-between"><Button variant="light" aria-expanded={filtersOpen} aria-controls="user-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}{active.length ? ` (${active.length})` : ''}</Button><Text size="sm">Найдено: {users.total}</Text></Group>
            {active.length > 0 && <Group gap="xs" mt="sm">{active.map(item => <Badge key={item} variant="light">{item}</Badge>)}</Group>}
            <Box id="user-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt="sm"><form onSubmit={event => { event.preventDefault(); visit(values); }}><Stack><SimpleGrid cols={{ base: 1, sm: 3 }}><TextInput label="Имя или почта" value={values.search || ''} onChange={event => setValues({ ...values, search: event.currentTarget.value })} /><Select label="Роль" clearable data={roles} value={values.role || null} onChange={value => setValues({ ...values, role: value || '' })} /><Select label="Статус" clearable data={[{ value: 'active', label: 'Активен' }, { value: 'inactive', label: 'Отключён' }]} value={values.status || null} onChange={value => setValues({ ...values, status: value || '' })} /></SimpleGrid><Group><Button type="submit">Применить</Button><Button variant="subtle" onClick={() => { setValues(emptyFilters); visit(emptyFilters); }}>Сбросить</Button></Group></Stack></form></Box>
        </Card>
        <Stack hiddenFrom="md">{users.data.map(user => <Card key={user.id} withBorder><Stack gap="xs"><Text fw={600}>{user.name}</Text><Text size="sm">{user.email}</Text><Text size="sm">Роль: {roleName(user.role)}</Text><Group><Badge color={user.is_active ? 'green' : 'gray'}>{user.is_active ? 'Активен' : 'Отключён'}</Badge></Group><Button variant="light" size="xs" onClick={() => edit(user)}>Изменить</Button></Stack></Card>)}</Stack>
        <Card withBorder visibleFrom="md"><Table><Table.Thead><Table.Tr><Table.Th>Имя</Table.Th><Table.Th>Почта</Table.Th><Table.Th>Роль</Table.Th><Table.Th>Статус</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{users.data.map(user => <Table.Tr key={user.id}><Table.Td>{user.name}</Table.Td><Table.Td>{user.email}</Table.Td><Table.Td>{roleName(user.role)}</Table.Td><Table.Td><Badge color={user.is_active ? 'green' : 'gray'}>{user.is_active ? 'Активен' : 'Отключён'}</Badge></Table.Td><Table.Td><Button variant="subtle" size="xs" onClick={() => edit(user)}>Изменить</Button></Table.Td></Table.Tr>)}</Table.Tbody></Table></Card>
        {!users.data.length && <Text c="dimmed" ta="center">Пользователи не найдены.</Text>}
        {users.last_page > 1 && <Group justify="center"><Pagination total={users.last_page} value={users.current_page} onChange={page => visit({ ...filters, page })} /></Group>}
        <Modal opened={opened} onClose={() => setOpened(false)} title={editing ? 'Изменить пользователя' : 'Новый пользователь'} fullScreen={false}>{opened && <UserForm key={editing?.id || 'new'} user={editing} roles={roles} pages={pages} onClose={() => setOpened(false)} />}</Modal>
    </Stack></AppLayout>;
}
