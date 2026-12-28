<?php
/**
 * POST /api/checkout.php  (formulário de /inscricao/)
 * Valida os dados do comprador, registra a inscrição e cria uma preferência
 * do Checkout Pro travada na forma escolhida (Pix ou cartão), redirecionando
 * para o Mercado Pago (init_point). Turma e preço vêm SOMENTE de turmas.json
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

function checkout_error(string $message): void
{
    http_response_code(422);
    mp_render_page(
        'Confira seus dados',
        'Confira seus dados',
        '<p>' . mp_e($message) . '</p>',
        '<a class="btn btn-primary" href="javascript:history.back()">Voltar e corrigir</a>'
    );
    exit;
}

$in = static fn (string $key): string => trim((string) ($_POST[$key] ?? ''));

// ── Turma e forma de pagamento ──────────────────────────────────────────────
$turma = mp_turma($in('turma'));
if ($turma === null) {
    checkout_error('Esta turma não está mais disponível. Volte e escolha outra turma.');
}
$vagas = mp_turma_vagas_restantes($turma);
if ($vagas !== null && $vagas <= 0) {
    checkout_error('As vagas desta turma esgotaram. Fale com a gente pelo WhatsApp para entrar na lista de espera.');
}

$metodo = $in('metodo');
if (!in_array($metodo, ['pix', 'cartao'], true)) {
    checkout_error('Escolha pagar no Pix ou no cartão.');
}
$price = (float) ($metodo === 'pix' ? ($turma['preco_pix'] ?? 0) : ($turma['preco_cartao'] ?? 0));
if ($price <= 0) {
    mp_log('Turma sem preço configurado', ['turma' => $turma['id'], 'metodo' => $metodo]);
    checkout_error('Esta forma de pagamento não está disponível para a turma.');
}

// ── Dados do comprador ──────────────────────────────────────────────────────
$nome = preg_replace('/\s+/u', ' ', $in('nome'));
$email = strtolower($in('email'));
$telefone = preg_replace('/\D/', '', $in('telefone'));
$cpf = preg_replace('/\D/', '', $in('cpf'));
$instagram = ltrim($in('instagram'), '@');
$cep = preg_replace('/\D/', '', $in('cep'));
$numero = $in('numero');
$rua = $in('rua');
$bairro = $in('bairro');
$cidade = $in('cidade');
$uf = strtoupper($in('uf'));

$partes = explode(' ', (string) $nome, 2);
if (mb_strlen((string) $nome) < 5 || count($partes) < 2) {
    checkout_error('Informe seu nome completo (nome e sobrenome).');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    checkout_error('Informe um e-mail válido.');
}
if (strlen((string) $telefone) < 10 || strlen((string) $telefone) > 11) {
    checkout_error('Informe o telefone com DDD.');
}
if (!mp_valid_cpf((string) $cpf)) {
    checkout_error('CPF inválido. Confira os números.');
}
if (strlen((string) $cep) !== 8 || $numero === '') {
    checkout_error('Informe o CEP e o número do endereço.');
}
if (($_POST['aceite'] ?? '') !== 'sim') {
    checkout_error('É preciso aceitar os termos e a política de privacidade.');
}
if ($instagram !== '' && !preg_match('/^[A-Za-z0-9._]{1,30}$/', $instagram)) {
    $instagram = '';
}

// ── Registro da inscrição (fora da pasta pública) ───────────────────────────
$externalReference = 'ccf-' . $turma['id'] . '-' . bin2hex(random_bytes(6));
$descricaoTurma = trim(($turma['cidade'] ?? '') . ' · ' . ($turma['datas'] ?? ''), ' ·');

$inscricao = [
    'external_reference' => $externalReference,
    'turma_id'           => $turma['id'],
    'turma'              => $descricaoTurma,
    'metodo'             => $metodo,
    'valor'              => round($price, 2),
    'nome'               => $nome,
    'email'              => $email,
    'telefone'           => $telefone,
    'cpf'                => $cpf,
    'instagram'          => $instagram,
    'endereco'           => compact('cep', 'rua', 'numero', 'bairro', 'cidade', 'uf'),
    'status'             => 'iniciada',
    'criada_em'          => gmdate('c'),
];
@file_put_contents(
    mp_inscricao_path($externalReference),
    json_encode($inscricao, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    LOCK_EX
);

// ── Preferência do Checkout Pro ─────────────────────────────────────────────
$expirationDays = max(3, (int) ($config['payment_expiration_days'] ?? 3));
$paymentExpiresAt = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))
    ->modify("+{$expirationDays} days")
    ->setTime(23, 59, 59);

// Nada pode ser pago depois que a venda da turma encerra. O Mercado Pago exige
// pelo menos 30 minutos de prazo no Pix, por isso o piso de 35 minutos.
$turmaEncerraEm = mp_turma_encerra_em($turma);
$paymentExpiresAt = max(
    min($paymentExpiresAt, $turmaEncerraEm),
    new DateTimeImmutable('+35 minutes', new DateTimeZone('America/Sao_Paulo'))
);

// Trava a forma de pagamento escolhida (o preço depende dela).
// Obs.: o Mercado Pago não permite excluir "account_money" (saldo em conta).
$excluded = $metodo === 'pix'
    ? ['credit_card', 'debit_card', 'prepaid_card', 'ticket', 'atm', 'digital_currency']
    : ['bank_transfer', 'ticket', 'atm'];

$preference = [
    'items' => [[
        'id'          => (string) $turma['id'],
        'title'       => mb_substr(($turma['titulo'] ?? 'Curso Cabeleireiro Científico Formulador') . ' — ' . $descricaoTurma, 0, 250),
        'description' => mb_substr(($turma['modalidade'] ?? 'Curso') . ' · ' . ($turma['local'] ?? ''), 0, 250),
        'category_id' => 'learnings',
        'quantity'    => 1,
        'unit_price'  => round($price, 2),
        'currency_id' => 'BRL',
    ]],
    'payer' => [
        'name'           => $partes[0],
        'surname'        => $partes[1],
        'email'          => $email,
        'phone'          => ['area_code' => substr((string) $telefone, 0, 2), 'number' => substr((string) $telefone, 2)],
        'identification' => ['type' => 'CPF', 'number' => $cpf],
        'address'        => ['zip_code' => $cep, 'street_name' => mb_substr($rua, 0, 100), 'street_number' => mb_substr($numero, 0, 20)],
    ],
    'back_urls' => [
        'success' => $siteUrl . '/api/retorno.php',
        'pending' => $siteUrl . '/api/retorno.php',
        'failure' => $siteUrl . '/api/retorno.php',
    ],
    'notification_url'     => $siteUrl . '/api/webhook.php?source_news=webhooks',
    'external_reference'   => $externalReference,
    'date_of_expiration'   => $paymentExpiresAt->format('Y-m-d\TH:i:s.vP'),
    'expires'              => true,
    'expiration_date_to'   => $turmaEncerraEm->format('Y-m-d\TH:i:s.vP'),
    'statement_descriptor' => (string) ($config['statement_descriptor'] ?? 'CCFORMULADOR'),
    'payment_methods'      => [
        'excluded_payment_types' => array_map(static fn ($id) => ['id' => $id], $excluded),
        'installments'           => $metodo === 'pix' ? 1 : max(1, min(12, (int) ($turma['max_parcelas'] ?? 12))),
    ],
    'metadata' => ['turma_id' => $turma['id'], 'metodo' => $metodo],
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
        '<a class="btn btn-primary" href="javascript:history.back()">Tentar novamente</a>'
            . mp_whatsapp_button('Olá! Tentei me inscrever no curso CCF (' . $descricaoTurma . ') pelo site e não consegui pagar.')
    );
    exit;
}

mp_log('Preferência criada', ['ref' => $externalReference, 'turma' => $turma['id'], 'metodo' => $metodo, 'preference_id' => $result['body']['id'] ?? null]);

// Sempre init_point: o Mercado Pago não tem mais ambiente sandbox separado.
header('Cache-Control: no-store');
header('Location: ' . $initPoint, true, 303);
exit;
