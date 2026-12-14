<?php

/*
 * Exclusão física de transação. Só POST com CSRF (GET = 405).
 * Repetir a exclusão não é erro: a resposta informa que já foi excluída.
 */

declare(strict_types=1);

require __DIR__. '/_raiz.php';
require APP_RAIZ. '/src/bootstrap.php';

exigir_metodo(['POST']);
exigir_login();
csrf_validar_post();

$voltarQ = voltar_validado($_POST['voltar'] ?? null);
$idTxt = $_POST['id'] ?? null;
if (!is_string($idTxt) || preg_match('/^[1-9]\d{0,9}$/', $idTxt) !== 1) {
    flash_definir('error', 'Transação inválida. Nada foi excluído.');
    redirecionar('transacoes.php', $voltarQ);
}

if (transacoes_excluir((int) $idTxt) === 0) {
    flash_definir('info', 'Esta transação já tinha sido excluída.');
} else {
    flash_definir('success', 'Transação excluída.');
}
redirecionar('transacoes.php', $voltarQ);
