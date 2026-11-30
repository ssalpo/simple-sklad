<?php

return [
    'permissions' => [
        'products' => 'Номенклатура',
        'products.manage' => 'Удаление и архивирование товаров',
        'clients' => 'Клиенты',
        'orders' => 'Продажи',
        'orders.all' => 'Просмотр чужих продаж и долгов',
        'stock' => 'Склад',
        'debts' => 'Долги',
        'debts.pay-own' => 'Погашение долга по своим заявкам',
        'reports' => 'Прибыль',
    ],
    'permission_renames' => [],

    'roles' => [
        'administrator' => 'Администратор',
        'manager' => 'Менеджер',
        'warehouse' => 'Кладовщик',
        'applicant' => 'Заявщик',
    ],
];
