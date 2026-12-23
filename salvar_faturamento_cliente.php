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

if (!$pdo->query("SHOW COLUMNS FROM clientes LIKE " . $pdo->quote('tipo_nf'))->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec("ALTER TABLE clientes ADD COLUMN `tipo_nf` VARCHAR(100) NULL DEFAULT NULL");
}
if (!$pdo->query("SHOW COLUMNS FROM clientes LIKE " . $pdo->quote('tipo_boleto'))->fetch(PDO::FETCH_ASSOC)) {
    $pdo->exec("ALTER TABLE clientes ADD COLUMN `tipo_boleto` VARCHAR(255) NULL DEFAULT NULL");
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
$tiposNfPermitidos = ['NF-e', 'NFC-e', 'NFS-e', 'NF-e + NFC-e', 'NF-e + NFS-e', 'NFC-e + NFS-e', 'NF-e + NFC-e + NFS-e'];
$tipoNf = null;
if ($emitirNf === 'Sim') {
    if (array_key_exists('tipo_nf', $_POST)) {
        $tipoNfEnviado = $_POST['tipo_nf'];
        if (!in_array($tipoNfEnviado, $tiposNfPermitidos, true)) {
            responderFaturamento(400, ['success' => false, 'message' => 'Selecione um tipo de documento fiscal válido.']);
        }
        $tipoNf = $tipoNfEnviado;
    } else {
        $stmtTipoNf = $pdo->prepare('SELECT tipo_nf FROM clientes WHERE id_cliente = ?');
        $stmtTipoNf->execute([$idCliente]);
        $tipoNfExistente = $stmtTipoNf->fetchColumn();
        $tipoNf = is_string($tipoNfExistente) && in_array($tipoNfExistente, $tiposNfPermitidos, true)
            ? $tipoNfExistente
            : null;
    }
}
$tefConfigurado = $usarTef === 'Sim' ? $lerOpcao('tef_configurado') : null;
$boletoConfigurado = $emitirBoleto === 'Sim' ? $lerOpcao('boleto_configurado') : null;
$tipoBoleto = $emitirBoleto === 'Sim' && $boletoConfigurado === 'Sim'
    ? trim((string) ($_POST['tipo_boleto'] ?? ''))
    : null;
if ($boletoConfigurado === 'Sim' && $tipoBoleto === '') {
    responderFaturamento(400, ['success' => false, 'message' => 'Informe o banco / tipo do boleto configurado.']);
}
if ($tipoBoleto === '') {
    $tipoBoleto = null;
}

try {
    $stmt = $pdo->prepare("UPDATE clientes
        SET emitir_nf = ?, configurado = ?, tipo_nf = ?, emitir_boleto = ?, boleto_configurado = ?, tipo_boleto = ?, usar_tef = ?, tef_configurado = ?
        WHERE id_cliente = ? AND (data_fim IS NULL OR data_fim = '0000-00-00')");
    $stmt->execute([$emitirNf, $configurado, $tipoNf, $emitirBoleto, $boletoConfigurado, $tipoBoleto, $usarTef, $tefConfigurado, $idCliente]);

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
