<?php
/**
 * POST /api/checkout.php
 * Cria uma preferência do Checkout Pro e redireciona o comprador para o
 * Mercado Pago (init_point). Produto e preço vêm SOMENTE do mp-config.php
 * no servidor — nada enviado pelo navegador altera o valor cobrado.
 */
declare(strict_types=1);
require __DIR__ . '/_mp.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$config = mp_config();
$siteUrl = $config['site_url'];

// Aceita apenas envios vindos do próprio site (quando o navegador informa a origem).
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strcasecmp(rtrim($origin, '/'), $siteUrl) !== 0
    && strcasecmp(rtrim($origin, '/'), preg_replace('#^(https?://)#i', '$1www.', $siteUrl)) !== 0) {
    http_response_code(403);
    exit;
}

$product = $config['product'];
$externalReference = 'ccf-' . bin2hex(random_bytes(8));

// Prazo para pagar com boleto/Pix (o Mercado Pago recomenda no mínimo 3 dias).
$expirationDays = max(3, (int) ($config['payment_expiration_days'] ?? 3));
$paymentExpiresAt = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))
    ->modify("+{$expirationDays} days")
    ->setTime(23, 59, 59);

$preference = [
    'items' => [[
        'id'          => (string) ($product['id'] ?? 'formacao-ccf'),
        'title'       => (string) $product['title'],
        'description' => (string) ($product['description'] ?? $product['title']),
        'category_id' => 'learnings',
        'quantity'    => 1,
        'unit_price'  => round((float) $product['price'], 2),
        'currency_id' => 'BRL',
    ]],
    'back_urls' => [
        'success' => $siteUrl . '/api/retorno.php',
        'pending' => $siteUrl . '/api/retorno.php',
        'failure' => $siteUrl . '/api/retorno.php',
    ],
    'notification_url'     => $siteUrl . '/api/webhook.php?source_news=webhooks',
    'external_reference'   => $externalReference,
    'date_of_expiration'   => $paymentExpiresAt->format('Y-m-d\TH:i:s.vP'),
    'statement_descriptor' => (string) ($config['statement_descriptor'] ?? 'CCFORMULADOR'),
    'payment_methods'      => [
        'installments' => max(1, min(12, (int) ($product['max_installments'] ?? 12))),
    ],
];

// auto_return só é aceito com URL pública HTTPS (o Mercado Pago rejeita localhost).
if (mp_is_public_https($siteUrl)) {
    $preference['auto_return'] = 'approved';
}

$result = mp_request('POST', '/checkout/preferences', $preference, $externalReference);
$initPoint = $result['body']['init_point'] ?? null;

if ($result['status'] < 200 || $result['status'] >= 300 || !is_string($initPoint)) {
    mp_log('Falha ao criar preferência', [
        'http_status' => $result['status'],
        'error'       => $result['body']['message'] ?? null,
        'ref'         => $externalReference,
    ]);
    http_response_code(502);
    mp_render_page(
        'Pagamento indisponível',
        'Não conseguimos abrir o pagamento agora',
        '<p>Tente novamente em alguns instantes. Se o problema continuar, fale com a gente pelo WhatsApp.</p>',
        '<form action="checkout.php" method="POST"><button class="btn btn-primary" type="submit">Tentar novamente</button></form>'
            . mp_whatsapp_button('Olá! Tentei pagar a formação CCF pelo site e não consegui.')
    );
    exit;
}

mp_log('Preferência criada', ['ref' => $externalReference, 'preference_id' => $result['body']['id'] ?? null]);

// Sempre init_point: o Mercado Pago não tem mais ambiente sandbox separado.
header('Cache-Control: no-store');
header('Location: ' . $initPoint, true, 303);
exit;
