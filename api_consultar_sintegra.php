<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app_config.php';

header('Content-Type: application/json; charset=utf-8');

function responderConsultaFiscal(int $status, array $resposta): void
{
    http_response_code($status);
    echo json_encode($resposta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function consultarCnpja(string $cnpj, string $apiKey): array
{
    if (!extension_loaded('curl')) {
        throw new RuntimeException('A extensão cURL do PHP é necessária para consultar o CNPJá.');
    }

    $parametros = http_build_query([
        'expand' => 'company.taxRegime,stateRegistry',
        'company.taxRegime.maxAge' => '45d',
        'stateRegistry.states' => 'ALL',
        'stateRegistry.view' => 'SUMMARY',
        'stateRegistry.maxAge' => '45d',
    ]);
    $handle = curl_init('https://api.cnpja.com/v2/establishments/' . rawurlencode($cnpj) . '?' . $parametros);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 70,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Authorization: ' . $apiKey,
        ],
    ]);

    $corpo = curl_exec($handle);
    $erroCurl = curl_error($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);

    if (!is_string($corpo) || $erroCurl !== '') {
        throw new RuntimeException('Falha de comunicação com a API CNPJá.');
    }

    $dados = json_decode($corpo, true);
    if (!is_array($dados)) {
        throw new RuntimeException('A API CNPJá retornou uma resposta inválida.');
    }
    if ($status < 200 || $status >= 300) {
        $mensagem = $dados['message'] ?? $dados['error'] ?? null;
        if (is_array($mensagem)) $mensagem = $mensagem['message'] ?? null;
        if ($status === 401) {
            throw new RuntimeException('A chave da API CNPJá é inválida ou não foi aceita.');
        }
        if ($status === 429) {
            throw new RuntimeException('A cota ou o limite de consultas do CNPJá foi atingido.');
        }
        throw new RuntimeException(is_string($mensagem) && trim($mensagem) !== '' ? trim($mensagem) : 'A API CNPJá respondeu com HTTP ' . $status . '.');
    }

    return $dados;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responderConsultaFiscal(405, ['sucesso' => false, 'erro' => 'Método não permitido.']);
}
if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'xmlhttprequest') {
    responderConsultaFiscal(400, ['sucesso' => false, 'erro' => 'Requisição inválida.']);
}

$entrada = json_decode(file_get_contents('php://input'), true);
$idCliente = is_array($entrada) ? trim((string)($entrada['id_cliente'] ?? '')) : '';
if (!ctype_digit($idCliente) || (int)$idCliente <= 0) {
    responderConsultaFiscal(400, ['sucesso' => false, 'erro' => 'Cliente inválido.']);
}

try {
    $stmt = $pdo->prepare('SELECT fantasia, cnpj, uf FROM clientes WHERE id_cliente = ? LIMIT 1');
    $stmt->execute([(int)$idCliente]);
    $cliente = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cliente) {
        responderConsultaFiscal(404, ['sucesso' => false, 'erro' => 'Cliente não encontrado.']);
    }

    $cnpj = strtoupper(preg_replace('/[^0-9A-Z]+/i', '', (string)($cliente['cnpj'] ?? '')));
    if (!is_string($cnpj) || strlen($cnpj) !== 14) {
        responderConsultaFiscal(422, ['sucesso' => false, 'erro' => 'O cadastro precisa ter um CNPJ válido antes da consulta.']);
    }

    try {
        $apiKey = (string)appRequiredConfig('cnpja', 'api_key');
    } catch (Throwable $erroConfiguracao) {
        responderConsultaFiscal(503, ['sucesso' => false, 'erro' => 'Configure uma chave de API do CNPJá no servidor para consultar o regime fiscal.']);
    }

    $chaveCache = hash('sha256', $cnpj);
    $cacheSessao = $_SESSION['cnpja_consultas'][$chaveCache] ?? null;
    if (is_array($cacheSessao) && isset($cacheSessao['expira_em'], $cacheSessao['resultado']) && $cacheSessao['expira_em'] > time()) {
        $resultado = $cacheSessao['resultado'];
        $resultado['cache_sessao'] = true;
        $resultado['cliente'] = $cliente['fantasia'];
        session_write_close();
        responderConsultaFiscal(200, ['sucesso' => true, 'dados' => $resultado]);
    }

    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $dados = consultarCnpja($cnpj, $apiKey);
    $regime = $dados['company']['taxRegime'] ?? null;
    $tipoRegime = is_array($regime) ? ($regime['type'] ?? []) : [];
    $codigoRegime = is_array($tipoRegime) ? (string)($tipoRegime['code'] ?? '') : '';
    $rotuloRegime = is_array($tipoRegime) ? (string)($tipoRegime['label'] ?? '') : '';
    $stateRegistry = $dados['stateRegistry'] ?? null;
    $registrosIe = is_array($stateRegistry) ? ($stateRegistry['registrations'] ?? []) : [];
    if (!is_array($registrosIe)) $registrosIe = [];

    $regimesSimples = ['SIMPLES_NACIONAL', 'SIMPLES_NACIONAL_HYBRID', 'SIMPLES_NACIONAL_SIMEI'];
    $ehSimples = in_array($codigoRegime, $regimesSimples, true);
    $ehMei = $codigoRegime === 'SIMPLES_NACIONAL_SIMEI';
    $dadosInscricoes = [
        'razao_social' => $dados['company']['legalName'] ?? $cliente['fantasia'],
        'inscricoes_estaduais' => array_map(static function (array $registro): array {
            $habilitada = $registro['isEnabled'] ?? null;
            return [
                'inscricao_estadual' => $registro['number'] ?? null,
                'uf' => $registro['state'] ?? null,
                'tipo_ie' => $registro['type']['label'] ?? null,
                'situacao_pj' => $habilitada === true ? 'Habilitada' : ($habilitada === false ? 'Não habilitada' : null),
                'ativa' => $habilitada,
            ];
        }, array_values(array_filter($registrosIe, 'is_array'))),
        'atualizado_em' => $stateRegistry['updatedAt'] ?? null,
    ];
    $dadosRegime = [
        'simples_nacional' => ['optante' => $ehSimples],
        'simei' => [
            'optante' => $ehMei,
            'data_opcao' => $regime['simeiStartDate'] ?? null,
        ],
        'regime' => ['codigo' => $codigoRegime, 'descricao' => $rotuloRegime],
        'atualizado_em' => $regime['updatedAt'] ?? null,
    ];

    $sucessoInscricoes = is_array($stateRegistry);
    $sucessoRegime = $codigoRegime !== '';
    if (!$sucessoInscricoes && !$sucessoRegime) {
        responderConsultaFiscal(502, ['sucesso' => false, 'erro' => 'A API CNPJá não retornou dados de regime fiscal ou inscrições estaduais.']);
    }

    $resultado = [
        'cliente' => $cliente['fantasia'],
        'cnpj' => $cnpj,
        'uf_consultada' => 'ALL',
        'consultado_em' => date(DATE_ATOM),
        'cache_sessao' => false,
        'sintegra' => [
            'sucesso' => $sucessoInscricoes,
            'dados' => $sucessoInscricoes ? $dadosInscricoes : null,
            'erro' => $sucessoInscricoes ? null : 'Inscrições estaduais indisponíveis.',
        ],
        'simples' => [
            'sucesso' => $sucessoRegime,
            'dados' => $sucessoRegime ? $dadosRegime : null,
            'erro' => $sucessoRegime ? null : 'Regime tributário indisponível.',
        ],
        'fonte' => 'CNPJá',
    ];

    if ($sucessoInscricoes && $sucessoRegime) {
        session_start();
        if (!isset($_SESSION['cnpja_consultas']) || !is_array($_SESSION['cnpja_consultas'])) $_SESSION['cnpja_consultas'] = [];
        $_SESSION['cnpja_consultas'][$chaveCache] = ['expira_em' => time() + 86400, 'resultado' => $resultado];
        if (count($_SESSION['cnpja_consultas']) > 10) {
            uasort($_SESSION['cnpja_consultas'], static fn($a, $b) => ($a['expira_em'] ?? 0) <=> ($b['expira_em'] ?? 0));
            $_SESSION['cnpja_consultas'] = array_slice($_SESSION['cnpja_consultas'], -10, null, true);
        }
        session_write_close();
    }

    responderConsultaFiscal(200, ['sucesso' => true, 'dados' => $resultado]);
} catch (Throwable $erro) {
    error_log('Falha ao consultar CNPJá para cliente #' . (int)$idCliente . ': ' . $erro->getMessage());
    responderConsultaFiscal(502, ['sucesso' => false, 'erro' => $erro->getMessage()]);
}
