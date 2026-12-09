<?php

return [
    'secret_key' => $_ENV['PAYSTACK_SECRET_KEY'] ?? '',
    'public_key' => $_ENV['PAYSTACK_PUBLIC_KEY'] ?? '',
];