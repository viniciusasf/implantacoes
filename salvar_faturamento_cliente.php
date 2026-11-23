<?php
date_default_timezone_set('America/Sao_Paulo');
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

function responderFaturamento(int $status, array $dados): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responderFaturamento(405, ['success' => false, 'message' => 'Método não permitido.']);
}

$idCliente = filter_input(INPUT_POST, 'id_cliente', FILTER_VALIDATE_INT);
if (!$idCliente || $idCliente < 1) {
    responderFaturamento(400, ['success' => false, 'message' => 'Cliente inválido.']);
}

$opcoes = ['Sim', "N\xC3\xA3o"];
$lerOpcao = static function (string $campo) use ($opcoes): ?string {
    $valor = $_POST[$campo] ?? '';
    return in_array($valor, $opcoes, true) ? $valor : null;
};

$emitirNf = $lerOpcao('emitir_nf');
$usarTef = $lerOpcao('usar_tef');
$emitirBoleto = $lerOpcao('emitir_boleto');
$configurado = $emitirNf === 'Sim' ? $lerOpcao('configurado') : null;
$tefConfigurado = $usarTef === 'Sim' ? $lerOpcao('tef_configurado') : null;
$boletoConfigurado = $emitirBoleto === 'Sim' ? $lerOpcao('boleto_configurado') : null;

try {
    $stmt = $pdo->prepare("UPDATE clientes
        SET emitir_nf = ?, configurado = ?, emitir_boleto = ?, boleto_configurado = ?, usar_tef = ?, tef_configurado = ?
        WHERE id_cliente = ? AND (data_fim IS NULL OR data_fim = '0000-00-00')");
    $stmt->execute([$emitirNf, $configurado, $emitirBoleto, $boletoConfigurado, $usarTef, $tefConfigurado, $idCliente]);

    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare("SELECT 1 FROM clientes WHERE id_cliente = ? AND (data_fim IS NULL OR data_fim = '0000-00-00')");
        $check->execute([$idCliente]);
        if (!$check->fetchColumn()) {
            responderFaturamento(404, ['success' => false, 'message' => 'Cliente ativo não encontrado.']);
        }
    }

    responderFaturamento(200, ['success' => true, 'message' => 'Faturamento atualizado.']);
} catch (Throwable $e) {
    responderFaturamento(500, ['success' => false, 'message' => 'Não foi possível salvar as informações de faturamento.']);
}
