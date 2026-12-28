<?php
/**
 * GET /api/turmas.php
 * Turmas à venda (de turmas.json: ativas e ainda não encerradas) com as vagas restantes, para a página /inscricao/.
 */
declare(strict_types=1);
require __DIR__ . '/_mp.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$data = mp_turmas_data();
$turmas = [];
foreach ($data['turmas'] as $turma) {
    if (!mp_turma_aberta($turma)) {
        continue;
    }
    $turma['vagas_restantes'] = mp_turma_vagas_restantes($turma);
    $turmas[] = $turma;
}

echo json_encode([
    'termos_url'      => $data['config']['termos_url'] ?? null,
    'privacidade_url' => $data['config']['privacidade_url'] ?? null,
    'turmas'          => $turmas,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
