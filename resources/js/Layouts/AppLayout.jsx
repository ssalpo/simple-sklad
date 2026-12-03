import { Link, router, usePage } from '@inertiajs/react';
import { ActionIcon, Indicator, AppShell, Burger, Button, Group, NavLink, ScrollArea, Text, Title } from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import InstallAppButton from '../Components/InstallAppButton';

const links = [
    ['/', 'Обзор', 'dashboard', null], ['/orders', 'Продажи', 'cart', 'orders'], ['/orders/history', 'История продаж', 'history', 'orders'], ['/stock-movements', 'Склад', 'warehouse', 'stock'],
    ['/product-batches', 'Партии и сроки', 'history', 'stock'], ['/products', 'Номенклатура', 'package', 'products'], ['/clients', 'Клиенты', 'users', 'clients'], ['/debt-payments', 'Долги', 'wallet', 'debts'], ['/reports/profit', 'Прибыль', 'chart', 'reports'],
];

const iconPaths = {
    dashboard: <><rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" /><rect x="3" y="14" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" /></>,
    cart: <><circle cx="9" cy="20" r="1" /><circle cx="19" cy="20" r="1" /><path d="M2 3h2l2.4 11.4A2 2 0 0 0 8.4 16h9.8a2 2 0 0 0 2-1.6L22 7H5" /></>,
    history: <><path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5M12 7v5l3 2" /></>,
    warehouse: <><path d="M3 21V8l9-5 9 5v13M2 21h20M7 21v-9h10v9M7 16h10" /></>,
    package: <><path d="m12 3 9 5-9 5-9-5 9-5ZM3 8v8l9 5 9-5V8M12 13v8M7.5 5.5l9 5" /></>,
    users: <><circle cx="9" cy="8" r="3" /><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M17 14a5 5 0 0 1 4 5v1" /></>,
    wallet: <><path d="M20 8V6a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h13a2 2 0 0 0 2-2v-2M3 7a2 2 0 0 0 2 2h16v7h-5a3.5 3.5 0 0 1 0-7" /><path d="M16 12.5h.01" /></>,
    chart: <><path d="M3 3v18h18M7 16l4-4 3 3 6-7M16 8h4v4" /></>,
};

function NavigationIcon({ name }) {
    return <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">{iconPaths[name]}</svg>;
}

export default function AppLayout({ children, title }) {
    const [opened, { toggle, close }] = useDisclosure();
    const { auth, expirySummary } = usePage().props;
    const path = usePage().url.split('?')[0];
    const isActive = (href) => {
        if (href === '/') return path === '/';
        if (href === '/orders') return path === '/orders';
        if (href === '/orders/history') return path === href || /^\/orders\/[^/]+/.test(path);
        if (href === '/debt-payments') return path === href || path === '/paid-debts' || path.startsWith('/debts/');
        return path === href || path.startsWith(`${href}/`);
    };
    const navigation = <>{links.filter(([, , , permission]) => auth.user?.is_admin || permission === null || auth.user?.permissions?.includes(permission)).map(([href, label, icon]) => <NavLink key={href} href={href} component={Link} onClick={close} label={label} leftSection={<NavigationIcon name={icon} />} active={isActive(href)} variant="light" />)}</>;

    return <AppShell header={{ height: 62 }} navbar={{ width: 248, breakpoint: 'sm', collapsed: { mobile: !opened } }} padding="md">
        <AppShell.Header><Group h="100%" px="md" justify="space-between" wrap="nowrap" gap="xs"><Group wrap="nowrap" gap="xs"><Burger aria-label={opened ? "Закрыть меню" : "Открыть меню"} aria-expanded={opened} opened={opened} onClick={toggle} hiddenFrom="sm" size="sm" /><Title order={3}>Учёт</Title><Text c="dimmed" visibleFrom="sm">{title}</Text></Group><Group gap="xs" wrap="nowrap">{expirySummary && <Indicator label={expirySummary.total} size={16} color={expirySummary.expired ? 'red' : 'orange'} disabled={expirySummary.total === 0}><ActionIcon component={Link} href="/product-batches?status=attention" variant="light" color={expirySummary.expired ? 'red' : 'orange'} size="lg" aria-label={`Сроки годности: ${expirySummary.total} партий требуют внимания`} title="Сроки годности"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg></ActionIcon></Indicator>}<InstallAppButton iconOnly /><Text size="sm" visibleFrom="sm">{auth.user?.name}</Text><Button variant="subtle" color="gray" size="xs" onClick={() => router.post('/logout')}>Выйти</Button></Group></Group></AppShell.Header>
        <AppShell.Navbar p="md"><AppShell.Section><Title order={5} c="dimmed" tt="uppercase" size="xs" mb="sm">Рабочее место</Title></AppShell.Section><AppShell.Section component={ScrollArea} grow>{navigation}</AppShell.Section><AppShell.Section>{auth.user?.is_admin && <NavLink href="/roles" component={Link} onClick={close} label="Роли и права" leftSection={<NavigationIcon name="users" />} active={isActive('/roles')} variant="light" />}{auth.user?.is_admin && <NavLink href="/users" component={Link} onClick={close} label="Пользователи" leftSection={<NavigationIcon name="users" />} active={isActive('/users')} variant="light" />}{auth.user?.is_admin && <NavLink href="/activity-log" component={Link} onClick={close} label="Журнал действий" leftSection={<NavigationIcon name="history" />} active={isActive('/activity-log')} variant="light" />}<Text size="xs" c="dimmed" mt="sm" px="md">Роль: {auth.user?.roles?.map(role => ({ administrator: 'Администратор', manager: 'Менеджер', warehouse: 'Кладовщик', applicant: 'Заявщик' })[role] || role).join(', ')}</Text></AppShell.Section></AppShell.Navbar>
        <AppShell.Main>{children}</AppShell.Main>
    </AppShell>;
}
