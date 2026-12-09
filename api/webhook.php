<?php
/**
 * POST /api/webhook.php  (Webhooks do Mercado Pago)
 * 1. Valida a assinatura x-signature (HMAC-SHA256) ANTES de tudo.
 * 2. Responde 200 imediatamente.
 * 3. Consulta o pagamento na API, registra a mudança de status e,
 *    se aprovado, avisa por e-mail (notify_email no mp-config.php).
 */
declare(strict_types=1);
require __DIR__ . '/_mp.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}

$config = mp_config();
$secret = (string) ($config['webhook_secret'] ?? '');
if ($secret === '') {
    error_log('[mercadopago] webhook_secret ausente no mp-config.php');
    http_response_code(500);
    exit;
}

// O PHP troca "." por "_" em $_GET, então lemos "data.id" da query string crua.
$query = [];
foreach (explode('&', (string) ($_SERVER['QUERY_STRING'] ?? '')) as $pair) {
    if ($pair === '') {
        continue;
    }
    [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
    $query[urldecode($k)] = urldecode($v);
}

$body = json_decode((string) file_get_contents('php://input'), true);
$body = is_array($body) ? $body : [];

$dataId = (string) ($query['data.id'] ?? ($body['data']['id'] ?? ''));
$type = (string) ($query['type'] ?? ($body['type'] ?? ''));
$requestId = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');

$ts = '';
$v1 = '';
foreach (explode(',', (string) ($_SERVER['HTTP_X_SIGNATURE'] ?? '')) as $part) {
    [$k, $v] = array_pad(array_map('trim', explode('=', $part, 2)), 2, '');
    if ($k === 'ts') {
        $ts = $v;
    } elseif ($k === 'v1') {
        $v1 = $v;
    }
}

if ($dataId === '' || $requestId === '' || $ts === '' || $v1 === '') {
    http_response_code(400);
    exit;
}

// Manifesto oficial: id:{data.id};request-id:{x-request-id};ts:{ts};
// (data.id alfanumérico deve ir em minúsculas)
$manifest = 'id:' . strtolower($dataId) . ';request-id:' . $requestId . ';ts:' . $ts . ';';
$expected = hash_hmac('sha256', $manifest, $secret);

if (!hash_equals($expected, strtolower($v1))) {
    mp_log('Webhook com assinatura inválida', ['type' => $type, 'data_id' => $dataId]);
    http_response_code(401);
    exit;
}

// Responde 200 já; o processamento continua depois.
http_response_code(200);
header('Content-Type: text/plain');
header('Content-Length: 0');
header('Connection: close');
if (function_exists('litespeed_finish_request')) {
    litespeed_finish_request();
} elseif (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    @ob_end_flush();
    flush();
}
ignore_user_abort(true);

if ($type !== 'payment') {
    mp_log('Webhook ignorado', ['type' => $type, 'data_id' => $dataId]);
    exit;
}

$payment = mp_get_payment($dataId);
if ($payment === null) {
    mp_log('Pagamento não encontrado na API', ['data_id' => $dataId]);
    exit;
}

$ref = (string) ($payment['external_reference'] ?? '');
if (strncmp($ref, 'ccf-', 4) !== 0) {
    mp_log('Pagamento de outra origem ignorado', ['payment_id' => $payment['id']]);
    exit;
}

$status = (string) ($payment['status'] ?? '');

// Idempotência: o mesmo aviso pode chegar várias vezes; só agimos quando o status muda.
$stateFile = mp_data_dir('pagamentos') . '/' . preg_replace('/\D/', '', (string) $payment['id']) . '.json';
$fh = fopen($stateFile, 'c+');
if ($fh === false) {
    mp_log('Não foi possível gravar o estado do pagamento', ['payment_id' => $payment['id']]);
    exit;
}
flock($fh, LOCK_EX);
$previous = json_decode((string) stream_get_contents($fh), true);
$previousStatus = is_array($previous) ? (string) ($previous['status'] ?? '') : '';

if ($previousStatus === $status) {
    flock($fh, LOCK_UN);
    fclose($fh);
    exit;
}

$payer = $payment['payer'] ?? [];
$record = [
    'payment_id'         => $payment['id'],
    'status'             => $status,
    'status_detail'      => $payment['status_detail'] ?? null,
    'external_reference' => $ref,
    'amount'             => $payment['transaction_amount'] ?? null,
    'installments'       => $payment['installments'] ?? null,
    'payment_method'     => $payment['payment_method_id'] ?? null,
    'payer_email'        => $payer['email'] ?? null,
    'payer_name'         => trim(($payer['first_name'] ?? '') . ' ' . ($payer['last_name'] ?? '')) ?: null,
    'date_approved'      => $payment['date_approved'] ?? null,
    'updated_at'         => gmdate('c'),
];

ftruncate($fh, 0);
rewind($fh);
fwrite($fh, json_encode($record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

// Atualiza a inscrição (dados do formulário) com o status do pagamento.
$inscricao = null;
$inscricaoFile = mp_inscricao_path($ref);
if (is_file($inscricaoFile) && ($ih = fopen($inscricaoFile, 'c+')) !== false) {
    flock($ih, LOCK_EX);
    $inscricao = json_decode((string) stream_get_contents($ih), true);
    if (is_array($inscricao)) {
        $inscricao['status'] = $status;
        $inscricao['payment_id'] = $payment['id'];
        $inscricao['valor_pago'] = $record['amount'];
        $inscricao['atualizada_em'] = gmdate('c');
        ftruncate($ih, 0);
        rewind($ih);
        fwrite($ih, json_encode($inscricao, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($ih);
    }
    flock($ih, LOCK_UN);
    fclose($ih);
}

mp_log('Status do pagamento atualizado', ['payment_id' => $payment['id'], 'from' => $previousStatus, 'to' => $status]);

$notify = (string) ($config['notify_email'] ?? '');
if ($status === 'approved' && filter_var($notify, FILTER_VALIDATE_EMAIL)) {
    $host = parse_url($config['site_url'], PHP_URL_HOST) ?: 'localhost';
    $host = preg_replace('/^www\./i', '', $host);
    $subject = '=?UTF-8?B?' . base64_encode('Nova inscrição paga — Formação CCF') . '?=';
    $lines = [
        'Pagamento aprovado no Mercado Pago.',
        '',
        'Pagamento nº: ' . $record['payment_id'],
        'Valor: R$ ' . number_format((float) $record['amount'], 2, ',', '.'),
        'Parcelas: ' . ($record['installments'] ?? 1),
        'Meio: ' . ($record['payment_method'] ?? '-'),
        'Comprador: ' . ($record['payer_name'] ?? '-'),
        'E-mail do comprador: ' . ($record['payer_email'] ?? '-'),
        'Referência: ' . $ref,
    ];
    if (is_array($inscricao)) {
        array_push(
            $lines,
            '',
            'Turma: ' . ($inscricao['turma'] ?? '-'),
            'Nome: ' . ($inscricao['nome'] ?? '-'),
            'E-mail: ' . ($inscricao['email'] ?? '-'),
            'Telefone: ' . ($inscricao['telefone'] ?? '-'),
            'CPF: ' . ($inscricao['cpf'] ?? '-'),
            'Instagram: ' . (($inscricao['instagram'] ?? '') !== '' ? '@' . $inscricao['instagram'] : '-'),
            'CEP / nº: ' . ($inscricao['endereco']['cep'] ?? '-') . ' / ' . ($inscricao['endereco']['numero'] ?? '-')
        );
    }
    @mail(
        $notify,
        $subject,
        implode("\r\n", $lines),
        "From: Site CCF <no-reply@{$host}>\r\nContent-Type: text/plain; charset=UTF-8"
    );
}
