<?php
/**
 * MODELO de configuração do Mercado Pago.
 *
 * NÃO preencha este arquivo. Copie-o como "mp-config.php" para FORA da
 * pasta pública da Hostinger, um nível acima de public_html:
 *
 *   /home/SEU_USUARIO/domains/ccformuladorj.com/mp-config.php
 *
 * Assim o Access Token nunca fica acessível pela internet nem vai para o GitHub.
 */
return [
    // Painel do desenvolvedor → sua aplicação → Credenciais.
    // Teste: credenciais de teste. Produção: credenciais de produção.
    'access_token'   => 'APP_USR-COLE-AQUI-O-ACCESS-TOKEN',

    // Painel do desenvolvedor → sua aplicação → Webhooks → Assinatura secreta.
    'webhook_secret' => 'COLE-AQUI-A-ASSINATURA-SECRETA',

    // Endereço público do site (sem barra no final).
    'site_url'       => 'https://ccformuladorj.com',

    // O que está sendo vendido. O preço é definido SOMENTE aqui.
    'product' => [
        'id'               => 'formacao-ccf',
        'title'            => 'Formação Cabeleireiro Científico Formulador',
        'description'      => 'Formação Cabeleireiro Científico Formulador — Profª Neide Dólia',
        'price'            => 10.00,   // valor provisório de teste; troque pelo valor real
        'max_installments' => 12,
    ],

    // Dias para o comprador pagar boleto/Pix antes de vencer (mínimo 3).
    'payment_expiration_days' => 3,

    // Nome que aparece na fatura do cartão (até 13 caracteres).
    'statement_descriptor' => 'CCFORMULADOR',

    // E-mail que recebe o aviso de cada pagamento aprovado (deixe '' para desligar).
    'notify_email'   => '',

    // WhatsApp exibido nas páginas de retorno (só números, com DDI).
    'whatsapp'       => '5521985756901',
];
