<?php
/**
 * GET /api/retorno.php  (back_urls do Checkout Pro)
 * O Mercado Pago devolve o comprador para cá com payment_id, status etc.
 * NUNCA confiamos nesses parâmetros: o status é consultado na API.
 */
declare(strict_types=1);
require __DIR__ . '/_mp.php';

$paymentId = (string) ($_GET['payment_id'] ?? $_GET['collection_id'] ?? '');
$returnedRef = (string) ($_GET['external_reference'] ?? '');

$payment = ($paymentId !== '' && $paymentId !== 'null') ? mp_get_payment($paymentId) : null;

// O pagamento precisa pertencer a esta integração (referência gerada no checkout.php).
if ($payment !== null) {
    $ref = (string) ($payment['external_reference'] ?? '');
    if (strncmp($ref, 'ccf-', 4) !== 0 || ($returnedRef !== '' && !hash_equals($ref, $returnedRef))) {
        $payment = null;
    }
}

$status = $payment['status'] ?? null;
$retry = '<form action="checkout.php" method="POST"><button class="btn btn-primary" type="submit">Tentar pagar novamente</button></form>';

switch ($status) {
    case 'approved':
        mp_render_page(
            'Pagamento aprovado',
            'Pagamento aprovado! 🎉',
            '<p>Sua inscrição na <strong>Formação Cabeleireiro Científico Formulador</strong> foi confirmada.</p>'
                . '<p>Nº do pagamento: <strong>' . mp_e((string) $payment['id']) . '</strong></p>'
                . '<p>Em breve entraremos em contato com os próximos passos.</p>',
            mp_whatsapp_button('Olá! Acabei de pagar a formação CCF. Pagamento nº ' . $payment['id'])
        );
        break;

    case 'pending':
    case 'in_process':
    case 'authorized':
        mp_render_page(
            'Pagamento em processamento',
            'Pagamento em processamento ⏳',
            '<p>Recebemos seu pedido. Se você escolheu <strong>Pix</strong> ou <strong>boleto</strong>, conclua o pagamento para garantir a vaga.</p>'
                . (!empty($payment['date_of_expiration'])
                    ? '<p>Pague até <strong>' . mp_e((new DateTimeImmutable((string) $payment['date_of_expiration']))
                        ->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y')) . '</strong>.</p>'
                    : '')
                . '<p>Assim que o Mercado Pago confirmar, você recebe a confirmação por e-mail.</p>'
                . '<p>Nº do pagamento: <strong>' . mp_e((string) $payment['id']) . '</strong></p>',
            mp_whatsapp_button('Olá! Fiz o pagamento da formação CCF e está em processamento. Pagamento nº ' . $payment['id'])
        );
        break;

    default:
        mp_render_page(
            'Pagamento não concluído',
            'Pagamento não concluído',
            '<p>O pagamento não foi aprovado ou foi cancelado. Nenhum valor foi cobrado.</p>'
                . '<p>Você pode tentar novamente com outro meio de pagamento (Pix, cartão ou boleto).</p>',
            $retry . mp_whatsapp_button('Olá! Tive problema para pagar a formação CCF pelo site.')
        );
}
