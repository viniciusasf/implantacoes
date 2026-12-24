<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/gestaopro_json_store.php';

if (empty($_SESSION['gp_json_import_csrf'])) {
    $_SESSION['gp_json_import_csrf'] = bin2hex(random_bytes(32));
}

function gpJsonImportacaoPareceUtilizacaoMesa(array $resposta): bool
{
    if (!is_array($resposta['clientes'] ?? null)) {
        return false;
    }

    foreach ($resposta['clientes'] as $cliente) {
        if (!is_array($cliente) || !array_key_exists('idCliente', $cliente)) {
            continue;
        }
        foreach (['ultimoLogin', 'ultimas', 'mes', 'lidoEm', 'erro'] as $campo) {
            if (array_key_exists($campo, $cliente)) {
                return true;
            }
        }
    }

    return false;
}

function normalizarUtilizacaoMesaImportada(array $resposta): array
{
    $clientesNormalizados = [];
    foreach ($resposta['clientes'] as $cliente) {
        if (!is_array($cliente)) {
            continue;
        }

        $idClienteApi = trim((string) ($cliente['idCliente'] ?? ''));
        if ($idClienteApi === '' || !ctype_digit($idClienteApi)) {
            continue;
        }

        $ultimoLogin = $cliente['ultimoLogin'] ?? null;
        if (!is_string($ultimoLogin) || trim($ultimoLogin) === '') {
            $ultimoLogin = null;
        } else {
            $ultimoLogin = trim($ultimoLogin);
        }

        $clientesNormalizados[] = [
            'id_cliente_api' => $idClienteApi,
            'dados' => [
                'resumo' => [
                    'ULTIMO' => $ultimoLogin,
                    'LOGINS' => $ultimoLogin !== null ? 1 : null,
                    'PAGEVIEWS' => null,
                    'USUARIOS' => null,
                    'CLIENTES' => null,
                    'ATRITOS' => null,
                    'ERROS' => null,
                    'DERRUBADAS' => null,
                ],
                'diario' => [],
                'modulos' => [],
                'usuarios' => [],
                'rotas' => [],
                'atritos' => [],
                'erros' => [],
                'utilizacao_mesa' => $cliente,
            ],
        ];
    }

    return [
        'dias' => 30,
        'clientes' => $clientesNormalizados,
        '__mesa_utilizacao_enriquecido' => true,
    ];
}

$erroImportacao = '';
$mensagemImportacao = '';
$consultaInformada = (string) ($_POST['consulta'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals((string) $_SESSION['gp_json_import_csrf'], $csrf)) {
        http_response_code(400);
        $erroImportacao = 'A sessão do formulário expirou. Atualize a página e tente novamente.';
    } else {
        try {
            $acao = (string) ($_POST['acao'] ?? '');
            if ($acao === 'importar') {
                $arquivo = $_FILES['arquivo_json'] ?? null;
                if (!is_array($arquivo) || !isset($arquivo['error'])) {
                    throw new RuntimeException('Selecione um arquivo JSON para importar.');
                }
                if ($arquivo['error'] !== UPLOAD_ERR_OK) {
                    $mensagensErroUpload = [
                        UPLOAD_ERR_INI_SIZE => 'O arquivo excede o limite definido pelo servidor.',
                        UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o limite permitido pelo formulário.',
                        UPLOAD_ERR_PARTIAL => 'O upload do arquivo foi incompleto.',
                        UPLOAD_ERR_NO_FILE => 'Selecione um arquivo JSON para importar.',
                    ];
                    throw new RuntimeException($mensagensErroUpload[$arquivo['error']] ?? 'Falha ao receber o arquivo JSON.');
                }
                if (!is_uploaded_file($arquivo['tmp_name'])) {
                    throw new RuntimeException('O arquivo recebido não é um upload válido.');
                }
                if ((int) $arquivo['size'] < 1 || (int) $arquivo['size'] > 25 * 1024 * 1024) {
                    throw new RuntimeException('O arquivo deve ter entre 1 byte e 25 MB.');
                }
                if (strtolower(pathinfo((string) $arquivo['name'], PATHINFO_EXTENSION)) !== 'json') {
                    throw new RuntimeException('Selecione um arquivo com extensão .json.');
                }

                $conteudo = file_get_contents($arquivo['tmp_name']);
                if ($conteudo === false) {
                    throw new RuntimeException('Não foi possível ler o arquivo enviado.');
                }
                $resposta = json_decode($conteudo, true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($resposta)) {
                    throw new RuntimeException('O arquivo não contém um objeto JSON válido.');
                }

                // Aceita tanto o formato da ponte (sucesso/dados) quanto a resposta
                // direta dos endpoints da API GestãoPRO.
                $respostaDaPonte = ($resposta['sucesso'] ?? null) === true && array_key_exists('dados', $resposta);
                $respostaUtilizacaoMesa = !isset($resposta['sucesso'])
                    && gpJsonImportacaoPareceUtilizacaoMesa($resposta);
                $respostaBrutaUso = !isset($resposta['sucesso'])
                    && array_key_exists('clientes', $resposta)
                    && (
                        array_key_exists('dias', $resposta)
                        || array_key_exists('__mesa_utilizacao_enriquecido', $resposta)
                        || $respostaUtilizacaoMesa
                    );
                $respostaBrutaMesa = !isset($resposta['sucesso'])
                    && (
                        array_key_exists('clientes', $resposta)
                        || array_key_exists('chamados', $resposta)
                        || array_key_exists('agenda', $resposta)
                    )
                    && !$respostaBrutaUso;

                if (!$respostaDaPonte && $respostaBrutaMesa) {
                    $resposta = [
                        'sucesso' => true,
                        'endpoint' => 'mesa',
                        'dados' => $resposta,
                    ];
                    $respostaDaPonte = true;
                }
                if (!$respostaDaPonte && $respostaBrutaUso) {
                    $resposta = [
                        'sucesso' => true,
                        'endpoint' => 'uso',
                        'dados' => $resposta,
                    ];
                    $respostaDaPonte = true;
                }

                $dadosResposta = $resposta['dados'] ?? null;
                if (!$respostaDaPonte || !is_array($dadosResposta)) {
                    throw new RuntimeException('Informe uma resposta da ponte com sucesso e dados, ou exporte diretamente o endpoint Mesa da API.');
                }
                if ($respostaUtilizacaoMesa) {
                    $dadosResposta = normalizarUtilizacaoMesaImportada($dadosResposta);
                    $resposta['dados'] = $dadosResposta;
                }

                if (trim($consultaInformada) === '') {
                    $endpointResposta = strtolower(trim((string) ($resposta['endpoint'] ?? '')));
                    if ($endpointResposta === 'uso' || $respostaBrutaUso) {
                        $dias = filter_var($dadosResposta['dias'] ?? 30, FILTER_VALIDATE_INT);
                        if (!$dias || $dias < 1 || $dias > 90) {
                            throw new RuntimeException('O JSON de uso deve informar um período de 1 a 90 dias.');
                        }
                        $consultaInformada = 'endpoint=uso&dias=' . $dias;
                    } elseif ($endpointResposta === 'mesa' || $respostaBrutaMesa) {
                        $usuario = 53;
                        if (is_array($dadosResposta['usuario'] ?? null)) {
                            $usuario = (int) ($dadosResposta['usuario']['id'] ?? 53);
                        } elseif (isset($dadosResposta['escopo']) && ctype_digit((string) $dadosResposta['escopo'])) {
                            $usuario = (int) $dadosResposta['escopo'];
                        }

                        $secoesDisponiveis = [];
                        foreach (['agenda', 'chamados', 'clientes', 'aguardandoCliente', 'atrasados', 'ausencias', 'ferias', 'movimentos', 'vendas', 'horas'] as $secao) {
                            if (array_key_exists($secao, $dadosResposta)) {
                                $secoesDisponiveis[] = $secao;
                            }
                        }
                        $secoesConsulta = $secoesDisponiveis;
                        $secoesConsulta = array_values(array_unique(array_merge($secoesConsulta, ['chamados', 'clientes'])));

                        $consultaInformada = 'endpoint=mesa&usuario=' . $usuario . '&secoes=' . implode(',', $secoesConsulta);
                    } elseif (array_key_exists('chamados', $dadosResposta)) {
                        $consultaInformada = 'endpoint=chamados';
                    } elseif (array_key_exists('clientes', $dadosResposta)) {
                        $consultaInformada = 'endpoint=implantacoes';
                    } else {
                        throw new RuntimeException('Não foi possível identificar a consulta. Informe o valor manualmente: endpoint=mesa, endpoint=chamados ou endpoint=implantacoes.');
                    }
                }

                $target = gpJsonTargetFromInput($consultaInformada);
                if ($respostaUtilizacaoMesa && ($target['parameters']['endpoint'] ?? null) !== 'uso') {
                    throw new RuntimeException('Este arquivo contém utilização da Mesa. Associe-o à consulta endpoint=uso&dias=30.');
                }
                gpJsonSaveImport($target, $resposta, (string) $arquivo['name']);
                $quantidadeClientes = is_array($dadosResposta['clientes'] ?? null) ? count($dadosResposta['clientes']) : null;
                $detalheConteudo = $quantidadeClientes !== null
                    ? ' Conteúdo identificado: ' . $quantidadeClientes . ' cliente(s).'
                    : '';
                $_SESSION['gp_json_import_flash'] = 'JSON importado para ' . $target['query'] . '.' . $detalheConteudo;
                header('Location: importar_json_gestaopro.php');
                exit;
            }

            if ($acao === 'ativar') {
                if (count(gpJsonListImports()) === 0) {
                    throw new RuntimeException('Importe ao menos uma consulta antes de ativar o modo JSON.');
                }
                gpJsonSetSourceEnabled(true);
                $_SESSION['gp_json_import_flash'] = 'Modo JSON ativado. Leituras sem JSON correspondente retornarão erro, sem consultar a API.';
            } elseif ($acao === 'desativar') {
                gpJsonSetSourceEnabled(false);
                $_SESSION['gp_json_import_flash'] = 'Modo JSON desativado. As consultas voltarão a usar a API GestãoPro.';
            } elseif ($acao === 'gerar_link_utilizacao') {
                try {
                    require_once __DIR__ . '/config.php';
                    $stmtIdsAtivos = $pdo->query(
                        "SELECT DISTINCT id_cliente_api
                         FROM clientes
                         WHERE UPPER(TRIM(status)) = 'EM ANDAMENTO'
                           AND id_cliente_api IS NOT NULL
                           AND TRIM(id_cliente_api) <> ''
                         ORDER BY id_cliente_api"
                    );
                    $idsClientesAtivos = [];
                    foreach ($stmtIdsAtivos->fetchAll(PDO::FETCH_COLUMN) as $idClienteApi) {
                        $idClienteApi = trim((string) $idClienteApi);
                        if (ctype_digit($idClienteApi) && (int) $idClienteApi > 0) {
                            $idsClientesAtivos[$idClienteApi] = $idClienteApi;
                        }
                    }
                } catch (PDOException $e) {
                    error_log('Falha ao buscar IDs API de clientes com implantação ativa: ' . $e->getMessage());
                    throw new RuntimeException('Não foi possível consultar os IDs dos clientes ativos no banco de dados.');
                }

                if ($idsClientesAtivos === []) {
                    throw new RuntimeException('Nenhum cliente com implantação ativa e ID_CLIENTE_API válido foi encontrado.');
                }

                $baseUrlGestaoPro = rtrim((string) appRequiredConfig('gestaopro', 'base_url'), '/');
                $linkUtilizacaoAtiva = $baseUrlGestaoPro
                    . '/api/mesa/utilizacao?ids='
                    . implode(',', array_values($idsClientesAtivos))
                    . '&forcar=1';
                $_SESSION['gp_json_import_link_utilizacao'] = $linkUtilizacaoAtiva;
                $_SESSION['gp_json_import_ids_utilizacao'] = array_values($idsClientesAtivos);
                $_SESSION['gp_json_import_flash'] = 'Link de utilização gerado para ' . count($idsClientesAtivos) . ' cliente(s) com implantação ativa.';
            } elseif ($acao === 'excluir') {
                $targetInput = (string) ($_POST['consulta_excluir'] ?? '');
                if (!gpJsonDeleteImport($targetInput)) {
                    throw new RuntimeException('O JSON selecionado não foi encontrado.');
                }
                $_SESSION['gp_json_import_flash'] = 'JSON importado removido.';
            } else {
                throw new RuntimeException('Ação de importação inválida.');
            }

            header('Location: importar_json_gestaopro.php');
            exit;
        } catch (RuntimeException $e) {
            $erroImportacao = $e->getMessage();
        }
    }
}

if (isset($_SESSION['gp_json_import_flash'])) {
    $mensagemImportacao = (string) $_SESSION['gp_json_import_flash'];
    unset($_SESSION['gp_json_import_flash']);
}
$linkUtilizacaoAtiva = isset($_SESSION['gp_json_import_link_utilizacao'])
    ? (string) $_SESSION['gp_json_import_link_utilizacao']
    : '';
$idsUtilizacaoAtiva = isset($_SESSION['gp_json_import_ids_utilizacao']) && is_array($_SESSION['gp_json_import_ids_utilizacao'])
    ? $_SESSION['gp_json_import_ids_utilizacao']
    : [];
unset($_SESSION['gp_json_import_link_utilizacao'], $_SESSION['gp_json_import_ids_utilizacao']);

try {
    $jsonSomente = gpJsonSourceEnabled();
    $jsonImportacoes = gpJsonListImports();
} catch (RuntimeException $e) {
    $jsonSomente = false;
    $jsonImportacoes = [];
    $erroImportacao = $erroImportacao !== '' ? $erroImportacao : $e->getMessage();
}

function escaparTextoJsonImportacao(string $texto): string
{
    return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
}

function descricaoConsultaJsonImportacao(string $query): array
{
    parse_str($query, $parametros);
    $endpoint = (string) ($parametros['endpoint'] ?? 'implantacoes');

    if ($endpoint === 'mesa') {
        $secoes = array_filter(array_map('trim', explode(',', (string) ($parametros['secoes'] ?? ''))));
        $labels = [
            'agenda' => 'Agenda e treinamentos',
            'chamados' => 'Chamados',
            'clientes' => 'Clientes e implantação',
            'aguardandoCliente' => 'Chamados aguardando cliente',
            'atrasados' => 'Chamados atrasados',
            'ausencias' => 'Ausências',
            'ferias' => 'Férias',
            'movimentos' => 'Movimentos',
            'vendas' => 'Vendas',
            'horas' => 'Horas',
        ];
        $itens = [];
        foreach ($secoes as $secao) {
            $itens[] = $labels[$secao] ?? $secao;
        }
        return [
            'titulo' => 'Mesa / painel completo',
            'descricao' => $itens ? implode(', ', $itens) : 'Dados da mesa',
            'badge' => 'primary',
        ];
    }
    if ($endpoint === 'chamados') {
        return [
            'titulo' => 'Chamados',
            'descricao' => 'Atualiza a tela Chamados GestãoPRO e os espelhos locais.',
            'badge' => 'danger',
        ];
    }
    if ($endpoint === 'implantacoes') {
        return [
            'titulo' => 'Implantações',
            'descricao' => 'Atualiza status, prazos, planos, clientes e situação de implantação.',
            'badge' => 'success',
        ];
    }
    if ($endpoint === 'treinamentos_cliente') {
        return [
            'titulo' => 'Treinamentos do cliente',
            'descricao' => 'Atualiza os treinamentos de um cliente específico.',
            'badge' => 'info',
        ];
    }
    if ($endpoint === 'uso') {
        return [
            'titulo' => 'Uso dos clientes',
            'descricao' => 'Atualiza acessos, seriais e uso dos sistemas.',
            'badge' => 'warning',
        ];
    }

    return [
        'titulo' => ucfirst(str_replace('_', ' ', $endpoint)),
        'descricao' => 'Consulta importada da API GestãoPRO.',
        'badge' => 'secondary',
    ];
}

require_once __DIR__ . '/header.php';
?>

<div class="container-fluid px-0">
    <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
        <div>
            <h1 class="mb-1" style="font-size:1.6rem;">
                <i class="bi bi-file-earmark-arrow-up me-2" style="color:var(--primary)"></i>
                Importar dados GestãoPro por JSON
            </h1>
            <p class="mb-0" style="color:var(--text-muted);font-size:.85rem;">
                Uma importação central alimenta as telas que consultam a ponte GestãoPro.
            </p>
        </div>
        <span class="badge rounded-pill <?= $jsonSomente ? 'bg-success' : 'bg-secondary' ?>">
            <?= $jsonSomente ? 'Fonte atual: JSON' : 'Fonte atual: API' ?>
        </span>
    </div>

    <?php if ($mensagemImportacao !== ''): ?>
        <div class="alert alert-success"><?= escaparTextoJsonImportacao($mensagemImportacao) ?></div>
    <?php endif; ?>
    <?php if ($erroImportacao !== ''): ?>
        <div class="alert alert-danger"><?= escaparTextoJsonImportacao($erroImportacao) ?></div>
    <?php endif; ?>

    <div class="card border-0 mb-4">
        <div class="card-body">
            <h5 class="card-title">Importar uma resposta</h5>
            <p class="text-muted">
                Você pode enviar o JSON direto da resposta da API ou uma resposta da
                <code>api_gestaopro_bridge.php</code>. Ao deixar a consulta vazia,
                o sistema identifica automaticamente JSON de Mesa, Chamados, Implantações ou Uso.
            </p>
            <div class="row g-3 mb-4">
                <div class="col-lg-3">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="fw-semibold mb-1"><i class="bi bi-grid-1x2 me-1 text-primary"></i>Mesa completa</div>
                        <code class="d-block small text-break">endpoint=mesa&amp;usuario=53&amp;secoes=agenda,chamados,clientes</code>
                        <div class="text-muted small mt-2">Atualiza o painel, agenda, chamados e clientes da API Mesa.</div>
                    </div>
                </div>
                <div class="col-lg-3">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="fw-semibold mb-1"><i class="bi bi-ticket-detailed me-1 text-danger"></i>Chamados</div>
                        <code class="d-block small text-break">endpoint=chamados</code>
                        <div class="text-muted small mt-2">Atualiza somente a lista de chamados, incluindo descrição e responsáveis.</div>
                    </div>
                </div>
                <div class="col-lg-3">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="fw-semibold mb-1"><i class="bi bi-person-check me-1 text-success"></i>Implantações</div>
                        <code class="d-block small text-break">endpoint=implantacoes</code>
                        <div class="text-muted small mt-2">Atualiza status, prazos, planos e situação dos clientes em implantação.</div>
                    </div>
                </div>
                <div class="col-lg-3">
                    <div class="border rounded-3 p-3 h-100">
                        <div class="fw-semibold mb-1"><i class="bi bi-bar-chart-line me-1 text-warning"></i>Uso dos clientes</div>
                        <code class="d-block small text-break">endpoint=uso&amp;dias=30</code>
                        <div class="text-muted small mt-2">Atualiza acessos, seriais, módulos e utilização dos clientes.</div>
                    </div>
                </div>
            </div>
            <div class="border rounded-3 p-3 mb-4 bg-body-tertiary">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <div class="fw-semibold"><i class="bi bi-link-45deg me-1 text-primary"></i>Gerar link de utilização dos clientes ativos</div>
                        <div class="small text-muted">Usa somente clientes com status “EM ANDAMENTO” e ID_CLIENTE_API numérico.</div>
                    </div>
                    <form method="post" class="m-0">
                        <input type="hidden" name="csrf" value="<?= escaparTextoJsonImportacao((string) $_SESSION['gp_json_import_csrf']) ?>">
                        <input type="hidden" name="acao" value="gerar_link_utilizacao">
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-magic me-1"></i> Gerar link
                        </button>
                    </form>
                </div>
                <?php if ($linkUtilizacaoAtiva !== ''): ?>
                    <div class="mt-3">
                        <label class="form-label small fw-semibold" for="linkUtilizacaoAtiva">
                            <?= count($idsUtilizacaoAtiva) ?> cliente(s) ativo(s) · IDs: <?= escaparTextoJsonImportacao(implode(', ', $idsUtilizacaoAtiva)) ?>
                        </label>
                        <div class="input-group">
                            <input type="url" class="form-control" id="linkUtilizacaoAtiva" value="<?= escaparTextoJsonImportacao($linkUtilizacaoAtiva) ?>" readonly>
                            <button type="button" class="btn btn-outline-secondary" id="copiarLinkUtilizacaoAtiva">
                                <i class="bi bi-clipboard me-1"></i>Copiar
                            </button>
                            <a class="btn btn-primary" href="<?= escaparTextoJsonImportacao($linkUtilizacaoAtiva) ?>" target="_blank" rel="noopener noreferrer">
                                <i class="bi bi-box-arrow-up-right me-1"></i>Abrir
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= escaparTextoJsonImportacao((string) $_SESSION['gp_json_import_csrf']) ?>">
                <input type="hidden" name="acao" value="importar">
                <div class="mb-3">
                    <label class="form-label" for="consultaJson">Consulta da ponte <span class="text-muted">(opcional)</span></label>
                    <input
                        type="text"
                        class="form-control"
                        id="consultaJson"
                        name="consulta"
                        value="<?= escaparTextoJsonImportacao($consultaInformada) ?>"
                        placeholder="Deixe vazio para identificar automaticamente"
                    >
                    <div class="form-text">
                        Informe manualmente somente quando quiser associar o JSON a uma consulta específica.
                        Remova <code>forcar</code> e <code>somente_cache</code>; parâmetros como usuário, dias e IDs devem corresponder à tela.
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="arquivoJson">Arquivo JSON</label>
                    <input type="file" class="form-control" id="arquivoJson" name="arquivo_json" accept=".json,application/json" required>
                    <div class="form-text">Limite da aplicação: 25 MB. O arquivo fica fora da pasta pública; para persistência controlada, defina APP_GP_JSON_STORAGE_PATH para um diretório durável e não público.</div>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-upload me-1"></i> Importar resposta
                </button>
            </form>
        </div>
    </div>

    <div class="card border-0 mb-4">
        <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
                <h5 class="card-title mb-1">Fonte das leituras</h5>
                <p class="text-muted mb-0">
                    <?php if ($jsonSomente): ?>
                        JSON está ativo. Se faltar uma consulta importada, a tela exibirá erro e não recorrerá à API.
                    <?php else: ?>
                        A API GestãoPro está ativa. Importe as consultas necessárias antes de habilitar o modo JSON.
                    <?php endif; ?>
                    A atualização de cadastro continua usando a API.
                </p>
            </div>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= escaparTextoJsonImportacao((string) $_SESSION['gp_json_import_csrf']) ?>">
                <input type="hidden" name="acao" value="<?= $jsonSomente ? 'desativar' : 'ativar' ?>">
                <button type="submit" class="btn <?= $jsonSomente ? 'btn-outline-secondary' : 'btn-success' ?>">
                    <?= $jsonSomente ? 'Voltar para API' : 'Ativar modo JSON' ?>
                </button>
            </form>
        </div>
    </div>

    <div class="card border-0">
        <div class="card-body">
            <h5 class="card-title">Respostas importadas (<?= count($jsonImportacoes) ?>)</h5>
            <?php if (!$jsonImportacoes): ?>
                <p class="text-muted mb-0">Nenhum JSON importado.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Consulta</th>
                                <th>Arquivo enviado</th>
                                <th>Importado em</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($jsonImportacoes as $importacao): ?>
                                <?php
                                $descricaoImportacao = descricaoConsultaJsonImportacao((string) $importacao['target_query']);
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold">
                                            <span class="badge bg-<?= escaparTextoJsonImportacao($descricaoImportacao['badge']) ?> me-1">
                                                <?= escaparTextoJsonImportacao($descricaoImportacao['titulo']) ?>
                                            </span>
                                        </div>
                                        <div class="small text-muted mt-1"><?= escaparTextoJsonImportacao($descricaoImportacao['descricao']) ?></div>
                                        <code class="d-block small mt-1 text-break"><?= escaparTextoJsonImportacao((string) $importacao['target_query']) ?></code>
                                    </td>
                                    <td><?= escaparTextoJsonImportacao((string) ($importacao['file_name'] ?? 'JSON')) ?></td>
                                    <td><?= escaparTextoJsonImportacao((string) ($importacao['imported_at'] ?? '')) ?></td>
                                    <td class="text-end">
                                        <form method="post" onsubmit="return confirm('Remover esta resposta JSON importada?');">
                                            <input type="hidden" name="csrf" value="<?= escaparTextoJsonImportacao((string) $_SESSION['gp_json_import_csrf']) ?>">
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="consulta_excluir" value="<?= escaparTextoJsonImportacao((string) $importacao['target_query']) ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Remover</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($linkUtilizacaoAtiva !== ''): ?>
<script>
    const botaoCopiarLinkUtilizacaoAtiva = document.getElementById('copiarLinkUtilizacaoAtiva');
    const campoLinkUtilizacaoAtiva = document.getElementById('linkUtilizacaoAtiva');
    if (botaoCopiarLinkUtilizacaoAtiva && campoLinkUtilizacaoAtiva) {
        botaoCopiarLinkUtilizacaoAtiva.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(campoLinkUtilizacaoAtiva.value);
                botaoCopiarLinkUtilizacaoAtiva.innerHTML = '<i class="bi bi-check2 me-1"></i>Copiado';
            } catch (erro) {
                campoLinkUtilizacaoAtiva.focus();
                campoLinkUtilizacaoAtiva.select();
                alert('Não foi possível copiar automaticamente. O link foi selecionado; copie-o manualmente.');
            }
        });
    }
</script>
<?php endif; ?>

<?php include __DIR__ . '/footer.php'; ?>
