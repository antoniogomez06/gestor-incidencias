<?php

// Un ERPNext de mentira: contesta con el mismo formato que el de verdad y pagina igual.
declare(strict_types=1);

header('Content-Type: application/json');
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'token clave:secreto') {
    http_response_code(401);
    exit('{"exc_type": "AuthenticationError"}');
}
if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/api/resource/Customer') {
    http_response_code(404);
    exit('{}');
}
$customers = array_map(static fn (int $n): array => [
    'name' => "CLI-$n",
    'customer_name' => "Cliente $n",
    'tax_id' => $n === 2 ? '' : "B$n",
    'email_id' => null,
    'mobile_no' => null,
], range(1, 5));
echo json_encode(['data' => array_slice($customers, (int) $_GET['limit_start'], (int) $_GET['limit_page_length'])]);
