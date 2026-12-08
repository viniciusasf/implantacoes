<?php
require_once 'config.php';

function tabelaTreinamentoEfetivoExiste(PDO $pdo)
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    try {
        $stmt = $pdo->query("SHOW TABLES LIKE 'treinamento_efetivo_cliente'");
        $cache = (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        $cache = false;
    }

    return $cache;
}

function obterResumoTreinamentoEfetivoCliente(PDO $pdo, $idCliente)
{
    $resumo = [
        'tem_avaliacao' => false,
        'score_geral' => 0,
        'processos_prontos' => 0,
        'processos_total' => 6,
        'status_texto' => 'Nao avaliado',
        'status_cor' => 'text-muted',
        'ultima_atualizacao' => null,
    ];

    if (!tabelaTreinamentoEfetivoExiste($pdo)) {
        return $resumo;
    }

    $processos = [
        'produtos' => ['meta' => 20],
        'clientes' => ['meta' => 10],
        'orcamento' => ['meta' => 3],
        'pdv' => ['meta' => 5],
        'boleto' => ['meta' => 2],
        'nota_fiscal' => ['meta' => 2],
    ];

    try {
        $stmt = $pdo->prepare("SELECT processo, nivel, meta_minima, uso_real, operacoes_suporte, erros_retrabalho, updated_at
                               FROM treinamento_efetivo_cliente
                               WHERE id_cliente = ?");
        $stmt->execute([$idCliente]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return $resumo;
    }

    if (empty($rows)) {
        return $resumo;
    }

    $resumo['tem_avaliacao'] = true;

    foreach ($rows as $row) {
        $slug = (string) ($row['processo'] ?? '');
        if (!isset($processos[$slug])) {
            continue;
        }

        $processos[$slug]['nivel'] = max(0, min(4, (int) ($row['nivel'] ?? 0)));
        $processos[$slug]['meta'] = max(0, (int) ($row['meta_minima'] ?? $processos[$slug]['meta']));
        $processos[$slug]['uso'] = max(0, (int) ($row['uso_real'] ?? 0));
        $processos[$slug]['suporte'] = max(0, (int) ($row['operacoes_suporte'] ?? 0));
        $processos[$slug]['erros'] = max(0, (int) ($row['erros_retrabalho'] ?? 0));
        $processos[$slug]['updated_at'] = $row['updated_at'] ?? null;

        if (!empty($processos[$slug]['updated_at']) && ($resumo['ultima_atualizacao'] === null || strtotime($processos[$slug]['updated_at']) > strtotime($resumo['ultima_atualizacao']))) {
            $resumo['ultima_atualizacao'] = $processos[$slug]['updated_at'];
        }
    }

    $scores = [];
    $prontos = [];
    foreach ($processos as $slug => $dados) {
        $nivel = (int) ($dados['nivel'] ?? 0);
        $meta = max(0, (int) ($dados['meta'] ?? 0));
        $uso = max(0, (int) ($dados['uso'] ?? 0));
        $suporte = min($uso, max(0, (int) ($dados['suporte'] ?? 0)));
        $erros = min($uso, max(0, (int) ($dados['erros'] ?? 0)));

        $nivelScore = ($nivel / 4) * 100;
        $usoScore = $meta > 0 ? min(100, ($uso / $meta) * 100) : 100;
        $autonomia = $uso > 0 ? max(0, min(100, (($uso - $suporte) / $uso) * 100)) : 0;
        $qualidade = $uso > 0 ? max(0, min(100, (($uso - $erros) / $uso) * 100)) : 0;
        $score = ($nivelScore * 0.4) + ($usoScore * 0.2) + ($autonomia * 0.2) + ($qualidade * 0.2);
        $pronto = $nivel >= 3 && $uso >= $meta && $autonomia >= 80 && $qualidade >= 85;

        $scores[] = $score;
        $prontos[$slug] = $pronto;
    }

    $resumo['score_geral'] = !empty($scores) ? (int) round(array_sum($scores) / count($scores)) : 0;
    $resumo['processos_prontos'] = count(array_filter($prontos));

    $coreReady = !empty($prontos['produtos']) && !empty($prontos['clientes']) && !empty($prontos['boleto']) && !empty($prontos['nota_fiscal']);
    $commercialReady = !empty($prontos['orcamento']) || !empty($prontos['pdv']);
    $globalReady = $coreReady && $commercialReady;

    if ($globalReady) {
        $resumo['status_texto'] = 'Pronto para encerrar';
        $resumo['status_cor'] = 'text-success';
    } elseif ($resumo['score_geral'] > 0) {
        $resumo['status_texto'] = 'Em evolucao';
        $resumo['status_cor'] = 'text-primary';
    }

    return $resumo;
}

$id_cliente = isset($_GET['id_cliente']) ? $_GET['id_cliente'] : null;


if (!$id_cliente) {
    header("Location: clientes.php");
    exit;
}



// 1. Busca os dados do cliente para o cabeçalho
$stmtCli = $pdo->prepare("SELECT fantasia, servidor, vendedor, ID_CLIENTE_API AS id_cliente_api FROM clientes WHERE id_cliente = ?");
$stmtCli->execute([$id_cliente]);
$cliente = $stmtCli->fetch();

if (!$cliente) {
    header("Location: clientes.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['importar_treinamento_api'])) {
    $idEventoApi = filter_var($_POST['api_agenda_id'] ?? null, FILTER_VALIDATE_INT);
    $idClienteLocal = (int) $id_cliente;

    try {
        $idClienteApi = trim((string) ($cliente['id_cliente_api'] ?? ''));
        if ($idClienteApi === '' || !ctype_digit($idClienteApi) || (int) $idClienteApi < 1 || !$idEventoApi || $idEventoApi < 1) {
            throw new RuntimeException('Cliente ou treinamento da API inválido.');
        }

        $arquivoCacheApi = __DIR__ . '/logs/gp_cache_treinamentos_cliente_' . $idClienteApi . '.json';
        $dadosCacheApi = is_file($arquivoCacheApi)
            ? json_decode((string) file_get_contents($arquivoCacheApi), true)
            : null;
        $eventoApi = null;
        foreach (($dadosCacheApi['treinamentos'] ?? []) as $treinamentoApi) {
            if (is_array($treinamentoApi) && (string) ($treinamentoApi['ID'] ?? '') === (string) $idEventoApi) {
                $eventoApi = $treinamentoApi;
                break;
            }
        }
        if (!$eventoApi || stripos((string) ($eventoApi['TIPOACOMP'] ?? ''), 'TREINAMENTO') === false) {
            throw new RuntimeException('Treinamento não encontrado na última consulta à API. Atualize a lista e tente novamente.');
        }

        $stmtJaImportado = $pdo->prepare('SELECT id_treinamento FROM treinamentos WHERE gestaopro_agenda_id = ? LIMIT 1');
        $stmtJaImportado->execute([$idEventoApi]);
        if ($stmtJaImportado->fetchColumn()) {
            header('Location: treinamentos_cliente.php?id_cliente=' . $idClienteLocal . '&api_importacao=duplicado');
            exit;
        }

        foreach (['gestaopro_agenda_id' => 'BIGINT NULL', 'gestaopro_agenda_usuario' => 'INT NULL'] as $coluna => $definicao) {
            $stmtColuna = $pdo->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'treinamentos' AND COLUMN_NAME = ? LIMIT 1");
            $stmtColuna->execute([$coluna]);
            if (!$stmtColuna->fetchColumn()) {
                $pdo->exec("ALTER TABLE treinamentos ADD COLUMN `{$coluna}` {$definicao}");
            }
        }

        $indicesTreinamentos = $pdo->query('SHOW INDEX FROM treinamentos')->fetchAll(PDO::FETCH_ASSOC);
        $temIndiceAgendaApi = false;
        foreach ($indicesTreinamentos as $indice) {
            if (($indice['Key_name'] ?? '') === 'uq_treinamentos_gestaopro_agenda') {
                $temIndiceAgendaApi = true;
                break;
            }
        }
        if (!$temIndiceAgendaApi) {
            try {
                $pdo->exec('ALTER TABLE treinamentos ADD UNIQUE KEY uq_treinamentos_gestaopro_agenda (gestaopro_agenda_usuario, gestaopro_agenda_id)');
            } catch (Throwable $e) {
                error_log('Não foi possível criar o índice único da agenda GestãoPRO: ' . $e->getMessage());
            }
        }

        $timezone = new DateTimeZone('America/Sao_Paulo');
        $dataOriginalApi = trim((string) ($eventoApi['DATA'] ?? ''));
        if ($dataOriginalApi === '') {
            throw new RuntimeException('O treinamento da API não possui uma data válida.');
        }
        $dataApi = new DateTimeImmutable($dataOriginalApi);
        $dataLocal = $dataApi->setTimezone($timezone)->format('Y-m-d');
        $horaApi = trim((string) ($eventoApi['HORA'] ?? ''));
        if (!preg_match('/^\d{1,2}:\d{2}$/', $horaApi)) {
            $horaRetornoApi = trim((string) ($eventoApi['HORAREAL_RETORNO'] ?? ''));
            $horaApi = $horaRetornoApi !== ''
                ? (new DateTimeImmutable($horaRetornoApi))->setTimezone($timezone)->format('H:i')
                : '00:00';
        }
        $dataTreinamento = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $dataLocal . ' ' . $horaApi, $timezone);
        if (!$dataTreinamento) {
            throw new RuntimeException('Não foi possível interpretar a data do treinamento da API.');
        }

        $realizado = strtoupper(trim((string) ($eventoApi['PENDENTE'] ?? ''))) === 'F';
        $statusTreinamento = $realizado ? 'RESOLVIDO' : 'PENDENTE';
        $tema = trim((string) ($eventoApi['DESCRICAO'] ?? '')) ?: 'Treinamento GestãoPRO #' . $idEventoApi;
        $observacoes = trim((string) ($eventoApi['NOTA'] ?? ''));

        $pdo->beginTransaction();
        $stmtInserirTreinamento = $pdo->prepare(
            "INSERT INTO treinamentos
                (id_cliente, id_contato, nome_contato, tema, status, treinamento_realizado,
                 data_treinamento, observacoes, gestaopro_agenda_id, gestaopro_agenda_usuario)
             VALUES (?, NULL, '', ?, ?, ?, ?, ?, ?, 53)"
        );
        $stmtInserirTreinamento->execute([
            $idClienteLocal,
            $tema,
            $statusTreinamento,
            1,
            $dataTreinamento->format('Y-m-d H:i:s'),
            $observacoes,
            $idEventoApi,
        ]);
        $pdo->commit();

        header('Location: treinamentos_cliente.php?id_cliente=' . $idClienteLocal . '&api_importacao=sucesso');
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Falha ao importar treinamento GestãoPRO: ' . $e->getMessage());
        $statusImportacao = $e instanceof PDOException && (string) $e->getCode() === '23000'
            ? 'duplicado'
            : 'erro';
        header('Location: treinamentos_cliente.php?id_cliente=' . $idClienteLocal . '&api_importacao=' . $statusImportacao);
        exit;
    }
}

// 2. Buscar contatos deste cliente específico
try {
    $stmtTest = $pdo->prepare("SHOW COLUMNS FROM contatos");
    $stmtTest->execute();
    $colunas = $stmtTest->fetchAll(PDO::FETCH_COLUMN);

    $colunas_disponiveis = [];
    if (in_array('nome', $colunas)) $colunas_disponiveis[] = 'nome';
    if (in_array('telefone', $colunas)) $colunas_disponiveis[] = 'telefone';
    if (in_array('celular', $colunas)) $colunas_disponiveis[] = 'celular';
    if (in_array('email', $colunas)) $colunas_disponiveis[] = 'email';
    if (in_array('telefone_ddd', $colunas)) $colunas_disponiveis[] = 'telefone_ddd';

    if (empty($colunas_disponiveis)) {
        $colunas_disponiveis[] = 'nome';
    }

    $query_contatos = "SELECT id_contato, " . implode(', ', $colunas_disponiveis) . " FROM contatos WHERE id_cliente = ? ORDER BY nome ASC";
    $stmtContatos = $pdo->prepare($query_contatos);
    $stmtContatos->execute([$id_cliente]);
    $contatos = $stmtContatos->fetchAll();
} catch (PDOException $e) {
    $stmtContatos = $pdo->prepare("SELECT id_contato, nome FROM contatos WHERE id_cliente = ? ORDER BY nome ASC");
    $stmtContatos->execute([$id_cliente]);
    $contatos = $stmtContatos->fetchAll();
}
$tem_contatos = !empty($contatos);

// 3. Busca todos os treinamentos
$stmt = $pdo->prepare("SELECT * FROM treinamentos WHERE id_cliente = ? ORDER BY data_treinamento DESC");
$stmt->execute([$id_cliente]);
$treinamentos = $stmt->fetchAll();
$idsTreinamentosApiSalvos = array_values(array_unique(array_filter(array_map(
    static fn(array $treinamento): string => trim((string) ($treinamento['gestaopro_agenda_id'] ?? '')),
    $treinamentos
))));

// 4. Busca observações do cliente
$stmtObs = $pdo->prepare("SELECT * FROM observacoes_cliente WHERE id_cliente = ? ORDER BY data_observacao DESC");
$stmtObs->execute([$id_cliente]);
$observacoes = $stmtObs->fetchAll();

// 5. Busca tarefas do cliente
$stmtTarefas = $pdo->prepare("SELECT * FROM tarefas WHERE id_cliente = ? ORDER BY COALESCE(data_entrega, '2099-12-31') DESC");
$stmtTarefas->execute([$id_cliente]);
$tarefas = $stmtTarefas->fetchAll();

// 6. Unificar tudo em uma Timeline (Visão 360°)
$timeline = [];

foreach ($treinamentos as $t) {
    $timeline[] = [
        'data' => $t['data_treinamento'],
        'tipo' => 'treinamento',
        'titulo' => $t['tema'],
        'status' => $t['status'],
        'conteudo' => $t['observacoes'],
        'original' => $t,
        'icone' => 'bi-journal-check',
        'cor' => '#4361ee'
    ];
}

foreach ($observacoes as $o) {
    $timeline[] = [
        'data' => $o['data_observacao'],
        'tipo' => 'observacao',
        'titulo' => $o['titulo'],
        'status' => $o['tipo'],
        'conteudo' => $o['conteudo'],
        'original' => $o,
        'icone' => 'bi-chat-left-text',
        'cor' => '#7209b7'
    ];
}

foreach ($tarefas as $ta) {
    $timeline[] = [
        'data' => $ta['data_entrega'] ?: $ta['data_criacao'] ?? date('Y-m-d H:i:s'), // Fallback if no creation date
        'tipo' => 'tarefa',
        'titulo' => $ta['titulo'],
        'status' => $ta['status'],
        'conteudo' => $ta['descricao'],
        'original' => $ta,
        'icone' => 'bi-clipboard-check',
        'cor' => '#f59e0b'
    ];
}

// Ordenar timeline por data DESC
usort($timeline, function($a, $b) {
    return strtotime($b['data']) - strtotime($a['data']);
});

// 7. Estatísticas
$total_treinamentos = count($treinamentos);
$treinamentos_realizados = 0;
$treinamentos_pendentes = 0;
$ultimo_treinamento = null;

if ($total_treinamentos > 0) {
    foreach ($treinamentos as $t) {
        $st = strtoupper($t['status'] ?? '');
        if ($st == 'REALIZADO' || $st == 'RESOLVIDO') {
            $treinamentos_realizados++;
        } elseif ($st == 'PENDENTE') {
            $treinamentos_pendentes++;
        }
    }
    $ultimo_treinamento = $treinamentos[0]['data_treinamento'] ?? null;
}

$resumo_treinamento_efetivo = obterResumoTreinamentoEfetivoCliente($pdo, (int) $id_cliente);

include 'header.php';
?>

<style>
/* // Design System Clean & Modern (Perplexity Style) */
:root {
    --bg-body: #f1f5f9;
    --bg-card: #ffffff;
    --border-color: #e2e8f0;
    --text-main: #1a202c;
    --text-muted: #64748b;
    --primary-light: rgba(67, 97, 238, 0.08);
    --success-light: rgba(16, 185, 129, 0.08);
    --purple-light: rgba(114, 9, 183, 0.08);
    --bg-observation: #f8fafc;
    --text-observation: #475569;
}

[data-theme="dark"] {
    --bg-body: #0d0e12;
    --bg-card: #14151a;
    --border-color: #2b2e35;
    --text-main: #f1f5f9;
    --text-muted: #94a3b8;
    --primary-light: rgba(67, 97, 238, 0.15);
    --success-light: rgba(16, 185, 129, 0.15);
    --purple-light: rgba(114, 9, 183, 0.15);
    --bg-observation: rgba(255, 255, 255, 0.03);
    --text-observation: #94a3b8;
}

body {
    background-color: var(--bg-body) !important;
    color: var(--text-main) !important;
}

/* Premium Header */
.modern-header {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 24px;
    padding: 2.5rem;
    margin-bottom: 2.5rem;
    box-shadow: 0 8px 32px rgba(0,0,0,0.3);
    position: relative;
    overflow: hidden;
}

.modern-header::before {
    content: '';
    position: absolute;
    top: 0;
    right: 0;
    width: 350px;
    height: 350px;
    background: radial-gradient(circle, var(--primary-light) 0%, transparent 70%);
    opacity: 0.5;
    z-index: 0;
}

.title-accent {
    color: var(--primary);
    background: linear-gradient(120deg, var(--primary), var(--purple));
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    font-weight: 800;
}

/* Stats Cards */
.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 1.5rem;
    margin-bottom: 3rem;
}

.stat-card-premium {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 20px;
    padding: 1.75rem;
    transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
    position: relative;
    text-align: center;
}

.stat-card-premium:hover {
    transform: translateY(-8px);
    border-color: var(--primary);
    box-shadow: 0 15px 30px rgba(0,0,0,0.4);
}

.stat-icon-circle {
    width: 56px;
    height: 56px;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.75rem;
    margin: 0 auto 1.5rem auto;
}

/* Timeline Type Badges */
.badge-type {
    font-size: 0.6rem;
    font-weight: 900;
    text-transform: uppercase;
    padding: 0.2rem 0.5rem;
    border-radius: 4px;
    margin-right: 8px;
}
.badge-treinamento { background: rgba(67, 97, 238, 0.1); color: #4361ee; }
.badge-observacao { background: rgba(114, 9, 183, 0.1); color: #7209b7; }
.badge-tarefa { background: rgba(245, 158, 11, 0.1); color: #f59e0b; }

/* Timeline Customization */
.timeline-container {
    position: relative;
    padding: 1rem 0;
}

.timeline-line {
    position: absolute;
    left: 20px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: var(--border-color);
    border-radius: 2px;
}

.timeline-item {
    position: relative;
    margin-bottom: 2.5rem;
    padding-left: 65px;
    opacity: 0;
    transform: translateY(20px);
}

.timeline-dot {
    position: absolute;
    left: 11px;
    top: 0;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: var(--bg-body);
    border: 4px solid var(--primary);
    z-index: 2;
    box-shadow: 0 0 0 5px var(--bg-body);
}

.timeline-card-premium {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: 22px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.timeline-card-premium:hover {
    border-color: var(--primary-light);
    transform: translateX(10px);
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
}

.timeline-header-premium {
    background: rgba(255,255,255,0.02);
    padding: 1.5rem;
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.timeline-footer-premium {
    background: rgba(0,0,0,0.15);
    padding: 1rem 1.5rem;
    border-top: 1px solid var(--border-color);
    color: var(--text-muted);
    font-size: 0.75rem;
}

/* Buttons and Inputs */
.btn-premium {
    padding: 0.8rem 1.8rem;
    border-radius: 12px;
    font-weight: 700;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 0.6rem;
    font-size: 0.9rem;
}

.btn-primary-premium { background: var(--primary); color: white; border: none; }
.btn-primary-premium:hover { background: #3a56d4; transform: translateY(-3px); box-shadow: 0 8px 20px rgba(67, 97, 238, 0.4); color: white;}

.btn-purple-premium { background: #7209b7; color: white; border: none; }
.btn-purple-premium:hover { background: #5a08a5; transform: translateY(-3px); box-shadow: 0 8px 20px rgba(114, 9, 183, 0.4); color: white;}

/* Modal & Form Fixes */
.modal-content {
    background-color: var(--bg-card) !important;
    border: 1px solid var(--border-color) !important;
    color: var(--text-main) !important;
    border-radius: 28px !important;
}

.form-control, .form-select {
    background-color: rgba(0,0,0,0.3) !important;
    border-color: var(--border-color) !important;
    color: var(--text-main) !important;
    padding: 0.8rem 1rem !important;
    border-radius: 14px !important;
}

.form-control:focus, .form-select:focus {
    background-color: rgba(0,0,0,0.4) !important;
    border-color: var(--primary) !important;
    box-shadow: 0 0 0 4px rgba(67, 97, 238, 0.15) !important;
}

.observation-card-premium {
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 18px;
    margin-bottom: 1.5rem;
    transition: all 0.3s;
}
.observation-card-premium:hover { border-color: #7209b7; background: rgba(114, 9, 183, 0.05); }

.observation-box-timeline {
    padding: 1.25rem;
    background: var(--bg-observation);
    border-radius: 14px;
    border-left: 4px solid var(--primary);
    margin-bottom: 1.5rem;
    color: var(--text-observation);
    font-size: 0.9rem;
    line-height: 1.6;
}

/* GSAP Helper */
.gsap-reveal { opacity: 0; transform: translateY(30px); }
</style>

<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.2/gsap.min.js"></script>

<div class="container-fluid px-lg-5 py-5">
    <!-- Premium Header -->
    <div class="modern-header gsap-reveal">
        <div class="position-relative z-1">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-4">
                <div>
                    <nav aria-label="breadcrumb">
                        <ol class="breadcrumb mb-2" style="font-size: 0.75rem;">
                            <li class="breadcrumb-item"><a href="clientes.php" class="text-decoration-none text-muted">Gestão</a></li>
                            <li class="breadcrumb-item active" aria-current="page">Ficha do Cliente</li>
                        </ol>
                    </nav>
                    <h2 class="fw-800 mb-1">Histórico: <span class="title-accent"><?= htmlspecialchars($cliente['fantasia']) ?></span></h2>
                    <div class="d-flex flex-wrap gap-4 mt-3">
                        <div class="text-muted small"><i class="bi bi-cpu me-1"></i> <span class="fw-bold">Servidor:</span> <?= htmlspecialchars($cliente['servidor'] ?: '---') ?></div>
                        <div class="text-muted small"><i class="bi bi-person-badge me-1"></i> <span class="fw-bold">Vendedor:</span> <?= htmlspecialchars($cliente['vendedor'] ?: '---') ?></div>
                        <div class="text-muted small"><i class="bi bi-fingerprint me-1"></i> <span class="fw-bold">ID:</span> #<?= $id_cliente ?></div>
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="relatorio_encerramento_implantacao.php?id_cliente=<?= (int) $id_cliente ?>" class="btn btn-outline-success btn-premium border-0">
                        <i class="bi bi-file-earmark-text"></i> Relatório de encerramento
                    </a>
                    <a href="treinamento_efetivo.php?id_cliente=<?= (int) $id_cliente ?>" class="btn btn-outline-primary btn-premium border-0">
                        <i class="bi bi-clipboard-data"></i> Treinamento Efetivo
                    </a>
                    <button class="btn-premium btn-primary-premium" data-bs-toggle="modal" data-bs-target="#modalTreinamento">
                        <i class="bi bi-plus-lg"></i> Novo Treinamento
                    </button>
                    <a href="clientes.php" class="btn btn-outline-secondary btn-premium border-0"><i class="bi bi-arrow-left"></i> Voltar</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid gsap-reveal">
        <div class="stat-card-premium">
            <div class="stat-icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="bi bi-journal-check"></i>
            </div>
            <div class="h2 fw-800 mb-1"><?= $total_treinamentos ?></div>
            <div class="text-muted small fw-bold text-uppercase letter-spacing-1">Sessões Totais</div>
        </div>
        <div class="stat-card-premium">
            <div class="stat-icon-circle bg-success bg-opacity-10 text-success">
                <i class="bi bi-check-circle"></i>
            </div>
            <div class="h2 fw-800 mb-1 text-success"><?= $treinamentos_realizados ?></div>
            <div class="text-muted small fw-bold text-uppercase letter-spacing-1">Concluídos</div>
        </div>
        <div class="stat-card-premium">
            <div class="stat-icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="bi bi-clock-history"></i>
            </div>
            <div class="h2 fw-800 mb-1 text-warning"><?= $treinamentos_pendentes ?></div>
            <div class="text-muted small fw-bold text-uppercase letter-spacing-1">Aguardando</div>
        </div>
        <a href="treinamento_efetivo.php?id_cliente=<?= (int) $id_cliente ?>" class="stat-card-premium text-decoration-none">
            <div class="stat-icon-circle bg-info bg-opacity-10 text-info">
                <i class="bi bi-clipboard-data"></i>
            </div>
            <div class="h2 fw-800 mb-1 <?= htmlspecialchars($resumo_treinamento_efetivo['status_cor'], ENT_QUOTES, 'UTF-8') ?>">
                <?= $resumo_treinamento_efetivo['tem_avaliacao'] ? $resumo_treinamento_efetivo['score_geral'] . '%' : '--' ?>
            </div>
            <div class="text-muted small fw-bold text-uppercase letter-spacing-1">Treinamento Efetivo</div>
            <div class="small mt-2 <?= htmlspecialchars($resumo_treinamento_efetivo['status_cor'], ENT_QUOTES, 'UTF-8') ?>">
                <?= htmlspecialchars($resumo_treinamento_efetivo['status_texto'], ENT_QUOTES, 'UTF-8') ?>
                <?php if ($resumo_treinamento_efetivo['tem_avaliacao']): ?>
                    <span class="d-block text-muted mt-1"><?= (int) $resumo_treinamento_efetivo['processos_prontos'] ?>/<?= (int) $resumo_treinamento_efetivo['processos_total'] ?> processos prontos</span>
                <?php else: ?>
                    <span class="d-block text-muted mt-1">Clique para iniciar a avaliacao</span>
                <?php endif; ?>
            </div>
        </a>

    </div>

    <div class="stat-card-premium mt-4 gsap-reveal" id="treinamentos-api-card">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h4 class="fw-800 mb-1">Treinamentos do GestãoPro</h4>
                <p class="text-muted small mb-0">Compare o histórico do sistema principal e importe as sessões que faltam neste cadastro.</p>
            </div>
            <button type="button" class="btn-premium btn-primary-premium" id="btn-atualizar-treinamentos-api" <?= ctype_digit(trim((string) ($cliente['id_cliente_api'] ?? ''))) && (int) $cliente['id_cliente_api'] > 0 ? '' : 'disabled' ?>>
                <i class="bi bi-arrow-repeat" id="icone-atualizar-treinamentos-api"></i> Atualizar treinamentos
            </button>
        </div>
        <?php
        $mensagensImportacaoApi = [
            'sucesso' => ['success', 'Treinamento importado para o sistema local.'],
            'duplicado' => ['warning', 'Este treinamento já está salvo no sistema local.'],
            'erro' => ['danger', 'Não foi possível importar o treinamento. Atualize a lista e tente novamente.'],
        ];
        $statusImportacaoApi = (string) ($_GET['api_importacao'] ?? '');
        if (isset($mensagensImportacaoApi[$statusImportacaoApi])):
        ?>
            <div class="alert alert-<?= $mensagensImportacaoApi[$statusImportacaoApi][0] ?> mt-3 mb-0" role="status"><?= htmlspecialchars($mensagensImportacaoApi[$statusImportacaoApi][1], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <div class="small text-muted mt-3" id="treinamentos-api-feedback" role="status">
            <?= ctype_digit(trim((string) ($cliente['id_cliente_api'] ?? ''))) && (int) $cliente['id_cliente_api'] > 0 ? 'Clique em “Atualizar treinamentos” para consultar o histórico da API.' : 'Este cliente não possui ID Cliente API cadastrado.' ?>
        </div>
        <div class="mt-3" id="treinamentos-api-lista"></div>
    </div>

    <!-- Timeline Area -->
    <div class="gsap-reveal mt-5">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="bg-primary bg-opacity-10 p-2 rounded-3">
                <i class="bi bi-calendar-range fs-4 text-primary"></i>
            </div>
            <h4 class="fw-800 mb-0">Jornada do Cliente</h4>
        </div>

        <?php if (!empty($timeline)): ?>
            <div class="timeline-container">
                <div class="timeline-line"></div>

                <?php foreach ($timeline as $index => $item):
                    $data_t = strtotime($item['data']);
                    $data_br = date('d/m/Y', $data_t);
                    $data_full = date('d/m/Y H:i', $data_t);
                    
                    $tipo = $item['tipo'];
                    $status = strtoupper($item['status'] ?? 'PENDENTE');
                    $cor = $item['cor'];
                    
                    // Lógica de cores baseada no tipo e status
                    $item_cor = $cor;
                    if ($tipo == 'treinamento') {
                        $isResolved = ($status == 'REALIZADO' || $status == 'RESOLVIDO');
                        $item_cor = $isResolved ? '#10b981' : ($status == 'PENDENTE' ? '#f59e0b' : ($status == 'CANCELADO' ? '#ef4444' : '#3b82f6'));
                    } elseif ($tipo == 'tarefa') {
                        $item_cor = ($status == 'CONCLUÍDA') ? '#10b981' : '#f59e0b';
                    }
                ?>
                    <div class="timeline-item">
                        <div class="timeline-dot" style="border-color: <?= $item_cor ?>;"></div>
                        <div class="timeline-card-premium">
                            <div class="timeline-header-premium">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="fw-800 text-main fs-5"><?= $data_br ?></div>
                                    <span class="badge-type badge-<?= $tipo ?>"><i class="bi <?= $item['icone'] ?> me-1"></i><?= $tipo ?></span>
                                    <span class="badge" style="background: <?= $item_cor ?>15; color: <?= $item_cor ?>; border: 1px solid <?= $item_cor ?>30; font-size: 0.65rem; padding: 0.4rem 0.8rem;">
                                        <?= strtoupper($item['status']) ?>
                                    </span>
                                </div>
                                
                                <div class="d-flex gap-2">
                                    <?php if ($tipo == 'treinamento'): ?>
                                        <button class="btn btn-sm btn-outline-secondary border-0 edit-treinamento-btn px-3"
                                            data-id="<?= $item['original']['id_treinamento'] ?>"
                                            data-data_treinamento="<?= $item['original']['data_treinamento'] ?>"
                                            data-tema="<?= htmlspecialchars($item['original']['tema']) ?>"
                                            data-status="<?= $item['original']['status'] ?>"
                                            data-id_contato="<?= $item['original']['id_contato'] ?>"
                                            data-google_event_link="<?= htmlspecialchars($item['original']['google_event_link']) ?>"
                                            data-observacoes="<?= htmlspecialchars($item['original']['observacoes']) ?>"
                                            style="background: rgba(255,255,255,0.03);">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                    <?php elseif ($tipo == 'tarefa'): ?>
                                        <a href="tarefas.php?filtro_cliente=<?= urlencode($cliente['fantasia']) ?>" class="btn btn-sm btn-outline-secondary border-0 px-3" style="background: rgba(255,255,255,0.03);">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="timeline-body p-4">
                                <h5 class="fw-800 mb-3 d-flex align-items-center gap-2">
                                    <i class="bi <?= $item['icone'] ?>" style="color: <?= $item_cor ?>;"></i>
                                    <?= htmlspecialchars($item['titulo']) ?>
                                </h5>
                                
                                <?php if (!empty($item['conteudo'])): ?>
                                    <div class="observation-box-timeline">
                                        <?= nl2br(htmlspecialchars($item['conteudo'])) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex flex-wrap gap-4 mt-3">
                                    <?php if ($tipo == 'treinamento'): ?>
                                        <?php 
                                            $nome_contato = '';
                                            if(!empty($item['original']['id_contato'])) {
                                                foreach($contatos as $cx) {
                                                    if($cx['id_contato'] == $item['original']['id_contato']) {
                                                        $nome_contato = $cx['nome'];
                                                    }
                                                }
                                            }
                                            if (empty($nome_contato) && !empty($item['original']['nome_contato'])) {
                                                $nome_contato = $item['original']['nome_contato'];
                                            }
                                            if($nome_contato): 
                                        ?>
                                            <div class="small text-muted"><i class="bi bi-person me-1"></i> <span class="fw-bold">Interlocutor:</span> <?= htmlspecialchars($nome_contato) ?></div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($item['original']['google_event_link'])): ?>
                                            <a href="<?= htmlspecialchars($item['original']['google_event_link']) ?>" target="_blank" class="small text-decoration-none text-primary fw-bold">
                                                <i class="bi bi-calendar2-event me-1"></i> Abrir na Agenda
                                            </a>
                                        <?php endif; ?>
                                    <?php elseif ($tipo == 'tarefa'): ?>
                                        <div class="small text-muted"><i class="bi bi-person-badge me-1"></i> <span class="fw-bold">Responsável:</span> <?= htmlspecialchars($item['original']['responsavel']) ?></div>
                                        <div class="small text-muted"><i class="bi bi-flag me-1"></i> <span class="fw-bold">Prioridade:</span> <?= htmlspecialchars($item['original']['prioridade']) ?></div>
                                    <?php elseif ($tipo == 'observacao'): ?>
                                        <div class="small text-muted"><i class="bi bi-person-check me-1"></i> <span class="fw-bold">Registrado por:</span> <?= htmlspecialchars($item['original']['registrado_por']) ?></div>
                                        <?php if(!empty($item['original']['tags'])): ?>
                                            <div class="small text-muted"><i class="bi bi-tags me-1"></i> <span class="fw-bold">Tags:</span> <?= htmlspecialchars($item['original']['tags']) ?></div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="timeline-footer-premium d-flex justify-content-between">
                                <span><?= strtoupper($tipo) ?> PROCESSO #<?= $item['original']['id_treinamento'] ?? $item['original']['id_tarefa'] ?? $item['original']['id_observacao'] ?></span>
                                <span><i class="bi bi-clock me-1"></i> <?= $data_full ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="stat-card-premium text-center py-5">
                <i class="bi bi-journal-x display-4 text-muted opacity-25 mb-3"></i>
                <h5 class="text-muted">Sem registros de atividades</h5>
                <p class="text-muted small mb-4">Este cliente ainda não iniciou sua jornada de treinamentos.</p>
                <button class="btn-premium btn-primary-premium" data-bs-toggle="modal" data-bs-target="#modalTreinamento">
                    <i class="bi bi-plus-lg"></i> Iniciar Jornada
                </button>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
(() => {
    const botao = document.getElementById('btn-atualizar-treinamentos-api');
    const feedback = document.getElementById('treinamentos-api-feedback');
    const lista = document.getElementById('treinamentos-api-lista');
    const icone = document.getElementById('icone-atualizar-treinamentos-api');
    if (!botao || !feedback || !lista || botao.disabled) return;

    const idClienteApi = <?= json_encode(trim((string) ($cliente['id_cliente_api'] ?? '')), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const idsSalvos = new Set(<?= json_encode($idsTreinamentosApiSalvos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>.map(String));
    const escapar = valor => String(valor == null ? '' : valor)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');

    function formatarData(valor) {
        const data = new Date(valor);
        return Number.isNaN(data.getTime()) ? 'Data não informada' : new Intl.DateTimeFormat('pt-BR', {
            timeZone: 'America/Sao_Paulo', day: '2-digit', month: '2-digit', year: 'numeric'
        }).format(data);
    }

    function formatarHora(evento) {
        const hora = String(evento.HORA || '');
        if (/^\d{1,2}:\d{2}$/.test(hora)) return hora;
        const data = new Date(evento.HORAREAL_RETORNO || '');
        return Number.isNaN(data.getTime()) ? '—' : new Intl.DateTimeFormat('pt-BR', {
            timeZone: 'America/Sao_Paulo', hour: '2-digit', minute: '2-digit'
        }).format(data);
    }

    function renderizarTreinamentos(resposta) {
        const todos = Array.isArray(resposta.dados?.treinamentos) ? resposta.dados.treinamentos : [];
        const treinamentosApi = todos.filter(evento => /treinamento/i.test(String(evento.TIPOACOMP || '')));
        const faltantes = treinamentosApi
            .filter(evento => evento.ID != null && !idsSalvos.has(String(evento.ID)))
            .sort((a, b) => String(b.DATA || '').localeCompare(String(a.DATA || '')));

        feedback.textContent = `${treinamentosApi.length} treinamento(s) encontrados na API · ${resposta.origem === 'cache' ? 'cache' : 'consulta atualizada'}${resposta.gerado_em ? ` · ${resposta.gerado_em}` : ''}`;
        if (!faltantes.length) {
            lista.innerHTML = '<div class="alert alert-success mb-0">Todos os treinamentos da API já estão salvos localmente.</div>';
            return;
        }

        lista.innerHTML = `<div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr><th>Data</th><th>Treinamento</th><th>Responsável</th><th>Status</th><th class="text-end">Ação</th></tr></thead>
            <tbody>${faltantes.map(evento => {
                const concluido = String(evento.PENDENTE || '').trim().toUpperCase() === 'F';
                const status = concluido
                    ? '<span class="badge bg-success">Concluído</span>'
                    : '<span class="badge bg-warning text-dark">Pendente</span>';
                const data = `${formatarData(evento.DATA)} ${formatarHora(evento)}`;
                return `<tr>
                    <td class="text-nowrap">${escapar(data)}</td>
                    <td class="fw-semibold">${escapar(evento.DESCRICAO || 'Treinamento sem descrição')}<div class="small text-muted">Evento API #${escapar(evento.ID)}</div></td>
                    <td>${escapar(evento.RESPONSAVEL || 'Não informado')}</td>
                    <td>${status}</td>
                    <td class="text-end"><form method="post" action="treinamentos_cliente.php?id_cliente=<?= (int) $id_cliente ?>" class="m-0">
                        <input type="hidden" name="api_agenda_id" value="${escapar(evento.ID)}">
                        <button type="submit" name="importar_treinamento_api" value="1" class="btn btn-sm btn-outline-primary"><i class="bi bi-download me-1"></i>Salvar no local</button>
                    </form></td>
                </tr>`;
            }).join('')}</tbody>
        </table></div>`;
    }

    botao.addEventListener('click', async () => {
        botao.disabled = true;
        icone.classList.add('spin');
        feedback.textContent = 'Consultando todos os treinamentos no GestãoPro...';
        lista.replaceChildren();
        try {
            const parametros = new URLSearchParams({endpoint: 'treinamentos_cliente', id_cliente_api: idClienteApi, forcar: '1'});
            const resposta = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                cache: 'no-store'
            });
            const dados = await resposta.json();
            if (!resposta.ok || !dados.sucesso) throw new Error(dados.erro || 'Falha ao consultar os treinamentos.');
            renderizarTreinamentos(dados);
        } catch (erro) {
            feedback.textContent = erro.message || 'Não foi possível consultar os treinamentos da API.';
            lista.innerHTML = '<div class="alert alert-danger mb-0">Os dados locais continuam disponíveis. Tente atualizar novamente.</div>';
        } finally {
            botao.disabled = false;
            icone.classList.remove('spin');
        }
    });
})();
</script>



<!-- MODAL PARA AGENDAR/EDITAR TREINAMENTO -->
<div class="modal fade" id="modalTreinamento" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="salvar_treinamento.php" class="modal-content">
            <input type="hidden" name="id_cliente" value="<?= $id_cliente ?>">
            <input type="hidden" name="id_treinamento" id="id_treinamento">
            <div class="modal-header border-0 p-4">
                <h5 class="fw-800 mb-0" id="modalTitle">Agendar Treinamento</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 pt-0">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Apoio Técnico ao Cliente</label>
                    <input type="text" class="form-control" value="<?= htmlspecialchars($cliente['fantasia']) ?>" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Selecione o Contato</label>
                    <?php if ($tem_contatos): ?>
                    <select name="id_contato" id="id_contato" class="form-select">
                        <option value="">Selecione o contato...</option>
                        <?php foreach($contatos as $cx): ?>
                            <option value="<?= $cx['id_contato'] ?>"><?= htmlspecialchars($cx['nome'] ?? '---') ?> (<?= ($cx['celular'] ?? '') ?: ($cx['telefone'] ?? '') ?: 'S/ Tel' ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <?php else: ?>
                    <div class="alert alert-warning d-flex align-items-center gap-2 mb-0" style="border-radius: 14px; font-size: 0.85rem;">
                        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
                        <div>
                            <strong>Sem contatos cadastrados</strong> para este cliente.<br>
                            <a href="contatos.php" class="alert-link" target="_blank">Cadastrar contato agora</a> ou continue sem selecionar.
                        </div>
                    </div>
                    <input type="hidden" name="id_contato" id="id_contato" value="">
                    <?php endif; ?>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Módulo/Tema</label>
                    <select name="tema" id="tema" class="form-select" required>
                        <option value="INSTALAÇÃO SISTEMA">INSTALAÇÃO SISTEMA</option>
                        <option value="CADASTROS/ESTOQUE">CADASTROS/ESTOQUE</option>
                        <option value="VENDAS">VENDAS</option>
                        <option value="COMPRAS">COMPRAS</option>
                        <option value="FATURAMENTO/NF">FATURAMENTO/NF</option>
                        <option value="FINANCEIRO/CAIXA">FINANCEIRO/CAIXA</option>
                        <option value="PRODUÇÃO/OS">PRODUÇÃO/OS</option>
                        <option value="RELATÓRIOS">RELATÓRIOS</option>
                        <option value="ATENDIMENTOS">ATENDIMENTOS</option>
                        <option value="DUVIDAS">DUVIDAS</option>
                    </select>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Data e Horário</label>
                        <input type="datetime-local" name="data_treinamento" id="data_treinamento" class="form-control" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold text-muted">Status Atual</label>
                        <select name="status" id="status" class="form-select">
                            <option value="PENDENTE">PENDENTE</option>
                            <option value="AGENDADO">AGENDADO</option>
                            <option value="REALIZADO">REALIZADO</option>
                            <option value="CANCELADO">CANCELADO</option>
                            <option value="Resolvido">Resolvido</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Link Google Agenda</label>
                    <input type="url" name="google_event_link" id="google_event_link" class="form-control" placeholder="https://...">
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-bold text-muted">Minuta / Observações</label>
                    <textarea name="observacoes" id="observacoes" class="form-control" rows="3"></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 p-4">
                <button type="button" class="btn btn-black text-muted fw-bold" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-premium btn-primary-premium">Processar Registro</button>
            </div>
        </form>
    </div>
</div>

<script>
    // GSAP Entrance Animations
    document.addEventListener('DOMContentLoaded', function() {
        gsap.to(".gsap-reveal", {
            opacity: 1,
            y: 0,
            duration: 0.8,
            stagger: 0.15,
            ease: "power2.out"
        });

        gsap.to(".timeline-item", {
            opacity: 1,
            y: 0,
            duration: 0.6,
            stagger: 0.1,
            ease: "power2.out",
            delay: 0.5
        });

        // Setup edit buttons
        document.querySelectorAll('.edit-treinamento-btn').forEach(btn => {
            btn.addEventListener('click', function() {
                const data = this.dataset;
                document.getElementById('modalTitle').innerText = 'Editar Registro';
                document.getElementById('id_treinamento').value = data.id;
                document.getElementById('tema').value = data.tema;
                document.getElementById('status').value = data.status || 'PENDENTE';
                document.getElementById('id_contato').value = data.id_contato || '';
                document.getElementById('google_event_link').value = data.google_event_link || '';
                document.getElementById('observacoes').value = data.observacoes || '';
                
                if (data.data_treinamento) {
                    const d = data.data_treinamento.replace(' ', 'T').slice(0, 16);
                    document.getElementById('data_treinamento').value = d;
                }

                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalTreinamento')).show();
            });
        });
    });

    const modalTreinamento = document.getElementById('modalTreinamento');
    if (modalTreinamento) {
        modalTreinamento.addEventListener('hidden.bs.modal', function () {
            document.getElementById('id_treinamento').value = '';
            document.getElementById('modalTitle').innerText = 'Agendar Treinamento';
            document.getElementById('observacoes').value = '';
        });
    }
</script>

<?php include 'footer.php'; ?>
