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

    foreach (['access_token', 'site_url', 'product'] as $key) {
        if (empty($loaded[$key])) {
            mp_fail_config("Campo obrigatório ausente em mp-config.php: {$key}");
        }
    }
    $price = $loaded['product']['price'] ?? null;
    if (!is_numeric($price) || (float) $price <= 0) {
        mp_fail_config('product.price deve ser um número maior que zero.');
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
