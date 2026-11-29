import { Badge } from '@mantine/core';

const statuses = {
    completed: { label: 'Продана', color: 'green' },
    partially_returned: { label: 'Частичный возврат', color: 'orange' },
    returned: { label: 'Возвращена', color: 'gray' },
    cancelled: { label: 'Отменена', color: 'red' },
};

export default function OrderStatus({ status }) {
    const current = statuses[status] || { label: status, color: 'gray' };

    return <Badge color={current.color} variant="light">{current.label}</Badge>;
}
