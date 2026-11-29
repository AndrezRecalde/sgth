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
    // `Content-Disposition` va por lo mismo: los controladores que entregan un
    // PDF ya mandan en ella el nombre del archivo, construido donde se sabe
    // qué documento es —una constancia de autoridad no es una acción de
    // personal, y un acto anulado lleva su sufijo—. Sin exponerla el navegador
    // la esconde, así que cada pantalla se inventaba un nombre y ese trabajo
    // se perdía (hallazgo N1).
    'exposed_headers' => ['X-Codigo-Certificado', 'X-Envio-Certificado', 'Content-Disposition'],

    'max_age' => 0,

    'supports_credentials' => false,

];
