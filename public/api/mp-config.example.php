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

    // Turmas, preços e grade ficam em turmas.json (raiz do site), editável pelo GitHub.
    // O preço cobrado vem SOMENTE de lá, lido no servidor.

    // Dias para o comprador pagar o Pix antes de vencer (mínimo 3).
    'payment_expiration_days' => 3,

    // Nome que aparece na fatura do cartão (até 13 caracteres).
    'statement_descriptor' => 'CCFORMULADOR',

    // E-mail que recebe o aviso de cada pagamento aprovado (deixe '' para desligar).
    'notify_email'   => '',

    // WhatsApp exibido nas páginas de retorno (só números, com DDI).
    'whatsapp'       => '5521985756901',
];
