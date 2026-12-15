<?php
date_default_timezone_set('America/Sao_Paulo');
require_once __DIR__ . '/config.php';

function relatorioEncerramentoEsc($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function relatorioEncerramentoData($valor): ?DateTimeImmutable
{
    $valor = trim((string) $valor);
    if ($valor === '' || $valor === '0000-00-00' || $valor === '0000-00-00 00:00:00') {
        return null;
    }

    try {
        return new DateTimeImmutable($valor);
    } catch (Throwable $e) {
        return null;
    }
}

function relatorioEncerramentoFormatarData($valor, bool $comHora = false): string
{
    $data = relatorioEncerramentoData($valor);
    return $data ? $data->format($comHora ? 'd/m/Y H:i' : 'd/m/Y') : 'Não informada';
}

function relatorioEncerramentoFormatarUso($valor, bool $mensal = false): string
{
    if ($valor === null || $valor === '') {
        return '—';
    }

    $texto = trim((string) $valor);
    if ($mensal && preg_match('/^-?\d+(?:[.,]\d+)?$/', $texto)) {
        $numero = (float) str_replace(',', '.', $texto);
        $casas = floor($numero) === $numero ? 0 : 1;
        return number_format($numero, $casas, ',', '.');
    }

    foreach (['!d/m/Y H:i:s', '!d/m/Y H:i', '!d/m/Y', '!Y-m-d H:i:s', '!Y-m-d H:i', '!Y-m-d'] as $formato) {
        $data = DateTimeImmutable::createFromFormat($formato, $texto);
        if ($data instanceof DateTimeImmutable) {
            return $data->format($formato === '!d/m/Y' || $formato === '!Y-m-d' ? 'd/m/Y' : 'd/m/Y H:i');
        }
    }

    try {
        $data = new DateTimeImmutable($texto);
        return $data->format(preg_match('/\d{1,2}:\d{2}/', $texto) ? 'd/m/Y H:i' : 'd/m/Y');
    } catch (Throwable $e) {
        // Mantém o valor original quando a API retorna texto não relacionado a data.
    }

    return $texto;
}

function relatorioEncerramentoExtrairChamados($valor): array
{
    if (!is_array($valor)) {
        return [];
    }

    if (isset($valor['ID']) || isset($valor['id']) || isset($valor['ID_CHAMADO']) || isset($valor['id_chamado'])) {
        return [$valor];
    }

    $chamados = [];
    foreach ($valor as $item) {
        if (is_array($item)) {
            $chamados = array_merge($chamados, relatorioEncerramentoExtrairChamados($item));
        }
    }

    return $chamados;
}

function relatorioChamadoResolvido($status): bool
{
    $status = mb_strtolower(trim((string) $status), 'UTF-8');
    return strpos($status, 'resol') !== false
        || strpos($status, 'encerr') !== false
        || strpos($status, 'conclu') !== false
        || strpos($status, 'enviado atualiza') !== false;
}

$idCliente = filter_input(INPUT_GET, 'id_cliente', FILTER_VALIDATE_INT);
if (!$idCliente || $idCliente < 1) {
    http_response_code(400);
    exit('Cliente inválido.');
}

$stmtCliente = $pdo->prepare(
    'SELECT id_cliente, fantasia, servidor, vendedor, status, data_inicio, data_fim,
            data_previsao_encerramento, recursos, plano, num_licencas,
            ID_CLIENTE_API AS id_cliente_api
     FROM clientes WHERE id_cliente = ? LIMIT 1'
);
$stmtCliente->execute([$idCliente]);
$cliente = $stmtCliente->fetch(PDO::FETCH_ASSOC);
if (!$cliente) {
    http_response_code(404);
    exit('Cliente não encontrado.');
}

$inicio = relatorioEncerramentoData($cliente['data_inicio']);
$fim = relatorioEncerramentoData($cliente['data_fim']);
$periodoAte = $fim ? $fim->setTime(23, 59, 59) : (new DateTimeImmutable('today'))->setTime(23, 59, 59);
$periodoValido = $inicio instanceof DateTimeImmutable && $periodoAte >= $inicio;
$diasImplantacao = $periodoValido ? $inicio->diff($periodoAte)->days : null;
$implantacaoAtiva = !$fim && strtoupper((string) $cliente['status']) === 'EM ANDAMENTO';

$stmtTreinamentos = $pdo->prepare(
        'SELECT t.id_treinamento, t.data_treinamento, t.data_treinamento_encerrado,
            t.tema, t.status, t.treinamento_realizado, t.observacoes,
            t.tipo_pendencia_encerramento, t.observacao_encerramento, t.nome_contato,
            t.gestaopro_agenda_id,
            co.nome AS contato_nome
     FROM treinamentos t
     LEFT JOIN contatos co ON co.id_contato = t.id_contato
     WHERE t.id_cliente = ?
     ORDER BY t.data_treinamento DESC, t.id_treinamento DESC'
);
$stmtTreinamentos->execute([$idCliente]);
$treinamentos = $stmtTreinamentos->fetchAll(PDO::FETCH_ASSOC);
$totalTreinamentosRegistrados = count($treinamentos);

$contagemTreinamentos = [
    'planejados' => 0,
    'realizados' => 0,
    'nao_realizados' => 0,
    'pendentes' => 0,
    'encerrados_administrativamente' => 0,
    'fora_periodo' => 0,
    'sem_data' => 0,
];
$temas = [];
$linhasTreinamentos = [];

foreach ($treinamentos as $treinamento) {
    $dataTreinamento = relatorioEncerramentoData($treinamento['data_treinamento']);
    $dentroPeriodo = $periodoValido
        && $dataTreinamento
        && $dataTreinamento >= $inicio
        && $dataTreinamento <= $periodoAte;
    $situacaoPeriodo = !$dataTreinamento
        ? 'Sem data'
        : (!$inicio ? 'Início não informado' : ($dentroPeriodo ? 'Implantação' : ($dataTreinamento < $inicio ? 'Antes' : 'Após')));
    $statusTreinamento = strtoupper(trim((string) $treinamento['status']));
    $observacoesTreinamento = (string) ($treinamento['observacoes'] ?? '');
    $encerramentoAutomatico = strpos($observacoesTreinamento, 'Encerrado automaticamente por conclusao da implantacao') !== false
        || strpos($observacoesTreinamento, 'Encerrado automaticamente por cancelamento da implantacao') !== false;

    if ($dentroPeriodo) {
        $contagemTreinamentos['planejados']++;
        $tema = trim((string) $treinamento['tema']) ?: 'Sem tema informado';
        if (!isset($temas[$tema])) {
            $temas[$tema] = ['total' => 0, 'realizados' => 0];
        }
        $temas[$tema]['total']++;

        if ($encerramentoAutomatico) {
            $contagemTreinamentos['encerrados_administrativamente']++;
        } elseif ($statusTreinamento === 'PENDENTE') {
            $contagemTreinamentos['pendentes']++;
        } elseif ($statusTreinamento === 'RESOLVIDO' && (int) $treinamento['treinamento_realizado'] === 0) {
            $contagemTreinamentos['nao_realizados']++;
        } elseif ($statusTreinamento === 'RESOLVIDO') {
            $contagemTreinamentos['realizados']++;
            $temas[$tema]['realizados']++;
        }
    } elseif (!$dataTreinamento) {
        $contagemTreinamentos['sem_data']++;
    } else {
        $contagemTreinamentos['fora_periodo']++;
    }

    $linhasTreinamentos[] = [
        'treinamento' => $treinamento,
        'situacao_periodo' => $situacaoPeriodo,
        'encerramento_automatico' => $encerramentoAutomatico,
    ];
}

uksort($temas, static function ($a, $b) use ($temas): int {
    return ($temas[$b]['total'] <=> $temas[$a]['total']) ?: strcasecmp($a, $b);
});
$taxaRealizacao = $contagemTreinamentos['planejados'] > 0
    ? round($contagemTreinamentos['realizados'] / $contagemTreinamentos['planejados'] * 100, 1)
    : null;
$totalFinalizados = $contagemTreinamentos['realizados'] + $contagemTreinamentos['nao_realizados'];
$taxaConclusaoSessoesFinalizadas = $totalFinalizados > 0
    ? round($contagemTreinamentos['realizados'] / $totalFinalizados * 100, 1)
    : null;

$processos = [
    'produtos' => 'Produtos',
    'clientes' => 'Clientes',
    'orcamento' => 'Orçamento',
    'pdv' => 'Venda no PDV',
    'boleto' => 'Boleto',
    'nota_fiscal' => 'Nota fiscal',
    'customizacoes' => 'Customizações solicitadas',
];
$avaliacoes = [];
$erroAvaliacao = false;
try {
    $stmtAvaliacao = $pdo->prepare(
        'SELECT processo, utiliza_modulo, nivel, meta_minima, uso_real,
                operacoes_suporte, erros_retrabalho, updated_at
         FROM treinamento_efetivo_cliente WHERE id_cliente = ?'
    );
    $stmtAvaliacao->execute([$idCliente]);
    foreach ($stmtAvaliacao->fetchAll(PDO::FETCH_ASSOC) as $avaliacao) {
        if (isset($processos[$avaliacao['processo']])) {
            $avaliacoes[$avaliacao['processo']] = $avaliacao;
        }
    }
} catch (Throwable $e) {
    $erroAvaliacao = true;
}

$linhasAvaliacao = [];
$scoreGeral = 0;
$processosAplicaveis = 0;
$processosProntos = 0;
foreach ($processos as $slug => $nomeProcesso) {
    if (!isset($avaliacoes[$slug])) {
        continue;
    }
    $avaliacao = $avaliacoes[$slug];
    $aplicavel = (int) $avaliacao['utiliza_modulo'] === 1;
    $nivel = max(0, min(4, (int) $avaliacao['nivel']));
    $meta = max(0, (int) $avaliacao['meta_minima']);
    $uso = max(0, (int) $avaliacao['uso_real']);
    $suporte = max(0, min($uso, (int) $avaliacao['operacoes_suporte']));
    $erros = max(0, min($uso, (int) $avaliacao['erros_retrabalho']));
    $autonomia = $uso > 0 ? round(($uso - $suporte) / $uso * 100, 1) : 0;
    $qualidade = $uso > 0 ? round(($uso - $erros) / $uso * 100, 1) : 0;
    $nivelScore = $nivel / 4 * 100;
    $usoScore = $meta > 0 ? min(100, $uso / $meta * 100) : 100;
    $scoreProcesso = ($nivelScore * 0.4) + ($usoScore * 0.2) + ($autonomia * 0.2) + ($qualidade * 0.2);
    $pronto = $aplicavel && $nivel >= 3 && $uso >= $meta && $autonomia >= 80 && $qualidade >= 85;

    if ($aplicavel) {
        $processosAplicaveis++;
        $scoreGeral += $scoreProcesso;
        if ($pronto) {
            $processosProntos++;
        }
    }

    $linhasAvaliacao[] = [
        'nome' => $nomeProcesso,
        'aplicavel' => $aplicavel,
        'nivel' => $nivel,
        'meta' => $meta,
        'uso' => $uso,
        'suporte' => $suporte,
        'erros' => $erros,
        'autonomia' => $autonomia,
        'qualidade' => $qualidade,
        'score' => $scoreProcesso,
        'pronto' => $pronto,
    ];
}
$linhasAvaliacao = array_merge(
    array_filter($linhasAvaliacao, static fn(array $linha): bool => $linha['aplicavel']),
    array_filter($linhasAvaliacao, static fn(array $linha): bool => !$linha['aplicavel'])
);
$scoreGeral = $processosAplicaveis > 0 ? round($scoreGeral / $processosAplicaveis) : null;
$coberturaAvaliacao = count($avaliacoes) > 0
    ? round(min(100, count($avaliacoes) / count($processos) * 100))
    : 0;
$ultimaAvaliacao = null;
foreach ($avaliacoes as $avaliacao) {
    $dataAtualizacao = relatorioEncerramentoData($avaliacao['updated_at'] ?? null);
    if ($dataAtualizacao && (!$ultimaAvaliacao || $dataAtualizacao > $ultimaAvaliacao)) {
        $ultimaAvaliacao = $dataAtualizacao;
    }
}

$chamados = [];
$origemChamados = 'Sem ID da API cadastrado';
if (!empty($cliente['id_cliente_api'])) {
    $idApiChamados = trim((string) $cliente['id_cliente_api']);
    $arquivoCacheChamados = ctype_digit($idApiChamados)
        ? __DIR__ . '/logs/gp_cache_chamados_cliente_' . $idApiChamados . '.json'
        : '';

    if ($arquivoCacheChamados !== '' && is_file($arquivoCacheChamados)) {
        $cacheChamados = json_decode((string) file_get_contents($arquivoCacheChamados), true);
        if (is_array($cacheChamados) && is_array($cacheChamados['chamados'] ?? null)) {
            $chamadosApi = relatorioEncerramentoExtrairChamados($cacheChamados['chamados']);
            $idsChamados = [];
            foreach ($chamadosApi as $chamadoApi) {
                $idChamadoApi = $chamadoApi['ID'] ?? $chamadoApi['id'] ?? $chamadoApi['ID_CHAMADO'] ?? $chamadoApi['id_chamado'] ?? null;
                if ($idChamadoApi !== null && isset($idsChamados[(string) $idChamadoApi])) {
                    continue;
                }
                if ($idChamadoApi !== null) {
                    $idsChamados[(string) $idChamadoApi] = true;
                }

                $chamados[] = [
                    'id_chamado_api' => $idChamadoApi,
                    'status_chamado' => $chamadoApi['CHAMADO_STATUS'] ?? $chamadoApi['STATUS_CHAMADO'] ?? $chamadoApi['STATUS'] ?? 'Sem status',
                    'tipo_acompanhamento' => $chamadoApi['TIPOACOMP'] ?? $chamadoApi['TIPO_ACOMPANHAMENTO'] ?? 'Sem assunto informado',
                    'descricao_problema' => $chamadoApi['DESCRICAO'] ?? $chamadoApi['DESCRICAO_PROBLEMA'] ?? '',
                    'data_chamado' => $chamadoApi['DATA'] ?? $chamadoApi['DATA_ABERTURA'] ?? $chamadoApi['data_abertura'] ?? null,
                    'data_prev_retorno' => $chamadoApi['DATAREAL_RETORNO'] ?? $chamadoApi['DATA_PREV_RETORNO'] ?? null,
                    'responsavel' => $chamadoApi['RESPONSAVEL'] ?? null,
                    'data_importacao' => date('Y-m-d H:i:s', filemtime($arquivoCacheChamados)),
                ];
            }

            $origemChamados = 'GestaoPRO' . ($chamados ? ' - cache atualizado em ' . date('d/m/Y H:i', filemtime($arquivoCacheChamados)) : ' - sem registros');
        }
    }

    if (!$chamados) {
        try {
            $stmtChamados = $pdo->prepare(
                'SELECT id_chamado_api, status_chamado, tipo_acompanhamento,
                        descricao_problema, data_prev_retorno, responsavel, data_importacao
                 FROM chamados_espelho_local WHERE id_cliente_api = ? ORDER BY data_importacao DESC, id_chamado_api DESC'
            );
            $stmtChamados->execute([$cliente['id_cliente_api']]);
            $chamados = $stmtChamados->fetchAll(PDO::FETCH_ASSOC);
            $origemChamados = $chamados ? 'Espelho local' : ($arquivoCacheChamados !== '' && is_file($arquivoCacheChamados) ? 'GestaoPRO e espelho local sem registros' : 'Espelho local');
        } catch (Throwable $e) {
            $origemChamados = 'GestaoPRO / espelho local indisponiveis';
        }
    }
}
usort($chamados, static function (array $a, array $b): int {
    $dataA = relatorioEncerramentoData($a['data_chamado'] ?? null)
        ?? relatorioEncerramentoData($a['data_importacao'] ?? null);
    $dataB = relatorioEncerramentoData($b['data_chamado'] ?? null)
        ?? relatorioEncerramentoData($b['data_importacao'] ?? null);
    $timestampA = $dataA ? $dataA->getTimestamp() : 0;
    $timestampB = $dataB ? $dataB->getTimestamp() : 0;

    return ($timestampB <=> $timestampA)
        ?: ((int) ($b['id_chamado_api'] ?? 0) <=> (int) ($a['id_chamado_api'] ?? 0));
});
$chamadosExibidos = array_slice($chamados, 0, 4);
$contagemChamados = ['total' => count($chamados), 'concluidos' => 0, 'pendentes' => 0, 'cancelados' => 0, 'outros' => 0];
$tiposChamados = [];
foreach ($chamados as $chamado) {
    $status = mb_strtolower(trim((string) $chamado['status_chamado']), 'UTF-8');
    if (strpos($status, 'cancel') !== false) {
        $contagemChamados['cancelados']++;
    } elseif (relatorioChamadoResolvido($status)) {
        $contagemChamados['concluidos']++;
    } elseif (preg_match('/aguard|pendente|fila|desenvolv|suporte|teste|autoriz|cliente|enviado|atualiz|abert|andamento|atendimento|novo/u', $status)) {
        $contagemChamados['pendentes']++;
    } else {
        $contagemChamados['outros']++;
    }
    $tipo = trim((string) $chamado['tipo_acompanhamento']) ?: 'Sem assunto informado';
    $tiposChamados[$tipo] = ($tiposChamados[$tipo] ?? 0) + 1;
}
arsort($tiposChamados);

$observacoes = [];
try {
    $stmtObservacoes = $pdo->prepare(
        'SELECT titulo, conteudo, tipo, tags, registrado_por, data_observacao
         FROM observacoes_cliente
         WHERE id_cliente = ? AND data_observacao BETWEEN ? AND ?
         ORDER BY data_observacao DESC'
    );
    $stmtObservacoes->execute([
        $idCliente,
        $inicio ? $inicio->format('Y-m-d 00:00:00') : '1000-01-01 00:00:00',
        $periodoAte->format('Y-m-d H:i:s'),
    ]);
    $observacoes = $stmtObservacoes->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $observacoes = [];
}

$pendencias = [];
try {
    $stmtPendencias = $pdo->prepare(
        'SELECT p.id_pendencia, p.id_treinamento, p.status_pendencia,
                p.observacao_finalizacao, p.referencia_chamado,
                p.observacao_conclusao, p.data_criacao, p.data_conclusao, t.tema
         FROM pendencias_treinamentos p
         LEFT JOIN treinamentos t ON t.id_treinamento = p.id_treinamento
         WHERE p.id_cliente = ?
         ORDER BY (p.status_pendencia = \'ABERTA\') DESC, p.data_criacao DESC'
    );
    $stmtPendencias->execute([$idCliente]);
    $pendencias = $stmtPendencias->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $pendencias = [];
}
$pendenciasAbertas = count(array_filter($pendencias, static function ($pendencia): bool {
    return strtoupper((string) $pendencia['status_pendencia']) === 'ABERTA';
}));

$idClienteApi = trim((string) ($cliente['id_cliente_api'] ?? ''));
$usoApi = [];
$ambienteApi = [];
$usoAtualizadoEm = null;
$ambienteAtualizadoEm = null;
$usoCacheExiste = false;
$ambienteCacheExiste = false;
if ($idClienteApi !== '' && ctype_digit($idClienteApi)) {
    $arquivoUso = __DIR__ . '/logs/gp_cache_uso_cli_' . $idClienteApi . '_30.json';
    if (is_file($arquivoUso)) {
        $cacheUso = json_decode((string) file_get_contents($arquivoUso), true);
        if (is_array($cacheUso)) {
            $usoApi = is_array($cacheUso['utilizacao_mesa'] ?? null) ? $cacheUso['utilizacao_mesa'] : $cacheUso;
            $usoCacheExiste = !empty($usoApi['ultimas']) || !empty($usoApi['mes']);
            $usoAtualizadoEm = $usoApi['lidoEm'] ?? date('Y-m-d H:i:s', filemtime($arquivoUso));
        }
    }

    $arquivoAmbiente = __DIR__ . '/logs/gp_cache_detalhes_cliente_' . $idClienteApi . '.json';
    if (is_file($arquivoAmbiente)) {
        $dadosAmbiente = json_decode((string) file_get_contents($arquivoAmbiente), true);
        if (is_array($dadosAmbiente)) {
            $ambienteApi = $dadosAmbiente;
            $ambienteCacheExiste = true;
            $ambienteAtualizadoEm = date('Y-m-d H:i:s', filemtime($arquivoAmbiente));
        }
    }
}

$licencasGestaoPro = array_key_exists('NUMLIC', $ambienteApi) || array_key_exists('NUMLIC_GPT', $ambienteApi)
    ? (int) ($ambienteApi['NUMLIC'] ?? 0) + (int) ($ambienteApi['NUMLIC_GPT'] ?? 0)
    : ($cliente['num_licencas'] ?? null);
$ambienteCabecalho = [
    ['Versão', $ambienteApi['VERSAO'] ?? null],
    ['Servidor', $ambienteApi['SERVIDOR'] ?? ($cliente['servidor'] ?? null)],
    ['Plano', $ambienteApi['PLANO'] ?? ($cliente['plano'] ?? null)],
    ['Licenças GestãoPRO', $licencasGestaoPro],
    ['Início da implantação', $ambienteApi['DATA_INICIO'] ?? ($cliente['data_inicio'] ?? null)],
    ['Última atualização', $ambienteApi['DATA_ATUALIZACAO'] ?? null],
    ['Último treinamento', $treinamentos[0]['data_treinamento'] ?? ($ambienteApi['ULTIMO_TREINAMENTO'] ?? null)],
];
$ultimasLabels = [
    'clientes' => 'Clientes', 'fornecedores' => 'Fornecedores', 'nfs' => 'Notas fiscais',
    'orcamentos' => 'Orçamentos', 'pagar' => 'Contas a pagar', 'pedidos' => 'Pedidos',
    'produtos' => 'Produtos', 'receber' => 'Contas a receber',
];
$mesLabels = ['financeiro' => 'Financeiro', 'nfs' => 'Notas fiscais', 'orcamentos' => 'Orçamentos', 'pedidos' => 'Pedidos'];
$ultimasMovimentacoes = is_array($usoApi['ultimas'] ?? null) ? $usoApi['ultimas'] : [];
$resumoMes = is_array($usoApi['mes'] ?? null) ? $usoApi['mes'] : [];

$recursos = array_values(array_filter(array_map('trim', explode(',', (string) ($cliente['recursos'] ?? '')))));
$isPdf = isset($_GET['exportar']) && $_GET['exportar'] === 'pdf';
$isHtml = isset($_GET['exportar']) && $_GET['exportar'] === 'html';
$dataEmissao = new DateTimeImmutable();
$estiloRelatorio = file_get_contents(__DIR__ . '/css/relatorio-encerramento.css') ?: '';

ob_start();
$segmentosTreinamento = [
    ['quantidade' => $contagemTreinamentos['realizados'], 'classe' => 'seg-ok', 'rotulo' => 'Realizados'],
    ['quantidade' => $contagemTreinamentos['nao_realizados'], 'classe' => 'seg-bad', 'rotulo' => 'Nao realizados'],
    ['quantidade' => $contagemTreinamentos['pendentes'], 'classe' => 'seg-warn', 'rotulo' => 'Pendentes'],
    ['quantidade' => $contagemTreinamentos['encerrados_administrativamente'], 'classe' => 'seg-neutral', 'rotulo' => 'Encerrados administrativamente'],
];
$totalSegmentosTreinamento = array_sum(array_column($segmentosTreinamento, 'quantidade'));
if ($contagemTreinamentos['planejados'] > $totalSegmentosTreinamento) {
    $segmentosTreinamento[] = ['quantidade' => $contagemTreinamentos['planejados'] - $totalSegmentosTreinamento, 'classe' => 'seg-neutral', 'rotulo' => 'Outras situacoes'];
}
$dadosImportacaoChamados = $chamados[0]['data_importacao'] ?? null;
?>
<nav class="report-nav noprint" aria-label="Navegacao do relatorio">
    <div class="mx-auto max-w-6xl px-4 sm:px-6 py-3 flex flex-wrap items-center justify-between gap-3">
        <p class="font-semibold">GestaoPRO <span class="muted font-normal">&middot; Implantações</span></p>
        <div class="flex flex-wrap items-center gap-2">
            <a class="nav-link" href="#resumo">Resumo</a>
            <a class="nav-link" href="#treinamentos">Treinamentos</a>
            <a class="nav-link" href="#chamados">Chamados</a>
            <a class="nav-link" href="#uso">Uso</a>
            <a class="nav-link" href="#preparacao">Preparacao</a>
            <a class="nav-link" href="#pendencias">Pendencias</a>
        </div>
    </div>
</nav>
<main id="conteudo" class="report-page mx-auto max-w-6xl px-4 sm:px-6 py-8 space-y-10">
    <section id="resumo" aria-labelledby="titulo-relatorio" class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <p class="muted text-sm">Encerramento da implantacao &middot; Cliente #<?= relatorioEncerramentoEsc($idClienteApi !== '' ? $idClienteApi : '—') ?></p>
                <h1 id="titulo-relatorio" class="text-3xl sm:text-4xl font-bold tracking-tight"><?= relatorioEncerramentoEsc($cliente['fantasia']) ?></h1>
                <p class="muted text-sm mt-1">Emitido em <?= $dataEmissao->format('d/m/Y H:i') ?> &middot; Periodo: <?= $inicio ? $inicio->format('d/m/Y') : 'inicio nao informado' ?> a <?= $fim ? $fim->format('d/m/Y') : ($implantacaoAtiva ? 'em andamento' : 'data atual') ?></p>
            </div>
            <div class="flex flex-wrap gap-2 items-center noprint">
                <span class="<?= $implantacaoAtiva ? 'b-warn' : ($fim ? 'b-ok' : 'b-brand') ?> rounded-full px-3 py-1 text-sm font-semibold"><?= relatorioEncerramentoEsc($cliente['status'] ?: ($implantacaoAtiva ? 'Em andamento' : 'Status nao informado')) ?></span>
                <a class="action-link" href="treinamentos_cliente.php?id_cliente=<?= (int) $idCliente ?>">Voltar a ficha</a>
                <a class="action-link action-primary" href="relatorio_encerramento_implantacao.php?id_cliente=<?= (int) $idCliente ?>&amp;exportar=html">Exportar HTML</a>
                <button class="action-link" id="atualizar-uso" type="button" <?= $idClienteApi === '' ? 'disabled title="Cliente sem ID Cliente API cadastrado"' : 'title="Atualizar os dados de uso pela API GestaoPRO"' ?>>Atualizar Uso</button>
                <button class="action-link" id="atualizar-chamados" type="button" <?= $idClienteApi === '' ? 'disabled title="Cliente sem ID Cliente API cadastrado"' : 'title="Atualizar chamados pela API GestaoPRO"' ?>>Atualizar chamados</button>
                <button class="action-link" type="button" onclick="window.print()">Imprimir</button>
            </div>
        </div>
        <p id="uso-refresh-feedback" class="small muted" role="status" aria-live="polite"></p>
        <p id="chamados-refresh-feedback" class="small muted" role="status" aria-live="polite"></p>

        <?php if (!$periodoValido || (!$fim && !$implantacaoAtiva)): ?>
            <div class="b-warn rounded-xl p-4 text-sm" role="status">As datas de inicio e fim estao ausentes ou inconsistentes. Os indicadores do periodo devem ser interpretados com cautela.</div>
        <?php endif; ?>
        <?php if (count($avaliacoes) < count($processos)): ?>
            <div class="b-brand rounded-xl p-4 text-sm" role="status">A avaliacao operacional cobre <?= count($avaliacoes) ?> de <?= count($processos) ?> processos. A ausencia de avaliacao nao equivale a falta de preparo.</div>
        <?php endif; ?>

        <div class="card rounded-xl p-5 sm:p-6">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <h2 class="text-lg font-semibold"><?= $contagemTreinamentos['realizados'] ?> de <?= $contagemTreinamentos['planejados'] ?> treinamentos agendados no período</h2>
                <p class="muted text-sm"><?= $taxaRealizacao !== null ? number_format($taxaRealizacao, 1, ',', '.') . '% de realizacao' : 'Sem treinamentos no periodo' ?></p>
            </div>
            <div class="segments mt-4" role="img" aria-label="<?= (int) $contagemTreinamentos['realizados'] ?> realizados, <?= (int) $contagemTreinamentos['nao_realizados'] ?> nao realizados e <?= (int) $contagemTreinamentos['pendentes'] ?> pendentes, de <?= (int) $contagemTreinamentos['planejados'] ?> treinamentos">
                <?php if ($contagemTreinamentos['planejados'] > 0): ?>
                    <?php foreach ($segmentosTreinamento as $segmento): if ($segmento['quantidade'] < 1) continue; ?>
                        <span class="<?= $segmento['classe'] ?>" style="width:<?= number_format($segmento['quantidade'] / $contagemTreinamentos['planejados'] * 100, 4, '.', '') ?>%" title="<?= relatorioEncerramentoEsc($segmento['rotulo']) ?>: <?= (int) $segmento['quantidade'] ?>"></span>
                    <?php endforeach; ?>
                <?php else: ?><span class="seg-neutral" style="width:100%"></span><?php endif; ?>
            </div>
            <p class="text-sm mt-3 flex gap-4 flex-wrap">
                <span><span class="brand font-bold">&#9679;</span> Realizados: <?= $contagemTreinamentos['realizados'] ?></span>
                <span><span class="status-red">&#9679;</span> Nao realizados: <?= $contagemTreinamentos['nao_realizados'] ?></span>
                <span class="muted">Pendentes: <?= $contagemTreinamentos['pendentes'] ?></span>
                <span class="muted">Encerrados administrativamente: <?= $contagemTreinamentos['encerrados_administrativamente'] ?></span>
            </p>
        </div>

        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
            <div class="card rounded-xl p-4"><dt class="muted text-sm">Dias de implantacao</dt><dd class="text-3xl font-bold mt-1"><?= $diasImplantacao !== null ? (int) $diasImplantacao : '&mdash;' ?><?= $implantacaoAtiva ? '<span class="muted text-base font-normal"> ate hoje</span>' : '' ?></dd></div>
            <div class="card rounded-xl p-4"><dt class="muted text-sm">Sessões totais cadastradas</dt><dd class="text-3xl font-bold mt-1"><?= (int) $totalTreinamentosRegistrados ?></dd></div>
            <div class="card rounded-xl p-4"><dt class="muted text-sm">Chamados resolvidos</dt><dd class="text-3xl font-bold mt-1"><?= (int) $contagemChamados['concluidos'] ?> <span class="muted text-base font-normal">de <?= (int) $contagemChamados['total'] ?></span></dd></div>
            <div class="card rounded-xl p-4"><dt class="muted text-sm">Preparacao dos processos avaliados</dt><dd class="text-3xl font-bold mt-1"><?= $scoreGeral !== null ? (int) $scoreGeral . '%' : '&mdash;' ?></dd></div>
        </dl>

        <div class="card rounded-xl p-5 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h2 class="text-lg font-semibold">Ambiente e implantacao</h2>
                <?php if (!$isHtml): ?><span class="muted text-xs"><?php if ($idClienteApi === ''): ?>Sem ID Cliente API cadastrado<?php elseif ($ambienteAtualizadoEm): ?>Dados GestaoPRO atualizados em <?= relatorioEncerramentoEsc(relatorioEncerramentoFormatarUso($ambienteAtualizadoEm)) ?><?php else: ?>Dados detalhados da API ainda nao consultados<?php endif; ?></span><?php endif; ?>
            </div>
            <dl class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-4 text-sm">
                <?php
                $ambienteDetalhado = $ambienteCabecalho;
                $ambienteDetalhado[] = ['Previsao cadastrada', $cliente['data_previsao_encerramento'] ?? null];
                $ambienteDetalhado[] = ['Encerramento', $fim ? $fim->format('d/m/Y') : ($implantacaoAtiva ? 'Em andamento' : null)];
                $ambienteDetalhado[] = ['Responsavel cadastrado', $cliente['vendedor'] ?? null];
                $ambienteDetalhado[] = ['Recursos cadastrados', $recursos ? implode(', ', $recursos) : null];
                foreach ($ambienteDetalhado as $indiceAmbiente => [$rotuloAmbiente, $valorAmbiente]):
                    if ($isHtml && in_array($rotuloAmbiente, ['Previsao cadastrada', 'Encerramento'], true)) continue;
                    if ($valorAmbiente === null || trim((string) $valorAmbiente) === '') continue;
                    $valorAmbienteFormatado = in_array($indiceAmbiente, [4, 5, 6], true)
                        ? relatorioEncerramentoFormatarUso($valorAmbiente)
                        : ($indiceAmbiente === 7
                            ? relatorioEncerramentoFormatarData($valorAmbiente)
                            : ($indiceAmbiente === 3 && is_numeric($valorAmbiente) ? relatorioEncerramentoFormatarUso($valorAmbiente, true) : $valorAmbiente));
                ?>
                    <div><dt class="muted"><?= relatorioEncerramentoEsc($rotuloAmbiente) ?></dt><dd class="font-semibold mt-1"><?= relatorioEncerramentoEsc($valorAmbienteFormatado) ?></dd></div>
                <?php endforeach; ?>
            </dl>
        </div>
    </section>

    <section id="treinamentos" aria-labelledby="titulo-treinamentos" class="space-y-6">
        <h2 id="titulo-treinamentos" class="text-2xl font-bold tracking-tight">Treinamentos</h2>
        <div class="grid lg:grid-cols-5 gap-6">
            <div class="card rounded-xl p-5 lg:col-span-2">
                <h3 class="font-semibold mb-4">Temas abordados</h3>
                <?php if (!$temas): ?><p class="muted text-sm">Nenhum treinamento datado no periodo.</p><?php else: ?>
                    <ul class="space-y-4">
                        <?php foreach ($temas as $tema => $dadosTema): $percentualTema = $dadosTema['total'] > 0 ? $dadosTema['realizados'] / $dadosTema['total'] * 100 : 0; ?>
                            <li>
                                <div class="flex justify-between gap-3 text-sm"><span class="font-medium"><?= relatorioEncerramentoEsc($tema) ?></span><span class="muted"><?= (int) $dadosTema['realizados'] ?> de <?= (int) $dadosTema['total'] ?> realizados</span></div>
                                <div class="track h-2 rounded-full mt-1.5" role="progressbar" aria-label="<?= relatorioEncerramentoEsc($tema) ?>" aria-valuemin="0" aria-valuemax="<?= (int) $dadosTema['total'] ?>" aria-valuenow="<?= (int) $dadosTema['realizados'] ?>"><div class="bar h-2 rounded-full" style="width:<?= number_format($percentualTema, 2, '.', '') ?>%"></div></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <p class="muted text-xs mt-5">O sistema nao distingue cancelamento de outras sessoes nao realizadas. Encerramentos administrativos sao apresentados separadamente.</p>
                <?php if ($contagemTreinamentos['fora_periodo'] || $contagemTreinamentos['sem_data']): ?><p class="muted text-xs mt-2">Tambem ha <?= (int) $contagemTreinamentos['fora_periodo'] ?> sessoes fora do periodo e <?= (int) $contagemTreinamentos['sem_data'] ?> sem data; elas nao entram nas taxas.</p><?php endif; ?>
            </div>
            <div class="card rounded-xl p-5 lg:col-span-3">
                <h3 class="font-semibold mb-4">Historico de sessões</h3>
                <?php if (!$linhasTreinamentos): ?><p class="muted text-sm">Nenhuma sessao vinculada ao cliente.</p><?php else: ?>
                    <ol class="space-y-4">
                        <?php foreach (array_slice($linhasTreinamentos, 0, 4) as $linha):
                            $treinamento = $linha['treinamento'];
                            $statusTreinamentoOriginal = strtoupper(trim((string) ($treinamento['status'] ?? '')));
                            if ($linha['encerramento_automatico']) {
                                $statusTreinamentoView = 'Encerrado administrativamente';
                                $classeStatusTreinamento = 'b-brand';
                            } elseif ($statusTreinamentoOriginal === 'PENDENTE') {
                                $statusTreinamentoView = 'Pendente';
                                $classeStatusTreinamento = 'b-warn';
                            } elseif ($statusTreinamentoOriginal === 'RESOLVIDO' && (int) ($treinamento['treinamento_realizado'] ?? 0) === 0) {
                                $statusTreinamentoView = 'Nao realizado';
                                $classeStatusTreinamento = 'b-bad';
                            } elseif ($statusTreinamentoOriginal === 'RESOLVIDO') {
                                $statusTreinamentoView = 'Realizado';
                                $classeStatusTreinamento = 'b-ok';
                            } else {
                                $statusTreinamentoView = $statusTreinamentoOriginal !== ''
                                    ? mb_convert_case(mb_strtolower($statusTreinamentoOriginal, 'UTF-8'), MB_CASE_TITLE, 'UTF-8')
                                    : 'Sem status';
                                $classeStatusTreinamento = 'b-brand';
                            }
                        ?>
                            <li class="timeline-item">
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                    <span class="font-semibold"><?= relatorioEncerramentoEsc($treinamento['tema'] ?: 'Sem tema informado') ?></span>
                                    <span class="<?= $classeStatusTreinamento ?> rounded-full px-2.5 py-0.5 text-xs font-semibold"><?= relatorioEncerramentoEsc($statusTreinamentoView) ?></span>
                                    <span class="b-brand rounded-full px-2.5 py-0.5 text-xs font-semibold"><?= relatorioEncerramentoEsc($linha['situacao_periodo']) ?></span>
                                </div>
                                <p class="muted text-sm mt-1"><?= relatorioEncerramentoFormatarData($treinamento['data_treinamento'], true) ?> &middot; com <?= relatorioEncerramentoEsc($treinamento['contato_nome'] ?: ($treinamento['nome_contato'] ?: 'Nao informado')) ?></p>
                                <?php
                                $textoSessaoLocal = trim(($treinamento['observacoes'] ?? '') . ' ' . ($treinamento['observacao_encerramento'] ?? ''));
                                $idEventoGestaoPro = (int) ($treinamento['gestaopro_agenda_id'] ?? 0);
                                if ($textoSessaoLocal !== '' || $idEventoGestaoPro > 0):
                                ?>
                                    <p class="text-sm mt-1"<?= $idEventoGestaoPro > 0 ? ' data-api-event-id="' . $idEventoGestaoPro . '"' : '' ?>><?= relatorioEncerramentoEsc($textoSessaoLocal) ?></p>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section id="chamados" aria-labelledby="titulo-chamados" class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="titulo-chamados" class="text-2xl font-bold tracking-tight">Chamados de suporte</h2>
            <p class="muted text-sm"><?= (int) $contagemChamados['total'] ?> registros &middot; <?= (int) $contagemChamados['concluidos'] ?> resolvidos &middot; <?= (int) $contagemChamados['pendentes'] ?> em acompanhamento &middot; <?= (int) $contagemChamados['cancelados'] ?> cancelados</p>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <?php if (!$isHtml): ?><p class="muted text-sm">Origem: <?= relatorioEncerramentoEsc($origemChamados) ?><?php if ($dadosImportacaoChamados): ?> &middot; Importados em <?= relatorioEncerramentoEsc(relatorioEncerramentoFormatarData($dadosImportacaoChamados, true)) ?><?php endif; ?></p><?php endif; ?>
            <a class="action-link noprint" href="chamados_gestaopro.php">Abrir monitor de chamados</a>
        </div>
        <?php if ($tiposChamados): ?><p class="text-sm"><span class="font-semibold">Assuntos mais frequentes:</span> <?php $assuntosResumo = []; foreach (array_slice($tiposChamados, 0, 5, true) as $tipo => $totalTipo) $assuntosResumo[] = relatorioEncerramentoEsc($tipo) . ' (' . (int) $totalTipo . ')'; ?><?= implode(', ', $assuntosResumo) ?></p><?php endif; ?>
        <?php if (!$chamados): ?><div class="card rounded-xl p-5 muted text-sm">Nenhum chamado disponivel para este cliente.</div><?php else: ?>
            <ul class="grid md:grid-cols-2 gap-4">
                <?php foreach ($chamadosExibidos as $chamado): $statusChamadoView = trim((string) ($chamado['status_chamado'] ?? 'Sem status')); ?>
                    <li class="card rounded-xl p-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">#<?= (int) $chamado['id_chamado_api'] ?></span>
                            <span class="<?= relatorioChamadoResolvido($statusChamadoView) ? 'b-ok' : 'b-brand' ?> rounded-full px-2.5 py-0.5 text-xs font-semibold"><?= relatorioEncerramentoEsc($statusChamadoView) ?></span>
                        </div>
                        <p class="mt-2"><?= relatorioEncerramentoEsc($chamado['tipo_acompanhamento'] ?: 'Sem assunto informado') ?></p>
                        <p class="muted text-xs mt-1"><?= relatorioEncerramentoEsc($chamado['responsavel'] ?: 'Responsavel nao informado') ?><?php if (!empty($chamado['data_importacao'])): ?> &middot; <?= relatorioEncerramentoFormatarData($chamado['data_importacao'], true) ?><?php endif; ?></p>
                        <p class="text-sm mt-3 whitespace-pre-line break-words"><?= relatorioEncerramentoEsc($chamado['descricao_problema'] ?: 'Descricao nao disponivel') ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section id="uso" aria-labelledby="titulo-uso" class="space-y-5">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="titulo-uso" class="text-2xl font-bold tracking-tight">Uso do GestaoPRO</h2>
            <p class="muted text-sm"><?= $usoAtualizadoEm ? 'Ultima leitura: ' . relatorioEncerramentoEsc(relatorioEncerramentoFormatarUso($usoAtualizadoEm)) : 'Sem leitura salva para este cliente' ?></p>
        </div>
        <div class="grid lg:grid-cols-2 gap-6">
            <div class="card rounded-xl p-5">
                <h3 class="font-semibold mb-3">Ultimas movimentações</h3>
                <?php if (!$ultimasMovimentacoes): ?><p class="muted text-sm">Nao ha movimentacoes disponiveis na ultima leitura.</p><?php else: ?>
                    <ul class="divide-y line-b text-sm">
                        <?php foreach ($ultimasMovimentacoes as $chaveMovimentacao => $valorMovimentacao): ?><li class="flex justify-between gap-4 py-2.5"><span><?= relatorioEncerramentoEsc($ultimasLabels[$chaveMovimentacao] ?? ucfirst((string) $chaveMovimentacao)) ?></span><span class="font-semibold"><?= relatorioEncerramentoEsc(relatorioEncerramentoFormatarUso($valorMovimentacao)) ?></span></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
            <div class="card rounded-xl p-5">
                <h3 class="font-semibold mb-3">Resumo do mês</h3>
                <?php if (!$resumoMes): ?><p class="muted text-sm">Nao ha resumo mensal disponivel na ultima leitura.</p><?php else: ?>
                    <ul class="divide-y line-b text-sm">
                        <?php foreach ($resumoMes as $chaveMes => $valorMes): ?><li class="flex justify-between gap-4 py-2.5"><span><?= relatorioEncerramentoEsc($mesLabels[$chaveMes] ?? ucfirst((string) $chaveMes)) ?></span><span class="font-semibold"><?= relatorioEncerramentoEsc(relatorioEncerramentoFormatarUso($valorMes, true)) ?></span></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!$usoCacheExiste): ?><p class="muted text-xs">A leitura pode ser obtida na tela Uso por meio do ID Cliente API. Use Atualizar Uso para consultar e salvar os dados atuais.</p><?php endif; ?>
    </section>

    <section id="preparacao" aria-labelledby="titulo-preparacao" class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="titulo-preparacao" class="text-2xl font-bold tracking-tight">Preparacao operacional</h2>
            <a class="action-link noprint" href="treinamento_efetivo.php?id_cliente=<?= (int) $idCliente ?>">Abrir Treinamento Efetivo</a>
        </div>
        <div class="grid sm:grid-cols-3 gap-4">
            <div class="card rounded-xl p-4"><p class="muted text-sm">Indice composto</p><p class="text-3xl font-bold mt-1"><?= $scoreGeral !== null ? (int) $scoreGeral . '%' : '&mdash;' ?></p></div>
            <div class="card rounded-xl p-4"><p class="muted text-sm">Processos avaliados</p><p class="text-3xl font-bold mt-1"><?= (int) $processosAplicaveis ?> <span class="muted text-base font-normal">de <?= count($processos) ?></span></p></div>
            <div class="card rounded-xl p-4"><p class="muted text-sm">Prontos para operacao</p><p class="text-3xl font-bold mt-1"><?= (int) $processosProntos ?> <span class="muted text-base font-normal">de <?= (int) $processosAplicaveis ?></span></p></div>
        </div>
        <div class="card rounded-xl p-5">
            <div class="flex flex-wrap justify-between gap-2 text-sm"><span>Cobertura dos registros avaliados</span><strong><?= (int) $coberturaAvaliacao ?>%</strong></div>
            <div class="track h-2 rounded-full mt-2" role="progressbar" aria-label="Cobertura dos registros avaliados" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $coberturaAvaliacao ?>"><div class="bar h-2 rounded-full" style="width:<?= (int) $coberturaAvaliacao ?>%"></div></div>
            <p class="muted text-sm mt-3">Avaliacao de <?= $ultimaAvaliacao ? $ultimaAvaliacao->format('d/m/Y') : 'data nao informada' ?>. Peso por processo: 40% nivel (0-4), 20% uso real/meta, 20% autonomia e 20% qualidade. Processos nao aplicaveis ficam fora da media. O indice nao e uma medida automatica de aprendizagem.</p>
        </div>
        <?php if ($erroAvaliacao): ?><p class="b-warn rounded-xl p-4 text-sm">A tabela de avaliacao operacional nao esta disponivel nesta instalacao.</p><?php endif; ?>
        <?php if ($linhasAvaliacao): ?>
            <div class="card rounded-xl overflow-x-auto">
                <table class="w-full min-w-[760px] text-sm text-left">
                    <caption class="sr-only">Preparacao por processo</caption>
                    <thead class="muted"><tr class="border-b line-b"><th scope="col" class="p-3 font-semibold">Processo</th><th scope="col" class="p-3 font-semibold">Nivel</th><th scope="col" class="p-3 font-semibold">Uso / meta</th><th scope="col" class="p-3 font-semibold">Autonomia</th><th scope="col" class="p-3 font-semibold">Qualidade</th><th scope="col" class="p-3 font-semibold">Situacao</th></tr></thead>
                    <tbody>
                        <?php foreach ($linhasAvaliacao as $linha): ?>
                            <tr class="border-b line-b">
                                <th scope="row" class="p-3 font-semibold"><?= relatorioEncerramentoEsc($linha['nome']) ?></th>
                                <?php if (!$linha['aplicavel']): ?><td class="p-3" colspan="4">Nao aplicavel a este cliente</td><td class="p-3">&mdash;</td><?php else: ?>
                                    <td class="p-3"><?= (int) $linha['nivel'] ?>/4</td>
                                    <td class="p-3"><?= (int) $linha['uso'] ?> / <?= (int) $linha['meta'] ?></td>
                                    <td class="p-3"><?= number_format($linha['autonomia'], 1, ',', '.') ?>% (<?= (int) $linha['suporte'] ?> com suporte)</td>
                                    <td class="p-3"><?= number_format($linha['qualidade'], 1, ',', '.') ?>% (<?= (int) $linha['erros'] ?> com retrabalho)</td>
                                    <td class="p-3"><span class="<?= $linha['pronto'] ? 'b-ok' : 'b-warn' ?> rounded-full px-2.5 py-0.5 text-xs font-semibold"><?= $linha['pronto'] ? 'Pronto' : 'Acompanhar' ?></span> <span class="muted"><?= number_format($linha['score'], 0, ',', '.') ?>%</span></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?><div class="card rounded-xl p-5 muted text-sm">Nenhuma avaliacao operacional registrada.</div><?php endif; ?>
    </section>

    <section id="pendencias" aria-labelledby="titulo-pendencias" class="card rounded-xl p-5 sm:p-6 space-y-4">
        <h2 id="titulo-pendencias" class="text-lg font-semibold">Pendencias e observacoes</h2>
        <?php if ($pendenciasAbertas === 0): ?><p><span class="b-ok rounded-full px-3 py-1 text-sm font-semibold">&#10003; Nenhuma pendencia aberta</span></p><?php else: ?><p><span class="b-warn rounded-full px-3 py-1 text-sm font-semibold"><?= (int) $pendenciasAbertas ?> pendencia(s) aberta(s)</span></p><?php endif; ?>
        <?php if (!$pendencias): ?><p class="muted text-sm">Nenhuma pendencia vinculada ao cliente.</p><?php else: ?>
            <div class="overflow-x-auto"><table class="w-full min-w-[600px] text-sm text-left">
                <caption class="sr-only">Pendencias registradas para o cliente</caption>
                <thead class="muted"><tr class="border-b line-b"><th scope="col" class="p-3 font-semibold">Status</th><th scope="col" class="p-3 font-semibold">Treinamento ou chamado</th><th scope="col" class="p-3 font-semibold">Descricao</th><th scope="col" class="p-3 font-semibold">Data</th></tr></thead>
                <tbody><?php foreach ($pendencias as $pendencia): ?><tr class="border-b line-b"><td class="p-3"><?= relatorioEncerramentoEsc($pendencia['status_pendencia']) ?></td><td class="p-3"><?= relatorioEncerramentoEsc($pendencia['tema'] ?: ($pendencia['referencia_chamado'] ?: ($pendencia['id_treinamento'] ? 'Treinamento #' . $pendencia['id_treinamento'] : 'Avulsa'))) ?></td><td class="p-3"><?= relatorioEncerramentoEsc($pendencia['observacao_finalizacao'] ?: $pendencia['observacao_conclusao'] ?: 'Sem descricao') ?></td><td class="p-3"><?= relatorioEncerramentoFormatarData($pendencia['data_criacao'], true) ?></td></tr><?php endforeach; ?></tbody>
            </table></div>
        <?php endif; ?>
        <?php if (!$observacoes): ?><p class="muted text-sm">Nenhuma observacao registrada no periodo.</p><?php else: ?>
            <div class="space-y-3">
                <?php foreach ($observacoes as $observacao): ?>
                    <article class="card rounded-lg p-4">
                        <div class="flex flex-wrap justify-between gap-2"><div><span class="b-brand rounded-full px-2.5 py-0.5 text-xs font-semibold"><?= relatorioEncerramentoEsc($observacao['tipo']) ?></span> <span class="muted text-sm"><?= relatorioEncerramentoFormatarData($observacao['data_observacao'], true) ?></span></div><span class="muted text-sm"><?= relatorioEncerramentoEsc($observacao['registrado_por'] ?: 'Nao informado') ?></span></div>
                        <h3 class="font-semibold mt-2"><?= relatorioEncerramentoEsc($observacao['titulo']) ?></h3>
                        <p class="text-sm whitespace-pre-line mt-1"><?= relatorioEncerramentoEsc($observacao['conteudo']) ?></p>
                        <?php if (!empty($observacao['tags'])): ?><p class="muted text-xs mt-2">Tags: <?= relatorioEncerramentoEsc($observacao['tags']) ?></p><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <footer class="muted text-xs pb-6">
        <p>Documento gerado a partir dos cadastros do Implanta. Os chamados refletem a fonte indicada na secao de suporte. A avaliacao operacional depende de preenchimento no sistema. O vendedor cadastrado nao e necessariamente o responsavel pela implantacao.</p>
    </footer>
</main>
<?php
$conteudoRelatorio = ob_get_clean();

if ($isHtml) {
    $htmlExportavel = '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="color-scheme" content="light">'
        . '<title>Relat&oacute;rio de encerramento - ' . relatorioEncerramentoEsc($cliente['fantasia']) . '</title>'
        . '<style>' . $estiloRelatorio
        . 'body{padding:24px 16px;background:#f1f5f9}.report-page{max-width:1180px;margin:0 auto;background:#fff}'
        .'.noprint,.report-actions,#uso-refresh-feedback,#chamados-refresh-feedback{display:none!important}'
        .'.report-page .section,.report-page .environment-header,.report-page .kpi{break-inside:avoid}'
        .'@media(max-width:640px){body{padding:12px 8px}.report-page{padding:16px 12px}}'
        .'</style></head><body>' . $conteudoRelatorio . '</body></html>';

    $nomeClienteHtml = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $cliente['fantasia']) ?: 'cliente';
    $nomeClienteHtml = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $nomeClienteHtml));
    $nomeArquivoHtml = 'relatorio-encerramento-' . trim($nomeClienteHtml, '-') . '.html';

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomeArquivoHtml . '"');
    header('X-Content-Type-Options: nosniff');
    echo $htmlExportavel;
    exit;
}

if ($isPdf) {
    require_once __DIR__ . '/vendor/autoload.php';
    $htmlPdf = '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><style>@page{margin:28px 30px 42px}'
        . $estiloRelatorio
        . 'body{font-size:9px;color:#334155;background:#fff}.report-page{max-width:none;padding:0;color:#1e293b;background:#fff;box-shadow:none}.report-page h1,.report-page h2,.report-page h3{color:#0f172a}.report-actions{display:none}.report-page .section{break-inside:avoid}.report-page .kpi-grid{grid-template-columns:repeat(4,1fr)}.report-page .grid-two{grid-template-columns:1fr 1fr}.report-page .data-grid{grid-template-columns:repeat(3,1fr)}.report-page .kpi,.report-page .environment-header{background:#f8fafc;border:1px solid #dbe2e8}.report-page .data-item,.report-page th,.report-page td{border-color:#dbe2e8}.report-page th{background:#f1f5f9;color:#475569}.report-page .muted,.report-page .small,.report-page .footnote{color:#64748b}.report-page .kpi strong{color:#0f766e}.report-page th,.report-page td{padding:5px 6px}.report-page .footnote{position:relative}</style></head><body>'
        . $conteudoRelatorio
        . '</body></html>';
    $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans']);
    $dompdf->loadHtml($htmlPdf, 'UTF-8');
    $dompdf->setPaper('A4', 'landscape');
    $dompdf->render();
    $dompdf->getCanvas()->page_text(30, 570, 'Relatório de encerramento | ' . $cliente['fantasia'] . ' | Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.35, 0.42, 0.44]);
    $nomeCliente = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $cliente['fantasia']) ?: 'cliente';
    $nomeCliente = preg_replace('/[^A-Za-z0-9_-]+/', '-', $nomeCliente);
    $dompdf->stream('encerramento-implantacao-' . trim($nomeCliente, '-') . '.pdf', ['Attachment' => true]);
    exit;
}

require_once __DIR__ . '/header.php';
?>
<link rel="stylesheet" href="css/relatorio-encerramento.css?v=<?= (int) @filemtime(__DIR__ . '/css/relatorio-encerramento.css') ?>">
<?= $conteudoRelatorio ?>
<script>
(() => {
    const botao = document.getElementById('atualizar-uso');
    const feedback = document.getElementById('uso-refresh-feedback');
    if (!botao || botao.disabled) return;

    botao.addEventListener('click', async () => {
        const idClienteApi = <?= json_encode($idClienteApi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        botao.disabled = true;
        botao.textContent = 'Atualizando...';
        feedback.textContent = 'Consultando Ambiente e implantação e os dados de Uso na API.';

        const consultas = [
            new URLSearchParams({endpoint: 'cliente_detalhes', id_cliente_api: idClienteApi}),
            new URLSearchParams({endpoint: 'uso', id_cliente_api: idClienteApi, dias: '30', forcar: '1'})
        ];

        try {
            const respostas = await Promise.all(consultas.map(async parametros => {
                const resposta = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
                });
                const dados = await resposta.json();
                if (!resposta.ok || !dados.sucesso) throw new Error(dados.erro || 'Falha ao consultar a API GestãoPRO.');
                return dados;
            }));
            if (respostas.length === 2) window.location.reload();
        } catch (erro) {
            feedback.textContent = `Não foi possível atualizar os dados: ${erro.message || 'erro desconhecido'}. Os dados salvos continuam disponíveis.`;
            botao.disabled = false;
            botao.textContent = 'Atualizar Uso';
        }
    });
})();
</script>
<script>
(() => {
    const elementos = Array.from(document.querySelectorAll('[data-api-event-id]'));
    const ids = [...new Set(elementos.map(elemento => elemento.dataset.apiEventId).filter(Boolean))];
    if (!ids.length) return;

    const parametros = new URLSearchParams({endpoint: 'evento_comentarios_lote', ids: ids.join(',')});
    fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {
        headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
    }).then(async resposta => {
        const dados = await resposta.json();
        if (!resposta.ok || !dados.sucesso) return;

        elementos.forEach(elemento => {
            const comentarios = dados.dados?.[elemento.dataset.apiEventId];
            if (!Array.isArray(comentarios)) return;

            const respostas = comentarios
                .filter(comentario => typeof comentario?.RESPOSTA === 'string' && comentario.RESPOSTA.trim() !== '')
                .sort((a, b) => (Date.parse(b.DATA) || 0) - (Date.parse(a.DATA) || 0));
            if (respostas.length) elemento.textContent = respostas[0].RESPOSTA.trim();
        });
    }).catch(() => {});
})();
</script>
<script>
(() => {
    const botao = document.getElementById('atualizar-chamados');
    const feedback = document.getElementById('chamados-refresh-feedback');
    if (!botao || botao.disabled) return;

    botao.addEventListener('click', async () => {
        const idClienteApi = <?= json_encode($idClienteApi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        botao.disabled = true;
        botao.textContent = 'Atualizando...';
        feedback.textContent = 'Buscando os chamados no GestãoPRO.';

        try {
            const parametros = new URLSearchParams({endpoint: 'chamados_cliente', id_cliente_api: idClienteApi, forcar: '1'});
            const resposta = await fetch(`api_gestaopro_bridge.php?${parametros.toString()}`, {
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            });
            const dados = await resposta.json();
            if (!resposta.ok || !dados.sucesso) throw new Error(dados.erro || 'Falha ao consultar os chamados.');
            feedback.textContent = 'Chamados atualizados. Recarregando o relatório...';
            window.location.reload();
        } catch (erro) {
            feedback.textContent = `Não foi possível atualizar os chamados: ${erro.message || 'erro desconhecido'}. Os dados disponíveis continuam no relatório.`;
            botao.disabled = false;
            botao.textContent = 'Atualizar chamados';
        }
    });
})();
</script>
<?php require_once __DIR__ . '/footer.php'; ?>
