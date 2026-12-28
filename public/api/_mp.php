<?php
/**
 * Funções compartilhadas da integração Mercado Pago (Checkout Pro).
 * Este arquivo não é uma página: o .htaccess bloqueia o acesso direto.
 *
 * A configuração (Access Token, segredo do webhook, preço) fica em
 * mp-config.php FORA da pasta pública, ex.:
 *   /home/USUARIO/domains/ccformuladorj.com/mp-config.php
 * (um nível acima de public_html). Modelo: api/mp-config.example.php
 */
declare(strict_types=1);

if (!defined('MP_API_BASE')) {
    define('MP_API_BASE', 'https://api.mercadopago.com');
}

function mp_config(): array
{
    static $config = null;
    if ($config !== null) {
        return $config;
    }

    $path = getenv('MP_CONFIG_PATH') ?: dirname(__DIR__, 2) . '/mp-config.php';
    if (!is_file($path)) {
        mp_fail_config('Arquivo de configuração não encontrado fora da pasta pública.');
    }

    $loaded = require $path;
    if (!is_array($loaded)) {
        mp_fail_config('mp-config.php deve retornar um array.');
    }

    foreach (['access_token', 'site_url'] as $key) {
        if (empty($loaded[$key])) {
            mp_fail_config("Campo obrigatório ausente em mp-config.php: {$key}");
        }
    }

    $loaded['site_url'] = rtrim((string) $loaded['site_url'], '/');
    $loaded['data_dir'] = rtrim((string) ($loaded['data_dir'] ?? (dirname($path) . '/mp-data')), '/');

    return $config = $loaded;
}

function mp_fail_config(string $reason): void
{
    error_log('[mercadopago] Configuração inválida: ' . $reason);
    http_response_code(500);
    exit;
}

/** true quando o site está em HTTPS público (auto_return só funciona assim). */
function mp_is_public_https(string $url): bool
{
    return (bool) preg_match('#^https://#i', $url)
        && !preg_match('#^https://(localhost|127\.0\.0\.1|0\.0\.0\.0)(:|/|$)#i', $url);
}

/**
 * Chamada à API REST do Mercado Pago.
 * @return array{status:int, body:array|null}
 */
function mp_request(string $method, string $path, ?array $body = null, ?string $idempotencyKey = null): array
{
    $config = mp_config();
    $headers = [
        'Authorization: Bearer ' . $config['access_token'],
        'Content-Type: application/json',
        'Accept: application/json',
    ];
    if ($idempotencyKey !== null) {
        $headers[] = 'X-Idempotency-Key: ' . $idempotencyKey;
    }

    $ch = curl_init(MP_API_BASE . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 20,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        error_log('[mercadopago] Falha de rede: ' . $error);
        return ['status' => 0, 'body' => null];
    }

    $decoded = json_decode((string) $raw, true);
    return ['status' => $status, 'body' => is_array($decoded) ? $decoded : null];
}

/** Busca um pagamento pelo ID direto na API (fonte de verdade do status). */
function mp_get_payment(string $paymentId): ?array
{
    if (!preg_match('/^\d{1,20}$/', $paymentId)) {
        return null;
    }
    $res = mp_request('GET', '/v1/payments/' . $paymentId);
    return $res['status'] === 200 ? $res['body'] : null;
}

/** Pasta privada (fora de public_html) para logs e estado dos pagamentos. */
function mp_data_dir(string $sub = ''): string
{
    $dir = mp_config()['data_dir'] . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir;
}

function mp_log(string $message, array $context = []): void
{
    $line = json_encode(
        ['at' => gmdate('c'), 'msg' => $message] + $context,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    @file_put_contents(mp_data_dir() . '/mercadopago.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/**
 * Turmas à venda: lidas de turmas.json na raiz do site (public_html),
 * arquivo editável pelo GitHub. Retorna ['config' => [...], 'turmas' => [id => turma]].
 */
function mp_turmas_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $raw = @file_get_contents(dirname(__DIR__) . '/turmas.json');
    $json = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($json) || !isset($json['turmas']) || !is_array($json['turmas'])) {
        error_log('[mercadopago] turmas.json ausente ou inválido');
        $json = ['turmas' => []];
    }
    $turmas = [];
    foreach ($json['turmas'] as $t) {
        if (!is_array($t) || empty($t['id']) || !preg_match('/^[a-z0-9-]{1,60}$/', (string) $t['id'])) {
            continue;
        }
        $turmas[(string) $t['id']] = $t;
    }
    unset($json['turmas']);
    return $data = ['config' => $json, 'turmas' => $turmas];
}

/**
 * Momento em que a venda da turma fecha ('encerra_em', horário de Brasília),
 * ou null se o campo estiver ausente ou inválido.
 */
function mp_turma_encerra_em(array $turma): ?DateTimeImmutable
{
    $valor = $turma['encerra_em'] ?? null;
    if (!is_string($valor)) {
        return null;
    }
    $data = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $valor, new DateTimeZone('America/Sao_Paulo'));
    // A comparação recusa datas impossíveis (ex.: 31/02), que o PHP "corrigiria" sozinho.
    return ($data !== false && $data->format('Y-m-d H:i') === $valor) ? $data : null;
}

/** Turma à venda: ativa e antes de 'encerra_em'. Sem data válida, não vende. */
function mp_turma_aberta(array $turma, ?DateTimeImmutable $agora = null): bool
{
    if (empty($turma['ativa'])) {
        return false;
    }
    $encerraEm = mp_turma_encerra_em($turma);
    if ($encerraEm === null) {
        error_log('[mercadopago] encerra_em ausente ou inválido na turma ' . ($turma['id'] ?? '?'));
        return false;
    }
    return ($agora ?? new DateTimeImmutable('now')) < $encerraEm;
}

/** Turma à venda pelo id, ou null. */
function mp_turma(string $id): ?array
{
    $t = mp_turmas_data()['turmas'][$id] ?? null;
    return ($t !== null && mp_turma_aberta($t)) ? $t : null;
}

/** Inscrições já pagas (aprovadas) de uma turma. */
function mp_turma_aprovados(string $turmaId): int
{
    $count = 0;
    foreach (glob(mp_data_dir('inscricoes') . '/*.json') ?: [] as $file) {
        $r = json_decode((string) @file_get_contents($file), true);
        if (is_array($r) && ($r['turma_id'] ?? '') === $turmaId && ($r['status'] ?? '') === 'approved') {
            $count++;
        }
    }
    return $count;
}

function mp_turma_vagas_restantes(array $turma): ?int
{
    if (!isset($turma['vagas']) || !is_numeric($turma['vagas'])) {
        return null; // sem limite
    }
    return max(0, (int) $turma['vagas'] - mp_turma_aprovados((string) $turma['id']));
}

function mp_inscricao_path(string $externalReference): string
{
    return mp_data_dir('inscricoes') . '/' . preg_replace('/[^a-z0-9-]/', '', $externalReference) . '.json';
}

function mp_valid_cpf(string $cpf): bool
{
    $cpf = preg_replace('/\D/', '', $cpf);
    if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
        return false;
    }
    for ($t = 9; $t < 11; $t++) {
        $sum = 0;
        for ($i = 0; $i < $t; $i++) {
            $sum += (int) $cpf[$i] * (($t + 1) - $i);
        }
        $digit = ((10 * $sum) % 11) % 10;
        if ((int) $cpf[$t] !== $digit) {
            return false;
        }
    }
    return true;
}

function mp_brl(float $value): string
{
    return 'R$ ' . number_format($value, 2, ',', '.');
}

function mp_e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Página HTML simples no visual do site, usada pelo retorno e pelos erros. */
function mp_render_page(string $title, string $heading, string $messageHtml, string $actionsHtml = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex');
    $site = mp_e(mp_config()['site_url'] ?? '/');
    echo <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$title}</title>
<style>
  :root { color-scheme: light; }
  body { margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center;
         font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background:#0f1f17; color:#1b1b1b; padding:16px; }
  .card { background:#fff; max-width:520px; width:100%; border-radius:20px; padding:40px 32px; text-align:center;
          box-shadow:0 20px 60px rgba(0,0,0,.35); }
  h1 { font-size:1.6rem; margin:0 0 12px; }
  p { line-height:1.6; color:#444; margin:0 0 12px; }
  .actions { margin-top:28px; display:flex; flex-direction:column; gap:12px; }
  .btn { display:inline-block; padding:14px 22px; border-radius:999px; font-weight:700; text-decoration:none; border:0;
         cursor:pointer; font-size:1rem; }
  .btn-primary { background:#009ee3; color:#fff; }
  .btn-secondary { background:#25d366; color:#fff; }
  .btn-link { background:transparent; color:#555; text-decoration:underline; }
  form { margin:0; }
</style>
</head>
<body>
  <main class="card">
    <h1>{$heading}</h1>
    {$messageHtml}
    <div class="actions">
      {$actionsHtml}
      <a class="btn btn-link" href="{$site}/">Voltar para o site</a>
    </div>
  </main>
</body>
</html>
HTML;
}

function mp_whatsapp_button(string $text): string
{
    $phone = preg_replace('/\D/', '', (string) (mp_config()['whatsapp'] ?? ''));
    if ($phone === '') {
        return '';
    }
    $url = 'https://api.whatsapp.com/send/?phone=' . $phone . '&text=' . rawurlencode($text);
    return '<a class="btn btn-secondary" href="' . mp_e($url) . '">Falar no WhatsApp</a>';
}
