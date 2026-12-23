<?php

return [
    'validation' => 'The given data was invalid.',
    'validation_row' => 'row :number',
    'busy' => 'The system is busy, please try again.',
    'server' => 'Something went wrong. Please try again later.',
    // Trang lỗi 500 (resources/views/errors/500.blade.php).
    'page' => [
        'title' => 'Something went wrong',
        'message' => 'We are sorry for the inconvenience. Please try again in a few minutes. If you have just placed an order, check your email or look up the order before ordering again.',
        'reference' => 'Error code to send to the store: :id',
        'retry' => 'Try again',
        'home' => 'Back to home',
    ],
    'http' => [
        400 => 'Bad request.',
        401 => 'Authentication required.',
        403 => 'You are not allowed to perform this action.',
        404 => 'Not found.',
        405 => 'Method not allowed.',
        409 => 'Conflict, please try again.',
        413 => 'The request is too large.',
        415 => 'Unsupported media type.',
        419 => 'Your session has expired. Reload the page and try again.',
        429 => 'Too many requests, please try again later.',
        503 => 'Service unavailable, please come back later.',
    ],
];
