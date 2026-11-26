<?php

/*
|--------------------------------------------------------------------------
| Bases de datos
|--------------------------------------------------------------------------
| Códice IA usa únicamente MongoDB Atlas, mediante el paquete oficial
| mongodb/laravel-mongodb. Las variables MONGO_URI y MONGO_DB son las mismas
| que ya existen en Render (versión legada), por lo que no hay que cambiarlas.
*/

return [

    'default' => env('DB_CONNECTION', 'mongodb'),

    'connections' => [

        'mongodb' => [
            'driver' => 'mongodb',
            'dsn' => env('MONGO_URI', 'mongodb://127.0.0.1:27017'),
            'database' => env('MONGO_DB', 'motorbusqueda'),
            'options' => [
                // Tiempos acotados: si Atlas no responde, fallar rápido con un error claro.
                'serverSelectionTimeoutMS' => (int) env('MONGO_SERVER_SELECTION_TIMEOUT_MS', 8000),
                'connectTimeoutMS' => 8000,
                'appname' => 'codice-ia',
            ],
        ],

    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

];
