<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Заявка {{ $order->number }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f3f5; color: #212529; font: 14px Arial, sans-serif; }
        .toolbar { max-width: 900px; margin: 24px auto 0; padding: 20px; background: #fff; border: 1px solid #dee2e6; border-radius: 8px; }
        .toolbar h2 { margin: 0 0 6px; font-size: 18px; }
        .toolbar p { margin: 0 0 16px; color: #666; }
        .controls { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; }
        label { display: grid; gap: 6px; font-weight: bold; }
        input, button { min-height: 40px; padding: 8px 12px; border: 1px solid #adb5bd; border-radius: 5px; font: inherit; }
        button { cursor: pointer; background: #fff; }
        .back-link { display: inline-block; margin-bottom: 16px; color: #1971c2; text-decoration: none; }
        .back-link:hover { text-decoration: underline; }
        .print-button { border-color: #1971c2; background: #1971c2; color: white; font-weight: bold; }
        .document { max-width: 900px; margin: 20px auto; padding: 40px; background: white; box-shadow: 0 2px 12px #00000012; }
        h1 { margin: 0 0 24px; font-size: 24px; }
        .details { line-height: 1.8; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { border: 1px solid #999; padding: 8px; text-align: left; vertical-align: top; }
        th { background: #f3f3f3; }
        .right { text-align: right; }
        .totals { line-height: 1.8; }
        @media (max-width: 600px) { .toolbar { margin: 12px; } .document { margin: 12px; padding: 20px; } th, td { padding: 5px; font-size: 12px; } }
        @media print { body { background: white; } .toolbar { display: none; } .document { max-width: none; margin: 0; padding: 0; box-shadow: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <a class="back-link" href="{{ route('orders.show', $order) }}">← Вернуться к заявке</a>
        <h2>Настройки печати</h2>
        <p>Дата и время изменятся только в этом экземпляре заявки.</p>
        <div class="controls">
            <label for="print-date">Дата <input id="print-date" type="date" value="{{ $order->created_at->format('Y-m-d') }}"></label>
            <label for="print-time">Время <input id="print-time" type="time" value="{{ $order->created_at->format('H:i') }}"></label>
            <button type="button" id="current-time">Текущие дата и время</button>
            <button type="button" id="reset-time">Дата и время заявки</button>
            <button type="button" class="print-button" onclick="window.print()">Печать</button>
        </div>
    </div>
    <main class="document">
        <h1>Заявка № {{ $order->number }}</h1>
        <p class="details">Дата: <span id="document-date">{{ $order->created_at->format('d.m.Y H:i') }}</span><br>Клиент: {{ $order->client->name }}<br>Телефон: {{ $order->client->phone }}</p>
        <table>
            <thead><tr><th>Товар</th><th>Количество</th><th>Цена, сомони</th><th>Сумма, сомони</th></tr></thead>
            <tbody>
                @foreach($order->items as $item)
                    <tr><td>{{ $item->product->name }}</td><td>{{ (float) $item->quantity - (float) $item->returned_quantity }} {{ $item->product->unit }} (возврат: {{ $item->returned_quantity ?? 0 }})</td><td class="right">{{ $item->unit_price }}</td><td class="right">{{ $item->line_total }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <p class="right totals"><strong>Итого: {{ $order->total_amount }} сомони</strong><br>Оплачено: {{ $order->paid_amount }} сомони<br>Долг: {{ $order->debt_amount }} сомони</p>
        <p>Статус: {{ match ($order->status) { 'completed' => 'Продана', 'partially_returned' => 'Частичный возврат', 'returned' => 'Возвращена', 'cancelled' => 'Отменена', default => 'Неизвестен' } }}. К возврату клиенту: {{ $order->refund_due }} сомони</p>
        <p>Выдал: {{ $order->creator->name }}</p>
    </main>
    <script>
        const dateInput = document.getElementById('print-date');
        const timeInput = document.getElementById('print-time');
        const originalDate = dateInput.value;
        const originalTime = timeInput.value;
        const documentDate = document.getElementById('document-date');

        function updateDocumentDate() {
            const date = dateInput.value ? dateInput.value.split('-').reverse().join('.') : 'не указана';
            documentDate.textContent = `${date}${timeInput.value ? ' ' + timeInput.value : ''}`;
        }

        dateInput.addEventListener('input', updateDocumentDate);
        timeInput.addEventListener('input', updateDocumentDate);
        document.getElementById('current-time').addEventListener('click', () => {
            const now = new Date();
            const pad = value => String(value).padStart(2, '0');
            dateInput.value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
            timeInput.value = `${pad(now.getHours())}:${pad(now.getMinutes())}`;
            updateDocumentDate();
        });
        document.getElementById('reset-time').addEventListener('click', () => {
            dateInput.value = originalDate;
            timeInput.value = originalTime;
            updateDocumentDate();
        });
    </script>
</body>
</html>
