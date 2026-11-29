<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => ['http://localhost:3000', env('FRONTEND_URL', 'https://sgth.gad.gob.ec')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // El certificado laboral sale como PDF en el cuerpo, así que su código de
    // verificación viaja en una cabecera. Sin exponerla, el navegador no la
    // deja leer y Talento Humano no puede ver el código sin abrir el PDF.
    //
    // `Content-Disposition` va por prevención: los controladores que entregan
    // un PDF mandan en ella el nombre del archivo, construido donde se sabe
    // qué documento es —una constancia de autoridad no es una acción de
    // personal, y un acto anulado lleva su sufijo—.
    //
    // Hoy el frontend la lee igual, porque Next hace proxy de /api/v1 y el
    // navegador lo ve como mismo origen; esto es para el día en que el API se
    // sirva desde otro origen, donde sin exponerla la cabecera se esconde y
    // el nombre se perdería (hallazgo N1).
    'exposed_headers' => ['X-Codigo-Certificado', 'X-Envio-Certificado', 'Content-Disposition'],

    'max_age' => 0,

    'supports_credentials' => false,

];
