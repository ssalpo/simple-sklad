import { router, useForm, usePage } from '@inertiajs/react';
import { Badge, Box, Button, Card, Checkbox, Group, Modal, Pagination, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';

function RoleForm({ role, permissions, roleLabels, onClose }) {
    const { data, setData, post, put, errors, processing } = useForm({ name: role?.name || '', permissions: role?.permissions.map(item => item.name) || [] });
    const submit = event => {
        event.preventDefault();
        const options = { onSuccess: onClose, preserveScroll: true };
        role ? put(`/roles/${role.id}`, options) : post('/roles', options);
    };
    return <form onSubmit={submit}><Stack>
        <TextInput label="Название роли" required disabled={Boolean(role && roleLabels[role.name])} value={data.name} error={errors.name} onChange={event => setData('name', event.currentTarget.value)} />
        <Checkbox.Group label="Разрешения" value={data.permissions} onChange={value => setData('permissions', value)} error={errors.permissions || errors['permissions.0']}><SimpleGrid cols={{ base: 1, xs: 2 }} mt="xs">{Object.entries(permissions).map(([value, label]) => <Checkbox key={value} value={value} label={label} />)}</SimpleGrid></Checkbox.Group>
        <Group justify="flex-end"><Button variant="subtle" onClick={onClose}>Отмена</Button><Button type="submit" loading={processing}>Сохранить</Button></Group>
    </Stack></form>;
}

export default function Index({ roles, filters, permissions, roleLabels }) {
    const [search, setSearch] = useState(filters.search || '');
    const [filtersOpen, setFiltersOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [opened, setOpened] = useState(false);
    const { errors } = usePage().props;
    const visit = query => router.get('/roles', query, { preserveState: true, preserveScroll: true, replace: true });
    const edit = role => { setEditing(role); setOpened(true); };
    const actions = role => role.name === 'administrator' ? <Text size="xs" c="dimmed">Полный доступ</Text> : <Group gap="xs"><Button size="xs" variant="light" onClick={() => edit(role)}>Изменить</Button>{!roleLabels[role.name] && <Button size="xs" color="red" variant="subtle" disabled={role.users_count > 0} onClick={() => { if (window.confirm(`Удалить роль «${role.name}»?`)) router.delete(`/roles/${role.id}`, { preserveScroll: true }); }}>Удалить</Button>}</Group>;
    return <AppLayout title="Роли и права"><Stack gap="lg">
        <Group justify="space-between"><div><Title order={2}>Роли и права</Title><Text c="dimmed">Найдено ролей: {roles.total}</Text></div><Button onClick={() => edit(null)}>Добавить роль</Button></Group>
        {errors.role && <Text c="red">{errors.role}</Text>}
        <Card withBorder><Group hiddenFrom="sm" justify="space-between"><Button variant="light" aria-expanded={filtersOpen} aria-controls="role-filters" onClick={() => setFiltersOpen(!filtersOpen)}>{filtersOpen ? 'Скрыть фильтры' : 'Фильтры'}{filters.search ? ' (1)' : ''}</Button><Text size="sm">Найдено: {roles.total}</Text></Group>{filters.search && <Badge mt="sm" variant="light">Поиск: {filters.search}</Badge>}<Box id="role-filters" display={{ base: filtersOpen ? 'block' : 'none', sm: 'block' }} mt="sm"><form onSubmit={event => { event.preventDefault(); visit({ search }); }}><Group align="end"><TextInput label="Название роли" value={search} onChange={event => setSearch(event.currentTarget.value)} /><Button type="submit">Применить</Button><Button variant="subtle" onClick={() => { setSearch(''); visit({}); }}>Сбросить</Button></Group></form></Box></Card>
        <Stack hiddenFrom="md">{roles.data.map(role => <Card key={role.id} withBorder><Stack gap="xs"><Text fw={600}>{roleLabels[role.name] || role.name}</Text><Text size="sm">Пользователей: {role.users_count}</Text><Text size="sm">{role.name === 'administrator' ? 'Все разрешения' : role.permissions.map(item => permissions[item.name] || item.name).join(', ') || 'Нет разрешений'}</Text>{actions(role)}</Stack></Card>)}</Stack>
        <Card withBorder visibleFrom="md"><Table><Table.Thead><Table.Tr><Table.Th>Роль</Table.Th><Table.Th>Разрешения</Table.Th><Table.Th>Пользователей</Table.Th><Table.Th /></Table.Tr></Table.Thead><Table.Tbody>{roles.data.map(role => <Table.Tr key={role.id}><Table.Td>{roleLabels[role.name] || role.name}</Table.Td><Table.Td>{role.name === 'administrator' ? 'Все разрешения' : role.permissions.map(item => permissions[item.name] || item.name).join(', ') || 'Нет разрешений'}</Table.Td><Table.Td>{role.users_count}</Table.Td><Table.Td>{actions(role)}</Table.Td></Table.Tr>)}</Table.Tbody></Table></Card>
        {!roles.data.length && <Text c="dimmed" ta="center">Роли не найдены.</Text>}
        {roles.last_page > 1 && <Group justify="center"><Pagination total={roles.last_page} value={roles.current_page} onChange={page => visit({ ...filters, page })} /></Group>}
        <Modal opened={opened} onClose={() => setOpened(false)} title={editing ? 'Изменить роль' : 'Новая роль'}>{opened && <RoleForm key={editing?.id || 'new'} role={editing} permissions={permissions} roleLabels={roleLabels} onClose={() => setOpened(false)} />}</Modal>
    </Stack></AppLayout>;
}
